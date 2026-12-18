<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-public.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Zahlen der Seite zum Vorzeigen: Kurzcode [djs_stat] - z. B. im Block "Blog Statistik" der
// Seitenleiste neben [jp_bf_count] und [ak_spam_count].
//
//   [djs_stat value="visitors_today, views_30, views_total, countries_30, posts, comments"]
//       eine Liste, je Wert eine Zeile mit eigener Beschriftung ("Heute: 12 Besucher")
//   [djs_stat value="online"]Gerade da: [/djs_stat]
//       ein einzelner Wert mit eigenem Text davor, wie bei [jp_bf_count]
//
// Werte (DJS_STAT_METRICS): visitors, visits, views und countries aus der Besucherstatistik
// (stats.php), jeweils mit Zeitraum - _today, _yesterday, _2 bis _365 (Tage bis heute) oder _total
// (alles, was die Monatsstatistik kennt, fuer Aufrufe und Besucher samt der aus Jetpack
// uebernommenen Monate). Ohne Zeitraum gelten 30 Tage. online = Besuche mit einem Aufruf in den
// letzten fuenf Minuten. posts und comments zaehlt WordPress selbst.
// Verteilungen (DJS_STAT_SHARES): devices, browsers, systems, sources, languages und origins
// (Laender) - eine Zeile mit den haeufigsten Eintraegen und ihrem Anteil an den Besuchen
// ("Geraete: 62 % Desktop, 35 % Handy, 3 % Tablet"), Zeitraum wie oben, Anzahl mit top="3".
//
// Diagramme: [djs_stat_chart value="months_24"] zeichnet mit dem Diagramm-Baustein des
// AngularJS-Plugins ([djs-chart], Chart.js lokal) - die Daten stehen in der Seite, es gibt keinen
// Abruf danach.
//   days_30      Besucher und Seitenaufrufe je Tag (2 bis 365 Tage, Linie)
//   months_12    je Monat (2 bis 240, Balken; samt der aus Jetpack uebernommenen Monate)
//   years        je Jahr
//                Im Verlauf laeuft gestrichelt mit, was automatisierte Besuche (moegliche Bots)
//                aufgerufen haben - in Besuchern und Seitenaufrufen fehlt es. Ohne: bots="0"
//   devices, browsers, systems, sources, languages, origins   Verteilung der Besuche als Ring,
//                Zeitraum wie oben, top="5" Eintraege, der Rest als "Sonstige"
// Weitere Angaben: type (Diagrammart von [djs-chart]), title, height, class, id.
//
// Kurzcodes darf jeder setzen, der Beitraege schreibt - auch in der Vorschau eines Entwurfs. Die
// Zahlen der Besucherstatistik sieht sonst nur, wer die Auswertung oeffnen darf (djs_stats_capability).
// Der Kurzcode zeigt sie deshalb erst, wenn die Seite es unter Einstellungen > Besucherstatistik
// erlaubt ("public"). Beitraege und Kommentare sind ohnehin oeffentlich.
//
// Automatisierte Besuche (Crawler, Testlaeufe - stats.php) zaehlen in keiner dieser Zahlen mit.
//
// Die Abfragen laufen hoechstens alle fuenf Minuten (online: jede Minute), dazwischen gilt der
// gemerkte Wert (Filter djs_stat_cache_seconds).

// Wert => [Quelle, Zeitraum ohne Angabe ("" = kennt keinen Zeitraum)]
const DJS_STAT_METRICS = [
    "visitors" => ["stats", "30"], "visits" => ["stats", "30"], "views" => ["stats", "30"], "countries" => ["stats", "30"],
    "online" => ["stats", ""], "posts" => ["content", ""], "comments" => ["content", ""],
    "devices" => ["share", "30"], "browsers" => ["share", "30"], "systems" => ["share", "30"],
    "sources" => ["share", "30"], "languages" => ["share", "30"], "origins" => ["share", "30"],
];
// Verteilung => Auswertung der Besucherstatistik (Schluessel von DJS_STATS_MONTH_DIMS)
const DJS_STAT_SHARES = ["devices" => "device", "browsers" => "browser", "systems" => "os", "sources" => "channel", "languages" => "lang", "origins" => "country"];
// So viele Eintraege einer Verteilung werden gelesen - ihre Summe ist das Ganze der Anteile
const DJS_STAT_SHARE_ROWS = 250;
const DJS_STAT_SHARE_TOP = 10;
// Sekunden ohne Aufruf, nach denen ein Besuch nicht mehr als "online" gilt
const DJS_STAT_ONLINE = 300;
const DJS_STAT_MAX_DAYS = 365;

