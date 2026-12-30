<?php
/*
 * Created on   : Sat Dec 19 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : video-facts.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Angaben zu eingebetteten Videos: Laufzeit, Kanal oder Reihe, Veroeffentlichung und - bei ZDF, 3sat,
// ARTE und ARD - der Tag, bis zu dem das Video abrufbar ist. Wie die Pruefung (video.php) vom Server aus,
// ohne Daten der Besucher und ohne Zugangsschluessel:
//   ZDF      Seite des Videos, strukturierte Daten (JSON-LD: VideoObject, BreadcrumbList)
//   3sat     Seite des Videos, Angaben des Players (data-zdfplayer-video-infos)
//   YouTube  Seite des Videos, Angaben des Players (videoDetails)
//   ARTE     Angaben des Players (api.arte.tv)
//   ARD      Angaben der Mediathek (api.ardmediathek.de)
//   Facebook nichts, automatische Abfragen sind dort untersagt: Die Laufzeit steht im Kurzbefehl, [facebook minutes="48"],
//            ebenso, dass das Einbetten gesperrt ist (locked="1")
//
// Abgefragt wird nie beim Aufruf einer Seite, sondern im Hintergrund (djs_video_check_cron), beim
// Durchlauf in der Verwaltung und nach dem Speichern. Das Ergebnis steht am Beitrag:
//   _djs_video_facts    Angaben zum ersten Video des Beitrags, bei mehreren zu jedem (JSON, siehe djs_video_facts
//                       und djs_video_post_facts)
//   _djs_video_until    letzter Tag, Y-m-d, des Videos, das zuerst verschwindet (fuer die Liste "Laeuft bald ab")
//   _djs_video_checked  Zeitpunkt der letzten Pruefung
// Dieselben Angaben liegen netzwerkweit im Zwischenspeicher - ein Video, das auf zwei Seiten steht, wird
// einmal abgefragt.

// So viele Beitraege prueft ein Durchlauf im Hintergrund (zweimal am Tag)
const DJS_VIDEO_CRON_STEP = 25;
// Ist danach noch etwas offen, folgt der naechste Durchlauf nach so vielen Sekunden
const DJS_VIDEO_CATCH_UP = 5 * MINUTE_IN_SECONDS;
// So alt duerfen die Angaben eines Beitrags werden, bis der Hintergrund sie erneuert
const DJS_VIDEO_FACTS_AGE = 14 * DAY_IN_SECONDS;
// Fehlt eine Laufzeit noch, weil der Anbieter nicht antwortete oder sie nicht herausgab, versucht es der Hintergrund frueher
const DJS_VIDEO_RETRY_AGE = 2 * DAY_IN_SECONDS;
// Aufbau der Angaben am Beitrag. Hoeher: Was aelter ist, prueft der Hintergrund einmal neu (djs_video_upgrade_facts)
const DJS_VIDEO_FACTS_VERSION = 3;

/* -------------------------------------------------------------------------
 *  Videos im Inhalt finden
 * ---------------------------------------------------------------------- */

/**
 * Anbieter und Kennung zu einer Adresse - der des Players (djs_video_source) oder der Seite des Videos. null, wenn
 * die Adresse kein Video eines bekannten Anbieters ist.
 */
function djs_video_address($url) {
    $url = trim(html_entity_decode((string) $url, ENT_QUOTES, "UTF-8"));
    $video = djs_video_source($url);
    if ($video !== null) {
        return $video;
    }
    if (!preg_match('~^https?://(?:www\.|m\.|music\.)?([a-z0-9.-]+)(/[^\s]*)?$~i', $url, $m)) {
        return null;
    }
    $host = strtolower($m[1]);
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    if (in_array($host, ["youtube.com", "youtube-nocookie.com", "youtu.be"], true)) {
        wp_parse_str((string) wp_parse_url($url, PHP_URL_QUERY), $query);
        $id = $host === "youtu.be" ? ltrim($path, "/") : (string) ($query["v"] ?? "");
        if ($id === "" && preg_match('~^/(?:shorts|live|v)/([^/]+)~', $path, $p)) {
            $id = $p[1];
        }
        return preg_match('~^[A-Za-z0-9_-]{6,20}$~', $id) ? ["provider" => "youtube", "name" => "YouTube", "id" => $id] : null;
    }
    // Sendungsseiten von ZDF und 3sat enden auf einer Nummer (-100); alles andere sind Uebersichten
    if ($host === "zdf.de" || $host === "3sat.de") {
        $id = preg_match('~-\d{2,4}(?:\.html)?/?$~', $path) ? zdf_media_parse($url) : null;
        return $id === null ? null : ["provider" => $host === "3sat.de" ? "3sat" : "zdf", "name" => $host === "3sat.de" ? "3sat" : "ZDF", "id" => $id];
    }
    if ($host === "arte.tv") {
        $arte = arte_media_parse($url);
        return $arte === null ? null : ["provider" => "arte", "name" => "ARTE", "id" => $arte["lang"] . "/" . $arte["id"]];
    }
    if ($host === "ardmediathek.de") {
        $id = str_starts_with($path, "/video/") ? ard_media_parse($url) : null;
        return $id === null ? null : ["provider" => "ard", "name" => "ARD", "id" => $id, "link" => "https://www.ardmediathek.de/video/" . $id];
    }
    if (str_ends_with("." . $host, ".facebook.com")) {
        $id = facebook_media_parse($url);
        return $id === null ? null : ["provider" => "facebook", "name" => "Facebook", "id" => $id];
    }
    return null;
}

