<?php
/*
 * Created on   : Tue Dec 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-months.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Monats- und Jahresstatistik der Besucherstatistik (stats.php).
//
// Je Monat: dim "total" (Summen), die Auswertungen aus DJS_STATS_MONTH_DIMS, "page", "auto"
// (automatisierte Besuche, nicht in den Summen) und was aus Jetpack uebernommen wurde ("jetpack", "jp-...").
//
// Die einzelnen Besuche werden nach der eingestellten Frist geloescht. Damit die Zahlen davor
// nicht verloren gehen, wird jeder Monat zusammengefasst und dauerhaft aufbewahrt: Summen des
// Monats und je Auswertung (Seiten, Herkunft, Land ...) die haeufigsten Eintraege. Aus den
// Zusammenfassungen lassen sich Monate und Jahre zeigen, aber keine Filter mehr kombinieren -
// das geht nur, solange die einzelnen Besuche noch da sind.
//
// Der laufende Monat wird taeglich (und beim Oeffnen der Ansicht hoechstens stuendlich) neu
// zusammengefasst, ein abgelaufener Monat ein letztes Mal, bevor seine Besuche geloescht werden.

const DJS_STATS_ROLLUP_OPTION = "djs_stats_rollup";
// Auswertungen je Monat: Name => [Spalte des Besuchs, Hoechstzahl der Eintraege]
const DJS_STATS_MONTH_DIMS = [
    "channel" => ["channel", 20], "ref" => ["ref_host", 100], "campaign" => ["campaign", 50], "country" => ["country", 250],
    "device" => ["device", 10], "browser" => ["browser", 30], "os" => ["os", 30], "lang" => ["lang", 100], "entry" => ["entry_path", 100],
];
const DJS_STATS_MONTH_PAGES = 200;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

// Fasst einen Monat (JJJJ-MM) aus den einzelnen Besuchen zusammen. $final: abgelaufener Monat -
// ersetzt wird nur, wenn nicht schon mehr Besuche zusammengefasst sind, als noch vorhanden sind.
function djs_stats_rollup_month(string $month, bool $final = false): void {
    global $wpdb;
    $visits = djs_stats_table("visits");
    $views = djs_stats_table("views");
    $months = djs_stats_table("months");
    $from = $month . "-01";
    $to = gmdate("Y-m-t", strtotime($from . " UTC"));
    // automatisierte Besuche (stats.php) zaehlen nicht mit
    $human = djs_stats_human_sql("v");
    $sums = "COUNT(*) visits, COUNT(DISTINCT v.hash) visitors, COALESCE(SUM(v.views), 0) views, COALESCE(SUM(v.views = 1), 0) bounces, COALESCE(SUM(v.seconds), 0) seconds";
    $total = $wpdb->get_row($wpdb->prepare("SELECT $sums FROM $visits v WHERE v.day BETWEEN %s AND %s AND $human", $from, $to), ARRAY_A);
    if (!$total || (int) $total["visits"] === 0) {
        return;
    }
    if ($final) {
        $stored = (int) $wpdb->get_var($wpdb->prepare("SELECT visits FROM $months WHERE month = %s AND dim = 'total' AND k = ''", $month));
        if ($stored > (int) $total["visits"]) {
            return;
        }
    }
    $rows = [["total", ""] + [2 => $total]];
    // Was automatisierte Besuche aufgerufen haben, steht daneben (dim "auto") - fuer die
    // gestrichelte Linie im Verlauf (stats-public.php); in "total" und den Auswertungen fehlt es
    $auto = $wpdb->get_row($wpdb->prepare("SELECT $sums FROM $visits v WHERE v.day BETWEEN %s AND %s AND " . djs_stats_auto_sql("v"), $from, $to), ARRAY_A);
    if ($auto && (int) $auto["visits"] > 0) {
        $rows[] = ["auto", "", $auto];
    }
    foreach (DJS_STATS_MONTH_DIMS as $dim => [$column, $limit]) {
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT v.$column k, $sums FROM $visits v WHERE v.day BETWEEN %s AND %s AND $human GROUP BY k ORDER BY visits DESC, k LIMIT %d", $from, $to, $limit), ARRAY_A) as $row) {
            $rows[] = [$dim, (string) $row["k"], $row];
        }
    }
    // Seiten: views = Aufrufe der Seite, visits = Besuche mit dieser Seite, seconds = Zeit auf der Seite
    foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT p.path k, COUNT(*) views, COUNT(DISTINCT p.visit_id) visits, COALESCE(SUM(p.seconds), 0) seconds FROM $views p JOIN $visits v ON v.id = p.visit_id WHERE v.day BETWEEN %s AND %s AND $human AND p.kind <> '404' GROUP BY k ORDER BY views DESC, k LIMIT %d", $from, $to, DJS_STATS_MONTH_PAGES), ARRAY_A) as $row) {
        $rows[] = ["page", (string) $row["k"], $row];
    }
    // aus Jetpack uebernommene Werte (stats-jetpack.php) bleiben stehen
    $wpdb->query($wpdb->prepare("DELETE FROM $months WHERE month = %s AND dim <> 'jetpack' AND dim NOT LIKE 'jp-%%'", $month));
    foreach ($rows as [$dim, $key, $row]) {
        $wpdb->insert($months, [
            "month" => $month, "dim" => $dim, "k" => $key, "visits" => (int) $row["visits"], "visitors" => (int) ($row["visitors"] ?? 0),
            "views" => (int) $row["views"], "bounces" => (int) ($row["bounces"] ?? 0), "seconds" => (int) $row["seconds"],
        ]);
    }
}

// Bringt die Zusammenfassungen auf den Stand der einzelnen Besuche.
// $fresh: Sekunden, die die Zusammenfassung des laufenden Monats alt sein darf.
function djs_stats_rollup(int $fresh = 0): void {
    global $wpdb;
    if (get_option(DJS_STATS_DB_OPTION) !== DJS_STATS_DB) {
        return;
    }
    $state = get_option(DJS_STATS_ROLLUP_OPTION);
    $state = is_array($state) ? $state : [];
    $current = wp_date("Y-m");
    $final = (string) ($state["final"] ?? "");
    $changed = false;
    foreach ((array) $wpdb->get_col("SELECT DISTINCT DATE_FORMAT(day, '%Y-%m') FROM " . djs_stats_table("visits") . " ORDER BY 1") as $month) {
        $month = (string) $month;
        if ($month < $current && $month > $final) {
            djs_stats_rollup_month($month, true);
            $state["final"] = $month;
            $changed = true;
        } elseif ($month === $current && (int) ($state["current"] ?? 0) <= time() - $fresh) {
            djs_stats_rollup_month($month);
            $state["current"] = time();
            $changed = true;
        }
    }
    if ($changed) {
        update_option(DJS_STATS_ROLLUP_OPTION, $state, false);
    }
}

// Zeitabschnitte mit ihren Summen, neueste zuerst:
// [Abschnitt => visits, visitors, views, bounces, seconds, own_views, imported].
// Aus Jetpack uebernommene Monate zaehlen nur, wo es keine eigene Zusammenfassung gibt - sie
// liefern Aufrufe und Besucher; visits, bounces, seconds und own_views sind nur selbst Erfasstes,
// imported ist die Zahl der uebernommenen Monate im Abschnitt.
// Ausnahme ist der Startmonat der eigenen Erfassung: Er ist nur teilweise erfasst, deshalb gelten
// dort die Aufrufe und Besucher von Jetpack, solange sie hoeher sind als die eigenen.
// $years: Jahre statt Monate. $blog_id: Seite des Netzwerks.
function djs_stats_month_totals(bool $years, ?int $blog_id = null): array {
    global $wpdb;
    $table = djs_stats_table("months", $blog_id);
    $months = [];
    foreach ((array) $wpdb->get_results("SELECT month, dim, visits, visitors, views, bounces, seconds FROM $table WHERE dim IN ('total', 'jetpack') ORDER BY month", ARRAY_A) as $row) {
        $months[(string) $row["month"]][(string) $row["dim"]] = array_map("intval", array_slice($row, 2));
    }
    $first = "";
    foreach ($months as $month => $dims) {
        if (isset($dims["total"])) {
            $first = (string) $month;
            break;
        }
    }
    $totals = [];
    foreach ($months as $month => $dims) {
        $month = (string) $month;
        $own = $dims["total"] ?? null;
        $jetpack = $dims["jetpack"] ?? null;
        $t = ["visits" => 0, "visitors" => 0, "views" => 0, "bounces" => 0, "seconds" => 0, "own_views" => 0, "imported" => 0];
        if ($own) {
            $t = ["visits" => $own["visits"], "visitors" => $own["visitors"], "views" => $own["views"], "bounces" => $own["bounces"], "seconds" => $own["seconds"], "own_views" => $own["views"], "imported" => 0];
            if ($jetpack && $month === $first && $jetpack["views"] > $own["views"]) {
                $t["views"] = $jetpack["views"];
                $t["visitors"] = max($jetpack["visitors"], $own["visitors"]);
                $t["imported"] = 1;
            }
        } elseif ($jetpack) {
            $t["views"] = $jetpack["views"];
            $t["visitors"] = $jetpack["visitors"];
            $t["imported"] = 1;
        }
        $period = $years ? substr($month, 0, 4) : $month;
        foreach ($t as $key => $value) {
            $totals[$period][$key] = ($totals[$period][$key] ?? 0) + $value;
        }
    }
    krsort($totals);
    return $totals;
}

// Eintraege einer Auswertung ueber einen Abschnitt ("" = alles, "JJJJ" oder "JJJJ-MM")
function djs_stats_month_rows(string $dim, string $period, int $limit): array {
    global $wpdb;
    $order = $dim === "page" || strncmp($dim, "jp-", 3) === 0 ? "views" : "visits";
    return (array) $wpdb->get_results($wpdb->prepare("SELECT k, SUM(visits) visits, SUM(views) views, SUM(bounces) bounces, SUM(seconds) seconds FROM " . djs_stats_table("months") . " WHERE dim = %s AND month LIKE %s GROUP BY k ORDER BY $order DESC, k LIMIT %d", $dim, $wpdb->esc_like($period) . "%", $limit), ARRAY_A);
}

// phpcs:enable

function djs_stats_period_label(string $period): string {
    return strlen($period) === 7 ? date_i18n("F Y", strtotime($period . "-01 UTC")) : $period;
}

// Auswahl aus der Adresse: ["years" => bool, "period" => "" | "JJJJ" | "JJJJ-MM"]
function djs_stats_months_request(): array {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended
    $period = isset($_GET["period"]) && is_string($_GET["period"]) && preg_match("/^\\d{4}(-\\d{2})?$/", $_GET["period"]) ? $_GET["period"] : "";
    return ["years" => isset($_GET["by"]) && $_GET["by"] === "year", "period" => $period];
    // phpcs:enable
}

function djs_stats_months_switch(string $base, bool $years): string {
    $html = "";
    foreach (["month" => __("Months", DJS_EXTENSIONS_PLUGIN), "year" => __("Years", DJS_EXTENSIONS_PLUGIN)] as $by => $label) {
        $html .= '<a class="button' . (($by === "year") === $years ? " button-primary" : "") . '" href="' . esc_url(add_query_arg("by", $by, $base)) . '">' . esc_html($label) . "</a> ";
    }
    return $html;
}

// Ansicht "Monate und Jahre" einer Seite
function djs_stats_months_page(): void {
    djs_stats_rollup(HOUR_IN_SECONDS);
    $request = djs_stats_months_request();
    $years = $request["years"];
    $base = add_query_arg(["page" => "djs-stats", "view" => "months"], admin_url("index.php"));
    $totals = djs_stats_month_totals($years);
    $settings = djs_stats_settings();

    /* translators: %d: Anzahl Tage */
    echo '<p class="djs-stats__filters">' . djs_stats_months_switch($base, $years) . '<span class="description">' . esc_html(sprintf(__("Single visits are kept for %d days and can be filtered in the evaluation. Everything older remains here as a summary per month.", DJS_EXTENSIONS_PLUGIN), $settings["retention"])) . "</span></p>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    // Vergleich mit Jetpack - auch fuer Monate und Jahre, in denen hier noch nichts erfasst wurde
    $jetpack = array_filter(
        djs_stats_jetpack_visits($years ? "year" : "month", $years ? 15 : 36, wp_date("Y-m-d")),
        static fn(array $row): bool => $row["views"] > 0
    );
    $empty = ["visits" => 0, "visitors" => 0, "views" => 0, "bounces" => 0, "seconds" => 0, "own_views" => 0, "imported" => 0];
    foreach (array_keys($jetpack) as $period) {
        $totals[(string) $period] = $totals[(string) $period] ?? $empty;
    }
    krsort($totals);
    if (!$totals) {
        echo "<p>" . esc_html__("No data yet.", DJS_EXTENSIONS_PLUGIN) . "</p>";
        return;
    }

    // Verlauf: hoechstens die letzten 36 Monate bzw. alle Jahre, aelteste links
    $shown = array_reverse($years ? $totals : array_slice($totals, 0, 36, true), true);
    $values = [array_column($shown, "views"), array_column($shown, "visits")];
    $legend = [__("Page views", DJS_EXTENSIONS_PLUGIN), __("Visits", DJS_EXTENSIONS_PLUGIN)];
    if ($jetpack) {
        $values[] = array_map(static fn($period): int => (int) ($jetpack[(string) $period]["views"] ?? 0), array_keys($shown));
        $legend[] = __("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN);
    }
    echo '<div class="djs-stats__chart djs-stats__chart--main">' . djs_stats_chart([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        // mit Jetpack: eigene Zahlen als Balken, Jetpack als Linie darueber
        "type" => $jetpack ? "combo" : "bar",
        "lines" => $jetpack ? "3" : "",
        "labels" => wp_json_encode(array_map(static fn($period): string => strlen((string) $period) === 7 ? date_i18n("M Y", strtotime($period . "-01 UTC")) : (string) $period, array_keys($shown))),
        "values" => wp_json_encode($values),
        "series" => wp_json_encode($legend),
        "title" => $years ? __("Years", DJS_EXTENSIONS_PLUGIN) : __("Months", DJS_EXTENSIONS_PLUGIN),
        "height" => "20rem",
    ]) . ($jetpack ? djs_stats_jetpack_note() : "") . "</div>";

    // Abschnitte als Tabelle - ein Klick zeigt darunter die Auswertungen dieses Abschnitts
    $rows = [];
    $oldest = wp_date("Y-m-d", time() - $settings["retention"] * DAY_IN_SECONDS);
    foreach ($totals as $period => $t) {
        $period = (string) $period;
        // Abschnitte ohne selbst Erfasstes: aus Jetpack uebernommen (nur Besucher und Aufrufe)
        // oder nur aus dem Vergleich bekannt - ohne Auswertungen
        $own = $t["visits"] > 0;
        $hint = "";
        if ($t["imported"] > 0) {
            $hint = $own ? __("partly taken over from Jetpack", DJS_EXTENSIONS_PLUGIN) : __("taken over from Jetpack", DJS_EXTENSIONS_PLUGIN);
        }
        if ($own) {
            $cells = [
                number_format_i18n($t["visitors"]), number_format_i18n($t["visits"]), number_format_i18n($t["views"]),
                number_format_i18n($t["own_views"] / $t["visits"], 2), djs_stats_percent($t["bounces"], $t["visits"]),
                djs_stats_duration($t["seconds"] / $t["visits"]),
            ];
        } elseif ($t["imported"] > 0) {
            $cells = [number_format_i18n($t["visitors"]), "–", number_format_i18n($t["views"]), "–", "–", "–"];
        } else {
            $cells = ["–", "–", "–", "–", "–", "–"];
        }
        if ($jetpack) {
            $cells[] = isset($jetpack[$period]) ? number_format_i18n($jetpack[$period]["views"]) : "–";
        }
        $rows[] = [
            "label" => djs_stats_period_label($period),
            "hint" => $hint,
            "url" => $own || $t["imported"] > 0 ? add_query_arg(["by" => $years ? "year" : "month", "period" => $period], $base) . "#djs-stats-period" : "",
            "n" => $t["views"],
            "cells" => $cells,
        ];
    }
    $head = [$years ? __("Year", DJS_EXTENSIONS_PLUGIN) : __("Month", DJS_EXTENSIONS_PLUGIN), __("Visitors", DJS_EXTENSIONS_PLUGIN), __("Visits", DJS_EXTENSIONS_PLUGIN), __("Page views", DJS_EXTENSIONS_PLUGIN), __("Pages per visit", DJS_EXTENSIONS_PLUGIN), __("Bounce rate", DJS_EXTENSIONS_PLUGIN), __("Avg. duration", DJS_EXTENSIONS_PLUGIN)];
    if ($jetpack) {
        $head[] = __("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN);
    }
    echo '<div class="djs-stats__grid djs-stats__grid--single">' . djs_stats_render_table("periods", $years ? __("Years", DJS_EXTENSIONS_PLUGIN) : __("Months", DJS_EXTENSIONS_PLUGIN), $head, $rows, [], PHP_INT_MAX) . "</div>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

    // Auswertungen des gewaehlten Abschnitts (ohne Auswahl: alles)
    $period = $request["period"];
    echo '<h2 id="djs-stats-period">' . esc_html($period === "" ? __("All time", DJS_EXTENSIONS_PLUGIN) : djs_stats_period_label($period)) . "</h2>";
    if ($period !== "") {
        echo '<p><a class="button" href="' . esc_url(add_query_arg("by", $years ? "year" : "month", $base)) . '">' . esc_html__("Show all time", DJS_EXTENSIONS_PLUGIN) . "</a> ";
        $from = strlen($period) === 7 ? $period . "-01" : $period . "-01-01";
        $to = strlen($period) === 7 ? gmdate("Y-m-t", strtotime($from . " UTC")) : $period . "-12-31";
        if ($from >= $oldest) {
            echo '<a class="button" href="' . esc_url(add_query_arg(["page" => "djs-stats", "range" => "custom", "from" => $from, "to" => min($to, wp_date("Y-m-d"))], admin_url("index.php"))) . '">' . esc_html__("Open in the evaluation with filters", DJS_EXTENSIONS_PLUGIN) . "</a>";
        }
        echo "</p>";
    }
    $names = djs_stats_filter_names();
    $titles = [
        "page" => __("Pages", DJS_EXTENSIONS_PLUGIN), "entry" => __("Entry pages", DJS_EXTENSIONS_PLUGIN), "channel" => __("Source", DJS_EXTENSIONS_PLUGIN),
        "ref" => __("Referring websites", DJS_EXTENSIONS_PLUGIN), "campaign" => __("Campaigns", DJS_EXTENSIONS_PLUGIN), "country" => __("Countries", DJS_EXTENSIONS_PLUGIN),
        "lang" => __("Languages", DJS_EXTENSIONS_PLUGIN), "device" => __("Devices", DJS_EXTENSIONS_PLUGIN), "browser" => __("Browsers", DJS_EXTENSIONS_PLUGIN),
        "os" => __("Operating systems", DJS_EXTENSIONS_PLUGIN),
    ];
    echo '<div class="djs-stats__grid">';
    foreach ($titles as $dim => $title) {
        $limit = djs_stats_limit("m-" . $dim);
        $rows = [];
        foreach (djs_stats_month_rows($dim, $period, $limit) as $row) {
            $visits = (int) $row["visits"];
            $views = (int) $row["views"];
            $rows[] = [
                "label" => in_array($dim, ["page", "entry"], true) ? (string) $row["k"] : djs_stats_label($dim, (string) $row["k"]),
                "n" => $dim === "page" ? $views : $visits,
                "cells" => $dim === "page"
                    ? [number_format_i18n($views), number_format_i18n($visits), djs_stats_duration($views ? (int) $row["seconds"] / $views : 0)]
                    : [number_format_i18n($visits), djs_stats_percent((int) $row["bounces"], $visits), djs_stats_duration($visits ? (int) $row["seconds"] / $visits : 0)],
            ];
        }
        $head = $dim === "page"
            ? [__("Page", DJS_EXTENSIONS_PLUGIN), __("Views", DJS_EXTENSIONS_PLUGIN), __("Visits", DJS_EXTENSIONS_PLUGIN), __("Avg. time", DJS_EXTENSIONS_PLUGIN)]
            : [$names[$dim], __("Visits", DJS_EXTENSIONS_PLUGIN), __("Bounce rate", DJS_EXTENSIONS_PLUGIN), __("Avg. duration", DJS_EXTENSIONS_PLUGIN)];
        // "Alle anzeigen" bleibt in dieser Ansicht und beim gewaehlten Abschnitt
        $more = ["page" => "djs-stats", "view" => "months", "by" => $years ? "year" : "month", "period" => $period === "" ? null : $period];
        echo djs_stats_render_table("m-" . $dim, $title, $head, $rows, $more, $limit); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    echo "</div>";

    // Aus Jetpack uebernommene Einzelheiten (stats-jetpack.php) - eigene Tabellen, nie addiert
    $more = ["page" => "djs-stats", "view" => "months", "by" => $years ? "year" : "month", "period" => $period === "" ? null : $period];
    djs_stats_jetpack_tables(static fn(string $dim, int $limit): array => array_column(djs_stats_month_rows($dim, $period, $limit), "views", "k"), $more);
}

// Tabellen "Laut Jetpack": Seiten, Verweise, Laender und Suchbegriffe eines Abschnitts.
// $rows(Auswertung, Hoechstzahl) liefert [Schluessel => Aufrufe], $more die Adresse fuer "Alle anzeigen".
function djs_stats_jetpack_tables(callable $rows, array $more): void {
    $names = djs_stats_filter_names();
    $titles = [
        "jp-page" => [__("Pages (Jetpack)", DJS_EXTENSIONS_PLUGIN), __("Page", DJS_EXTENSIONS_PLUGIN)],
        "jp-ref" => [__("Referring websites (Jetpack)", DJS_EXTENSIONS_PLUGIN), $names["ref"]],
        "jp-country" => [__("Countries (Jetpack)", DJS_EXTENSIONS_PLUGIN), $names["country"]],
        "jp-search" => [__("Search terms (Jetpack)", DJS_EXTENSIONS_PLUGIN), __("Search term", DJS_EXTENSIONS_PLUGIN)],
    ];
    $tables = "";
    foreach ($titles as $dim => [$title, $column]) {
        $limit = djs_stats_limit("m-" . $dim);
        $list = [];
        foreach ($rows($dim, $limit) as $key => $views) {
            $list[] = [
                "label" => $dim === "jp-country" ? djs_stats_label("country", (string) $key) : (string) $key,
                "n" => (int) $views,
                "cells" => [number_format_i18n((int) $views)],
            ];
        }
        if ($list) {
            $tables .= djs_stats_render_table("m-" . $dim, $title, [$column, __("Views", DJS_EXTENSIONS_PLUGIN)], $list, $more, $limit);
        }
    }
    if ($tables !== "") {
        echo "<h2>" . esc_html__("According to Jetpack", DJS_EXTENSIONS_PLUGIN) . '</h2><p class="description">' . esc_html__("Taken over from Jetpack: page views of the visitors who consented, per page, referring website, country and search term. Jetpack keeps these details for a few years only; they are not added to the figures above.", DJS_EXTENSIONS_PLUGIN) . "</p>";
        echo '<div class="djs-stats__grid">' . $tables . "</div>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}

// Gehoert ein verweisender Host zum Netzwerk? $own: [Domain => true]. Dazu zaehlen die Domains
// selbst, ihre Subdomains und Googles AMP-Kopien der eigenen Seiten
// ("daniel--schuppelius-de.cdn.ampproject.org": Punkt wird "-", Bindestrich wird "--").
function djs_stats_network_own_host(string $host, array $own): bool {
    $suffix = ".cdn.ampproject.org";
    if (strlen($host) > strlen($suffix) && substr($host, -strlen($suffix)) === $suffix) {
        $label = substr($host, 0, -strlen($suffix));
        $host = str_replace("\0", "-", str_replace("-", ".", str_replace("--", "\0", $label)));
    }
    foreach ($own as $domain => $unused) {
        $domain = (string) $domain;
        if ($domain !== "" && ($host === $domain || substr($host, -strlen($domain) - 1) === "." . $domain)) {
            return true;
        }
    }
    return false;
}

// Aus Jetpack uebernommene Einzelheiten aller Seiten zusammen: [Schluessel => Aufrufe].
// Seiten tragen die Domain davor, Verweise, Laender und Suchbegriffe werden addiert.
// Verweise von den eigenen Domains des Netzwerks, ihren Subdomains und AMP-Kopien bleiben weg -
// das sind Klicks zwischen den eigenen Seiten, keine fremden Verweise.
function djs_stats_network_jetpack_rows(array $sites, string $dim, string $period, int $limit): array {
    global $wpdb;
    $sum = [];
    $own = [];
    if ($dim === "jp-ref") {
        foreach (get_sites(["number" => 500]) as $site) {
            $own[djs_stats_jetpack_host("https://" . $site->domain . "/")] = true;
        }
    }
    foreach ($sites as $site) {
        if (empty($site["table"])) {
            continue;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT k, SUM(views) views FROM " . djs_stats_table("months", (int) $site["id"]) . " WHERE dim = %s AND month LIKE %s GROUP BY k ORDER BY views DESC, k LIMIT 2000", $dim, $wpdb->esc_like($period) . "%"), ARRAY_A) as $row) {
            $key = $dim === "jp-page" ? $site["name"] . $row["k"] : (string) $row["k"];
            if ($own && djs_stats_network_own_host($key, $own)) {
                continue;
            }
            $sum[$key] = ($sum[$key] ?? 0) + (int) $row["views"];
        }
    }
    arsort($sum);
    return array_slice($sum, 0, $limit, true);
}

// Netzwerk: Monate bzw. Jahre aller Seiten, gestapelt
function djs_stats_network_months(): void {
    global $wpdb;
    $request = djs_stats_months_request();
    $years = $request["years"];
    $base = add_query_arg(["page" => "djs-stats-network", "view" => "months"], network_admin_url("index.php"));
    echo '<p class="djs-stats__filters">' . djs_stats_months_switch($base, $years) . '<span class="description">' . esc_html__("Monthly summaries of the sites, updated daily.", DJS_EXTENSIONS_PLUGIN) . "</span></p>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    $sites = [];
    $periods = [];
    foreach (get_sites(["number" => 500, "deleted" => 0, "archived" => 0, "spam" => 0, "orderby" => "id"]) as $site) {
        $blog_id = (int) $site->blog_id;
        // Seiten ohne eigene Statistik bleiben dabei, wenn Jetpack fuer sie Zahlen hat
        $table = djs_stats_table("months", $blog_id);
        $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table))) === $table;
        $totals = $exists ? djs_stats_month_totals($years, $blog_id) : [];
        $sites[$blog_id] = [
            "name" => $site->domain . ($site->path !== "/" ? untrailingslashit($site->path) : ""),
            "url" => add_query_arg(["page" => "djs-stats", "view" => "months", "by" => $years ? "year" : "month"], get_admin_url($blog_id, "index.php")),
            "id" => $blog_id,
            "table" => $exists,
            "totals" => $totals,
            "jetpack" => [],
        ];
        $periods += array_fill_keys(array_keys($totals), true);
    }
    // Vergleich mit Jetpack: Summe der Seiten je Abschnitt, auch fuer die Zeit vor der eigenen Statistik
    $jetpack = [];
    foreach (djs_stats_jetpack_network(array_keys($sites), $years ? "year" : "month", $years ? 15 : 36, wp_date("Y-m-d")) as $blog_id => $rows) {
        foreach ($rows as $period => $views) {
            if ($views > 0) {
                $sites[$blog_id]["jetpack"][(string) $period] = $views;
                $jetpack[(string) $period] = ($jetpack[(string) $period] ?? 0) + $views;
                $periods[(string) $period] = true;
            }
        }
    }
    $sites = array_values(array_filter($sites, static fn(array $site): bool => $site["totals"] || $site["jetpack"]));
    if (!$periods) {
        echo "<p>" . esc_html__("No data yet.", DJS_EXTENSIONS_PLUGIN) . "</p>";
        return;
    }
    krsort($periods);
    $shown = array_reverse(array_map("strval", array_keys($years ? $periods : array_slice($periods, 0, 36, true))));
    // Farben fuer acht Reihen: Seiten in fester Reihenfolge, ab der achten zusammengefasst
    $series = [];
    foreach ($sites as $i => $site) {
        $slot = count($sites) > 8 && $i >= 7 ? 7 : $i;
        $series[$slot]["name"] = $slot === 7 && count($sites) > 8 ? __("Other sites", DJS_EXTENSIONS_PLUGIN) : $site["name"];
        foreach ($shown as $n => $period) {
            $series[$slot]["data"][$n] = ($series[$slot]["data"][$n] ?? 0) + ($site["totals"][$period]["views"] ?? 0);
        }
    }
    $values = array_column($series, "data");
    $legend = array_column($series, "name");
    if ($jetpack) {
        $values[] = array_map(static fn(string $period): int => (int) ($jetpack[$period] ?? 0), $shown);
        $legend[] = __("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN);
    }
    echo '<div class="djs-stats__chart djs-stats__chart--main">' . djs_stats_chart([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        "type" => $jetpack ? "combo" : "bar",
        "lines" => $jetpack ? (string) count($values) : "",
        "stacked" => "1",
        "labels" => wp_json_encode(array_map(static fn(string $period): string => strlen($period) === 7 ? date_i18n("M Y", strtotime($period . "-01 UTC")) : $period, $shown)),
        "values" => wp_json_encode($values),
        "series" => wp_json_encode($legend),
        "title" => __("Page views of all sites", DJS_EXTENSIONS_PLUGIN),
        "height" => "22rem",
    ]) . ($jetpack ? djs_stats_jetpack_note() : "") . "</div>";

    // Tabelle: je Abschnitt die Seitenaufrufe der Seiten und die Summe
    $head = [$years ? __("Year", DJS_EXTENSIONS_PLUGIN) : __("Month", DJS_EXTENSIONS_PLUGIN)];
    foreach ($sites as $site) {
        $head[] = $site["name"];
    }
    $head[] = __("All sites", DJS_EXTENSIONS_PLUGIN);
    if ($jetpack) {
        $head[] = __("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN);
    }
    $starred = false;
    $rows = [];
    foreach (array_keys($periods) as $period) {
        $period = (string) $period;
        $cells = [];
        $sum = 0;
        foreach ($sites as $site) {
            $views = (int) ($site["totals"][$period]["views"] ?? 0);
            $sum += $views;
            // ohne eigene Zahl: die von Jetpack, gekennzeichnet und nicht in der Summe
            if ($views === 0 && isset($site["jetpack"][$period])) {
                $cells[] = number_format_i18n($site["jetpack"][$period]) . " *";
                $starred = true;
            } else {
                $cells[] = number_format_i18n($views);
            }
        }
        $cells[] = number_format_i18n($sum);
        if ($jetpack) {
            $cells[] = isset($jetpack[$period]) ? number_format_i18n($jetpack[$period]) : "–";
        }
        $rows[] = [
            "label" => djs_stats_period_label($period),
            "url" => add_query_arg(["by" => $years ? "year" : "month", "period" => $period], $base) . "#djs-stats-period",
            "n" => $sum,
            "cells" => $cells,
        ];
    }
    echo '<div class="djs-stats__grid djs-stats__grid--single">' . djs_stats_render_table("periods", __("Page views", DJS_EXTENSIONS_PLUGIN), $head, $rows, [], PHP_INT_MAX) . "</div>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    if ($starred) {
        echo '<p class="description">' . esc_html__("* according to Jetpack - nothing recorded or taken over here for this period; not part of the sum \"All sites\".", DJS_EXTENSIONS_PLUGIN) . "</p>";
    }
    echo '<p class="description">';
    foreach ($sites as $site) {
        echo '<a href="' . esc_url($site["url"]) . '">' . esc_html($site["name"]) . "</a> &nbsp; ";
    }
    echo "</p>";

    // Einzelheiten aus Jetpack fuer den gewaehlten Abschnitt (ohne Auswahl: alles), alle Seiten zusammen
    $period = $request["period"];
    echo '<h2 id="djs-stats-period">' . esc_html($period === "" ? __("All time", DJS_EXTENSIONS_PLUGIN) : djs_stats_period_label($period)) . "</h2>";
    if ($period !== "") {
        echo '<p><a class="button" href="' . esc_url(add_query_arg("by", $years ? "year" : "month", $base)) . '">' . esc_html__("Show all time", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
    }
    $more = ["base" => network_admin_url("index.php"), "page" => "djs-stats-network", "view" => "months", "by" => $years ? "year" : "month", "period" => $period === "" ? null : $period];
    djs_stats_jetpack_tables(static fn(string $dim, int $limit): array => djs_stats_network_jetpack_rows($sites, $dim, $period, $limit), $more);
}