// Verlauf fuer [djs_stat_chart]: Name => [Abschnitte ohne Angabe, hoechstens, Diagrammart]
const DJS_STAT_CHART_SERIES = ["days" => [30, 365, "line"], "months" => [12, 240, "bar"], "years" => [0, 0, "bar"]];

// Zerlegt eine Angabe wie "views_30" in [Wert, Zeitraum]; null, wenn es sie nicht gibt.
function djs_stat_parse(string $key): ?array {
    $key = strtolower(trim($key));
    if (!preg_match('/^([a-z]+)(?:_([a-z]+|\d{1,3}))?$/', $key, $m) || !isset(DJS_STAT_METRICS[$m[1]])) {
        return null;
    }
    $default = DJS_STAT_METRICS[$m[1]][1];
    $period = $m[2] ?? $default;
    if ($default === "") {
        // ohne Zeitraum: eine Angabe dahinter ist ein Schreibfehler
        return isset($m[2]) ? null : [$m[1], ""];
    }
    if (ctype_digit($period)) {
        $days = (int) $period;
        // _1 ist _today
        return $days >= 2 && $days <= DJS_STAT_MAX_DAYS ? [$m[1], (string) $days] : ($days === 1 ? [$m[1], "today"] : null);
    }
    return in_array($period, ["today", "yesterday", "total"], true) ? [$m[1], $period] : null;
}

// Zeigt diese Seite die Zahlen ihrer Besucherstatistik oeffentlich?
function djs_stat_public(): bool {
    return get_option(DJS_STATS_DB_OPTION) === DJS_STATS_DB && (bool) apply_filters("djs_stat_public", djs_stats_settings()["public"]);
}

// Erster und letzter Tag eines Zeitraums in der Zeitzone der Seite
function djs_stat_days(string $period): array {
    $today = wp_date("Y-m-d");
    if ($period === "yesterday") {
        $day = wp_date("Y-m-d", time() - DAY_IN_SECONDS);
        return [$day, $day];
    }
    $days = $period === "today" ? 1 : (int) $period;
    return [gmdate("Y-m-d", strtotime($today . " UTC") - ($days - 1) * DAY_IN_SECONDS), $today];
}

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

// visits, visitors, views und countries der einzelnen Besuche zwischen zwei Tagen
function djs_stat_range(string $from, string $to): array {
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) visits, COUNT(DISTINCT hash) visitors, COALESCE(SUM(views), 0) views, COUNT(DISTINCT NULLIF(country, '')) countries FROM " . djs_stats_table("visits") . " WHERE day BETWEEN %s AND %s AND " . djs_stats_human_sql(), $from, $to), ARRAY_A);
    return array_map("intval", is_array($row) ? $row : []) + ["visits" => 0, "visitors" => 0, "views" => 0, "countries" => 0];
}

