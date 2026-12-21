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
// Facebook untersagt automatische Abfragen (robots.txt): Dort fragt dieser Server nie, das Video gilt als vorhanden. Ob es
// sich einbetten laesst, steht im Kurzbefehl ([facebook locked="1"], am iframe data-djs-locked).
// Jede andere Antwort (auch ein Netzfehler) gilt als "vorhanden" - lieber ein leerer Player als ein
// laufendes Video, das faelschlich als geloescht gilt.
//
// Das Ergebnis liegt netzwerkweit im Zwischenspeicher: vorhanden eine Woche, geloescht 30 Tage,
// unklar sechs Stunden. Je Seitenaufruf werden hoechstens zwei Videos neu abgefragt, der Rest beim
// naechsten Aufruf - eine Archivseite mit vielen Videos wartet also nie lange auf fremde Server.
//
// Laufzeit, Kanal und Frist eines Videos holt der Hintergrund (video-facts.php).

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
    if (preg_match('~^(?:https?:)?//(?:www\.)?facebook\.com/plugins/video\.php\?~i', $src) && ($id = facebook_media_parse($src)) !== null) {
        return ["provider" => "facebook", "name" => "Facebook", "id" => $id];
    }
    return null;
}

/** Darf dieser Server bei einem Anbieter nachfragen? */
function djs_video_can_ask($provider) {
    return $provider !== "" && $provider !== "facebook";
}

/** Die iframe-Adresse, unter der ein Player gleich spielt; "" wenn er dafuer nichts kennt (ARD) oder dann stumm bleibt (Facebook). */
function djs_video_play_address($src) {
    [$name, $value] = match (djs_video_source($src)["provider"] ?? "") {
        "youtube"     => ["autoplay", "1"],
        "zdf", "3sat" => ["autoPlay", "true"],
        "arte"        => ["autoplay", "true"],
        default       => ["", ""],
    };
    return $name === "" ? "" : add_query_arg($name, $value, html_entity_decode((string) $src, ENT_QUOTES, "UTF-8"));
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

    if (!djs_video_can_ask($provider)) {
        return "ok";
    }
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
    djs_video_store_state($provider, $id, $state);
    return $state === "unknown" ? "ok" : $state;
}

/** Merkt den Zustand eines Videos netzwerkweit. */
function djs_video_store_state($provider, $id, $state) {
    $key = "djs_vid_" . md5($provider . ":" . $id);
    if ($state === "gone") {
        set_site_transient($key, "gone", 30 * DAY_IN_SECONDS);
    } elseif ($state === "unknown") {
        set_site_transient($key, "ok", 6 * HOUR_IN_SECONDS);
    } else {
        // gestreut, damit nicht alle Videos am selben Tag neu geprueft werden
        set_site_transient($key, $state, WEEK_IN_SECONDS + wp_rand(0, DAY_IN_SECONDS));
    }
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

/** Adressen, unter denen sich ein Video wiederfinden laesst: [Name => Adresse]. */
function djs_video_searches($title, $name) {
    $query = rawurlencode(trim(html_entity_decode(wp_strip_all_tags((string) $title), ENT_QUOTES | ENT_HTML5, "UTF-8")));
    $all   = [
        "ZDF"     => "https://www.zdf.de/suche?q=" . $query,
        "YouTube" => "https://www.youtube.com/results?search_query=" . $query,
    ];
    $own   = ["ARTE" => "https://www.arte.tv/de/search/?q=" . $query, "ARD" => "https://www.ardmediathek.de/suche/" . $query];
    return isset($own[$name]) ? [$name => $own[$name]] + $all : $all;
}

/** Der Hinweis, der an die Stelle des Players tritt, mit der Suche nach dem Titel des Beitrags. */
function djs_video_gone_html(array $video, $src) {
    $html = '<div class="djs-video-gone" role="note"><span class="djs-video-gone__icon" aria-hidden="true"></span>'
        . '<p class="djs-video-gone__title">' . esc_html__("Video no longer available", DJS_EXTENSIONS_PLUGIN) . "</p>"
        . '<p class="djs-video-gone__text">' . esc_html(sprintf(
            /* translators: %s: Name des Anbieters, z. B. ZDF oder YouTube */
            __("This video has been removed from %s or is no longer public there.", DJS_EXTENSIONS_PLUGIN),
            $video["name"]
        )) . "</p>";
    // der gespeicherte Titel, nicht get_the_title(): Auf einer uebersetzten Seite faende der uebersetzte das Video nicht
    $title = trim((string) (get_post()->post_title ?? ""));
    if ($title !== "") {
        $links = [];
        foreach (djs_video_searches($title, $video["name"]) as $name => $url) {
            $links[] = '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html(sprintf(
                /* translators: %s: name of a provider, e.g. ZDF or YouTube */
                __("Search at %s", DJS_EXTENSIONS_PLUGIN),
                $name
            )) . "</a>";
        }
        $html .= '<p class="djs-video-gone__search">' . implode(" ", $links) . "</p>";
    }
    $html .= "</div>";
    // Numerische Entitaeten wie beim Einwilligungs-Hinweis: der folgende Filter liest den Inhalt mit
    // DOMDocument ein, das Umlaute sonst falsch deutet
    $html = mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8");
    return apply_filters("djs_video_gone_notice", $html, $video, $src);
}

