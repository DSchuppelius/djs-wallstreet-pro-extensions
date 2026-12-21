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
// solche, deren Video es beim Anbieter nicht mehr gibt oder die er nicht einbetten laesst. Zu jedem, was der Hintergrund
// an neuen Adressen gefunden hat (video-finds.php), eine fertige Suche bei den Anbietern und ein Feld fuer die neue
// Adresse. Ein sicherer Fund steht schon im Feld. Eine eigene Liste nennt die Videos bei Facebook: Laufzeit und ob das
// Einbetten gesperrt ist, traegt dort ein Mensch ein - fragen darf dieser Server nicht.
//
// Die Pruefung (video.php, video-facts.php) merkt sich das Ergebnis am Beitrag (_djs_video_issue), im Hintergrund
// und sobald er aufgerufen wird. Wer nicht warten will, startet den Durchlauf ueber alle Beitraege mit Videos -
// in kleinen Schritten, damit kein Aufruf lange auf fremde Server wartet.

const DJS_VIDEO_SCAN_STEP = 8;
const DJS_VIDEO_ADMIN_PAGE = "djs-video-check";
// So viele Tage vor dem Ende seiner Frist steht ein Video in der Liste
const DJS_VIDEO_ENDING_DAYS = 28;
// So viele Beitraege je Seite der Liste; mit gefundenen Adressen weniger, weil alle auf einmal gespeichert werden
const DJS_VIDEO_LIST_SIZE = 50;
const DJS_VIDEO_FOUND_SIZE = 25;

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
    // Fehlt ein Video, zu dem Angaben am Beitrag stehen, gelten sie gleich als ueberholt
    $known = djs_video_parts(djs_video_post_facts($post->ID));
    $gone  = array_column(array_filter($issues, static fn(array $issue): bool => $issue["state"] === "gone"), "id");
    $parts = array_map(static fn(array $facts): array => in_array($facts["id"], $gone, true) ? ["state" => "gone"] + $facts : $facts, $known);
    if ($parts !== $known) {
        djs_video_store_post_facts($post->ID, djs_video_join_parts($parts));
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
    foreach (["youtube.com", "youtu.be", "zdf.de", "[zdf", "3sat.de", "[3sat", "arte.tv", "[arte", "ardmediathek.de", "[ard", "facebook.com", "[facebook"] as $needle) {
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
 * Setzt in einem Beitrag ein neues Video an die Stelle des alten ($old: "anbieter:kennung"). $minutes und $locked: Laufzeit
 * eines Videos bei Facebook und ob dort das Einbetten gesperrt ist. Liefert true oder eine Fehlermeldung. Der Beitrag bekommt
 * eine Revision - das alte Video laesst sich damit zurueckholen.
 */
function djs_video_admin_replace($post_id, $old, $url, $minutes = 0, $locked = false) {
    $post = get_post($post_id);
    if (!$post || !current_user_can("edit_post", $post->ID)) {
        return __("You are not allowed to edit this post.", DJS_EXTENSIONS_PLUGIN);
    }
    $new = djs_video_address($url);
    if ($new === null && preg_match('~^https?://(?:fb\.watch|(?:[a-z0-9-]+\.)?facebook\.com/share)/~i', trim((string) $url))) {
        return __("This is a short address of Facebook. Please open it and take the address of the page that appears: it contains the long number of the video.", DJS_EXTENSIONS_PLUGIN);
    }
    if ($new === null) {
        return __("This is not the address of a video at ZDF, 3sat, ARTE, ARD, YouTube or Facebook.", DJS_EXTENSIONS_PLUGIN);
    }
    // Was der Hintergrund gefunden hat, ist schon geprueft
    $found = in_array($new["provider"] . ":" . $new["id"], array_column(array_merge(...array_values(djs_video_post_finds($post->ID) ?: [[]])), "key"), true);
    if (djs_video_facts($new["provider"], $new["id"], !$found)["state"] === "gone") {
        return __("There is no video at this address.", DJS_EXTENSIONS_PLUGIN);
    }
    [$provider, $id] = explode(":", (string) $old, 2) + [1 => ""];
    $content = djs_video_replace($post->post_content, $provider, $id, $url, $minutes, $locked);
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

/** Was im Text eines Beitrags zu einem Video bei Facebook steht ($key: "facebook:kennung"): minutes und locked; null ohne. */
function djs_video_admin_told(WP_Post $post, $key) {
    foreach (str_starts_with((string) $key, "facebook:") ? djs_video_find($post->post_content) : [] as $video) {
        if ($video["provider"] . ":" . $video["id"] === $key) {
            return ["minutes" => intdiv($video["seconds"], MINUTE_IN_SECONDS), "locked" => $video["locked"]];
        }
    }
    return null;
}

add_action("admin_post_djs_video_replace", static function () {
    if (!current_user_can("edit_others_posts")) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_EXTENSIONS_PLUGIN), 403);
    }
    check_admin_referer("djs_video_replace");
    $posted = isset($_POST["new"]) && is_array($_POST["new"]) ? wp_unslash($_POST["new"]) : [];
    $refuse = isset($_POST["refuse"]) && is_array($_POST["refuse"]) ? wp_unslash($_POST["refuse"]) : [];
    $length = isset($_POST["minutes"]) && is_array($_POST["minutes"]) ? wp_unslash($_POST["minutes"]) : [];
    $closed = isset($_POST["locked"]) && is_array($_POST["locked"]) ? wp_unslash($_POST["locked"]) : [];
    $result = ["done" => 0, "told" => 0, "refused" => 0, "errors" => []];
    foreach ($posted as $post_id => $videos) {
        foreach (is_array($videos) ? $videos : [] as $old => $url) {
            $url = is_string($url) ? trim($url) : "";
            if (!empty($refuse[$post_id][$old]) && current_user_can("edit_post", (int) $post_id)) {
                djs_video_refuse_finds((int) $post_id, (string) $old);
                $result["refused"]++;
                continue;
            }
            $minutes = $length[$post_id][$old] ?? 0;
            $told    = ["minutes" => is_scalar($minutes) ? min(1440, absint($minutes)) : 0, "locked" => !empty($closed[$post_id][$old])];
            $count   = "done";
            if ($url === "") {
                // Dasselbe Video bei Facebook, nur die Angaben dazu sind andere
                $post = get_post((int) $post_id);
                $now  = $post ? djs_video_admin_told($post, (string) $old) : null;
                if ($now === null || !isset($length[$post_id][$old]) || $now === $told) {
                    continue;
                }
                $url   = djs_video_link("facebook", substr((string) $old, strlen("facebook:")));
                $count = "told";
            }
            $done = djs_video_admin_replace((int) $post_id, (string) $old, $url, $told["minutes"], $told["locked"]);
            if ($done === true) {
                $result[$count]++;
            } else {
                $result["errors"][] = get_the_title((int) $post_id) . ": " . $done;
            }
        }
    }
    set_transient("djs_video_replace_" . get_current_user_id(), $result, MINUTE_IN_SECONDS);
    wp_safe_redirect(djs_video_admin_url(["show" => sanitize_key($_POST["show"] ?? ""), "list" => max(1, absint($_POST["list"] ?? 1))]));
    exit;
});

