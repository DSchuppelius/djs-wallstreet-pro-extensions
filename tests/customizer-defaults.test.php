<?php
/*
 * Created on   : Sat Dec 12 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : customizer-defaults.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Tests fuer die Vorgaben der Customizer-Einstellungen, ohne WordPress:
 *   php tests/customizer-defaults.test.php
 * Der Customizer soll zeigen, was die Website zeigt, solange nichts gespeichert ist. Bisher brachte
 * jede Einstellung eine eigene Vorgabe mit, als zweite Quelle neben dem Setup.
 *   - Jede Option in wallstreet_pro_options kommt ueber option_setting() und hat genau den Wert aus
 *     plugin_setup_data.php als Vorgabe - mit dem Theme DJS-Wallstreet-Pro und mit einem anderen
 *     (dann meldet das Plugin zusaetzlich die Symbolschriften an).
 *   - Schalter haben true/false als Vorgabe.
 * Rueckgabewert 1, wenn eine Pruefung fehlschlaegt.
 */
PHP_SAPI === "cli" || exit;

$plugin = dirname(__DIR__);
define("ABSPATH", __DIR__ . "/");
define("DJS_EXTENSIONS_PLUGIN", "djs-wallstreet-pro-extensions");
define("DJS_EXTENSIONS_PLUGIN_DIR", $plugin . "/");
define("DJS_EXTENSIONS_PLUGIN_FUNCTIONS_PATH", $plugin . "/functions/");

// --- WordPress-Ersatz -------------------------------------------------------------------------
$hooks = [];
$theme_name = "DJS-Wallstreet-Pro";
function add_action(string $hook, $callback, int $priority = 10, int $args = 1): bool {
    $GLOBALS["hooks"][$hook][$priority][] = $callback;
    return true;
}
function add_filter(string $hook, $callback, int $priority = 10, int $args = 1): bool {
    return add_action($hook, $callback, $priority, $args);
}
function __($text, $domain = "") { return $text; }
function esc_html__($text, $domain = "") { return $text; }
function esc_attr__($text, $domain = "") { return $text; }
function esc_html($text) { return $text; }
function esc_attr($text) { return $text; }
function esc_url($url) { return $url; }
function _doing_it_wrong($function, $message, $version) {}
function sanitize_title($title) { return strtolower(preg_replace('/[^A-Za-z0-9]+/', "-", trim($title))); }
function remove_umlaut($text) { return $text; }
// Plugin_Customizer vergleicht das aktive Theme mit DJS-Wallstreet-Pro
function wp_get_theme($stylesheet = null) { return (object) ["Name" => $stylesheet ?? $GLOBALS["theme_name"]]; }

// Setup-Basis aus dem Core-Plugin, verkleinert: Vorgaben samt Uebersetzung ueber __isset/__get
abstract class DJS_Setup {
    protected $data = [];
    abstract protected function get_initial_setup();
    abstract protected function get_translated_setup();
    protected function load_current_setup() {
        $initial = $this->get_initial_setup();
        $this->data = array_merge($initial, array_intersect_key($this->get_translated_setup(), $initial));
    }
    public function __isset($key) { return isset($this->data[$key]); }
    public function __get($key) { return $this->data[$key] ?? null; }
    public function get($key) { return $this->__get($key); }
}

class WP_Customize_Control {
    public $id;
    public $args;
    public function __construct($manager, $id, $args = []) {
        $this->id = $id;
        $this->args = $args;
    }
}

// Nimmt auf, was angemeldet wird
class Customizer_Recorder {
    public $settings = [];
    public $controls = [];
    public function add_setting($id, $args = []) {
        $this->settings[$id] = $args;
    }
    public function add_control($id, $args = []) {
        if ($id instanceof WP_Customize_Control) {
            $this->controls[$id->id] = $id->args;
        } else {
            $this->controls[$id] = $args;
        }
    }
    public function __call($name, $args) { return null; } // add_section, add_panel ...
}

$failed = 0;
$passed = 0;
function check(string $name, bool $ok, string $detail = ""): void {
    global $failed, $passed;
    if ($ok) {
        $passed++;
        return;
    }
    $failed++;
    echo "FEHLER: $name" . ($detail !== "" ? "\n  $detail" : "") . "\n";
}

