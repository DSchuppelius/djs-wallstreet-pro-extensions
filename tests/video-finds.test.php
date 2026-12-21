<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : video-finds.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Neue Adressen fuer verschwundene Videos (functions/basic/video-finds.php): Welche Funde sind dasselbe Video? Die
// Titel, Reihen und Laufzeiten unten stammen aus echten Antworten der Mediatheken. Ohne WordPress und ohne Netz.
//
// Aufruf: php tests/video-finds.test.php

if (PHP_SAPI !== "cli") {
    exit;
}

define("ABSPATH", __DIR__);
define("DJS_EXTENSIONS_PLUGIN", "djs-wallstreet-pro-extensions");
define("DAY_IN_SECONDS", 86400);
define("HOUR_IN_SECONDS", 3600);
define("MINUTE_IN_SECONDS", 60);
define("WEEK_IN_SECONDS", 604800);
define("MB_IN_BYTES", 1048576);
define("DJS_VIDEO_ENDING_DAYS", 28);
date_default_timezone_set("UTC");

class WP_Post {
    public $ID = 0;
    public $post_title = "";
    public $post_content = "";
    public $post_status = "publish";
    public function __construct(array $data) { foreach ($data as $key => $value) { $this->$key = $value; } }
}
$HOOKS = [];
function add_action($name, $callback, ...$args) { global $HOOKS; $HOOKS[$name][] = $callback; }
function add_filter(...$args) {}
function add_shortcode(...$args) {}
function apply_filters($name, $value, ...$args) { return $value; }
function do_action($name, ...$args) { global $HOOKS; foreach ($HOOKS[$name] ?? [] as $callback) { $callback(...$args); } }
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function wp_parse_str($text, &$out) { parse_str($text, $out); }
function wp_strip_all_tags($text) { return trim(strip_tags((string) $text)); }
function remove_accents($text) { return strtr($text, ["ä" => "ae", "ö" => "oe", "ü" => "ue", "ß" => "ss", "Ä" => "Ae", "Ö" => "Oe", "Ü" => "Ue", "é" => "e"]); }
function shortcode_parse_atts($text) { return []; }
function get_locale() { return "de_DE"; }
function __($text, $domain = "") { return $text; }
function wp_date($format, $time = null) { return gmdate($format, $time ?? time()); }
function wp_json_encode($data, $flags = 0) { return json_encode($data, $flags); }
function wp_slash($value) { return is_string($value) ? addslashes($value) : $value; }
function wp_rand($min = 0, $max = 0) { return $min; }
$POSTS = [];
function get_post($id = 0) { global $POSTS; return $id instanceof WP_Post ? $id : $POSTS[$id] ?? null; }
$META = [];
function get_post_meta($id, $key, $single = false) { global $META; return $META[$id][$key] ?? ""; }
function update_post_meta($id, $key, $value) { global $META; $META[$id][$key] = is_string($value) ? stripslashes($value) : $value; return true; }
function delete_post_meta($id, $key) { global $META; unset($META[$id][$key]); return true; }
$SITE = [];
function get_site_option($name, $default = false) { global $SITE; return $SITE[$name] ?? $default; }
$TRANSIENT = [];
function get_site_transient($key) { global $TRANSIENT; return $TRANSIENT[$key] ?? false; }
function set_site_transient($key, $value, $age = 0) { global $TRANSIENT; $TRANSIENT[$key] = $value; return true; }
$GEPLANT = [];
function wp_next_scheduled($hook) { global $GEPLANT; return $GEPLANT[$hook] ?? false; }
function wp_schedule_single_event($time, $hook) { global $GEPLANT; $GEPLANT[$hook] = $time; return true; }
function djs_video_post_types() { return ["post"]; }
function djs_video_content_sql() { return "1=1"; }
function djs_video_store_issues($id, $issues, $preview = "") {}
$FEHLT = [];
function djs_video_issues($id) { global $FEHLT; return $FEHLT[$id] ?? []; }

