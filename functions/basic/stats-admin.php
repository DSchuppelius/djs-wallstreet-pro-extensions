<?php
/*
 * Created on   : Tue Dec 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-admin.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Auswertung der Besucherstatistik (stats.php): Dashboard > Besucherstatistik.
// Einstellungen: Einstellungen > Besucherstatistik.
//
// Alle Zahlen gelten fuer den gewaehlten Zeitraum und die gesetzten Filter. Ein Klick auf eine
// Zeile einer Tabelle setzt sie als Filter (Land, Seite, Herkunft ...), Filter lassen sich
// beliebig kombinieren. "Besucher" sind Tagesbesucher: Die Kennung wechselt taeglich, wer an
// zwei Tagen kommt, zaehlt deshalb zweimal.
// Die Diagramme zeichnet das Plugin DJS-Wallstreet-Pro AngularJS ([djs-chart]); ohne es bleibt
// es bei den Tabellen.

// Filter auf Spalten des Besuchs: Name in der Adresse => Spalte
const DJS_STATS_DIMS = [
    "channel" => "channel", "ref" => "ref_host", "campaign" => "campaign", "country" => "country", "device" => "device",
    "browser" => "browser", "os" => "os", "lang" => "lang", "entry" => "entry_path", "exit" => "exit_path",
];
// Leerer Wert in der Adresse (z. B. Land unbekannt)
const DJS_STATS_NONE = "-";

function djs_stats_capability(): string {
    return (string) apply_filters("djs_stats_capability", "manage_options");
}

add_action("admin_menu", static function (): void {
    $hook = add_dashboard_page(
        __("Visitor statistics", DJS_EXTENSIONS_PLUGIN),
        __("Visitor statistics", DJS_EXTENSIONS_PLUGIN),
        djs_stats_capability(),
        "djs-stats",
        "djs_stats_admin_page"
    );
    $GLOBALS["djs_stats_hooks"][] = $hook;
    add_action("load-" . $hook, "djs_stats_admin_load");
    // Einstellungen > Besucherstatistik
    $hook = add_options_page(
        __("Visitor statistics", DJS_EXTENSIONS_PLUGIN),
        __("Visitor statistics", DJS_EXTENSIONS_PLUGIN),
        "manage_options",
        "djs-stats-settings",
        "djs_stats_settings_page"
    );
    $GLOBALS["djs_stats_hooks"][] = $hook;
    add_action("load-" . $hook, "djs_stats_admin_load");
});

function djs_stats_settings_url(): string {
    return admin_url("options-general.php?page=djs-stats-settings");
}

add_action("admin_enqueue_scripts", static function (string $hook): void {
    if (!in_array($hook, $GLOBALS["djs_stats_hooks"] ?? [], true)) {
        return;
    }
    wp_enqueue_style("djs-stats-admin", DJS_EXTENSIONS_PLUGIN_ASSETS_PATH_URI . "css/stats-admin.css", [], extensions_asset_ver("css/stats-admin.css"));
    if (function_exists("djs_chart_shortcode") && defined("DJS_ANGULARJS_PLUGIN_ASSETS_PATH_URI") && defined("DJS_CHARTJS_VERSION")) {
        wp_enqueue_script("chartjs", DJS_ANGULARJS_PLUGIN_ASSETS_PATH_URI . "js/chartjs/chart.umd.min.js", [], DJS_CHARTJS_VERSION, true);
        wp_enqueue_script("djs-charts", DJS_ANGULARJS_PLUGIN_ASSETS_PATH_URI . "js/djs-charts.js", ["chartjs"], (string) @filemtime(DJS_ANGULARJS_PLUGIN_ASSETS_PATH . "js/djs-charts.js"), true);
        wp_enqueue_style("djs-charts", DJS_ANGULARJS_PLUGIN_ASSETS_PATH_URI . "css/charts.css", [], (string) @filemtime(DJS_ANGULARJS_PLUGIN_ASSETS_PATH . "css/charts.css"));
    }
});

/* -------------------------------------------------------------------------
 *  Filter
 * ---------------------------------------------------------------------- */

// Zeitraum und Filter aus der Adresse: ["range", "from", "to", "days", ...gesetzte Filter].
function djs_stats_filters(): array {
    // phpcs:disable WordPress.Security.NonceVerification.Recommended
    $get = static function (string $key): ?string {
        return isset($_GET[$key]) && is_string($_GET[$key]) && $_GET[$key] !== "" ? sanitize_text_field(wp_unslash($_GET[$key])) : null;
    };
    // phpcs:enable
    $today = wp_date("Y-m-d");
    $range = $get("range") ?? "30";
    $valid = static fn(?string $date): bool => $date !== null && (bool) preg_match("/^\\d{4}-\\d{2}-\\d{2}$/", $date) && strtotime($date) !== false;
    if ($range === "custom" && $valid($get("from")) && $valid($get("to"))) {
        $from = min($get("from"), $get("to"));
        $to = min(max($get("from"), $get("to")), $today);
        // Einzelne Besuche gibt es nur fuer die Aufbewahrungsdauer (aeltere stehen unter "Monate und
        // Jahre") - die Spanne endet dort. Sonst liefe die Schleife je Tag bei 1000-01-01 bis
        // 9999-12-31 Millionen Mal.
        $oldest = gmdate("Y-m-d", strtotime($to . " UTC") - (djs_stats_settings()["retention"] - 1) * DAY_IN_SECONDS);
        $from = min(max($from, $oldest), $to);
    } elseif ($range === "today") {
        $from = $to = $today;
    } elseif ($range === "yesterday") {
        $from = $to = wp_date("Y-m-d", time() - DAY_IN_SECONDS);
    } else {
        $range = in_array($range, ["7", "30", "90", "365"], true) ? $range : "30";
        $to = $today;
        $from = gmdate("Y-m-d", strtotime($today . " UTC") - ((int) $range - 1) * DAY_IN_SECONDS);
    }
    $f = [
        "range" => $range,
        "from" => $from,
        "to" => $to,
        "days" => (int) round((strtotime($to . " UTC") - strtotime($from . " UTC")) / DAY_IN_SECONDS) + 1,
    ];
    foreach (array_keys(DJS_STATS_DIMS) as $key) {
        if ($get($key) !== null) {
            $f[$key] = $get($key) === DJS_STATS_NONE ? "" : $get($key);
        }
    }
    if ($get("page_path") !== null) {
        $f["page_path"] = $get("page_path");
    }
    if (in_array($get("depth"), ["1", "2", "3", "6", "multi"], true)) {
        $f["depth"] = $get("depth");
    }
    if (in_array($get("dur"), ["a", "b", "c", "d"], true)) {
        $f["dur"] = $get("dur");
    }
    if ($get("auto") === "1") {
        $f["auto"] = "1";
    }
    return $f;
}

// Namen der Filter, die ausser dem Zeitraum gesetzt sein koennen
function djs_stats_filter_keys(): array {
    return array_merge(array_keys(DJS_STATS_DIMS), ["page_path", "depth", "dur", "auto"]);
}

// Adresse der Auswertung mit den Filtern aus $f, geaendert um $change (null entfernt einen Filter).
function djs_stats_url(array $f, array $change = []): string {
    $args = ["page" => "djs-stats", "range" => $f["range"]];
    if ($f["range"] === "custom") {
        $args["from"] = $f["from"];
        $args["to"] = $f["to"];
    }
    foreach (djs_stats_filter_keys() as $key) {
        if (isset($f[$key])) {
            $args[$key] = $f[$key];
        }
    }
    foreach ($change as $key => $value) {
        if ($value === null) {
            unset($args[$key]);
        } else {
            $args[$key] = $value;
        }
    }
    foreach ($args as $key => $value) {
        $args[$key] = $value === "" ? DJS_STATS_NONE : rawurlencode((string) $value);
    }
    return add_query_arg($args, admin_url("index.php"));
}

