<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : plugin_setup_data.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

class Extensions_Plugin_Setup extends Plugin_Setup {
    // @return plugin|null
    public static function instance() {
        // Store the instance locally to avoid private static replication
        static $instance = null;

        // Only run these methods if they haven't been ran previously
        if (null === $instance) {
            $instance = new Extensions_Plugin_Setup();
            $instance->load_current_setup();
        }

        // Always return the instance
        return $instance;
    }

    protected function get_initial_setup() {
        return [
            "contact_email_number_one" => "info@schuppelius.org",

            "fulldateformat" => "jS F Y",

            "cookieconsent_enabled" => false,
            "scriptconsent_enabled" => false,
            // Gueltigkeit der Einwilligungs-Cookies in Tagen, 0 = bis zum Schliessen des Browsers
            "consent_cookie_days" => 0,
            // Suchmaschinen wie Besucher ohne Entscheidung behandeln und aus dem Seiten-Cache bedienen
            // (functions/basic/page-cache.php)
            "cache_for_bots" => false,
            // Vorschaubilder eingebetteter Videos als lokale Kopie zeigen (functions/basic/video-preview.php)
            "video_preview_enabled" => false,

            "symbolfonts_enabled" => false,

            "cookie_before" => "This content comes from an external provider. If you load it, data such as your IP address is transmitted to the provider, who may set cookies. More about this:" . ' <a href="/privacy_policy">Privacy policy</a>.',
            "cookie_link" => "Allow external content",
            "cookie_after" => "The consent applies to all embedded content on this website. The link below opens the content directly at the provider.",

            "script_before" => 'This website uses scripts from external providers. If they are loaded, data such as your IP address is transmitted to the providers, who may set cookies. More about this: <a href="/privacy_policy">Privacy policy</a>.',
            "script_link" => "Allow scripts",
            "noscript_link" => "Decline",
            // Knopfpaar des Dialogs, wenn auch Fremdinhalte abgefragt werden (cookieconsent_enabled)
            "script_cookie_link" => "Allow scripts and external content",
            "script_cookie_nolink" => "Decline",
        ];
    }

    protected function get_translated_setup() {
        return [
            "fulldateformat" => esc_html__("jS F Y", DJS_EXTENSIONS_PLUGIN),

            "cookie_before" => djs_consent_default_text("cookie_before"),
            "cookie_link" => esc_html__("Allow external content", DJS_EXTENSIONS_PLUGIN),
            "cookie_after" => djs_consent_default_text("cookie_after"),

            "script_before" => djs_consent_default_text("script_before"),
            "script_link" => esc_html__("Allow scripts", DJS_EXTENSIONS_PLUGIN),
            "noscript_link" => esc_html__("Decline", DJS_EXTENSIONS_PLUGIN),
            "script_cookie_link" => esc_html__("Allow scripts and external content", DJS_EXTENSIONS_PLUGIN),
            "script_cookie_nolink" => esc_html__("Decline", DJS_EXTENSIONS_PLUGIN)
        ];
    }
}
?>
