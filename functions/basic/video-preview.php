<?php
/*
 * Created on   : Mon Dec 07 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : video-preview.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Vorschaubilder eingebetteter Videos.
//
// Vor der Einwilligung steht anstelle des Players nur ein Textkasten. Mit dieser Funktion holt der
// Server das Vorschaubild des Videos einmal beim Anbieter, legt eine verkleinerte Kopie in
// uploads/djs-video-previews/ ab und zeigt sie ueber dem Einwilligungstext - der Besucher laedt
// dabei nichts vom Anbieter. Dieselbe Kopie dient Jetpack als Bild fuer "Aehnliche Beitraege",
// wenn der Beitrag sonst keines hat.
//
// AUS in der Grundeinstellung (Customizer: "Vorschaubilder fuer Videos"): Die Bilder gehoeren dem
// Anbieter bzw. dem Urheber des Videos. Eine Kopie auf dem eigenen Server zu zeigen ist etwas
// anderes als den Player einzubetten - das muss der Betreiber der Website fuer sich entscheiden.

/** Ist die Funktion eingeschaltet? */
function djs_video_preview_enabled() {
    $enabled = class_exists("Extensions_Plugin_Setup") && Extensions_Plugin_Setup::instance()->get("video_preview_enabled");
    return (bool) apply_filters("djs_video_preview_enabled", (bool) $enabled);
}

/** Ordner und Adresse der Kopien: ["dir" => ..., "url" => ...] oder null. */
function djs_video_preview_store() {
    $upload = wp_upload_dir(null, false);
    if (!empty($upload["error"])) {
        return null;
    }
    return ["dir" => trailingslashit($upload["basedir"]) . "djs-video-previews", "url" => trailingslashit($upload["baseurl"]) . "djs-video-previews"];
}

/** Adresse des Vorschaubilds beim Anbieter - bei YouTube bekannt, sonst og:image der Sendungsseite. */
function djs_video_preview_remote(array $video) {
    $id = $video["id"];
    $pages = [
        "zdf"  => ["https://www.zdf.de/" . rawurlencode($id), '~^https://(?:www\.)?zdf\.de/~'],
        "3sat" => ["https://www.3sat.de/" . rawurlencode($id) . ".html", '~^https://(?:www\.)?3sat\.de/~'],
        "arte" => ["https://www.arte.tv/" . str_replace("/", "/videos/", $id) . "/", '~^https://[a-z0-9.-]*\.arte\.tv/~'],
        "ard"  => ["https://www.ardmediathek.de/video/" . rawurlencode($id), '~^https://[a-z0-9.-]*\.(?:ardmediathek|ard)\.de/~'],
    ];
    if ($video["provider"] === "youtube") {
        return "https://img.youtube.com/vi/" . rawurlencode($id) . "/hqdefault.jpg";
    }
    if (!isset($pages[$video["provider"]])) {
        return "";
    }
    [$page, $allowed] = $pages[$video["provider"]];
    $response = wp_safe_remote_get($page, ["timeout" => 5, "redirection" => 3, "limit_response_size" => 300 * KB_IN_BYTES, "user-agent" => "Mozilla/5.0 (compatible; preview-fetch)"]);
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return "";
    }
    if (!preg_match('~<meta[^>]+property=["\']og:image["\'][^>]+content=["\']([^"\']+)["\']~i', (string) wp_remote_retrieve_body($response), $m)) {
        return "";
    }
    $image = html_entity_decode($m[1], ENT_QUOTES, "UTF-8");
    // nur vom Anbieter selbst - die Seite bestimmt sonst, welche Adresse dieser Server abruft
    return preg_match($allowed, $image) ? $image : "";
}