// Bedingung fuer die Abfragen: [SQL, Werte]. v = Besuche, p = Aufrufe (nur mit $views im FROM).
function djs_stats_cond(array $f, bool $views = false): array {
    // automatisierte Besuche (stats.php) zaehlen nicht mit - ausser sie sind gefragt
    $sql = ["v.day BETWEEN %s AND %s", isset($f["auto"]) ? djs_stats_auto_sql("v") : djs_stats_human_sql("v")];
    $args = [$f["from"], $f["to"]];
    foreach (DJS_STATS_DIMS as $key => $column) {
        if (isset($f[$key])) {
            $sql[] = "v.$column = %s";
            $args[] = $f[$key];
        }
    }
    $depth = ["1" => "v.views = 1", "2" => "v.views = 2", "3" => "v.views BETWEEN 3 AND 5", "6" => "v.views >= 6", "multi" => "v.views > 1"];
    if (isset($f["depth"])) {
        $sql[] = $depth[$f["depth"]];
    }
    $dur = ["a" => "v.seconds < 10", "b" => "v.seconds BETWEEN 10 AND 59", "c" => "v.seconds BETWEEN 60 AND 299", "d" => "v.seconds >= 300"];
    if (isset($f["dur"])) {
        $sql[] = $dur[$f["dur"]];
    }
    if (isset($f["page_path"])) {
        $sql[] = $views ? "p.path = %s" : "EXISTS (SELECT 1 FROM " . djs_stats_table("views") . " px WHERE px.visit_id = v.id AND px.path = %s)";
        $args[] = $f["page_path"];
    }
    return [implode(" AND ", $sql), $args];
}

/* -------------------------------------------------------------------------
 *  Abfragen
 * ---------------------------------------------------------------------- */

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

function djs_stats_from(bool $views): string {
    $visits = djs_stats_table("visits") . " v";
    return $views ? djs_stats_table("views") . " p JOIN $visits ON v.id = p.visit_id" : $visits;
}

// Kennzahlen: visits, visitors, views, bounces, seconds
function djs_stats_totals(array $f): array {
    global $wpdb;
    [$where, $args] = djs_stats_cond($f);
    $row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) visits, COUNT(DISTINCT v.hash) visitors, COALESCE(SUM(v.views), 0) views, COALESCE(SUM(v.views = 1), 0) bounces, COALESCE(SUM(v.seconds), 0) seconds FROM " . djs_stats_from(false) . " WHERE $where", $args), ARRAY_A);
    $row = array_map("intval", is_array($row) ? $row : ["visits" => 0, "visitors" => 0, "views" => 0, "bounces" => 0, "seconds" => 0]);
    if (isset($f["page_path"])) {
        // mit Seitenfilter: nur die Aufrufe dieser Seite, nicht alle Aufrufe der Besuche
        [$where, $args] = djs_stats_cond($f, true);
        $row["views"] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . djs_stats_from(true) . " WHERE $where", $args));
    }
    return $row;
}

// Verlauf: je Tag (bei einem einzelnen Tag je Stunde) ["label", "visitors", "visits", "views", "auto"].
// auto = Aufrufe der automatisierten Besuche (stats.php), die in den uebrigen Werten fehlen.
function djs_stats_series(array $f): array {
    global $wpdb;
    $hourly = $f["days"] === 1;
    [$where, $args] = djs_stats_cond($f);
    $bucket = $hourly ? "HOUR(v.started)" : "v.day";
    $rows = $wpdb->get_results($wpdb->prepare("SELECT $bucket b, COUNT(*) visits, COUNT(DISTINCT v.hash) visitors FROM " . djs_stats_from(false) . " WHERE $where GROUP BY b", $args), OBJECT_K);
    [$where, $args] = djs_stats_cond($f, true);
    $bucket = $hourly ? "HOUR(p.ts)" : "v.day";
    $views = $wpdb->get_results($wpdb->prepare("SELECT $bucket b, COUNT(*) views FROM " . djs_stats_from(true) . " WHERE $where GROUP BY b", $args), OBJECT_K);
    $auto = [];
    if (!isset($f["auto"])) {
        [$where, $args] = djs_stats_cond(["auto" => "1"] + $f, true);
        $auto = $wpdb->get_results($wpdb->prepare("SELECT $bucket b, COUNT(*) views FROM " . djs_stats_from(true) . " WHERE $where GROUP BY b", $args), OBJECT_K);
    }
    $series = [];
    $add = static function (string $key, string $label) use (&$series, $rows, $views, $auto): void {
        $series[] = ["label" => $label, "visitors" => (int) ($rows[$key]->visitors ?? 0), "visits" => (int) ($rows[$key]->visits ?? 0), "views" => (int) ($views[$key]->views ?? 0), "auto" => (int) ($auto[$key]->views ?? 0)];
    };
    if ($hourly) {
        for ($hour = 0; $hour < 24; $hour++) {
            $add((string) $hour, sprintf("%02d:00", $hour));
        }
        return $series;
    }
    $format = $f["days"] > 300 ? "M Y" : "j. M";
    for ($time = strtotime($f["from"] . " UTC"), $end = strtotime($f["to"] . " UTC"); $time <= $end; $time += DAY_IN_SECONDS) {
        $add(gmdate("Y-m-d", $time), $f["days"] > 300 ? gmdate("j.n.", $time) : date_i18n($format, $time));
    }
    return $series;
}

// Aufrufe je Stunde des Tages (0-23) ueber den ganzen Zeitraum
function djs_stats_hours(array $f): array {
    global $wpdb;
    [$where, $args] = djs_stats_cond($f, true);
    $rows = $wpdb->get_results($wpdb->prepare("SELECT HOUR(p.ts) b, COUNT(*) views FROM " . djs_stats_from(true) . " WHERE $where GROUP BY b", $args), OBJECT_K);
    $hours = [];
    for ($hour = 0; $hour < 24; $hour++) {
        $hours[] = (int) ($rows[$hour]->views ?? 0);
    }
    return $hours;
}

// Besuche nach einer Spalte bzw. einem Ausdruck: Zeilen mit k, visits, views, bounces, seconds
function djs_stats_by(array $f, string $expression, int $limit, string $order = "visits DESC, k"): array {
    global $wpdb;
    [$where, $args] = djs_stats_cond($f);
    $args[] = $limit;
    return (array) $wpdb->get_results($wpdb->prepare("SELECT $expression k, COUNT(*) visits, SUM(v.views) views, SUM(v.views = 1) bounces, SUM(v.seconds) seconds FROM " . djs_stats_from(false) . " WHERE $where GROUP BY k ORDER BY $order LIMIT %d", $args), ARRAY_A);
}

// Aufrufe nach Seite (oder Suchbegriff): Zeilen mit k, post_id, views, visits, seconds, scroll
function djs_stats_pages(array $f, string $kind, int $limit): array {
    global $wpdb;
    [$where, $args] = djs_stats_cond($f, true);
    $column = $kind === "search" ? "p.term" : "p.path";
    $where .= $kind === "search" ? " AND p.kind = 'search' AND p.term <> ''" : ($kind === "404" ? " AND p.kind = '404'" : " AND p.kind <> '404'");
    $args[] = $limit;
    return (array) $wpdb->get_results($wpdb->prepare("SELECT $column k, MAX(p.post_id) post_id, COUNT(*) views, COUNT(DISTINCT p.visit_id) visits, AVG(NULLIF(p.seconds, 0)) seconds, AVG(NULLIF(p.scroll, 0)) scroll FROM " . djs_stats_from(true) . " WHERE $where GROUP BY k ORDER BY views DESC, k LIMIT %d", $args), ARRAY_A);
}

// phpcs:enable

/* -------------------------------------------------------------------------
 *  Beschriftungen
 * ---------------------------------------------------------------------- */

function djs_stats_duration(float $seconds): string {
    $seconds = (int) round($seconds);
    return $seconds < 60 ? sprintf("%d s", $seconds) : sprintf("%d:%02d min", intdiv($seconds, 60), $seconds % 60);
}

function djs_stats_percent(float $part, float $whole): string {
    return $whole > 0 ? number_format_i18n(100 * $part / $whole, 1) . " %" : "–";
}