/** Wer den Schluessel fuer YouTube eintragen darf: Er gilt fuer alle Websites des Netzwerks. */
function djs_video_can_set_key() {
    return !defined("DJS_YOUTUBE_API_KEY") && current_user_can(is_multisite() ? "manage_network_options" : "manage_options");
}

add_action("admin_post_djs_video_key", static function () {
    if (!djs_video_can_set_key()) {
        wp_die(esc_html__("You are not allowed to do this.", DJS_EXTENSIONS_PLUGIN), 403);
    }
    check_admin_referer("djs_video_key");
    $key = preg_replace('~[^A-Za-z0-9_-]~', "", (string) wp_unslash($_POST["key"] ?? ""));
    if (!empty($_POST["remove"])) {
        delete_site_option(DJS_VIDEO_YOUTUBE_KEY);
    } elseif ($key !== "") {
        update_site_option(DJS_VIDEO_YOUTUBE_KEY, $key);
        // Wofuer die Mediatheken nichts Sicheres hatten, ist jetzt gleich bei YouTube zu suchen
        djs_video_search_again();
    }
    delete_site_transient("djs_video_youtube_pause");
    wp_safe_redirect(djs_video_admin_url() . "#djs-video-youtube");
    exit;
});

/* -------------------------------------------------------------------------
 *  Seite
 * ---------------------------------------------------------------------- */

