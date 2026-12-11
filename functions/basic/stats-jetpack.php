<?php
/*
 * Created on   : Tue Dec 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-jetpack.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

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
// Seiten, Verweise, Laender und Suchbegriffe je Monat holt djs_stats_jetpack_import_details().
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

// Einzelheiten je Monat, die Jetpack ausser den Summen kennt: Auswertung => [Abruf bei
// WordPress.com, Hoechstzahl der Eintraege je Monat]. Gespeichert als eigene Zeilen der
// Monatsstatistik (dim "jp-..."), views = Seitenaufrufe laut Jetpack.
const DJS_STATS_JP_DIMS = ["jp-page" => ["top-posts", 100], "jp-ref" => ["referrers", 50], "jp-country" => ["country-views", 250], "jp-search" => ["search-terms", 50]];
// Monate je Abruf und Zahl der Abrufe in die Vergangenheit (zusammen 15 Jahre)
const DJS_STATS_JP_CHUNK = 36;
const DJS_STATS_JP_CHUNKS = 5;

// Ein Abruf bei WordPress.com ohne den Zwischenspeicher von Jetpack (die Antworten sind gross):
// [Monatserster => Daten des Monats], leer bei Fehlern.
function djs_stats_jetpack_fetch(string $resource, array $args): array {
    if (!djs_stats_jetpack_available() || !class_exists("Automattic\\Jetpack\\Connection\\Client") || !class_exists("Jetpack_Options")) {
        return [];
    }
    $endpoint = sprintf("/sites/%d/stats/%s?%s", (int) Jetpack_Options::get_option("id"), $resource, http_build_query($args));
    $response = Automattic\Jetpack\Connection\Client::wpcom_json_api_request_as_blog($endpoint, "1.1", ["timeout" => 40]);
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return [];
    }
    $data = json_decode((string) wp_remote_retrieve_body($response), true);
    return is_array($data) && is_array($data["days"] ?? null) ? $data["days"] : [];
}

function djs_stats_jetpack_host(string $url, string $fallback = ""): string {
    // Apps melden sich als "http://android-app://com.example.app/"
    $url = (string) preg_replace("#^https?://(?=[a-z-]+://)#i", "", $url);
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    $host = strncmp($host, "www.", 4) === 0 ? substr($host, 4) : $host;
    return $host !== "" ? $host : strtolower($fallback);
}

// Eintraege eines Monats aus der Antwort von WordPress.com: [Schluessel => Aufrufe]
function djs_stats_jetpack_rows(string $dim, array $month): array {
    $rows = [];
    $add = static function (string $key, $views) use (&$rows): void {
        $key = function_exists("mb_substr") ? mb_substr($key, 0, 191) : substr($key, 0, 191);
        if ($key !== "" && (int) $views > 0) {
            $rows[$key] = ($rows[$key] ?? 0) + (int) $views;
        }
    };
    if ($dim === "jp-page") {
        foreach ((array) ($month["postviews"] ?? []) as $post) {
            $path = is_array($post) ? (string) wp_parse_url((string) ($post["href"] ?? ""), PHP_URL_PATH) : "";
            $add($path === "" ? "/" : $path, $post["views"] ?? 0);
        }
    } elseif ($dim === "jp-ref") {
        // Gruppen: entweder eine einzelne Website (results = ["views" => n]) oder eine Liste
        // (z. B. Suchmaschinen), deren Eintraege wieder Unterseiten (children) haben koennen
        foreach ((array) ($month["groups"] ?? []) as $group) {
            if (!is_array($group)) {
                continue;
            }
            $results = $group["results"] ?? [];
            if (!is_array($results) || !isset($results[0])) {
                $add(djs_stats_jetpack_host((string) ($group["url"] ?? ""), (string) ($group["name"] ?? "")), $group["total"] ?? ($results["views"] ?? 0));
                continue;
            }
            foreach ($results as $result) {
                if (!is_array($result)) {
                    continue;
                }
                $children = is_array($result["children"] ?? null) ? $result["children"] : [];
                if (!isset($result["url"]) && $children) {
                    foreach ($children as $child) {
                        if (is_array($child)) {
                            $add(djs_stats_jetpack_host((string) ($child["url"] ?? ""), (string) ($child["name"] ?? "")), $child["views"] ?? 0);
                        }
                    }
                } else {
                    $add(djs_stats_jetpack_host((string) ($result["url"] ?? ""), (string) ($result["name"] ?? "")), $result["views"] ?? 0);
                }
            }
        }
    } elseif ($dim === "jp-country") {
        foreach ((array) ($month["views"] ?? []) as $country) {
            if (is_array($country)) {
                $add(strtoupper((string) ($country["country_code"] ?? "")), $country["views"] ?? 0);
            }
        }
    } elseif ($dim === "jp-search") {
        foreach ((array) ($month["search_terms"] ?? []) as $term) {
            if (is_array($term)) {
                $add((string) ($term["term"] ?? ""), $term["views"] ?? 0);
            }
        }
    }
    return $rows;
}

// Uebernimmt Seiten, Verweise, Laender und Suchbegriffe je Monat fuer einen Abschnitt von
// DJS_STATS_JP_CHUNK Monaten ($chunk 0 = bis heute, 1 = die Monate davor ...) in die
// Monatsstatistik der aktuellen Seite. Jetpack hat diese Einzelheiten nur fuer einige Jahre.
// Rueckgabe: Zahl der Monate mit Seiten in diesem Abschnitt (0 = davor gibt es nichts mehr).
function djs_stats_jetpack_import_details(int $chunk): int {
    global $wpdb;
    if (get_option(DJS_STATS_DB_OPTION) !== DJS_STATS_DB) {
        return 0;
    }
    $table = djs_stats_table("months");
    // letzter Tag des juengsten Monats im Abschnitt
    $end = gmdate("Y-m-t", strtotime(wp_date("Y-m-01") . " -" . ($chunk * DJS_STATS_JP_CHUNK) . " months UTC"));
    $found = 0;
    foreach (DJS_STATS_JP_DIMS as $dim => [$resource, $max]) {
        foreach (djs_stats_jetpack_fetch($resource, ["period" => "month", "date" => $end, "num" => DJS_STATS_JP_CHUNK, "max" => $max]) as $day => $data) {
            $month = substr((string) $day, 0, 7);
            $rows = is_array($data) && preg_match("/^\\d{4}-\\d{2}$/", $month) ? djs_stats_jetpack_rows($dim, $data) : [];
            if (!$rows) {
                continue;
            }
            $found += $dim === "jp-page" ? 1 : 0;
            $wpdb->delete($table, ["month" => $month, "dim" => $dim]);
            foreach ($rows as $key => $views) {
                $wpdb->replace($table, ["month" => $month, "dim" => $dim, "k" => (string) $key, "visits" => 0, "visitors" => 0, "views" => $views, "bounces" => 0, "seconds" => 0]);
            }
        }
    }
    return $found;
}

/* -------------------------------------------------------------------------
 *  Uebernahme in Schritten: je Aufruf eine Seite und ein Abschnitt, damit auch ein Netzwerk
 *  mit vielen Seiten nicht in eine Zeitgrenze des Servers laeuft
 * ---------------------------------------------------------------------- */

