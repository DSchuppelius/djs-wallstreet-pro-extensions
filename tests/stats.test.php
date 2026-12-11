<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Besucherstatistik: Drossel fuer neue Besuche (stats.php) und Grenze des eigenen Zeitraums
// (stats-admin.php).
//
// Ohne Datenbank: geladen wird nur plugin.php von WordPress (Hooks) aus der Installation, in der das
// Plugin liegt, oder aus dem Verzeichnis im ersten Argument. Transients, Optionen und die
// uebrigen WordPress-Funktionen sind Attrappen.
//
// Aufruf: php tests/stats.test.php [wordpress-verzeichnis]

if (PHP_SAPI !== "cli") {
    exit;
}

$wp = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";
if (!is_file($wp . "wp-includes/plugin.php")) {
    fwrite(STDERR, "WordPress nicht gefunden: $wp\n");
    exit(2);
}
define("ABSPATH", $wp);
define("WPINC", "wp-includes");
define("DJS_EXTENSIONS_PLUGIN", "djs-wallstreet-pro-extensions");
define("HOUR_IN_SECONDS", 3600);
define("DAY_IN_SECONDS", 86400);
require ABSPATH . WPINC . "/plugin.php";

$GLOBALS["djs_test_transients"] = [];
$GLOBALS["djs_test_options"] = [];
function get_transient($key) { return $GLOBALS["djs_test_transients"][$key] ?? false; }
function set_transient($key, $value, $expiration = 0) { $GLOBALS["djs_test_transients"][$key] = $value; return true; }
function get_option($key, $default = false) { return $GLOBALS["djs_test_options"][$key] ?? $default; }
function is_multisite() { return false; }
function wp_hash($data, $scheme = "auth") { return hash_hmac("md5", $data, "test-" . $scheme); }
function wp_date($format, $timestamp = null) { return gmdate($format, $timestamp ?? time()); }
function wp_unslash($value) { return is_string($value) ? stripslashes($value) : $value; }
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }

$plugin = dirname(__DIR__) . "/";
require $plugin . "functions/basic/stats.php";
require $plugin . "functions/basic/stats-admin.php";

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

// Wie viele von $n neuen Besuchen aus den Adressen von $ips nimmt die Drossel an?
function allowed(int $n, callable $ips): int {
    $ok = 0;
    for ($i = 0; $i < $n; $i++) {
        $ok += djs_stats_allow_new_visit($ips($i)) ? 1 : 0;
    }
    return $ok;
}
function reset_throttle(): void {
    $GLOBALS["djs_test_transients"] = [];
    remove_all_filters("djs_stats_new_visits_per_ip");
    remove_all_filters("djs_stats_new_visits_per_site");
}

/* -------------------------------------------------------------------------
 *  Netz einer Adresse
 * ---------------------------------------------------------------------- */

check("IPv4 bleibt die Adresse", djs_stats_client_net("203.0.113.7") === "203.0.113.7");
check("IPv6: gleiches /64", djs_stats_client_net("2001:db8:1:2:3:4:5:6") === djs_stats_client_net("2001:db8:1:2:ffff::1"));
check("IPv6: anderes /64", djs_stats_client_net("2001:db8:1:2::1") !== djs_stats_client_net("2001:db8:1:3::1"));
check("Ungueltige Adresse", djs_stats_client_net("kein-ip") === "");

/* -------------------------------------------------------------------------
 *  Drossel
 * ---------------------------------------------------------------------- */

reset_throttle();
$n = DJS_STATS_NEW_VISITS_PER_IP;
check("Je IPv4-Adresse $n neue Besuche je Stunde", allowed($n + 10, static fn() => "203.0.113.7") === $n);
check("Andere Adresse unberuehrt", djs_stats_allow_new_visit("203.0.113.8"));

reset_throttle();
check("IPv6: wechselnde Adressen im selben /64 zaehlen zusammen", allowed($n + 10, static fn($i) => "2001:db8:1:2::" . dechex($i + 1)) === $n);

