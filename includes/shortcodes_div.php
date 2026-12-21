<?php
/*
 * Created on   : Wed Sep 04 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : shortcodes_div.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

/*
 * Kurzcodes duerfen auch Mitarbeiter und Autoren ohne unfiltered_html setzen. Deren Beitragstext
 * prueft WordPress (kses) beim Speichern nur auf HTML-Tags - Anfuehrungszeichen in den Angaben
 * eines Kurzcodes kommen durch. Jede Angabe wird deshalb hier fuer ihre Stelle im HTML
 * aufbereitet, sonst schliesst [div class='x" onmouseover="...'] das Attribut und setzt ein eigenes.
 */

// Klassen aus einer Angabe: jedes Wort einzeln durch sanitize_html_class, leere fallen weg
function djs_shortcode_classes($value): string {
    $words = preg_split('~\s+~', trim((string) $value)) ?: [];
    return implode(" ", array_filter(array_map("sanitize_html_class", $words), "strlen"));
}

// style, class und id eines Rahmens als Attribute (mit fuehrendem Leerzeichen). style laeuft
// durch dieselbe CSS-Pruefung wie im Beitragstext (safecss_filter_attr).
function djs_shortcode_box_attributes($class, $style, $id): string {
    $style = safecss_filter_attr((string) $style);
    $class = djs_shortcode_classes($class);
    $id    = sanitize_html_class((string) $id);
    $html  = "";
    if ($style !== "") $html .= ' style="' . esc_attr($style) . '"';
    if ($class !== "") $html .= ' class="' . esc_attr($class) . '"';
    if ($id !== "")    $html .= ' id="' . esc_attr($id) . '"';
    return $html;
}

// [clear_both] shortcode
function theme_shortcode_clear_both() {
    return '<div style="clear:both"></div>';
}
add_shortcode('clear_both', 'theme_shortcode_clear_both');

// The [div class="class"] shortcode
// Ohne Inhalt bleibt das <div> offen und wird mit [end_div] geschlossen.
function theme_shortcode_div($atts, $content=null) {
    $atts = shortcode_atts([
        'class' => '',
        'style' => '',
        'id'    => '',
    ], $atts);

    $result = '<div' . djs_shortcode_box_attributes($atts['class'], $atts['style'], $atts['id']) . '>';
    if(!empty($content)) $result .= $content . "</div>";
    return $result;
}
add_shortcode('div', 'theme_shortcode_div');

// The [end_div] shortcode
function theme_shortcode_end_div() {
    return '</div>';
}
add_shortcode('end_div', 'theme_shortcode_end_div');

function theme_shortcode_row($atts, $content = null) {
    $result = '<div class="row">';
    $content = str_replace("]<br />", "]", $content);
    $content = str_replace("<br />\n[", "[", $content);
    $result .= do_shortcode($content);
    $result .= "</div>";

    return $result;
}
add_shortcode("row", "theme_shortcode_row");

function column_shortcode($atts, $content = null) {
    $atts = shortcode_atts([
        "offset" => "",
        "size" => "col-md-6",
    ], $atts);
    $size = djs_shortcode_classes($atts["size"]);
    $result = '<div class="' . esc_attr($size !== "" ? $size : "col-md-6") . '"><p>' . do_shortcode($content) . "</p></div>";

    return $result;
}
add_shortcode("column", "column_shortcode");