// Alles bisher: die Monatsstatistik (samt der aus Jetpack uebernommenen Monate). Der laufende
// Monat wird nur taeglich zusammengefasst - fuer ihn gelten die einzelnen Besuche, wo sie mehr
// ergeben.
function djs_stat_total(): array {
    global $wpdb;
    $month = wp_date("Y-m");
    $live = djs_stat_range($month . "-01", wp_date("Y-m-d"));
    $sum = ["visits" => 0, "visitors" => 0, "views" => 0];
    foreach (djs_stats_month_totals(false) + [$month => []] as $period => $totals) {
        foreach ($sum as $key => $value) {
            $stored = (int) ($totals[$key] ?? 0);
            $sum[$key] = $value + ((string) $period === $month ? max($stored, $live[$key]) : $stored);
        }
    }
    // Laender: eigene (dim country) und die von Jetpack (jp-country), jedes einmal
    $months = djs_stats_table("months");
    $visits = djs_stats_table("visits");
    $sum["countries"] = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM (SELECT UPPER(k) c FROM $months WHERE dim IN ('country', 'jp-country') AND k <> '' UNION SELECT UPPER(country) FROM $visits WHERE day >= %s AND country <> '' AND " . djs_stats_human_sql() . ") t", $month . "-01"));
    return $sum;
}

function djs_stat_online(): int {
    global $wpdb;
    // der Tag grenzt ein (Index), last_seen entscheidet
    return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . djs_stats_table("visits") . " WHERE day >= %s AND last_seen >= %d AND " . djs_stats_human_sql(), wp_date("Y-m-d", time() - DAY_IN_SECONDS), time() - DJS_STAT_ONLINE));
}

// Besuche je Eintrag einer Auswertung, haeufigste zuerst: [Eintrag => Besuche]. Ohne Angabe
// (z. B. Land nicht bestimmt) zaehlt ein Besuch nicht mit. "total" liest die Monatsstatistik -
// der laufende Monat steht dort mit dem Stand der letzten taeglichen Zusammenfassung.
function djs_stat_share_rows(string $dim, string $period): array {
    global $wpdb;
    if ($period === "total") {
        $rows = $wpdb->get_results($wpdb->prepare("SELECT k, SUM(visits) visits FROM " . djs_stats_table("months") . " WHERE dim = %s AND k <> '' GROUP BY k ORDER BY visits DESC, k LIMIT %d", $dim, DJS_STAT_SHARE_ROWS), ARRAY_A);
    } else {
        $column = DJS_STATS_MONTH_DIMS[$dim][0];
        [$from, $to] = djs_stat_days($period);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT $column k, COUNT(*) visits FROM " . djs_stats_table("visits") . " WHERE day BETWEEN %s AND %s AND $column <> '' AND " . djs_stats_human_sql() . " GROUP BY k ORDER BY visits DESC, k LIMIT %d", $from, $to, DJS_STAT_SHARE_ROWS), ARRAY_A);
    }
    $shares = [];
    foreach ((array) $rows as $row) {
        $shares[(string) $row["k"]] = (int) $row["visits"];
    }
    return $shares;
}

// phpcs:enable

// Gemerkter Wert eines Abschnitts oder das Ergebnis von $query (dann fuer die naechsten Minuten gemerkt)
function djs_stat_cached(string $slot, callable $query): array {
    $cache = "djs_stat_" . $slot;
    $row = get_transient($cache);
    if (!is_array($row)) {
        $row = $query();
        $seconds = (int) apply_filters("djs_stat_cache_seconds", $slot === "online" ? MINUTE_IN_SECONDS : 5 * MINUTE_IN_SECONDS, $slot);
        if ($seconds > 0) {
            set_transient($cache, $row, $seconds);
        }
    }
    return $row;
}

// Die haeufigsten Eintraege einer Verteilung mit ihrem Anteil: "62 % Desktop, 35 % Handy";
// null, wenn die Seite sie nicht zeigt oder es keine Besuche gibt.
function djs_stat_shares(string $metric, string $period, int $top): ?string {
    if (!djs_stat_public()) {
        return null;
    }
    $dim = DJS_STAT_SHARES[$metric];
    $rows = djs_stat_cached($dim . "_" . $period, static fn(): array => djs_stat_share_rows($dim, $period));
    $whole = array_sum($rows);
    if ($whole < 1) {
        return null;
    }
    $parts = [];
    foreach (array_slice($rows, 0, max(1, min(DJS_STAT_SHARE_TOP, $top)), true) as $value => $visits) {
        /* translators: 1: Anteil in Prozent, 2: Eintrag, z. B. "62 % Desktop" */
        $parts[] = sprintf(__('%1$s %% %2$s', DJS_EXTENSIONS_PLUGIN), number_format_i18n(round(100 * $visits / $whole)), djs_stats_label($dim, (string) $value));
    }
    return implode(", ", $parts);
}