// Die Dienste: je Stueck der Adresse eine Antwort; gefragt wird mitgeschrieben
$NETZ = [];
$GEFRAGT = [];
function antwort($url, $args) {
    global $NETZ, $GEFRAGT;
    $GEFRAGT[] = [$url, $args];
    foreach ($NETZ as $part => $answer) {
        if (str_contains($url, $part)) {
            return $answer + ["code" => 200, "body" => ""];
        }
    }
    return ["code" => 404, "body" => ""];
}
function wp_safe_remote_request($url, $args = []) { return antwort($url, $args); }
function wp_safe_remote_get($url, $args = []) { return antwort($url, $args); }
function wp_safe_remote_head($url, $args = []) { return antwort($url, $args); }
function is_wp_error($thing) { return false; }
function wp_remote_retrieve_response_code($response) { return $response["code"]; }
function wp_remote_retrieve_body($response) { return $response["body"]; }

$FAELLIG = [];
$KANAELE = [];
$wpdb = new class {
    public $posts = "wp_posts";
    public $postmeta = "wp_postmeta";
    public function prepare($sql, ...$args) { return $sql; }
    public function get_col($sql) {
        global $FAELLIG, $KANAELE, $META;
        return str_contains($sql, "channel") ? $KANAELE : array_values(array_filter($FAELLIG, static fn(int $id): bool => !isset($META[$id]["_djs_video_searched"])));
    }
};

require __DIR__ . "/../includes/shortcodes_div.php";
require __DIR__ . "/../functions/basic/video.php";
require __DIR__ . "/../functions/basic/video-facts.php";
require __DIR__ . "/../functions/basic/video-finds.php";

$pruefungen = 0;
$fehler = 0;
function check(string $name, $got, $want): void {
    global $pruefungen, $fehler;
    $pruefungen++;
    if ($got !== $want) {
        $fehler++;
        echo "FEHLER: $name\n  ist:  " . var_export($got, true) . "\n  soll: " . var_export($want, true) . "\n";
    }
}

/* ---------- Titel ---------- */

check("Woerter ohne Zusaetze, Akzente und Artikel", djs_video_title_words("Die Größe der Erde (Mehrteiler) – Teil 2 &amp; mehr [HD]"), ["groesse", "der", "erde", "mehr"]);
check("Welcher Teil", array_map("djs_video_title_episode", ["Durst (2/3) - Titel", "Titel Teil 4", "Folge 12: Titel", "1929 (1): Titel", "Titel (S2022/E05)", "Feuer (6/6) (S2022/E01)", "Titel (2019)"]), [2, 4, 12, 1, null, 6, null]);
check("Zum Sortieren zaehlt auch die Nummer der Mediathek", [djs_video_title_episode("Titel (S01/E14)", true), djs_video_title_episode("Titel (S2021E09)", true)], [14, 9]);
check("Suchworte", djs_video_search_words("Macht &amp; Machenschaften – Das „geheime“ System: Cum-Ex (Mehrteiler)"), "Macht Machenschaften Das geheime System Cum-Ex");

/* ---------- Was ist dasselbe Video? ---------- */

