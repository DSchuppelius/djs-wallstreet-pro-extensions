<?php
/*
 * Created on   : Mon Dec 07 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : video.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Eingebettete Videos, die es beim Anbieter nicht mehr gibt.
//
// Der Player eines geloeschten Videos zeigt nur eine Fehlermeldung des Anbieters (ZDF: "Es ist ein
// Fehler aufgetreten ... Errorcode:1"), vorher verlangt die Seite noch die Einwilligung dafuer.
// Hier wird der Player durch einen eigenen Hinweis ersetzt.
//
// Geprueft wird vom Server aus, ohne Daten der Besucher und ohne Zugangsschluessel:
//   ZDF      https://www.zdf.de/<Video-ID>  - 404 heisst: gibt es nicht mehr
//   3sat     https://www.3sat.de/<Video-ID>.html  - 404 heisst: gibt es nicht mehr
//   ARTE     https://www.arte.tv/<Sprache>/videos/<Kennung>/  - 404 heisst: gibt es nicht mehr
//   ARD      https://www.ardmediathek.de/embed/<Kennung>  - 404 heisst: gibt es nicht mehr,
//            423: die ARD sperrt die Einbettung dieser Sendung ("locked" - Verweis statt Player)
//   YouTube  oEmbed-Abfrage 401/403/404 UND kein Vorschaubild mehr
// Jede andere Antwort (auch ein Netzfehler) gilt als "vorhanden" - lieber ein leerer Player als ein
// laufendes Video, das faelschlich als geloescht gilt.
//
// Das Ergebnis liegt netzwerkweit im Zwischenspeicher: vorhanden eine Woche, geloescht 30 Tage,
// unklar sechs Stunden. Je Seitenaufruf werden hoechstens zwei Videos neu abgefragt, der Rest beim
// naechsten Aufruf - eine Archivseite mit vielen Videos wartet also nie lange auf fremde Server.

/** Anbieter und Video-ID zu einer iframe-Adresse - oder null, wenn die Adresse kein bekanntes Video ist. */
function djs_video_source($src) {
    $src = html_entity_decode((string) $src, ENT_QUOTES, "UTF-8");

    if (preg_match('~^(?:https?:)?//ngp\.zdf\.de/miniplayer/embed/?\?(?:[^#]*&)?mediaID=([A-Za-z0-9_-]{3,200})(?:[&#]|$)~i', $src, $m)) {
        return ["provider" => "zdf", "name" => "ZDF", "id" => $m[1]];
    }
    if (preg_match('~^(?:https?:)?//ngp\.3sat\.de/miniplayer/embed/3sat/?\?(?:[^#]*&)?mediaID=([A-Za-z0-9_-]{3,200})(?:[&#]|$)~i', $src, $m)) {
        return ["provider" => "3sat", "name" => "3sat", "id" => $m[1]];
    }
    if (preg_match('~^(?:https?:)?//(?:www\.)?youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{6,20})(?:[?&#/]|$)~i', $src, $m)) {
        // "videoseries" ist eine Wiedergabeliste, kein einzelnes Video
        return $m[1] === "videoseries" ? null : ["provider" => "youtube", "name" => "YouTube", "id" => $m[1]];
    }
    if (preg_match('~^(?:https?:)?//(?:www\.)?arte\.tv/embeds/([a-z]{2})/(\d{6}-\d{3}-[A-Z])(?:[?&#/]|$)~', $src, $m)) {
        return ["provider" => "arte", "name" => "ARTE", "id" => $m[1] . "/" . $m[2]];
    }
    if (preg_match('~^(?:https?:)?//(?:www\.)?ardmediathek\.de/embed/([A-Za-z0-9_-]{20,400})(?:[?&#/]|$)~', $src, $m)) {
        return ["provider" => "ard", "name" => "ARD", "id" => $m[1], "link" => "https://www.ardmediathek.de/video/" . $m[1]];
    }
    return null;
}

