<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : video-facts.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Angaben zu eingebetteten Videos (functions/basic/video-facts.php): Adressen erkennen, Videos im Inhalt finden und
// ersetzen, Antworten der Anbieter lesen, Fristen. Ohne WordPress und ohne Abfrage im Netz - die Antworten unten
// haben den Aufbau der echten Seiten.
//
// Aufruf: php tests/video-facts.test.php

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
date_default_timezone_set("UTC");

function add_action(...$args) {}
function add_filter(...$args) {}
function add_shortcode(...$args) {}
$GEFILTERT = [];
function apply_filters($name, $value) { global $GEFILTERT; return $GEFILTERT[$name] ?? $value; }
function do_action(...$args) {}
function wp_parse_url($url, $part = -1) { return parse_url($url, $part); }
function wp_parse_str($text, &$out) { parse_str($text, $out); }
function wp_strip_all_tags($text) { return trim(strip_tags($text)); }
function __($text, $domain = "") { return $text; }
function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES, "UTF-8", false); }
function esc_html__($text, $domain = "") { return esc_html($text); }
function esc_url($url) { return htmlspecialchars((string) $url, ENT_QUOTES, "UTF-8", false); }
function get_the_ID() { return 1; }
$INHALT = [];
function get_post($id = 0) { global $INHALT; return (object) ["ID" => $id ?: 1, "post_title" => "Ein &quot;Titel&quot; &amp; mehr", "post_content" => $INHALT[$id] ?? ""]; }
function get_the_title() { return "A translated title"; }
function wp_date($format, $time = null) { return gmdate($format, $time ?? time()); }
function wp_json_encode($data, $flags = 0) { return json_encode($data, $flags); }
function wp_slash($value) { return is_string($value) ? addslashes($value) : $value; }
// Angaben eines Kurzbefehls wie in WordPress: benannt oder der Reihe nach
function shortcode_parse_atts($text) {
    $atts = [];
    preg_match_all('~([\w-]+)\s*=\s*"([^"]*)"|([\w-]+)\s*=\s*([^\s"]+)|"([^"]*)"|(\S+)~', trim($text), $m, PREG_SET_ORDER);
    foreach ($m as $one) {
        if (($one[1] ?? "") !== "") {
            $atts[strtolower($one[1])] = $one[2];
        } elseif (($one[3] ?? "") !== "") {
            $atts[strtolower($one[3])] = $one[4];
        } else {
            $atts[] = ($one[5] ?? "") !== "" ? $one[5] : $one[6];
        }
    }
    return $atts;
}
function wp_validate_boolean($value) { return is_string($value) && strtolower($value) === "false" ? false : (bool) $value; }
$META = [];
function get_post_meta($id, $key, $single = false) { global $META; return $META[$id][$key] ?? ""; }
function update_post_meta($id, $key, $value) { global $META; $META[$id][$key] = is_string($value) ? stripslashes($value) : $value; return true; }
function delete_post_meta($id, $key) { global $META; unset($META[$id][$key]); return true; }

// Der Anbieter: Statuscode und Seite, die er herausgibt
$ANTWORT = ["code" => 200, "body" => ""];
// je Stueck der Adresse eine eigene Antwort, sonst die allgemeine
$JE = [];
$GEFRAGT = [];
function antwort($url) { global $ANTWORT, $JE; $GLOBALS["GEFRAGT"][] = $url; foreach ($JE as $part => $answer) { if (str_contains($url, $part)) { return $answer; } } return $ANTWORT; }
function wp_safe_remote_get($url, $args = []) { return antwort($url); }
function wp_safe_remote_head($url, $args = []) { return antwort($url); }
function is_wp_error($thing) { return false; }
function wp_remote_retrieve_response_code($response) { return $response["code"]; }
function wp_remote_retrieve_body($response) { return $response["body"]; }
function get_site_transient($key) { return false; }
function set_site_transient($key, $value, $age = 0) { return true; }
function wp_rand($min = 0, $max = 0) { return $min; }
// Angemeldete Aufgaben, und eine Datenbank, die nur die offenen Beitraege kennt
$GEPLANT = [];
function wp_next_scheduled($hook) { global $GEPLANT; return $GEPLANT[$hook] ?? false; }
function wp_schedule_single_event($time, $hook) { global $GEPLANT; $GEPLANT[$hook] = $time; return true; }
function djs_video_content_sql() { return "1=1"; }
function djs_video_post_types() { return ["post"]; }
function djs_video_scan_ids($offset, $limit) { global $OFFEN; return array_slice($OFFEN, $offset, $limit); }
function _prime_post_caches($ids, $terms = true, $meta = true) {}
$OPTION = [];
function get_option($name, $default = false) { global $OPTION; return $OPTION[$name] ?? $default; }
function update_option($name, $value, $autoload = null) { global $OPTION; $OPTION[$name] = $value; return true; }
$FEHLT = [];
function djs_video_store_issues($id, $issues, $preview = "") { global $FEHLT; $FEHLT[$id] = array_column($issues, "id"); }
$OFFEN = [];
$wpdb = new class {
    public $posts = "wp_posts";
    public $postmeta = "wp_postmeta";
    public function prepare($sql, ...$args) { return (int) end($args); }
    public function get_col($limit) { global $OFFEN; return array_slice(array_filter($OFFEN, static fn(int $id): bool => !isset($GLOBALS["META"][$id]["_djs_video_checked"])), 0, $limit); }
};

