<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-public.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Kurzcode [djs_stat] (stats-public.php): Angaben, Schalter "oeffentlich", Zwischenspeicher und
// Ausgabe.
//
// Ohne Datenbank: geladen werden nur die reinen Hilfsdateien von WordPress (plugin, formatting,
// kses, shortcodes) aus der Installation, in der das Plugin liegt, oder aus dem Verzeichnis im
// ersten Argument. Optionen, Transients und die Datenbank sind Attrappen - die Datenbank merkt
// sich jede Abfrage und antwortet mit festen Zahlen.
//
// Aufruf: php tests/stats-public.test.php [wordpress-verzeichnis]

if (PHP_SAPI !== "cli") {
    exit;
}

$wp = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";
if (!is_file($wp . "wp-includes/kses.php")) {
    fwrite(STDERR, "WordPress nicht gefunden: $wp\n");
    exit(2);
}
define("ABSPATH", $wp);
define("WPINC", "wp-includes");
define("DJS_EXTENSIONS_PLUGIN", "djs-wallstreet-pro-extensions");
define("MINUTE_IN_SECONDS", 60);
define("HOUR_IN_SECONDS", 3600);
define("DAY_IN_SECONDS", 86400);

function translate($text, $domain = "default") { return $text; }
function __($text, $domain = "default") { return $text; }
function _x($text, $context, $domain = "default") { return $text; }
function _n($single, $plural, $number, $domain = "default") { return $number == 1 ? $single : $plural; }
function esc_html__($text, $domain = "default") { return esc_html($text); }
function esc_attr__($text, $domain = "default") { return esc_attr($text); }
function is_multisite() { return false; }
function is_admin() { return false; }
function get_user_locale($user = 0) { return "de_DE"; }
function absint($value) { return abs((int) $value); }

foreach (["compat-utf8.php", "compat.php", "plugin.php", "utf8.php"] as $file) {
    if (is_file(ABSPATH . WPINC . "/" . $file)) {
        require_once ABSPATH . WPINC . "/" . $file;
    }
}

// Optionen ohne Datenbank (get_option fragt zuerst den Filter pre_option)
$GLOBALS["djs_test_options"] = ["blog_charset" => "UTF-8", "active_plugins" => [], "home" => "https://example.test", "siteurl" => "https://example.test", "timezone_string" => "UTC", "gmt_offset" => 0];
// Zahlen in deutscher Schreibweise (number_format_i18n)
$wp_locale = (object) ["number_format" => ["thousands_sep" => ".", "decimal_point" => ","]];
add_filter("pre_option", static function ($pre, $option) {
    return $GLOBALS["djs_test_options"][$option] ?? $pre;
}, 10, 2);
// Transients ohne Datenbank: WordPress legt sie mit einem dauerhaften Objekt-Cache dort ab
$GLOBALS["djs_test_transients"] = [];
$GLOBALS["djs_test_ttl"] = [];
function wp_using_ext_object_cache($using = null) { return true; }
function wp_cache_get($key, $group = "", $force = false, &$found = null) { return $GLOBALS["djs_test_transients"][$key] ?? false; }
function wp_cache_set($key, $value, $group = "", $expiration = 0) { $GLOBALS["djs_test_transients"][$key] = $value; $GLOBALS["djs_test_ttl"][$key] = $expiration; return true; }

require ABSPATH . WPINC . "/functions.php";
require ABSPATH . WPINC . "/formatting.php";
require ABSPATH . WPINC . "/http.php";
foreach (["class-wp-token-map.php", "html-api/html5-named-character-references.php", "html-api/class-wp-html-decoder.php", "html-api/class-wp-html-attribute-token.php", "html-api/class-wp-html-span.php", "html-api/class-wp-html-text-replacement.php", "html-api/class-wp-html-tag-processor.php"] as $file) {
    if (is_file(ABSPATH . WPINC . "/" . $file)) {
        require_once ABSPATH . WPINC . "/" . $file;
    }
}
require ABSPATH . WPINC . "/kses.php";
require ABSPATH . WPINC . "/shortcodes.php";

// Inhalte und Rechte
$GLOBALS["djs_test_admin"] = false;
function current_user_can($capability) { return $GLOBALS["djs_test_admin"]; }
function wp_count_posts($type = "post") { return (object) ["publish" => 1234, "draft" => 7]; }
function wp_count_comments($post_id = 0) { return (object) ["approved" => 1, "spam" => 99]; }

