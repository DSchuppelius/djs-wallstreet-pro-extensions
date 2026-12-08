<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : plugin_setup.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

if (!defined('ABSPATH')) exit;

if(!class_exists('Plugin_Setup')) {
    abstract class Plugin_Setup extends DJS_Setup {
        // A dummy magic method to prevent plugin from being cloned
        public function __clone() {
            _doing_it_wrong(__FUNCTION__, __('Cheatin&#8217; huh?', DJS_EXTENSIONS_PLUGIN), $this->version);
        }

        // A dummy magic method to prevent plugin from being unserialized
        public function __wakeup() {
            _doing_it_wrong(__FUNCTION__, __('Cheatin&#8217; huh?', DJS_EXTENSIONS_PLUGIN), $this->version);
        }
    }
}

if (!function_exists("djs_extensions_page_path")) {
    /**
     * Pfad einer Seite aus ihrem (uebersetzten) Titel, wie WordPress den Slug bildet:
     * "Datenschutzerklärung" -> /datenschutzerklaerung, "Privacy policy" -> /privacy-policy.
     * Uebersetzungen enthalten teils HTML-Entitaeten ("Datenschutzerkl&auml;rung") - erst dekodieren,
     * sonst bleiben die Umlaute stehen und der Link endet auf "%26auml%3B".
     */
    function djs_extensions_page_path(string $title): string {
        return "/" . sanitize_title(remove_umlaut(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, "UTF-8")));
    }
}

if (!function_exists("djs_consent_default_text")) {
    /**
     * Vorgabe der Hinweistexte ueber ("cookie_before") und unter ("cookie_after") dem Knopf fuer
     * eingebettete Fremdinhalte und des Textes im Dialog des Cookie-Symbols ("script_before";
     * "script_cookie_before", wenn der Dialog auch fuer Fremdinhalte gilt) - an einer Stelle fuer
     * Einstellungen, Customizer und Ausgabe.
     */
    function djs_consent_default_text(string $key): string {
        if ($key === "cookie_before") {
            return esc_html__("This content comes from an external provider. If you load it, data such as your IP address is transmitted to the provider, who may set cookies. More about this:", DJS_EXTENSIONS_PLUGIN)
                . ' <a href="' . djs_extensions_page_path(__("Privacy policy", DJS_EXTENSIONS_PLUGIN)) . '">' . esc_html__("Privacy policy", DJS_EXTENSIONS_PLUGIN) . '</a>.';
        }
        if ($key === "cookie_after") {
            return esc_html__("The consent applies to all embedded content on this website. The link below opens the content directly at the provider.", DJS_EXTENSIONS_PLUGIN);
        }
        if ($key === "script_before" || $key === "script_cookie_before") {
            $text = $key === "script_before"
                ? esc_html__("This website uses scripts from external providers. If they are loaded, data such as your IP address is transmitted to the providers, who may set cookies. More about this:", DJS_EXTENSIONS_PLUGIN)
                : esc_html__("This website uses scripts and embedded content from external providers. If they are loaded, data such as your IP address is transmitted to the providers, who may set cookies. More about this:", DJS_EXTENSIONS_PLUGIN);
            return $text . ' <a href="' . djs_extensions_page_path(__("Privacy policy", DJS_EXTENSIONS_PLUGIN)) . '">' . esc_html__("Privacy policy", DJS_EXTENSIONS_PLUGIN) . '</a>.';
        }
        return "";
    }
}

require_once(DJS_EXTENSIONS_PLUGIN_DIR . "plugin_setup_data.php"); ?>