require __DIR__ . "/../includes/shortcodes_div.php";
require __DIR__ . "/../functions/basic/video.php";
require __DIR__ . "/../functions/basic/video-facts.php";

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
$kurz = static fn(?array $video): string => $video === null ? "" : $video["provider"] . ":" . ($video["id"] !== "" ? $video["id"] : $video["name"]);
$ard  = "Y3JpZDovL2Rhc2Vyc3RlLmRlL3RhdG9ydC8x";

/* ---------- Adressen ---------- */

foreach ([
    "https://www.youtube.com/watch?v=AbCdEfGhIjK" => "youtube:AbCdEfGhIjK",
    "https://m.youtube.com/watch?list=PL1&amp;v=AbCdEfGhIjK&amp;t=20s" => "youtube:AbCdEfGhIjK",
    "https://youtu.be/AbCdEfGhIjK?si=x" => "youtube:AbCdEfGhIjK",
    "https://www.youtube.com/shorts/AbCdEfGhIjK" => "youtube:AbCdEfGhIjK",
    "https://www.youtube-nocookie.com/embed/AbCdEfGhIjK?rel=0" => "youtube:AbCdEfGhIjK",
    "https://www.youtube.com/@kanal" => "",
    "https://www.zdf.de/video/dokus/terra-x-112/folge-100" => "zdf:folge-100",
    "https://www.zdf.de/dokumentation/terra-x/folge-100.html" => "zdf:folge-100",
    "https://ngp.zdf.de/miniplayer/embed/?mediaID=folge-100" => "zdf:folge-100",
    "https://www.zdf.de/dokus" => "",
    "https://www.3sat.de/kabarett/happy-hour/folge-102.html" => "3sat:folge-102",
    "https://www.arte.tv/de/videos/120441-000-A/ein-film/" => "arte:de/120441-000-A",
    "https://www.ardmediathek.de/video/reihe/titel/das-erste/$ard" => "ard:$ard",
    "https://www.ardmediathek.de/sendung/reihe/$ard" => "",
    "https://zdf.de.example.com/video/dokus/x/folge-100" => "",
    "https://www.facebook.com/100044206820678/videos/3475300659370298/?__so__=watchlist&__rv__=video_home_www_playlist_video_list" => "facebook:3475300659370298",
    "https://www.facebook.com/eine.seite/videos/ein-titel/3475300659370298" => "facebook:3475300659370298",
    "https://m.facebook.com/watch/?ref=saved&amp;v=3475300659370298" => "facebook:3475300659370298",
    "https://www.facebook.com/video.php?v=3475300659370298" => "facebook:3475300659370298",
    "https://www.facebook.com/reel/3475300659370298/" => "facebook:3475300659370298",
    "https://www.facebook.com/plugins/video.php?height=314&href=https%3A%2F%2Fwww.facebook.com%2Feine.seite%2Fvideos%2F3475300659370298%2F&show_text=true" => "facebook:3475300659370298",
    "https://www.facebook.com/plugins/video.php?href=https%3A%2F%2Fwww.facebook.com%2Fplugins%2Fvideo.php%3Fhref%3Dx" => "",
    "https://www.facebook.com/plugins/video.php?href[]=x" => "",
    "https://www.facebook.com/eine.seite/posts/3475300659370298" => "",
    "https://www.facebook.com/eine.seite/videos/" => "",
    "https://www.facebook.com/share/v/1AbCdEfGh/" => "",
    "https://fb.watch/AbCdEfGh/" => "",
    "https://facebook.com.example.com/watch/?v=3475300659370298" => "",
    "https://notfacebook.com/watch/?v=3475300659370298" => "",
    "https://example.com/?u=https://youtu.be/AbCdEfGhIjK" => "",
    "kein Link" => "",
] as $url => $want) {
    check("Adresse $url", $kurz(djs_video_address($url)), $want);
}

/* ---------- Videos im Inhalt ---------- */

$block = "<!-- wp:embed {\"url\":\"https://www.youtube.com/watch?v=AbCdEfGhIjK\",\"type\":\"video\"} -->\n<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.youtube.com/watch?v=AbCdEfGhIjK\n</div><figcaption class=\"wp-element-caption\">Ein <em>Film</em></figcaption></figure>\n<!-- /wp:embed -->";
foreach ([
    "Block" => [$block, ["youtube:AbCdEfGhIjK"]],
    "Kurzbefehl im Block" => ["<!-- wp:shortcode -->\n[zdf url=\"https://www.zdf.de/video/dokus/x-100/folge-100\"]Text[/zdf]\n<!-- /wp:shortcode -->", ["zdf:folge-100"]],
    "Kennung allein" => ["[zdf media_id=\"folge-100\"] [3sat media_id=folge-102] [arte media_id=\"120441-000-A\" lang=\"fr\"] [ard media_id=\"$ard\"]", ["zdf:folge-100", "3sat:folge-102", "arte:fr/120441-000-A", "ard:$ard"]],
    "Jetpack" => ["[youtube https://www.youtube.com/watch?v=AbCdEfGhIjK&w=640] und [youtube=https://youtu.be/ZbCdEfGhIjK]", ["youtube:AbCdEfGhIjK", "youtube:ZbCdEfGhIjK"]],
    "embed und iframe" => ["[embed width=\"600\"]https://youtu.be/AbCdEfGhIjK[/embed]\n[iframe src=\"https://ngp.zdf.de/miniplayer/embed/?mediaID=folge-100\"][/iframe]", ["youtube:AbCdEfGhIjK", "zdf:folge-100"]],
    "iframe" => ["<p><iframe width=\"560\" src=\"https://www.youtube.com/embed/AbCdEfGhIjK\" allowfullscreen></iframe></p>", ["youtube:AbCdEfGhIjK"]],
    "Adresse allein" => ["Davor\r\n\r\nhttps://youtu.be/AbCdEfGhIjK\r\n\r\nDanach <a href=\"https://youtu.be/ZbCdEfGhIjK\">Link</a>", ["youtube:AbCdEfGhIjK"]],
    "Adresse im Absatz" => ["<p>https://www.arte.tv/de/videos/120441-000-A/ein-film/</p>", ["arte:de/120441-000-A"]],
    "nur erwaehnt" => ["Siehe https://youtu.be/AbCdEfGhIjK im Text.", []],
    "anderer Anbieter" => ["<!-- wp:embed {\"url\":\"https://www.facebook.com/DieAnstalt/videos/123/\"} --><figure></figure><!-- /wp:embed -->\nhttps://vimeo.com/123", [":Facebook", ":Vimeo"]],
    "kein Video" => ["<!-- wp:embed {\"url\":\"https://open.spotify.com/playlist/1\"} --><figure></figure><!-- /wp:embed -->", []],
] as $name => [$content, $want]) {
    check("Finden: $name", array_map($kurz, djs_video_find($content)), $want);
}
$found = djs_video_find("Text davor\n" . $block . "\ndanach")[0];
check("Finden: Stelle und Bildunterschrift", [substr("Text davor\n" . $block . "\ndanach", $found["at"], $found["length"]) === $block, $found["caption"], $found["link"]],
    [true, "Ein <em>Film</em>", "https://www.youtube.com/watch?v=AbCdEfGhIjK"]);

