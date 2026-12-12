<?php
/*
 * Created on   : Tue Dec 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Besucherstatistik ohne Cookie und ohne Fremdanbieter (Dashboard > Besucherstatistik).
//
// Erfasst wird, was der Browser beim Aufruf ohnehin sendet - nichts wird auf dem Geraet des
// Besuchers gespeichert oder von dort ausgelesen (kein Cookie, kein localStorage/sessionStorage):
//   - Die Seite meldet ihren Aufruf per JavaScript an die REST-Route (zaehlt auch hinter einem
//     Seiten-Cache und laesst die meisten Bots aussen vor).
//   - Aufrufe desselben Besuchers gehoeren zu einem Besuch, solange zwischen ihnen hoechstens
//     30 Minuten liegen. Erkannt wird er an einer Kennung aus IP-Adresse und Browser-Kennung,
//     verrechnet mit einem Zufallswert, der taeglich wechselt und nach zwei Tagen geloescht wird.
//     Die IP-Adresse selbst wird nie gespeichert; die Kennung laesst sich nach dem Loeschen des
//     Zufallswerts nicht mehr nachrechnen und gilt nur fuer einen Tag und nur fuer diese Seite.
//   - Beim Verlassen meldet die Seite, wie lange sie sichtbar und in Benutzung war und wie weit
//     gescrollt wurde.
// Aus der IP-Adresse wird nur das Land bestimmt (stats-geo.php, auf dem eigenen Server).
//
// Je Seite des Netzwerks eigene Tabellen (Praefix der Seite). Abgeschaltet, bis es unter
// Einstellungen > Besucherstatistik eingeschaltet wird.

const DJS_STATS_DB = "2";
const DJS_STATS_OPTION = "djs_stats";
const DJS_STATS_DB_OPTION = "djs_stats_db";
const DJS_STATS_SALT_OPTION = "djs_stats_salt";
const DJS_STATS_CRON = "djs_stats_daily";
// Sekunden ohne Aufruf, nach denen ein neuer Besuch beginnt
const DJS_STATS_VISIT_GAP = 1800;
// Mehr Aufrufe nimmt ein einzelner Besuch nicht an (Schutz vor Skripten, die die Route fluten)
const DJS_STATS_VISIT_MAX_VIEWS = 300;
// Drossel fuer neue Besuche: Die Route ist offen (sie muss es sein, die Seite meldet sich selbst)
// und jede neue Browser-Kennung ergibt einen neuen Besuch - ein Skript koennte so die Tabellen
// ohne Grenze fuellen. Je Stunde nimmt eine Seite deshalb hoechstens so viele neue Besuche von
// einer IP-Adresse an (IPv6: von einem /64-Netz, das ein Anschluss meist ganz erhaelt) ...
// (Filter djs_stats_new_visits_per_ip, 0 = ohne Grenze)
const DJS_STATS_NEW_VISITS_PER_IP = 30;
// ... und insgesamt (Filter djs_stats_new_visits_per_site, 0 = ohne Grenze). Weitere Aufrufe
// laufender Besuche zaehlen weiter, nur neue Besuche fallen bis zur naechsten Stunde weg.
const DJS_STATS_NEW_VISITS_PER_SITE = 3000;

// Automatisierte Besuche: Crawler und Testlaeufe, die JavaScript ausfuehren und sich nicht als
// Bot zu erkennen geben, melden ihre Aufrufe wie ein Besucher - am 10.12.2026 kamen so 15 von 203
// Besuchen auf 3.400 von 3.850 Aufrufen. Erkannt werden sie an dem, was kein Leser tut:
//   - der Besuch hat die Hoechstzahl der Aufrufe erreicht (DJS_STATS_VISIT_MAX_VIEWS), oder
//   - er hat mindestens DJS_STATS_AUTO_VIEWS Seiten aufgerufen und war je Seite im Schnitt weniger
//     als DJS_STATS_AUTO_SECONDS Sekunden da (Crawler melden meist gar keine Verweildauer).
// Solche Besuche bleiben gespeichert, zaehlen aber nirgends mit: nicht in der Auswertung, nicht in
// der Monatsstatistik, nicht in den oeffentlichen Zahlen. Die Auswertung nennt ihre Zahl und zeigt
// sie auf Wunsch (Filter "auto"). Filter: djs_stats_auto_views, djs_stats_auto_seconds.
const DJS_STATS_AUTO_VIEWS = 20;
const DJS_STATS_AUTO_SECONDS = 2;

// SQL-Bedingung "Besuch ist automatisiert". $alias: Name der Besuchstabelle in der Abfrage.
function djs_stats_auto_sql(string $alias = ""): string {
    $v = $alias === "" ? "" : $alias . ".";
    $views = max(2, (int) apply_filters("djs_stats_auto_views", DJS_STATS_AUTO_VIEWS));
    $seconds = max(1, (int) apply_filters("djs_stats_auto_seconds", DJS_STATS_AUTO_SECONDS));
    return "({$v}views >= " . DJS_STATS_VISIT_MAX_VIEWS . " OR ({$v}views >= $views AND {$v}seconds < {$v}views * $seconds))";
}

// SQL-Bedingung "Besuch eines Lesers" - gehoert in jede Abfrage, die Besuche zaehlt.
function djs_stats_human_sql(string $alias = ""): string {
    return "NOT " . djs_stats_auto_sql($alias);
}

// $blog_id: Einstellungen einer anderen Seite des Netzwerks
function djs_stats_settings(?int $blog_id = null): array {
    $stored = $blog_id === null || !is_multisite() ? get_option(DJS_STATS_OPTION) : get_blog_option($blog_id, DJS_STATS_OPTION);
    $stored = is_array($stored) ? $stored : [];
    return [
        "enabled" => !empty($stored["enabled"]),
        // Tage, nach denen Besuche geloescht werden (13 Monate: Vergleich mit dem Vorjahresmonat)
        "retention" => max(7, min(3650, (int) ($stored["retention"] ?? 400))),
        "geo" => !isset($stored["geo"]) || !empty($stored["geo"]),
        // Besucher, deren Browser "nicht verfolgen" (Do Not Track / Global Privacy Control) sendet, nicht erfassen
        "dnt" => !isset($stored["dnt"]) || !empty($stored["dnt"]),
        // Zahlen mit dem Kurzcode [djs_stat] oeffentlich zeigen (stats-public.php)
        "public" => !empty($stored["public"]),
    ];
}

function djs_stats_enabled(): bool {
    return (bool) apply_filters("djs_stats_enabled", djs_stats_settings()["enabled"]);
}

function djs_stats_table(string $name, ?int $blog_id = null): string {
    global $wpdb;
    return ($blog_id === null ? $wpdb->prefix : $wpdb->get_blog_prefix($blog_id)) . "djs_stats_" . $name;
}

function djs_stats_install(): void {
    global $wpdb;
    require_once ABSPATH . "wp-admin/includes/upgrade.php";
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE " . djs_stats_table("visits") . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        hash char(16) NOT NULL DEFAULT '',
        day date NOT NULL,
        started datetime NOT NULL,
        last_seen int(10) unsigned NOT NULL DEFAULT 0,
        views smallint(5) unsigned NOT NULL DEFAULT 0,
        seconds int(10) unsigned NOT NULL DEFAULT 0,
        entry_path varchar(191) NOT NULL DEFAULT '',
        exit_path varchar(191) NOT NULL DEFAULT '',
        channel varchar(10) NOT NULL DEFAULT '',
        ref_host varchar(100) NOT NULL DEFAULT '',
        campaign varchar(60) NOT NULL DEFAULT '',
        country char(2) NOT NULL DEFAULT '',
        device varchar(8) NOT NULL DEFAULT '',
        browser varchar(20) NOT NULL DEFAULT '',
        os varchar(20) NOT NULL DEFAULT '',
        lang char(2) NOT NULL DEFAULT '',
        PRIMARY KEY  (id),
        KEY hash (hash,last_seen),
        KEY day (day)
    ) $charset;");
    dbDelta("CREATE TABLE " . djs_stats_table("views") . " (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        visit_id bigint(20) unsigned NOT NULL DEFAULT 0,
        ts datetime NOT NULL,
        path varchar(191) NOT NULL DEFAULT '',
        post_id bigint(20) unsigned NOT NULL DEFAULT 0,
        kind varchar(10) NOT NULL DEFAULT '',
        term varchar(100) NOT NULL DEFAULT '',
        seconds smallint(5) unsigned NOT NULL DEFAULT 0,
        scroll tinyint(3) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        KEY visit_id (visit_id),
        KEY path (path)
    ) $charset;");
    // Zusammenfassung je Monat (stats-months.php): dim "total" = Summen des Monats, sonst je
    // Auswertung (page, channel, country ...) ein Eintrag k
    dbDelta("CREATE TABLE " . djs_stats_table("months") . " (
        month char(7) NOT NULL DEFAULT '',
        dim varchar(10) NOT NULL DEFAULT '',
        k varchar(191) NOT NULL DEFAULT '',
        visits int(10) unsigned NOT NULL DEFAULT 0,
        visitors int(10) unsigned NOT NULL DEFAULT 0,
        views int(10) unsigned NOT NULL DEFAULT 0,
        bounces int(10) unsigned NOT NULL DEFAULT 0,
        seconds bigint(20) unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (month,dim,k)
    ) $charset;");
    update_option(DJS_STATS_DB_OPTION, DJS_STATS_DB);
}

// Tabellen und taeglicher Termin entstehen je Seite, sobald die Statistik dort eingeschaltet ist.
add_action("init", function (): void {
    $enabled = djs_stats_enabled();
    // auch nach dem Abschalten: vorhandene Tabellen bleiben auf dem Stand des Plugins
    $installed = get_option(DJS_STATS_DB_OPTION);
    if (($enabled || $installed) && $installed !== DJS_STATS_DB) {
        djs_stats_install();
    }
    $next = wp_next_scheduled(DJS_STATS_CRON);
    if ($enabled && !$next) {
        wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, "daily", DJS_STATS_CRON);
    } elseif (!$enabled && $next) {
        wp_clear_scheduled_hook(DJS_STATS_CRON);
    }
}, 20);

// Taeglich: Monate zusammenfassen, danach alte Besuche loeschen, alte Zufallswerte verwerfen,
// Laenderdatenbank erneuern.
add_action(DJS_STATS_CRON, function (): void {
    global $wpdb;
    if (get_option(DJS_STATS_DB_OPTION) === DJS_STATS_DB) {
        // erst zusammenfassen: was gleich geloescht wird, bleibt als Monatswert erhalten
        djs_stats_rollup();
        $settings = djs_stats_settings();
        $oldest = wp_date("Y-m-d", time() - $settings["retention"] * DAY_IN_SECONDS);
        $visits = djs_stats_table("visits");
        $views = djs_stats_table("views");
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query($wpdb->prepare("DELETE p FROM $views p JOIN $visits v ON v.id = p.visit_id WHERE v.day < %s", $oldest));
        $wpdb->query($wpdb->prepare("DELETE FROM $visits WHERE day < %s", $oldest));
        // phpcs:enable
    }
    djs_stats_salt();
    if (djs_stats_settings()["geo"]) {
        djs_stats_geo_update();
    }
});

/* -------------------------------------------------------------------------
 *  Kennung des Besuchers
 * ---------------------------------------------------------------------- */