/* -------------------------------------------------------------------------
 *  Diagramme
 * ---------------------------------------------------------------------- */

// Zerlegt die Angabe eines Verlaufs ("days_30", "months", "years") in [Name, Abschnitte]; null, wenn es ihn nicht gibt.
function djs_stat_chart_parse(string $key): ?array {
    $key = strtolower(trim($key));
    if (!preg_match('/^([a-z]+)(?:_(\d{1,3}))?$/', $key, $m) || !isset(DJS_STAT_CHART_SERIES[$m[1]])) {
        return null;
    }
    [$default, $max] = DJS_STAT_CHART_SERIES[$m[1]];
    if ($max === 0) {
        return isset($m[2]) ? null : [$m[1], 0];
    }
    $count = isset($m[2]) ? (int) $m[2] : $default;
    return $count >= 2 && $count <= $max ? [$m[1], $count] : null;
}

// Besucher und Seitenaufrufe je Abschnitt, aeltester zuerst: [Abschnitt => [visitors, views, auto]].
// auto = Aufrufe der automatisierten Besuche (stats.php) - in visitors und views nicht enthalten.
// days: JJJJ-MM-TT aus den einzelnen Besuchen, Tage ohne Besuch mit 0.
// months/years: JJJJ-MM bzw. JJJJ aus der Monatsstatistik (der laufende Monat mit dem Stand der
// letzten taeglichen Zusammenfassung).
function djs_stat_chart_rows(string $name, int $count): array {
    global $wpdb;
    $rows = [];
    if ($name === "days") {
        [$from, $to] = djs_stat_days((string) $count);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $found = (array) $wpdb->get_results($wpdb->prepare("SELECT day k, COUNT(DISTINCT hash) visitors, COALESCE(SUM(views), 0) views FROM " . djs_stats_table("visits") . " WHERE day BETWEEN %s AND %s AND " . djs_stats_human_sql() . " GROUP BY day", $from, $to), ARRAY_A);
        $found = array_column($found, null, "k");
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $auto = (array) $wpdb->get_results($wpdb->prepare("SELECT day k, COALESCE(SUM(views), 0) views FROM " . djs_stats_table("visits") . " WHERE day BETWEEN %s AND %s AND " . djs_stats_auto_sql() . " GROUP BY day", $from, $to), ARRAY_A);
        $auto = array_column($auto, "views", "k");
        for ($time = strtotime($from . " UTC"), $end = strtotime($to . " UTC"); $time <= $end; $time += DAY_IN_SECONDS) {
            $day = gmdate("Y-m-d", $time);
            $rows[$day] = [(int) ($found[$day]["visitors"] ?? 0), (int) ($found[$day]["views"] ?? 0), (int) ($auto[$day] ?? 0)];
        }
        return $rows;
    }
    $totals = djs_stats_month_totals($name === "years");
    if ($count > 0) {
        // neueste zuerst: die letzten $count
        $totals = array_slice($totals, 0, $count, true);
    }
    // automatisierte Besuche je Monat (dim "auto" der Monatsstatistik), fuer Jahre zusammengezaehlt
    $auto = [];
    foreach ((array) $wpdb->get_results("SELECT month, views FROM " . djs_stats_table("months") . " WHERE dim = 'auto'", ARRAY_A) as $row) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
        $period = $name === "years" ? substr((string) $row["month"], 0, 4) : (string) $row["month"];
        $auto[$period] = ($auto[$period] ?? 0) + (int) $row["views"];
    }
    foreach (array_reverse($totals, true) as $period => $t) {
        $rows[(string) $period] = [(int) $t["visitors"], (int) $t["views"], (int) ($auto[(string) $period] ?? 0)];
    }
    return $rows;
}

