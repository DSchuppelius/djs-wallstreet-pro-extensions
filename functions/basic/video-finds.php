<?php
/*
 * Created on   : Mon Dec 21 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : video-finds.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Neue Adressen fuer Videos, die es nicht mehr gibt: Die Sender stellen ihre Dokumentationen immer wieder neu ein, dann
// unter einer anderen Adresse. Gesucht wird im Hintergrund, je Beitrag einmal in der Woche und nur nach seinem Titel:
//   MediathekViewWeb  Verzeichnis der Mediatheken von ARD, ZDF, 3sat und ARTE (mediathekviewweb.de), oeffentliche
//                     Schnittstelle ohne Schluessel
//   YouTube           nur mit einem Schluessel fuer die YouTube Data API: Die Suchseite selbst darf kein Programm lesen.
//                     Es zaehlen nur Kanaele, von denen auf dieser Website schon ein Video laeuft - eine fremde Kopie
//                     einer Sendung ist meist ohne Erlaubnis hochgeladen
//
// Was gefunden ist, steht am Beitrag und unter Werkzeuge > Videos pruefen; dort setzt es jemand ein. Von selbst aendert
// sich kein Beitrag.
//   _djs_video_finds     {"anbieter:kennung des alten Videos": [Fund, ...]} (JSON, siehe djs_video_search)
//   _djs_video_found     2, wenn ein sicherer Fund dabei ist, sonst 1 (fuer die Reihenfolge der Liste)
//   _djs_video_searched  Zeitpunkt der letzten Suche
//   _djs_video_refused   abgelehnte Funde, je Zeile "anbieter:kennung"

// So viele Beitraege sucht ein Durchlauf
const DJS_VIDEO_FIND_STEP = 20;
// So oft wird fuer einen Beitrag gesucht
const DJS_VIDEO_FIND_AGE = 7 * DAY_IN_SECONDS;
// So viele Funde je Video stehen zur Wahl
const DJS_VIDEO_FIND_MAX = 3;
// Kuerzer sind Ausschnitte und Beitraege aus Magazinen, keine Dokumentationen
const DJS_VIDEO_FIND_SECONDS = 8 * MINUTE_IN_SECONDS;
// Ist die alte Laufzeit nicht bekannt, gilt nur ein langes Video mit demselben Titel als sicher dasselbe
const DJS_VIDEO_FIND_LONG = 15 * MINUTE_IN_SECONDS;
// Netzwerkweite Option mit dem Schluessel fuer die YouTube Data API
const DJS_VIDEO_YOUTUBE_KEY = "djs_video_youtube_key";

/* -------------------------------------------------------------------------
 *  Titel vergleichen
 * ---------------------------------------------------------------------- */

/** Ein Titel ohne Zusaetze in Klammern und ohne "Teil 2". */
function djs_video_title_plain($title) {
    $title = str_replace("\u{AD}", "", html_entity_decode(wp_strip_all_tags((string) $title), ENT_QUOTES | ENT_HTML5, "UTF-8"));
    return trim((string) preg_replace(['~\([^)]*\)|\[[^\]]*\]~u', '~\b(?:teil|folge|episode)\s+\d+\b:?~iu', '~\s+~u'], [" ", " ", " "], $title));
}

/** Die Woerter eines Titels in Kleinbuchstaben ohne Akzente; ein Artikel am Anfang zaehlt nicht. */
function djs_video_title_words($title) {
    preg_match_all('~[\p{L}\p{N}]+~u', mb_strtolower(remove_accents(djs_video_title_plain($title))), $m);
    $words = $m[0];
    return count($words) > 1 && in_array($words[0], ["der", "die", "das", "ein", "eine", "the", "a"], true) ? array_slice($words, 1) : $words;
}