// Datenbank: jede Abfrage wird gemerkt
class Djs_Test_Db {
    public $prefix = "wp_";
    public $queries = [];
    public function prepare($query, ...$args) {
        $args = isset($args[0]) && is_array($args[0]) ? $args[0] : $args;
        return vsprintf(str_replace(["%s", "%d"], ["'%s'", "%d"], $query), $args);
    }
    public function get_row($query, $output = OBJECT) {
        $this->queries[] = $query;
        return ["visits" => "40", "visitors" => "30", "views" => "100", "countries" => "5"];
    }
    public function get_var($query) {
        $this->queries[] = $query;
        return str_contains($query, "last_seen") ? "3" : "12";
    }
    public function get_results($query, $output = OBJECT) {
        $this->queries[] = $query;
        // Verteilung: Geraete, sonst Namen ohne eigene Beschriftung; ein Eintrag aus fremder Hand
        if (str_contains($query, "GROUP BY k")) {
            return str_contains($query, "device") ? [["k" => "desktop", "visits" => "62"], ["k" => "mobile", "visits" => "35"], ["k" => "tablet", "visits" => "3"]]
                : [["k" => "Firefox", "visits" => "2"], ["k" => "<b>x</b>", "visits" => "1"], ["k" => "Safari", "visits" => "1"], ["k" => "Edge", "visits" => "0"]];
        }
        // Automatisierte Besuche: heute 300 Aufrufe, im laufenden Monat 500
        if (str_contains($query, "GROUP BY day") && !str_contains($query, "NOT (")) {
            return [["k" => gmdate("Y-m-d"), "views" => "300"]];
        }
        if (str_contains($query, "dim = 'auto'")) {
            return [["month" => gmdate("Y-m"), "views" => "500"]];
        }
        // Verlauf je Tag: nur zwei Tage haben Besuche
        if (str_contains($query, "GROUP BY day")) {
            return [["k" => gmdate("Y-m-d"), "visitors" => "7", "views" => "20"], ["k" => gmdate("Y-m-d", time() - 2 * 86400), "visitors" => "4", "views" => "9"]];
        }
        // Monatsstatistik: ein eigener Monat (der laufende, aelterer Stand) und zwei von Jetpack
        $month = gmdate("Y-m");
        return [
            ["month" => "2020-01", "dim" => "jetpack", "visits" => 0, "visitors" => 500, "views" => 1000, "bounces" => 0, "seconds" => 0],
            ["month" => "2020-02", "dim" => "jetpack", "visits" => 0, "visitors" => 600, "views" => 2000, "bounces" => 0, "seconds" => 0],
            ["month" => $month, "dim" => "total", "visits" => 10, "visitors" => 8, "views" => 60, "bounces" => 1, "seconds" => 5],
        ];
    }
}
if (!defined("OBJECT")) {
    define("OBJECT", "OBJECT");
}
define("ARRAY_A", "ARRAY_A");
$wpdb = new Djs_Test_Db();

// Diagramm-Baustein des AngularJS-Plugins: gibt seine Angaben als JSON zurueck
$GLOBALS["djs_test_chart"] = true;
function djs_chart_shortcode($atts): string { return "<chart>" . esc_html(wp_json_encode($atts)) . "</chart>"; }
function chart_of(string $shortcode): ?array {
    $out = render_post($shortcode);
    return preg_match('~^<chart>(.*)</chart>$~s', $out, $m) ? json_decode(html_entity_decode($m[1], ENT_QUOTES), true) : null;
}

$plugin = dirname(__DIR__) . "/";
require $plugin . "includes/shortcodes_div.php";
require $plugin . "functions/basic/stats-geo.php";
require $plugin . "functions/basic/stats.php";
require $plugin . "functions/basic/stats-months.php";
require $plugin . "functions/basic/stats-admin.php";
require $plugin . "functions/basic/stats-public.php";