reset_throttle();
add_filter("djs_stats_new_visits_per_site", static fn() => 50);
check("Je Seite hoechstens die Grenze, auch von vielen Adressen", allowed(80, static fn($i) => "198.51.100." . ($i + 1)) === 50);

// Hinter einem Proxy ohne Filter djs_stats_client_ip sehen alle Besucher gleich aus (private oder
// Loopback-Adresse) - die Grenze je Adresse darf dann nicht greifen, die je Seite schon.
check("Besucheradresse: oeffentliche IPv4", djs_stats_is_client_address("203.0.113.7"));
check("Besucheradresse: oeffentliche IPv6", djs_stats_is_client_address("2a01:4f8::1"));
foreach (["10.0.0.5", "172.20.0.1", "192.168.251.94", "127.0.0.1", "169.254.1.1", "::1", "fd00::1", "fe80::1", ""] as $proxy) {
    check("Keine Besucheradresse: '$proxy'", !djs_stats_is_client_address($proxy));
}

reset_throttle();
check("Proxy-Adresse: keine Grenze je Adresse", allowed($n * 3, static fn() => "192.168.251.94") === $n * 3);

reset_throttle();
add_filter("djs_stats_new_visits_per_site", static fn() => 50);
check("Proxy-Adresse: Grenze je Seite gilt weiter", allowed(80, static fn() => "127.0.0.1") === 50);

reset_throttle();
add_filter("djs_stats_new_visits_per_ip", static fn() => 0);
check("Grenze 0 = ohne Grenze", allowed($n * 3, static fn() => "203.0.113.7") === $n * 3);

reset_throttle();
djs_stats_allow_new_visit("203.0.113.7");
$stored = implode(" ", array_keys($GLOBALS["djs_test_transients"])) . " " . implode(" ", array_map("strval", $GLOBALS["djs_test_transients"]));
check("Keine IP-Adresse in den Zaehlern", !str_contains($stored, "203.0.113.7"), $stored);
check("Namen der Transients kurz genug (172 Zeichen)", max(array_map("strlen", array_keys($GLOBALS["djs_test_transients"]))) <= 172);

/* -------------------------------------------------------------------------
 *  Eigener Zeitraum
 * ---------------------------------------------------------------------- */

$today = gmdate("Y-m-d");
$_GET = ["range" => "custom", "from" => "1000-01-01", "to" => "9999-12-31"];
$f = djs_stats_filters();
check("Zeitraum endet heute", $f["to"] === $today, $f["to"]);
check("Zeitraum hoechstens so lang wie die Aufbewahrung (400 Tage)", $f["days"] === 400, (string) $f["days"]);

$GLOBALS["djs_test_options"]["djs_stats"] = ["retention" => 30];
$f = djs_stats_filters();
check("Kuerzere Aufbewahrung: kuerzere Spanne", $f["days"] === 30, (string) $f["days"]);
$GLOBALS["djs_test_options"] = [];

$from = gmdate("Y-m-d", time() - 40 * DAY_IN_SECONDS);
$to = gmdate("Y-m-d", time() - 10 * DAY_IN_SECONDS);
$_GET = ["range" => "custom", "from" => $to, "to" => $from];
$f = djs_stats_filters();
check("Gewoehnlicher Zeitraum bleibt (vertauscht eingegeben)", $f["from"] === $from && $f["to"] === $to && $f["days"] === 31, $f["from"] . " - " . $f["to"]);

$_GET = ["range" => "custom", "from" => "2999-01-01", "to" => "2999-02-01"];
$f = djs_stats_filters();
check("Zeitraum in der Zukunft: nur heute", $f["from"] === $today && $f["to"] === $today && $f["days"] === 1, $f["from"] . " - " . $f["to"]);

echo $failed === 0 ? "OK: $count Pruefungen\n" : "$failed von $count Pruefungen fehlgeschlagen\n";
exit($failed === 0 ? 0 : 1);