/** Die Woerter, die etwas ueber den Inhalt sagen, jedes einmal. */
function djs_video_title_core(array $words) {
    static $small = null;
    $small ??= array_flip(explode(" ", "der die das den dem des ein eine einer eines einem einen und oder in im am an auf aus bei fuer fur mit von vom zu zum zur"
        . " ueber uber unter nach vor bis wie was wer wen wem wo warum wieso ist sind war wird werden hat nicht kein keine es wir sie er uns unser unsere unserer sich auch als"
        . " the of a an and or in on for to is are how what why who"));
    return array_values(array_unique(array_filter($words, static fn(string $word): bool => !isset($small[$word]) && (strlen($word) > 2 || ctype_digit($word)))));
}

/**
 * Der wievielte Teil ein Titel ist: "(2/3)", "Teil 2", "Folge 2:", "(2)"; null ohne Angabe. $season: auch "(S01/E02)" - das
 * zaehlt die Mediathek durch, oft nach Jahren, und taugt nur zum Sortieren.
 */
function djs_video_title_episode($title, $season = false) {
    $patterns = ['~\(\s*(\d{1,2})\s*(?:/|von)\s*\d{1,2}\s*\)~u', '~\b(?:teil|folge|episode)\s+(\d{1,3})\b~iu', '~\(\s*(\d{1,2})\s*\)~u'];
    foreach (array_merge($patterns, $season ? ['~\bS\d+\s*/?\s*E(\d+)~u'] : []) as $pattern) {
        if (preg_match($pattern, (string) $title, $m)) {
            return (int) $m[1];
        }
    }
    return null;
}

/**
 * Woran sich dieselbe Sendung erkennen laesst, die unter mehreren Titeln gefuehrt wird: ihre Woerter in fester Folge und
 * die Nummer des Teils. "Neutronensterne - Das Universum (S01/E09)" ist "Das Universum: Neutronensterne (S2020/E01)".
 */
function djs_video_title_id($title) {
    $core = djs_video_title_core(djs_video_title_words($title));
    sort($core);
    return implode(" ", $core) . "#" . djs_video_title_episode($title);
}

/**
 * Wie gut ein gefundener Titel zum gesuchten passt. $topic: Reihe, unter der die Mediathek ihn fuehrt.
 *   same   der gesuchte Titel steht vollstaendig darin, als ganzer Titel oder als Teil zwischen Trennzeichen
 *          ("Reihe - Titel", "Titel: Untertitel")
 *   whole  er ist der ganze Titel
 *   shared Anteil der gemeinsamen Woerter, 0 bis 1 (nur wenn nicht same)
 *   words  Zahl der Woerter, auf denen das Urteil beruht
 */
function djs_video_title_match($wanted, $topic, $title) {
    $want  = djs_video_title_words($wanted);
    $core  = djs_video_title_core($want);
    $none  = ["same" => false, "whole" => false, "shared" => 0.0, "words" => 0];
    if (!$want) {
        return $none;
    }
    $parts = preg_split('~\s+[-–—|·•]+\s+|:\s+|(?<=[!?])\s+~u', djs_video_title_plain($title)) ?: [];
    $parts = array_values(array_filter(array_merge([(string) $topic], $parts), static fn(string $part): bool => trim($part) !== ""));
    $best  = $none;
    $count = count($parts);
    for ($from = 0; $from < $count; $from++) {
        for ($to = $from; $to < $count; $to++) {
            // Die Reihe allein sagt nicht, welche Folge es ist
            if ($to === 0 && (string) $topic !== "") {
                continue;
            }
            $words = djs_video_title_words(implode(" ", array_slice($parts, $from, $to - $from + 1)));
            if ($words === $want) {
                return ["same" => true, "whole" => $to === $count - 1 && $from <= 1, "shared" => 1.0, "words" => count($core)];
            }
            $other  = djs_video_title_core($words);
            $common = count(array_intersect($core, $other));
            $share  = $common / max(1, count($core), count($other));
            if ($share > $best["shared"]) {
                $best = ["shared" => $share, "words" => $common] + $best;
            }
        }
    }
    return $best;
}

/**
 * Was ein Fund taugt: "sure" (dasselbe Video), "maybe" (sollte jemand ansehen) oder "" (etwas anderes).
 * $gone: titles (Titel des Beitrags, dann der des Anbieters, wenn bekannt), seconds (0 = unbekannt), part (das wievielte
 * Video des Beitrags) und parts (wie viele es sind). $hit: topic, title, seconds (0 = unbekannt). $series: die Titel, die
 * mehrere verschiedene Funde tragen - sie sind wohl der Name einer Reihe.
 */