$fb = "https://www.facebook.com/watch/?v=3475300659370298";
$seite = "https://www.facebook.com/eine.seite/videos/3475300659370298/";
foreach ([
    "Block" => ["<!-- wp:embed {\"url\":\"$seite\"} -->\n<figure class=\"wp-block-embed\"><div>\n$seite\n</div></figure>\n<!-- /wp:embed -->", 0],
    "Kurzbefehl mit Laufzeit" => ["[facebook url=\"$seite\" minutes=\"48\"]Text[/facebook]", 2880],
    "Nummer allein" => ["[facebook media_id=\"3475300659370298\" minutes=\"-5\"]", 0],
    "Player zum Kopieren" => ["<iframe src=\"https://www.facebook.com/plugins/video.php?href=" . rawurlencode($seite) . "&show_text=false\"></iframe>", 0],
] as $name => [$content, $want]) {
    check("Facebook im Inhalt: $name", array_map(static fn(array $video): array => [$video["provider"], $video["id"], $video["link"], $video["seconds"]], djs_video_find($content)), [["facebook", "3475300659370298", $fb, $want]]);
}

/* ---------- Ersetzen ---------- */

$rest = "<!-- wp:paragraph -->\n<p>Ärger \\ und \$1</p>\n<!-- /wp:paragraph -->\n\n";
$neu  = djs_video_replace($rest . $block . $rest, "youtube", "AbCdEfGhIjK", "https://www.zdf.de/video/dokus/terra-x-112/folge-100?at=1");
check("Ersetzen: Block wird Kurzbefehl, Bildunterschrift bleibt", $neu, $rest . "<!-- wp:shortcode -->\n[zdf url=\"https://www.zdf.de/folge-100\"]Ein <em>Film</em>[/zdf]\n<!-- /wp:shortcode -->" . $rest);
check("Ersetzen: das neue wird wieder gefunden", array_map($kurz, djs_video_find($neu)), ["zdf:folge-100"]);
$zurueck = djs_video_replace($neu, "zdf", "folge-100", "https://youtu.be/ZbCdEfGhIjK");
check("Ersetzen: und zurueck", [array_map($kurz, djs_video_find($zurueck)), substr_count($zurueck, "<!-- wp:"), substr_count($zurueck, "<!-- /wp:"), str_contains($zurueck, "Ein <em>Film</em></figcaption>")], [["youtube:ZbCdEfGhIjK"], 3, 3, true]);
$html = "<!-- wp:html --><div><iframe src=\"https://ngp.zdf.de/miniplayer/embed/?mediaID=folge-100\"></iframe></div><!-- /wp:html -->";
check("Ersetzen: im HTML-Block bleibt der Block", djs_video_replace($html, "zdf", "folge-100", "https://youtu.be/ZbCdEfGhIjK"), "<!-- wp:html --><div>[embed]https://www.youtube.com/watch?v=ZbCdEfGhIjK[/embed]</div><!-- /wp:html -->");
check("Ersetzen: klassischer Text", array_map($kurz, djs_video_find((string) djs_video_replace("Davor\n\nhttps://youtu.be/AbCdEfGhIjK\n\nDanach", "youtube", "AbCdEfGhIjK", "https://youtu.be/ZbCdEfGhIjK"))), ["youtube:ZbCdEfGhIjK"]);
check("Ersetzen: jedes Vorkommen", substr_count((string) djs_video_replace("[zdf media_id=\"a-100\"] x [zdf media_id=\"a-100\"]", "zdf", "a-100", "https://www.zdf.de/video/a/b/neu-100"), "neu-100"), 2);
$neu = (string) djs_video_replace($rest . $block, "youtube", "AbCdEfGhIjK", $seite . "?__so__=watchlist", 48);
check("Ersetzen: durch ein Video bei Facebook, mit Laufzeit", $neu, $rest . "<!-- wp:shortcode -->\n[facebook url=\"$fb\" minutes=\"48\"]Ein <em>Film</em>[/facebook]\n<!-- /wp:shortcode -->");
check("Ersetzen: ohne Laufzeit; bei anderen Anbietern zaehlt sie nicht", [djs_video_replace("[zdf media_id=\"a-100\"]", "zdf", "a-100", $seite), djs_video_replace("[zdf media_id=\"a-100\"]", "zdf", "a-100", "https://www.zdf.de/video/a/b/neu-100", 48)], ["[facebook url=\"$fb\"]", "[zdf url=\"https://www.zdf.de/neu-100\"]"]);
check("Ersetzen: altes Video fehlt", djs_video_replace($rest, "zdf", "folge-100", "https://youtu.be/ZbCdEfGhIjK"), null);
check("Ersetzen: keine Adresse eines Videos", djs_video_replace($block, "youtube", "AbCdEfGhIjK", "https://example.com/x"), null);