// Zufallswert des Tages. Aufbewahrt werden nur heute und gestern - aeltere Kennungen lassen
// sich danach aus IP-Adresse und Browser nicht mehr nachrechnen.
function djs_stats_salt(): string {
    $today = wp_date("Y-m-d");
    $salts = get_option(DJS_STATS_SALT_OPTION);
    $salts = is_array($salts) ? $salts : [];
    if (isset($salts[$today]) && count($salts) <= 2) {
        return (string) $salts[$today];
    }
    $yesterday = wp_date("Y-m-d", time() - DAY_IN_SECONDS);
    $keep = [];
    if (isset($salts[$yesterday])) {
        $keep[$yesterday] = (string) $salts[$yesterday];
    }
    $keep[$today] = (string) ($salts[$today] ?? bin2hex(random_bytes(24)));
    update_option(DJS_STATS_SALT_OPTION, $keep, false);
    return $keep[$today];
}

// Adresse des Besuchers. Hinter einem eigenen Proxy liefert der Filter die weitergereichte Adresse.
function djs_stats_client_ip(): string {
    $ip = (string) apply_filters("djs_stats_client_ip", (string) wp_unslash($_SERVER["REMOTE_ADDR"] ?? ""));
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : "";
}

// Netz einer Adresse fuer die Drossel: IPv4 die Adresse selbst, IPv6 die ersten 64 Bit
function djs_stats_client_net(string $ip): string {
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return "";
    }
    return strlen($bin) === 16 ? bin2hex(substr($bin, 0, 8)) . "/64" : $ip;
}