function djs_video_find_level(array $gone, array $hit, array $series = []) {
    // Fassungen und Beigaben, nach denen niemand gesucht hat
    $extra = '~audiodeskription|h(?:ö|oe)rfassung|geb(?:ä|ae)rdensprache|\bDGS\b|trailer|teaser|making[- ]of|vorschau|originalversion|\bOV\b|leichte sprache|\(engl~iu';
    if (preg_match($extra, $hit["title"]) && !preg_match($extra, implode(" ", $gone["titles"]))) {
        return "";
    }
    $length = (int) $hit["seconds"];
    $known  = (int) $gone["seconds"];
    if ($length && $length < ($known ? min(DJS_VIDEO_FIND_SECONDS, 0.6 * $known) : DJS_VIDEO_FIND_SECONDS)) {
        return "";
    }
    // Eine andere Fassung ist etwas kuerzer oder laenger; doppelt so lang ist ein anderes Video
    $fits  = $known && $length && abs($length - $known) <= max(60, 0.03 * $known);
    $far   = $known && $length && ($length < 0.6 * $known || $length > 1.6 * $known);
    $part  = djs_video_title_episode($hit["title"]);
    $level = "";
    foreach ($gone["titles"] as $n => $title) {
        $match = djs_video_title_match($title, $hit["topic"], $hit["title"]);
        // Der Titel des Beitrags gilt fuer alle seine Teile: Welcher es ist, sagt die Stelle im Text
        $whole = !$n && $gone["parts"] > 1;
        $right = djs_video_title_episode($title) ?? ($whole ? $gone["part"] : null);
        if ($part !== null && $right !== null && $part !== $right) {
            continue;
        }
        if (!$match["same"]) {
            $level = $level ?: ($match["shared"] >= 0.6 && $match["words"] >= 3 && !$far ? "maybe" : "");
            continue;
        }
        if ($part !== null && $part === $right) {
            $sure = $match["words"] > 1;
        } else {
            $sure = !$whole && !in_array($title, $series, true) && ($fits || ($match["words"] > 2 && (!$length || $length >= DJS_VIDEO_FIND_LONG)));
        }
        if ($sure && !$far) {
            return "sure";
        }
        // Ein einzelnes kurzes Wort ("Der Anfang") steht in vielen Titeln
        if ($match["words"] > 1 || $match["whole"] || strlen(implode("", djs_video_title_words($title))) >= 10) {
            $level = "maybe";
        }
    }
    return $level;
}

/**
 * Die Funde, die infrage kommen, der beste zuerst, jeder mit "sure". $hits wie bei
 * djs_video_find_level(), dazu url und time (Unix-Zeit der Ausstrahlung).
 */
function djs_video_rank_finds(array $gone, array $hits) {
    // Verschiedene Sendungen, die alle einen gesuchten Titel tragen: Er ist der einer Reihe
    $names = [];
    foreach ($hits as $hit) {
        foreach ($gone["titles"] as $title) {
            if (djs_video_title_match($title, $hit["topic"], $hit["title"])["same"]) {
                $names[$title][djs_video_title_id($hit["title"])] = true;
            }
        }
    }
    $series = array_map("strval", array_keys(array_filter($names, static fn(array $ids): bool => count($ids) > 1)));
    $out    = [];
    foreach ($hits as $hit) {
        $level = djs_video_find_level($gone, $hit, $series);
        if ($level !== "") {
            $share = max(array_map(static fn($title): float => djs_video_title_match($title, $hit["topic"], $hit["title"])["shared"], $gone["titles"]));
            $out[] = $hit + ["sure" => $level === "sure", "rank" => [$level !== "sure", -$share, djs_video_title_episode($hit["title"], true) ?? 0, stripos($hit["title"], "untertitel") !== false, -(int) $hit["time"]]];
        }
    }
    usort($out, static fn(array $a, array $b): int => $a["rank"] <=> $b["rank"]);
    return array_map(static fn(array $hit): array => array_diff_key($hit, ["rank" => 1]), $out);
}