$failed = 0;
$count = 0;
function check(string $name, bool $ok, string $detail = ""): void {
    global $failed, $count;
    $count++;
    if (!$ok) {
        $failed++;
        echo "FEHLER: $name\n" . ($detail !== "" ? "  $detail\n" : "");
    }
}
function fresh(bool $public, bool $installed = true): void {
    $GLOBALS["djs_test_transients"] = [];
    $GLOBALS["djs_test_ttl"] = [];
    $GLOBALS["wpdb"]->queries = [];
    $GLOBALS["djs_test_options"][DJS_STATS_OPTION] = ["enabled" => true, "public" => $public];
    $GLOBALS["djs_test_options"][DJS_STATS_DB_OPTION] = $installed ? DJS_STATS_DB : "";
}
// Beitragstext eines Mitarbeiters: kses beim Speichern, dann die Filter von the_content.
// Zurueck kommt das Ergebnis ohne den Absatz, den wpautop um den Kurzcode legt.
function render_post(string $content): string {
    return preg_replace('~^<p>(.*)</p>$~s', '$1', trim(do_shortcode(wptexturize(wpautop(wp_kses($content, "post"))))));
}

/* -------------------------------------------------------------------------
 *  Angaben
 * ---------------------------------------------------------------------- */

check("Wert ohne Zeitraum: 30 Tage", djs_stat_parse("visitors") === ["visitors", "30"]);
check("Heute", djs_stat_parse(" Views_Today ") === ["views", "today"]);
check("Gestern", djs_stat_parse("visits_yesterday") === ["visits", "yesterday"]);
check("Tage", djs_stat_parse("countries_365") === ["countries", "365"]);
check("Ein Tag ist heute", djs_stat_parse("views_1") === ["views", "today"]);
check("Alles", djs_stat_parse("views_total") === ["views", "total"]);
check("Ohne Zeitraum", djs_stat_parse("online") === ["online", ""] && djs_stat_parse("posts") === ["posts", ""]);
foreach (["", "hits", "views_0", "views_366", "views_week", "posts_30", "online_today", "views_30_7", "views;drop", "views_-5", "views_9999"] as $bad) {
    check("Unbekannte Angabe: '$bad'", djs_stat_parse($bad) === null);
}
foreach (array_keys(DJS_STAT_METRICS) as $metric) {
    $parsed = djs_stat_parse($metric);
    check("Beschriftung fuer $metric", $parsed !== null && djs_stat_label(...$parsed) !== "");
    check("Einheit oder Verteilung fuer $metric", isset(DJS_STAT_SHARES[$metric]) ? isset(DJS_STATS_MONTH_DIMS[DJS_STAT_SHARES[$metric]]) : str_contains(djs_stat_amount($metric, 1500), "1.500"));
}
check("Zeitraum: 7 Tage enden heute", djs_stat_days("7") === [gmdate("Y-m-d", time() - 6 * 86400), gmdate("Y-m-d")]);
check("Zeitraum: heute", djs_stat_days("today") === [gmdate("Y-m-d"), gmdate("Y-m-d")]);

/* -------------------------------------------------------------------------
 *  Schalter "oeffentlich"
 * ---------------------------------------------------------------------- */

// Kurzcodes darf jeder Autor setzen - die Zahlen der Besucher gibt es erst mit dem Schalter
fresh(false);
check("Vorgabe: nicht oeffentlich", djs_stats_settings()["public"] === false);
$out = render_post('[djs_stat value="visitors_today, views_30, views_total, countries, online, devices, origins_total"]');
check("Aus: keine Ausgabe", $out === "", $out);
check("Aus: keine Abfrage", $wpdb->queries === [], implode(" | ", $wpdb->queries));
check("Aus: nichts gemerkt", $GLOBALS["djs_test_transients"] === []);
$out = render_post('[djs_stat value="visitors_today, posts, comments"]');
check("Aus: Beitraege und Kommentare bleiben", !str_contains($out, "visitor") && str_contains($out, "1.234 posts") && str_contains($out, "1 comment<"), $out);
$GLOBALS["djs_test_admin"] = true;
$out = render_post('[djs_stat value="visitors_today"]');
check("Aus: Hinweis fuer den Administrator", str_contains($out, "not public") && !preg_match('/\d/', $out), $out);
$GLOBALS["djs_test_admin"] = false;

fresh(true, false);
check("Tabellen fehlen: keine Ausgabe, keine Abfrage", render_post('[djs_stat value="views_30"]') === "" && $wpdb->queries === []);

/* -------------------------------------------------------------------------
 *  Zahlen
 * ---------------------------------------------------------------------- */