/**
 * Liefert der Anbieter keinen Player, laesst WordPress die nackte Adresse stehen - als blossen Text in der Einbettung, im
 * Absatz oder als Link, der nur sich selbst nennt. Ist das Video weg, tritt an ihre Stelle derselbe Hinweis wie beim Player;
 * laeuft es noch (der Anbieter war nur gerade nicht zu erreichen), fuehrt ein Link dorthin. $parts: djs_video_parts().
 */
function djs_video_bare_links($content, array $parts) {
    $address = 'https?://[^\s<>"]+';
    $link    = '<a\s[^>]*?href="[^"]+"[^>]*>\s*(?<link>' . $address . ')\s*</a>';
    $out     = preg_replace_callback(
        '~(?<open><(?<tag>p|div|figure)(?:\s[^>]*)?>\s*)(?:(?<text>' . $address . ')|' . $link . ')(?<close>\s*</\k<tag>>)~i',
        static function ($match) use ($parts) {
            $src   = html_entity_decode(($match["text"] ?? "") !== "" ? $match["text"] : $match["link"], ENT_QUOTES | ENT_HTML5, "UTF-8");
            $video = djs_video_address($src);
            $known = $video ? djs_video_part_of($parts, $video) : null;
            if (!$known) {
                return $match[0];
            }
            if ($known["state"] === "gone") {
                $html = djs_video_gone_html($known, $src);
            } elseif ($match["text"] !== "") {
                $html = '<p class="djs-video-link"><a href="' . esc_url($src) . '" target="_blank" rel="noopener noreferrer">' . esc_html(sprintf(
                    /* translators: %s: name of a provider, e.g. ZDF or YouTube */
                    __("Watch at %s", DJS_EXTENSIONS_PLUGIN),
                    $known["name"]
                )) . "</a></p>";
            } else {
                return $match[0];
            }
            // ein Absatz nimmt weder den Hinweis noch einen zweiten Absatz auf
            return strtolower($match["tag"]) === "p" ? $html : $match["open"] . $html . $match["close"];
        },
        $content
    );
    return $out === null ? $content : $out;
}

/** Was die Angaben eines Beitrags ueber eines seiner Videos wissen; null ohne Angabe. */
function djs_video_part_of(array $parts, array $video) {
    foreach ($parts as $facts) {
        if ($facts["provider"] === $video["provider"] && $facts["id"] === $video["id"]) {
            return $facts;
        }
    }
    return null;
}

/**
 * Ersetzt die Player geloeschter Videos im Inhalt. Laeuft vor dem Einwilligungs-Hinweis (15).
 * Nebenbei merkt sich der Beitrag, welche seiner Videos fehlen (Uebersicht im Backend,
 * video-admin.php) und welches Vorschaubild zu ihm gehoert (video-preview.php).
 */
function djs_video_gone_filter($content) {
    if (empty($content) || !apply_filters("djs_video_check_enabled", true)) {
        return $content;
    }
    // Was am Beitrag steht, weiss mehr als die Abfrage hier: auch, dass die Frist eines Videos vorbei ist
    $known = djs_video_parts(djs_video_post_facts((int) get_the_ID()));
    if (stripos($content, "<iframe") === false) {
        return $known ? djs_video_bare_links($content, $known) : $content;
    }

    $issues  = [];
    $preview = "";
    $seen    = 0;
    $out = preg_replace_callback('~<iframe\b[^>]*>.*?</iframe>~is', static function ($match) use (&$issues, &$preview, &$seen, $known) {
        if (!preg_match('~\ssrc\s*=\s*(["\'])(.*?)\1~is', $match[0], $src)) {
            return $match[0];
        }
        $video = djs_video_source($src[2]);
        if ($video === null) {
            return $match[0];
        }
        $seen++;
        $video += ["link" => djs_video_link($video["provider"], $video["id"])];
        $over   = (djs_video_part_of($known, $video)["state"] ?? "") === "gone";
        $locked = (bool) preg_match('~\sdata-djs-locked\b~i', $match[0]);
        $state  = $over ? "gone" : ($locked ? "locked" : djs_video_state($video["provider"], $video["id"]));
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
    if ($seen > 0 && function_exists("djs_video_remember") && is_singular() && in_the_loop() && is_main_query()) {
        djs_video_remember($issues, $preview);
    }

    return $out === null ? $content : $out;
}
add_filter("the_content", "djs_video_gone_filter", 14);