/** Was zu einem Video gefunden ist: Titel mit Link zum Ansehen, Kanal, Laufzeit, Frist und der Knopf fuer das Feld. */
function djs_video_admin_finds(array $finds, $post_id, $key) { ?>
    <ul class="djs-video-finds">
        <?php foreach ($finds as $find) {
            $facts = [
                $find["source"],
                /* translators: %s: number of minutes */
                $find["seconds"] ? sprintf(__("%s min", DJS_EXTENSIONS_PLUGIN), number_format_i18n(max(1, round($find["seconds"] / 60)))) : "",
                /* translators: %s: date */
                $find["until"] !== "" ? sprintf(__("available until %s", DJS_EXTENSIONS_PLUGIN), mysql2date((string) get_option("date_format"), $find["until"] . " 00:00:00")) : "",
                $find["locked"] ? __("only a link, embedding is not allowed", DJS_EXTENSIONS_PLUGIN) : "",
            ]; ?>
            <li>
                <a href="<?php echo esc_url($find["url"]); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($find["title"]); ?></a><br>
                <?php echo esc_html(implode(", ", array_filter($facts))); ?>
                <button type="button" class="button-link hide-if-no-js" data-djs-video-take="<?php echo esc_url($find["url"]); ?>"><?php esc_html_e("Use this address", DJS_EXTENSIONS_PLUGIN); ?></button>
            </li>
        <?php } ?>
    </ul>
    <label><input type="checkbox" name="refuse[<?php echo (int) $post_id; ?>][<?php echo esc_attr($key); ?>]" value="1"> <?php esc_html_e("None of them fits", DJS_EXTENSIONS_PLUGIN); ?></label>
<?php }

/**
 * Was bei Facebook nur ein Mensch sieht. $told: djs_video_admin_told() des bisherigen Videos; ohne steht die Zeile erst da,
 * wenn im Feld eine Adresse von Facebook steht (Skript der Seite).
 */
function djs_video_admin_facebook($post_id, $key, $told) {
    $field = "[" . (int) $post_id . "][" . $key . "]"; ?>
    <div class="djs-video-facebook<?php echo $told === null ? " hide-if-js" : ""; ?>"<?php echo $told === null ? "" : " data-djs-told"; ?>>
        <label><?php esc_html_e("Running time in minutes (Facebook does not tell it)", DJS_EXTENSIONS_PLUGIN); ?>
            <input type="number" class="small-text" name="<?php echo esc_attr("minutes" . $field); ?>" value="<?php echo !empty($told["minutes"]) ? (int) $told["minutes"] : ""; ?>" min="1" max="1440" step="1" inputmode="numeric"></label>
        <label><input type="checkbox" name="<?php echo esc_attr("locked" . $field); ?>" value="1"<?php checked(!empty($told["locked"])); ?>> <?php esc_html_e("Facebook does not allow embedding: show a link instead of the player", DJS_EXTENSIONS_PLUGIN); ?></label>
    </div>
<?php }