// Steht die Adresse fuer einen einzelnen Besucher? Private und reservierte Adressen (10/8, 172.16/12,
// 192.168/16, fc00::/7, 127/8, ::1, 169.254/16, fe80::/10) nicht: Die hat ein Proxy oder Cache vor der
// Seite, solange der Filter djs_stats_client_ip nicht die weitergereichte Adresse liefert - dann teilen
// sich alle Besucher eine Adresse, und eine Grenze je Adresse wuerde echte Besuche abweisen.
function djs_stats_is_client_address(string $ip): bool {
    return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
}

// Zaehlt einen neuen Besuch fuer die Drossel; false, wenn eine Grenze dieser Stunde erreicht ist.
// Die Zaehler liegen als Transient (mit Objekt-Cache dort) je Seite und Stunde. Ihr Name enthaelt
// nur einen Hash des Netzes - die IP-Adresse wird auch hier nicht gespeichert. Die Grenze je Adresse
// gilt nur fuer Besucheradressen (djs_stats_is_client_address), die Grenze je Seite immer.
function djs_stats_allow_new_visit(string $ip): bool {
    $hour = gmdate("YmdH");
    $site_key = "djs_stats_nv_" . $hour;
    $site_max = (int) apply_filters("djs_stats_new_visits_per_site", DJS_STATS_NEW_VISITS_PER_SITE);
    $site_count = (int) get_transient($site_key);
    if ($site_max > 0 && $site_count >= $site_max) {
        return false;
    }
    if (!djs_stats_is_client_address($ip)) {
        set_transient($site_key, $site_count + 1, HOUR_IN_SECONDS);
        return true;
    }
    $net_key = "djs_stats_nv_" . substr(wp_hash($hour . "|" . djs_stats_client_net($ip), "nonce"), 0, 24);
    $net_max = (int) apply_filters("djs_stats_new_visits_per_ip", DJS_STATS_NEW_VISITS_PER_IP);
    $net_count = (int) get_transient($net_key);
    if ($net_max > 0 && $net_count >= $net_max) {
        return false;
    }
    set_transient($site_key, $site_count + 1, HOUR_IN_SECONDS);
    set_transient($net_key, $net_count + 1, HOUR_IN_SECONDS);
    return true;
}