// Beschriftung eines Abschnitts: "12.12.", "Dez. 2026", "2026"
function djs_stat_chart_period(string $period): string {
    if (strlen($period) === 10) {
        return gmdate("j.n.", strtotime($period . " UTC"));
    }
    return strlen($period) === 7 ? date_i18n("M Y", strtotime($period . "-01 UTC"), true) : $period;
}

// Angaben fuer [djs-chart] zu einem Wert: type, labels, values, series (JSON); null, wenn die
// Seite ihn nicht zeigt, es ihn nicht gibt oder keine Daten da sind.
function djs_stat_chart_data(string $value, int $top, bool $bots = true): ?array {
    if (!djs_stat_public()) {
        return null;
    }
    $series = djs_stat_chart_parse($value);
    if ($series) {
        [$name, $count] = $series;
        $rows = djs_stat_cached("chart_" . $name . "_" . $count, static fn(): array => djs_stat_chart_rows($name, $count));
        if (!$rows || !array_filter(array_merge(...array_values($rows)))) {
            return null;
        }
        $type = DJS_STAT_CHART_SERIES[$name][2];
        $values = [array_column($rows, 0), array_column($rows, 1)];
        $series = [__("Visitors", DJS_EXTENSIONS_PLUGIN), __("Page views", DJS_EXTENSIONS_PLUGIN)];
        $data = [];
        // Moegliche Bots: dritte Reihe, gestrichelt - ueber Balken als Linie (combo)
        $auto = array_map(static fn(array $row): int => (int) ($row[2] ?? 0), array_values($rows));
        if ($bots && array_filter($auto)) {
            $values[] = $auto;
            $series[] = __("Possible bots (page views)", DJS_EXTENSIONS_PLUGIN);
            $data = ["dashed" => "3"];
            if ($type === "bar") {
                $type = "combo";
                $data["lines"] = "3";
            }
        }
        return $data + [
            "type" => $type,
            "labels" => wp_json_encode(array_map("djs_stat_chart_period", array_map("strval", array_keys($rows)))),
            "values" => wp_json_encode($values),
            "series" => wp_json_encode($series),
        ];
    }
    $parsed = djs_stat_parse($value);
    if (!$parsed || !isset(DJS_STAT_SHARES[$parsed[0]])) {
        return null;
    }
    $dim = DJS_STAT_SHARES[$parsed[0]];
    $period = $parsed[1];
    $rows = djs_stat_cached($dim . "_" . $period, static fn(): array => djs_stat_share_rows($dim, $period));
    $whole = array_sum($rows);
    if ($whole < 1) {
        return null;
    }
    $shown = array_slice($rows, 0, max(1, min(DJS_STAT_SHARE_TOP, $top)), true);
    $labels = [];
    foreach (array_keys($shown) as $entry) {
        $labels[] = djs_stats_label($dim, (string) $entry);
    }
    $values = array_values($shown);
    if ($whole > array_sum($shown)) {
        $labels[] = __("Other", DJS_EXTENSIONS_PLUGIN);
        $values[] = $whole - array_sum($shown);
    }
    return ["type" => "doughnut", "labels" => wp_json_encode($labels), "values" => wp_json_encode($values), "series" => wp_json_encode([__("Visits", DJS_EXTENSIONS_PLUGIN)])];
}

