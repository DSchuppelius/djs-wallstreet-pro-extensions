<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : includes.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Prueft, dass include/require keinen Pfad nimmt, den PHP ueber include_path sucht:
 *   php tests/includes.test.php
 * Ein Dateiname allein ("functions.php") wird zuerst im Arbeitsverzeichnis gesucht - ein Aufruf von
 * WP-CLI im Ordner des Themes lud so dessen functions.php statt der des Plugins. Pfade beginnen mit
 * __DIR__, einer Konstante oder einem anderen Ausdruck, nie mit einem relativen Text.
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
if (PHP_SAPI !== "cli") {
    exit;
}

$wurzel = dirname(__DIR__);
$fehler = [];
$dateien = 0;
$einbindungen = 0;
$dateiliste = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel, FilesystemIterator::SKIP_DOTS));
foreach ($dateiliste as $datei) {
    $pfad = substr($datei->getPathname(), strlen($wurzel) + 1);
    if ($datei->getExtension() !== "php" || preg_match('~^(tests|vendor|node_modules|\.git)/~', $pfad)) {
        continue;
    }
    $dateien++;
    $tokens = token_get_all(file_get_contents($datei->getPathname()));
    foreach ($tokens as $i => $token) {
        if (!is_array($token) || !in_array($token[0], [T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE], true)) {
            continue;
        }
        $einbindungen++;
        // Erstes Stueck des Pfad-Ausdrucks, ohne Leerraum, Kommentare und oeffnende Klammern
        for ($j = $i + 1; isset($tokens[$j]); $j++) {
            $t = $tokens[$j];
            if ($t === "(" || (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))) {
                continue;
            }
            break;
        }
        $erstes = $tokens[$j] ?? null;
        if (is_array($erstes) && $erstes[0] === T_CONSTANT_ENCAPSED_STRING && !str_starts_with(trim($erstes[1], "'\""), "/")) {
            $fehler[] = "$pfad:$token[2]: " . $token[1] . " " . $erstes[1];
        }
    }
}

if ($dateien < 3 || $einbindungen < 3) {
    $fehler[] = "zu wenig gefunden: $dateien Dateien, $einbindungen Einbindungen";
}
foreach ($fehler as $zeile) {
    echo "FEHLER: relativer Pfad - $zeile\n";
}
echo $fehler ? count($fehler) . " Fehler\n" : "$einbindungen Einbindungen in $dateien Dateien ohne relativen Pfad\n";
exit($fehler ? 1 : 0);