function djs_stats_visitor_hash(string $ip, string $agent): string {
    return substr(hash_hmac("sha256", get_current_blog_id() . "|" . $ip . "|" . $agent, djs_stats_salt()), 0, 16);
}

/* -------------------------------------------------------------------------
 *  Einordnen: Browser, Geraet, Herkunft
 * ---------------------------------------------------------------------- */

function djs_stats_is_bot(string $agent): bool {
    return $agent === "" || (bool) preg_match("/bot|crawl|spider|slurp|headless|preview|monitor|curl|wget|python|scrapy|lighthouse|pingdom|uptime|http-client|okhttp|java\\/|go-http|facebookexternalhit|whatsapp|feed|validator/i", $agent);
}

// ["browser", "os", "device"] aus der Browser-Kennung - bewusst grob, ohne Versionsnummern.
function djs_stats_agent(string $agent): array {
    $browser = "Other";
    foreach ([
        "Edge" => "/Edg(e|A|iOS)?\\//", "Opera" => "/OPR\\/|Opera/", "Samsung Internet" => "/SamsungBrowser/",
        "Vivaldi" => "/Vivaldi/", "DuckDuckGo" => "/DuckDuckGo|Ddg\\//", "Firefox" => "/Firefox|FxiOS/",
        "Chrome" => "/Chrome|CriOS|Chromium/", "Safari" => "/Safari/",
    ] as $name => $pattern) {
        if (preg_match($pattern, $agent)) {
            $browser = $name;
            break;
        }
    }
    $os = "Other";
    foreach ([
        "iOS" => "/iPhone|iPad|iPod/", "Android" => "/Android/", "Windows" => "/Windows/", "ChromeOS" => "/CrOS/",
        "macOS" => "/Macintosh|Mac OS X/", "Linux" => "/Linux|X11/",
    ] as $name => $pattern) {
        if (preg_match($pattern, $agent)) {
            $os = $name;
            break;
        }
    }
    if (preg_match("/iPad|Tablet|Kindle|Silk/i", $agent) || (strpos($agent, "Android") !== false && stripos($agent, "Mobile") === false)) {
        $device = "tablet";
    } elseif (preg_match("/Mobi|iPhone|iPod|Android/i", $agent)) {
        $device = "mobile";
    } else {
        $device = "desktop";
    }
    return ["browser" => $browser, "os" => $os, "device" => $device];
}

