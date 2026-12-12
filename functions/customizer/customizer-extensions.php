<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-extensions.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
defined('ABSPATH') or die('Hm, Are you ok?');

/*
 * Basis der Customizer-Klassen dieses Plugins. Plugin_Customizer und Theme_Customizer bringen alle
 * DJS-Plugins mit, und es gilt die Fassung des Plugins, das zuerst laedt - was nur dieses Plugin
 * braucht, steht deshalb hier unter eigenem Namen.
 */
abstract class Plugin_Extensions_Customizer extends Plugin_Customizer {
    /**
     * Meldet die Option wallstreet_pro_options[$key] an. Ihre Vorgabe steht nur im Setup
     * (setup_default()): Der Customizer zeigt so, was die Website zeigt, solange nichts gespeichert
     * ist - auch mit einem Theme, das die Vorgaben nicht selbst eintraegt (vor 3.48.2).
     *
     * @param array $args weitere Argumente fuer add_setting() (sanitize_callback, capability ...)
     * @return string ID der Einstellung
     */
    protected function option_setting($wp_customize, string $key, array $args = []): string {
        $id = $this->theme_options_name . "[" . $key . "]";
        $setting = ["type" => "option"];
        $default = $this->setup_default($key);
        if ($default !== null) {
            $setting["default"] = $default;
        }
        $wp_customize->add_setting($id, $setting + $args);
        return $id;
    }

    /**
     * Vorgabe aus dem Setup dieses Plugins (plugin_setup_data.php), null ohne Setup-Schluessel.
     */
    protected function setup_default(string $key) {
        $setup = Extensions_Plugin_Setup::instance();
        if (isset($setup->$key)) {
            return $setup->$key;
        }
        return null;
    }
}
?>