/** Adresse eines Videos beim Anbieter. */
function djs_video_link($provider, $id) {
    return match ($provider) {
        "zdf"     => "https://www.zdf.de/" . rawurlencode($id),
        "3sat"    => "https://www.3sat.de/" . rawurlencode($id) . ".html",
        "youtube" => "https://www.youtube.com/watch?v=" . rawurlencode($id),
        "arte"    => "https://www.arte.tv/" . str_replace("/", "/videos/", $id) . "/",
        "ard"     => "https://www.ardmediathek.de/video/" . rawurlencode($id),
        "facebook" => "https://www.facebook.com/watch/?v=" . rawurlencode($id),
        default   => "",
    };
}

/** Videos, deren Anbieter hier nicht geprueft wird: nur Name und Adresse. */
function djs_video_other($url) {
    $hosts = ["vimeo.com" => "Vimeo", "player.vimeo.com" => "Vimeo", "dailymotion.com" => "Dailymotion", "dai.ly" => "Dailymotion"];
    $url   = trim(html_entity_decode((string) $url, ENT_QUOTES, "UTF-8"));
    $host  = preg_replace('~^www\.~', "", strtolower((string) wp_parse_url($url, PHP_URL_HOST)));
    if (isset($hosts[$host])) {
        return ["provider" => "", "name" => $hosts[$host], "id" => "", "link" => $url];
    }
    if (in_array($host, ["facebook.com", "fb.watch"], true) && ($host === "fb.watch" || preg_match('~/(?:videos?|watch|reel)\b|video\.php~', $url))) {
        return ["provider" => "", "name" => "Facebook", "id" => "", "link" => $url];
    }
    return null;
}

/**
 * Die Videos im gespeicherten Inhalt, in der Reihenfolge des Textes - ohne ihn auszugeben und ohne eine Adresse
 * abzurufen. Erkannt werden Einbettungsbloecke, Kurzbefehle ([zdf], [3sat], [arte], [ard], [youtube], [facebook], [embed],
 * [iframe]), iframes und Adressen, die allein in einer Zeile stehen.
 *
 * Je Video: provider, name, id, link (Seite beim Anbieter), at und length (Stelle der ganzen Einbettung im Text),
 * caption (ihre Bildunterschrift). Anbieter, die hier nicht geprueft werden, haben provider und id "". Bei Facebook dazu
 * aus dem Kurzbefehl seconds (Laufzeit, 0 ohne Angabe) und locked (Facebook laesst das Video nicht einbetten).
 */