/** HTTP-Status einer Abfrage ohne Weiterleitung - 0 bei einem Netzfehler. */
function djs_video_http_status($url) {
    $response = wp_safe_remote_head($url, [
        "timeout"     => 3,
        "redirection" => 0,
        // ohne die Adresse dieser Website, die WordPress sonst mitschickt
        "user-agent"  => "Mozilla/5.0 (compatible; availability-check)",
    ]);
    return is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
}

/** Fragt beim Anbieter nach: "gone", "locked" (nicht einbettbar), "ok" oder "unknown". */
function djs_video_remote_state($provider, $id) {
    if ($provider === "zdf") {
        $status = djs_video_http_status("https://www.zdf.de/" . rawurlencode($id));
        if ($status === 404 || $status === 410) {
            return "gone";
        }
        return ($status >= 200 && $status < 400) ? "ok" : "unknown";
    }

    if ($provider === "3sat") {
        $status = djs_video_http_status("https://www.3sat.de/" . rawurlencode($id) . ".html");
        if ($status === 404 || $status === 410) {
            return "gone";
        }
        return ($status >= 200 && $status < 400) ? "ok" : "unknown";
    }

    if ($provider === "arte") {
        // $id ist "<Sprache>/<Kennung>"; die Mediathek leitet auf die volle Adresse weiter oder meldet 404
        if (!preg_match('~^([a-z]{2})/(\d{6}-\d{3}-[A-Z])$~', $id, $m)) {
            return "unknown";
        }
        $status = djs_video_http_status("https://www.arte.tv/" . $m[1] . "/videos/" . $m[2] . "/");
        if ($status === 404 || $status === 410) {
            return "gone";
        }
        return ($status >= 200 && $status < 400) ? "ok" : "unknown";
    }

    if ($provider === "ard") {
        $status = djs_video_http_status("https://www.ardmediathek.de/embed/" . rawurlencode($id));
        if ($status === 404 || $status === 410) {
            return "gone";
        }
        if ($status === 423) {
            return "locked";
        }
        return ($status >= 200 && $status < 400) ? "ok" : "unknown";
    }

    if ($provider === "youtube") {
        $watch  = "https://www.youtube.com/watch?v=" . $id;
        $status = djs_video_http_status("https://www.youtube.com/oembed?format=json&url=" . rawurlencode($watch));
        if ($status === 200) {
            return "ok";
        }
        if (in_array($status, [401, 403, 404], true)) {
            // Gegenprobe: auch das Vorschaubild ist weg
            return djs_video_http_status("https://img.youtube.com/vi/" . rawurlencode($id) . "/mqdefault.jpg") === 404 ? "gone" : "unknown";
        }
        return "unknown";
    }

    return "unknown";
}

/** Zustand des Videos beim Anbieter: "ok", "gone" oder "locked" (aus dem Zwischenspeicher oder frisch geprueft). */
function djs_video_state($provider, $id) {
    static $checked = 0;

    $key    = "djs_vid_" . md5($provider . ":" . $id);
    $cached = get_site_transient($key);
    if (in_array($cached, ["gone", "locked", "ok"], true)) {
        return $cached;
    }

    if ($checked >= (int) apply_filters("djs_video_check_budget", 2)) {
        return "ok";
    }
    $checked++;

    $state = djs_video_remote_state($provider, $id);
    if ($state === "gone") {
        set_site_transient($key, "gone", 30 * DAY_IN_SECONDS);
    } elseif ($state === "unknown") {
        set_site_transient($key, "ok", 6 * HOUR_IN_SECONDS);
        $state = "ok";
    } else {
        // gestreut, damit nicht alle Videos am selben Tag neu geprueft werden
        set_site_transient($key, $state, WEEK_IN_SECONDS + wp_rand(0, DAY_IN_SECONDS));
    }
    return $state;
}

/** true, wenn das Video beim Anbieter nicht mehr abrufbar ist. */
function djs_video_is_gone($provider, $id) {
    return djs_video_state($provider, $id) === "gone";
}

