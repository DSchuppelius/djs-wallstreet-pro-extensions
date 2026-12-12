<?php
/*
 * Created on   : Fri Sep 16 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : shortcodes.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

require_once __DIR__ . "/shortcodes_div.php";
require_once __DIR__ . "/shortcodes_jetpack.php";

// Datum aus einem Kurzcode; null, wenn es keins ist. new DateTime() wirft dann eine Ausnahme, und ein
// Tippfehler im Beitrag wuerde die ganze Seite beenden.
function djs_shortcode_date($value): ?DateTime {
    $value = trim((string) $value);
    try {
        return $value === "" ? null : new DateTime($value);
    } catch (Exception $e) {
        return null;
    }
}

function ageOF($atts, $content = null) {
    $current_setup = Extensions_Plugin_Setup::instance();

    if($current_setup->is_djs_wallstreet_pro_theme)
        $current_setup = DJS_Wallstreet_Pro_Theme_Setup::instance();

    $atts = shortcode_atts([
        'begin' => '', /* See post for date formats */
        'end' => 'now', /* See post for date formats */
        'date' => false,
        'month' => false,
        'dateformat' => $current_setup->get("fulldateformat"),
        'ageformat' => '%y', /* http://php.net/manual/en/function.date.php */
        'fullageformat' => esc_html__('%y year(s) - %m month', DJS_EXTENSIONS_PLUGIN) /* http://php.net/manual/en/function.date.php */

    ], $atts);

    $begin = $atts['begin'];
    if (empty($begin) && strtotime((string) $content)) $begin = $content;

    $from_date = djs_shortcode_date($begin);
    $to_date = djs_shortcode_date(empty($atts['end']) ? "now" : $atts['end']);

    // Ohne gueltige Daten lieber nichts als eine falsche Zahl.
    if (!$from_date || !$to_date) return "";

    $age = $from_date->diff($to_date);

    // Die Formate stammen aus dem Kurzcode - ihre Ausgabe ist Text, kein HTML
    return esc_html($atts['date']
        ? sprintf("%s - %s (%s)", $from_date->format((string) $atts['dateformat']), $to_date->format((string) $atts['dateformat']), $age->format((string) $atts['fullageformat']))
        : $age->format((string) $atts['ageformat']));
}
add_shortcode('age', 'ageOF');

function year_shortcode () {
    $year = date_i18n ('Y');
    return $year;
}
add_shortcode ('year', 'year_shortcode');