/* -------------------------------------------------------------------------
 *  Quellen
 * ---------------------------------------------------------------------- */

/** Antwort einer Quelle als Feld; null, wenn sie gerade nicht antwortet. $code nimmt den HTTP-Status auf. */
function djs_video_find_request($url, array $args = [], &$code = 0) {
    $response = wp_safe_remote_request($url, $args + [
        "timeout"     => 10,
        "redirection" => 2,
        // ohne die Adresse dieser Website, die WordPress sonst mitschickt
        "user-agent"  => "Mozilla/5.0 (compatible; availability-check)",
    ]);
    $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
    $data = is_wp_error($response) ? null : json_decode((string) wp_remote_retrieve_body($response), true);
    return $code === 200 && is_array($data) ? $data : null;
}

/** Was in den Suchfeldern steht: der Titel ohne Satzzeichen. */
function djs_video_search_words($title) {
    preg_match_all('~[\p{L}\p{N}]+(?:[-\'’][\p{L}\p{N}]+)*~u', djs_video_title_plain($title), $m);
    return implode(" ", $m[0]);
}

/** Sendungen im Verzeichnis der Mediatheken, neueste zuerst; null ohne Antwort. */
function djs_video_search_mediathek($words) {
    $data = djs_video_find_request("https://mediathekviewweb.de/api/query", [
        "method"  => "POST",
        "headers" => ["Content-Type" => "text/plain"],
        "body"    => wp_json_encode(["queries" => [["fields" => ["title", "topic"], "query" => $words]], "sortBy" => "timestamp", "sortOrder" => "desc", "future" => false, "offset" => 0, "size" => 20]),
    ]);
    if (!isset($data["result"]["results"]) || !is_array($data["result"]["results"])) {
        return null;
    }
    $hits = [];
    foreach ($data["result"]["results"] as $row) {
        $hits[] = [
            "url"     => (string) ($row["url_website"] ?? ""),
            "topic"   => (string) ($row["topic"] ?? ""),
            "title"   => (string) ($row["title"] ?? ""),
            "seconds" => (int) ($row["duration"] ?? 0),
            "time"    => (int) ($row["timestamp"] ?? 0),
        ];
    }
    return $hits;
}

/** Schluessel fuer die YouTube Data API: wp-config.php (DJS_YOUTUBE_API_KEY) oder die Seite "Videos pruefen". */
function djs_video_youtube_key() {
    return defined("DJS_YOUTUBE_API_KEY") ? (string) DJS_YOUTUBE_API_KEY : (string) get_site_option(DJS_VIDEO_YOUTUBE_KEY, "");
}

/** YouTube-Kanaele, von denen auf dieser Website ein Video laeuft: [Kennung => Name]. */
function djs_video_youtube_channels() {
    global $wpdb;
    $channels = [];
    $rows     = (array) $wpdb->get_col("SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_djs_video_facts' AND meta_value LIKE '%\"channel\":\"UC%'");
    foreach ($rows as $row) {
        $facts = json_decode((string) $row, true);
        foreach (is_array($facts) ? djs_video_parts($facts) : [] as $video) {
            if (($video["channel"] ?? "") !== "" && $video["state"] === "ok") {
                $channels[$video["channel"]] = (string) $video["source"];
            }
        }
    }
    return (array) apply_filters("djs_video_youtube_channels", $channels);
}

/**
 * Videos der bekannten Kanaele bei YouTube; [] ohne Schluessel, null ohne Antwort oder wenn die Abfragen des Tages
 * aufgebraucht sind (eine Suche kostet 100 von 10.000 Einheiten am Tag).
 */