/** Eine Tabelle der Seite. $rows: [["post" => WP_Post, "videos" => [["key", "name", "id", "note", "runs", "link"], ...]], ...] */
function djs_video_admin_table(array $rows) { ?>
    <table class="widefat striped djs-video-table">
        <thead>
            <tr>
                <th><?php esc_html_e("Post", DJS_EXTENSIONS_PLUGIN); ?></th>
                <th style="width: 20%"><?php esc_html_e("Video", DJS_EXTENSIONS_PLUGIN); ?></th>
                <th style="width: 8em"><?php esc_html_e("Search for the title", DJS_EXTENSIONS_PLUGIN); ?></th>
                <th style="width: 42%"><?php esc_html_e("New address", DJS_EXTENSIONS_PLUGIN); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row) {
                $post  = $row["post"];
                $title = get_the_title($post);
                $edit  = get_edit_post_link($post->ID);
                $finds = djs_video_post_finds($post->ID);
                foreach ($row["videos"] as $n => $video) { ?>
                    <tr>
                        <td><?php if ($n === 0) { ?>
                            <strong><?php if ($edit) { ?><a href="<?php echo esc_url($edit); ?>"><?php echo esc_html($title); ?></a><?php } else { echo esc_html($title); } ?></strong><br>
                            <?php echo esc_html(get_the_date("", $post)); ?>, <a href="<?php echo esc_url((string) get_permalink($post)); ?>"><?php esc_html_e("View", DJS_EXTENSIONS_PLUGIN); ?></a>
                        <?php } ?></td>
                        <td><strong><?php echo esc_html($video["name"]); ?></strong>, <?php echo esc_html($video["note"]); ?><br><code><?php echo esc_html($video["id"]); ?></code><?php if (!empty($video["link"])) { ?><br><a href="<?php echo esc_url($video["link"]); ?>" target="_blank" rel="noopener noreferrer"><?php
                            /* translators: %s: name of a provider, e.g. ZDF or YouTube */
                            echo esc_html(sprintf(__("Watch at %s", DJS_EXTENSIONS_PLUGIN), $video["name"])); ?></a><?php } ?></td>
                        <td><?php foreach (djs_video_searches($title, $video["name"]) + ["Facebook" => "https://www.facebook.com/search/videos/?q=" . rawurlencode(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, "UTF-8"))] as $name => $url) { ?>
                            <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($name); ?></a><br>
                        <?php } ?></td>
                        <td><?php
                            $found = $finds[$video["key"]] ?? [];
                            // Laeuft das alte Video noch, hat das neue Zeit
                            $sure  = $found && $found[0]["sure"] && empty($video["runs"]) ? $found[0]["url"] : "";
                            if ($found) {
                                djs_video_admin_finds($found, $post->ID, $video["key"]);
                            } ?>
                            <input type="url" class="widefat" name="new[<?php echo (int) $post->ID; ?>][<?php echo esc_attr($video["key"]); ?>]" value="<?php echo esc_url($sure); ?>" placeholder="https://" aria-label="<?php
                            /* translators: %s: title of a post */
                            echo esc_attr(sprintf(__("New address of the video for: %s", DJS_EXTENSIONS_PLUGIN), $title)); ?>">
                            <?php djs_video_admin_facebook($post->ID, $video["key"], djs_video_admin_told($post, $video["key"])); ?></td>
                    </tr>
                <?php }
            } ?>
        </tbody>
    </table>
<?php }