fresh(true);
$out = render_post('[djs_stat value="visitors_today, visits_today, views_today, countries_today"]');
check("Ein Zeitraum: eine Abfrage fuer alle Werte", count($wpdb->queries) === 1, implode(" | ", $wpdb->queries));
check("Heute: Tag in der Abfrage", str_contains($wpdb->queries[0], "BETWEEN '" . gmdate("Y-m-d") . "' AND '" . gmdate("Y-m-d") . "'"), $wpdb->queries[0]);
check("Liste mit Beschriftung", $out === '<div class="widget blog-stats"><ul><li>Today: 30 visitors</li><li>Today: 40 visits</li><li>Today: 100 page views</li><li>Today: 5 countries of origin</li></ul></div>', $out);
render_post('[djs_stat value="views_today"]');
check("Zweiter Aufruf aus dem Zwischenspeicher", count($wpdb->queries) === 1);
check("Fuenf Minuten gemerkt", ($GLOBALS["djs_test_ttl"]["djs_stat_today"] ?? 0) === 300);

fresh(true);
$out = render_post('[djs_stat value="online"]Gerade da: [/djs_stat]');
check("Einzelwert mit eigenem Text", $out === '<div class="widget blog-stats"><ul><li>Gerade da: 3 visitors</li></ul></div>', $out);
check("Online: eine Minute gemerkt", ($GLOBALS["djs_test_ttl"]["djs_stat_online"] ?? 0) === 60);
check("Online: letzte fuenf Minuten", (bool) preg_match('/last_seen >= (\d+)/', $wpdb->queries[0], $m) && abs(time() - 300 - (int) $m[1]) < 5, $wpdb->queries[0]);

// Alles: Monate von Jetpack + laufender Monat, dort die einzelnen Besuche, wo sie mehr ergeben
fresh(true);
$out = render_post('[djs_stat value="views_total, visitors_total, visits_total, countries_total"]');
check("Alles: Aufrufe 1000 + 2000 + max(60, 100)", str_contains($out, "In total: 3.100 page views"), $out);
check("Alles: Besucher 500 + 600 + max(8, 30)", str_contains($out, "In total: 1.130 visitors"), $out);
check("Alles: Besuche nur selbst erfasste", str_contains($out, "In total: 40 visits"), $out);
check("Alles: Laender", str_contains($out, "In total: 12 countries of origin"), $out);

fresh(true);
$out = render_post('[djs_stat value="hits, views_9999"]');
check("Nur unbekannte Angaben: keine Ausgabe", $out === "" && $wpdb->queries === [], $out);
$out = render_post('[djs_stat value="hits, posts"]');
check("Unbekannte Angabe faellt weg", $out === '<div class="widget blog-stats"><ul><li>Published: 1.234 posts</li></ul></div>', $out);

/* -------------------------------------------------------------------------
 *  Verteilungen
 * ---------------------------------------------------------------------- */

fresh(true);
$out = render_post('[djs_stat value="devices"]');
check("Geraete: Anteile mit Beschriftung", $out === '<div class="widget blog-stats"><ul><li>Devices: 62 % Desktop, 35 % Phone, 3 % Tablet</li></ul></div>', $out);
check("Geraete: 30 Tage aus den Besuchen, ohne leere Angabe", str_contains($wpdb->queries[0], "wp_djs_stats_visits") && str_contains($wpdb->queries[0], "device <> ''") && str_contains($wpdb->queries[0], "BETWEEN '" . gmdate("Y-m-d", time() - 29 * 86400) . "'"), $wpdb->queries[0]);
render_post('[djs_stat value="devices" top="1"]');
check("Geraete: zweiter Aufruf aus dem Zwischenspeicher", count($wpdb->queries) === 1);
$out = render_post('[djs_stat value="devices_30" top="1"]Meist: [/djs_stat]');
check("top=1 mit eigenem Text", $out === '<div class="widget blog-stats"><ul><li>Meist: 62 % Desktop</li></ul></div>', $out);
$out = render_post('[djs_stat value="devices" top="999"]');
check("top hoechstens " . DJS_STAT_SHARE_TOP, substr_count($out, "%") === 3, $out);
$out = render_post('[djs_stat value="devices" top="-4"]');
check("top mindestens 1", substr_count($out, "%") === 1, $out);

