<?php
/*
 * Created on   : Wed Jun 22 2022
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-copyright.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

class Plugin_Extension_Copyright_Customizer extends Plugin_Extensions_Customizer {
    public function customize_register_panel($wp_customize) {
        $wp_customize->add_panel("wallstreet_copyright_setting", [
            "priority" => 900,
            "capability" => "edit_theme_options",
            "title" => esc_html__("Copyright and disclaimer settings", DJS_EXTENSIONS_PLUGIN),
        ]);
    }

    public function customize_register_section($wp_customize) {
        $wp_customize->add_section("cookie_section", [
            "title" => esc_html__("Cookie settings", DJS_EXTENSIONS_PLUGIN),
            "priority" => 35,
            "panel" => "wallstreet_copyright_setting",
        ]);

        $wp_customize->add_section("script_section", [
            "title" => esc_html__("Thirdparty Script settings", DJS_EXTENSIONS_PLUGIN),
            "priority" => 35,
            "panel" => "wallstreet_copyright_setting",
        ]);
    }

    public function customize_register_settings_and_controls($wp_customize) {
        $this->option_setting($wp_customize, "cookieconsent_enabled", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_boolean_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookieconsent_enabled]", [
            "label" => esc_html__("Enable cookie consent", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "checkbox",
            "priority" => 100,
            "description" => esc_html__("enable if you want a cookie disclaimer on iframe media", DJS_EXTENSIONS_PLUGIN),
        ]);

        $this->option_setting($wp_customize, "video_preview_enabled", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_boolean_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[video_preview_enabled]", [
            "label" => esc_html__("Preview images for videos", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "checkbox",
            "priority" => 101,
            "description" => esc_html__("Shows the video's preview image above the consent notice and uses it for related posts. The server fetches the image once from the provider and keeps a copy in the uploads folder, so visitors load nothing from the provider. The images belong to the provider or the video's author - decide for yourself whether you may show copies of them.", DJS_EXTENSIONS_PLUGIN),
        ]);

        $this->option_setting($wp_customize, "cookie_before", [
            "sanitize_callback" => "sanitize_link_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookie_before]", [
            "label" => esc_html__("Cookietext before button", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "textarea",
        ]);

        $this->option_setting($wp_customize, "cookie_link", [
            "sanitize_callback" => "sanitize_text_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookie_link]", [
            "label" => esc_html__("Buttontext", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "textarea",
        ]);

        $this->option_setting($wp_customize, "cookie_after", [
            "sanitize_callback" => "sanitize_link_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookie_after]", [
            "label" => esc_html__("Cookietext after button", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "textarea",
        ]);

        $this->option_setting($wp_customize, "scriptconsent_enabled", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_boolean_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[scriptconsent_enabled]", [
            "label" => esc_html__("Enable script consent", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "checkbox",
            "priority" => 100,
            "description" => esc_html__("enable if you want a disclaimer on external scripts", DJS_EXTENSIONS_PLUGIN),
        ]);

        $this->option_setting($wp_customize, "consent_cookie_days", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => static fn($value) => min(365, absint($value)),
        ]);

        $wp_customize->add_control($this->theme_options_name . "[consent_cookie_days]", [
            "label" => esc_html__("Consent duration (days)", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "number",
            "priority" => 110,
            "input_attrs" => ["min" => 0, "max" => 365, "step" => 1],
            "description" => esc_html__("How long a consent decision is remembered. 0 = until the browser is closed (session cookie). Applies to external scripts and external content - keep it in line with your privacy policy.", DJS_EXTENSIONS_PLUGIN),
        ]);

        $this->option_setting($wp_customize, "cache_for_bots", [
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_boolean_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cache_for_bots]", [
            "label" => esc_html__("Serve search engines from the page cache", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "checkbox",
            "priority" => 120,
            "description" => esc_html__("Search engines normally get every page freshly built, with external scripts and embedded content and without the consent notice. With this option they are treated like visitors who have not decided: they get the cached page, with the notice in place of embedded content and without external scripts. Needs the page cache of WP-Optimize; its cache is emptied once when you change this.", DJS_EXTENSIONS_PLUGIN),
        ]);

        $this->option_setting($wp_customize, "script_before", [
            "sanitize_callback" => "sanitize_link_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_before]", [
            "label" => esc_html__("Load scripts question", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $this->option_setting($wp_customize, "script_link", [
            "sanitize_callback" => "sanitize_link_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_link]", [
            "label" => esc_html__("Load external Skripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $this->option_setting($wp_customize, "noscript_link", [
            "sanitize_callback" => "sanitize_link_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[noscript_link]", [
            "label" => esc_html__("No external Skripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $this->option_setting($wp_customize, "script_cookie_link", [
            "sanitize_callback" => "sanitize_link_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_cookie_link]", [
            "label" => esc_html__("Accept third-party cookies, external content and external scripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $this->option_setting($wp_customize, "script_cookie_nolink", [
            "sanitize_callback" => "sanitize_link_field",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_cookie_nolink]", [
            "label" => esc_html__("Decline third-party cookies, external content and external scripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);
    }
} ?>