function djs_video_search_youtube($words, array $channels) {
    $key = djs_video_youtube_key();
    if ($key === "" || !$channels) {
        return [];
    }
    if (get_site_transient("djs_video_youtube_pause")) {
        return null;
    }
    // Der Schluessel steht im Kopf der Anfrage, nicht in ihrer Adresse - die landet in Protokollen
    $ask  = static function ($what, array $query) use ($key) {
        $data = djs_video_find_request("https://www.googleapis.com/youtube/v3/" . $what . "?" . http_build_query($query), ["headers" => ["X-Goog-Api-Key" => $key]], $code);
        if ($data === null && $code >= 400) {
            // 403 und 429: aufgebraucht oder nicht erlaubt; 400: der Schluessel stimmt nicht
            set_site_transient("djs_video_youtube_pause", $code, 6 * HOUR_IN_SECONDS);
        }
        return $data;
    };
    $data = $ask("search", ["part" => "snippet", "type" => "video", "videoEmbeddable" => "true", "maxResults" => 25, "relevanceLanguage" => substr(get_locale(), 0, 2), "q" => $words]);
    if ($data === null) {
        return null;
    }
    $hits = [];
    foreach ((array) ($data["items"] ?? []) as $item) {
        $id = (string) ($item["id"]["videoId"] ?? "");
        if ($id !== "" && isset($channels[$item["snippet"]["channelId"] ?? ""])) {
            $hits[$id] = [
                "url"     => djs_video_link("youtube", $id),
                "topic"   => "",
                "title"   => html_entity_decode((string) $item["snippet"]["title"], ENT_QUOTES | ENT_HTML5, "UTF-8"),
                "seconds" => 0,
                "time"    => (int) strtotime((string) ($item["snippet"]["publishedAt"] ?? "")),
            ];
        }
    }
    // Die Laufzeiten nennt erst die zweite Abfrage (eine Einheit)
    $data = $hits ? $ask("videos", ["part" => "contentDetails", "id" => implode(",", array_keys($hits))]) : ["items" => []];
    foreach ((array) ($data["items"] ?? []) as $item) {
        if (isset($hits[$item["id"] ?? ""])) {
            $hits[$item["id"]]["seconds"] = djs_video_iso_seconds($item["contentDetails"]["duration"] ?? "");
        }
    }
    return array_values($hits);
}

/* -------------------------------------------------------------------------
 *  Suchen und merken
 * ---------------------------------------------------------------------- */

/**
 * Sucht eine neue Adresse fuer ein Video. $gone wie bei djs_video_find_level(); $skip: Videos ("anbieter:kennung"), die
 * nicht infrage kommen; $later: Der Fund muss laenger abrufbar sein als bis zu diesem Tag. Liefert hoechstens
 * DJS_VIDEO_FIND_MAX Funde (url, key, title, source, seconds, until, sure, locked), alle beim Anbieter geprueft - oder
 * null, wenn das Verzeichnis nicht antwortet. $open wird true, wenn YouTube noch zu fragen ist.
 */
function djs_video_search(array $gone, array $skip, array $channels, $later = "", &$open = false) {
    $words = djs_video_search_words($gone["titles"][0]);
    if (!djs_video_title_core(djs_video_title_words($gone["titles"][0]))) {
        return [];
    }
    $finds = djs_video_search_mediathek($words);
    if ($finds === null) {
        return null;
    }
    $finds = djs_video_check_finds($gone, $finds, $skip, $later);
    if (!$finds || !$finds[0]["sure"]) {
        $more = djs_video_search_youtube($words, $channels);
        $open = $more === null;
        $more = $more ? djs_video_check_finds($gone, $more, array_merge($skip, array_column($finds, "key")), $later) : [];
        // Ein sicherer Fund steht vorn, sonst die Mediatheken der Sender
        $finds = $more && $more[0]["sure"] ? array_merge($more, $finds) : array_merge($finds, $more);
    }
    return array_slice($finds, 0, DJS_VIDEO_FIND_MAX);
}

/**
 * Aus den Treffern einer Quelle die Funde, die es wirklich noch gibt: Das Verzeichnis fuehrt vieles weiter, was laengst weg
 * ist. Laesst der Anbieter ein Video nicht einbetten (locked), ist es nur ein Vorschlag - auf der Seite steht dann ein
 * Verweis zu ihm.
 */