function djs_video_find($content) {
    $content = (string) $content;
    $found   = [];
    $add     = static function (array $match, $url, $caption = "", $minutes = 0, $locked = false) use (&$found) {
        $video = djs_video_address($url) ?? djs_video_other($url);
        if ($video !== null) {
            $video += ["link" => djs_video_link($video["provider"], $video["id"])];
            if ($video["provider"] === "facebook") {
                $video["seconds"] = min(DAY_IN_SECONDS, max(0, (int) $minutes) * MINUTE_IN_SECONDS);
                $video["locked"]  = wp_validate_boolean($locked);
            }
            $found[] = $video + ["at" => $match[1], "length" => strlen($match[0]), "caption" => trim((string) $caption)];
        }
    };

    // Einbettungsblock: die Adresse steht in seinen Angaben, die Bildunterschrift in <figcaption>
    preg_match_all('~<!-- wp:(?:core-)?embed(?:/[a-z0-9-]+)?\s+(\{.*?\})\s+-->(.*?)<!-- /wp:(?:core-)?embed(?:/[a-z0-9-]+)? -->~s', $content, $blocks, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($blocks as $m) {
        $data = json_decode($m[1][0], true);
        $add($m[0], is_array($data) ? (string) ($data["url"] ?? "") : "", preg_match('~<figcaption[^>]*>(.*?)</figcaption>~s', $m[2][0], $c) ? $c[1] : "");
    }
    // Kurzbefehle, allein in ihrem Block oder im Text
    $tag = '\[(zdf|3sat|arte|ard|youtube|facebook|embed|iframe)\b([^\]]*)\](?:((?:(?!\[/?\2\b).)*)\[/\2\])?';
    foreach (['~(<!-- wp:shortcode -->\s*)' . $tag . '\s*<!-- /wp:shortcode -->~s', '~()' . $tag . '~s'] as $pattern) {
        preg_match_all($pattern, $content, $codes, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($codes as $m) {
            $name = $m[2][0];
            $atts = (array) shortcode_parse_atts($m[3][0]);
            $text = (string) ($m[4][0] ?? "");
            if ($name === "embed") {
                $add($m[0], trim($text));
                continue;
            }
            $value = (string) ($atts["url"] ?? $atts["media_id"] ?? $atts["src"] ?? $atts[0] ?? "");
            // Eine Kennung allein gehoert zum Anbieter des Kurzbefehls
            if ($value !== "" && !preg_match('~^https?://~i', ltrim($value, "="))) {
                $value = match ($name) {
                    "zdf", "3sat" => "https://www." . $name . ".de/video/" . $value . ".html",
                    "arte"        => "https://www.arte.tv/" . ($atts["lang"] ?? "de") . "/videos/" . $value . "/",
                    "ard"         => "https://www.ardmediathek.de/video/" . $value,
                    "youtube"     => "https://www.youtube.com/watch?v=" . $value,
                    "facebook"    => "https://www.facebook.com/watch/?v=" . $value,
                    default       => "",
                };
            }
            $add($m[0], ltrim($value, "="), $text, $atts["minutes"] ?? 0, $atts["locked"] ?? false);
        }
    }
    preg_match_all('~<iframe\b[^>]*?\s(?:data-)?src\s*=\s*(["\'])(.*?)\1[^>]*>.*?</iframe>~is', $content, $frames, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($frames as $m) {
        $add($m[0], $m[2][0]);
    }
    // Eine Adresse allein in ihrer Zeile oder ihrem Absatz wird von WordPress eingebettet
    preg_match_all('~^[ \t]*(?:<p(?:\s[^>]*)?>\s*)?(https?://[^\s<>"]+)(?:\s*</p>)?[ \t]*$~im', str_replace("\r", " ", $content), $lines, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($lines as $m) {
        $add($m[0], $m[1][0]);
    }

    // Ein Block umschliesst Adresse oder iframe: der aeussere Fund gilt
    usort($found, static fn(array $a, array $b): int => [$a["at"], -$a["length"]] <=> [$b["at"], -$b["length"]]);
    $out = [];
    $end = -1;
    foreach ($found as $video) {
        if ($video["at"] >= $end) {
            $out[] = $video;
            $end   = $video["at"] + $video["length"];
        }
    }
    return $out;
}

/**
 * Ersetzt ein Video im Inhalt durch ein anderes; die Bildunterschrift bleibt. $url: Adresse des neuen Videos
 * bei einem bekannten Anbieter. Was Facebook nicht verraet: $minutes, seine Laufzeit, und $locked, ob das Einbetten gesperrt
 * ist. Liefert den neuen Inhalt - oder null, wenn das alte Video nicht darin steht oder die Adresse keins ist.
 */
function djs_video_replace($content, $provider, $id, $url, $minutes = 0, $locked = false) {
    $new   = djs_video_address($url);
    $hits  = array_filter(djs_video_find($content), static fn(array $video): bool => $video["provider"] === $provider && $video["id"] === $id);
    if ($new === null || !$hits || $provider === "") {
        return null;
    }
    $link   = $new["link"] ?? djs_video_link($new["provider"], $new["id"]);
    $blocks = str_contains((string) $content, "<!-- wp:");
    // Von hinten nach vorn, damit die Stellen davor gueltig bleiben
    foreach (array_reverse($hits) as $video) {
        $caption = $video["caption"];
        // Steht die alte Einbettung in einem anderen Block (HTML, Classic), bleibt dieser Block
        $inside  = $blocks && !str_contains(substr($content, $video["at"], $video["length"]), "<!-- wp:");
        if ($inside && $new["provider"] === "youtube") {
            $markup = "[embed]" . $link . "[/embed]" . ($caption !== "" ? "<p>" . $caption . "</p>" : "");
        } elseif ($new["provider"] === "youtube") {
            $markup = $blocks
                ? '<!-- wp:embed {"url":"' . $link . '","type":"video","providerNameSlug":"youtube","responsive":true} -->' . "\n"
                    . '<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">' . "\n" . $link . "\n</div>"
                    . ($caption !== "" ? '<figcaption class="wp-element-caption">' . $caption . "</figcaption>" : "") . "</figure>\n<!-- /wp:embed -->"
                : "\n" . $link . "\n" . ($caption !== "" ? "\n" . $caption . "\n" : "");
        } else {
            $told   = $new["provider"] !== "facebook" ? "" : ((int) $minutes > 0 ? ' minutes="' . (int) $minutes . '"' : "") . ($locked ? ' locked="1"' : "");
            $code   = "[" . $new["provider"] . ' url="' . $link . '"' . $told . "]" . ($caption !== "" ? $caption . "[/" . $new["provider"] . "]" : "");
            $markup = $blocks && !$inside ? "<!-- wp:shortcode -->\n" . $code . "\n<!-- /wp:shortcode -->" : $code;
        }
        $content = substr_replace($content, $markup, $video["at"], $video["length"]);
    }
    return $content;
}

/* -------------------------------------------------------------------------
 *  Angaben des Anbieters
 * ---------------------------------------------------------------------- */

/** "PT1H32M23S" als Sekunden. */
function djs_video_iso_seconds($value) {
    return preg_match('~^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)(?:\.\d+)?S)?$~', (string) $value, $m)
        ? (int) ($m[1] ?? 0) * 86400 + (int) ($m[2] ?? 0) * 3600 + (int) ($m[3] ?? 0) * 60 + (int) ($m[4] ?? 0) : 0;
}

/** Tag einer Zeitangabe in der Zeit dieser Website (Y-m-d); leer, wenn es keine ist. */
function djs_video_day($value) {
    $value = trim((string) $value);
    $time  = $value === "" ? false : strtotime($value);
    return $time === false ? "" : (strlen($value) <= 10 ? gmdate("Y-m-d", $time) : (string) wp_date("Y-m-d", $time));
}

// Ein Satz endet nicht nach einer Tageszahl ("am 6. August"), einem Anfangsbuchstaben ("Deborah E. Lipstadt", "z. B.")
// oder einer Abkuerzung vor einem Namen
const DJS_VIDEO_SENTENCE_END = '~(?<=[.!?])(?<!\b\d\.|\b\d\d\.|\b\p{L}\.|\b(?i:Dr|Nr|St|vs|ca|Mr)\.|\b(?i:bzw|Mrs|ehem|Prof)\.)\s+(?=[\p{Lu}\p{N}"„»])~u';

/** Text ohne Auszeichnung, Adressen, Schlagworte und Aufzaehlungszeichen; ganze Saetze bis $max Zeichen. */
function djs_video_teaser($text, $max = 260) {
    $text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES | ENT_HTML5, "UTF-8");
    // Von einer Liste aus Adressen bleiben nur ihre Striche uebrig
    $text = preg_replace(['~https?://\S+|\S+@\S+|#[\p{L}\p{N}_]+|[\x{25A0}-\x{27BF}\x{1F000}-\x{1FAFF}]~u', '~\s+~u', '~(?: [-–|•*]){2,}(?= |$)~u'], ["", " ", ""], $text);
    $out  = "";
    foreach (preg_split(DJS_VIDEO_SENTENCE_END, trim((string) $text)) ?: [] as $sentence) {
        if (mb_strlen($out . " " . $sentence) > $max) {
            // Schon der erste Satz ist zu lang, aber einer (mit Abkuerzung oder Datum darin): am Wort gekuerzt
            if ($out === "" && preg_match('~[.!?]\s~u', mb_substr($sentence, 0, $max))) {
                $cut = mb_substr($sentence, 0, $max - 2);
                $out = rtrim(mb_substr($cut, 0, (int) mb_strrpos($cut, " ")), " ,;:–-(") . " …";
            }
            break;
        }
        $out = trim($out . " " . $sentence);
    }
    // Eine Ueberschrift, zu der nichts mehr folgt, ist kein Kurztext
    return mb_strlen($out) < 40 && str_ends_with($out, ":") ? "" : $out;
}

/** Alle Objekte der strukturierten Daten (JSON-LD) einer Seite, nach ihrem Typ: [typ => Objekt]. */
function djs_video_json_ld($html) {
    $out = [];
    preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', (string) $html, $m);
    foreach ($m[1] as $json) {
        $data = json_decode(trim($json), true);
        foreach (is_array($data) ? (isset($data["@graph"]) ? (array) $data["@graph"] : (array_values($data) === $data ? $data : [$data])) : [] as $item) {
            if (is_array($item) && is_string($item["@type"] ?? null)) {
                $out[$item["@type"]] ??= $item;
            }
        }
    }
    return $out;
}

/** Name der Reihe: der vorletzte Schritt der Brotkruemel, wenn er unter Start und Rubrik liegt. */
function djs_video_series($crumbs) {
    $items = is_array($crumbs) ? array_values((array) ($crumbs["itemListElement"] ?? [])) : [];
    $item  = count($items) >= 4 ? $items[count($items) - 2] : [];
    $name  = (string) ($item["name"] ?? $item["item"]["name"] ?? "");
    // "Terra X History - die Einzeldokus": die Reihe ohne den Zusatz der Mediathek
    return trim((string) preg_replace('~\s+[-–]\s+(?:die|das)\s+Einzel\w+$~ui', "", html_entity_decode($name, ENT_QUOTES | ENT_HTML5, "UTF-8")));
}

/** Seite eines ZDF-Videos. Liefert [] ohne Video. */
function djs_video_parse_zdf($html) {
    $data  = djs_video_json_ld($html);
    $video = $data["VideoObject"] ?? null;
    return !$video ? [] : [
        "seconds"   => djs_video_iso_seconds($video["duration"] ?? ""),
        "title"     => (string) ($video["name"] ?? ""),
        "source"    => djs_video_series($data["BreadcrumbList"] ?? null),
        "published" => djs_video_day($video["uploadDate"] ?? ""),
        "until"     => djs_video_day($video["expires"] ?? ""),
        "text"      => djs_video_teaser($video["description"] ?? ""),
    ];
}

/** Seite eines 3sat-Videos. Eine alte Adresse fuehrt manchmal zur Reihe - dann steht dort ein anderes Video. */
function djs_video_parse_3sat($html, $id) {
    $html = (string) $html;
    if (!preg_match('~data-zdfplayer-id=["\']' . preg_quote($id, "~") . '["\'].*?data-zdfplayer-video-infos=(["\'])(.*?)\1~s', $html, $m)) {
        return [];
    }
    $info  = json_decode(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, "UTF-8"), true);
    $text  = (string) ($info["duration"] ?? "");
    $until = preg_match('~verf(?:ü|&uuml;)gbar[^<]{0,40}?bis\s+(\d{1,2})\.(\d{1,2})\.(\d{4})~iu', $html, $d) ? sprintf("%04d-%02d-%02d", $d[3], $d[2], $d[1]) : "";
    // Die Brotkruemel enthalten Kommas zu viel und lassen sich nicht immer als JSON lesen
    $data  = djs_video_json_ld($html);
    return [
        "seconds"   => preg_match('~(\d+)\s*min~i', $text, $d) ? (int) $d[1] * 60 : 0,
        "title"     => (string) ($info["title"] ?? ""),
        "source"    => djs_video_series($data["BreadcrumbList"] ?? null),
        "published" => "",
        "until"     => $until,
        "text"      => "",
    ];
}

/**
 * Seite eines YouTube-Videos. Nur eine Antwort mit spielbarem Video zaehlt: Fragt YouTube stattdessen nach einer
 * Anmeldung, sagt die Seite nichts ueber das Video aus.
 */
function djs_video_parse_youtube($html) {
    $html = (string) $html;
    $get  = static function ($pattern) use ($html) {
        $value = preg_match($pattern, $html, $m) ? json_decode('"' . $m[1] . '"') : null;
        return is_string($value) ? $value : "";
    };
    if (!preg_match('~"playabilityStatus":\{"status":"OK"~', $html)) {
        return [];
    }
    // Eine Uebertragung hat keine Laufzeit; YouTube nennt dort die Dauer seit ihrem Beginn
    $live = (bool) preg_match('~"isLive":true|"isLiveNow":true~', $html);
    return [
        "seconds"   => !$live && preg_match('~"videoDetails":\{.*?"lengthSeconds":"(\d+)"~s', $html, $m) ? (int) $m[1] : 0,
        "title"     => $get('~"videoDetails":\{.*?"title":"((?:[^"\\\\]|\\\\.)*)"~s'),
        "source"    => $get('~"ownerChannelName":"((?:[^"\\\\]|\\\\.)*)"~'),
        "channel"   => $get('~"videoDetails":\{.*?"channelId":"(UC[A-Za-z0-9_-]{22})"~s'),
        "published" => djs_video_day($get('~"publishDate":"([^"]{10,40})"~')),
        "until"     => "",
        "text"      => djs_video_teaser($get('~"shortDescription":"((?:[^"\\\\]|\\\\.)*)"~')),
        "locked"    => (bool) preg_match('~"playableInEmbed":false~', $html),
    ];
}

/** Angaben des Players von ARTE (JSON). */
function djs_video_parse_arte($json) {
    $data = json_decode((string) $json, true)["data"]["attributes"] ?? null;
    return !is_array($data) ? [] : [
        "seconds"   => (int) ($data["metadata"]["duration"]["seconds"] ?? 0),
        "title"     => trim((string) ($data["metadata"]["title"] ?? "")),
        "source"    => "ARTE",
        "published" => djs_video_day($data["rights"]["begin"] ?? ""),
        "until"     => djs_video_day($data["rights"]["end"] ?? ""),
        "text"      => djs_video_teaser($data["metadata"]["description"] ?? ""),
    ];
}

/** Angaben der ARD-Mediathek (JSON). */
function djs_video_parse_ard($json) {
    $data = json_decode((string) $json, true)["widgets"][0] ?? null;
    return !is_array($data) ? [] : [
        "seconds"   => (int) ($data["mediaCollection"]["embedded"]["meta"]["durationSeconds"] ?? 0),
        "title"     => trim((string) ($data["title"] ?? "")),
        "source"    => trim((string) ($data["show"]["title"] ?? "")) ?: trim((string) ($data["publicationService"]["name"] ?? "")),
        "published" => djs_video_day($data["broadcastedOn"] ?? ""),
        "until"     => djs_video_day($data["availableTo"] ?? ""),
        "text"      => djs_video_teaser($data["synopsis"] ?? ""),
        "locked"    => ($data["embeddable"] ?? true) === false,
    ];
}

/** Fragt die Angaben beim Anbieter ab; [] ohne brauchbare Antwort. */
function djs_video_remote_facts($provider, $id) {
    $url = match ($provider) {
        "arte"  => "https://api.arte.tv/api/player/v2/config/" . $id,
        "ard"   => "https://api.ardmediathek.de/page-gateway/pages/ard/item/" . rawurlencode($id) . "?embedded=false&mcV6=true",
        default => djs_video_link($provider, $id),
    };
    $response = $url === "" ? null : wp_safe_remote_get($url, [
        "timeout"             => 8,
        "redirection"         => 3,
        "limit_response_size" => 3 * MB_IN_BYTES,
        // ohne die Adresse dieser Website, die WordPress sonst mitschickt
        "user-agent"          => "Mozilla/5.0 (compatible; availability-check)",
        "headers"             => ["Accept-Language" => "de"],
    ]);
    if ($response === null || is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return [];
    }
    $body = (string) wp_remote_retrieve_body($response);
    return match ($provider) {
        "zdf"     => djs_video_parse_zdf($body),
        "3sat"    => djs_video_parse_3sat($body, $id),
        "youtube" => djs_video_parse_youtube($body),
        "arte"    => djs_video_parse_arte($body),
        "ard"     => djs_video_parse_ard($body),
        default   => [],
    };
}

/**
 * Angaben zu einem Video: state ("ok", "gone", "locked", "unknown"), seconds, title, source (Kanal oder Reihe),
 * published und until (Y-m-d, leer ohne Angabe), text (Kurztext des Anbieters), bei YouTube channel (Kennung des Kanals);
 * thin, wenn es das Video gibt, der
 * Anbieter aber keine Angaben herausgab. Aus dem Zwischenspeicher oder - mit $fresh oder wenn sie dort fehlen - vom
 * Anbieter. Nur im Hintergrund und in der Verwaltung aufrufen: Die Abfrage dauert bis zu einige Sekunden.
 */
function djs_video_facts($provider, $id, $fresh = false) {
    $empty = ["seconds" => 0, "title" => "", "source" => "", "published" => "", "until" => "", "text" => ""];
    if (!djs_video_can_ask($provider)) {
        return ["state" => $provider === "" ? "unknown" : "ok"] + $empty;
    }
    $key    = "djs_vfx_" . md5($provider . ":" . $id);
    $cached = $fresh ? null : get_site_transient($key);
    if (is_array($cached)) {
        return djs_video_facts_today($cached);
    }
    $state  = djs_video_remote_state($provider, $id);
    $remote = $state === "gone" ? [] : djs_video_remote_facts($provider, $id);
    if ($state === "ok" && !empty($remote["locked"])) {
        $state = "locked";
    }
    unset($remote["locked"]);
    $facts = ["state" => $state] + $remote + $empty;
    if ($state === "ok" && !$remote) {
        $facts["thin"] = true;
    } elseif ($state !== "unknown") {
        // Laenger als der Abstand zweier Pruefungen: Faellt ein Durchlauf aus, bleiben die Angaben
        set_site_transient($key, $facts, 60 * DAY_IN_SECONDS);
    }
    $facts = djs_video_facts_today($facts);
    if ($facts["state"] !== "unknown") {
        djs_video_store_state($provider, $id, $facts["state"]);
    }
    return $facts;
}

/** Ein Video, dessen Frist vorbei ist, gibt es nicht mehr - auch wenn die Seite des Anbieters noch antwortet. */
function djs_video_facts_today(array $facts) {
    if (($facts["until"] ?? "") !== "" && $facts["until"] < wp_date("Y-m-d") && ($facts["state"] ?? "") !== "gone") {
        $facts["state"] = "gone";
    }
    return $facts;
}

/* -------------------------------------------------------------------------
 *  Angaben am Beitrag
 * ---------------------------------------------------------------------- */

/**
 * Angaben zum Video eines Beitrags: wie djs_video_facts(), dazu provider, name, id und link. Stehen mehrere darin (ein
 * Mehrteiler), sind es die zum ersten, das es noch gibt, und "parts" nennt dieselben Angaben zu jedem, in der Reihenfolge
 * des Textes. Leer, solange der Beitrag nicht geprueft ist oder kein Video hat. Liest nur, fragt nie ab.
 */
function djs_video_post_facts($post_id) {
    $facts = json_decode((string) get_post_meta($post_id, "_djs_video_facts", true), true);
    if (!is_array($facts)) {
        return [];
    }
    if (empty($facts["parts"])) {
        return djs_video_facts_today($facts);
    }
    // Mit der Frist des ersten Teils sind die uebrigen nicht vorbei
    $parts = array_map("djs_video_facts_today", $facts["parts"]);
    return djs_video_join_parts($parts);
}

/** Angaben zu jedem Video eines Beitrags, eines nach dem anderen. $facts: djs_video_post_facts(). */
function djs_video_parts(array $facts) {
    return $facts ? $facts["parts"] ?? [$facts] : [];
}

/** Umgekehrt: das erste Video, das es noch gibt (sonst das erste), steht fuer den Beitrag; mehrere kommen in "parts". */
function djs_video_join_parts(array $parts) {
    $alive = array_filter($parts, static fn(array $facts): bool => $facts["state"] !== "gone");
    return (reset($alive) ?: $parts[0] ?? []) + (count($parts) > 1 ? ["parts" => $parts] : []);
}

/** Legt die Angaben am Beitrag ab (Aufbau: djs_video_post_facts); [] loescht sie. */
function djs_video_store_post_facts($post_id, array $facts) {
    // Die naechste Frist: was schon vorbei ist, zaehlt nur, wenn nichts mehr laeuft
    $parts = djs_video_parts($facts);
    $alive = array_filter($parts, static fn(array $part): bool => $part["state"] !== "gone");
    $ends  = array_filter(array_map(static fn(array $part): string => (string) ($part["until"] ?? ""), $alive ?: $parts));
    $until = $ends ? min($ends) : "";
    foreach (["_djs_video_facts" => $facts ? wp_json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : "", "_djs_video_until" => $until] as $key => $value) {
        if ($value === "") {
            delete_post_meta($post_id, $key);
        } elseif ((string) get_post_meta($post_id, $key, true) !== $value) {
            // update_post_meta() nimmt eine Ebene Backslashes weg (wp_unslash)
            update_post_meta($post_id, $key, wp_slash($value));
        }
    }
}

/**
 * Neue Angaben zu einem Video, ergaenzt um die bisherigen ($known, vom selben Video): Ohne Antwort des Anbieters gelten
 * sie weiter. Sagt er nur, dass es das Video gibt, bleiben Laufzeit, Titel und Frist stehen.
 */
function djs_video_merge_facts(array $facts, array $known) {
    if (!$known) {
        return $facts;
    }
    if ($facts["state"] === "unknown") {
        return $known;
    }
    return empty($facts["thin"]) ? $facts : djs_video_facts_today(["state" => $facts["state"], "thin" => true] + $known);
}

/**
 * Prueft alle Videos eines Beitrags und merkt sich das Ergebnis: die Angaben (djs_video_post_facts) und welche Videos
 * fehlen. Steht dasselbe Video zweimal darin, zaehlt es einmal. $fresh: den Zwischenspeicher uebergehen. Antwortete
 * ein Anbieter nicht oder gab er die Laufzeit nicht heraus und ist sie auch noch nicht bekannt, ist der Beitrag frueher
 * wieder an der Reihe (DJS_VIDEO_RETRY_AGE).
 */
function djs_video_check_post($post_id, $fresh = true) {
    $post = get_post($post_id);
    if (!$post || !apply_filters("djs_video_check_enabled", true)) {
        return;
    }
    $known   = djs_video_parts(djs_video_post_facts($post->ID));
    $issues  = [];
    $parts   = [];
    $retry   = false;
    $preview = "";
    foreach (djs_video_find($post->post_content) as $video) {
        $base = ["provider" => $video["provider"], "name" => $video["name"], "id" => $video["id"], "link" => $video["link"]];
        $same = static fn(array $facts): bool => array_intersect_key($facts, $base) == $base;
        if (array_filter($parts, $same)) {
            continue;
        }
        // Was der Kurzbefehl selbst nennt: bei Facebook die Laufzeit und ob das Einbetten gesperrt ist
        $facts = $base + array_intersect_key($video, ["seconds" => 1]) + ($video["provider"] === "" ? ["state" => "unknown"] : djs_video_facts($video["provider"], $video["id"], $fresh));
        $facts = djs_video_merge_facts($facts, array_values(array_filter($known, $same))[0] ?? []);
        $open  = $facts["state"] === "unknown" || (!empty($facts["thin"]) && $facts["state"] === "ok");
        $retry = $retry || ($open && $video["provider"] !== "" && empty($facts["seconds"]));
        unset($facts["thin"]);
        if (!empty($video["locked"]) && $facts["state"] === "ok") {
            $facts["state"] = "locked";
        }
        if (in_array($facts["state"], ["gone", "locked"], true)) {
            $issues[] = ["state" => $facts["state"], "name" => $video["name"], "id" => $video["id"]];
        } elseif ($preview === "" && $video["provider"] !== "" && function_exists("djs_video_preview_url")) {
            $preview = (string) djs_video_preview_url($video);
        }
        $parts[] = $facts;
    }
    $facts = djs_video_join_parts($parts);
    djs_video_store_post_facts($post->ID, $facts);
    djs_video_store_issues($post->ID, $issues, $preview);
    update_post_meta($post->ID, "_djs_video_checked", time() - ($retry ? DJS_VIDEO_FACTS_AGE - DJS_VIDEO_RETRY_AGE : 0));
    do_action("djs_video_post_checked", $post->ID, $facts);
}
add_action("djs_video_check_post", "djs_video_check_post");

/**
 * Woran sich die Videos eines Beitrags erkennen lassen, jedes einmal: im Inhalt (djs_video_find) und in den Angaben am
 * Beitrag (djs_video_parts) dieselben. Bei Facebook mit dem, was im Kurzbefehl steht - aendert es sich, aendern sich die Angaben.
 */
function djs_video_keys(array $videos) {
    return array_values(array_unique(array_map(static fn(array $video): string => $video["provider"] . ":" . $video["id"] . " " . $video["link"]
        . ($video["provider"] === "facebook" ? " " . (int) ($video["seconds"] ?? 0) . (!empty($video["locked"]) || ($video["state"] ?? "") === "locked" ? " locked" : "") : ""), $videos)));
}

// Nach dem Speichern: Stehen andere Videos im Beitrag, holt der Hintergrund gleich danach die neuen Angaben. Die alten
// gelten so lange weiter - ausser das Video, das fuer den Beitrag steht, ist nicht mehr dabei.
add_action("wp_after_insert_post", static function ($post_id, $post) {
    if (!$post instanceof WP_Post || $post->post_status !== "publish" || wp_is_post_revision($post) || !in_array($post->post_type, djs_video_post_types(), true)) {
        return;
    }
    $videos = djs_video_keys(djs_video_find($post->post_content));
    $known  = djs_video_post_facts($post->ID);
    if ($videos === djs_video_keys(djs_video_parts($known))) {
        return;
    }
    if ($known && !in_array(djs_video_keys([$known])[0], $videos, true)) {
        djs_video_store_post_facts($post->ID, []);
    }
    if ($videos && !wp_next_scheduled("djs_video_check_post", [$post->ID])) {
        wp_schedule_single_event(time(), "djs_video_check_post", [$post->ID]);
    }
}, 20, 2);

/* -------------------------------------------------------------------------
 *  Im Hintergrund
 * ---------------------------------------------------------------------- */

/**
 * Beitraege, deren Videos als naechstes zu pruefen sind: zuerst die nie geprueften und die, deren Frist seit der
 * letzten Pruefung abgelaufen ist, dann die am laengsten nicht geprueften.
 */
function djs_video_due_ids($limit) {
    global $wpdb;
    $where = djs_video_content_sql();
    if ($where === "") {
        return [];
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return array_map("intval", $wpdb->get_col($wpdb->prepare(
        "SELECT p.ID FROM {$wpdb->posts} p"
        . " LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = '_djs_video_checked'"
        . " LEFT JOIN {$wpdb->postmeta} u ON u.post_id = p.ID AND u.meta_key = '_djs_video_until'"
        . " WHERE p.post_status = 'publish' AND $where"
        . " AND (c.meta_value IS NULL OR CAST(c.meta_value AS UNSIGNED) < %d"
        . " OR (u.meta_value < %s AND CAST(c.meta_value AS UNSIGNED) < LEAST(UNIX_TIMESTAMP(u.meta_value) + 86400, %d)))"
        . " ORDER BY CASE WHEN c.meta_value IS NULL THEN 0 WHEN u.meta_value < %s AND CAST(c.meta_value AS UNSIGNED) < UNIX_TIMESTAMP(u.meta_value) + 86400 THEN 1 ELSE 2 END,"
        . " CAST(c.meta_value AS UNSIGNED), p.ID DESC LIMIT %d",
        time() - DJS_VIDEO_FACTS_AGE,
        wp_date("Y-m-d"),
        time() - 6 * HOUR_IN_SECONDS,
        wp_date("Y-m-d"),
        (int) $limit
    )));
}

/**
 * Ein Durchlauf im Hintergrund. Bleibt danach etwas offen - bei vielen Videos nach dem Einrichten -, folgt der naechste
 * nach wenigen Minuten statt erst am naechsten halben Tag, bis alles geprueft ist.
 */
function djs_video_check_cron() {
    if (!apply_filters("djs_video_check_enabled", true)) {
        return;
    }
    djs_video_upgrade_facts();
    // Antwortet ein Anbieter nicht, endet der Durchlauf vor der Zeitgrenze des Servers
    $end = time() + 50;
    foreach (djs_video_due_ids((int) apply_filters("djs_video_cron_step", DJS_VIDEO_CRON_STEP)) as $post_id) {
        djs_video_check_post($post_id);
        if (time() > $end) {
            break;
        }
    }
    djs_video_catch_up();
}
add_action("djs_video_check_cron", "djs_video_check_cron");
add_action("djs_video_catch_up", "djs_video_check_cron");

/** Meldet den naechsten Durchlauf an, solange Beitraege offen sind. */
function djs_video_catch_up() {
    if (djs_video_due_ids(1) && !wp_next_scheduled("djs_video_catch_up")) {
        wp_schedule_single_event(time() + DJS_VIDEO_CATCH_UP, "djs_video_catch_up");
    }
}

/**
 * Einmal nach dem Update: Beitraege, deren Angaben nicht zu ihren Videos passen - bis 1.29 kannten sie nur das erste, bis
 * 1.30 keines von Facebook -, gelten als nie geprueft und kommen damit als naechste an die Reihe.
 */
function djs_video_upgrade_facts() {
    if ((int) get_option("djs_video_facts_version") >= DJS_VIDEO_FACTS_VERSION) {
        return;
    }
    for ($offset = 0; $ids = djs_video_scan_ids($offset, 100); $offset += 100) {
        _prime_post_caches($ids, false, true);
        foreach ($ids as $id) {
            $facts = djs_video_post_facts($id);
            if ($facts && djs_video_keys(djs_video_find(get_post($id)->post_content)) !== djs_video_keys(djs_video_parts($facts))) {
                delete_post_meta($id, "_djs_video_checked");
            }
        }
    }
    update_option("djs_video_facts_version", DJS_VIDEO_FACTS_VERSION);
}

add_action("init", static function () {
    if (!wp_next_scheduled("djs_video_check_cron")) {
        wp_schedule_event(time() + 10 * MINUTE_IN_SECONDS, "twicedaily", "djs_video_check_cron");
    }
    if ((int) get_option("djs_video_facts_version") < DJS_VIDEO_FACTS_VERSION && !wp_next_scheduled("djs_video_catch_up")) {
        wp_schedule_single_event(time(), "djs_video_catch_up");
    }
});