function djs_stats_host(string $url): string {
    $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
    return substr((string) preg_replace("/^www\\./", "", $host), 0, 100);
}

// Woher der Besuch kommt: ["channel", "ref_host", "campaign"].
// Kanaele: campaign (Adresse mit utm_-Angaben), search, social, ai, link (andere Website), direct.
function djs_stats_source(string $referrer, array $query): array {
    $host = $referrer !== "" ? djs_stats_host($referrer) : "";
    if ($host === djs_stats_host(home_url("/"))) {
        $host = "";
    }
    $pick = static function (string $key) use ($query): string {
        return isset($query[$key]) && is_string($query[$key]) ? substr(sanitize_text_field($query[$key]), 0, 60) : "";
    };
    $campaign = $pick("utm_campaign") !== "" ? $pick("utm_campaign") : $pick("utm_source");
    if ($campaign !== "") {
        $channel = "campaign";
    } elseif ($host === "") {
        $channel = "direct";
    } elseif (preg_match("/(^|\\.)(google|bing|duckduckgo|yahoo|ecosia|startpage|qwant|yandex|baidu|brave|metager|kagi|mojeek|search)\\./", $host . ".")) {
        $channel = "search";
    } elseif (preg_match("/(^|\\.)(facebook|instagram|twitter|x|t|linkedin|lnkd|xing|youtube|youtu|pinterest|reddit|tiktok|threads|bsky|whatsapp|telegram|t\\.me|mastodon|vk)\\.|mastodon|social/", $host . ".")) {
        $channel = "social";
    } elseif (preg_match("/(^|\\.)(chatgpt|openai|perplexity|claude|gemini|copilot|you|phind|mistral)\\./", $host . ".")) {
        $channel = "ai";
    } else {
        $channel = "link";
    }
    return ["channel" => $channel, "ref_host" => $host, "campaign" => $campaign];
}

/* -------------------------------------------------------------------------
 *  Aufruf und Verlassen melden: REST-Routen
 * ---------------------------------------------------------------------- */

function djs_stats_token(int $view_id): string {
    return $view_id . "." . substr(hash_hmac("sha256", "djs-stats-view-" . $view_id, wp_salt("nonce")), 0, 16);
}

function djs_stats_token_id(string $token): int {
    $id = (int) $token;
    return $id > 0 && hash_equals(djs_stats_token($id), $token) ? $id : 0;
}

function djs_stats_response($data = null): WP_REST_Response {
    $response = new WP_REST_Response($data, $data === null ? 204 : 200);
    $response->header("Cache-Control", "no-store");
    return $response;
}

// Meldungen, die nicht gezaehlt werden: Statistik aus, Bots, fremde Seiten als Absender,
// Browser mit "nicht verfolgen" (abschaltbar), angemeldete Bearbeiter.
function djs_stats_skip_request(string $agent): bool {
    if (!djs_stats_enabled() || get_option(DJS_STATS_DB_OPTION) !== DJS_STATS_DB || djs_stats_is_bot($agent)) {
        return true;
    }
    $site = (string) wp_unslash($_SERVER["HTTP_SEC_FETCH_SITE"] ?? "");
    if ($site !== "" && $site !== "same-origin") {
        return true;
    }
    if (djs_stats_settings()["dnt"] && ((string) ($_SERVER["HTTP_SEC_GPC"] ?? "") === "1" || (string) ($_SERVER["HTTP_DNT"] ?? "") === "1")) {
        return true;
    }
    return current_user_can("edit_posts");
}