// [gesuchter Titel, Reihe, gefundener Titel, Minuten, Urteil]
foreach ([
    ["Pestizide: Europas zynischer Giftexport", "Reportagen", "Pestizide: Europas zynischer Giftexport", 81, "sure"],
    ["Weltmacht Huawei – Hightech-Riese unter Spionageverdacht", "ZDFinfo Doku", "Weltmacht Huawei - Hightech-Riese unter Spionageverdacht", 43, "sure"],
    ["Jupiter in neuem Licht", "Das Universum", "Jupiter in neuem Licht - Das Universum - Eine Reise durch Raum und Zeit (S01/E38)", 44, "sure"],
    ["Cum Ex – Der Milliarden-Steuerskandal", "ZDFinfo Doku", "Macht und Machenschaften: Cum Ex – Der Milliarden-Steuerskandal", 44, "sure"],
    ["Öl, Milliarden und Moral", "ZDFinfo Doku", "Öl, Milliarden und Moral - Der norwegische Staatsfonds und die Finanzmärkte", 43, "sure"],
    ["Leschs Kosmos: Digitale Stimmenfänger", "Leschs Kosmos", "Digitale Stimmenfänger", 28, "sure"],
    // Zwei Woerter stehen auch ueber anderen Sendungen
    ["Ein Eisberg auf Abwegen", "Natur und Tiere", "Ein Eisberg auf Abwegen", 52, "maybe"],
    ["Bis zum letzten Tropfen", "Fernsehfilm", "Bis zum letzten Tropfen", 89, "maybe"],
    ["Neutronensterne", "ZDFinfo Doku", "Das Universum: Neutronensterne - Eine Reise durch Raum und Zeit (S2020/E01)", 43, "maybe"],
    // Kurze Beitraege aus Magazinen
    ["Das Rätsel der Dunklen Materie", "Terra X", "Neutralinos - das Rätsel der dunklen Materie", 9, "maybe"],
    ["Proteste im Iran", "BR24", "Proteste im Iran – Steht das Regime am Abgrund?", 6, ""],
    ["Der Anfang", "Filmgrößen", "Ein Jahrhundert mit Costa-Gavras - Der Anfang: Der Ungerechtigkeit die Stirn bieten", 55, ""],
    ["Unter Kontrolle", "In aller Freundschaft", "Folge 777: Alles unter Kontrolle (S20/E24)", 43, ""],
    ["Eine neue Welt (Mehrteiler)", "phoenix runde", "Bilanz eines Krisenjahres - Wer bestimmt die neue Weltordnung?", 44, ""],
    ["Der Ostsee – Brandenburgs größter See entsteht", "Reportage", "Der Traum vom Ostsee · Brandenburgs größter See entsteht", 29, "maybe"],
    ["Pestizide: Europas zynischer Giftexport", "Reportagen", "Pestizide: Europas zynischer Giftexport (Audiodeskription)", 81, ""],
    ["MAI THINK X", "MAI THINK X", "Homöopathie", 30, ""],
] as [$wanted, $topic, $title, $minutes, $want]) {
    check("$wanted => $title", djs_video_find_level(["titles" => [$wanted], "seconds" => 0, "part" => 1, "parts" => 1], ["topic" => $topic, "title" => $title, "seconds" => $minutes * 60]), $want);
}

$kurz = ["titles" => ["Bis zum letzten Tropfen"], "seconds" => 44 * 60, "part" => 1, "parts" => 1];
check("Die alte Laufzeit unterscheidet Film und Doku", array_map(static fn(int $minutes): string => djs_video_find_level($kurz, ["topic" => "", "title" => "Bis zum letzten Tropfen", "seconds" => $minutes * 60]), [44, 52, 89]), ["sure", "maybe", "maybe"]);

$fund = static fn(string $title, int $minutes, string $url = "", string $topic = "Doku", int $time = 0): array => ["url" => $url, "topic" => $topic, "title" => $title, "seconds" => $minutes * 60, "time" => $time];
$titel = static fn(array $finds): array => array_map(static fn(array $find): array => [$find["title"], $find["sure"]], $finds);
$durst = [$fund("Durst - Wenn unser Wasser verschwindet (3/3) - Die letzten Reserven", 47), $fund("Durst - Wenn unser Wasser verschwindet (1/3)", 45), $fund("Durst - Wenn unser Wasser verschwindet (2/3)", 45)];
$gone = ["titles" => ["Durst – Wenn unser Wasser verschwindet"], "seconds" => 0, "part" => 2, "parts" => 3];
check("Mehrteiler: der Teil an dieser Stelle", $titel(djs_video_rank_finds($gone, $durst)), [["Durst - Wenn unser Wasser verschwindet (2/3)", true]]);
check("Nur ein Video im Beitrag: Welcher Teil es war, ist offen", array_column(djs_video_rank_finds(["part" => 1, "parts" => 1] + $gone, $durst), "sure"), [false, false, false]);
$teile = [$fund("Lüge und Wahrheit - Die Macht der Information: Skandale", 45), $fund("Lüge und Wahrheit - Die Macht der Information: Religion", 44)];
$gone = ["titles" => ["Lüge und Wahrheit (Mehrteiler)", "Lüge und Wahrheit - Die Macht der Information: Religion"], "seconds" => 44 * 60, "part" => 5, "parts" => 6];
check("Gleich lange Teile ohne Nummer: Der Titel beim Anbieter entscheidet", array_slice($titel(djs_video_rank_finds($gone, $teile)), 0, 1), [["Lüge und Wahrheit - Die Macht der Information: Religion", true]]);
check("... und nicht die Laufzeit", array_column(djs_video_rank_finds(["titles" => [$gone["titles"][0]]] + $gone, $teile), "sure"), [false, false]);
check("Zwei Sendungen mit demselben Titel: keine ist sicher", array_column(djs_video_rank_finds(["titles" => ["Die Magie der modernen Mathematik"], "seconds" => 0, "part" => 1, "parts" => 1], [$fund("scobel – Die Magie der modernen Mathematik", 59), $fund("Die Magie der modernen Mathematik", 43)]), "sure"), [false, false]);
check("Dieselbe Sendung unter zwei Titeln ist eine", djs_video_title_id("Das Universum: Kosmische Nebel - Eine Reise durch Raum und Zeit (S2020/E04)"), djs_video_title_id("Kosmische Nebel - Das Universum - Eine Reise durch Raum und Zeit (S01/E13)"));

