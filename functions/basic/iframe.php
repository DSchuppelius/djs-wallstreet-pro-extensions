<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : iframe.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
function youtube_nocookie_solution($original, $url, $attr, $post_ID) {
    $html = str_replace("youtube.com", "youtube-nocookie.com", $original);
    $html = str_replace("feature=oembed", "feature=oembed&showinfo=0", $html);
    return $html;
}
add_filter("embed_oembed_html", "youtube_nocookie_solution", 10, 4);

/**
 * Beschriftung eines Zustimm-Knopfs (Dialog "Skripte von Drittanbietern", Hinweise im Beitrag).
 * Die Vorgaben sind kurz; steht in den Einstellungen noch der fruehere lange Satz (unveraendert
 * uebernommen, englisch oder uebersetzt), gilt ebenfalls die kurze Vorgabe. Eigene Texte bleiben.
 */
function djs_consent_label(string $key): string {
    $short = [
        "cookie_link"          => __("Allow external content", DJS_EXTENSIONS_PLUGIN),
        "script_link"          => __("Allow scripts", DJS_EXTENSIONS_PLUGIN),
        "noscript_link"        => __("Decline", DJS_EXTENSIONS_PLUGIN),
        "script_cookie_link"   => __("Allow scripts and external content", DJS_EXTENSIONS_PLUGIN),
        "script_cookie_nolink" => __("Decline", DJS_EXTENSIONS_PLUGIN),
    ];
    $long = [
        "cookie_link"          => "Yes, I would like to activate the content on this page...",
        "script_link"          => "Yes, I would like to activate the external scripts on this page...",
        "noscript_link"        => "No, I do not like to activate the external scripts on this page...",
        "script_cookie_link"   => "Yes, I want to accept the third-party cookies, the external content and the external scripts.",
        "script_cookie_nolink" => "No, I do not want to accept the third-party cookies, the external content and the external scripts.",
    ];
    $text = trim((string) Extensions_Plugin_Setup::instance()->get($key));
    if (!isset($short[$key])) {
        return $text;
    }
    // translate(): die frueheren Saetze stehen weiter in der Sprachdatei (dort teils mit Entitaeten)
    $old = [$long[$key], translate($long[$key], DJS_EXTENSIONS_PLUGIN)];
    $old[] = html_entity_decode($old[1], ENT_QUOTES, "UTF-8");
    if ($text === "" || in_array($text, $old, true) || in_array(html_entity_decode($text, ENT_QUOTES, "UTF-8"), $old, true)) {
        return $short[$key];
    }
    return $text;
}

function iframe_cookie_lazy_load($content) {
    $current_setup = Extensions_Plugin_Setup::instance();
    $actual_link = get_the_currentURL();

    // Ohne <iframe> bleibt der Inhalt unberuehrt: der Umweg ueber DOMDocument wuerde ihn nur
    // umschreiben und in <!DOCTYPE><html><body> einpacken
    if (empty($content) || !$current_setup->get("cookieconsent_enabled") || stripos($content, "<iframe") === false) {
        return $content;
    } else {
        libxml_use_internal_errors(true);
        $post = new DOMDocument();
        $post->loadHTML(mb_encode_numericentity($content, [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8"));
        $iframes = $post->getElementsByTagName("iframe");
        if ((!isset($_COOKIE["cookieconsent_estatus"]) || $_COOKIE["cookieconsent_estatus"] != "allow") && !isWebBot()) {
            if (count($iframes) > 0 && !headers_sent()) {
                header("Cache-Control: no-cache, no-store, must-revalidate");
            }
            foreach ($iframes as $iframe) {
                if ($iframe->hasAttribute("data-src") || $iframe->hasAttribute("internal")) {
                    continue;
                }
                $clone = $iframe->cloneNode();
                $src = $iframe->getAttribute("src");
                if (str_contains($src, $_SERVER["HTTP_HOST"])) {
                    continue;
                }

                // Die Zustimmung gilt fuer alle eingebetteten Inhalte der Website, nicht nur hier -
                // deshalb "Externe Inhalte erlauben" statt "... auf dieser Seite aktivieren"
                $label = djs_consent_label("cookie_link");
                $disclaimer  = '<hr style="width:50%;text-align:center;margin:20px auto">';
                // Vorschaubild des Videos (lokale Kopie, video-preview.php), wenn eingeschaltet
                $disclaimer .= function_exists("djs_video_preview_html") ? mb_encode_numericentity(djs_video_preview_html($src, $label), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") : "";
                $disclaimer .= '<div class="cookies"><h3>'. esc_html__("Third-party cookies", DJS_EXTENSIONS_PLUGIN).'</h3><div class="inner cookies">';
                $disclaimer .= '<p class="cookies justify"><b>'. esc_html__("Hint:", DJS_EXTENSIONS_PLUGIN).'</b> ' . mb_encode_numericentity($current_setup->get("cookie_before"), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . "</p>";
                $disclaimer .= '<form class="cookies center" action="' . $actual_link . '"><button class="btn" onclick="allowCookieConsent();" type="button" title="' . mb_encode_numericentity(esc_attr($label), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . '">' . mb_encode_numericentity($label, [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . '</button></form>';
                $disclaimer .= '<p class="cookies justify">' . mb_encode_numericentity($current_setup->get("cookie_after"), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . '</p></div></div>';
                $disclaimer .= '<div class="lcd crt"><a href="' . $src . '" target="_blank">' . $src . '</a></div><hr style="width:50%;text-align:center;margin:20px auto">';

                $cookieNode = $post->createElement("div");
                appendHTML($cookieNode, $disclaimer);

                $sandbox = str_replace("allow-same-origin", "", $iframe->getAttribute("sandbox"));
                if (isset($sandbox)) {
                    $iframe->setAttribute("sandbox", $sandbox);
                }

                $iframe->parentNode->insertBefore($cookieNode, $iframe);
                $iframe->removeAttribute("src");
                $iframe->setAttribute("data-src", $src);
                $srcset = $iframe->getAttribute("srcset");
                $iframe->removeAttribute("srcset");
                if (!empty($srcset)) {
                    $iframe->setAttribute("data-srcset", $srcset);
                }
                $iframeClass = $iframe->getAttribute("class");
                $iframe->setAttribute("class", $iframeClass . " lazy notShow");
            }
        }
        // saveHTML() liefert ein ganzes Dokument - in die Seite gehoert nur der Inhalt von <body>
        $html = $post->saveHTML();
        if (preg_match('~<body[^>]*>(.*)</body>~is', $html, $m)) {
            $html = $m[1];
        }
        return $html;
    }
}
add_filter("the_content", "iframe_cookie_lazy_load", 15);

function appendHTML(DOMNode $parent, $source) {
    $tmpDoc = new DOMDocument();
    $tmpDoc->loadHTML($source);
    foreach ($tmpDoc->getElementsByTagName("body")->item(0)->childNodes as $node) {
        $node = $parent->ownerDocument->importNode($node, true);
        $parent->appendChild($node);
    }
}

if(!function_exists('isWebBot')) {
    function isWebBot() {
        return (isset($_SERVER['HTTP_USER_AGENT']) && preg_match('/rambler|abacho|acoi|accona|aspseek|altavista|estyle|scrubby|lycos|geona|ia_archiver|alexa|sogou|skype|facebook|twitter|pinterest|linkedin|naver|bing|google|yahoo|duckduckgo|yandex|baidu|teoma|xing|bot|crawl|slurp|spider|mediapartners|\sask\s|\saol\s/i', $_SERVER['HTTP_USER_AGENT']));
    }
}
?>