/** Verweis anstelle eines Players, den der Anbieter fuer diese Sendung nicht ausliefert. */
function djs_video_locked_html(array $video, $src) {
    $html = '<div class="djs-video-gone djs-video-gone--locked" role="note"><span class="djs-video-gone__icon" aria-hidden="true"></span>'
        . '<p class="djs-video-gone__title">' . esc_html(sprintf(
            /* translators: %s: Name des Anbieters, z. B. ARD */
            __("Video only available at %s", DJS_EXTENSIONS_PLUGIN),
            $video["name"]
        )) . "</p>"
        . '<p class="djs-video-gone__text">' . esc_html(sprintf(
            /* translators: %s: Name des Anbieters, z. B. ARD */
            __("%s does not allow this video to be shown on other websites.", DJS_EXTENSIONS_PLUGIN),
            $video["name"]
        ));
    if (!empty($video["link"])) {
        $html .= ' <a href="' . esc_url($video["link"]) . '" target="_blank" rel="noopener noreferrer">' . esc_html(sprintf(
            /* translators: %s: Name des Anbieters, z. B. ARD */
            __("Watch at %s", DJS_EXTENSIONS_PLUGIN),
            $video["name"]
        )) . "</a>";
    }
    $html .= "</p></div>";
    $html = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8");
    return apply_filters("djs_video_locked_notice", $html, $video, $src);
}

/** Der Hinweis, der an die Stelle des Players tritt. */
function djs_video_gone_html(array $video, $src) {
    $html = '<div class="djs-video-gone" role="note"><span class="djs-video-gone__icon" aria-hidden="true"></span>'
        . '<p class="djs-video-gone__title">' . esc_html__("Video no longer available", DJS_EXTENSIONS_PLUGIN) . "</p>"
        . '<p class="djs-video-gone__text">' . esc_html(sprintf(
            /* translators: %s: Name des Anbieters, z. B. ZDF oder YouTube */
            __("This video has been removed from %s or is no longer public there.", DJS_EXTENSIONS_PLUGIN),
            $video["name"]
        )) . "</p></div>";
    // Numerische Entitaeten wie beim Einwilligungs-Hinweis: der folgende Filter liest den Inhalt mit
    // DOMDocument ein, das Umlaute sonst falsch deutet
    $html = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8");
    return apply_filters("djs_video_gone_notice", $html, $video, $src);
}

/**
 * Ersetzt die Player geloeschter Videos im Inhalt. Laeuft vor dem Einwilligungs-Hinweis (15).
 * Nebenbei merkt sich der Beitrag, welche seiner Videos fehlen (Uebersicht im Backend,
 * video-admin.php) und welches Vorschaubild zu ihm gehoert (video-preview.php).
 *
 * @param bool $remember_always auch merken, wenn der Aufruf nicht die Hauptschleife einer Seite ist (Durchlauf im Backend)
 */
function djs_video_gone_filter($content, $remember_always = false) {
    if (empty($content) || stripos($content, "<iframe") === false || !apply_filters("djs_video_check_enabled", true)) {
        return $content;
    }

    $issues  = [];
    $preview = "";
    $seen    = 0;
    $out = preg_replace_callback('~<iframe\b[^>]*>.*?</iframe>~is', static function ($match) use (&$issues, &$preview, &$seen) {
        if (!preg_match('~\ssrc\s*=\s*(["\'])(.*?)\1~is', $match[0], $src)) {
            return $match[0];
        }
        $video = djs_video_source($src[2]);
        if ($video === null) {
            return $match[0];
        }
        $seen++;
        $state = djs_video_state($video["provider"], $video["id"]);
        if ($state === "gone" || $state === "locked") {
            $issues[] = ["state" => $state, "name" => $video["name"], "id" => $video["id"]];
            return $state === "gone" ? djs_video_gone_html($video, $src[2]) : djs_video_locked_html($video, $src[2]);
        }
        if ($preview === "" && function_exists("djs_video_preview_url")) {
            $preview = djs_video_preview_url($video);
        }
        return $match[0];
    }, $content);

    // nur fuer den Beitrag, dessen Inhalt gerade als Hauptinhalt der Seite entsteht
    if ($seen > 0 && function_exists("djs_video_remember") && ($remember_always || (is_singular() && in_the_loop() && is_main_query()))) {
        djs_video_remember($issues, $preview);
    }

    return $out === null ? $content : $out;
}
add_filter("the_content", "djs_video_gone_filter", 14);
