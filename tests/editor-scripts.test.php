<?php
/*
 * Created on   : Mon Dec 14 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : editor-scripts.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Prueft die Abhaengigkeiten der Skripte, die das Plugin mit WordPress-Paketen anmeldet:
 *   php tests/editor-scripts.test.php
 *   - Jedes Paket, das ein Skript als wp.<name> nutzt, steht in seinen Abhaengigkeiten
 *     (wp.blockEditor -> "wp-block-editor"). Fehlt eines, laeuft das Skript nur, solange ein
 *     anderes das Paket zufaellig mitbringt.
 *   - Keine Abhaengigkeit, die das Skript nicht nutzt.
 *   - Skripte fuer den Block-Editor (enqueue_block_editor_assets) haengen nie an "wp-editor": Der
 *     Hook laeuft auch im Widgets-Editor, dort meldet WordPress das Paket als fehlerhaft
 *     eingereiht, und es wirft "Store core/interface is already registered".
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$wurzel = dirname(__DIR__);
$fehler = [];
$skripte = 0;

/** "blockEditor" -> "wp-block-editor" */
function paket(string $name): string {
    return "wp-" . strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $name));
}

foreach (glob($wurzel . "/functions/*.php") as $datei) {
    $php = file_get_contents($datei);
    $name = basename($datei);
    // wp_enqueue_script/wp_register_script("handle", ... . "js/datei.js", [abhaengigkeiten]
    preg_match_all('~wp_(?:enqueue|register)_script\(\s*"([^"]+)",[^;]*?"(js/[^"]+\.js)",\s*\[([^\]]*)\]~', $php, $treffer, PREG_SET_ORDER);
    foreach ($treffer as [, $handle, $js, $liste]) {
        preg_match_all('~[\'"]([^\'"]+)[\'"]~', $liste, $m);
        $abh = $m[1];
        $wp = array_values(array_filter($abh, fn($a) => str_starts_with($a, "wp-")));
        if ($wp === []) {
            continue; // kein WordPress-Paket (jQuery u. a.)
        }
        $skripte++;
        $quelle = @file_get_contents($wurzel . "/assets/" . $js);
        if ($quelle === false) {
            $fehler[] = "$name: $handle - assets/$js fehlt";
            continue;
        }
        $quelle = preg_replace('~/\*.*?\*/|//[^\n]*~s', "", $quelle);
        preg_match_all('~\bwp\.([a-zA-Z]+)\b~', $quelle, $m);
        $genutzt = array_values(array_unique(array_map("paket", $m[1])));
        foreach (array_diff($genutzt, $wp) as $p) {
            $fehler[] = "$name: $handle nutzt $p, es fehlt in den Abhaengigkeiten";
        }
        foreach (array_diff($wp, $genutzt) as $p) {
            $fehler[] = "$name: $handle haengt an $p, nutzt es aber nicht";
        }
        // Funktion, in der das Skript angemeldet wird, und ihr Hook
        if (preg_match('~function\s+(\w+)\s*\([^)]*\)\s*\{[^}]*"' . preg_quote($handle, "~") . '"~s', $php, $f)
            && preg_match('~add_action\(\s*[\'"]enqueue_block_editor_assets[\'"],\s*[\'"]' . $f[1] . '[\'"]~', $php)
            && in_array("wp-editor", $abh, true)) {
            $fehler[] = "$name: $handle laeuft auch im Widgets-Editor und darf nicht an wp-editor haengen (wp.blockEditor nutzen)";
        }
    }
}

if ($skripte === 0) {
    $fehler[] = "keine Skripte mit WordPress-Paketen gefunden - Muster passt nicht mehr";
}
foreach ($fehler as $f) {
    echo "FEHLER: $f\n";
}
echo $fehler ? count($fehler) . " Fehler.\n" : "OK: $skripte Skripte mit WordPress-Paketen geprueft\n";
exit($fehler ? 1 : 0);
