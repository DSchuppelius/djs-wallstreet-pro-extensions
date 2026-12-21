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

// Uebersicht im Backend (Werkzeuge > Videos pruefen): Beitraege, deren Video bald nicht mehr abrufbar ist, und
// solche, deren Video es beim Anbieter nicht mehr gibt oder die er nicht einbetten laesst. Zu jedem eine fertige
// Suche bei den Anbietern und ein Feld fuer die neue Adresse.
//
// Die Pruefung (video.php, video-facts.php) merkt sich das Ergebnis am Beitrag (_djs_video_issue), im Hintergrund
// und sobald er aufgerufen wird. Wer nicht warten will, startet den Durchlauf ueber alle Beitraege mit Videos -
// in kleinen Schritten, damit kein Aufruf lange auf fremde Server wartet.

const DJS_VIDEO_SCAN_STEP = 8;
const DJS_VIDEO_ADMIN_PAGE = "djs-video-check";
// So viele Tage vor dem Ende seiner Frist steht ein Video in der Liste
const DJS_VIDEO_ENDING_DAYS = 28;
// So viele Beitraege je Seite der Liste
const DJS_VIDEO_LIST_SIZE = 50;

/** Merkt am Beitrag, was mit seinen Videos ist - $issues: Liste aus ["state", "name", "id"]. */
function djs_video_store_issues($post_id, array $issues, $preview = "") {
    $value = "";
    foreach ($issues as $issue) {
        $value .= ($value === "" ? "" : "\n") . $issue["state"] . "|" . $issue["name"] . "|" . $issue["id"];
    }
    $old = (string) get_post_meta($post_id, "_djs_video_issue", true);
    if ($value !== $old) {
        if ($value === "") {
            delete_post_meta($post_id, "_djs_video_issue");
        } else {
            update_post_meta($post_id, "_djs_video_issue", $value);
        }
    }
    if ($preview !== "" && (string) get_post_meta($post_id, "_djs_video_preview", true) !== $preview) {
        update_post_meta($post_id, "_djs_video_preview", $preview);
    }
}

/** Was die Ausgabe des gerade gezeigten Beitrags ueber seine Videos erfahren hat. */
function djs_video_remember(array $issues, $preview = "") {
    $post = get_post();
    if (!$post || $post->post_status !== "publish" || wp_is_post_revision($post)) {
        return;
    }
    djs_video_store_issues($post->ID, $issues, $preview);
    // Fehlt das Video, zu dem Angaben am Beitrag stehen, gelten sie gleich als ueberholt
    $facts = djs_video_post_facts($post->ID);
    foreach ($facts ? $issues : [] as $issue) {
        if ($issue["state"] === "gone" && $issue["id"] === $facts["id"] && $facts["state"] !== "gone") {
            djs_video_store_post_facts($post->ID, ["state" => "gone"] + $facts);
        }
    }
}

/** Was am Beitrag gemerkt ist: [["state", "name", "id"], ...] */
function djs_video_issues($post_id) {
    $issues = [];
    foreach (explode("\n", (string) get_post_meta($post_id, "_djs_video_issue", true)) as $line) {
        $part = explode("|", $line, 3);
        if (count($part) === 3) {
            $issues[] = ["state" => $part[0], "name" => $part[1], "id" => $part[2]];
        }
    }
    return $issues;
}

/** Inhaltstypen, deren Beitraege Videos tragen koennen. */
function djs_video_post_types() {
    return array_values(array_diff(get_post_types(["public" => true]), ["attachment"]));
}

/** SQL-Bedingung: oeffentlicher Beitrag (p), dessen Inhalt nach einem Video aussieht; leer ohne Inhaltstypen. */
function djs_video_content_sql() {
    global $wpdb;
    $types = djs_video_post_types();
    if (!$types) {
        return "";
    }
    $like = [];
    foreach (["youtube.com", "youtu.be", "zdf.de", "[zdf", "3sat.de", "[3sat", "arte.tv", "[arte", "ardmediathek.de", "[ard"] as $needle) {
        $like[] = $wpdb->prepare("p.post_content LIKE %s", "%" . $wpdb->esc_like($needle) . "%");
    }
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    return $wpdb->prepare("p.post_type IN (" . implode(",", array_fill(0, count($types), "%s")) . ")", $types) . " AND (" . implode(" OR ", $like) . ")";
}

