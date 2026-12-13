<?php
/*
 * Created on   : Sun Dec 13 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : page-cache.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer das Zusammenspiel mit dem Seiten-Cache, ohne WordPress: php tests/page-cache.test.php
 *   - Ausnahmen bei den User-Agents: Suchmaschinen kommen hinein oder - wenn sie aus dem Cache
 *     bedient werden - wieder heraus; fremde Eintraege bleiben
 *   - Beides gehoert zusammen: wer aus dem Cache bedient wird, bekommt nichts ohne Rueckfrage
 *   - Keine Stelle fragt an der Einstellung vorbei nach isWebBot()
 *   - Ein Wechsel der Einstellung zaehlt als neuer Stand der Regeln
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$wurzel = dirname(__DIR__);
define("ABSPATH", __DIR__ . "/");

$einstellung = false;
$bot = false;
function add_action(...$args): bool { return true; }
function add_filter(...$args): bool { return true; }
function apply_filters(string $hook, $value) { return $value; }
function isWebBot(): bool { return $GLOBALS["bot"]; }
final class Extensions_Plugin_Setup {
    public static function instance(): self { return new self(); }
    public function get(string $key) { return $key === "cache_for_bots" ? $GLOBALS["einstellung"] : null; }
}

// Die beiden Funktionen zur Einstellung stehen bei isWebBot() in iframe.php - hier nur sie laden
preg_match('~/\*\* Sollen Suchmaschinen aus dem Seiten-Cache bedient werden\?.*?\n}\n.*?\nfunction djs_consent_bot\(\): bool \{.*?\n}\n~s', (string) file_get_contents($wurzel . "/functions/basic/iframe.php"), $teil) || exit("djs_consent_bot() nicht gefunden\n");
eval($teil[0]);
require $wurzel . "/functions/basic/page-cache.php";

$fehler = 0;
$bestanden = 0;
function check(string $name, $actual, $expected): void {
    global $fehler, $bestanden;
    if ($actual === $expected) {
        $bestanden++;
        return;
    }
    $fehler++;
    echo "FEHLER: $name\n  erwartet: " . var_export($expected, true) . "\n  erhalten: " . var_export($actual, true) . "\n";
}

/* ---------- Ausnahmen bei den User-Agents ---------- */

$mit = djs_extensions_cache_agents([], false);
check("Vorgabe: alle Kennungen der Suchmaschinen", $mit, DJS_EXTENSIONS_BOT_AGENTS);
check("Vorgabe: eigene Eintraege bleiben vorn stehen", array_slice(djs_extensions_cache_agents(["MeinTool", " Google "], false), 0, 2), ["MeinTool", "Google"]);
check("Vorgabe: nichts doppelt", count(djs_extensions_cache_agents(["MeinTool", "Google"], false)), count(DJS_EXTENSIONS_BOT_AGENTS) + 1);
check("Vorgabe: Text mit einem Eintrag je Zeile", array_slice(djs_extensions_cache_agents("MeinTool\r\n\r\nAnderes", false), 0, 2), ["MeinTool", "Anderes"]);
check("Vorgabe: zweimal angewandt aendert nichts", djs_extensions_cache_agents($mit, false), $mit);
check("Aus dem Cache: Suchmaschinen sind keine Ausnahme mehr", djs_extensions_cache_agents($mit, true), []);
check("Aus dem Cache: eigene Eintraege bleiben", djs_extensions_cache_agents(array_merge(["MeinTool"], $mit, ["Anderes", "GOOGLE"]), true), ["MeinTool", "Anderes"]);
check("Aus dem Cache: ohne Eintraege", djs_extensions_cache_agents(null, true), []);
check("Hin und zurueck", djs_extensions_cache_agents(djs_extensions_cache_agents(["MeinTool"], true), false), array_merge(["MeinTool"], DJS_EXTENSIONS_BOT_AGENTS));

/* ---------- Einwilligung ---------- */

$faelle = [[false, false, false], [true, false, true], [false, true, false], [true, true, false]];
foreach ($faelle as [$ist_bot, $aus_cache, $ohne_rueckfrage]) {
    $bot = $ist_bot;
    $einstellung = $aus_cache;
    check("Suchmaschine " . ($ist_bot ? "ja" : "nein") . ", aus dem Cache " . ($aus_cache ? "ja" : "nein"), djs_consent_bot(), $ohne_rueckfrage);
    // Wer eine gespeicherte Seite bekommen kann, darf keine eigene Fassung bekommen
    $ausgenommen = (bool) array_intersect(["google"], djs_extensions_cache_agents([], djs_extensions_cache_for_bots()));
    check("  eigene Fassung nur ausserhalb des Caches", djs_consent_bot() && !$ausgenommen, false);
}

$einstellung = false;
$ohne = djs_extensions_cache_rules_state();
$einstellung = true;
check("Wechsel der Einstellung ist ein neuer Stand", djs_extensions_cache_rules_state() !== $ohne, true);
check("Stand ohne Einstellung ist die Nummer der Regeln", $ohne, (string) DJS_EXTENSIONS_CACHE_RULES);

/* ---------- Niemand fragt an der Einstellung vorbei ---------- */

$dateiliste = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel . "/functions", FilesystemIterator::SKIP_DOTS));
foreach ($dateiliste as $datei) {
    if ($datei->getExtension() !== "php") {
        continue;
    }
    $pfad = substr($datei->getPathname(), strlen($wurzel) + 1);
    $code = (string) file_get_contents($datei->getPathname());
    // Erlaubt: die Ersatz-Definition und djs_consent_bot() selbst
    $code = preg_replace('/function isWebBot\(\)|return isWebBot\(\) && !djs_extensions_cache_for_bots\(\);/', "", $code);
    $code = preg_replace('~^\s*(//|\*).*$~m', "", (string) $code);
    check("$pfad nimmt djs_consent_bot()", substr_count((string) $code, "isWebBot()"), 0);
}

echo "$bestanden Pruefungen bestanden, $fehler fehlgeschlagen\n";
exit($fehler ? 1 : 0);