function djs_video_check_finds(array $gone, array $hits, array $skip, $later) {
    $finds = [];
    $seen  = [];
    $lang  = substr(get_locale(), 0, 2);
    foreach (djs_video_rank_finds($gone, $hits) as $hit) {
        $video = djs_video_address($hit["url"]);
        $key   = $video ? $video["provider"] . ":" . $video["id"] : "";
        // ARTE fuehrt jede Sendung in mehreren Sprachen; dieselbe Sendung steht oft bei zwei Sendern
        $name  = djs_video_title_id($hit["title"]);
        if (!$video || in_array($key, $skip, true) || isset($seen[$name]) || isset($seen[$key]) || ($video["provider"] === "arte" && !str_starts_with($video["id"], $lang . "/"))) {
            continue;
        }
        $facts = djs_video_facts($video["provider"], $video["id"]);
        $seen[$key] = true;
        // Die Laufzeit, die der Anbieter nennt, kann das Urteil noch aendern; war der Titel der einer Reihe, bleibt er es
        $level = !in_array($facts["state"], ["ok", "locked"], true) ? "" : djs_video_find_level($gone, ["seconds" => $facts["seconds"] ?: $hit["seconds"]] + $hit, $hit["sure"] ? [] : $gone["titles"]);
        if ($level === "" || ($later !== "" && $facts["until"] !== "" && $facts["until"] <= $later)) {
            continue;
        }
        $seen[$name] = true;
        $finds[] = [
            "url"     => $video["link"] ?? djs_video_link($video["provider"], $video["id"]),
            "key"     => $key,
            "title"   => $hit["title"],
            "source"  => $facts["source"] !== "" && $facts["source"] !== $video["name"] ? $facts["source"] . " (" . $video["name"] . ")" : $video["name"],
            "seconds" => $facts["seconds"] ?: $hit["seconds"],
            "until"   => $facts["until"],
            "sure"    => $hit["sure"] && $level === "sure" && $facts["state"] === "ok",
            "locked"  => $facts["state"] === "locked",
        ];
        if (count($finds) === DJS_VIDEO_FIND_MAX) {
            break;
        }
    }
    // Faellt der sichere Fund weg, weil es ihn nicht mehr gibt, bleibt keiner; sonst steht er vorn, ein Verweis hinten
    usort($finds, static fn(array $a, array $b): int => [$b["sure"], $a["locked"]] <=> [$a["sure"], $b["locked"]]);
    return $finds;
}

/** Videos eines Beitrags, fuer die eine neue Adresse gesucht wird: ["key" => ..., "until" => Frist, solange es laeuft]. */
function djs_video_wanted(WP_Post $post) {
    $parts = djs_video_parts(djs_video_post_facts($post->ID));
    // Beim Aufruf der Seite bemerkt, aber noch nicht geprueft: Dann stehen am Beitrag erst die fehlenden Videos
    $gone  = array_column(array_filter(djs_video_issues($post->ID), static fn(array $issue): bool => $issue["state"] === "gone"), "id");
    $last  = (string) wp_date("Y-m-d", time() + DJS_VIDEO_ENDING_DAYS * DAY_IN_SECONDS);
    $out   = [];
    foreach (djs_video_find($post->post_content) as $n => $video) {
        $key   = $video["provider"] . ":" . $video["id"];
        $facts = djs_video_part_of($parts, $video) ?? [];
        $until = (string) ($facts["until"] ?? "");
        if ($video["provider"] === "" || isset($out[$key])) {
            continue;
        }
        if (($facts["state"] ?? "") === "gone" || (!$facts && in_array($video["id"], $gone, true))) {
            $out[$key] = ["until" => ""];
        } elseif ($until !== "" && $until <= $last) {
            $out[$key] = ["until" => $until];
        } else {
            continue;
        }
        $out[$key] += ["key" => $key, "part" => $n + 1, "title" => (string) ($facts["title"] ?? ""), "seconds" => (int) ($facts["seconds"] ?? 0)];
    }
    return $out;
}