/** Beitraege mit Videos, der Reihe nach fuer den Durchlauf. */
function djs_video_scan_ids($offset, $limit) {
    global $wpdb;
    $where = djs_video_content_sql();
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    return $where === "" ? [] : array_map("intval", $wpdb->get_col($wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_status = 'publish' AND $where ORDER BY p.ID LIMIT %d OFFSET %d", (int) $limit, (int) $offset)));
}

add_action("admin_menu", static function () {
    add_management_page(
        __("Check videos", DJS_EXTENSIONS_PLUGIN),
        __("Check videos", DJS_EXTENSIONS_PLUGIN),
        "edit_others_posts",
        DJS_VIDEO_ADMIN_PAGE,
        "djs_video_admin_page"
    );
});

function djs_video_admin_url(array $args = []) {
    return add_query_arg(["page" => DJS_VIDEO_ADMIN_PAGE] + $args, admin_url("tools.php"));
}

/* -------------------------------------------------------------------------
 *  Neue Adressen
 * ---------------------------------------------------------------------- */

/**
 * Setzt in einem Beitrag ein neues Video an die Stelle des alten ($old: "anbieter:kennung"). Liefert true oder eine
 * Fehlermeldung. Der Beitrag bekommt eine Revision - das alte Video laesst sich damit zurueckholen.
 */
function djs_video_admin_replace($post_id, $old, $url) {
    $post = get_post($post_id);
    if (!$post || !current_user_can("edit_post", $post->ID)) {
        return __("You are not allowed to edit this post.", DJS_EXTENSIONS_PLUGIN);
    }
    $new = djs_video_address($url);
    if ($new === null) {
        return __("This is not the address of a video at ZDF, 3sat, ARTE, ARD or YouTube.", DJS_EXTENSIONS_PLUGIN);
    }
    if (djs_video_facts($new["provider"], $new["id"], true)["state"] === "gone") {
        return __("There is no video at this address.", DJS_EXTENSIONS_PLUGIN);
    }
    [$provider, $id] = explode(":", (string) $old, 2) + [1 => ""];
    $content = djs_video_replace($post->post_content, $provider, $id, $url);
    if ($content === null) {
        return __("The old video was not found in the text of the post. Please replace it in the editor.", DJS_EXTENSIONS_PLUGIN);
    }
    // Der uebrige Inhalt bleibt, wie er ist: Ohne unfiltered_html (Administratoren im Netzwerk) naehme WordPress beim
    // Speichern iframes heraus, die schon darin stehen. Das neue Video besteht nur aus geprueften Teilen.
    $filtered = (bool) has_filter("content_save_pre", "wp_filter_post_kses");
    if ($filtered) {
        kses_remove_filters();
    }
    $done = wp_update_post(wp_slash(["ID" => $post->ID, "post_content" => $content]), true);
    if ($filtered) {
        kses_init_filters();
    }
    if (is_wp_error($done)) {
        return $done->get_error_message();
    }
    wp_clear_scheduled_hook("djs_video_check_post", [$post->ID]);
    djs_video_check_post($post->ID, false);
    return true;
}

add_action("admin_post_djs_video_replace", static function () {
    if (!current_user_can("edit_others_posts")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_EXTENSIONS_PLUGIN), 403);
    }
    check_admin_referer("djs_video_replace");
    $posted = isset($_POST["new"]) && is_array($_POST["new"]) ? wp_unslash($_POST["new"]) : [];
    $result = ["done" => 0, "errors" => []];
    foreach ($posted as $post_id => $videos) {
        foreach (is_array($videos) ? $videos : [] as $old => $url) {
            $url = is_string($url) ? trim($url) : "";
            if ($url === "") {
                continue;
            }
            $done = djs_video_admin_replace((int) $post_id, (string) $old, $url);
            if ($done === true) {
                $result["done"]++;
            } else {
                $result["errors"][] = get_the_title((int) $post_id) . ": " . $done;
            }
        }
    }
    set_transient("djs_video_replace_" . get_current_user_id(), $result, MINUTE_IN_SECONDS);
    wp_safe_redirect(djs_video_admin_url(["list" => max(1, absint($_POST["list"] ?? 1))]));
    exit;
});

/* -------------------------------------------------------------------------
 *  Seite
 * ---------------------------------------------------------------------- */