/* ---------- Antworten der Anbieter ---------- */

check("Laufzeit", array_map("djs_video_iso_seconds", ["PT1H32M23S", "PT51M", "PT2H", "P1DT1S", "PT9.5S", "", "99"]), [5543, 3060, 7200, 86401, 9, 0, 0]);

$zdf = static fn(string $expires): string => '<script id="a" type="application/ld+json">{"@type":"BreadcrumbList","itemListElement":[{"position":1,"name":"Start"},{"position":2,"name":"Dokumentation"},{"position":3,"name":"Terra X History - die Einzeldokus"},{"position":4,"name":"Folge"}]}</script>'
    . '<script type="application/ld+json">{"@context":"https://schema.org","@type":"VideoObject","name":"Ein Titel","description":"Erster Satz. Zweiter Satz mit https://example.com/x Adresse. ' . str_repeat("Lang ", 80) . '.","uploadDate":"2022-09-10T23:45:00.000000+00:00","expires":' . $expires . ',"duration":"PT1H32M23S"}</script>';
check("ZDF", djs_video_parse_zdf($zdf('"2027-12-16T22:59:00.000000+00:00"')), ["seconds" => 5543, "title" => "Ein Titel", "source" => "Terra X History", "published" => "2022-09-10", "until" => "2027-12-16", "text" => "Erster Satz. Zweiter Satz mit Adresse."]);
check("ZDF ohne Frist", djs_video_parse_zdf($zdf("null"))["until"], "");
check("ZDF ohne Video", djs_video_parse_zdf("<p>Uebersicht</p>"), []);

$dreisat = '<div data-zdfplayer-id="folge-102" data-zdfplayer-fsk="none" data-zdfplayer-video-infos=\'{ "title": &quot;Ein Abend&quot;, "duration": "59 min", "isLivestream": false }\'></div><span>Video verfügbar bis 3.2.2027</span>';
check("3sat", array_intersect_key(djs_video_parse_3sat($dreisat, "folge-102"), ["seconds" => 1, "title" => 1, "until" => 1]), ["seconds" => 3540, "title" => "Ein Abend", "until" => "2027-02-03"]);
check("3sat: die Seite zeigt ein anderes Video", djs_video_parse_3sat($dreisat, "folge-999"), []);

$youtube = static fn(string $status, string $extra = ""): string => '{"playabilityStatus":{"status":"' . $status . '","playableInEmbed":true},"videoDetails":{"videoId":"x","title":"Ein \"Titel\" \u00e4","lengthSeconds":"3139","channelId":"UCabcdefghijklmnopqrstuv","shortDescription":"Erster Satz.\nZweiter Satz. #tag"' . $extra . '},"microformat":{"publishDate":"2022-04-07T08:00:02-07:00","ownerChannelName":"Dokus \u0026 Mehr"}}';
check("YouTube", djs_video_parse_youtube($youtube("OK")), ["seconds" => 3139, "title" => "Ein \"Titel\" ä", "source" => "Dokus & Mehr", "channel" => "UCabcdefghijklmnopqrstuv", "published" => "2022-04-07", "until" => "", "text" => "Erster Satz. Zweiter Satz.", "locked" => false]);
check("YouTube verlangt eine Anmeldung", djs_video_parse_youtube($youtube("LOGIN_REQUIRED")), []);
check("YouTube: eine Uebertragung hat keine Laufzeit", djs_video_parse_youtube($youtube("OK", ',"isLive":true'))["seconds"], 0);
check("YouTube: Einbettung gesperrt", djs_video_parse_youtube(str_replace('"playableInEmbed":true', '"playableInEmbed":false', $youtube("OK")))["locked"], true);

$arte = json_encode(["data" => ["attributes" => ["metadata" => ["title" => "Ein Film", "description" => "Ein Satz.", "duration" => ["seconds" => 5371]], "rights" => ["begin" => "2026-12-01T04:00:00+00:00", "end" => "2027-03-01T04:00:00+00:00"]]]]);
check("ARTE", djs_video_parse_arte($arte), ["seconds" => 5371, "title" => "Ein Film", "source" => "ARTE", "published" => "2026-12-01", "until" => "2027-03-01", "text" => "Ein Satz."]);
$ardjson = json_encode(["widgets" => [["title" => "Folge 1", "embeddable" => false, "availableTo" => "2027-01-19T18:58:00Z", "broadcastedOn" => "2026-12-19T17:00:00Z", "show" => ["title" => "Eine Reihe"], "synopsis" => "Ein Satz.", "publicationService" => ["name" => "Das Erste"], "mediaCollection" => ["embedded" => ["meta" => ["durationSeconds" => 7080]]]]]]);
check("ARD", djs_video_parse_ard($ardjson), ["seconds" => 7080, "title" => "Folge 1", "source" => "Eine Reihe", "published" => "2026-12-19", "until" => "2027-01-19", "text" => "Ein Satz.", "locked" => true]);
check("Unbrauchbare Antworten", [djs_video_parse_arte("<html>"), djs_video_parse_ard("{}")], [[], []]);