function djs_stats_fixed_labels(string $key): array {
    switch ($key) {
        case "channel":
            return [
                "direct" => __("Direct / unknown", DJS_EXTENSIONS_PLUGIN), "search" => __("Search engines", DJS_EXTENSIONS_PLUGIN),
                "social" => __("Social networks", DJS_EXTENSIONS_PLUGIN), "ai" => __("AI assistants", DJS_EXTENSIONS_PLUGIN),
                "link" => __("Other websites", DJS_EXTENSIONS_PLUGIN), "campaign" => __("Campaigns", DJS_EXTENSIONS_PLUGIN),
            ];
        case "device":
            return ["desktop" => __("Desktop", DJS_EXTENSIONS_PLUGIN), "mobile" => __("Phone", DJS_EXTENSIONS_PLUGIN), "tablet" => __("Tablet", DJS_EXTENSIONS_PLUGIN)];
        case "depth":
            return [
                "1" => __("1 page (bounce)", DJS_EXTENSIONS_PLUGIN), "2" => __("2 pages", DJS_EXTENSIONS_PLUGIN), "3" => __("3 to 5 pages", DJS_EXTENSIONS_PLUGIN),
                "6" => __("6 pages and more", DJS_EXTENSIONS_PLUGIN), "multi" => __("With further pages", DJS_EXTENSIONS_PLUGIN),
            ];
        case "dur":
            return [
                "a" => __("Under 10 seconds", DJS_EXTENSIONS_PLUGIN), "b" => __("10 to 59 seconds", DJS_EXTENSIONS_PLUGIN),
                "c" => __("1 to 5 minutes", DJS_EXTENSIONS_PLUGIN), "d" => __("Over 5 minutes", DJS_EXTENSIONS_PLUGIN),
            ];
        case "auto":
            return ["1" => __("only these", DJS_EXTENSIONS_PLUGIN)];
    }
    return [];
}

// Anzeige eines Filterwerts
function djs_stats_label(string $key, string $value): string {
    $fixed = djs_stats_fixed_labels($key);
    if (isset($fixed[$value])) {
        return $fixed[$value];
    }
    if ($key === "country") {
        return djs_stats_country_name($value);
    }
    if ($key === "ref" && $value === "") {
        return __("No referring website", DJS_EXTENSIONS_PLUGIN);
    }
    if ($key === "campaign" && $value === "") {
        return __("No campaign", DJS_EXTENSIONS_PLUGIN);
    }
    if ($value === "") {
        return __("Unknown", DJS_EXTENSIONS_PLUGIN);
    }
    if ($key === "lang" && class_exists("Locale")) {
        $name = (string) Locale::getDisplayLanguage($value, str_replace("_", "-", get_user_locale()));
        return $name !== "" ? $name : $value;
    }
    return $value;
}

function djs_stats_filter_names(): array {
    return [
        "channel" => __("Source", DJS_EXTENSIONS_PLUGIN), "ref" => __("Referring website", DJS_EXTENSIONS_PLUGIN), "campaign" => __("Campaign", DJS_EXTENSIONS_PLUGIN),
        "country" => __("Country", DJS_EXTENSIONS_PLUGIN), "device" => __("Device", DJS_EXTENSIONS_PLUGIN), "browser" => __("Browser", DJS_EXTENSIONS_PLUGIN),
        "os" => __("Operating system", DJS_EXTENSIONS_PLUGIN), "lang" => __("Language", DJS_EXTENSIONS_PLUGIN), "entry" => __("Entry page", DJS_EXTENSIONS_PLUGIN),
        "exit" => __("Exit page", DJS_EXTENSIONS_PLUGIN), "page_path" => __("Page", DJS_EXTENSIONS_PLUGIN), "depth" => __("Pages per visit", DJS_EXTENSIONS_PLUGIN),
        "dur" => __("Visit duration", DJS_EXTENSIONS_PLUGIN), "auto" => __("Automated visits", DJS_EXTENSIONS_PLUGIN),
    ];
}

/* -------------------------------------------------------------------------
 *  Einstellungen speichern, CSV
 * ---------------------------------------------------------------------- */

function djs_stats_admin_load(): void {
    global $wpdb;
    if (isset($_POST["djs_stats_action"]) && current_user_can("manage_options") && check_admin_referer("djs_stats_settings")) {
        $action = sanitize_key(wp_unslash($_POST["djs_stats_action"]));
        $notice = "saved";
        if ($action === "save") {
            update_option(DJS_STATS_OPTION, [
                "enabled" => !empty($_POST["enabled"]),
                "retention" => max(7, min(3650, absint($_POST["retention"] ?? 400))),
                "geo" => !empty($_POST["geo"]),
                "dnt" => !empty($_POST["dnt"]),
                "public" => !empty($_POST["public"]),
            ]);
            if (!empty($_POST["enabled"]) && !empty($_POST["geo"]) && !djs_stats_geo_ready()) {
                $notice = djs_stats_geo_update(true) === "" ? "saved" : "geo-failed";
            }
        } elseif ($action === "jetpack") {
            djs_stats_jetpack_job_start([get_current_blog_id()], djs_stats_settings_url(), false);
        } elseif ($action === "geo") {
            $notice = djs_stats_geo_update(true) === "" ? "geo-loaded" : "geo-failed";
        } elseif ($action === "erase" && get_option(DJS_STATS_DB_OPTION) === DJS_STATS_DB) {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query("TRUNCATE TABLE " . djs_stats_table("views"));
            $wpdb->query("TRUNCATE TABLE " . djs_stats_table("visits"));
            $wpdb->query("TRUNCATE TABLE " . djs_stats_table("months"));
            delete_option(DJS_STATS_ROLLUP_OPTION);
            // phpcs:enable
            $notice = "erased";
        }
        wp_safe_redirect(add_query_arg("djs_notice", $notice, djs_stats_settings_url()));
        exit;
    }
    if (isset($_GET["djs_export"]) && current_user_can(djs_stats_capability()) && check_admin_referer("djs_stats_export") && get_option(DJS_STATS_DB_OPTION) === DJS_STATS_DB) {
        $f = djs_stats_filters();
        [$where, $args] = djs_stats_cond($f);
        $columns = ["started", "views", "seconds", "entry_path", "exit_path", "channel", "ref_host", "campaign", "country", "device", "browser", "os", "lang"];
        nocache_headers();
        header("Content-Type: text/csv; charset=utf-8");
        header('Content-Disposition: attachment; filename="visits-' . $f["from"] . "_" . $f["to"] . '.csv"');
        $out = fopen("php://output", "w");
        fputcsv($out, $columns, ";", '"', "");
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT v." . implode(", v.", $columns) . " FROM " . djs_stats_from(false) . " WHERE $where ORDER BY v.id LIMIT 200000", $args), ARRAY_N) as $row) {
            // Werte von aussen (Adressen, Kampagnen) duerfen in der Tabellenkalkulation keine Formel werden
            fputcsv($out, array_map(static fn($cell) => preg_match("/^[=+\\-@\\t\\r]/", (string) $cell) ? "'" . $cell : $cell, $row), ";", '"', "");
        }
        exit;
    }
}

/* -------------------------------------------------------------------------
 *  Seite
 * ---------------------------------------------------------------------- */

function djs_stats_chart(array $atts): string {
    return function_exists("djs_chart_shortcode") && wp_script_is("djs-charts", "enqueued") ? djs_chart_shortcode($atts) : "";
}

