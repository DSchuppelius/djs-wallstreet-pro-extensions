<?php
/*
 * Created on   : Tue Dec 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-geo.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Land eines Besuchers fuer die Besucherstatistik (stats.php) - auf dem eigenen Server bestimmt,
// die IP-Adresse geht an niemanden.
//
// Quelle ist die freie Laenderdatenbank "IP to Country Lite" von DB-IP (https://db-ip.com,
// Lizenz CC BY 4.0 - die Auswertungsseite nennt die Quelle). Der Server laedt sie einmal im
// Monat (taeglicher Termin der Statistik) und wandelt sie in zwei kleine Dateien um:
//   geo4.bin  je Bereich 4 Byte Anfangsadresse + 2 Byte Laenderkennung
//   geo6.bin  je Bereich 8 Byte (die obere Haelfte der IPv6-Anfangsadresse) + 2 Byte Kennung
// Die Bereiche liegen lueckenlos und aufsteigend hintereinander; gesucht wird der letzte Bereich,
// dessen Anfang nicht hinter der Adresse liegt (binaere Suche, etwa 20 Lesezugriffe).
// Liefert der Webserver das Land selbst (GeoIP-Modul), wird das genommen.

const DJS_STATS_GEO_URL = "https://download.db-ip.com/free/dbip-country-lite-%s.csv.gz";
const DJS_STATS_GEO_STATE = "djs_stats_geo";
// Tage, nach denen die Datenbank erneuert wird
const DJS_STATS_GEO_MAX_AGE = 32;

// Ordner, in denen die Datenbank liegen darf: zuerst einer fuer alle Seiten des Netzwerks, sonst
// der Upload-Ordner der Seite (in den WordPress selbst schreibt).
function djs_stats_geo_dirs(): array {
    $dirs = [WP_CONTENT_DIR . "/uploads/djs-stats"];
    $upload = wp_upload_dir(null, false);
    if (!empty($upload["basedir"])) {
        $dirs[] = trailingslashit($upload["basedir"]) . "djs-stats";
    }
    return array_values(array_unique(array_map("trailingslashit", (array) apply_filters("djs_stats_geo_dirs", $dirs))));
}

// Der Ordner mit der Datenbank; gibt es noch keine, der erste der moeglichen.
function djs_stats_geo_dir(): string {
    $dirs = djs_stats_geo_dirs();
    foreach ($dirs as $dir) {
        if (is_readable($dir . "geo4.bin")) {
            return $dir;
        }
    }
    return $dirs[0];
}

// Laesst sich im Ordner wirklich eine Datei anlegen? Nicht is_writable(): Auf eingebundenen
// Netzlaufwerken und mit ACLs sagen die Dateirechte darueber nichts Verlaessliches.
function djs_stats_geo_dir_usable(string $dir): bool {
    if (!wp_mkdir_p($dir)) {
        return false;
    }
    $probe = $dir . "probe-" . wp_generate_password(8, false) . ".tmp";
    if (@file_put_contents($probe, "1") === false) {
        return false;
    }
    @unlink($probe);
    return true;
}

function djs_stats_geo_ready(): bool {
    return is_readable(djs_stats_geo_dir() . "geo4.bin");
}

// Alter der Datenbank in Tagen, -1 wenn es keine gibt.
function djs_stats_geo_age(): int {
    $mtime = @filemtime(djs_stats_geo_dir() . "geo4.bin");
    return $mtime ? (int) floor((time() - $mtime) / DAY_IN_SECONDS) : -1;
}

// Laenderkennung (zwei Grossbuchstaben) oder "" wenn unbekannt.
function djs_stats_country(string $ip): string {
    $country = (string) apply_filters("djs_stats_country", "", $ip);
    if ($country === "") {
        // vom Webserver gesetzt (nicht aus einer Kopfzeile, die der Besucher selbst mitschicken koennte)
        foreach (["GEOIP_COUNTRY_CODE", "MM_COUNTRY_CODE", "GEOIP2_COUNTRY_CODE"] as $key) {
            if (!empty($_SERVER[$key]) && is_string($_SERVER[$key])) {
                $country = $_SERVER[$key];
                break;
            }
        }
    }
    if ($country === "") {
        $country = djs_stats_geo_lookup($ip);
    }
    $country = strtoupper($country);
    return preg_match("/^[A-Z]{2}$/", $country) && $country !== "ZZ" ? $country : "";
}

function djs_stats_geo_lookup(string $ip): string {
    $packed = @inet_pton($ip);
    if ($packed === false) {
        return "";
    }
    // IPv4 in IPv6-Schreibweise (::ffff:1.2.3.4)
    if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
        $packed = substr($packed, 12);
    }
    $key_size = strlen($packed) === 4 ? 4 : 8;
    $file = djs_stats_geo_dir() . ($key_size === 4 ? "geo4.bin" : "geo6.bin");
    $handle = is_readable($file) ? @fopen($file, "rb") : false;
    if (!$handle) {
        return "";
    }
    $key = substr($packed, 0, $key_size);
    $record = $key_size + 2;
    $low = 0;
    $high = intdiv((int) filesize($file), $record) - 1;
    $found = "";
    while ($low <= $high) {
        $middle = intdiv($low + $high, 2);
        fseek($handle, $middle * $record);
        $row = (string) fread($handle, $record);
        if (strlen($row) !== $record) {
            break;
        }
        // Adressen in Netzwerk-Bytefolge lassen sich als Zeichenketten vergleichen
        if (strcmp(substr($row, 0, $key_size), $key) <= 0) {
            $found = substr($row, $key_size, 2);
            $low = $middle + 1;
        } else {
            $high = $middle - 1;
        }
    }
    fclose($handle);
    return $found;
}

// Datenbank laden und umwandeln, wenn sie fehlt oder alt ist. Rueckgabe: "" oder Fehlermeldung.
function djs_stats_geo_update(bool $force = false): string {
    $age = djs_stats_geo_age();
    if (!$force && $age >= 0 && $age < DJS_STATS_GEO_MAX_AGE) {
        return "";
    }
    // Ein Fehlschlag wird erst am naechsten Tag wiederholt (der Termin laeuft je Seite des Netzwerks)
    $state = get_site_option(DJS_STATS_GEO_STATE);
    if (!$force && is_array($state) && (int) ($state["tried"] ?? 0) > time() - 20 * HOUR_IN_SECONDS) {
        return (string) ($state["error"] ?? "");
    }
    $error = djs_stats_geo_fetch();
    update_site_option(DJS_STATS_GEO_STATE, ["tried" => time(), "error" => $error]);
    return $error;
}

function djs_stats_geo_fetch(): string {
    if (!function_exists("gzopen")) {
        return __("The server cannot unpack the country database (PHP extension zlib is missing).", DJS_EXTENSIONS_PLUGIN);
    }
    $dir = "";
    foreach (djs_stats_geo_dirs() as $candidate) {
        if (djs_stats_geo_dir_usable($candidate)) {
            $dir = $candidate;
            break;
        }
    }
    if ($dir === "") {
        /* translators: %s: Ordner */
        return sprintf(__("The server may not create files in %s. Create the folder and make it writable for the web server, then load the database again.", DJS_EXTENSIONS_PLUGIN), implode(", ", djs_stats_geo_dirs()));
    }
    require_once ABSPATH . "wp-admin/includes/file.php";
    // Die Datei des laufenden Monats erscheint in dessen ersten Tagen - sonst die des Vormonats
    $download = null;
    foreach ([gmdate("Y-m"), gmdate("Y-m", strtotime("first day of last month"))] as $month) {
        $download = download_url(sprintf(DJS_STATS_GEO_URL, $month), 180);
        if (!is_wp_error($download)) {
            break;
        }
    }
    if (is_wp_error($download)) {
        /* translators: %s: Fehlermeldung */
        return sprintf(__("The country database could not be downloaded: %s", DJS_EXTENSIONS_PLUGIN), $download->get_error_message());
    }
    if (function_exists("set_time_limit")) {
        @set_time_limit(300);
    }
    $in = gzopen($download, "rb");
    $out4 = @fopen($dir . "geo4.tmp", "wb");
    $out6 = @fopen($dir . "geo6.tmp", "wb");
    $count = 0;
    $last = ["", ""];
    if ($in && $out4 && $out6) {
        while (($line = gzgets($in, 512)) !== false) {
            $part = explode(",", trim($line));
            if (count($part) < 3 || !preg_match("/^[A-Za-z]{2}$/", $part[2])) {
                continue;
            }
            $start = @inet_pton($part[0]);
            if ($start === false) {
                continue;
            }
            $v6 = strlen($start) === 16;
            $key = $v6 ? substr($start, 0, 8) : $start;
            // Feiner als die obere Haelfte unterteilte IPv6-Bereiche: der erste gilt
            if ($key === $last[(int) $v6]) {
                continue;
            }
            $last[(int) $v6] = $key;
            fwrite($v6 ? $out6 : $out4, $key . strtoupper($part[2]));
            $count++;
        }
    }
    foreach ([$out4, $out6] as $handle) {
        if ($handle) {
            fclose($handle);
        }
    }
    if ($in) {
        gzclose($in);
    }
    @unlink($download);
    // Eine vollstaendige Datenbank hat mehrere hunderttausend Bereiche
    if ($count < 100000) {
        @unlink($dir . "geo4.tmp");
        @unlink($dir . "geo6.tmp");
        return __("The downloaded country database is incomplete.", DJS_EXTENSIONS_PLUGIN);
    }
    foreach (["geo4", "geo6"] as $name) {
        // Umbenennen ersetzt die alte Datei in einem Schritt; wo das nicht geht, kopieren
        if (!@rename($dir . $name . ".tmp", $dir . $name . ".bin")) {
            $copied = @copy($dir . $name . ".tmp", $dir . $name . ".bin");
            @unlink($dir . $name . ".tmp");
            if (!$copied) {
                /* translators: %s: Datei */
                return sprintf(__("The file %s could not be written.", DJS_EXTENSIONS_PLUGIN), $dir . $name . ".bin");
            }
        }
    }
    return "";
}

// Name eines Landes in der Sprache des Benutzers (PHP-Erweiterung intl), sonst die Kennung.
function djs_stats_country_name(string $code): string {
    if ($code === "") {
        return __("Unknown", DJS_EXTENSIONS_PLUGIN);
    }
    if (class_exists("Locale")) {
        $name = (string) Locale::getDisplayRegion("-" . $code, str_replace("_", "-", get_user_locale()));
        if ($name !== "" && $name !== $code) {
            return $name;
        }
    }
    return $code;
}