/* ---------- Am Beitrag ---------- */

$heute = gmdate("Y-m-d");
$angaben = ["provider" => "zdf", "name" => "ZDF", "id" => "folge-100", "link" => "https://www.zdf.de/folge-100", "state" => "ok", "seconds" => 60, "title" => "Ein \"Titel\" \\ ä", "until" => $heute];
djs_video_store_post_facts(7, $angaben);
check("Angaben kommen zurueck, wie sie sind; am letzten Tag laeuft das Video noch", djs_video_post_facts(7), $angaben);
check("Frist eigens gemerkt", get_post_meta(7, "_djs_video_until"), $heute);
djs_video_store_post_facts(7, ["until" => gmdate("Y-m-d", time() - 86400)] + $angaben);
check("Am Tag nach der Frist ist es weg", djs_video_post_facts(7)["state"], "gone");
djs_video_store_post_facts(7, []);
check("Loeschen", [djs_video_post_facts(7), get_post_meta(7, "_djs_video_until")], [[], ""]);

/* ---------- Neue und bisherige Angaben ---------- */

$neu     = ["provider" => "youtube", "state" => "ok", "seconds" => 0, "title" => ""];
$bekannt = ["provider" => "youtube", "state" => "ok", "seconds" => 3139, "title" => "Ein Titel", "until" => ""];
check("Noch nichts bekannt: die neuen Angaben gelten", djs_video_merge_facts($neu + ["thin" => true], []), $neu + ["thin" => true]);
check("Keine Antwort: die bisherigen gelten weiter", djs_video_merge_facts(["state" => "unknown"] + $neu, $bekannt), $bekannt);
check("Nur \"gibt es\": Laufzeit und Titel bleiben", array_intersect_key(djs_video_merge_facts($neu + ["thin" => true], ["state" => "gone"] + $bekannt), ["state" => 1, "seconds" => 1, "title" => 1]), ["state" => "ok", "seconds" => 3139, "title" => "Ein Titel"]);
check("... aber nach der Frist ist es weg", djs_video_merge_facts($neu + ["thin" => true], ["until" => "2020-01-01"] + $bekannt)["state"], "gone");
check("Neue Angaben ersetzen alte", djs_video_merge_facts(["seconds" => 60] + $neu, $bekannt)["seconds"], 60);
check("Verschwunden bleibt verschwunden", djs_video_merge_facts(["state" => "gone"] + $neu, $bekannt)["state"], "gone");

/* ---------- Der Hintergrund ---------- */

$META    = [];
$GEPLANT = [];
$OFFEN   = range(101, 160);
foreach ($OFFEN as $id) {
    $INHALT[$id] = "https://www.zdf.de/folge-" . $id;
}
$ANTWORT = ["code" => 200, "body" => '<script type="application/ld+json">{"@type":"VideoObject","name":"Folge","duration":"PT44M"}</script>'];
djs_video_check_cron();
check("Ein Durchlauf prueft 25 und meldet den naechsten an", [count($META), djs_video_post_facts(101)["seconds"], isset($GEPLANT["djs_video_catch_up"])], [25, 2640, true]);
check("... in fuenf Minuten", abs($GEPLANT["djs_video_catch_up"] - time() - 300) <= 2, true);
$GEPLANT = [];
djs_video_check_cron();
$GEPLANT = [];
djs_video_check_cron();
check("Ist alles geprueft, endet die Kette", [count($META), $GEPLANT], [60, []]);
$GEFILTERT["djs_video_check_enabled"] = false;
$META = [];
djs_video_check_cron();
check("Abgeschaltet: nichts geprueft, nichts angemeldet", [count($META), $GEPLANT], [0, []]);
$GEFILTERT = [];

$ANTWORT["body"] = "<html>Bitte anmelden</html>";
djs_video_check_post(101);
$alter = static fn(int $id): int => (int) round((time() - $GLOBALS["META"][$id]["_djs_video_checked"]) / DAY_IN_SECONDS);
check("Keine Laufzeit bekommen: in zwei Tagen wieder an der Reihe", [djs_video_post_facts(101)["state"], isset(djs_video_post_facts(101)["thin"]), $alter(101)], ["ok", false, 12]);
$ANTWORT["code"] = 503;
djs_video_check_post(103);
check("Gar keine Antwort: ebenso", [djs_video_post_facts(103)["state"], $alter(103)], ["unknown", 12]);
$ANTWORT["code"] = 200;
djs_video_store_post_facts(102, ["provider" => "zdf", "name" => "ZDF", "id" => "folge-102", "link" => djs_video_link("zdf", "folge-102"), "state" => "ok", "seconds" => 60]);
djs_video_check_post(102);
check("Laufzeit schon bekannt: bleibt, naechste Pruefung wie immer", [djs_video_post_facts(102)["seconds"], $alter(102)], [60, 0]);
$META = [];

/* ---------- Mehrteiler ---------- */