function djs_stats_rest_view(WP_REST_Request $request): WP_REST_Response {
    global $wpdb;
    $in = json_decode((string) $request->get_body(), true);
    $agent = substr((string) wp_unslash($_SERVER["HTTP_USER_AGENT"] ?? ""), 0, 400);
    $ip = djs_stats_client_ip();
    if (!is_array($in) || $ip === "" || djs_stats_skip_request($agent)) {
        return djs_stats_response();
    }
    $url = is_string($in["p"] ?? null) ? $in["p"] : "/";
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    $path = substr($path === "" || $path[0] !== "/" ? "/" : $path, 0, 191);
    $kind = in_array($in["k"] ?? "", ["404", "search"], true) ? (string) $in["k"] : "";
    $term = $kind === "search" && is_string($in["q"] ?? null) ? mb_substr(sanitize_text_field($in["q"]), 0, 100) : "";
    $post_id = absint($in["i"] ?? 0);

    $visits = djs_stats_table("visits");
    $views = djs_stats_table("views");
    $now = time();
    $hash = djs_stats_visitor_hash($ip, $agent);
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $visit = $wpdb->get_row($wpdb->prepare("SELECT id, views FROM $visits WHERE hash = %s AND last_seen > %d ORDER BY id DESC LIMIT 1", $hash, $now - DJS_STATS_VISIT_GAP));
    if ($visit) {
        $visit_id = (int) $visit->id;
        if ((int) $visit->views >= DJS_STATS_VISIT_MAX_VIEWS) {
            return djs_stats_response();
        }
        // Neu geladen: dieselbe Seite direkt noch einmal zaehlt nicht als weiterer Aufruf.
        $last = $wpdb->get_row($wpdb->prepare("SELECT id, path, kind, term FROM $views WHERE visit_id = %d ORDER BY id DESC LIMIT 1", $visit_id));
        if ($last && $last->path === $path && $last->kind === $kind && $last->term === $term) {
            $wpdb->query($wpdb->prepare("UPDATE $visits SET last_seen = %d WHERE id = %d", $now, $visit_id));
            return djs_stats_response(["t" => djs_stats_token((int) $last->id)]);
        }
        $wpdb->query($wpdb->prepare("UPDATE $visits SET last_seen = %d, views = views + 1, exit_path = %s WHERE id = %d", $now, $path, $visit_id));
    } else {
        if (!djs_stats_allow_new_visit($ip)) {
            return djs_stats_response();
        }
        $query = [];
        parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
        $source = djs_stats_source(is_string($in["r"] ?? null) ? $in["r"] : "", $query);
        $lang = strtolower(substr((string) wp_unslash($_SERVER["HTTP_ACCEPT_LANGUAGE"] ?? ""), 0, 2));
        $wpdb->insert($visits, [
            "hash" => $hash,
            "day" => wp_date("Y-m-d", $now),
            "started" => wp_date("Y-m-d H:i:s", $now),
            "last_seen" => $now,
            "views" => 1,
            "entry_path" => $path,
            "exit_path" => $path,
            "lang" => preg_match("/^[a-z]{2}$/", $lang) ? $lang : "",
            "country" => djs_stats_settings()["geo"] ? djs_stats_country($ip) : "",
        ] + $source + djs_stats_agent($agent));
        $visit_id = (int) $wpdb->insert_id;
        if ($visit_id <= 0) {
            return djs_stats_response();
        }
    }
    // phpcs:enable
    $wpdb->insert($views, [
        "visit_id" => $visit_id,
        "ts" => wp_date("Y-m-d H:i:s", $now),
        "path" => $path,
        "post_id" => $post_id,
        "kind" => $kind,
        "term" => $term,
    ]);
    return $wpdb->insert_id ? djs_stats_response(["t" => djs_stats_token((int) $wpdb->insert_id)]) : djs_stats_response();
}