// Tabelle einer Auswertung. $rows: ["label", "hint", "url", "n", "cells" => [...]] - "n" bestimmt den Balken.
function djs_stats_render_table(string $id, string $title, array $head, array $rows, array $f, int $limit): string {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $more = isset($_GET["more"]) && $_GET["more"] === $id;
    // $f["base"]: Adresse der Ansicht, wenn sie nicht im Dashboard der Seite liegt (Netzwerk)
    $base = (string) ($f["base"] ?? admin_url("index.php"));
    unset($f["base"]);
    $link = static function (?string $more) use ($f, $id, $base): string {
        $url = isset($f["range"])
            ? djs_stats_url($f, $more === null ? [] : ["more" => $more])
            : add_query_arg(array_filter($f + ["more" => $more], static fn($value): bool => $value !== null), $base);
        return $url . "#djs-stats-" . $id;
    };
    $html = '<section class="djs-stats__card' . ($more ? " djs-stats__card--wide" : "") . '" id="djs-stats-' . esc_attr($id) . '"><h2>' . esc_html($title) . "</h2>";
    if (!$rows) {
        return $html . '<p class="djs-stats__empty">' . esc_html__("No data for this period.", DJS_EXTENSIONS_PLUGIN) . "</p></section>";
    }
    $max = max(1, max(array_column($rows, "n")));
    $html .= '<table class="djs-stats__table"><thead><tr>';
    foreach ($head as $i => $label) {
        $html .= "<th" . ($i ? ' class="num"' : "") . ">" . esc_html($label) . "</th>";
    }
    $html .= "</tr></thead><tbody>";
    foreach ($rows as $row) {
        $label = esc_html($row["label"]);
        if (!empty($row["url"])) {
            $label = '<a href="' . esc_url($row["url"]) . '">' . $label . "</a>";
        }
        if (!empty($row["hint"])) {
            $label .= '<small>' . esc_html($row["hint"]) . "</small>";
        }
        $html .= '<tr><td class="djs-stats__name" style="--share:' . round(100 * $row["n"] / $max, 1) . '%">' . $label . "</td>";
        foreach ($row["cells"] as $cell) {
            $html .= '<td class="num">' . esc_html($cell) . "</td>";
        }
        $html .= "</tr>";
    }
    $html .= "</tbody></table>";
    if ($more) {
        $html .= '<p class="djs-stats__more"><a href="' . esc_url($link(null)) . '">' . esc_html__("Show less", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
    } elseif (count($rows) >= $limit) {
        $html .= '<p class="djs-stats__more"><a href="' . esc_url($link($id)) . '">' . esc_html__("Show all", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
    }
    return $html . "</section>";
}

function djs_stats_limit(string $id): int {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    return isset($_GET["more"]) && $_GET["more"] === $id ? 500 : 10;
}

// Tabelle "Besuche nach <Filter>"
function djs_stats_dim_table(array $f, string $key, string $title, ?string $expression = null, string $order = "visits DESC, k"): string {
    $limit = djs_stats_limit($key);
    $rows = [];
    $total = 0;
    $data = djs_stats_by($f, $expression ?? "v." . DJS_STATS_DIMS[$key], $limit, $order);
    foreach ($data as $row) {
        $total += (int) $row["visits"];
    }
    foreach ($data as $row) {
        $visits = (int) $row["visits"];
        $path = in_array($key, ["entry", "exit"], true);
        $rows[] = [
            "label" => $path ? (string) $row["k"] : djs_stats_label($key, (string) $row["k"]),
            "url" => djs_stats_url($f, [$key => (string) $row["k"], "more" => null]),
            "n" => $visits,
            "cells" => [
                number_format_i18n($visits),
                $key === "exit" ? djs_stats_percent($visits, $total) : djs_stats_percent((int) $row["bounces"], $visits),
                djs_stats_duration($visits ? (int) $row["seconds"] / $visits : 0),
            ],
        ];
    }
    $head = [djs_stats_filter_names()[$key], __("Visits", DJS_EXTENSIONS_PLUGIN), $key === "exit" ? __("Share", DJS_EXTENSIONS_PLUGIN) : __("Bounce rate", DJS_EXTENSIONS_PLUGIN), __("Avg. duration", DJS_EXTENSIONS_PLUGIN)];
    return djs_stats_render_table($key, $title, $head, $rows, $f, $limit);
}

function djs_stats_page_table(array $f, string $kind, string $id, string $title): string {
    $limit = djs_stats_limit($id);
    $rows = [];
    foreach (djs_stats_pages($f, $kind, $limit) as $row) {
        $cells = [number_format_i18n((int) $row["views"]), number_format_i18n((int) $row["visits"])];
        if ($kind === "") {
            $cells[] = $row["seconds"] === null ? "–" : djs_stats_duration((float) $row["seconds"]);
            $cells[] = $row["scroll"] === null ? "–" : number_format_i18n((float) $row["scroll"]) . " %";
        }
        $rows[] = [
            "label" => (string) $row["k"],
            "hint" => $kind === "" && (int) $row["post_id"] > 0 ? html_entity_decode((string) get_the_title((int) $row["post_id"]), ENT_QUOTES, "UTF-8") : "",
            "url" => $kind === "search" ? "" : djs_stats_url($f, ["page_path" => (string) $row["k"], "more" => null]),
            "n" => (int) $row["views"],
            "cells" => $cells,
        ];
    }
    $head = [$kind === "search" ? __("Search term", DJS_EXTENSIONS_PLUGIN) : __("Page", DJS_EXTENSIONS_PLUGIN), __("Views", DJS_EXTENSIONS_PLUGIN), __("Visits", DJS_EXTENSIONS_PLUGIN)];
    if ($kind === "") {
        $head[] = __("Avg. time", DJS_EXTENSIONS_PLUGIN);
        $head[] = __("Avg. scroll depth", DJS_EXTENSIONS_PLUGIN);
    }
    return djs_stats_render_table($id, $title, $head, $rows, $f, $limit);
}

function djs_stats_tile(string $label, string $value, ?float $now, ?float $before, string $hint = ""): string {
    $delta = "";
    if ($now !== null && $before !== null && $before > 0) {
        $change = 100 * ($now - $before) / $before;
        /* translators: %s: Veraenderung in Prozent mit Vorzeichen */
        $delta = '<span class="djs-stats__delta">' . esc_html(sprintf(__("%s vs. previous period", DJS_EXTENSIONS_PLUGIN), ($change > 0 ? "▲ +" : ($change < 0 ? "▼ −" : "± ")) . number_format_i18n(abs($change), 1) . " %")) . "</span>";
    }
    return '<div class="djs-stats__tile"' . ($hint !== "" ? ' title="' . esc_attr($hint) . '"' : "") . '><span class="djs-stats__tile-label">' . esc_html($label) . '</span><strong>' . esc_html($value) . "</strong>" . $delta . "</div>";
}

// Reiter "Auswertung" / "Monate und Jahre"
function djs_stats_tabs(string $base): bool {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $months = isset($_GET["view"]) && $_GET["view"] === "months";
    echo '<nav class="nav-tab-wrapper djs-stats__tabs">';
    echo '<a class="nav-tab' . ($months ? "" : " nav-tab-active") . '" href="' . esc_url($base) . '">' . esc_html__("Evaluation", DJS_EXTENSIONS_PLUGIN) . "</a>";
    echo '<a class="nav-tab' . ($months ? " nav-tab-active" : "") . '" href="' . esc_url(add_query_arg("view", "months", $base)) . '">' . esc_html__("Months and years", DJS_EXTENSIONS_PLUGIN) . "</a>";
    echo "</nav>";
    return $months;
}

function djs_stats_admin_notice(): void {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $notice = isset($_GET["djs_notice"]) ? sanitize_key(wp_unslash($_GET["djs_notice"])) : "";
    $state = get_site_option(DJS_STATS_GEO_STATE);
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $count = isset($_GET["djs_n"]) ? absint($_GET["djs_n"]) : 0;
    $texts = [
        /* translators: %d: Anzahl Monate */
        "jp-imported" => ["success", sprintf(__("Figures of %d months taken over from Jetpack. They are under \"Months and years\".", DJS_EXTENSIONS_PLUGIN), $count)],
        /* translators: %d: Anzahl Seiten */
        "jp-sites" => ["success", sprintf(__("Figures taken over from Jetpack for %d sites.", DJS_EXTENSIONS_PLUGIN), $count)],
        "jp-failed" => ["error", __("Jetpack did not deliver any figures (module \"Stats\" off or site not connected).", DJS_EXTENSIONS_PLUGIN)],
        "saved" => ["success", __("Settings saved.", DJS_EXTENSIONS_PLUGIN)],
        "erased" => ["success", __("All statistics data of this site has been deleted.", DJS_EXTENSIONS_PLUGIN)],
        "geo-loaded" => ["success", __("Country database loaded.", DJS_EXTENSIONS_PLUGIN)],
        "geo-failed" => ["error", is_array($state) && !empty($state["error"]) ? (string) $state["error"] : __("The country database could not be loaded.", DJS_EXTENSIONS_PLUGIN)],
    ];
    if (isset($texts[$notice])) {
        echo '<div class="notice notice-' . esc_attr($texts[$notice][0]) . ' is-dismissible"><p>' . esc_html($texts[$notice][1]) . "</p></div>";
    }
}

function djs_stats_settings_form(): void {
    $settings = djs_stats_settings();
    $age = djs_stats_geo_age();
    echo '<form method="post" class="djs-stats__settings">';
    wp_nonce_field("djs_stats_settings");
    echo '<p><label><input type="checkbox" name="enabled" value="1"' . checked($settings["enabled"], true, false) . "> " . esc_html__("Record visits on this site", DJS_EXTENSIONS_PLUGIN) . "</label><br><span class=\"description\">"
        . esc_html__("Without cookies and without third parties: nothing is stored on the visitor's device and the IP address is never saved. Logged-in editors and bots are not counted. Before switching it on, add the recording to your privacy policy - a suggested text is under Settings > Privacy > Policy guide.", DJS_EXTENSIONS_PLUGIN) . "</span></p>";
    echo '<p><label><input type="checkbox" name="dnt" value="1"' . checked($settings["dnt"], true, false) . "> " . esc_html__("Do not record browsers that send \"Do Not Track\" or \"Global Privacy Control\"", DJS_EXTENSIONS_PLUGIN) . "</label></p>";
    echo '<p><label><input type="checkbox" name="geo" value="1"' . checked($settings["geo"], true, false) . "> " . esc_html__("Determine the visitor's country", DJS_EXTENSIONS_PLUGIN) . "</label><br><span class=\"description\">"
        . esc_html__("On this server, with the free country database of DB-IP. The server downloads it once a month from db-ip.com; no visitor data is sent anywhere.", DJS_EXTENSIONS_PLUGIN) . " ";
    /* translators: %d: Alter in Tagen */
    echo esc_html($age < 0 ? __("The database has not been loaded yet.", DJS_EXTENSIONS_PLUGIN) : sprintf(__("The database is %d days old.", DJS_EXTENSIONS_PLUGIN), $age));
    echo "</span></p>";
    echo '<p><label>' . esc_html__("Delete visits after", DJS_EXTENSIONS_PLUGIN) . ' <input type="number" name="retention" min="7" max="3650" class="small-text" value="' . esc_attr((string) $settings["retention"]) . '"> ' . esc_html__("days", DJS_EXTENSIONS_PLUGIN) . '</label><br><span class="description">' . esc_html__("Older visits remain as a summary per month (Months and years).", DJS_EXTENSIONS_PLUGIN) . "</span></p>";
    echo '<p><label><input type="checkbox" name="public" value="1"' . checked($settings["public"], true, false) . "> " . esc_html__("Show figures publicly with the shortcode [djs_stat]", DJS_EXTENSIONS_PLUGIN) . "</label><br><span class=\"description\">"
        . esc_html__("Visitors, visits, page views and countries of origin as numbers on the site, e.g. [djs_stat value=\"visitors_today, views_30, views_total\"]. Without this, everyone who may write posts could show figures that are otherwise reserved for the evaluation.", DJS_EXTENSIONS_PLUGIN) . "</span></p>";
    echo '<p><button class="button button-primary" name="djs_stats_action" value="save">' . esc_html__("Save settings", DJS_EXTENSIONS_PLUGIN) . "</button> ";
    echo '<button class="button" name="djs_stats_action" value="geo">' . esc_html__("Load country database now", DJS_EXTENSIONS_PLUGIN) . "</button> ";
    echo '<button class="button button-link-delete" name="djs_stats_action" value="erase" onclick="return confirm(' . esc_attr(wp_json_encode(__("Delete all statistics data of this site? This cannot be undone.", DJS_EXTENSIONS_PLUGIN))) . ')">' . esc_html__("Delete all data", DJS_EXTENSIONS_PLUGIN) . "</button></p>";
    if (djs_stats_jetpack_available()) {
        echo "<h2>" . esc_html__("Take over figures from Jetpack", DJS_EXTENSIONS_PLUGIN) . "</h2>";
        echo '<p class="description">' . esc_html(djs_stats_jetpack_import_text()) . "</p>";
        echo '<p><button class="button" name="djs_stats_action" value="jetpack">' . esc_html__("Take over figures from Jetpack", DJS_EXTENSIONS_PLUGIN) . "</button></p>";
    }
    echo "</form>";
}

function djs_stats_jetpack_import_text(): string {
    return __("Stores the page views and visitors per month that Jetpack has counted so far in the monthly statistics, so that the time before these statistics has figures too - and, as far as Jetpack still has them, the page views per page, referring website, country and search term. They are incomplete - Jetpack counts only visitors who consented, and there are no visits or durations. The monthly totals only count for months in which nothing was recorded here, so nothing counts twice. Can be repeated at any time and may take a few minutes.", DJS_EXTENSIONS_PLUGIN);
}

// Einstellungen > Besucherstatistik
function djs_stats_settings_page(): void {
    if (!current_user_can("manage_options")) {
        return;
    }
    echo '<div class="wrap djs-stats"><h1>' . esc_html__("Visitor statistics", DJS_EXTENSIONS_PLUGIN) . "</h1>";
    djs_stats_admin_notice();
    djs_stats_settings_form();
    if (current_user_can(djs_stats_capability())) {
        echo '<p><a href="' . esc_url(admin_url("index.php?page=djs-stats")) . '">' . esc_html__("To the evaluation", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
    }
    echo "</div>";
}

// Verweis auf die Einstellungen unter der Auswertung
function djs_stats_settings_link(): void {
    if (current_user_can("manage_options")) {
        echo '<p><a class="button" href="' . esc_url(djs_stats_settings_url()) . '">' . esc_html__("Settings", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
    }
}

function djs_stats_admin_page(): void {
    if (!current_user_can(djs_stats_capability())) {
        return;
    }
    $f = djs_stats_filters();
    echo '<div class="wrap djs-stats"><h1>' . esc_html__("Visitor statistics", DJS_EXTENSIONS_PLUGIN) . "</h1>";
    if (get_option(DJS_STATS_DB_OPTION) !== DJS_STATS_DB) {
        echo "<p>" . esc_html__("The statistics are switched off on this site.", DJS_EXTENSIONS_PLUGIN) . "</p>";
        djs_stats_settings_link();
        echo "</div>";
        return;
    }
    if (djs_stats_tabs(admin_url("index.php?page=djs-stats"))) {
        djs_stats_months_page();
        djs_stats_settings_link();
        echo "</div>";
        return;
    }
    if (!djs_stats_enabled()) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__("Recording is switched off - the figures below are those collected so far.", DJS_EXTENSIONS_PLUGIN) . "</p></div>";
    }

    // Zeitraum und feste Filter
    $ranges = [
        "today" => __("Today", DJS_EXTENSIONS_PLUGIN), "yesterday" => __("Yesterday", DJS_EXTENSIONS_PLUGIN), "7" => __("Last 7 days", DJS_EXTENSIONS_PLUGIN),
        "30" => __("Last 30 days", DJS_EXTENSIONS_PLUGIN), "90" => __("Last 90 days", DJS_EXTENSIONS_PLUGIN), "365" => __("Last 12 months", DJS_EXTENSIONS_PLUGIN),
        "custom" => __("Custom period", DJS_EXTENSIONS_PLUGIN),
    ];
    $names = djs_stats_filter_names();
    echo '<form method="get" action="' . esc_url(admin_url("index.php")) . '" class="djs-stats__filters"><input type="hidden" name="page" value="djs-stats">';
    foreach (djs_stats_filter_keys() as $key) {
        if (isset($f[$key]) && !in_array($key, ["channel", "device", "depth", "dur"], true)) {
            echo '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr($f[$key] === "" ? DJS_STATS_NONE : $f[$key]) . '">';
        }
    }
    echo '<label>' . esc_html__("Period", DJS_EXTENSIONS_PLUGIN) . ' <select name="range" onchange="this.form.classList.toggle(\'is-custom\', this.value === \'custom\')">';
    foreach ($ranges as $value => $label) {
        echo '<option value="' . esc_attr((string) $value) . '"' . selected($f["range"], (string) $value, false) . ">" . esc_html($label) . "</option>";
    }
    echo "</select></label>";
    echo '<span class="djs-stats__dates"><input type="date" name="from" value="' . esc_attr($f["from"]) . '" aria-label="' . esc_attr__("From", DJS_EXTENSIONS_PLUGIN) . '"> – <input type="date" name="to" value="' . esc_attr($f["to"]) . '" aria-label="' . esc_attr__("To", DJS_EXTENSIONS_PLUGIN) . '"></span>';
    foreach (["channel", "device", "depth", "dur"] as $key) {
        echo '<label>' . esc_html($names[$key]) . ' <select name="' . esc_attr($key) . '"><option value="">' . esc_html__("All", DJS_EXTENSIONS_PLUGIN) . "</option>";
        foreach (djs_stats_fixed_labels($key) as $value => $label) {
            echo '<option value="' . esc_attr((string) $value) . '"' . selected($f[$key] ?? null, (string) $value, false) . ">" . esc_html($label) . "</option>";
        }
        echo "</select></label>";
    }
    echo '<button class="button button-primary">' . esc_html__("Apply", DJS_EXTENSIONS_PLUGIN) . "</button>";
    echo '<a class="button" href="' . esc_url(wp_nonce_url(djs_stats_url($f, ["djs_export" => "1"]), "djs_stats_export")) . '">' . esc_html__("Visits as CSV", DJS_EXTENSIONS_PLUGIN) . "</a>";
    echo "</form>";
    if ($f["range"] === "custom") {
        echo "<script>document.querySelector('.djs-stats__filters').classList.add('is-custom');</script>";
    }

    // gesetzte Filter, einzeln entfernbar
    $chips = "";
    foreach (djs_stats_filter_keys() as $key) {
        if (isset($f[$key])) {
            $value = in_array($key, ["page_path", "entry", "exit"], true) ? $f[$key] : djs_stats_label($key, $f[$key]);
            /* translators: %s: Name des Filters */
            $chips .= '<a class="djs-stats__chip" href="' . esc_url(djs_stats_url($f, [$key => null])) . '" title="' . esc_attr(sprintf(__("Remove filter \"%s\"", DJS_EXTENSIONS_PLUGIN), $names[$key])) . '">' . esc_html($names[$key] . ": " . $value) . ' <span aria-hidden="true">×</span></a>';
        }
    }
    if ($chips !== "") {
        echo '<p class="djs-stats__chips">' . $chips . "</p>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    // Kennzahlen mit Vergleich zum gleich langen Zeitraum davor
    $now = djs_stats_totals($f);
    $span = $f["days"] * DAY_IN_SECONDS;
    $before = djs_stats_totals(["from" => gmdate("Y-m-d", strtotime($f["from"] . " UTC") - $span), "to" => gmdate("Y-m-d", strtotime($f["to"] . " UTC") - $span)] + $f);
    $per = static fn(array $t, string $key): ?float => $t["visits"] > 0 ? $t[$key] / $t["visits"] : null;
    echo '<div class="djs-stats__tiles">';
    echo djs_stats_tile(__("Visitors", DJS_EXTENSIONS_PLUGIN), number_format_i18n($now["visitors"]), $now["visitors"], $before["visitors"], __("Visitors per day: someone who comes on two days counts twice, because the identifier changes daily.", DJS_EXTENSIONS_PLUGIN)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo djs_stats_tile(__("Visits", DJS_EXTENSIONS_PLUGIN), number_format_i18n($now["visits"]), $now["visits"], $before["visits"], __("Page views of one visitor with no more than 30 minutes between them.", DJS_EXTENSIONS_PLUGIN)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo djs_stats_tile(__("Page views", DJS_EXTENSIONS_PLUGIN), number_format_i18n($now["views"]), $now["views"], $before["views"]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo djs_stats_tile(__("Pages per visit", DJS_EXTENSIONS_PLUGIN), $now["visits"] ? number_format_i18n($now["views"] / $now["visits"], 2) : "–", isset($f["page_path"]) ? null : $per($now, "views"), $per($before, "views")); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo djs_stats_tile(__("Bounce rate", DJS_EXTENSIONS_PLUGIN), djs_stats_percent($now["bounces"], $now["visits"]), $per($now, "bounces"), $per($before, "bounces"), __("Share of visits that viewed only one page.", DJS_EXTENSIONS_PLUGIN)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo djs_stats_tile(__("Avg. visit duration", DJS_EXTENSIONS_PLUGIN), $now["visits"] ? djs_stats_duration($now["seconds"] / $now["visits"]) : "–", $per($now, "seconds"), $per($before, "seconds"), __("Time the pages were visible and in use.", DJS_EXTENSIONS_PLUGIN)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo "</div>";

    // Automatisierte Besuche zaehlen nicht mit - hier steht, wie viele es sind
    if (!isset($f["auto"])) {
        $auto = djs_stats_totals(["auto" => "1"] + $f);
        if ($auto["visits"] > 0) {
            /* translators: 1: Anzahl Besuche, 2: Anzahl Seitenaufrufe */
            echo '<p class="description">' . esc_html(sprintf(__('Not counted: %1$s automated visits with %2$s page views (crawlers and test runs that load pages faster than anyone reads).', DJS_EXTENSIONS_PLUGIN), number_format_i18n($auto["visits"]), number_format_i18n($auto["views"])))
                . ' <a href="' . esc_url(djs_stats_url($f, ["auto" => "1"])) . '">' . esc_html__("Show them", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
        }
    }

    // Verlauf
    $series = djs_stats_series($f);
    $values = [array_column($series, "views"), array_column($series, "visitors")];
    $legend = [__("Page views", DJS_EXTENSIONS_PLUGIN), __("Visitors", DJS_EXTENSIONS_PLUGIN)];
    // Vergleichslinie aus Jetpack: nur je Tag und ohne Filter (Jetpack kennt nur die ganze Seite)
    $jetpack = $f["days"] > 1 && !array_intersect_key($f, array_flip(djs_stats_filter_keys())) ? djs_stats_jetpack_visits("day", $f["days"], $f["to"]) : [];
    if ($jetpack) {
        $day = strtotime($f["from"] . " UTC");
        foreach ($series as $i => $row) {
            $series[$i]["jetpack"] = (int) ($jetpack[gmdate("Y-m-d", $day + $i * DAY_IN_SECONDS)]["views"] ?? 0);
        }
        $values[] = array_column($series, "jetpack");
        $legend[] = __("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN);
    }
    // Was automatisierte Besuche aufgerufen haben: gestrichelt daneben, in den Werten oben fehlt es
    $bots = (bool) array_filter(array_column($series, "auto"));
    if ($bots) {
        $values[] = array_column($series, "auto");
        $legend[] = __("Possible bots (page views)", DJS_EXTENSIONS_PLUGIN);
    }
    $chart = djs_stats_chart([
        "type" => "line",
        "labels" => wp_json_encode(array_column($series, "label")),
        "values" => wp_json_encode($values),
        "series" => wp_json_encode($legend),
        "dashed" => $bots ? (string) count($legend) : "",
        "title" => $f["days"] === 1 ? __("Course of the day", DJS_EXTENSIONS_PLUGIN) : __("Course", DJS_EXTENSIONS_PLUGIN),
        "min" => "0",
        "height" => "20rem",
    ]);
    echo '<div class="djs-stats__chart djs-stats__chart--main">' . $chart . ($jetpack ? djs_stats_jetpack_note() : ""); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo '<details class="djs-stats__data"' . ($chart === "" ? " open" : "") . "><summary>" . esc_html__("Figures as a table", DJS_EXTENSIONS_PLUGIN) . '</summary><table class="djs-stats__table"><thead><tr><th>' . esc_html($f["days"] === 1 ? __("Time", DJS_EXTENSIONS_PLUGIN) : __("Day", DJS_EXTENSIONS_PLUGIN)) . '</th><th class="num">' . esc_html__("Visitors", DJS_EXTENSIONS_PLUGIN) . '</th><th class="num">' . esc_html__("Visits", DJS_EXTENSIONS_PLUGIN) . '</th><th class="num">' . esc_html__("Page views", DJS_EXTENSIONS_PLUGIN) . "</th>" . ($jetpack ? '<th class="num">' . esc_html__("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN) . "</th>" : "") . ($bots ? '<th class="num">' . esc_html__("Possible bots (page views)", DJS_EXTENSIONS_PLUGIN) . "</th>" : "") . "</tr></thead><tbody>";
    foreach ($series as $row) {
        echo "<tr><td>" . esc_html($row["label"]) . '</td><td class="num">' . esc_html(number_format_i18n($row["visitors"])) . '</td><td class="num">' . esc_html(number_format_i18n($row["visits"])) . '</td><td class="num">' . esc_html(number_format_i18n($row["views"])) . "</td>" . ($jetpack ? '<td class="num">' . esc_html(number_format_i18n($row["jetpack"])) . "</td>" : "") . ($bots ? '<td class="num">' . esc_html(number_format_i18n($row["auto"])) . "</td>" : "") . "</tr>";
    }
    echo "</tbody></table></details></div>";

    // Anteile als Diagramm
    if ($now["visits"] > 0 && function_exists("djs_chart_shortcode")) {
        echo '<div class="djs-stats__charts">';
        foreach (["channel" => __("Source", DJS_EXTENSIONS_PLUGIN), "device" => __("Devices", DJS_EXTENSIONS_PLUGIN)] as $key => $title) {
            // feste Reihenfolge: jede Herkunft und jedes Geraet behaelt seine Farbe, egal wie gefiltert wird
            $counts = array_column(djs_stats_by($f, "v." . DJS_STATS_DIMS[$key], 20), "visits", "k");
            $labels = djs_stats_fixed_labels($key);
            echo djs_stats_chart([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                "type" => "doughnut",
                "labels" => wp_json_encode(array_values($labels)),
                "values" => wp_json_encode(array_map(static fn(string $value): int => (int) ($counts[$value] ?? 0), array_map("strval", array_keys($labels)))),
                "title" => $title,
                "height" => "16rem",
            ]);
        }
        if ($f["days"] > 1) {
            echo djs_stats_chart([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                "type" => "bar",
                "labels" => wp_json_encode(range(0, 23)),
                "values" => wp_json_encode(djs_stats_hours($f)),
                "series" => wp_json_encode([__("Page views", DJS_EXTENSIONS_PLUGIN)]),
                "title" => __("Page views by time of day", DJS_EXTENSIONS_PLUGIN),
                "x-title" => __("Hour", DJS_EXTENSIONS_PLUGIN),
                "height" => "16rem",
            ]);
        }
        echo "</div>";
    }

    // Tabellen - ein Klick auf eine Zeile setzt sie als Filter
    echo '<p class="description">' . esc_html__("Click a row to filter everything by it; filters can be combined.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    echo '<div class="djs-stats__grid">';
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    echo djs_stats_page_table($f, "", "pages", __("Pages", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "entry", __("Entry pages", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "exit", __("Exit pages", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "channel", __("Source", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "ref", __("Referring websites", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "campaign", __("Campaigns", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "country", __("Countries", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "lang", __("Languages", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "device", __("Devices", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "browser", __("Browsers", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "os", __("Operating systems", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_dim_table($f, "depth", __("Pages per visit", DJS_EXTENSIONS_PLUGIN), "CASE WHEN v.views = 1 THEN '1' WHEN v.views = 2 THEN '2' WHEN v.views <= 5 THEN '3' ELSE '6' END", "k");
    echo djs_stats_dim_table($f, "dur", __("Visit duration", DJS_EXTENSIONS_PLUGIN), "CASE WHEN v.seconds < 10 THEN 'a' WHEN v.seconds < 60 THEN 'b' WHEN v.seconds < 300 THEN 'c' ELSE 'd' END", "k");
    echo djs_stats_page_table($f, "search", "search", __("Searches on this site", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_page_table($f, "404", "notfound", __("Pages not found (404)", DJS_EXTENSIONS_PLUGIN));
    // phpcs:enable
    echo "</div>";

    djs_stats_settings_link();
    if (djs_stats_geo_ready()) {
        echo '<p class="description">' . wp_kses(__('Countries: <a href="https://db-ip.com">IP Geolocation by DB-IP</a>', DJS_EXTENSIONS_PLUGIN), ["a" => ["href" => []]]) . "</p>";
    }
    echo "</div>";
}

/* -------------------------------------------------------------------------
 *  Netzwerk: Seiten im Vergleich (Netzwerkverwaltung > Dashboard > Besucherstatistik)
 * ---------------------------------------------------------------------- */

add_action("network_admin_menu", static function (): void {
    $GLOBALS["djs_stats_hooks"][] = add_submenu_page("index.php", __("Visitor statistics", DJS_EXTENSIONS_PLUGIN), __("Visitor statistics", DJS_EXTENSIONS_PLUGIN), "manage_network", "djs-stats-network", "djs_stats_network_page");
});

// Besuche und Aufrufe je Seite und Zeitabschnitt (Tag, ab 100 Tagen Monat) - gelesen wird direkt aus den
// Tabellen der Seiten, ohne switch_to_blog().
function djs_stats_network_data(array $f): array {
    global $wpdb;
    $monthly = $f["days"] > 100;
    $sites = [];
    foreach (get_sites(["number" => 500, "deleted" => 0, "archived" => 0, "spam" => 0, "orderby" => "id"]) as $site) {
        $blog_id = (int) $site->blog_id;
        // Seiten ohne eigene Statistik bleiben dabei, wenn Jetpack fuer sie Zahlen hat
        $table = djs_stats_table("visits", $blog_id);
        $own = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($table))) === $table;
        $bucket = $monthly ? "DATE_FORMAT(day, '%%Y-%%m')" : "day";
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = !$own ? [] : (array) $wpdb->get_results($wpdb->prepare("SELECT $bucket b, COUNT(*) visits, COUNT(DISTINCT hash) visitors, COALESCE(SUM(views), 0) views, COALESCE(SUM(views = 1), 0) bounces, COALESCE(SUM(seconds), 0) seconds FROM $table WHERE day BETWEEN %s AND %s AND " . djs_stats_human_sql() . " GROUP BY b", $f["from"], $f["to"]), ARRAY_A);
        $total = ["visits" => 0, "visitors" => 0, "views" => 0, "bounces" => 0, "seconds" => 0];
        $buckets = [];
        foreach ($rows as $row) {
            foreach ($total as $key => $sum) {
                $total[$key] = $sum + (int) $row[$key];
            }
            $buckets[(string) $row["b"]] = (int) $row["views"];
        }
        $sites[] = [
            "name" => $site->domain . ($site->path !== "/" ? untrailingslashit($site->path) : ""),
            "url" => add_query_arg(["page" => "djs-stats", "range" => $f["range"]], get_admin_url($blog_id, "index.php")),
            "id" => $blog_id,
            "own" => $own,
            "buckets" => $buckets,
        ] + $total;
    }
    // Zeitabschnitte des Zeitraums, auch die ohne Besuche
    $labels = [];
    for ($time = strtotime($f["from"] . " UTC"), $end = strtotime($f["to"] . " UTC"); $time <= $end; $time += DAY_IN_SECONDS) {
        $labels[gmdate($monthly ? "Y-m" : "Y-m-d", $time)] = $monthly ? date_i18n("M Y", $time) : date_i18n("j. M", $time);
    }
    // Vergleich mit Jetpack: Aufrufe je Seite und Abschnitt
    $jetpack = djs_stats_jetpack_network(array_column($sites, "id"), $monthly ? "month" : "day", $monthly ? count($labels) : $f["days"], $f["to"]);
    foreach ($sites as $i => $site) {
        $rows = array_intersect_key($jetpack[$site["id"]] ?? [], $labels);
        $sites[$i]["jetpack"] = isset($jetpack[$site["id"]]) ? (int) array_sum($rows) : null;
        $sites[$i]["jetpack_buckets"] = $rows;
    }
    $sites = array_values(array_filter($sites, static fn(array $site): bool => $site["own"] || $site["jetpack"] !== null));
    return ["sites" => $sites, "labels" => $labels, "jetpack" => (bool) $jetpack];
}

function djs_stats_network_page(): void {
    if (!current_user_can("manage_network")) {
        return;
    }
    echo '<div class="wrap djs-stats"><h1>' . esc_html__("Visitor statistics", DJS_EXTENSIONS_PLUGIN) . "</h1>";
    if (djs_stats_tabs(network_admin_url("index.php?page=djs-stats-network"))) {
        djs_stats_network_months();
        djs_stats_network_settings_link();
        echo "</div>";
        return;
    }
    $f = djs_stats_filters();
    $data = djs_stats_network_data($f);
    $sites = $data["sites"];
    /* translators: 1: erster Tag, 2: letzter Tag */
    echo '<p class="djs-stats__filters">' . esc_html(sprintf(__("All sites of the network, %1\$s to %2\$s.", DJS_EXTENSIONS_PLUGIN), date_i18n(get_option("date_format"), strtotime($f["from"])), date_i18n(get_option("date_format"), strtotime($f["to"])))) . " ";
    foreach (["7" => __("Last 7 days", DJS_EXTENSIONS_PLUGIN), "30" => __("Last 30 days", DJS_EXTENSIONS_PLUGIN), "90" => __("Last 90 days", DJS_EXTENSIONS_PLUGIN), "365" => __("Last 12 months", DJS_EXTENSIONS_PLUGIN)] as $range => $label) {
        echo '<a class="button' . ($f["range"] === (string) $range ? " button-primary" : "") . '" href="' . esc_url(add_query_arg(["page" => "djs-stats-network", "range" => $range], network_admin_url("index.php"))) . '">' . esc_html($label) . "</a> ";
    }
    echo "</p>";

    $sum = static fn(string $key): int => (int) array_sum(array_column($sites, $key));
    echo '<div class="djs-stats__tiles">';
    // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
    echo djs_stats_tile(__("Visitors", DJS_EXTENSIONS_PLUGIN), number_format_i18n($sum("visitors")), null, null, __("Sum of the sites: someone who visits two sites counts on each of them.", DJS_EXTENSIONS_PLUGIN));
    echo djs_stats_tile(__("Visits", DJS_EXTENSIONS_PLUGIN), number_format_i18n($sum("visits")), null, null);
    echo djs_stats_tile(__("Page views", DJS_EXTENSIONS_PLUGIN), number_format_i18n($sum("views")), null, null);
    echo djs_stats_tile(__("Bounce rate", DJS_EXTENSIONS_PLUGIN), djs_stats_percent($sum("bounces"), $sum("visits")), null, null);
    echo djs_stats_tile(__("Avg. visit duration", DJS_EXTENSIONS_PLUGIN), $sum("visits") ? djs_stats_duration($sum("seconds") / $sum("visits")) : "–", null, null);
    if ($data["jetpack"]) {
        echo djs_stats_tile(__("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN), number_format_i18n($sum("jetpack")), null, null);
    }
    // phpcs:enable
    echo "</div>";

    // Alle Seiten in einem Diagramm, gestapelt. Die Farben reichen fuer acht Reihen: Seiten in
    // fester Reihenfolge (ihrer Nummer im Netzwerk), ab der achten zusammengefasst.
    if ($sum("visits") > 0 || $sum("jetpack") > 0) {
        $series = [];
        foreach ($sites as $i => $site) {
            $slot = count($sites) > 8 && $i >= 7 ? 7 : $i;
            $series[$slot]["name"] = $slot === 7 && count($sites) > 8 ? __("Other sites", DJS_EXTENSIONS_PLUGIN) : $site["name"];
            $series[$slot]["total"] = ($series[$slot]["total"] ?? 0) + $site["visits"];
            foreach (array_keys($data["labels"]) as $n => $bucket) {
                $series[$slot]["data"][$n] = ($series[$slot]["data"][$n] ?? 0) + ($site["buckets"][$bucket] ?? 0);
            }
        }
        $values = array_column($series, "data");
        $legend = array_column($series, "name");
        if ($data["jetpack"]) {
            // Jetpack als Linie: Summe der Seiten je Abschnitt
            $line = [];
            foreach (array_keys($data["labels"]) as $bucket) {
                $line[] = (int) array_sum(array_map(static fn(array $site): int => (int) ($site["jetpack_buckets"][$bucket] ?? 0), $sites));
            }
            $values[] = $line;
            $legend[] = __("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN);
        }
        echo '<div class="djs-stats__chart djs-stats__chart--main">' . djs_stats_chart([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            "type" => $data["jetpack"] ? "combo" : "bar",
            "lines" => $data["jetpack"] ? (string) count($values) : "",
            "stacked" => "1",
            "labels" => wp_json_encode(array_values($data["labels"])),
            "values" => wp_json_encode($values),
            "series" => wp_json_encode($legend),
            "title" => __("Page views of all sites", DJS_EXTENSIONS_PLUGIN),
            "height" => "22rem",
        ]) . ($data["jetpack"] ? djs_stats_jetpack_note() : "") . "</div>";
        echo '<div class="djs-stats__charts">' . djs_stats_chart([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            "type" => "doughnut",
            "labels" => wp_json_encode(array_column($series, "name")),
            "values" => wp_json_encode(array_column($series, "total")),
            "title" => __("Share of the sites in all visits", DJS_EXTENSIONS_PLUGIN),
            "height" => "18rem",
        ]) . "</div>";
    }

    $rows = [];
    foreach ($sites as $site) {
        $cells = !$site["own"] ? ["–", "–", "–", "–", "–", "–"] : [
            number_format_i18n($site["visitors"]), number_format_i18n($site["visits"]), number_format_i18n($site["views"]),
            $site["visits"] ? number_format_i18n($site["views"] / $site["visits"], 2) : "–",
            djs_stats_percent($site["bounces"], $site["visits"]), djs_stats_duration($site["visits"] ? $site["seconds"] / $site["visits"] : 0),
        ];
        if ($data["jetpack"]) {
            $cells[] = $site["jetpack"] === null ? "–" : number_format_i18n($site["jetpack"]);
        }
        $rows[] = ["label" => $site["name"], "url" => $site["url"], "n" => $site["visits"], "cells" => $cells];
    }
    usort($rows, static fn(array $a, array $b): int => $b["n"] <=> $a["n"]);
    $head = [__("Site", DJS_EXTENSIONS_PLUGIN), __("Visitors", DJS_EXTENSIONS_PLUGIN), __("Visits", DJS_EXTENSIONS_PLUGIN), __("Page views", DJS_EXTENSIONS_PLUGIN), __("Pages per visit", DJS_EXTENSIONS_PLUGIN), __("Bounce rate", DJS_EXTENSIONS_PLUGIN), __("Avg. duration", DJS_EXTENSIONS_PLUGIN)];
    if ($data["jetpack"]) {
        $head[] = __("Page views (Jetpack)", DJS_EXTENSIONS_PLUGIN);
    }
    echo '<div class="djs-stats__grid djs-stats__grid--single">' . djs_stats_render_table("sites", __("Sites", DJS_EXTENSIONS_PLUGIN), $head, $rows, $f, PHP_INT_MAX) . "</div>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    echo '<p class="description">' . esc_html__("Sites on which the statistics were never switched on show only the figures of Jetpack; sites with neither are missing. Click a site for its details and filters.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    djs_stats_network_settings_link();
    echo "</div>";
}

function djs_stats_network_settings_link(): void {
    if (current_user_can("manage_network_options")) {
        echo '<p><a class="button" href="' . esc_url(djs_stats_network_settings_url()) . '">' . esc_html__("Switch the statistics on or off for the sites", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
    }
}