fresh(true);
$out = render_post('[djs_stat value="browsers_total" top="2"]');
check("Alles: aus der Monatsstatistik", str_contains($wpdb->queries[0], "wp_djs_stats_months") && str_contains($wpdb->queries[0], "dim = 'browser'"), $wpdb->queries[0]);
check("Anteil am Ganzen, nicht an den gezeigten", str_contains($out, "Browsers: 50 % Firefox, 25 % "), $out);
check("Eintrag aus der Datenbank bleibt Text", !str_contains($out, "<b>") && str_contains($out, "&lt;b&gt;x&lt;/b&gt;"), $out);
foreach (array_keys(DJS_STAT_SHARES) as $metric) {
    fresh(true);
    $out = render_post('[djs_stat value="' . $metric . '_7"]');
    check("Verteilung $metric", str_contains($out, " % ") && count($wpdb->queries) === 1, $out);
}

/* -------------------------------------------------------------------------
 *  Diagramme
 * ---------------------------------------------------------------------- */

check("Verlauf: Vorgaben", djs_stat_chart_parse("days") === ["days", 30] && djs_stat_chart_parse("months") === ["months", 12] && djs_stat_chart_parse("years") === ["years", 0]);
check("Verlauf: Abschnitte", djs_stat_chart_parse(" Months_240 ") === ["months", 240] && djs_stat_chart_parse("days_365") === ["days", 365]);
foreach (["days_1", "days_366", "months_241", "years_3", "weeks", "days_x", ""] as $bad) {
    check("Verlauf unbekannt: '$bad'", djs_stat_chart_parse($bad) === null);
}

fresh(false);
check("Aus: kein Diagramm, keine Abfrage", render_post('[djs_stat_chart value="months"]') === "" && render_post('[djs_stat_chart value="devices"]') === "" && $wpdb->queries === []);
$GLOBALS["djs_test_admin"] = true;
check("Aus: Hinweis fuer den Administrator", str_contains(render_post('[djs_stat_chart value="months"]'), "not public"));
$GLOBALS["djs_test_admin"] = false;

fresh(true);
$chart = chart_of('[djs_stat_chart value="days_3" title="Verlauf" height="20rem"]');
check("Tage: Linie, moegliche Bots als dritte Reihe gestrichelt", ($chart["type"] ?? "") === "line" && json_decode($chart["series"]) === ["Visitors", "Page views", "Possible bots (page views)"] && ($chart["dashed"] ?? "") === "3" && !isset($chart["lines"]), json_encode($chart));
check("Tage: jeder Tag, ohne Besuch 0", json_decode($chart["values"] ?? "") === [[4, 0, 7], [9, 0, 20], [0, 0, 300]] && count(json_decode($chart["labels"])) === 3, json_encode($chart));
$plain = chart_of('[djs_stat_chart value="days_3" bots="0"]');
check("bots=0: nur Besucher und Seitenaufrufe", json_decode($plain["series"] ?? "") === ["Visitors", "Page views"] && count(json_decode($plain["values"])) === 2 && !isset($plain["dashed"]), json_encode($plain));
check("Titel und Hoehe gehen an [djs-chart]", ($chart["title"] ?? "") === "Verlauf" && ($chart["height"] ?? "") === "20rem");
chart_of('[djs_stat_chart value="days_3"]');
check("Tage: zwei Abfragen, weitere Aufrufe aus dem Zwischenspeicher", count($wpdb->queries) === 2);

fresh(true);
$chart = chart_of('[djs_stat_chart value="months_2" type="area"]');
check("Monate: die letzten zwei, aeltester zuerst, Bots im laufenden", json_decode($chart["values"] ?? "") === [[600, 8], [2000, 60], [0, 500]], json_encode($chart));
check("Eigene Diagrammart", ($chart["type"] ?? "") === "area");
$chart = chart_of('[djs_stat_chart value="months_2"]');
check("Monate: Balken mit den Bots als gestrichelte Linie darueber", ($chart["type"] ?? "") === "combo" && ($chart["lines"] ?? "") === "3" && ($chart["dashed"] ?? "") === "3", json_encode($chart));
$chart = chart_of('[djs_stat_chart value="months_2" bots="no"]');
check("Monate ohne Bots: Balken", ($chart["type"] ?? "") === "bar" && !isset($chart["lines"]), json_encode($chart));
fresh(true);
$chart = chart_of('[djs_stat_chart value="years"]');
check("Jahre: Monate eines Jahres zusammen", json_decode($chart["labels"] ?? "") === ["2020", gmdate("Y")] && json_decode($chart["values"])[1][0] === 3000 && json_decode($chart["values"])[2] === [0, 500], json_encode($chart));