// --- Plugin laden wie functions.php und extensions.php ----------------------------------------
require $plugin . "/functions/plugin/plugin_setup.php";
preg_match_all('~"(customizer/[a-z0-9_/-]+\.php)"~', file_get_contents($plugin . "/functions.php"), $dateien);
check("functions.php nennt die Customizer-Dateien", count($dateien[1]) >= 3, implode(", ", $dateien[1]));
foreach ($dateien[1] as $datei) {
    require_once DJS_EXTENSIONS_PLUGIN_FUNCTIONS_PATH . $datei;
}
preg_match_all('~new (Plugin_\w+_Customizer)\(\)~', file_get_contents($plugin . "/extensions.php"), $klassen);
check("extensions.php meldet die Customizer an", count($klassen[1]) >= 2, implode(", ", $klassen[1]));

// Anmelden wie beim Laden des Plugins, mit dem genannten aktiven Theme
function anmelden(string $theme, array $klassen): Customizer_Recorder {
    $GLOBALS["theme_name"] = $theme;
    $GLOBALS["hooks"] = [];
    foreach ($klassen as $klasse) {
        (new $klasse())->register();
    }
    $wp_customize = new Customizer_Recorder();
    $register = $GLOBALS["hooks"]["customize_register"] ?? [];
    ksort($register);
    foreach ($register as $callbacks) {
        foreach ($callbacks as $callback) {
            $callback($wp_customize);
        }
    }
    return $wp_customize;
}

$setup = Extensions_Plugin_Setup::instance();
foreach ($klassen[1] as $klasse) {
    check("$klasse: Basis Plugin_Extensions_Customizer", is_subclass_of($klasse, "Plugin_Extensions_Customizer"));
}
$gesehen = [];
foreach (["DJS-Wallstreet-Pro", "Twenty Twenty-Five"] as $theme) {
    $wp_customize = anmelden($theme, $klassen[1]);
    $optionen = 0;
    foreach ($wp_customize->settings as $id => $args) {
        if (!preg_match('/^wallstreet_pro_options\[(.+)\]$/', $id, $m)) {
            continue;
        }
        $key = $m[1];
        $optionen++;
        $gesehen[$theme][] = $key;
        check("$theme, $key: Option", ($args["type"] ?? "") === "option");
        check("$theme, $key: Schluessel im Setup", isset($setup->$key));
        check("$theme, $key: Vorgabe aus dem Setup", array_key_exists("default", $args) && $args["default"] === $setup->$key, var_export($args["default"] ?? null, true) . " statt " . var_export($setup->$key, true));
        if (($wp_customize->controls[$id]["type"] ?? "") === "checkbox") {
            check("$theme, $key: Schalter mit true/false", is_bool($setup->$key), var_export($setup->$key, true));
        }
    }
    check("$theme: Optionen erfasst", $optionen >= 12, "$optionen");
}
check("Symbolschriften nur ohne DJS-Wallstreet-Pro", array_values(array_diff($gesehen["Twenty Twenty-Five"], $gesehen["DJS-Wallstreet-Pro"])) === ["symbolfonts_enabled"], implode(", ", array_diff($gesehen["Twenty Twenty-Five"], $gesehen["DJS-Wallstreet-Pro"])));
check("Hinweistext mit Link zur Datenschutzerklaerung", str_contains((string) ($wp_customize->settings["wallstreet_pro_options[cookie_before]"]["default"] ?? ""), 'href="/privacy-policy"'));

// Im Quelltext: Optionen nur ueber option_setting() - eine Vorgabe direkt bei add_setting() waere
// wieder eine zweite Quelle neben dem Setup
foreach (glob($plugin . "/functions/customizer/{,childs/}*.php", GLOB_BRACE) as $datei) {
    preg_match_all('~add_setting\(\$this->theme_options_name \. "\[(\w+)\]"~', file_get_contents($datei), $direkt);
    check(basename($datei) . ": Optionen nur ueber option_setting()", $direkt[1] === [], implode(", ", $direkt[1]));
}

echo "$passed Pruefungen bestanden, $failed fehlgeschlagen\n";
exit($failed ? 1 : 0);