$folge = static fn(int $minuten, string $frist = ""): array => ["code" => 200, "body" => '<script type="application/ld+json">{"@type":"VideoObject","name":"Teil","duration":"PT' . $minuten . 'M"' . ($frist !== "" ? ',"expires":"' . $frist . '"' : "") . "}</script>"];
$morgen = gmdate("Y-m-d", time() + 2 * 86400);
$INHALT[500] = "https://www.zdf.de/teil-101\n\nhttps://www.zdf.de/teil-102\n\nhttps://www.zdf.de/teil-103\n\nhttps://www.zdf.de/teil-101";
$JE = ["teil-101" => $folge(44, $morgen), "teil-102" => $folge(45), "teil-103" => $folge(43)];
djs_video_check_post(500);
$mehrere = djs_video_post_facts(500);
check("Jeder Teil hat seine Laufzeit, doppelte zaehlen einmal", [array_column($mehrere["parts"], "seconds"), array_column($mehrere["parts"], "id")], [[2640, 2700, 2580], ["teil-101", "teil-102", "teil-103"]]);
check("Fuer den Beitrag steht der erste", [$mehrere["id"], $mehrere["seconds"], get_post_meta(500, "_djs_video_until")], ["teil-101", 2640, $morgen]);
$JE["teil-101"] = ["code" => 404, "body" => ""];
djs_video_check_post(500);
$mehrere = djs_video_post_facts(500);
check("Ist der erste weg, steht der naechste dafuer", [$mehrere["id"], $mehrere["state"], array_column($mehrere["parts"], "state"), $FEHLT[500], get_post_meta(500, "_djs_video_until")], ["teil-102", "ok", ["gone", "ok", "ok"], ["teil-101"], ""]);
$JE["teil-102"] = ["code" => 503, "body" => ""];
djs_video_check_post(500);
check("Ein Teil ohne Antwort behaelt seine Laufzeit", array_column(djs_video_post_facts(500)["parts"], "seconds"), [0, 2700, 2580]);
$gestern = gmdate("Y-m-d", time() - 86400);
$teil = static fn(string $id, string $until): array => ["provider" => "zdf", "name" => "ZDF", "id" => $id, "link" => "https://www.zdf.de/" . $id, "state" => "ok", "seconds" => 60, "until" => $until];
djs_video_store_post_facts(501, djs_video_join_parts([$teil("a-100", $gestern), $teil("b-100", $morgen), $teil("c-100", "")]));
check("Endet die Frist des ersten, bleiben die uebrigen", [djs_video_post_facts(501)["id"], djs_video_post_facts(501)["state"]], ["b-100", "ok"]);
djs_video_store_post_facts(501, djs_video_join_parts([["state" => "gone"] + $teil("a-100", $gestern), $teil("b-100", $morgen), $teil("c-100", "")]));
check("Gemerkt ist die naechste Frist, nicht die vergangene", get_post_meta(501, "_djs_video_until"), $morgen);
$INHALT[502] = "https://www.zdf.de/teil-103";
djs_video_check_post(502);
check("Ein einzelnes Video: Aufbau wie bisher", isset(djs_video_post_facts(502)["parts"]), false);

// Update: Beitraege mit mehreren Videos, deren Angaben nur das erste kennen, kommen einmal wieder an die Reihe
$META = [];
$OPTION = [];
$OFFEN = [500, 502];
foreach ($OFFEN as $id) {
    djs_video_store_post_facts($id, $teil("teil-103", ""));
    update_post_meta($id, "_djs_video_checked", time());
}
djs_video_upgrade_facts();
check("Update: nur der Mehrteiler ist wieder offen", [isset($META[500]["_djs_video_checked"]), isset($META[502]["_djs_video_checked"]), $OPTION["djs_video_facts_version"]], [false, true, DJS_VIDEO_FACTS_VERSION]);
djs_video_check_post(500);
$META[500]["_djs_video_facts"] = '{"state":"ok","id":"x","seconds":1}';
djs_video_upgrade_facts();
check("... und nur einmal", isset($META[500]["_djs_video_checked"]), true);
$JE = [];
$META = [];

/* ---------- Facebook: nie nachfragen ---------- */

// Gesperrt: Was der Server nicht fragen darf, steht im Kurzbefehl
$INHALT[602] = "[facebook url=\"$seite\" minutes=\"44\" locked=\"1\"]";
$OFFEN[] = 602;
$GEFRAGT = [];
djs_video_check_post(602);
$gesperrt = djs_video_post_facts(602);
check("Facebook gesperrt: am Beitrag gemerkt, mit Laufzeit", [$gesperrt["state"], $gesperrt["seconds"], $FEHLT[602], $GEFRAGT], ["locked", 2640, ["3475300659370298"], []]);
check("Facebook gesperrt: ein erneuter Blick aendert nichts", djs_video_keys(djs_video_find($INHALT[602])) === djs_video_keys(djs_video_parts($gesperrt)), true);
check("Facebook gesperrt: aufheben wird bemerkt", djs_video_keys(djs_video_find(str_replace(' locked="1"', "", $INHALT[602]))) === djs_video_keys(djs_video_parts($gesperrt)), false);
$INHALT[602] = str_replace(' locked="1"', "", $INHALT[602]);
djs_video_check_post(602);
check("Facebook nicht mehr gesperrt: Player", [djs_video_post_facts(602)["state"], $FEHLT[602]], ["ok", []]);
array_pop($OFFEN);
$hinweis = djs_video_gone_filter(facebook_media_html("3475300659370298", "Text", true));
check("Facebook gesperrt: Link statt Player, ohne Einwilligung", [str_contains($hinweis, "<iframe"), str_contains($hinweis, "djs-video-gone--locked"), str_contains($hinweis, 'href="' . $fb . '"'), str_contains($hinweis, "<figcaption>Text</figcaption>")], [false, true, true, true]);
check("Ersetzen: gesperrt", djs_video_replace("[zdf media_id=\"a-100\"]", "zdf", "a-100", $seite, 44, true), "[facebook url=\"$fb\" minutes=\"44\" locked=\"1\"]");
check("Ersetzen: gesperrt gilt nur bei Facebook", djs_video_replace("[facebook url=\"$fb\" locked=\"1\"]", "facebook", "3475300659370298", "https://www.zdf.de/video/x/y/z-100", 44, true), "[zdf url=\"https://www.zdf.de/z-100\"]");
$block = "<!-- wp:embed {\"url\":\"$seite\"} -->\n<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\n$seite\n</div><figcaption class=\"wp-element-caption\">Die Anstalt</figcaption></figure>\n<!-- /wp:embed -->";
check("Angaben zu einem Video im Block: derselbe Platz, dieselbe Bildunterschrift", djs_video_replace($block, "facebook", "3475300659370298", $fb, 44, true), "<!-- wp:shortcode -->\n[facebook url=\"$fb\" minutes=\"44\" locked=\"1\"]Die Anstalt[/facebook]\n<!-- /wp:shortcode -->");