/* ---------- Suchen ---------- */

$json    = static fn(array $data): array => ["body" => json_encode($data)];
$treffer = static fn(array ...$rows): array => $json(["result" => ["results" => array_map(static fn(array $row): array => ["url_website" => $row["url"], "topic" => $row["topic"], "title" => $row["title"], "duration" => $row["seconds"], "timestamp" => $row["time"]], $rows)]]);
$seite   = static fn(int $minutes, string $until = ""): array => ["body" => '<script type="application/ld+json">{"@type":"VideoObject","name":"Teil","duration":"PT' . $minutes . 'M"' . ($until !== "" ? ',"expires":"' . $until . '"' : "") . "}</script>"];
$weg     = static fn(string $id): array => ["provider" => "zdf", "name" => "ZDF", "id" => $id, "link" => "https://www.zdf.de/" . $id, "state" => "gone", "seconds" => 0, "title" => "", "source" => "", "until" => ""];

$POSTS[7] = new WP_Post(["ID" => 7, "post_title" => "Big Four – Wirtschaftsprüfer unter Verdacht", "post_content" => "https://www.zdf.de/alt-100"]);
djs_video_store_post_facts(7, $weg("alt-100"));
$zdf = "https://www.zdf.de/video/dokus/zdfinfo-doku-100/";
$NETZ = [
    "mediathekviewweb.de" => $treffer(
        $fund("Big Four - Wirtschaftsprüfer unter Verdacht (S2021/E133)", 43, $zdf . "big-four-verschwunden-100", "ZDFinfo", 300),
        $fund("Big Four - Wirtschaftsprüfer unter Verdacht", 43, $zdf . "big-four-neu-100", "ZDFinfo Doku", 200),
        $fund("Big Four - Wirtschaftsprüfer unter Verdacht", 43, "https://www.phoenix.de/big-four.html", "phoenix", 100)
    ),
    "big-four-neu-100" => $seite(43, gmdate("Y-m-d", time() + 90 * 86400)),
];
check("Suche laeuft", djs_video_find_new(7, []), true);
$finds = djs_video_post_finds(7)["zdf:alt-100"] ?? [];
check("Nur, was es wirklich gibt und sich einbetten laesst", array_map(static fn(array $find): array => [$find["key"], $find["sure"], $find["seconds"]], $finds), [["zdf:big-four-neu-100", true, 2580]]);
check("Sichere Funde stehen in der Liste oben", get_post_meta(7, "_djs_video_found"), 2);
$frage = json_decode($GEFRAGT[0][1]["body"], true);
check("Hinaus geht nur der Titel", [$GEFRAGT[0][0], $frage["queries"][0]["query"], str_contains($GEFRAGT[0][1]["user-agent"], "http")], ["https://mediathekviewweb.de/api/query", "Big Four Wirtschaftsprüfer unter Verdacht", false]);