fresh(true);
$chart = chart_of('[djs_stat_chart value="devices"]');
check("Verteilung: Ring mit Besuchen", ($chart["type"] ?? "") === "doughnut" && json_decode($chart["labels"]) === ["Desktop", "Phone", "Tablet"] && json_decode($chart["values"]) === [62, 35, 3], json_encode($chart));
$chart = chart_of('[djs_stat_chart value="devices" top="2"]');
check("Verteilung: Rest als Sonstige", json_decode($chart["labels"] ?? "") === ["Desktop", "Phone", "Other"] && json_decode($chart["values"]) === [62, 35, 3], json_encode($chart));
fresh(true);
$chart = chart_of('[djs_stat_chart value="browsers_total"]');
check("Verteilung: Eintrag aus der Datenbank nur als JSON-Text", in_array("<b>x</b>", json_decode($chart["labels"] ?? "[]"), true), json_encode($chart));

fresh(true);
check("Unbekannter Wert und Zahl statt Verteilung: nichts", render_post('[djs_stat_chart value="hits"]') === "" && render_post('[djs_stat_chart value="views_30"]') === "" && $wpdb->queries === []);

// Chart.js wird nur geladen, wenn die Seite ein Diagramm meldet
$GLOBALS["djs_test_options"] += ["widget_text" => [], "widget_custom_html" => [], "widget_block" => []];
$GLOBALS["wp_query"] = (object) ["posts" => [(object) ["post_content" => "Text ohne Diagramm"]]];
check("Seite ohne Diagramm: nichts gemeldet", apply_filters("djs_charts_needed", "") === "");
$GLOBALS["wp_query"]->posts[] = (object) ["post_content" => 'Text [djs_stat_chart value="months"]'];
check("Seite mit [djs_stat_chart]: gemeldet", apply_filters("djs_charts_needed", "") === "declarative");
check("Schon gemeldet bleibt", apply_filters("djs_charts_needed", "script") === "script");
$GLOBALS["wp_query"] = (object) ["posts" => []];
$GLOBALS["djs_test_options"]["widget_block"] = [3 => ["content" => '[djs_stat_chart value="devices"]']];
check("Diagramm in einem Widget: gemeldet", apply_filters("djs_charts_needed", "") === "declarative");

// Automatisierte Besuche (stats.php) zaehlen in keiner Abfrage auf die Besuche mit
fresh(true);
render_post('[djs_stat value="views_7, online, devices_7, views_total"][djs_stat_chart value="days_7"]');
$on_visits = array_filter($wpdb->queries, static fn(string $q): bool => str_contains($q, "wp_djs_stats_visits"));
check("Sieben Abfragen auf die Besuche", count($on_visits) === 7, implode(" | ", $on_visits));
$humans = array_filter($on_visits, static fn(string $q): bool => str_contains($q, "NOT (views >= " . DJS_STATS_VISIT_MAX_VIEWS));
$bots = array_filter($on_visits, static fn(string $q): bool => !str_contains($q, "NOT (") && str_contains($q, "AND (views >= " . DJS_STATS_VISIT_MAX_VIEWS));
check("Sechs davon nur mit Lesern, eine nur mit den automatisierten (gestrichelte Linie)", count($humans) === 6 && count($bots) === 1, implode(" | ", $on_visits));

add_filter("djs_stat_cache_seconds", static fn() => 0);
fresh(true);
render_post('[djs_stat value="views_7"][djs_stat value="views_7"]');
check("Zwischenspeicher 0: jedes Mal gefragt, nichts gemerkt", count($wpdb->queries) === 2 && $GLOBALS["djs_test_transients"] === []);
remove_all_filters("djs_stat_cache_seconds");

/* -------------------------------------------------------------------------
 *  Angaben aus dem Beitragstext
 * ---------------------------------------------------------------------- */

fresh(true);
$out = render_post('[djs_stat value="posts" class=\'x" onmouseover="alert(1)\' id=\'a" onclick="alert(2)\' style=\'color:red" onfocus="alert(3)\']');
check("Kein Ereignis-Attribut aus class, id oder style", !preg_match('/<[^>]*\son\w+\s*=/i', $out), $out);
$out = render_post('[djs_stat value=\'posts"><script>alert(1)</script>\']');
check("Angabe value kommt nie in die Seite", !str_contains($out, "script") && !str_contains($out, "alert"), $out);

echo $failed === 0 ? "OK: $count Pruefungen\n" : "$failed von $count Pruefungen fehlgeschlagen\n";
exit($failed === 0 ? 0 : 1);