// The [djs_stat_chart value="months_24" type="bar" title="..."] shortcode
function djs_stat_chart_shortcode($atts) {
    $atts = shortcode_atts([
        'value'  => 'months',
        'top'    => '5',
        'bots'   => '1',
        'type'   => '',
        'title'  => '',
        'height' => '',
        'class'  => '',
        'id'     => '',
    ], $atts);

    $data = function_exists("djs_chart_shortcode") ? djs_stat_chart_data((string) $atts['value'], (int) $atts['top'], !in_array(strtolower((string) $atts['bots']), ["0", "false", "no"], true)) : null;
    if ($data === null) {
        // Besucher sehen nichts; wer es aendern kann, sieht den Grund
        if (!current_user_can("manage_options")) {
            return "";
        }
        return "<p>" . esc_html__("[djs_stat_chart]: nothing to show - unknown value, no data, the chart plugin (DJS-Wallstreet-Pro AngularJS) is missing, or the figures of the visitor statistics are not public (Settings > Visitor statistics).", DJS_EXTENSIONS_PLUGIN) . "</p>";
    }
    // Art, Titel, Hoehe, Klassen und id prueft [djs-chart] selbst
    foreach (["type", "title", "height", "class", "id"] as $key) {
        if ((string) $atts[$key] !== "") {
            $data[$key] = (string) $atts[$key];
        }
    }
    return djs_chart_shortcode($data);
}
add_shortcode('djs_stat_chart', 'djs_stat_chart_shortcode');

// Chart.js laedt das AngularJS-Plugin nur auf Seiten mit einem Diagramm. [djs_stat_chart] steht
// dort in der Liste der Diagramm-Shortcodes (Filter djs_charts_shortcodes, ab AngularJS 1.16.0),
// damit gelten dieselben Regeln wie fuer [djs-chart]: Einzelseiten, Seiten und Widgets laden es
// gleich, Listen (Startseite, Archiv, Suche) erst, wenn ein Diagramm wirklich ausgegeben wird.
// Vorher meldete dieses Plugin den Kurzcode selbst ueber djs_charts_needed, ohne Liste und
// Einzelseite zu unterscheiden - die Startseite lud Chart.js, weil ein gelisteter Beitrag ein
// Diagramm enthielt, das sie gar nicht zeigt. Mit einem aelteren AngularJS-Plugin (ab 1.15.1)
// laedt der Kurzcode die Skripte bei der Ausgabe selbst, nur das Stylesheet kommt dann spaeter.
add_filter("djs_charts_shortcodes", static function ($tags) {
    $tags = is_array($tags) ? $tags : [];
    $tags[] = "djs_stat_chart";
    return $tags;
});

/* -------------------------------------------------------------------------
 *  Zahlen
 * ---------------------------------------------------------------------- */

// Die Zahl zu einem Wert und Zeitraum (aus djs_stat_parse); null, wenn die Seite sie nicht zeigt.
function djs_stat_number(string $metric, string $period): ?int {
    if (DJS_STAT_METRICS[$metric][0] === "content") {
        return $metric === "posts" ? (int) (wp_count_posts("post")->publish ?? 0) : (int) (wp_count_comments()->approved ?? 0);
    }
    if (!djs_stat_public()) {
        return null;
    }
    // gemerkt wird je Zeitraum eine Zeile fuer alle Werte
    $slot = $metric === "online" ? "online" : $period;
    $row = djs_stat_cached($slot, static function () use ($slot, $period): array {
        if ($slot === "online") {
            return ["online" => djs_stat_online()];
        }
        return $slot === "total" ? djs_stat_total() : djs_stat_range(...djs_stat_days($period));
    });
    return (int) ($row[$metric] ?? 0);
}

// Die Zahl mit ihrer Einheit: "1.234 Besucher"
function djs_stat_amount(string $metric, int $n): string {
    $units = [
        /* translators: %s: Anzahl */
        "visitors" => _n("%s visitor", "%s visitors", $n, DJS_EXTENSIONS_PLUGIN),
        /* translators: %s: Anzahl */
        "online" => _n("%s visitor", "%s visitors", $n, DJS_EXTENSIONS_PLUGIN),
        /* translators: %s: Anzahl */
        "visits" => _n("%s visit", "%s visits", $n, DJS_EXTENSIONS_PLUGIN),
        /* translators: %s: Anzahl */
        "views" => _n("%s page view", "%s page views", $n, DJS_EXTENSIONS_PLUGIN),
        /* translators: %s: Anzahl */
        "countries" => _n("%s country of origin", "%s countries of origin", $n, DJS_EXTENSIONS_PLUGIN),
        /* translators: %s: Anzahl */
        "posts" => _n("%s post", "%s posts", $n, DJS_EXTENSIONS_PLUGIN),
        /* translators: %s: Anzahl */
        "comments" => _n("%s comment", "%s comments", $n, DJS_EXTENSIONS_PLUGIN),
    ];
    return sprintf($units[$metric], number_format_i18n($n));
}

