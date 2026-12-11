<?php
/*
 * Created on   : Tue Sep 20 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : shortcodes_jetpack.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Ist ein Plugin aktiv? is_plugin_active() gibt es auf der Seite nur, wenn ein anderes Plugin
// wp-admin/includes/plugin.php geladen hat - sonst wuerde der Kurzcode die Seite beenden.
function djs_shortcode_plugin_active(string $plugin): bool {
    if (!function_exists("is_plugin_active")) {
        require_once ABSPATH . "wp-admin/includes/plugin.php";
    }
    return is_plugin_active($plugin);
}

// The [jp_bf_count class="class"] shortcode
function jetpack_bruteforce_counter($atts, $content=null) {
    $atts = shortcode_atts([
        'class' => 'widget blog-stats',
        'style' => '',
        'id'    => '',
    ], $atts);

    // Angaben wie bei [div] aufbereitet (shortcodes_div.php)
    $result = '<div' . djs_shortcode_box_attributes($atts['class'], $atts['style'], $atts['id']) . '><ul><li>';
    if(!empty($content)) $result .= $content;

    if(djs_shortcode_plugin_active('jetpack/jetpack.php') && class_exists('Jetpack')) {
        if (Jetpack::is_module_active('protect')) {
            $result .= esc_html(number_format_i18n(get_site_option('jetpack_protect_blocked_attempts', 0))) . " " . esc_html__("visits", DJS_EXTENSIONS_PLUGIN);
        } else {
            $result .= esc_html__("not enabled", DJS_EXTENSIONS_PLUGIN);
        }
    } else {
        $result .= esc_html__("nonexistent", DJS_EXTENSIONS_PLUGIN);
    }

    return $result . "</li></ul></div>";
}
add_shortcode('jp_bf_count', 'jetpack_bruteforce_counter');

// The [ak_spam_count class="class"] shortcode
function akismet_spam_counter($atts, $content=null) {
    $atts = shortcode_atts([
        'class' => 'widget blog-stats',
        'style' => '',
        'id'    => '',
    ], $atts);

    // Angaben wie bei [div] aufbereitet (shortcodes_div.php)
    $result = '<div' . djs_shortcode_box_attributes($atts['class'], $atts['style'], $atts['id']) . '><ul><li>';
    if(!empty($content)) $result .= $content;

    if(djs_shortcode_plugin_active('akismet/akismet.php')) {
        $result .= esc_html(number_format_i18n((int) get_option('akismet_spam_count'))) . " " . esc_html__("messages", DJS_EXTENSIONS_PLUGIN);
    } else {
        $result .= esc_html__("nonexistent", DJS_EXTENSIONS_PLUGIN);
    }

    return $result . "</li></ul></div>";
}
add_shortcode('ak_spam_count', 'akismet_spam_counter');