// Die ARD laesst vieles nicht einbetten: ein Verweis ist besser als nichts, aber nie von selbst im Feld
$ard = "Y3JpZDovL3Bob2VuaXguZGUvNDc2NjM4Nw";
$NETZ["mediathekviewweb.de"] = $treffer($fund("Big Four - Wirtschaftsprüfer unter Verdacht (mit Untertitel)", 43, "https://www.ardmediathek.de/video/" . $ard, "phoenix", 400), $fund("Big Four - Wirtschaftsprüfer unter Verdacht", 43, "https://www.ardmediathek.de/video/" . $ard, "phoenix", 300));
$NETZ["ardmediathek.de/embed"] = ["code" => 423];
djs_video_find_new(7, []);
check("Nur beim Sender zu sehen", array_map(static fn(array $find): array => [$find["key"], $find["title"], $find["sure"], $find["locked"]], djs_video_post_finds(7)["zdf:alt-100"] ?? []), [["ard:" . $ard, "Big Four - Wirtschaftsprüfer unter Verdacht", false, true]]);
check("... und in der Liste nicht oben", get_post_meta(7, "_djs_video_found"), 1);
$NETZ["mediathekviewweb.de"] = $treffer($fund("Big Four - Wirtschaftsprüfer unter Verdacht", 43, $zdf . "big-four-neu-100", "ZDFinfo Doku", 200));
djs_video_find_new(7, []);

djs_video_refuse_finds(7, "zdf:alt-100");
check("Abgelehnt", [djs_video_post_finds(7), get_post_meta(7, "_djs_video_found"), get_post_meta(7, "_djs_video_refused")], [[], "", "zdf:big-four-neu-100"]);
djs_video_find_new(7, []);
check("... kommt nicht wieder", djs_video_post_finds(7), []);

unset($META[7]["_djs_video_refused"]);
djs_video_find_new(7, []);
$POSTS[7]->post_content = $zdf . "big-four-neu-100";
djs_video_check_post(7);
check("Ist das neue Video eingesetzt, ist alles erledigt", [djs_video_post_finds(7), get_post_meta(7, "_djs_video_searched")], [[], ""]);

$POSTS[6] = new WP_Post(["ID" => 6, "post_title" => "Ein Titel", "post_content" => "https://www.zdf.de/alt-101\n\nhttps://www.zdf.de/alt-102"]);
$FEHLT[6] = [["state" => "gone", "name" => "ZDF", "id" => "alt-102"]];
check("Noch nicht geprueft, aber beim Aufruf vermisst", array_map(static fn(array $video): int => $video["part"], djs_video_wanted($POSTS[6])), ["zdf:alt-102" => 2]);

// Ein Video, das bald verschwindet: Der Ersatz muss laenger laufen
$bald = gmdate("Y-m-d", time() + 10 * 86400);
$POSTS[8] = new WP_Post(["ID" => 8, "post_title" => "Big Four – Wirtschaftsprüfer unter Verdacht", "post_content" => "https://www.zdf.de/alt-100"]);
djs_video_store_post_facts(8, ["state" => "ok", "until" => $bald, "seconds" => 2580] + $weg("alt-100"));
djs_video_find_new(8, []);
check("Laeuft bald ab: laengere Frist", count(djs_video_post_finds(8)["zdf:alt-100"] ?? []), 1);
$TRANSIENT = [];
$NETZ["big-four-neu-100"] = $seite(43, $bald);
djs_video_find_new(8, []);
check("Laeuft bald ab: endet am selben Tag", djs_video_post_finds(8), []);

/* ---------- YouTube ---------- */