// [paypal_donation button_id="XXXXXXX" img_src="https://..."]
// Die Kennung des Knopfs besteht bei PayPal nur aus Buchstaben und Ziffern - so erwartet sie auch
// der Ersatzlink ohne Zustimmung (content.php). Die Werte kommen per wp_json_encode ins Skript.
function paypal_donation_shortcode($atts, $content = null) {
    $atts = shortcode_atts([
        "button_id" => "",
        "img_src" => "",
    ], $atts);
    $button_id = trim((string) $atts["button_id"]);
    if (!preg_match('~^[A-Za-z0-9]+$~', $button_id)) {
        return "";
    }
    $js = static fn($value): string => (string) wp_json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
    $img_src = esc_url_raw(trim((string) $atts["img_src"]), ["https"]);
    $result =
        '<div id="donate-button-container" style="background-color: snow; border-radius: 4px;"><center><p></p>
            <div id="donate-button"></div>
            <p><script src="https://www.paypalobjects.com/donate/sdk/donate-sdk.js" charset="UTF-8"></script>
                <script>
                    PayPal.Donation.Button({
                        env:\'production\',
                        hosted_button_id:' . $js($button_id) . ',
                        image: {
                            src:' . $js($img_src) . ',
                            alt:\'Donate with PayPal button\',
                            title:\'PayPal - The safer, easier way to pay online!\',
                        }
                    }).render(\'#donate-button\');
                </script>
            </p>
            <p></p>
        <p></p></center></div>';

    return $result;
}
add_shortcode("paypal_donation", "paypal_donation_shortcode");

/**
 * ZDF-Video: Kennung aus einer Adresse der Mediathek - alt (.../sendung-100.html) wie neu
 * (https://www.zdf.de/video/<rubrik>/<reihe>/<folge-100>, auch mit ?parametern) -, aus der Adresse
 * des Players oder die Kennung allein.
 */
function zdf_media_parse($value) {
    $value = trim(html_entity_decode((string) $value, ENT_QUOTES, "UTF-8"));
    if (preg_match('~[?&]mediaID=([A-Za-z0-9_-]+)~', $value, $m)) {
        return $m[1];
    }
    if (preg_match('~^https?://~i', $value)) {
        $path  = (string) parse_url($value, PHP_URL_PATH);
        $value = preg_replace('~\.html?$~i', "", basename(rtrim($path, "/")));
    }
    return preg_match('~^[A-Za-z0-9_-]{3,200}$~', (string) $value) ? $value : null;
}

/** Zeitangabe fuer den Start: Sekunden ("90") oder "1:30" / "1:02:03" - als Sekunden. */
function zdf_media_seconds($value) {
    $value = trim((string) $value);
    if (!preg_match('~^\d+(?::\d{1,2}){0,2}$~', $value)) {
        return 0;
    }
    $seconds = 0;
    foreach (explode(":", $value) as $part) {
        $seconds = $seconds * 60 + (int) $part;
    }
    return $seconds;
}

// $site: "zdf" oder "3sat" - 3sat nutzt denselben Player unter eigener Adresse
function zdf_media_html($id, $caption = "", $start = 0, $site = "zdf") {
    $base = $site === "3sat" ? "https://ngp.3sat.de/miniplayer/embed/3sat/" : "https://ngp.zdf.de/miniplayer/embed/";
    $name = $site === "3sat" ? "dreisat" : "zdf";
    $src  = $base . "?mediaID=" . $id . ($start > 0 ? "&startTime=" . (int) $start : "");
    return '<figure class="wp-block-embed is-type-video is-provider-' . $name . ' wp-block-embed-' . $name . ' wp-embed-aspect-16-9 wp-has-aspect-ratio">
                <div class="wp-block-embed__wrapper">
                    <span class="embed-' . $name . '" style="text-align:center; display: block;">
                        <iframe loading="lazy" class="zdf-player" width="600" height="338" src="' . esc_url($src) . '" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation"></iframe>
                    </span>
                </div>
                <figcaption>' . $caption . '</figcaption>
            </figure>';
}

// [zdf url="https://www.zdf.de/video/.../folge-100"]Bildunterschrift[/zdf], [zdf media_id="folge-100"]
// oder [zdf src="https://ngp.zdf.de/miniplayer/embed/?mediaID=folge-100"]; start="12:30" beginnt dort
function zdf_media($atts, $content = null, $tag = "zdf") {
    $atts = shortcode_atts([
        "media_id" => "",
        "src"      => "",
        "url"      => "",
        "start"    => "",
    ], $atts);

    $id = null;
    foreach (["url", "media_id", "src"] as $key) {
        if ($atts[$key] !== "" && ($id = zdf_media_parse($atts[$key])) !== null) {
            break;
        }
    }
    if ($id === null) {
        return "<div>no content</div>";
    }
    return zdf_media_html($id, do_shortcode((string) $content), zdf_media_seconds($atts["start"]), $tag === "3sat" ? "3sat" : "zdf");
}
add_shortcode("zdf", "zdf_media");
// [3sat url="https://www.3sat.de/kabarett/happy-hour/folge-102.html"] - Angaben wie bei [zdf]
add_shortcode("3sat", "zdf_media");

// Eine Video-Adresse der ZDF-Mediathek allein in einer Zeile wird zum Player
function zdf_media_embed_handler($matches, $attr, $url, $rawattr) {
    $id = zdf_media_parse($url);
    return $id === null ? esc_url($url) : zdf_media_html($id);
}
function dreisat_media_embed_handler($matches, $attr, $url, $rawattr) {
    $id = zdf_media_parse($url);
    return $id === null ? esc_url($url) : zdf_media_html($id, "", 0, "3sat");
}
add_action("init", static function () {
    wp_embed_register_handler("djs-zdf", '~^https?://(?:www\.)?zdf\.de/(?:video|play)/[^\s]+$~i', "zdf_media_embed_handler");
    // 3sat: Sendungsseiten enden auf -100.html (Ziffern variieren)
    wp_embed_register_handler("djs-3sat", '~^https?://(?:www\.)?3sat\.de/[^\s?#]+-\d{3}\.html(?:[?#][^\s]*)?$~i', "dreisat_media_embed_handler");
});

/**
 * ARTE-Video: Sprache und Kennung aus einer Adresse der Mediathek
 * (https://www.arte.tv/de/videos/120441-000-A/das-sklaverei-netzwerk/) oder aus einer Kennung allein.
 * Liefert ["lang" => "de", "id" => "120441-000-A"] oder null.
 */
function arte_media_parse($value, $lang = "de") {
    $value = trim((string) $value);
    if (preg_match('~arte\.tv/(?:embeds/)?([a-z]{2})/(?:videos/)?(\d{6}-\d{3}-[A-Z])(?:[/?#]|$)~', $value, $m)) {
        return ["lang" => $m[1], "id" => $m[2]];
    }
    if (preg_match('~^\d{6}-\d{3}-[A-Z]$~', $value)) {
        return ["lang" => preg_match('~^[a-z]{2}$~', (string) $lang) ? $lang : "de", "id" => $value];
    }
    return null;
}

function arte_media_html(array $video, $caption = "") {
    $src = "https://www.arte.tv/embeds/" . $video["lang"] . "/" . $video["id"] . "?autoplay=false";
    return '<figure class="wp-block-embed is-type-video is-provider-arte wp-block-embed-arte wp-embed-aspect-16-9 wp-has-aspect-ratio">
                <div class="wp-block-embed__wrapper">
                    <span class="embed-arte" style="text-align:center; display: block;">
                        <iframe loading="lazy" class="arte-player" width="600" height="338" src="' . esc_url($src) . '" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation"></iframe>
                    </span>
                </div>
                <figcaption>' . $caption . '</figcaption>
            </figure>';
}

// [arte url="https://www.arte.tv/de/videos/120441-000-A/das-sklaverei-netzwerk/"]Bildunterschrift[/arte]
// oder [arte media_id="120441-000-A" lang="de"]
function arte_media($atts, $content = null) {
    $atts = shortcode_atts([
        "media_id" => "",
        "url"      => "",
        "lang"     => "de",
    ], $atts);

    $video = arte_media_parse($atts["url"] !== "" ? $atts["url"] : $atts["media_id"], $atts["lang"]);
    if ($video === null) {
        return "<div>no content</div>";
    }
    return arte_media_html($video, do_shortcode((string) $content));
}
add_shortcode("arte", "arte_media");

// Eine ARTE-Adresse allein in einer Zeile (oder im Einbetten-Block) wird wie bei YouTube zum Player
function arte_media_embed_handler($matches, $attr, $url, $rawattr) {
    $video = arte_media_parse($url);
    return $video === null ? esc_url($url) : arte_media_html($video);
}
add_action("init", static function () {
    wp_embed_register_handler("djs-arte", '~^https?://(?:www\.)?arte\.tv/[a-z]{2}/videos/\d{6}-\d{3}-[A-Z](?:/[^\s]*)?$~i', "arte_media_embed_handler");
});

/**
 * ARD-Mediathek: Kennung aus einer Adresse der Mediathek
 * (https://www.ardmediathek.de/video/<reihe>/<titel>/<sender>/<Kennung>) oder die Kennung allein.
 */
function ard_media_parse($value) {
    $value = trim((string) $value);
    if (preg_match('~ardmediathek\.de/(?:video|embed|player)/(?:[^?#\s]*/)?([A-Za-z0-9_-]{20,400})/?(?:[?#]|$)~', $value, $m)) {
        return $m[1];
    }
    return preg_match('~^[A-Za-z0-9_-]{20,400}$~', $value) ? $value : null;
}

function ard_media_html($id, $caption = "") {
    $src = "https://www.ardmediathek.de/embed/" . $id;
    return '<figure class="wp-block-embed is-type-video is-provider-ard wp-block-embed-ard wp-embed-aspect-16-9 wp-has-aspect-ratio">
                <div class="wp-block-embed__wrapper">
                    <span class="embed-ard" style="text-align:center; display: block;">
                        <iframe loading="lazy" class="ard-player" width="600" height="338" src="' . esc_url($src) . '" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation"></iframe>
                    </span>
                </div>
                <figcaption>' . $caption . '</figcaption>
            </figure>';
}

// [ard url="https://www.ardmediathek.de/video/.../<Kennung>"]Bildunterschrift[/ard] oder [ard media_id="<Kennung>"]
// Sendungen, deren Einbettung die ARD sperrt, zeigen statt des Players einen Verweis auf die
// Mediathek (functions/basic/video.php).
function ard_media($atts, $content = null) {
    $atts = shortcode_atts([
        "media_id" => "",
        "url"      => "",
    ], $atts);

    $id = ard_media_parse($atts["url"] !== "" ? $atts["url"] : $atts["media_id"]);
    if ($id === null) {
        return "<div>no content</div>";
    }
    return ard_media_html($id, do_shortcode((string) $content));
}
add_shortcode("ard", "ard_media");

function ard_media_embed_handler($matches, $attr, $url, $rawattr) {
    $id = ard_media_parse($url);
    return $id === null ? esc_url($url) : ard_media_html($id);
}
add_action("init", static function () {
    wp_embed_register_handler("djs-ard", '~^https?://(?:www\.)?ardmediathek\.de/video/[^\s]+$~i', "ard_media_embed_handler");
});

/**
 * Facebook-Video: seine Nummer aus einer Adresse (https://www.facebook.com/<Seite>/videos/<Nummer>/, .../watch/?v=<Nummer>,
 * .../reel/<Nummer>), aus der des Players oder allein. Kurze Adressen (fb.watch, facebook.com/share/v/...) enthalten sie
 * nicht: null.
 */
function facebook_media_parse($value) {
    $value = trim(html_entity_decode((string) $value, ENT_QUOTES, "UTF-8"));
    if (preg_match('~^\d{6,25}$~', $value)) {
        return $value;
    }
    if (!preg_match('~^(?:https?:)?//(?:[a-z0-9-]+\.)?facebook\.com(/[^?#\s]*)(?:\?([^#\s]*))?~i', $value, $m)) {
        return null;
    }
    parse_str($m[2] ?? "", $query);
    if (preg_match('~^/plugins/video\.php$~i', $m[1])) {
        $page = $query["href"] ?? "";
        return is_string($page) && !str_contains($page, "/plugins/") ? facebook_media_parse($page) : null;
    }
    if (preg_match('~^/(?:watch(?:/live)?/?|video\.php)$~i', $m[1])) {
        $id = $query["v"] ?? "";
        return is_string($id) && preg_match('~^\d{6,25}$~', $id) ? $id : null;
    }
    return preg_match('~^/(?:[^/]+/videos/(?:[^/]+/)?|reel/)(\d{6,25})/?$~i', $m[1], $m) ? $m[1] : null;
}

// Der Player von Facebook ohne dessen Skript (SDK): Er nimmt die Breite, die er bekommt
function facebook_media_html($id, $caption = "") {
    $src = "https://www.facebook.com/plugins/video.php?show_text=false&href=" . rawurlencode("https://www.facebook.com/watch/?v=" . $id);
    return '<figure class="wp-block-embed is-type-video is-provider-facebook wp-block-embed-facebook wp-embed-aspect-16-9 wp-has-aspect-ratio">
                <div class="wp-block-embed__wrapper">
                    <span class="embed-facebook" style="text-align:center; display: block;">
                        <iframe loading="lazy" class="facebook-player" width="600" height="338" src="' . esc_url($src) . '" allow="encrypted-media; fullscreen; picture-in-picture" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation"></iframe>
                    </span>
                </div>
                <figcaption>' . $caption . '</figcaption>
            </figure>';
}

// [facebook url="https://www.facebook.com/<Seite>/videos/<Nummer>/" minutes="48"]Bildunterschrift[/facebook] oder
// [facebook media_id="<Nummer>"]. minutes: Laufzeit, die Facebook niemandem verraet (video-facts.php); auf der Seite steht
// sie nicht. Beitraege und Fotos von Facebook zeigt weiter Jetpack, wenn es sie anbietet.
function facebook_media($atts, $content = null) {
    $given = (array) $atts;
    $atts  = shortcode_atts([
        "media_id" => "",
        "url"      => "",
        "minutes"  => "",
    ], $atts);

    $id = facebook_media_parse($atts["url"] !== "" ? $atts["url"] : $atts["media_id"]);
    if ($id === null) {
        return function_exists("jetpack_facebook_shortcode_handler") ? (string) jetpack_facebook_shortcode_handler($given) : "<div>no content</div>";
    }
    return facebook_media_html($id, do_shortcode((string) $content));
}

function facebook_media_embed_handler($matches, $attr, $url, $rawattr) {
    $id = facebook_media_parse($url);
    return $id === null ? esc_url($url) : facebook_media_html($id);
}
// Jetpack setzt fuer dieselben Adressen einen leeren Platz, den erst das Skript von Facebook fuellt - ohne Zustimmung zu
// Fremdskripten bleibt er leer. Deshalb vor dessen Erkennung (10) und nach dessen Kurzbefehl.
add_action("init", static function () {
    add_shortcode("facebook", "facebook_media");
    wp_embed_register_handler("djs-facebook", '~^https?://(?:[a-z0-9-]+\.)?facebook\.com/(?:[^/\s]+/videos/(?:[^/\s]+/)?\d{6,25}|reel/\d{6,25}|(?:watch(?:/live)?/?|video\.php)\?(?:[^#\s]*&)?v=\d{6,25})(?:[/?&#][^\s]*)?$~i', "facebook_media_embed_handler", 5);
}, 20);

// [iframe src="https://..."]Bildunterschrift[/iframe] - nur Adressen mit http(s) oder auf der eigenen
// Seite; alles andere (javascript:, data:, Anfuehrungszeichen fuer eigene Attribute) ergibt kein iframe.
function iframe_media($atts, $content = null) {
    $atts = shortcode_atts([
        "src" => "",
    ], $atts);
    $src = esc_url(trim((string) $atts["src"]), ["http", "https"]);
    if ($src === "") {
        return "<div>no content</div>";
    }

    return
            '<figure class="wp-block-embed is-type-page is-provider-unknown wp-block-embed-page wp-embed-aspect-16-9 wp-has-aspect-ratio">
                <div class="wp-block-embed__wrapper">
                    <span class="embed-iframe" style="text-align:center; display: block;">
                        <iframe loading="lazy" class="iframe" width="600" height="338" src="' . $src . '" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation"></iframe>
                    </span>
                </div>
                <figcaption>'. do_shortcode($content) .'</figcaption>
            </figure>';
}
add_shortcode("iframe", "iframe_media");
