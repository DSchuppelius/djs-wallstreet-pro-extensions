<?php
/*
 * Created on   : Tue Dec 08 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : stats-network.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Besucherstatistik fuer alle Seiten eines Netzwerks schalten:
// Netzwerkverwaltung > Einstellungen > Besucherstatistik.
//
// Die Einstellungen bleiben je Seite gespeichert (stats.php) - diese Seite schreibt sie nur fuer
// mehrere Seiten auf einmal: je Seite ein Haken "erfassen", dazu auf Wunsch Frist, "nicht
// verfolgen" und Land fuer alle. Tabellen und taeglicher Termin entstehen beim naechsten Aufruf
// der jeweiligen Seite von selbst. Neue Seiten des Netzwerks kommen ausgeschaltet dazu.

function djs_stats_network_settings_url(): string {
    return network_admin_url("settings.php?page=djs-stats-network-settings");
}

function djs_stats_network_sites(): array {
    return get_sites(["number" => 500, "deleted" => 0, "archived" => 0, "spam" => 0, "orderby" => "id"]);
}

add_action("network_admin_menu", static function (): void {
    $hook = add_submenu_page(
        "settings.php",
        __("Visitor statistics", DJS_EXTENSIONS_PLUGIN),
        __("Visitor statistics", DJS_EXTENSIONS_PLUGIN),
        "manage_network_options",
        "djs-stats-network-settings",
        "djs_stats_network_settings_page"
    );
    $GLOBALS["djs_stats_hooks"][] = $hook;
    add_action("load-" . $hook, "djs_stats_network_settings_save");
});

function djs_stats_network_settings_save(): void {
    if (!isset($_POST["djs_stats_network"]) || !current_user_can("manage_network_options") || !check_admin_referer("djs_stats_network_settings")) {
        return;
    }
    // Jetpack-Zahlen aller Seiten uebernehmen - jede Seite mit ihrer eigenen Verbindung
    if (isset($_POST["djs_stats_jetpack"])) {
        djs_stats_jetpack_job_start(array_map(static fn($site): int => (int) $site->blog_id, djs_stats_network_sites()), djs_stats_network_settings_url(), true);
    }
    $enabled = array_map("absint", (array) wp_unslash($_POST["sites"] ?? []));
    $retention = max(7, min(3650, absint($_POST["retention"] ?? 400)));
    $dnt = !empty($_POST["dnt"]);
    $with_geo = !empty($_POST["geo"]);
    // Gemeinsame Werte gelten mit dem Haken - und auch ohne ihn, sobald einer von ihnen gegenueber
    // der Anzeige geaendert wurde: sonst ginge eine eingetragene Frist stillschweigend verloren.
    $shown = (string) wp_unslash($_POST["shown"] ?? "");
    $shared = !empty($_POST["shared"]) || ($shown !== "" && $shown !== $retention . "|" . (int) $dnt . "|" . (int) $with_geo);
    $geo = false;
    foreach (djs_stats_network_sites() as $site) {
        $blog_id = (int) $site->blog_id;
        $settings = djs_stats_settings($blog_id);
        $settings["enabled"] = in_array($blog_id, $enabled, true);
        if ($shared) {
            $settings["retention"] = $retention;
            $settings["dnt"] = $dnt;
            $settings["geo"] = $with_geo;
        }
        $geo = $geo || ($settings["enabled"] && $settings["geo"]);
        update_blog_option($blog_id, DJS_STATS_OPTION, $settings);
    }
    $notice = "saved";
    if ($geo && !djs_stats_geo_ready()) {
        $notice = djs_stats_geo_update(true) === "" ? "saved" : "geo-failed";
    }
    wp_safe_redirect(add_query_arg("djs_notice", $notice, djs_stats_network_settings_url()));
    exit;
}

function djs_stats_network_settings_page(): void {
    if (!current_user_can("manage_network_options")) {
        return;
    }
    $sites = djs_stats_network_sites();
    echo '<div class="wrap djs-stats"><h1>' . esc_html__("Visitor statistics", DJS_EXTENSIONS_PLUGIN) . "</h1>";
    djs_stats_admin_notice();
    echo '<form method="post" class="djs-stats__settings"><input type="hidden" name="djs_stats_network" value="1">';
    wp_nonce_field("djs_stats_network_settings");
    echo "<h2>" . esc_html__("Record visits on these sites", DJS_EXTENSIONS_PLUGIN) . "</h2>";
    echo '<p class="description">' . esc_html__("Without cookies and without third parties. Each site that records visits needs the recording in its privacy policy - a suggested text is in the site's backend under Settings > Privacy > Policy guide. Sites added to the network later start switched off.", DJS_EXTENSIONS_PLUGIN) . "</p>";
    echo '<p><button type="button" class="button" onclick="this.form.querySelectorAll(\'input[name=&quot;sites[]&quot;]\').forEach(function (box) { box.checked = true; })">' . esc_html__("Select all", DJS_EXTENSIONS_PLUGIN) . '</button> ';
    echo '<button type="button" class="button" onclick="this.form.querySelectorAll(\'input[name=&quot;sites[]&quot;]\').forEach(function (box) { box.checked = false; })">' . esc_html__("Select none", DJS_EXTENSIONS_PLUGIN) . "</button></p>";
    echo '<table class="djs-stats__table"><thead><tr><th>' . esc_html__("Site", DJS_EXTENSIONS_PLUGIN) . "</th><th>" . esc_html__("Delete visits after", DJS_EXTENSIONS_PLUGIN) . "</th><th>" . esc_html__("Country", DJS_EXTENSIONS_PLUGIN) . "</th><th>" . esc_html__("Do Not Track", DJS_EXTENSIONS_PLUGIN) . "</th><th></th></tr></thead><tbody>";
    $yes = __("yes", DJS_EXTENSIONS_PLUGIN);
    $no = __("no", DJS_EXTENSIONS_PLUGIN);
    foreach ($sites as $site) {
        $blog_id = (int) $site->blog_id;
        $settings = djs_stats_settings($blog_id);
        $name = $site->domain . ($site->path !== "/" ? untrailingslashit($site->path) : "");
        echo '<tr><td><label><input type="checkbox" name="sites[]" value="' . esc_attr((string) $blog_id) . '"' . checked($settings["enabled"], true, false) . "> " . esc_html($name) . "</label></td>";
        /* translators: %d: Anzahl Tage */
        echo "<td>" . esc_html(sprintf(__("%d days", DJS_EXTENSIONS_PLUGIN), $settings["retention"])) . "</td><td>" . esc_html($settings["geo"] ? $yes : $no) . "</td><td>" . esc_html($settings["dnt"] ? __("respected", DJS_EXTENSIONS_PLUGIN) : __("ignored", DJS_EXTENSIONS_PLUGIN)) . "</td>";
        echo '<td><a href="' . esc_url(get_admin_url($blog_id, "options-general.php?page=djs-stats-settings")) . '">' . esc_html__("Settings of the site", DJS_EXTENSIONS_PLUGIN) . "</a></td></tr>";
    }
    echo "</tbody></table>";

    // gemeinsame Werte - Vorgabe sind die der Hauptseite
    $main = djs_stats_settings(get_main_site_id());
    echo "<h2>" . esc_html__("The same settings for all sites", DJS_EXTENSIONS_PLUGIN) . "</h2>";
    echo '<input type="hidden" name="shown" value="' . esc_attr($main["retention"] . "|" . (int) $main["dnt"] . "|" . (int) $main["geo"]) . '">';
    echo '<p><label><input type="checkbox" name="shared" value="1"> ' . esc_html__("Apply the following settings to all sites (otherwise each site keeps its own)", DJS_EXTENSIONS_PLUGIN) . "</label></p>";
    echo '<p><label><input type="checkbox" name="dnt" value="1" onchange="this.form.elements.shared.checked = true"' . checked($main["dnt"], true, false) . "> " . esc_html__("Do not record browsers that send \"Do Not Track\" or \"Global Privacy Control\"", DJS_EXTENSIONS_PLUGIN) . "</label></p>";
    echo '<p><label><input type="checkbox" name="geo" value="1" onchange="this.form.elements.shared.checked = true"' . checked($main["geo"], true, false) . "> " . esc_html__("Determine the visitor's country", DJS_EXTENSIONS_PLUGIN) . "</label></p>";
    echo '<p><label>' . esc_html__("Delete visits after", DJS_EXTENSIONS_PLUGIN) . ' <input type="number" name="retention" min="7" max="3650" class="small-text" onchange="this.form.elements.shared.checked = true" oninput="this.form.elements.shared.checked = true" value="' . esc_attr((string) $main["retention"]) . '"> ' . esc_html__("days", DJS_EXTENSIONS_PLUGIN) . "</label></p>";
    echo '<p><button class="button button-primary">' . esc_html__("Save settings", DJS_EXTENSIONS_PLUGIN) . "</button> ";
    echo '<a class="button" href="' . esc_url(network_admin_url("index.php?page=djs-stats-network")) . '">' . esc_html__("To the evaluation", DJS_EXTENSIONS_PLUGIN) . "</a></p>";
    if (class_exists("Automattic\\Jetpack\\Stats\\WPCOM_Stats")) {
        echo "<h2>" . esc_html__("Take over figures from Jetpack", DJS_EXTENSIONS_PLUGIN) . "</h2>";
        echo '<p class="description">' . esc_html(djs_stats_jetpack_import_text()) . " " . esc_html__("Here for all sites of the network at once, including those on which these statistics are switched off.", DJS_EXTENSIONS_PLUGIN) . "</p>";
        echo '<p><button class="button" name="djs_stats_jetpack" value="1">' . esc_html__("Take over figures from Jetpack for all sites", DJS_EXTENSIONS_PLUGIN) . "</button></p>";
    }
    echo "</form></div>";
}