/** Eine Tabelle der Seite. $rows: [["post" => WP_Post, "videos" => [["key", "name", "id", "note"], ...]], ...] */
function djs_video_admin_table(array $rows) { ?>
    <table class="widefat striped djs-video-table">
        <thead>
            <tr>
                <th><?php esc_html_e("Post", DJS_EXTENSIONS_PLUGIN); ?></th>
                <th style="width: 22%"><?php esc_html_e("Video", DJS_EXTENSIONS_PLUGIN); ?></th>
                <th style="width: 9em"><?php esc_html_e("Search for the title", DJS_EXTENSIONS_PLUGIN); ?></th>
                <th style="width: 30%"><?php esc_html_e("New address", DJS_EXTENSIONS_PLUGIN); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row) {
                $post  = $row["post"];
                $title = get_the_title($post);
                $edit  = get_edit_post_link($post->ID);
                foreach ($row["videos"] as $n => $video) { ?>
                    <tr>
                        <td><?php if ($n === 0) { ?>
                            <strong><?php if ($edit) { ?><a href="<?php echo esc_url($edit); ?>"><?php echo esc_html($title); ?></a><?php } else { echo esc_html($title); } ?></strong><br>
                            <?php echo esc_html(get_the_date("", $post)); ?>, <a href="<?php echo esc_url((string) get_permalink($post)); ?>"><?php esc_html_e("View", DJS_EXTENSIONS_PLUGIN); ?></a>
                        <?php } ?></td>
                        <td><strong><?php echo esc_html($video["name"]); ?></strong>, <?php echo esc_html($video["note"]); ?><br><code><?php echo esc_html($video["id"]); ?></code></td>
                        <td><?php foreach (djs_video_searches($title, $video["name"]) as $name => $url) { ?>
                            <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($name); ?></a><br>
                        <?php } ?></td>
                        <td><input type="url" class="widefat" name="new[<?php echo (int) $post->ID; ?>][<?php echo esc_attr($video["key"]); ?>]" placeholder="https://" aria-label="<?php
                            /* translators: %s: title of a post */
                            echo esc_attr(sprintf(__("New address of the video for: %s", DJS_EXTENSIONS_PLUGIN), $title)); ?>"></td>
                    </tr>
                <?php }
            } ?>
        </tbody>
    </table>
<?php }

/** Videos, deren Frist in den naechsten Wochen endet, das naechste Ende zuerst. */
function djs_video_ending_rows() {
    $today = (string) wp_date("Y-m-d");
    $posts = get_posts([
        "post_type" => djs_video_post_types(),
        "post_status" => "publish",
        "posts_per_page" => 200,
        "meta_query" => [["key" => "_djs_video_until", "value" => [$today, (string) wp_date("Y-m-d", time() + DJS_VIDEO_ENDING_DAYS * DAY_IN_SECONDS)], "compare" => "BETWEEN"]], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        "orderby" => "meta_value",
        "order" => "ASC",
        "no_found_rows" => true,
        "suppress_filters" => true,
    ]);
    $rows = [];
    foreach ($posts as $post) {
        $facts = djs_video_post_facts($post->ID);
        if ($facts && $facts["state"] !== "gone") {
            $rows[] = ["post" => $post, "videos" => [[
                "key" => $facts["provider"] . ":" . $facts["id"],
                "name" => $facts["name"],
                "id" => $facts["id"],
                /* translators: %s: date */
                "note" => sprintf(__("available until %s", DJS_EXTENSIONS_PLUGIN), mysql2date((string) get_option("date_format"), $facts["until"] . " 00:00:00")),
            ]]];
        }
    }
    return $rows;
}

