<?php
/*
 * Created on   : Mon Dec 07 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : video-admin.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Uebersicht im Backend: Beitraege mit Videos, die es beim Anbieter nicht mehr gibt oder die er
// nicht einbetten laesst (Werkzeuge > Videos pruefen).
//
// Die Pruefung (video.php) merkt sich das Ergebnis am Beitrag (_djs_video_issue), sobald er
// aufgerufen wird. Damit die Liste nicht von Besuchen abhaengt, gibt es einen Durchlauf ueber
// alle Beitraege mit Videos - in kleinen Schritten, damit kein Aufruf lange auf fremde Server wartet.

const DJS_VIDEO_SCAN_STEP = 8;

/** Merkt am Beitrag, was mit seinen Videos ist - $issues: Liste aus ["state", "name", "id"]. */
function djs_video_remember(array $issues, $preview = "") {
    $post = get_post();
    if (!$post || $post->post_status !== "publish" || wp_is_post_revision($post)) {
        return;
    }
    $value = "";
    foreach ($issues as $issue) {
        $value .= ($value === "" ? "" : "\n") . $issue["state"] . "|" . $issue["name"] . "|" . $issue["id"];
    }
    $old = (string) get_post_meta($post->ID, "_djs_video_issue", true);
    if ($value !== $old) {
        if ($value === "") {
            delete_post_meta($post->ID, "_djs_video_issue");
        } else {
            update_post_meta($post->ID, "_djs_video_issue", $value);
        }
    }
    if ($preview !== "" && (string) get_post_meta($post->ID, "_djs_video_preview", true) !== $preview) {
        update_post_meta($post->ID, "_djs_video_preview", $preview);
    }
}