/** Die Listen der Seite: [Name => Abfrage der Beitraege]. */
function djs_video_admin_lists() {
    // phpcs:disable WordPress.DB.SlowDBQuery
    $base = ["post_type" => djs_video_post_types(), "post_status" => "publish", "suppress_filters" => true];
    $last = (string) wp_date("Y-m-d", time() + DJS_VIDEO_ENDING_DAYS * DAY_IN_SECONDS);
    return [
        // Sichere Funde zuerst
        "found"  => $base + ["meta_key" => "_djs_video_found", "orderby" => ["meta_value_num" => "DESC", "date" => "DESC", "ID" => "DESC"], "posts_per_page" => DJS_VIDEO_FOUND_SIZE],
        "gone"   => $base + ["meta_key" => "_djs_video_issue", "orderby" => ["date" => "DESC", "ID" => "DESC"], "posts_per_page" => DJS_VIDEO_LIST_SIZE],
        // Das naechste Ende zuerst
        "ending" => $base + ["meta_query" => [["key" => "_djs_video_until", "value" => [(string) wp_date("Y-m-d"), $last], "compare" => "BETWEEN"]], "orderby" => "meta_value", "order" => "ASC", "posts_per_page" => DJS_VIDEO_LIST_SIZE],
        "facebook" => $base + ["meta_query" => [["key" => "_djs_video_facts", "value" => '"provider":"facebook"', "compare" => "LIKE"]], "orderby" => ["date" => "DESC", "ID" => "DESC"], "posts_per_page" => DJS_VIDEO_LIST_SIZE],
    ];
    // phpcs:enable WordPress.DB.SlowDBQuery
}

/**
 * Die Videos eines Beitrags fuer eine Liste: die verschwundenen und gesperrten, die mit naher Frist (runs: es laeuft noch),
 * die, fuer die etwas gefunden ist, oder die bei Facebook.
 */
function djs_video_admin_videos(WP_Post $post, $show) {
    $labels = ["gone" => __("no longer available", DJS_EXTENSIONS_PLUGIN), "locked" => __("embedding not allowed", DJS_EXTENSIONS_PLUGIN)];
    $keys   = ["ZDF" => "zdf", "3sat" => "3sat", "ARTE" => "arte", "ARD" => "ard", "YouTube" => "youtube", "Facebook" => "facebook"];
    $videos = [];
    if ($show === "facebook") {
        foreach (djs_video_parts(djs_video_post_facts($post->ID)) as $facts) {
            if ($facts["provider"] === "facebook") {
                /* translators: %s: number of minutes */
                $length   = $facts["seconds"] ? sprintf(__("%s min", DJS_EXTENSIONS_PLUGIN), number_format_i18n(max(1, round($facts["seconds"] / 60)))) : __("no running time", DJS_EXTENSIONS_PLUGIN);
                $videos[] = ["key" => "facebook:" . $facts["id"], "name" => $facts["name"], "id" => $facts["id"], "note" => $length . ($facts["state"] === "locked" ? ", " . $labels["locked"] : ""), "runs" => true, "link" => $facts["link"]];
            }
        }
        return $videos;
    }
    foreach ($show === "ending" ? [] : djs_video_issues($post->ID) as $issue) {
        $key          = ($keys[$issue["name"]] ?? "") . ":" . $issue["id"];
        $videos[$key] = ["key" => $key, "name" => $issue["name"], "id" => $issue["id"], "note" => $labels[$issue["state"]] ?? $issue["state"], "runs" => false];
    }
    $last = (string) wp_date("Y-m-d", time() + DJS_VIDEO_ENDING_DAYS * DAY_IN_SECONDS);
    foreach ($show === "gone" ? [] : djs_video_parts(djs_video_post_facts($post->ID)) as $facts) {
        $key = $facts["provider"] . ":" . $facts["id"];
        if ($facts["state"] !== "gone" && ($facts["until"] ?? "") !== "" && $facts["until"] <= $last && !isset($videos[$key])) {
            /* translators: %s: date */
            $note         = sprintf(__("available until %s", DJS_EXTENSIONS_PLUGIN), mysql2date((string) get_option("date_format"), $facts["until"] . " 00:00:00"));
            $videos[$key] = ["key" => $key, "name" => $facts["name"], "id" => $facts["id"], "note" => $note, "runs" => true];
        }
    }
    return array_values($show === "found" ? array_intersect_key($videos, djs_video_post_finds($post->ID)) : $videos);
}