// Beschriftung vor der Zahl, wenn der Kurzcode keine eigene mitbringt: "Heute", "Letzte 30 Tage"
function djs_stat_label(string $metric, string $period): string {
    if (isset(DJS_STAT_SHARES[$metric])) {
        return [
            "devices" => __("Devices", DJS_EXTENSIONS_PLUGIN), "browsers" => __("Browsers", DJS_EXTENSIONS_PLUGIN),
            "systems" => __("Operating systems", DJS_EXTENSIONS_PLUGIN), "sources" => __("Sources", DJS_EXTENSIONS_PLUGIN),
            "languages" => __("Languages", DJS_EXTENSIONS_PLUGIN), "origins" => __("Countries", DJS_EXTENSIONS_PLUGIN),
        ][$metric];
    }
    if ($period === "") {
        return [
            "online" => __("Online now", DJS_EXTENSIONS_PLUGIN),
            "posts" => __("Published", DJS_EXTENSIONS_PLUGIN),
            "comments" => __("Discussed", DJS_EXTENSIONS_PLUGIN),
        ][$metric];
    }
    if (ctype_digit($period)) {
        /* translators: %d: Anzahl Tage */
        return sprintf(__("Last %d days", DJS_EXTENSIONS_PLUGIN), (int) $period);
    }
    return [
        "today" => __("Today", DJS_EXTENSIONS_PLUGIN),
        "yesterday" => __("Yesterday", DJS_EXTENSIONS_PLUGIN),
        "total" => __("In total", DJS_EXTENSIONS_PLUGIN),
    ][$period];
}

// The [djs_stat value="..." class="class"] shortcode
function djs_stat_shortcode($atts, $content = null) {
    $atts = shortcode_atts([
        'value' => 'visitors_today',
        'top'   => '3',
        'class' => 'widget blog-stats',
        'style' => '',
        'id'    => '',
    ], $atts);

    $keys = array_filter(array_map("trim", explode(",", (string) $atts['value'])), "strlen");
    $single = count($keys) === 1 && !empty($content);
    $items = "";
    foreach ($keys as $key) {
        $parsed = djs_stat_parse($key);
        if (!$parsed) {
            continue;
        }
        if (isset(DJS_STAT_SHARES[$parsed[0]])) {
            $text = djs_stat_shares($parsed[0], $parsed[1], (int) $atts['top']);
        } else {
            $n = djs_stat_number($parsed[0], $parsed[1]);
            $text = $n === null ? null : djs_stat_amount($parsed[0], $n);
        }
        if ($text === null) {
            continue;
        }
        // eigener Text davor wie bei [jp_bf_count], sonst die Beschriftung des Werts
        $items .= "<li>" . ($single ? $content : esc_html(djs_stat_label($parsed[0], $parsed[1])) . ": ") . esc_html($text) . "</li>";
    }
    if ($items === "") {
        // Besucher sehen nichts; wer es aendern kann, sieht den Grund
        if (!current_user_can("manage_options")) {
            return "";
        }
        $items = "<li>" . esc_html__("[djs_stat]: nothing to show - unknown value, or the figures of the visitor statistics are not public (Settings > Visitor statistics).", DJS_EXTENSIONS_PLUGIN) . "</li>";
    }
    // Angaben wie bei [div] aufbereitet (shortcodes_div.php)
    return '<div' . djs_shortcode_box_attributes($atts['class'], $atts['style'], $atts['id']) . '><ul>' . $items . "</ul></div>";
}
add_shortcode('djs_stat', 'djs_stat_shortcode');