/** Sucht fuer einen Beitrag und merkt sich die Funde; false, wenn das Verzeichnis nicht antwortet. */
function djs_video_find_new($post_id, array $channels) {
    $post   = get_post($post_id);
    $wanted = $post ? djs_video_wanted($post) : [];
    if (!$wanted) {
        djs_video_store_finds($post_id, []);
        update_post_meta($post_id, "_djs_video_searched", time());
        return true;
    }
    $videos  = array_values(array_filter(djs_video_find($post->post_content), static fn(array $video): bool => $video["provider"] !== ""));
    $inside  = array_map(static fn(array $video): string => $video["provider"] . ":" . $video["id"], $videos);
    $refused = array_filter(explode("\n", (string) get_post_meta($post_id, "_djs_video_refused", true)));
    $finds   = [];
    $again   = false;
    foreach ($wanted as $key => $video) {
        // Ohne Titel vom Anbieter bleibt der des Beitrags; mit ihm sind auch Teile zu unterscheiden
        $titles = array_values(array_unique(array_filter([$post->post_title, $video["title"]])));
        $gone   = ["titles" => $titles, "seconds" => $video["seconds"], "part" => $video["part"], "parts" => count($videos)];
        $taken  = array_merge(...array_values(array_map(static fn(array $list): array => array_column(array_filter($list, static fn(array $find): bool => $find["sure"]), "key"), $finds ?: [[]])));
        $open   = false;
        $found  = $titles ? djs_video_search($gone, array_merge($inside, $refused, $taken), $channels, $video["until"], $open) : [];
        if ($found === null) {
            return false;
        }
        $again = $again || $open;
        if ($found) {
            $finds[$key] = $found;
        }
    }
    djs_video_store_finds($post_id, $finds);
    // Bei YouTube noch nicht nachgesehen: morgen wieder
    update_post_meta($post_id, "_djs_video_searched", time() - ($again ? DJS_VIDEO_FIND_AGE - DAY_IN_SECONDS : 0));
    return true;
}

/** Die Funde eines Beitrags: ["anbieter:kennung" => [Fund, ...]] */
function djs_video_post_finds($post_id) {
    $finds = json_decode((string) get_post_meta($post_id, "_djs_video_finds", true), true);
    return is_array($finds) ? $finds : [];
}