$INHALT[600] = "[facebook url=\"$seite\" minutes=\"48\"]\n\n" . $fb . "\n\nhttps://www.facebook.com/reel/123456789012/";
$GEFRAGT = [];
djs_video_check_post(600);
$mehrere = djs_video_post_facts(600);
check("Facebook: Laufzeit aus dem Kurzbefehl, dasselbe Video zaehlt einmal", [array_column($mehrere["parts"], "seconds"), array_column($mehrere["parts"], "state"), $FEHLT[600]], [[2880, 0], ["ok", "ok"], []]);
check("Facebook: eine fehlende Laufzeit wird nicht oefter gesucht", $alter(600), 0);
check("Facebook: vorhanden, ohne zu fragen", [djs_video_state("facebook", "3475300659370298"), djs_video_facts("facebook", "3475300659370298", true)["state"], $GEFRAGT], ["ok", "ok", []]);
$player = facebook_media_html("3475300659370298", "Text");
check("Facebook: Player ohne eigenen Start, wieder erkannt", [preg_match('~<iframe[^>]* src="([^"]+)"~', $player, $m), djs_video_source($m[1] ?? "")["id"] ?? "", djs_video_play_address($m[1] ?? "")], [1, "3475300659370298", ""]);
check("Facebook: der Player bleibt im Inhalt", djs_video_gone_filter($player), $player);

/* ---------- Kurztext des Anbieters ---------- */

foreach ([
    "Tageszahl" => ["Es begann im Juli. Drei Wochen später, am 6. August 1945, fiel die Bombe. Danach war nichts wie vorher.", 80, "Es begann im Juli. Drei Wochen später, am 6. August 1945, fiel die Bombe."],
    "Datum am Anfang" => ["3. Dezember 1984: In Bhopal tritt Gas aus. Tausende sterben.", 45, "3. Dezember 1984: In Bhopal tritt Gas aus."],
    "Anfangsbuchstabe und Titel" => ["Prof. Deborah E. Lipstadt klagt, z. B. Vor Gericht. Ende.", 260, "Prof. Deborah E. Lipstadt klagt, z. B. Vor Gericht. Ende."],
    "Jahreszahl beendet einen Satz" => ["Das war 1984. Danach kam nichts mehr.", 20, "Das war 1984."],
    "zu langer Satz mit Abkuerzung" => ["Der begnadete Pianist Dr. Don Shirley geht auf eine lange Reise durch den Süden", 45, "Der begnadete Pianist Dr. Don Shirley geht …"],
    "zu langer Satz ohne" => ["Der begnadete Pianist Don Shirley geht auf eine lange Reise durch den Süden", 45, ""],
    "Liste aus Adressen" => ["DIE ANSTALT:\n- https://a.example/1\n- https://a.example/2\n- https://a.example/3", 260, ""],
    "Gedankenstrich bleibt" => ["Arbeit - von Leiharbeit bis Werkvertrag.", 260, "Arbeit - von Leiharbeit bis Werkvertrag."],
] as $name => [$text, $max, $want]) {
    check("Kurztext: $name", djs_video_teaser($text, $max), $want);
}

/* ---------- Ein Player, ein Rahmen ---------- */

foreach ([
    "ZDF" => zdf_media_html("a-100"), "3sat" => zdf_media_html("a-100", "", 0, "3sat"), "ARTE" => arte_media_html(["lang" => "de", "id" => "120441-000-A"]),
    "ARD" => ard_media_html($ard), "Facebook" => facebook_media_html("3475300659370298"),
] as $name => $player) {
    check("Rahmen: $name ohne leere Bildunterschrift", [substr_count($player, "<figure"), str_contains($player, "figcaption")], [1, false]);
    $aussen  = '<figure class="wp-block-embed alignwide is-type-video"><div class="wp-block-embed__wrapper">' . "\n";
    $innen   = "\n</div><figcaption class=\"wp-element-caption\">Text</figcaption></figure>";
    $einfach = djs_player_in_block($aussen . $player . $innen, ["blockName" => "core/embed"]);
    preg_match('~^<figure class="([^"]*)"~', $einfach, $m);
    preg_match('~^<figure class="([^"]*)"~', $player, $n);
    check("Rahmen: $name im Einbettungsblock steht nicht in einem zweiten", [substr_count($einfach, "<figure"), substr_count($einfach, "</figure>"), substr_count($einfach, "wp-block-embed__wrapper"), substr_count($einfach, "<div"), substr_count($einfach, "</div>"), substr_count($einfach, "<iframe")], [1, 1, 1, 1, 1, 1]);
    check("Rahmen: $name behaelt Ausrichtung und Bildunterschrift, bekommt Anbieter und Seitenverhaeltnis", [array_diff(explode(" ", $n[1] . " alignwide"), explode(" ", $m[1])), count(array_unique(explode(" ", $m[1]))) === count(explode(" ", $m[1])), str_ends_with($einfach, 'Text</figcaption></figure>')], [[], true, true]);
    check("Rahmen: $name, Einbettung alter Art", djs_player_in_block($aussen . $player . $innen, ["blockName" => "core-embed/" . strtolower($name)]), $einfach);
    check("Rahmen: $name in einem anderen Block bleibt, wie er ist", djs_player_in_block($player, ["blockName" => "core/shortcode"]), $player);
}
$fremd = '<figure class="wp-block-embed"><div class="wp-block-embed__wrapper"><iframe src="https://www.youtube.com/embed/AbCdEfGhIjK"></iframe></div></figure>';
check("Rahmen: ein Block mit fremdem Player bleibt, wie er ist", djs_player_in_block($fremd, ["blockName" => "core/embed"]), $fremd);