function djs_stats_jetpack_job_key(): string {
    return "djs_stats_jp_job_" . get_current_user_id();
}

// Startet die Uebernahme fuer die Seiten $blog_ids und leitet zum ersten Schritt weiter.
// $return: Adresse fuer die Meldung am Ende. $network: aus der Netzwerkverwaltung gestartet.
function djs_stats_jetpack_job_start(array $blog_ids, string $return, bool $network): void {
    set_transient(djs_stats_jetpack_job_key(), [
        "sites" => array_values(array_map("intval", $blog_ids)), "i" => 0, "chunk" => 0, "done" => 0, "months" => 0, "return" => $return, "network" => $network,
    ], HOUR_IN_SECONDS);
    wp_safe_redirect(djs_stats_jetpack_job_url());
    exit;
}

function djs_stats_jetpack_job_url(): string {
    // unmaskiert (kein wp_nonce_url): die Adresse geht in eine Weiterleitung
    return add_query_arg(["action" => "djs_stats_jp_step", "_wpnonce" => wp_create_nonce("djs_stats_jp_step")], admin_url("admin-post.php"));
}

add_action("admin_post_djs_stats_jp_step", static function (): void {
    check_admin_referer("djs_stats_jp_step");
    $job = get_transient(djs_stats_jetpack_job_key());
    if (!is_array($job) || !current_user_can(!empty($job["network"]) ? "manage_network_options" : "manage_options")) {
        wp_die(esc_html__("Jetpack did not deliver any figures (module \"Stats\" off or site not connected).", DJS_EXTENSIONS_PLUGIN));
    }
    $total = count($job["sites"]);
    if ($job["i"] < $total) {
        $blog_id = (int) $job["sites"][$job["i"]];
        $switched = is_multisite() && $blog_id !== get_current_blog_id();
        if ($switched) {
            switch_to_blog($blog_id);
        }
        $next = true;
        if ($job["chunk"] === 0) {
            $months = djs_stats_jetpack_import();
            $job["done"] += $months >= 0 ? 1 : 0;
            $job["months"] += max(0, $months);
            $next = $months < 0;
        }
        if (!$next || $job["chunk"] > 0) {
            $next = djs_stats_jetpack_import_details((int) $job["chunk"]) === 0 || $job["chunk"] + 1 >= DJS_STATS_JP_CHUNKS;
        }
        if ($switched) {
            restore_current_blog();
        }
        $job["chunk"] = $next ? 0 : $job["chunk"] + 1;
        $job["i"] += $next ? 1 : 0;
        set_transient(djs_stats_jetpack_job_key(), $job, HOUR_IN_SECONDS);
    }
    if ($job["i"] >= $total) {
        delete_transient(djs_stats_jetpack_job_key());
        $notice = !$job["done"] ? "jp-failed" : (!empty($job["network"]) ? "jp-sites" : "jp-imported");
        wp_safe_redirect(add_query_arg(["djs_notice" => $notice, "djs_n" => !empty($job["network"]) ? $job["done"] : $job["months"]], (string) $job["return"]));
        exit;
    }
    // Zwischenstand; die Seite ruft den naechsten Schritt selbst auf
    $site = is_multisite() ? get_site((int) $job["sites"][$job["i"]]) : null;
    $name = $site ? $site->domain . ($site->path !== "/" ? untrailingslashit($site->path) : "") : (string) wp_parse_url(home_url(), PHP_URL_HOST);
    nocache_headers();
    header("Content-Type: text/html; charset=" . get_option("blog_charset"));
    echo '<!DOCTYPE html><html><head><meta charset="' . esc_attr(get_option("blog_charset")) . '"><meta http-equiv="refresh" content="0;url=' . esc_url(djs_stats_jetpack_job_url()) . '"><title>' . esc_html__("Taking over figures from Jetpack", DJS_EXTENSIONS_PLUGIN) . '</title></head><body style="font:16px/1.5 sans-serif;margin:3em">';
    echo "<h1>" . esc_html__("Taking over figures from Jetpack", DJS_EXTENSIONS_PLUGIN) . "</h1><p>";
    /* translators: 1: laufende Nummer, 2: Zahl der Seiten, 3: Name der Seite */
    echo esc_html(sprintf(__('Site %1$d of %2$d: %3$s', DJS_EXTENSIONS_PLUGIN), $job["i"] + 1, $total, $name)) . "</p><p>";
    echo esc_html__("Please leave this page open - it continues by itself.", DJS_EXTENSIONS_PLUGIN) . "</p></body></html>";
    exit;
});

function djs_stats_jetpack_note(): string {
    return '<p class="description">' . esc_html__("Jetpack counts only visitors who consented and is shown for comparison - its figures are not added to the ones recorded here.", DJS_EXTENSIONS_PLUGIN) . "</p>";
}
