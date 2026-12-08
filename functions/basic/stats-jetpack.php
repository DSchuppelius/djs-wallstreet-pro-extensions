<?php
/*
 * Created on   : Tue Dec 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-jetpack.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Zahlen der Jetpack-Statistik als Vergleichslinie in der Besucherstatistik (stats-admin.php,
// stats-months.php).
//
// Jetpack zaehlt ueber ein Skript von WordPress.com und nur Besucher, die dem zugestimmt haben -
// dieselben Besuche zaehlt die eigene Statistik auch. Die Zahlen werden deshalb nie addiert,
// sondern nur daneben gezeigt: als Linie im Verlauf und als Spalte in den Tabellen. Fuer die Zeit
// vor dem Einschalten der eigenen Statistik sind sie der einzige Anhaltspunkt.
// Jetpack liefert Summen je Tag, Monat oder Jahr fuer die ganze Seite; mit gesetzten Filtern
// waere der Vergleich schief, die Linie entfaellt dann. In der Netzwerk-Ansicht ist die Linie
// die Summe der Seiten, die dort stehen.
// Abschalten: Filter djs_stats_jetpack.

function djs_stats_jetpack_available(): bool {
    // je Seite des Netzwerks: das Modul ist je Seite ein- oder ausgeschaltet
    static $known = [];
    $available = &$known[get_current_blog_id()];
    if ($available === null) {
        $available = class_exists("Automattic\\Jetpack\\Stats\\WPCOM_Stats")
            && class_exists("Jetpack") && Jetpack::is_module_active("stats")
            && (bool) apply_filters("djs_stats_jetpack", true);
    }
    return $available;
}

// Aufrufe und Besucher laut Jetpack: [Abschnitt => ["views" => n, "visitors" => n]].
// $unit: day (Abschnitt JJJJ-MM-TT), month (JJJJ-MM) oder year (JJJJ); $quantity Abschnitte bis $end.
// Leer, wenn Jetpack nichts liefert. Das Ergebnis wird eine Stunde aufbewahrt.
function djs_stats_jetpack_visits(string $unit, int $quantity, string $end): array {
    if (!djs_stats_jetpack_available() || $quantity < 1) {
        return [];
    }
    $quantity = min($quantity, 1000);
    $cache = "djs_stats_jp_" . md5($unit . "|" . $quantity . "|" . $end);
    $cached = get_transient($cache);
    if (is_array($cached)) {
        return $cached;
    }
    $stats = new Automattic\Jetpack\Stats\WPCOM_Stats();
    $response = $stats->get_visits(["unit" => $unit, "quantity" => $quantity, "date" => $end]);
    $result = [];
    if (is_array($response) && is_array($response["fields"] ?? null) && is_array($response["data"] ?? null)) {
        $index = array_flip(array_map("strval", $response["fields"]));
        $length = ["day" => 10, "month" => 7, "year" => 4][$unit] ?? 10;
        foreach ($response["data"] as $row) {
            if (is_array($row) && isset($index["period"], $row[$index["period"]])) {
                $result[substr((string) $row[$index["period"]], 0, $length)] = [
                    "views" => (int) ($row[$index["views"] ?? -1] ?? 0),
                    "visitors" => (int) ($row[$index["visitors"] ?? -1] ?? 0),
                ];
            }
        }
    }
    // Fehlschlaege nur kurz merken (z. B. Jetpack gerade nicht verbunden)
    set_transient($cache, $result, $result ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    return $result;
}

// Seitenaufrufe laut Jetpack fuer mehrere Seiten des Netzwerks: [Blog-ID => [Abschnitt => Aufrufe]].
// Jede Seite hat ihre eigene Verbindung zu WordPress.com - abgefragt wird deshalb je Seite
// (switch_to_blog), das Ergebnis bleibt je Seite eine Stunde gespeichert.
function djs_stats_jetpack_network(array $blog_ids, string $unit, int $quantity, string $end): array {
    $views = [];
    if (!is_multisite() || !class_exists("Automattic\\Jetpack\\Stats\\WPCOM_Stats")) {
        return $views;
    }
    foreach ($blog_ids as $blog_id) {
        switch_to_blog((int) $blog_id);
        $rows = djs_stats_jetpack_visits($unit, $quantity, $end);
        restore_current_blog();
        if ($rows) {
            $views[(int) $blog_id] = array_map(static fn(array $row): int => $row["views"], $rows);
        }
    }
    return $views;
}

// Uebernimmt die Monatswerte von Jetpack (Aufrufe und Besucher) dauerhaft in die Monatsstatistik
// der aktuellen Seite - als eigene Zeilen (dim "jetpack"), getrennt von den selbst erfassten.
// Gezeigt werden sie nur fuer Monate, in denen die eigene Statistik nichts erfasst hat
// (djs_stats_month_totals): So bekommt die Zeit davor Werte, ohne dass etwas doppelt zaehlt.
// Mehr als Aufrufe und Besucher je Monat gibt es dafuer nicht (keine Seiten, Laender, Dauer).
// Rueckgabe: Zahl der uebernommenen Monate, -1 wenn Jetpack nichts liefert.
function djs_stats_jetpack_import(): int {
    global $wpdb;
    $rows = [];
    // so weit zurueck, wie WordPress.com mitmacht
    foreach ([240, 120, 36] as $months) {
        $rows = array_filter(djs_stats_jetpack_visits("month", $months, wp_date("Y-m-d")), static fn(array $row): bool => $row["views"] > 0);
        if ($rows) {
            break;
        }
    }
    if (!$rows) {
        return -1;
    }
    if (get_option(DJS_STATS_DB_OPTION) !== DJS_STATS_DB) {
        djs_stats_install();
    }
    foreach ($rows as $month => $row) {
        $wpdb->replace(djs_stats_table("months"), ["month" => (string) $month, "dim" => "jetpack", "k" => "", "visits" => 0, "visitors" => $row["visitors"], "views" => $row["views"], "bounces" => 0, "seconds" => 0]);
    }
    return count($rows);
}

function djs_stats_jetpack_note(): string {
    return '<p class="description">' . esc_html__("Jetpack counts only visitors who consented and is shown for comparison - its figures are not added to the ones recorded here.", DJS_EXTENSIONS_PLUGIN) . "</p>";
}