$kanal   = "UCabcdefghijklmnopqrstuv";
$KANAELE = [json_encode(["provider" => "youtube", "state" => "ok", "source" => "ARTEde", "channel" => $kanal]), json_encode(["state" => "ok", "id" => "x", "parts" => [["state" => "gone", "source" => "Weg", "channel" => "UCgone"]]])];
check("Bekannte Kanaele", djs_video_youtube_channels(), [$kanal => "ARTEde"]);
$NETZ = [
    "mediathekviewweb.de" => $treffer(),
    "youtube/v3/search" => $json(["items" => [
        ["id" => ["videoId" => "FremdeKopie1"], "snippet" => ["channelId" => "UCfremd", "channelTitle" => "ARTEde", "title" => "Im Sog der Sucht-Maschine", "publishedAt" => "2026-12-01T10:00:00Z"]],
        ["id" => ["videoId" => "NeuerUpload"], "snippet" => ["channelId" => $kanal, "channelTitle" => "ARTEde", "title" => "Im Sog der Sucht-Maschine &amp; wir | Doku HD Reupload | ARTE", "publishedAt" => "2026-11-01T10:00:00Z"]],
    ]]),
    "youtube/v3/videos" => $json(["items" => [["id" => "NeuerUpload", "contentDetails" => ["duration" => "PT52M10S"]]]]),
    "youtube.com/oembed" => [],
    "youtube.com/watch" => ["body" => "<html>Bitte anmelden</html>"],
];
$POSTS[9] = new WP_Post(["ID" => 9, "post_title" => "Im Sog der Sucht-Maschine & wir", "post_content" => "https://youtu.be/AltesVideo1"]);
djs_video_store_post_facts(9, ["provider" => "youtube", "name" => "YouTube", "id" => "AltesVideo1", "link" => "https://www.youtube.com/watch?v=AltesVideo1"] + $weg("x"));
$GEFRAGT = [];
djs_video_find_new(9, djs_video_youtube_channels());
check("Ohne Schluessel wird YouTube nicht gefragt", count(array_filter($GEFRAGT, static fn(array $one): bool => str_contains($one[0], "googleapis"))), 0);
$SITE[DJS_VIDEO_YOUTUBE_KEY] = "geheim";
$GEFRAGT = [];
djs_video_find_new(9, djs_video_youtube_channels());
$finds = djs_video_post_finds(9)["youtube:AltesVideo1"] ?? [];
check("Mit Schluessel: nur der Kanal, der hier schon vorkommt", array_map(static fn(array $find): array => [$find["url"], $find["seconds"], $find["sure"]], $finds), [["https://www.youtube.com/watch?v=NeuerUpload", 3130, true]]);
$google = array_values(array_filter($GEFRAGT, static fn(array $one): bool => str_contains($one[0], "googleapis")));
check("Der Schluessel steht nicht in der Adresse", [str_contains($google[0][0], "geheim"), $google[0][1]["headers"]["X-Goog-Api-Key"]], [false, "geheim"]);
$NETZ["youtube/v3/search"] = ["code" => 403, "body" => "{}"];
djs_video_find_new(9, djs_video_youtube_channels());
check("Abfragen aufgebraucht: Pause, und morgen wieder", [get_site_transient("djs_video_youtube_pause"), (int) round((time() - $META[9]["_djs_video_searched"]) / DAY_IN_SECONDS)], [403, 6]);
$SITE = [];

/* ---------- Im Hintergrund ---------- */

$META = [];
$FAELLIG = [7, 8, 9];
$GEPLANT = [];
djs_video_find_cron();
check("Ein Durchlauf sucht fuer alle offenen", [array_map(static fn(int $id): bool => isset($META[$id]["_djs_video_searched"]), $FAELLIG), $GEPLANT], [[true, true, true], []]);
$NETZ = ["mediathekviewweb.de" => ["code" => 503]];
djs_video_store_post_facts(9, $weg("x"));
$POSTS[9]->post_content = "https://www.zdf.de/x-100";
djs_video_store_post_facts(9, $weg("x-100"));
$FAELLIG = [9];
$META[9] = array_diff_key($META[9], ["_djs_video_searched" => 1]);
$GEPLANT = [];
djs_video_find_cron();
check("Das Verzeichnis antwortet nicht: Pause, nichts gilt als gesucht", [isset($META[9]["_djs_video_searched"]), (bool) get_site_transient("djs_video_find_pause"), $GEPLANT], [false, true, []]);

echo $fehler ? "$fehler von $pruefungen Pruefungen fehlgeschlagen\n" : "$pruefungen Pruefungen bestanden\n";
exit($fehler ? 1 : 0);