// Die Seite meldet beim Verlassen (und jedes Mal, wenn sie in den Hintergrund geht) die bisher
// aufgelaufene Zeit und Scrolltiefe - uebernommen wird jeweils der groessere Wert.
function djs_stats_rest_leave(WP_REST_Request $request): WP_REST_Response {
    global $wpdb;
    $in = json_decode((string) $request->get_body(), true);
    $view_id = is_array($in) && is_string($in["t"] ?? null) ? djs_stats_token_id($in["t"]) : 0;
    if ($view_id <= 0 || !djs_stats_enabled() || get_option(DJS_STATS_DB_OPTION) !== DJS_STATS_DB) {
        return djs_stats_response();
    }
    $visits = djs_stats_table("visits");
    $views = djs_stats_table("views");
    $seconds = max(0, min(3600, (int) ($in["s"] ?? 0)));
    $scroll = max(0, min(100, (int) ($in["d"] ?? 0)));
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $view = $wpdb->get_row($wpdb->prepare("SELECT id, visit_id, seconds, scroll FROM $views WHERE id = %d AND ts > %s", $view_id, wp_date("Y-m-d H:i:s", time() - 12 * HOUR_IN_SECONDS)));
    if (!$view) {
        return djs_stats_response();
    }
    $more = $seconds - (int) $view->seconds;
    if ($more > 0 || $scroll > (int) $view->scroll) {
        $wpdb->query($wpdb->prepare("UPDATE $views SET seconds = %d, scroll = %d WHERE id = %d", max($seconds, (int) $view->seconds), max($scroll, (int) $view->scroll), $view_id));
    }
    if ($more > 0) {
        $wpdb->query($wpdb->prepare("UPDATE $visits SET seconds = seconds + %d WHERE id = %d", $more, (int) $view->visit_id));
    }
    // phpcs:enable
    return djs_stats_response();
}

add_action("rest_api_init", function (): void {
    foreach (["view" => "djs_stats_rest_view", "leave" => "djs_stats_rest_leave"] as $route => $callback) {
        register_rest_route("djs/v1", "/stats/" . $route, [
            "methods" => "POST",
            "permission_callback" => "__return_true",
            "callback" => $callback,
        ]);
    }
});

/* -------------------------------------------------------------------------
 *  Skript auf der Seite
 * ---------------------------------------------------------------------- */

// Bearbeiter zaehlen nicht mit (ihre Seiten kommen nie aus dem Seiten-Cache), Vorschauen auch nicht.
function djs_stats_print_script(): void {
    if (!djs_stats_enabled() || is_preview() || is_customize_preview() || current_user_can("edit_posts")) {
        return;
    }
    $source = (string) @file_get_contents(DJS_EXTENSIONS_PLUGIN_ASSETS_PATH . "js/stats.js");
    if ($source === "") {
        return;
    }
    $config = [
        "u" => rest_url("djs/v1/stats/"),
        "i" => is_singular() ? (int) get_queried_object_id() : 0,
        "k" => is_404() ? "404" : (is_search() ? "search" : ""),
        "q" => is_search() ? (string) get_search_query(false) : "",
    ];
    wp_print_inline_script_tag("window.djsStats=" . wp_json_encode($config) . ";" . $source, ["id" => "djs-stats"]);
}
add_action("wp_footer", "djs_stats_print_script", 30);

/* -------------------------------------------------------------------------
 *  Vorschlag fuer die Datenschutzerklaerung (Einstellungen > Datenschutz > Leitfaden)
 * ---------------------------------------------------------------------- */

add_action("admin_init", function (): void {
    if (!function_exists("wp_add_privacy_policy_content")) {
        return;
    }
    $text = "<p>" . __("This website keeps its own visitor statistics on its own server. No cookies are set and nothing is stored on or read from your device; no data is passed on to third parties.", DJS_EXTENSIONS_PLUGIN) . "</p>"
        . "<p>" . __("For each page view we record the page, the referring website, the time, the time spent and scroll depth, and from the data your browser sends anyway: type of browser, operating system, device type, language, and the country derived from your IP address. The IP address itself is not stored. To tell page views of one visit apart from those of another, an identifier is calculated from the IP address, the browser identification and a random value that changes every day and is deleted after two days. After that the identifier can no longer be traced back to you; it cannot be used to recognise you on another day or on another website.", DJS_EXTENSIONS_PLUGIN) . "</p>"
        . "<p>" . __("Legal basis is our legitimate interest in improving this website (Art. 6 (1) (f) GDPR). Browsers that send a \"Do Not Track\" or \"Global Privacy Control\" signal are not recorded.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    wp_add_privacy_policy_content(__("DJS-Wallstreet-Pro Extensions: visitor statistics", DJS_EXTENSIONS_PLUGIN), wp_kses_post($text));
});