/** Legt die Funde am Beitrag ab; [] loescht sie. */
function djs_video_store_finds($post_id, array $finds) {
    if (!$finds) {
        delete_post_meta($post_id, "_djs_video_finds");
        delete_post_meta($post_id, "_djs_video_found");
        return;
    }
    update_post_meta($post_id, "_djs_video_finds", wp_slash(wp_json_encode($finds, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    update_post_meta($post_id, "_djs_video_found", array_filter($finds, static fn(array $list): bool => $list[0]["sure"]) ? 2 : 1);
}

/** Lehnt die Funde zu einem Video ab: Sie werden nicht wieder vorgeschlagen. */
function djs_video_refuse_finds($post_id, $key) {
    $finds   = djs_video_post_finds($post_id);
    $refused = array_filter(explode("\n", (string) get_post_meta($post_id, "_djs_video_refused", true)));
    if (empty($finds[$key])) {
        return;
    }
    update_post_meta($post_id, "_djs_video_refused", implode("\n", array_unique(array_merge($refused, array_column($finds[$key], "key")))));
    unset($finds[$key]);
    djs_video_store_finds($post_id, $finds);
}

// Nach jeder Pruefung: Was wieder da oder ersetzt ist, braucht keine neue Adresse mehr
add_action("djs_video_post_checked", static function ($post_id) {
    $finds = djs_video_post_finds($post_id);
    $post  = $finds || get_post_meta($post_id, "_djs_video_searched", true) ? get_post($post_id) : null;
    if (!$post) {
        return;
    }
    $wanted = djs_video_wanted($post);
    if (!$wanted) {
        delete_post_meta($post_id, "_djs_video_searched");
    }
    $left = array_intersect_key($finds, $wanted);
    if ($left !== $finds) {
        djs_video_store_finds($post_id, $left);
    }
});

/* -------------------------------------------------------------------------
 *  Im Hintergrund
 * ---------------------------------------------------------------------- */

/** Beitraege, fuer die als naechstes zu suchen ist: zuerst die, fuer die noch nie gesucht wurde. */
function djs_video_find_due_ids($limit) {
    global $wpdb;
    $types = djs_video_post_types();
    if (!$types || !apply_filters("djs_video_find_enabled", true)) {
        return [];
    }
    $sql = "SELECT p.ID FROM {$wpdb->posts} p"
        . " LEFT JOIN {$wpdb->postmeta} i ON i.post_id = p.ID AND i.meta_key = '_djs_video_issue' AND i.meta_value LIKE '%%gone|%%'"
        . " LEFT JOIN {$wpdb->postmeta} u ON u.post_id = p.ID AND u.meta_key = '_djs_video_until' AND u.meta_value BETWEEN %s AND %s"
        . " LEFT JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_djs_video_searched'"
        . " WHERE p.post_status = 'publish' AND p.post_type IN (" . implode(",", array_fill(0, count($types), "%s")) . ")"
        . " AND (i.meta_id IS NOT NULL OR u.meta_id IS NOT NULL)"
        . " AND (s.meta_value IS NULL OR CAST(s.meta_value AS UNSIGNED) < %d)"
        . " ORDER BY s.meta_value IS NOT NULL, CAST(s.meta_value AS UNSIGNED), p.ID DESC LIMIT %d";
    $args = [wp_date("Y-m-d"), wp_date("Y-m-d", time() + DJS_VIDEO_ENDING_DAYS * DAY_IN_SECONDS), ...$types, time() - DJS_VIDEO_FIND_AGE, (int) $limit];
    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    return array_map("intval", $wpdb->get_col($wpdb->prepare($sql, $args)));
}

/** Ein Durchlauf der Suche; der naechste folgt nach wenigen Minuten, bis fuer alle Beitraege gesucht ist. */
function djs_video_find_cron() {
    if (!apply_filters("djs_video_check_enabled", true) || get_site_transient("djs_video_find_pause")) {
        return;
    }
    $end      = time() + 50;
    $ids      = djs_video_find_due_ids(DJS_VIDEO_FIND_STEP);
    $channels = $ids && djs_video_youtube_key() !== "" ? djs_video_youtube_channels() : [];
    foreach ($ids as $post_id) {
        if (!djs_video_find_new($post_id, $channels)) {
            // Das Verzeichnis antwortet nicht: spaeter wieder, statt alle fuenf Minuten zu fragen
            set_site_transient("djs_video_find_pause", 1, 6 * HOUR_IN_SECONDS);
            return;
        }
        if (time() > $end) {
            break;
        }
    }
    djs_video_find_next();
}
add_action("djs_video_find_cron", "djs_video_find_cron");
add_action("djs_video_find_next", "djs_video_find_cron");

/** Sucht gleich noch einmal, wo kein sicherer Fund steht (nach dem Eintragen des Schluessels fuer YouTube). */
function djs_video_search_again() {
    global $wpdb;
    $ids = $wpdb->get_col("SELECT s.post_id FROM {$wpdb->postmeta} s LEFT JOIN {$wpdb->postmeta} f ON f.post_id = s.post_id AND f.meta_key = '_djs_video_found'"
        . " WHERE s.meta_key = '_djs_video_searched' AND (f.meta_value IS NULL OR f.meta_value < 2)");
    foreach ($ids as $post_id) {
        delete_post_meta((int) $post_id, "_djs_video_searched");
    }
    djs_video_find_next();
}

/** Meldet den naechsten Durchlauf an, solange Beitraege offen sind. */
function djs_video_find_next() {
    if (!wp_next_scheduled("djs_video_find_next") && djs_video_find_due_ids(1)) {
        wp_schedule_single_event(time() + DJS_VIDEO_CATCH_UP, "djs_video_find_next");
    }
}

add_action("init", static function () {
    if (!wp_next_scheduled("djs_video_find_cron")) {
        wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, "twicedaily", "djs_video_find_cron");
    }
});