/** Beitraege, deren Inhalt nach einem Video aussieht (Kurzbefehl, Adresse oder iframe). */
function djs_video_scan_ids($offset, $limit) {
    global $wpdb;
    $types = array_values(array_diff(get_post_types(["public" => true]), ["attachment"]));
    if (!$types) {
        return [];
    }
    $like = [];
    foreach (["youtube.com", "youtu.be", "zdf.de", "[zdf", "3sat.de", "[3sat", "arte.tv", "[arte", "ardmediathek.de", "[ard"] as $needle) {
        $like[] = $wpdb->prepare("post_content LIKE %s", "%" . $wpdb->esc_like($needle) . "%");
    }
    $in = implode(",", array_fill(0, count($types), "%s"));
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    return array_map("intval", $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND (" . implode(" OR ", $like) . ") ORDER BY ID LIMIT %d OFFSET %d", array_merge($types, [(int) $limit, (int) $offset]))));
}

/** Prueft die Videos eines Beitrags jetzt (ohne die Grenze von zwei Abfragen je Aufruf). */
function djs_video_scan_post($post_id) {
    global $wp_embed;
    $post = get_post($post_id);
    if (!$post) {
        return;
    }
    $GLOBALS["post"] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    setup_postdata($post);
    $content = (string) $post->post_content;
    if ($wp_embed instanceof WP_Embed) {
        $content = $wp_embed->autoembed($wp_embed->run_shortcode($content));
    }
    djs_video_gone_filter(do_shortcode(do_blocks($content)), true);
    wp_reset_postdata();
}

add_action("admin_menu", static function () {
    add_management_page(
        __("Check videos", DJS_EXTENSIONS_PLUGIN),
        __("Check videos", DJS_EXTENSIONS_PLUGIN),
        "edit_others_posts",
        "djs-video-check",
        "djs_video_admin_page"
    );
});

function djs_video_admin_page() {
    if (!current_user_can("edit_others_posts")) {
        return;
    }
    $base = admin_url("tools.php?page=djs-video-check");
    echo '<div class="wrap"><h1>' . esc_html__("Check videos", DJS_EXTENSIONS_PLUGIN) . "</h1>";

    // Durchlauf: ein Schritt je Aufruf, die Seite ruft sich selbst mit dem naechsten Schritt auf
    if (isset($_GET["djs_scan"]) && check_admin_referer("djs_video_scan")) {
        $offset = max(0, (int) $_GET["djs_scan"]);
        $budget = static function () { return PHP_INT_MAX; };
        add_filter("djs_video_check_budget", $budget);
        $ids = djs_video_scan_ids($offset, DJS_VIDEO_SCAN_STEP);
        foreach ($ids as $id) {
            djs_video_scan_post($id);
        }
        remove_filter("djs_video_check_budget", $budget);
        if (count($ids) === DJS_VIDEO_SCAN_STEP) {
            $next = wp_nonce_url(add_query_arg("djs_scan", $offset + DJS_VIDEO_SCAN_STEP, $base), "djs_video_scan");
            /* translators: %d: Anzahl bereits gepruefter Beitraege */
            echo "<p>" . esc_html(sprintf(__("%d posts checked, continuing …", DJS_EXTENSIONS_PLUGIN), $offset + count($ids))) . "</p>";
            echo '<script>setTimeout(function () { location.href = ' . wp_json_encode(html_entity_decode($next)) . "; }, 300);</script>";
            echo '<noscript><p><a class="button" href="' . esc_url($next) . '">' . esc_html__("Continue", DJS_EXTENSIONS_PLUGIN) . "</a></p></noscript></div>";
            return;
        }
        /* translators: %d: Anzahl gepruefter Beitraege */
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__("Done: %d posts with videos checked.", DJS_EXTENSIONS_PLUGIN), $offset + count($ids))) . "</p></div>";
    }

    echo "<p>" . esc_html__("Posts whose embedded video no longer exists at the provider, or which the provider does not allow to be embedded. Visitors see a notice instead of the player there.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    echo '<p><a class="button button-primary" href="' . esc_url(wp_nonce_url(add_query_arg("djs_scan", 0, $base), "djs_video_scan")) . '">' . esc_html__("Check all posts with videos now", DJS_EXTENSIONS_PLUGIN) . "</a></p>";

    $posts = get_posts([
        "post_type" => "any",
        "post_status" => "publish",
        "posts_per_page" => 500,
        "meta_key" => "_djs_video_issue", // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        "orderby" => "date",
        "order" => "DESC",
        "no_found_rows" => true,
    ]);
    if (!$posts) {
        echo "<p><strong>" . esc_html__("No posts with unavailable videos are known.", DJS_EXTENSIONS_PLUGIN) . "</strong></p></div>";
        return;
    }
    $labels = ["gone" => __("no longer available", DJS_EXTENSIONS_PLUGIN), "locked" => __("embedding not allowed", DJS_EXTENSIONS_PLUGIN)];
    echo '<table class="widefat striped"><thead><tr><th>' . esc_html__("Post", DJS_EXTENSIONS_PLUGIN) . "</th><th>" . esc_html__("Date", DJS_EXTENSIONS_PLUGIN) . "</th><th>" . esc_html__("Video", DJS_EXTENSIONS_PLUGIN) . "</th></tr></thead><tbody>";
    foreach ($posts as $post) {
        $videos = [];
        foreach (explode("\n", (string) get_post_meta($post->ID, "_djs_video_issue", true)) as $line) {
            $part = explode("|", $line, 3);
            if (count($part) === 3) {
                $videos[] = "<strong>" . esc_html($part[1]) . "</strong> – " . esc_html($labels[$part[0]] ?? $part[0]) . "<br><code>" . esc_html($part[2]) . "</code>";
            }
        }
        $edit = get_edit_post_link($post->ID);
        echo "<tr><td><strong>" . ($edit ? '<a href="' . esc_url($edit) . '">' . esc_html(get_the_title($post)) . "</a>" : esc_html(get_the_title($post))) . '</strong><br><a href="' . esc_url(get_permalink($post)) . '">' . esc_html__("View", DJS_EXTENSIONS_PLUGIN) . "</a></td>"
            . "<td>" . esc_html(get_the_date("", $post)) . "</td><td>" . implode("<br>", $videos) . "</td></tr>"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    echo "</tbody></table></div>";
}
