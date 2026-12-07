<?php
/*
 * Created on   : Wed Sep 04 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : shortcodes_div.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// [clear_both] shortcode
function theme_shortcode_clear_both() {
    return '<div style="clear:both"></div>';
}
add_shortcode('clear_both', 'theme_shortcode_clear_both');

// The [div class="class"] shortcode
function theme_shortcode_div($atts, $content=null) {
    extract(shortcode_atts([
        'class' => '',
        'style' => '',
        'id'    => '',
    ], $atts));

    $result = '<div';
    if (!empty($style)) $result .= ' style="'.$style . '" ';
    if (!empty($class)) $result .= ' class="'.$class . '" ';
    if (!empty($id))    $result .= ' id="'.$id . '" ';
    $result .= '>';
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
    extract(shortcode_atts([
        "class" => "",
    ], $atts));
    $result = '<div class="row">';
    $content = str_replace("]<br />", "]", $content);
    $content = str_replace("<br />\n[", "[", $content);
    $result .= do_shortcode($content);
    $result .= "</div>";

    return $result;
}
add_shortcode("row", "theme_shortcode_row");

function column_shortcode($atts, $content = null) {
    extract(shortcode_atts([
        "offset" => "",
        "size" => "col-md-6",
    ], $atts));
    $result = '<div class="' . $size . '"><p>' . do_shortcode($content) . "</p></div>";

    return $result;
}
add_shortcode("column", "column_shortcode");

// [paypal_donation button_id="XXXXXXX" img_src="https://..."]
function paypal_donation_shortcode($atts, $content = null) {
    extract(shortcode_atts([
        "button_id" => "",
        "img_src" => "",
    ], $atts));
    $result =
        '<div id="donate-button-container" style="background-color: snow; border-radius: 4px;"><center><p></p>
            <div id="donate-button"></div>
            <p><script src="https://www.paypalobjects.com/donate/sdk/donate-sdk.js" charset="UTF-8"></script>
                <script>
                    PayPal.Donation.Button({
                        env:\'production\',
                        hosted_button_id:\'' . $button_id . '\',
                        image: {
                            src:\'' . $img_src . '\',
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

function iframe_media($atts, $content = null) {
    $result = "<div>no content</div>";
    extract(shortcode_atts([
        "src" => "",
    ], $atts));

    if(!empty($src))
        $result =
            '<figure class="wp-block-embed is-type-page is-provider-unknown wp-block-embed-page wp-embed-aspect-16-9 wp-has-aspect-ratio">
                <div class="wp-block-embed__wrapper">
                    <span class="embed-iframe" style="text-align:center; display: block;">
                        <iframe loading="lazy" class="iframe" width="600" height="338" src="' . $src . '" allowfullscreen="true" style="border:0;" sandbox="allow-scripts allow-same-origin allow-popups allow-presentation"></iframe>
                    </span>
                </div>
                <figcaption>'. do_shortcode($content) .'</figcaption>
            </figure>';

    return $result;
}
add_shortcode("iframe", "iframe_media");