/** Holt das Bild, verkleinert es und legt es ab. Liefert true bei Erfolg. */
function djs_video_preview_fetch(array $video, $file) {
    $remote = djs_video_preview_remote($video);
    if ($remote === "") {
        return false;
    }
    $response = wp_safe_remote_get($remote, ["timeout" => 6, "redirection" => 2, "limit_response_size" => 4 * MB_IN_BYTES, "user-agent" => "Mozilla/5.0 (compatible; preview-fetch)"]);
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return false;
    }
    $data = (string) wp_remote_retrieve_body($response);
    $info = @getimagesizefromstring($data);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < 120 || $info[0] > 8000 || $info[1] > 8000) {
        return false;
    }
    if (!wp_mkdir_p(dirname($file))) {
        return false;
    }
    $tmp = $file . ".tmp";
    if (file_put_contents($tmp, $data) === false) {
        return false;
    }
    // immer als JPEG, hoechstens 960 breit: neu kodiert, also sicher ein Bild und nicht zu gross
    $editor = wp_get_image_editor($tmp);
    if (is_wp_error($editor)) {
        @unlink($tmp);
        return false;
    }
    $editor->resize(960, 960, false);
    $editor->set_quality(80);
    $saved = $editor->save($file, "image/jpeg");
    @unlink($tmp);
    return !is_wp_error($saved) && file_exists($file);
}

/**
 * Adresse der lokalen Kopie des Vorschaubilds - "" wenn es (noch) keine gibt.
 * Je Seitenaufruf wird hoechstens ein Bild neu geholt; ein Fehlschlag wird einen Tag gemerkt.
 */
function djs_video_preview_url(array $video) {
    static $fetched = 0;

    if (!djs_video_preview_enabled() || !($store = djs_video_preview_store())) {
        return "";
    }
    $hash = md5($video["provider"] . ":" . $video["id"]);
    $name = sanitize_file_name($video["provider"]) . "-" . $hash . ".jpg";
    $file = $store["dir"] . "/" . $name;
    if (file_exists($file)) {
        return $store["url"] . "/" . $name;
    }
    if (get_transient("djs_vidimg_" . $hash) === "none" || $fetched >= (int) apply_filters("djs_video_preview_budget", 1)) {
        return "";
    }
    $fetched++;
    if (!djs_video_preview_fetch($video, $file)) {
        set_transient("djs_vidimg_" . $hash, "none", DAY_IN_SECONDS);
        return "";
    }
    return $store["url"] . "/" . $name;
}

/** Bild mit Abspielknopf fuer den Einwilligungs-Hinweis (iframe.php) - "" ohne Bild. */
function djs_video_preview_html($src, $label) {
    $video = function_exists("djs_video_source") ? djs_video_source($src) : null;
    $url = $video === null ? "" : djs_video_preview_url($video);
    if ($url === "") {
        return "";
    }
    return '<div class="djs-video-preview"><img src="' . esc_url($url) . '" alt="" loading="lazy" decoding="async">'
        . '<button type="button" class="djs-video-preview__play" onclick="allowCookieConsent(this);" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"></button></div>';
}

// Jetpack ("Aehnliche Beitraege", Open Graph): Hat der Beitrag kein Bild, das Vorschaubild seines Videos
add_filter("jetpack_images_get_images", static function ($media, $post_id, $args) {
    if (!empty($media) || !djs_video_preview_enabled()) {
        return $media;
    }
    $url = (string) get_post_meta((int) $post_id, "_djs_video_preview", true);
    $store = djs_video_preview_store();
    if ($url === "" || !$store || strpos($url, $store["url"] . "/") !== 0) {
        return $media;
    }
    $file = $store["dir"] . "/" . basename($url);
    $size = file_exists($file) ? @getimagesize($file) : false;
    if (!$size) {
        return $media;
    }
    return [[
        "type" => "image",
        "from" => "djs-video-preview",
        "src" => $url,
        "src_width" => (int) $size[0],
        "src_height" => (int) $size[1],
        "href" => get_permalink((int) $post_id),
        "alt_text" => "",
    ]];
}, 10, 3);
