<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : iframe.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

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

/**
 * Hinweistext ueber oder unter dem Knopf fuer eingebettete Fremdinhalte und Text im Dialog des
 * Cookie-Symbols ("script_before"). Die Vorgaben sind kurz (Hinweis seit 1.21.0, Dialog seit
 * 1.22.0); steht in den Einstellungen noch der fruehere lange Text (erkannt an seinem Anfang,
 * englisch oder uebersetzt), gilt ebenfalls die kurze Vorgabe. Eigene Texte bleiben. Unter dem
 * Knopf kommt bei der Vorgabe der Satz zum Widerruf dazu, wenn es das Cookie-Symbol gibt; im
 * Dialog der Satz, dass sich die Entscheidung dort aendern laesst. Gilt der Dialog auch fuer
 * Fremdinhalte (cookieconsent_enabled), nennt die Vorgabe sie mit.
 */
function djs_consent_text(string $key): string {
    $setup = Extensions_Plugin_Setup::instance();
    $text  = trim((string) $setup->get($key));
    $old   = [
        "cookie_before" => "This hidden content may leave traces of third-party vendors on your computer when activated. Perhaps your user behavior could be analyzed via these traces. Please confirm the execution of the content by clicking on the button. On the following pages you can view further information on the use of data on this website:",
        "cookie_after"  => "Furthermore, you are aware that by activating the content, cookies can be set by third parties. In addition, you are aware that your data processing system interacts with the third-party service. This means that information from your system is transmitted to the third-party provider. If you follow the link below, cookies will probably also be set and data exchanged on the target website.",
        "script_before" => "This site uses third-party program code that may allow conclusions to be drawn about your user behavior. Some of these program codes are loaded from external servers. We use this code to determine what content is of interest to you or to make the behavior and appearance of this website more pleasant for you. Would you like to support us and unlock these external scripts and styles? You can find more information about the use of data on these websites on the following pages:",
    ];
    if (!isset($old[$key])) {
        return $text;
    }
    $plain    = static fn(string $html): string => trim(html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, "UTF-8"));
    $default  = djs_consent_default_text($key);
    $defaults = [$plain($default)];
    if ($key === "script_before") {
        // beide Fassungen gelten als Vorgabe, damit der Text dem Schalter fuer Fremdinhalte folgt
        $defaults[] = $plain(djs_consent_default_text("script_cookie_before"));
        if ($setup->get("cookieconsent_enabled")) {
            $default = djs_consent_default_text("script_cookie_before");
        }
    }
    $have    = $plain($text);
    $is_old  = false;
    foreach ([$old[$key], translate($old[$key], DJS_EXTENSIONS_PLUGIN)] as $former) {
        $start = mb_substr($plain($former), 0, 60);
        if ($start !== "" && str_starts_with($have, $start)) {
            $is_old = true;
        }
    }
    if ($text !== "" && !$is_old && !in_array($have, $defaults, true)) {
        return $text;
    }
    if ($key === "script_before") {
        $default .= " " . esc_html__("You can change your decision at any time via the cookie symbol.", DJS_EXTENSIONS_PLUGIN);
    }
    if ($key === "cookie_after" && $setup->get("scriptconsent_enabled")) {
        $default .= " " . esc_html__("You can withdraw your consent at any time via the cookie symbol.", DJS_EXTENSIONS_PLUGIN);
    }
    return $default;
}

/**
 * Hinweistext ueber oder unter dem Knopf fuer eingebettete Inhalte als HTML. Erlaubt sind nur Links
 * - wie bei der Eingabe im Customizer (sanitize_link_field). Event-Attribute (onmouseover ...) und
 * style fallen weg, auch wenn ein frueher gespeicherter Text sie noch enthaelt: Den Text darf jeder
 * Administrator einer Seite setzen, im Netzwerk ohne unfiltered_html.
 */
function djs_consent_kses(string $html): string {
    return wp_kses($html, ["a" => ["href" => true, "title" => true, "target" => true, "rel" => true]]);
}

/**
 * Link auf die Quelle eines zurueckgehaltenen iframes als HTML. Die Adresse kommt aus dem DOM
 * (getAttribute liefert sie entschluesselt) - sie wird hier fuer href und Text neu maskiert, sonst
 * oeffnete ein &quot; in einer per oEmbed gelieferten Adresse ein eigenes Attribut.
 */
function djs_consent_source_link(string $src): string {
    return '<a href="' . esc_url($src) . '" target="_blank" rel="noopener noreferrer">' . esc_html($src) . '</a>';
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
        if ((!isset($_COOKIE["cookieconsent_estatus"]) || $_COOKIE["cookieconsent_estatus"] != "allow") && !djs_consent_bot()) {
            if (count($iframes) > 0 && !headers_sent()) {
                header("Cache-Control: no-cache, no-store, must-revalidate");
            }
            foreach ($iframes as $iframe) {
                if ($iframe->hasAttribute("data-src") || $iframe->hasAttribute("internal")) {
                    continue;
                }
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
                $disclaimer .= '<div class="cookies"><h3>'. esc_html__("External content", DJS_EXTENSIONS_PLUGIN).'</h3><div class="inner cookies">';
                $disclaimer .= '<p class="cookies justify"><b>'. esc_html__("Hint:", DJS_EXTENSIONS_PLUGIN).'</b> ' . mb_encode_numericentity(djs_consent_kses(djs_consent_text("cookie_before")), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . "</p>";
                $disclaimer .= '<form class="cookies center" action="' . esc_url($actual_link) . '"><button class="btn" onclick="allowCookieConsent(this);" type="button" title="' . mb_encode_numericentity(esc_attr($label), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . '">' . mb_encode_numericentity($label, [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . '</button></form>';
                $disclaimer .= '<p class="cookies justify">' . mb_encode_numericentity(djs_consent_kses(djs_consent_text("cookie_after")), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . '</p></div></div>';
                $disclaimer .= '<div class="lcd crt">' . mb_encode_numericentity(djs_consent_source_link($src), [0x80, 0x10FFFF, 0, 0x10FFFF], "UTF-8") . '</div><hr style="width:50%;text-align:center;margin:20px auto">';

                // Hinweis und iframe gehoeren zusammen: cookie.js nimmt nach der Einwilligung den einen weg und setzt
                // den anderen ein, mit seinen eigenen Rechten (data-sandbox)
                $cookieNode = $post->createElement("div");
                $cookieNode->setAttribute("data-djs-consent", "");
                appendHTML($cookieNode, $disclaimer);

                if ($iframe->hasAttribute("sandbox")) {
                    $iframe->setAttribute("data-sandbox", $iframe->getAttribute("sandbox"));
                }
                $iframe->setAttribute("sandbox", "");
                $play = function_exists("djs_video_play_address") ? djs_video_play_address($src) : "";
                if ($play !== "") {
                    $iframe->setAttribute("data-play", $play);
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

/** Sollen Suchmaschinen aus dem Seiten-Cache bedient werden? Filter djs_extensions_cache_for_bots. */
function djs_extensions_cache_for_bots(): bool {
    return (bool) apply_filters("djs_extensions_cache_for_bots", (bool) Extensions_Plugin_Setup::instance()->get("cache_for_bots"));
}

/**
 * Ist der Besucher eine Suchmaschine, die alles ohne Rueckfrage bekommt? Mit cache_for_bots nie -
 * dann gilt sie als Besucher ohne Entscheidung. Alle Stellen, die nach der Einwilligung fragen,
 * nehmen diese Funktion und nicht isWebBot().
 */
function djs_consent_bot(): bool {
    return isWebBot() && !djs_extensions_cache_for_bots();
}
?>