// Update: Angaben, die ein Video von Facebook noch nicht kennen, kommen wieder an die Reihe
$OPTION = ["djs_video_facts_version" => 2];
$OFFEN = [600, 601];
$INHALT[601] = "https://www.zdf.de/teil-103";
$META[600]["_djs_video_facts"] = '{"provider":"","name":"Facebook","id":"","link":"' . $seite . '","state":"unknown","seconds":0}';
djs_video_store_post_facts(601, $teil("teil-103", ""));
foreach ($OFFEN as $id) {
    update_post_meta($id, "_djs_video_checked", time());
}
djs_video_upgrade_facts();
check("Update: nur der Beitrag mit Facebook ist wieder offen", [isset($META[600]["_djs_video_checked"]), isset($META[601]["_djs_video_checked"])], [false, true]);
$META = [];

/* ---------- Hinweis statt Player ---------- */

djs_video_store_post_facts(1, ["state" => "gone"] + $angaben);
$hinweis = djs_video_gone_filter('<p>Vorher</p><figure><div><a href="https://www.zdf.de/folge-100">https://www.zdf.de/folge-100</a></div></figure>');
check("Verschwunden, nur die nackte Adresse uebrig: Hinweis statt totem Link", [substr_count($hinweis, 'class="djs-video-gone"'), str_contains($hinweis, "zdf.de/folge-100"), str_contains($hinweis, "<p>Vorher</p>")], [1, false, true]);
check("Hinweis: Suche nach dem Titel beim Sender und bei YouTube", preg_match_all('~href="([^"]+)"~', $hinweis, $links) ? $links[1] : null, ["https://www.zdf.de/suche?q=Ein%20%22Titel%22%20%26%20mehr", "https://www.youtube.com/results?search_query=Ein%20%22Titel%22%20%26%20mehr"]);
check("Absatz mit nackter Adresse: kein <div> in <p>", str_starts_with(djs_video_gone_filter('<p><a href="https://www.zdf.de/folge-100">https://www.zdf.de/folge-100</a></p>'), '<div class="djs-video-gone"'), true);
$text = '<p>Siehe <a href="https://www.zdf.de/folge-100">die Folge</a> und <a href="https://www.zdf.de/folge-200">https://www.zdf.de/folge-200</a></p>';
check("Links im Text und andere Adressen bleiben", djs_video_gone_filter($text), $text);
djs_video_store_post_facts(1, $angaben);
$text = '<p><a href="https://www.zdf.de/folge-100">https://www.zdf.de/folge-100</a></p>';
check("Laeuft das Video noch, bleibt ein Link, wie er ist", djs_video_gone_filter($text), $text);

// So kommt es von WordPress: die Adresse als blosser Text in der Einbettung
$block = "<figure class=\"wp-block-embed\"><div class=\"wp-block-embed__wrapper\">\nhttps://www.zdf.de/folge-100\n</div></figure>";
$html  = djs_video_gone_filter($block);
check("Anbieter antwortet nicht: Link statt leerer Flaeche", [str_contains($html, '<p class="djs-video-link"><a href="https://www.zdf.de/folge-100"'), str_contains($html, "Watch at ZDF"), str_ends_with(trim($html), "</div></figure>")], [true, true, true]);
djs_video_store_post_facts(1, ["state" => "gone"] + $angaben);
$html = djs_video_gone_filter($block);
check("Verschwunden, Adresse als Text: Hinweis in der Einbettung", [substr_count($html, 'class="djs-video-gone"'), str_contains($html, "folge-100"), str_starts_with($html, '<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">'), str_ends_with($html, "</div></figure>")], [1, false, true, true]);
check("Absatz nur aus der Adresse", str_starts_with(djs_video_gone_filter("<p>https://www.zdf.de/folge-100</p>"), '<div class="djs-video-gone"'), true);
$text = '<p>Siehe https://www.zdf.de/folge-100 und <b>hier</b></p><p>https://www.zdf.de/folge-200</p><p><a href="https://example.org/">https://www.zdf.de/folge-200</a></p>';
check("Adresse im Satz und andere Videos bleiben", djs_video_gone_filter($text), $text);

djs_video_store_post_facts(1, djs_video_join_parts([$teil("folge-100", ""), ["state" => "gone"] + $teil("folge-200", "")]));
$html = djs_video_gone_filter("<p>https://www.zdf.de/folge-100</p><p>https://www.zdf.de/folge-200</p>");
check("Fehlt der zweite Teil, steht der Hinweis nur dort", [substr_count($html, 'class="djs-video-gone"'), str_contains($html, "https://www.zdf.de/folge-100"), str_contains($html, "https://www.zdf.de/folge-200")], [1, true, false]);

echo $fehler ? "$fehler von $pruefungen Pruefungen fehlgeschlagen\n" : "$pruefungen Pruefungen bestanden\n";
exit($fehler ? 1 : 0);