/** Der Abschnitt fuer den Schluessel der YouTube Data API. */
function djs_video_admin_key() {
    $has   = djs_video_youtube_key() !== "";
    $pause = (int) get_site_transient("djs_video_youtube_pause");
    if (!$has && !djs_video_can_set_key()) {
        return;
    }
    echo '<h2 id="djs-video-youtube">' . esc_html__("Search at YouTube", DJS_EXTENSIONS_PLUGIN) . "</h2>";
    echo "<p>" . esc_html__("New addresses are searched for in the media libraries of ARD, ZDF, 3sat and ARTE (directory: MediathekViewWeb). Broadcasters also upload many documentaries to YouTube again, ARTE above all. YouTube only answers such a search with an access key of your own, which is free. Only channels from which a video is already shown on this website are considered.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    if ($has) {
        echo "<p><strong>" . esc_html($pause === 400
            ? __("YouTube does not accept the key. Please check it.", DJS_EXTENSIONS_PLUGIN)
            : ($pause ? __("YouTube is taking a break: the queries of the day are used up, or the key may not use this interface. The search goes on by itself.", DJS_EXTENSIONS_PLUGIN)
                : __("A key is stored, the search includes YouTube.", DJS_EXTENSIONS_PLUGIN))) . "</strong></p>";
    }
    if (!djs_video_can_set_key()) {
        return;
    }
    if (!$has) {
        echo '<p>' . wp_kses(sprintf(
            /* translators: %s: address of the Google Cloud Console */
            __('How to get the key: open the <a href="%s" target="_blank" rel="noopener noreferrer">Google Cloud Console</a>, create a project, enable “YouTube Data API v3”, then create an API key under “Credentials” and limit it to this interface.', DJS_EXTENSIONS_PLUGIN),
            "https://console.cloud.google.com/apis/library/youtube.googleapis.com"
        ), ["a" => ["href" => true, "target" => true, "rel" => true]]) . "</p>";
    }
    echo '<form method="post" action="' . esc_url(admin_url("admin-post.php")) . '"><input type="hidden" name="action" value="djs_video_key">';
    wp_nonce_field("djs_video_key");
    echo '<p><label for="djs-video-key">' . esc_html__("Key for the YouTube Data API", DJS_EXTENSIONS_PLUGIN) . '</label><br><input type="password" id="djs-video-key" name="key" class="regular-text" autocomplete="off" spellcheck="false"> ';
    echo '<button class="button">' . esc_html__("Save key", DJS_EXTENSIONS_PLUGIN) . "</button>";
    if ($has) {
        echo ' <button class="button-link button-link-delete" name="remove" value="1">' . esc_html__("Remove key", DJS_EXTENSIONS_PLUGIN) . "</button>";
    }
    echo "</p></form>";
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
        // "Ersetzt: 0" sagt nur etwas, wenn auch sonst nichts gespeichert ist
        if ($result["done"] || empty($result["told"])) {
            /* translators: %d: number of videos */
            echo "<p>" . esc_html(sprintf(__("Videos replaced: %d", DJS_EXTENSIONS_PLUGIN), (int) $result["done"])) . "</p>";
        }
        if (!empty($result["told"])) {
            /* translators: %d: number of videos */
            echo "<p>" . esc_html(sprintf(__("Details saved: %d", DJS_EXTENSIONS_PLUGIN), (int) $result["told"])) . "</p>";
        }
        if (!empty($result["refused"])) {
            /* translators: %d: number of videos */
            echo "<p>" . esc_html(sprintf(__("Suggestions refused: %d", DJS_EXTENSIONS_PLUGIN), (int) $result["refused"])) . "</p>";
        }
        foreach ($result["errors"] as $error) {
            echo "<p>" . esc_html($error) . "</p>";
        }
        echo "</div>";
    }

    echo "<p>" . esc_html__("Videos at ZDF, 3sat, ARTE, ARD and YouTube are checked in the background, each about every two weeks. Visitors see a notice instead of the player if a video no longer exists. For a video that is gone, the background searches once a week for a new upload. Look at the suggestion and save, or paste an address you found yourself: it takes the place of the old one, and the previous state stays available as a revision.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    echo "<p>" . esc_html__("Videos at Facebook can be inserted as well. Facebook does not allow automatic queries: whether such a video still exists and how long it is only you can see.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    echo '<p><a class="button" href="' . esc_url(wp_nonce_url(djs_video_admin_url(["djs_scan" => 0]), "djs_video_scan")) . '">' . esc_html__("Check all posts with videos now", DJS_EXTENSIONS_PLUGIN) . "</a></p>";

    $due = count(djs_video_due_ids(PHP_INT_MAX));
    if ($due) {
        djs_video_catch_up();
        /* translators: %s: number of posts */
        echo "<p>" . esc_html(sprintf(_n("%s post is waiting for its check. The background goes on every few minutes until it is done.", "%s posts are waiting for their check. The background goes on every few minutes until all are done.", $due, DJS_EXTENSIONS_PLUGIN), number_format_i18n($due))) . "</p>";
    }

    $search = count(djs_video_find_due_ids(PHP_INT_MAX));
    if ($search) {
        djs_video_find_next();
        /* translators: %s: number of posts */
        echo "<p>" . esc_html(sprintf(_n("The search for a new address is still open for %s post.", "The search for new addresses is still open for %s posts.", $search, DJS_EXTENSIONS_PLUGIN), number_format_i18n($search))) . "</p>";
    }

    $lists = djs_video_admin_lists();
    $total = array_map(static fn(array $args): int => (int) (new WP_Query(["posts_per_page" => 1, "fields" => "ids"] + $args))->found_posts, $lists);
    $names = [
        "found"  => __("New address found", DJS_EXTENSIONS_PLUGIN),
        "gone"   => __("No longer available", DJS_EXTENSIONS_PLUGIN),
        "ending" => __("Ending soon", DJS_EXTENSIONS_PLUGIN),
        "facebook" => __("At Facebook", DJS_EXTENSIONS_PLUGIN),
    ];
    $filled = array_keys(array_filter($total));
    if (!$filled) {
        echo "<p><strong>" . esc_html__("No posts with unavailable videos are known.", DJS_EXTENSIONS_PLUGIN) . "</strong></p>";
        djs_video_admin_key();
        echo "</div>";
        return;
    }
    $show = in_array($_GET["show"] ?? "", $filled, true) ? (string) $_GET["show"] : $filled[0];
    echo '<ul class="subsubsub">';
    foreach ($filled as $n => $name) {
        echo ($n ? " | " : "") . '<li><a href="' . esc_url(djs_video_admin_url(["show" => $name])) . '"' . ($name === $show ? ' class="current" aria-current="page"' : "") . ">"
            . esc_html($names[$name]) . ' <span class="count">(' . esc_html(number_format_i18n($total[$name])) . ")</span></a></li>";
    }
    echo '</ul><br class="clear">';

    // Nach dem Speichern kann die letzte Seite leer sein
    $size  = $lists[$show]["posts_per_page"];
    $page  = min(max(1, absint($_GET["list"] ?? 1)), (int) ceil($total[$show] / $size));
    $query = new WP_Query(["paged" => $page] + $lists[$show]);
    $rows  = [];
    foreach ($query->posts as $post) {
        $videos = djs_video_admin_videos($post, $show);
        if ($videos) {
            $rows[] = ["post" => $post, "videos" => $videos];
        }
    }
    echo '<form method="post" action="' . esc_url(admin_url("admin-post.php")) . '" id="djs-video-form"><input type="hidden" name="action" value="djs_video_replace">'
        . '<input type="hidden" name="show" value="' . esc_attr($show) . '"><input type="hidden" name="list" value="' . (int) $page . '">';
    wp_nonce_field("djs_video_replace");
    echo "<p>" . esc_html(match ($show) {
        "found"  => __("The background found these new uploads. If the title clearly matches, the address is already in the field; please look at the others yourself.", DJS_EXTENSIONS_PLUGIN),
        /* translators: %d: number of weeks */
        "ending" => sprintf(__("The broadcaster removes these videos within the next %d weeks.", DJS_EXTENSIONS_PLUGIN), intdiv(DJS_VIDEO_ENDING_DAYS, 7)),
        "facebook" => __("Please look at these videos yourself now and then and enter what Facebook does not tell. If the player on your page says that the video cannot be embedded, tick the box: visitors then get a link to Facebook, without having to agree to external content first.", DJS_EXTENSIONS_PLUGIN),
        default  => __("Posts whose embedded video no longer exists at the provider, or which the provider does not allow to be embedded.", DJS_EXTENSIONS_PLUGIN),
    }) . "</p>";
    if ($show === "found") {
        echo '<p class="hide-if-no-js"><button type="button" class="button" data-djs-video-all>' . esc_html__("Enter the first suggestion everywhere", DJS_EXTENSIONS_PLUGIN) . "</button></p>";
    }
    djs_video_admin_table($rows);
    submit_button($show === "facebook" ? __("Save", DJS_EXTENSIONS_PLUGIN) : __("Insert the new addresses", DJS_EXTENSIONS_PLUGIN));
    echo "</form>";
    if ($query->max_num_pages > 1) {
        echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post((string) paginate_links([
            "base" => djs_video_admin_url(["show" => $show]) . "&list=%#%",
            "format" => "",
            "current" => $page,
            "total" => (int) $query->max_num_pages,
        ])) . "</div></div>";
    }
    djs_video_admin_key();
    // Ein Vorschlag kommt auf Knopfdruck ins Feld; wer alle ablehnt, will auch das Feld leer
    ?>
    <style>
        .djs-video-finds { margin: 0 0 6px; }
        .djs-video-finds li { margin-bottom: 8px; }
        .djs-video-table label { display: block; margin-bottom: 8px; }
        .djs-video-table .djs-video-facebook { margin-top: 8px; }
        .djs-video-table .djs-video-facebook label:last-child { margin-bottom: 0; }
        .djs-video-table code { overflow-wrap: anywhere; }
        @media (max-width: 782px) {
            .djs-video-table thead { display: none; }
            .djs-video-table tr, .djs-video-table td { display: block; }
            .djs-video-table td { padding-block: 4px; }
            .djs-video-table td:first-child { padding-top: 12px; }
            .djs-video-table td:last-child { padding-bottom: 16px; }
        }
    </style>
    <script>
        (function (form) {
            var field = function (node) { return node.closest("td").querySelector("input[type=url]"); };
            var refuse = function (node) { return node.closest("td").querySelector("input[name^=refuse]"); };
            // Laufzeit und Sperre sind nur bei Facebook einzutragen: beim neuen Video oder, ohne neue Adresse, beim alten
            var facebook = function (node) {
                var box = node.closest("td").querySelector(".djs-video-facebook"), value = node.value.trim();
                box.classList.toggle("hide-if-js", value ? !/^https?:\/\/([\w-]+\.)?facebook\.com\//i.test(value) : !("djsTold" in box.dataset));
            };
            form.addEventListener("input", function (event) {
                if (event.target.type === "url") facebook(event.target);
            });
            form.querySelectorAll("input[type=url]").forEach(facebook);
            form.addEventListener("click", function (event) {
                var take = event.target.closest("[data-djs-video-take]");
                if (take) {
                    field(take).value = take.dataset.djsVideoTake;
                    refuse(take).checked = false;
                    field(take).focus();
                } else if (event.target.closest("[data-djs-video-all]")) {
                    form.querySelectorAll(".djs-video-finds").forEach(function (list) {
                        var refused = refuse(list).checked;
                        if (!refused && !field(list).value) field(list).value = list.querySelector("[data-djs-video-take]").dataset.djsVideoTake;
                    });
                }
            });
            form.addEventListener("change", function (event) {
                if (event.target === refuse(event.target) && event.target.checked) field(event.target).value = "";
            });
        })(document.getElementById("djs-video-form"));
    </script>
    <?php
    echo "</div>";
}