function djs_video_admin_page() {
    if (!current_user_can("edit_others_posts")) {
        return;
    }
    echo '<div class="wrap"><h1>' . esc_html__("Check videos", DJS_EXTENSIONS_PLUGIN) . "</h1>";

    // Durchlauf: ein Schritt je Aufruf, die Seite ruft sich selbst mit dem naechsten Schritt auf
    if (isset($_GET["djs_scan"]) && check_admin_referer("djs_video_scan")) {
        $offset = max(0, (int) $_GET["djs_scan"]);
        $ids = djs_video_scan_ids($offset, DJS_VIDEO_SCAN_STEP);
        foreach ($ids as $id) {
            djs_video_check_post($id);
        }
        if (count($ids) === DJS_VIDEO_SCAN_STEP) {
            $next = wp_nonce_url(djs_video_admin_url(["djs_scan" => $offset + DJS_VIDEO_SCAN_STEP]), "djs_video_scan");
            /* translators: %d: Anzahl bereits gepruefter Beitraege */
            echo "<p>" . esc_html(sprintf(__("%d posts checked, continuing …", DJS_EXTENSIONS_PLUGIN), $offset + count($ids))) . "</p>";
            echo '<script>setTimeout(function () { location.href = ' . wp_json_encode(html_entity_decode($next)) . "; }, 300);</script>";
            echo '<noscript><p><a class="button" href="' . esc_url($next) . '">' . esc_html__("Continue", DJS_EXTENSIONS_PLUGIN) . "</a></p></noscript></div>";
            return;
        }
        /* translators: %d: Anzahl gepruefter Beitraege */
        echo '<div class="notice notice-success"><p>' . esc_html(sprintf(__("Done: %d posts with videos checked.", DJS_EXTENSIONS_PLUGIN), $offset + count($ids))) . "</p></div>";
    }

    $result = get_transient("djs_video_replace_" . get_current_user_id());
    if (is_array($result)) {
        delete_transient("djs_video_replace_" . get_current_user_id());
        echo '<div class="notice ' . ($result["errors"] ? "notice-warning" : "notice-success") . '">';
        /* translators: %d: number of videos */
        echo "<p>" . esc_html(sprintf(__("Videos replaced: %d", DJS_EXTENSIONS_PLUGIN), (int) $result["done"])) . "</p>";
        foreach ($result["errors"] as $error) {
            echo "<p>" . esc_html($error) . "</p>";
        }
        echo "</div>";
    }

    echo "<p>" . esc_html__("Videos at ZDF, 3sat, ARTE, ARD and YouTube are checked in the background, each about every two weeks. Visitors see a notice instead of the player if a video no longer exists. Found the video elsewhere? Paste its address and save: it takes the place of the old one, and the previous state stays available as a revision.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    echo '<p><a class="button" href="' . esc_url(wp_nonce_url(djs_video_admin_url(["djs_scan" => 0]), "djs_video_scan")) . '">' . esc_html__("Check all posts with videos now", DJS_EXTENSIONS_PLUGIN) . "</a></p>";

    $due = count(djs_video_due_ids(PHP_INT_MAX));
    if ($due) {
        djs_video_catch_up();
        /* translators: %s: number of posts */
        echo "<p>" . esc_html(sprintf(_n("%s post is waiting for its check. The background goes on every few minutes until it is done.", "%s posts are waiting for their check. The background goes on every few minutes until all are done.", $due, DJS_EXTENSIONS_PLUGIN), number_format_i18n($due))) . "</p>";
    }

    $page  = max(1, absint($_GET["list"] ?? 1));
    $query = new WP_Query([
        "post_type" => djs_video_post_types(),
        "post_status" => "publish",
        "posts_per_page" => DJS_VIDEO_LIST_SIZE,
        "paged" => $page,
        "meta_key" => "_djs_video_issue", // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        "orderby" => ["date" => "DESC", "ID" => "DESC"],
        "suppress_filters" => true,
    ]);
    $labels = ["gone" => __("no longer available", DJS_EXTENSIONS_PLUGIN), "locked" => __("embedding not allowed", DJS_EXTENSIONS_PLUGIN)];
    $keys   = ["ZDF" => "zdf", "3sat" => "3sat", "ARTE" => "arte", "ARD" => "ard", "YouTube" => "youtube"];
    $gone   = [];
    foreach ($query->posts as $post) {
        $videos = [];
        foreach (djs_video_issues($post->ID) as $issue) {
            $videos[] = ["key" => ($keys[$issue["name"]] ?? "") . ":" . $issue["id"], "name" => $issue["name"], "id" => $issue["id"], "note" => $labels[$issue["state"]] ?? $issue["state"]];
        }
        if ($videos) {
            $gone[] = ["post" => $post, "videos" => $videos];
        }
    }
    $ending = $page === 1 ? djs_video_ending_rows() : [];
    if (!$gone && !$ending) {
        echo "<p><strong>" . esc_html__("No posts with unavailable videos are known.", DJS_EXTENSIONS_PLUGIN) . "</strong></p></div>";
        return;
    }

    echo '<form method="post" action="' . esc_url(admin_url("admin-post.php")) . '"><input type="hidden" name="action" value="djs_video_replace"><input type="hidden" name="list" value="' . (int) $page . '">';
    wp_nonce_field("djs_video_replace");
    if ($ending) {
        /* translators: %d: number of posts */
        echo "<h2>" . esc_html(sprintf(__("Ending soon (%d)", DJS_EXTENSIONS_PLUGIN), count($ending))) . "</h2>";
        /* translators: %d: number of weeks */
        echo "<p>" . esc_html(sprintf(__("The broadcaster removes these videos within the next %d weeks.", DJS_EXTENSIONS_PLUGIN), intdiv(DJS_VIDEO_ENDING_DAYS, 7))) . "</p>";
        djs_video_admin_table($ending);
    }
    if ($gone) {
        /* translators: %d: number of posts */
        echo "<h2>" . esc_html(sprintf(__("No longer available (%d)", DJS_EXTENSIONS_PLUGIN), (int) $query->found_posts)) . "</h2>";
        echo "<p>" . esc_html__("Posts whose embedded video no longer exists at the provider, or which the provider does not allow to be embedded.", DJS_EXTENSIONS_PLUGIN) . "</p>";
        djs_video_admin_table($gone);
    }
    submit_button(__("Insert the new addresses", DJS_EXTENSIONS_PLUGIN));
    echo "</form>";
    if ($query->max_num_pages > 1) {
        echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post((string) paginate_links([
            "base" => djs_video_admin_url() . "&list=%#%",
            "format" => "",
            "current" => $page,
            "total" => (int) $query->max_num_pages,
        ])) . "</div></div>";
    }
    echo "</div>";
}
