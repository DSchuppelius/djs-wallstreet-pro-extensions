<?php
/*
 * Created on   : Fri Dec 18 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : muted-text.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Gedaempfte Schrift in den Stylesheets der Seite (assets/css: embed, popup, style).
//
// Schrift wird mit dem Token des Themes gedaempft (--text-muted-share, ohne das Theme 92 %) und
// ueber die Farbe, nicht mit opacity: Die daempft Links im Text mit. Feste Werte unter 92 % nur
// fuer die Liste $ausnahmen (Symbole brauchen 3:1, Bilder keinen Kontrast), je mit Grund; eine
// Ausnahme, die keine Regel mehr trifft, faellt auf.
//
// Aufruf: php tests/muted-text.test.php

if (PHP_SAPI !== "cli") {
    exit;
}

$grenze    = 0.92;
$ausnahmen = [
    '~^\.djs-video-gone__icon$~'   => "Symbol",
    '~^\.djs-video-preview img$~'  => "Vorschaubild unter dem Abspielknopf",
];
$fehler  = [];
$benutzt = [];

foreach (["embed.css", "popup.css", "style.css"] as $datei) {
    $css = (string) file_get_contents(__DIR__ . "/../assets/css/" . $datei);
    $css = (string) preg_replace_callback('~/\*.*?\*/~s', static fn(array $m): string => (string) preg_replace('~[^\n]~', " ", $m[0]), $css);
    // Regeln ohne Verschachtelung; @media-Huellen fallen beim Zerlegen weg
    preg_match_all('~([^{};]+)\{([^{}]*)\}~', $css, $regeln, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($regeln as $regel) {
        $selektor = trim((string) preg_replace('~\s+~', " ", preg_replace('~^.*@[^{]*$~s', "", $regel[1][0])));
        if ($selektor === "" || str_contains($selektor, "%") && preg_match('~^(from|to|\d+%)~', $selektor)) {
            continue;
        }
        $zeile = substr_count(substr($css, 0, $regel[1][1] + strlen($regel[1][0]) - strlen(ltrim($regel[1][0]))), "\n") + 1;
        foreach (array_filter(array_map("trim", explode(";", $regel[2][0]))) as $dekl) {
            [$eigenschaft, $wert] = array_map("trim", explode(":", $dekl, 2)) + [1 => ""];
            $werte = [];
            if ($eigenschaft === "opacity" && preg_match('~^(\d*\.?\d+)(%?)$~', $wert, $m)) {
                $werte[] = $m[2] === "%" ? $m[1] / 100 : (float) $m[1];
            }
            if ($eigenschaft === "color" && preg_match_all('~(\d*\.?\d+)%\s*,\s*transparent\s*\)~', $wert, $m)) {
                foreach ($m[1] as $w) {
                    $werte[] = $w / 100;
                }
            }
            if (!array_filter($werte, static fn(float $w): bool => $w > 0 && $w < $grenze)) {
                continue;
            }
            $treffer = array_values(array_filter(array_keys($ausnahmen), static fn(string $muster): bool => (bool) preg_match($muster, $selektor)));
            if ($treffer) {
                $benutzt[$treffer[0]] = true;
                continue;
            }
            $fehler[] = "$datei:$zeile $selektor { $dekl } - gedaempfte Schrift: color-mix(in oklab, currentColor var(--text-muted-share, 92%), transparent)";
        }
    }
}
foreach (array_diff_key($ausnahmen, $benutzt) as $muster => $grund) {
    $fehler[] = "Ausnahme $muster ($grund) trifft keine Regel mehr";
}
$embed = (string) file_get_contents(__DIR__ . "/../assets/css/embed.css");
if (!preg_match('~\.djs-video-gone \.djs-video-gone__text \{[^}]*color: color-mix\(in oklab, currentColor var\(--text-muted-share, 92%\), transparent\);[^}]*\}~', $embed)) {
    $fehler[] = "embed.css: Text des Video-Hinweises nicht ueber die Farbe mit dem Token gedaempft";
}

if (!preg_match('~\.djs-video-gone \{[^}]*--primary-text: var\(--primary-text-on-tile\);[^}]*\}~', $embed)) {
    $fehler[] = "embed.css: Links im Video-Hinweis ohne die Themefarbe fuer Kacheln";
}

echo $fehler ? "FEHLER:\n  " . implode("\n  ", $fehler) . "\n" : "muted-text: in Ordnung\n";
exit($fehler ? 1 : 0);
