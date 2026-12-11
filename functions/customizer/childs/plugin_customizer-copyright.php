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

class Plugin_Extension_Copyright_Customizer extends Plugin_Customizer {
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
        $current_setup = Extensions_Plugin_Setup::instance();

        if($this->is_djs_wallstreet_pro_theme)
            $current_setup = DJS_Wallstreet_Pro_Theme_Setup::instance();

        $wp_customize->add_setting($this->theme_options_name . "[cookieconsent_enabled]", [
            "default" => false,
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_boolean_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookieconsent_enabled]", [
            "label" => esc_html__("Enable cookie consent", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "checkbox",
            "priority" => 100,
            "description" => esc_html__("enable if you want a cookie disclaimer on iframe media", DJS_EXTENSIONS_PLUGIN),
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[video_preview_enabled]", [
            "default" => false,
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_boolean_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[video_preview_enabled]", [
            "label" => esc_html__("Preview images for videos", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "checkbox",
            "priority" => 101,
            "description" => esc_html__("Shows the video's preview image above the consent notice and uses it for related posts. The server fetches the image once from the provider and keeps a copy in the uploads folder, so visitors load nothing from the provider. The images belong to the provider or the video's author - decide for yourself whether you may show copies of them.", DJS_EXTENSIONS_PLUGIN),
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[cookie_before]", [
            "default" => djs_consent_default_text("cookie_before"),
            "sanitize_callback" => "sanitize_link_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookie_before]", [
            "label" => esc_html__("Cookietext before button", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "textarea",
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[cookie_link]", [
            "default" => esc_html__("Allow external content", DJS_EXTENSIONS_PLUGIN),
            "sanitize_callback" => "sanitize_text_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookie_link]", [
            "label" => esc_html__("Buttontext", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "textarea",
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[cookie_after]", [
            "default" => djs_consent_default_text("cookie_after"),
            "sanitize_callback" => "sanitize_link_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[cookie_after]", [
            "label" => esc_html__("Cookietext after button", DJS_EXTENSIONS_PLUGIN),
            "section" => "cookie_section",
            "type" => "textarea",
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[scriptconsent_enabled]", [
            "default" => false,
            "capability" => "edit_theme_options",
            "sanitize_callback" => "sanitize_boolean_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[scriptconsent_enabled]", [
            "label" => esc_html__("Enable script consent", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "checkbox",
            "priority" => 100,
            "description" => esc_html__("enable if you want a disclaimer on external scripts", DJS_EXTENSIONS_PLUGIN),
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[consent_cookie_days]", [
            "default" => 0,
            "capability" => "edit_theme_options",
            "sanitize_callback" => static fn($value) => min(365, absint($value)),
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[consent_cookie_days]", [
            "label" => esc_html__("Consent duration (days)", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "number",
            "priority" => 110,
            "input_attrs" => ["min" => 0, "max" => 365, "step" => 1],
            "description" => esc_html__("How long a consent decision is remembered. 0 = until the browser is closed (session cookie). Applies to external scripts and external content - keep it in line with your privacy policy.", DJS_EXTENSIONS_PLUGIN),
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[script_before]", [
            "default" => djs_consent_default_text("script_before"),
            "sanitize_callback" => "sanitize_link_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_before]", [
            "label" => esc_html__("Load scripts question", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[script_link]", [
            "default" => esc_html__("Allow scripts", DJS_EXTENSIONS_PLUGIN),
            "sanitize_callback" => "sanitize_link_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_link]", [
            "label" => esc_html__("Load external Skripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[noscript_link]", [
            "default" => esc_html__("Decline", DJS_EXTENSIONS_PLUGIN),
            "sanitize_callback" => "sanitize_link_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[noscript_link]", [
            "label" => esc_html__("No external Skripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[script_cookie_link]", [
            "default" => esc_html__("Allow scripts and external content", DJS_EXTENSIONS_PLUGIN),
            "sanitize_callback" => "sanitize_link_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_cookie_link]", [
            "label" => esc_html__("Accept third-party cookies, external content and external scripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);

        $wp_customize->add_setting($this->theme_options_name . "[script_cookie_nolink]", [
            "default" => esc_html__("Decline", DJS_EXTENSIONS_PLUGIN),
            "sanitize_callback" => "sanitize_link_field",
            "type" => "option",
        ]);

        $wp_customize->add_control($this->theme_options_name . "[script_cookie_nolink]", [
            "label" => esc_html__("Decline third-party cookies, external content and external scripts", DJS_EXTENSIONS_PLUGIN),
            "section" => "script_section",
            "type" => "textarea",
        ]);
    }
} ?>