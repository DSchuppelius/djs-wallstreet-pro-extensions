<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-chart-loading.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// [djs_stat_chart] zusammen mit dem echten Diagramm-Baustein des AngularJS-Plugins daneben: Laedt
// eine Seite Chart.js (djs_charts_needed())? Einzelseiten und Widgets gleich ("declarative"),
// Listen erst bei der Ausgabe ("on-demand"). Bis 1.27.1 meldete dieses Plugin den Kurzcode selbst
// und ohne Unterschied: Die Startseite lud Chart.js, weil ein gelisteter Beitrag ("Besucher auf
// diesem Blog", Format Bemerkung) Diagramme enthielt, die sie gar nicht ausgibt.
//
// Ohne Datenbank, mit den reinen Hilfsdateien von WordPress. Jeder Fall laeuft in einem eigenen
// Prozess (djs_charts_needed() merkt sich sein Ergebnis je Seitenaufruf). Fehlt das AngularJS-Plugin
// oder ist es aelter als 1.16.0 (kein djs_charts_shortcodes()), wird der Test uebersprungen.
//
// Aufruf: php tests/stats-chart-loading.test.php [wordpress-verzeichnis]

if (PHP_SAPI !== "cli") {
    exit;
}

$wp = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";
$wp = str_starts_with($wp, "--") ? dirname(__DIR__, 4) . "/" : $wp;
if (!is_file($wp . "wp-includes/shortcodes.php")) {
    fwrite(STDERR, "WordPress nicht gefunden: $wp\n");
    exit(2);
}
$charts = dirname(__DIR__, 2) . "/djs-wallstreet-pro-angularjs/includes/charts.php";
if (!is_file($charts) || !str_contains((string) file_get_contents($charts), "function djs_charts_shortcodes(")) {
    echo "stats-chart-loading: uebersprungen (AngularJS-Plugin ab 1.16.0 nicht neben diesem Plugin)\n";
    exit(0);
}

const STAT  = 'Text [djs_stat_chart value="months"] Text';
const PLAIN = "Nur Text ohne Diagramm.";
// Ansicht, Beitraege der Hauptabfrage, Widget-Text => erwartetes djs_charts_needed()
$cases = [
    "Startseite, gelisteter Beitrag mit [djs_stat_chart]" => ["singular" => false, "posts" => [PLAIN, STAT], "expect" => "on-demand"],
    "Einzelseite mit [djs_stat_chart]"                    => ["singular" => true,  "posts" => [STAT],        "expect" => "declarative"],
    "Liste, [djs_stat_chart] im Widget"                   => ["singular" => false, "posts" => [PLAIN], "widget" => STAT, "expect" => "declarative"],
    "Liste ohne Diagramm"                                 => ["singular" => false, "posts" => [PLAIN],       "expect" => ""],
    "Einzelseite ohne Diagramm"                           => ["singular" => true,  "posts" => [PLAIN],       "expect" => ""],
];

$case = null;
foreach ($argv as $arg) {
    if (str_starts_with($arg, "--case=")) {
        $case = (int) substr($arg, 7);
    }
}
if ($case === null) {
    $failed = 0;
    foreach (array_keys($cases) as $i => $name) {
        $out = [];
        exec(escapeshellarg(PHP_BINARY) . " " . escapeshellarg(__FILE__) . " " . escapeshellarg($wp) . " --case=" . $i . " 2>&1", $out, $status);
        if ($status !== 0) {
            $failed++;
            echo "FEHLER  $name\n        " . implode("\n        ", $out) . "\n";
        }
    }
    echo $failed ? "stats-chart-loading: $failed von " . count($cases) . " Faellen fehlgeschlagen\n" : "stats-chart-loading: alle " . count($cases) . " Faelle bestanden\n";
    exit($failed ? 1 : 0);
}

// ---------- Ein Fall ----------
$scene = array_values($cases)[$case];
define("ABSPATH", $wp);
define("WPINC", "wp-includes");
define("DJS_EXTENSIONS_PLUGIN", "djs-wallstreet-pro-extensions");
define("DJS_ANGULARJS_PLUGIN", "djs-wallstreet-pro-angularjs");
define("DJS_ANGULARJS_PLUGIN_ASSETS_PATH", dirname($charts, 2) . "/assets/");
define("DJS_ANGULARJS_PLUGIN_ASSETS_PATH_URI", "https://example.org/assets/");
foreach (["compat-utf8.php", "compat.php", "plugin.php", "class-wp-token-map.php", "utf8.php", "formatting.php", "functions.php", "kses.php", "shortcodes.php"] as $file) {
    if (is_file(ABSPATH . WPINC . "/" . $file)) {
        require_once ABSPATH . WPINC . "/" . $file;
    }
}
add_filter("pre_option_blog_charset", static fn(): string => "UTF-8");
function __($text, $domain = "default") { return $text; }
function esc_html__($text, $domain = "default") { return esc_html($text); }
function is_admin() { return false; }
function is_singular() { return $GLOBALS["scene"]["singular"]; }
function is_feed() { return false; }
foreach (["widget_text", "widget_custom_html", "widget_block"] as $option) {
    add_filter("pre_option_" . $option, static fn() => $option === "widget_block" && isset($scene["widget"]) ? [2 => ["content" => $scene["widget"]]] : []);
}

require $charts;
require dirname(__DIR__) . "/functions/basic/stats-public.php";

$GLOBALS["wp_query"] = (object) ["posts" => array_map(static fn(string $text): object => (object) ["post_content" => $text], $scene["posts"])];
$needed = djs_charts_needed();
if ($needed !== $scene["expect"]) {
    echo 'erwartet "' . $scene["expect"] . '", ist "' . $needed . '"' . "\n";
    exit(1);
}
exit(0);
