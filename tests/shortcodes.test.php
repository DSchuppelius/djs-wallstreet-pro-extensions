<?php
/*
 * Created on   : Fri Dec 11 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : shortcodes.test.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

// Kurzcodes und Hinweis fuer eingebettete Inhalte gegen Angriffe aus dem Beitragstext.
//
// Kurzcodes duerfen auch Mitarbeiter und Autoren ohne unfiltered_html setzen (im Netzwerk auch
// Redakteure und Administratoren der Seiten). Der Test laesst ihren Text durch dieselben Schritte
// wie WordPress laufen - kses beim Speichern, dann wpautop, wptexturize und do_shortcode - und
// prueft im Ergebnis, dass kein Attribut on... und kein javascript: entstanden ist.
//
// Ohne Datenbank: geladen werden nur die reinen Hilfsdateien von WordPress (plugin, formatting,
// kses, shortcodes) aus der Installation, in der das Plugin liegt, oder aus dem Verzeichnis im
// ersten Argument. Uebersetzung, Optionen und Einstellungen des Plugins sind Attrappen.
//
// Aufruf: php tests/shortcodes.test.php [wordpress-verzeichnis]

if (PHP_SAPI !== "cli") {
    exit;
}

$wp = rtrim($argv[1] ?? dirname(__DIR__, 4), "/") . "/";
if (!is_file($wp . "wp-includes/kses.php")) {
    fwrite(STDERR, "WordPress nicht gefunden: $wp\n");
    exit(2);
}
define("ABSPATH", $wp);
define("WPINC", "wp-includes");
define("DJS_EXTENSIONS_PLUGIN", "djs-wallstreet-pro-extensions");

// Uebersetzung: Text unveraendert (l10n.php braucht die Registry der Sprachdateien)
function translate($text, $domain = "default") { return $text; }
function __($text, $domain = "default") { return $text; }
function _x($text, $context, $domain = "default") { return $text; }
function _n($single, $plural, $number, $domain = "default") { return $number == 1 ? $single : $plural; }
function esc_html__($text, $domain = "default") { return esc_html($text); }
function esc_attr__($text, $domain = "default") { return esc_attr($text); }
function esc_html_x($text, $context, $domain = "default") { return esc_html($text); }
function is_multisite() { return false; }
function is_admin() { return false; }
function is_feed() { return false; }

foreach (["compat-utf8.php", "compat.php", "plugin.php", "utf8.php"] as $file) {
    if (is_file(ABSPATH . WPINC . "/" . $file)) {
        require_once ABSPATH . WPINC . "/" . $file;
    }
}

// Optionen ohne Datenbank (get_option fragt zuerst den Filter pre_option)
$GLOBALS["djs_test_options"] = ["blog_charset" => "UTF-8", "active_plugins" => [], "home" => "https://example.test", "siteurl" => "https://example.test"];
add_filter("pre_option", static function ($pre, $option) {
    return $GLOBALS["djs_test_options"][$option] ?? $pre;
}, 10, 2);

require ABSPATH . WPINC . "/functions.php";
require ABSPATH . WPINC . "/formatting.php";
require ABSPATH . WPINC . "/http.php";
foreach (["class-wp-token-map.php", "html-api/html5-named-character-references.php", "html-api/class-wp-html-decoder.php", "html-api/class-wp-html-attribute-token.php", "html-api/class-wp-html-span.php", "html-api/class-wp-html-text-replacement.php", "html-api/class-wp-html-tag-processor.php"] as $file) {
    if (is_file(ABSPATH . WPINC . "/" . $file)) {
        require_once ABSPATH . WPINC . "/" . $file;
    }
}
require ABSPATH . WPINC . "/kses.php";
require ABSPATH . WPINC . "/shortcodes.php";

// Einstellungen des Plugins
class Extensions_Plugin_Setup {
    public $is_djs_wallstreet_pro_theme = false;
    public static $values = [];
    public static function instance() { return new self(); }
    public function get($key) { return self::$values[$key] ?? ""; }
}
function get_the_currentURL() { return $GLOBALS["djs_test_current_url"] ?? "https://example.test/"; }
function djs_consent_default_text(string $key): string { return ""; }

$plugin = dirname(__DIR__) . "/";
require $plugin . "includes/shortcodes.php";
require $plugin . "functions/basic/iframe.php";

/* -------------------------------------------------------------------------
 *  Werkzeuge
 * ---------------------------------------------------------------------- */

$failed = 0;
$count = 0;
function check(string $name, bool $ok, string $detail = ""): void {
    global $failed, $count;
    $count++;
    if (!$ok) {
        $failed++;
        echo "FEHLER: $name\n" . ($detail !== "" ? "  $detail\n" : "");
    }
}

// Beitragstext eines Mitarbeiters: kses beim Speichern, dann die Filter von the_content
function render_post(string $content): string {
    return do_shortcode(wptexturize(wpautop(wp_kses($content, "post"))));
}

// Alle Attribute des Ergebnisses als [Tag, Name, Wert]
function attributes_of(string $html): array {
    libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . "</body>");
    $out = [];
    foreach ((new DOMXPath($doc))->query("//*") as $node) {
        foreach ($node->attributes as $attr) {
            $out[] = [$node->nodeName, strtolower($attr->name), $attr->value];
        }
    }
    return $out;
}

// Keine Ereignis-Attribute (ausser dem Knopf des Hinweises) und kein javascript:
function assert_harmless(string $name, string $html): void {
    foreach (attributes_of($html) as [$tag, $attr, $value]) {
        if (str_starts_with($attr, "on") && $value !== "allowCookieConsent(this);") {
            check("$name: kein $attr", false, "<$tag $attr=\"$value\"> in: $html");
            return;
        }
        if (in_array($attr, ["href", "src", "action", "data-src"], true) && preg_match('~^\s*(javascript|data|vbscript):~i', $value)) {
            check("$name: kein $attr=$value", false, $html);
            return;
        }
    }
    check($name, true);
}

/* -------------------------------------------------------------------------
 *  Angriffe ueber Kurzcode-Angaben
 * ---------------------------------------------------------------------- */

$attacks = [
    "[iframe] about:blank mit onload" => "[iframe src='about:blank\" onload=\"alert(document.domain)']",
    "[iframe] https mit onload" => "[iframe src='https://example.org/x\" onload=\"alert(document.domain)']",
    "[iframe] javascript:" => "[iframe src=\"javascript:alert(1)\"]",
    "[div] class" => "[div class='x\" onmouseover=\"alert(document.domain)\" style=\"position:fixed;inset:0;z-index:99999']Hallo[/div]",
    "[div] style" => "[div style='color:red\" onclick=\"alert(1)']x[/div]",
    "[div] id" => "[div id='a\" onfocus=\"alert(1)\" autofocus tabindex=\"0']x[/div]",
    "[column] size" => "[column size='col-md-6\" onmouseover=\"alert(document.domain)']x[/column]",
    "[jp_bf_count] class" => "[jp_bf_count class='x\" onmouseover=\"alert(1)']",
    "[ak_spam_count] id" => "[ak_spam_count id='x\" onmouseover=\"alert(1)']",
];
foreach ($attacks as $name => $content) {
    assert_harmless($name, render_post($content));
}

$out = render_post("[iframe src='about:blank\" onload=\"alert(document.domain)']");
check("[iframe] ohne http(s) ergibt kein iframe", !str_contains($out, "<iframe"), $out);
$out = render_post("[iframe src=\"javascript:alert(1)\"]");
check("[iframe] javascript: ergibt kein iframe", !str_contains($out, "<iframe"), $out);

// PayPal: die Kennung ist Teil eines Skripts
$out = render_post("[paypal_donation button_id=\"x'+alert(document.domain)+'\"]");
check("[paypal_donation] ungueltige Kennung ergibt nichts", trim(strip_tags($out)) === "" && !str_contains($out, "<script"), $out);
$out = render_post("[paypal_donation button_id=\"ABC123\" img_src=\"https://example.org/a.png'+alert(1)+'\"]");
check("[paypal_donation] Kennung als JSON-Zeichenkette", str_contains($out, 'hosted_button_id:"ABC123"'), $out);
check("[paypal_donation] Bildadresse als JSON-Zeichenkette", (bool) preg_match('~src:"https://example\.org/a\.png[^"]*"~', $out), $out);
check("[paypal_donation] Ersatzlink ohne Zustimmung findet die Kennung (content.php)", (bool) preg_match('~hosted_button_id\s*:\s*(["\'])([A-Za-z0-9]+)\1~', $out));

// [age]: Formate aus dem Kurzcode sind Text
$out = render_post('[age begin="2000-01-01" end="2010-01-01" ageformat="%y <i>Jahre</i>"]');
check("[age] Ausgabe ohne HTML", trim(strip_tags($out)) === "10 &lt;i&gt;Jahre&lt;/i&gt;", $out);

/* -------------------------------------------------------------------------
 *  Gewohnte Angaben wirken weiter
 * ---------------------------------------------------------------------- */

$out = render_post('[div class="box rot" id="haupt" style="color: red"]Hallo[/div]');
check("[div] gueltige Angaben", str_contains($out, '<div style="color: red" class="box rot" id="haupt">Hallo</div>'), $out);
$out = render_post('[div class="kasten"]');
check("[div] ohne Inhalt bleibt offen fuer [end_div]", str_contains($out, '<div class="kasten">') && !str_contains($out, "</div>"), $out);
$out = render_post('[column size="col-md-4"]x[/column]');
check("[column] gueltige Groesse", str_contains($out, '<div class="col-md-4">'), $out);
$out = render_post('[column]x[/column]');
check("[column] Vorgabe col-md-6", str_contains($out, '<div class="col-md-6">'), $out);
$out = render_post('[iframe src="https://www.example.org/embed?a=1&b=2"]Titel[/iframe]');
check("[iframe] gueltige Adresse", str_contains($out, 'src="https://www.example.org/embed?a=1&#038;b=2"') && str_contains($out, "<figcaption>Titel</figcaption>"), $out);
$out = render_post('[paypal_donation button_id="ABC123"]');
check("[paypal_donation] gueltige Kennung", str_contains($out, "donate-sdk.js") && str_contains($out, 'hosted_button_id:"ABC123"'), $out);
$out = render_post('[age begin="2000-01-01" end="2010-06-30"]');
check("[age] Alter in Jahren", trim(strip_tags($out)) === "10", $out);
$out = render_post("[ak_spam_count]");
check("[ak_spam_count] ohne Akismet", str_contains($out, "nonexistent") && str_contains($out, 'class="widget blog-stats"'), $out);

/* -------------------------------------------------------------------------
 *  Hinweis vor eingebetteten Inhalten (iframe.php)
 * ---------------------------------------------------------------------- */

$_SERVER["HTTP_HOST"] = "example.test";
$_SERVER["HTTP_USER_AGENT"] = "Mozilla/5.0 (X11; Linux x86_64)";
// Facebook: Aus der Adresse kommt nur die Nummer in den Player, Beitraege bleiben bei Jetpack
add_shortcode("facebook", "facebook_media");
$out = render_post('[facebook url="https://www.facebook.com/seite/videos/3475300659370298/?x=&quot; onload=&quot;alert(1)" minutes="48&quot; onload=&quot;alert(1)"]Text <b onclick="alert(1)">fett</b>[/facebook]');
assert_harmless("Facebook-Video", $out);
$src = array_column(array_filter(attributes_of($out), static fn($a) => $a[0] === "iframe" && $a[1] === "src"), 2);
check("Facebook-Video: Player mit der Nummer", $src === ["https://www.facebook.com/plugins/video.php?show_text=false&href=https%3A%2F%2Fwww.facebook.com%2Fwatch%2F%3Fv%3D3475300659370298"], $out);
$out = render_post('[facebook media_id="3475300659370298" locked="1&quot; onload=&quot;alert(1)"]');
assert_harmless("Facebook-Video, gesperrt", $out);
check("Facebook-Video, gesperrt: am iframe vermerkt", array_column(array_filter(attributes_of($out), static fn($a) => $a[1] === "data-djs-locked"), 2) === ["1"], $out);
check("[iframe] ohne Bildunterschrift: keine leere", !str_contains(render_post('[iframe src="https://www.example.org/embed"][/iframe]'), "figcaption"));
check("Facebook-Beitrag ohne Jetpack: nichts", str_contains(render_post('[facebook url="https://www.facebook.com/seite/posts/123456789"]'), "no content"));
// erst hier, nicht schon beim Einlesen der Datei
if ($failed >= 0) {
    function jetpack_facebook_shortcode_handler($atts) { return "Jetpack: " . esc_url($atts["url"]); }
}
check("Facebook-Beitrag mit Jetpack: dessen Einbettung", str_contains(render_post('[facebook url="https://www.facebook.com/seite/posts/123456789"]'), "Jetpack: https://www.facebook.com/seite/posts/123456789"));

$_COOKIE = [];
Extensions_Plugin_Setup::$values = [
    "cookieconsent_enabled" => true,
    "cookie_link" => "Externe Inhalte erlauben",
    // Administrator einer Seite ohne unfiltered_html - der Customizer liess Attribute an <a> durch
    "cookie_before" => 'Info <a href="/datenschutz" onmouseover="alert(document.domain)" style="position:fixed;inset:0">Datenschutz</a>',
    "cookie_after" => 'Danach <a href="javascript:alert(1)">hier</a>',
];
$GLOBALS["djs_test_current_url"] = 'https://example.test/seite/"onmouseover="alert(1)';

// Adresse eines per oEmbed gelieferten iframes: WordPress laesst &quot; darin stehen
$embed = '<iframe src="https://evil.example/e/&quot;onmouseover=&quot;alert(document.domain)&quot;style=&quot;position:fixed;top:0;left:0;width:100%;height:100%&quot;x=&quot;" width="600"></iframe>';
$out = iframe_cookie_lazy_load("<p>Vorher</p>" . $embed);
assert_harmless("Hinweis: oEmbed-Adresse, Texte und Formular", $out);

$links = array_values(array_filter(attributes_of($out), static fn($a) => $a[0] === "a" && $a[1] === "href"));
check("Hinweis: Link im Text bleibt", in_array("/datenschutz", array_column($links, 2), true), $out);
check("Hinweis: kein style am Link im Text", !preg_match('~<a [^>]*href="/datenschutz"[^>]*style=~', $out), $out);
check("Hinweis: Link zur Quelle auf den Anbieter", (bool) array_filter(array_column($links, 2), static fn($href) => str_starts_with($href, "https://evil.example/e/")), $out);
$actions = array_column(array_filter(attributes_of($out), static fn($a) => $a[0] === "form" && $a[1] === "action"), 2);
check("Hinweis: Formularadresse ohne Anfuehrungszeichen", $actions === ["https://example.test/seite/onmouseover=alert(1)"], implode(" | ", $actions));
$waiting = array_column(array_filter(attributes_of($out), static fn($a) => $a[0] === "iframe" && in_array($a[1], ["src", "data-src"], true)), 2, 1);
check("Hinweis: iframe wartet auf Zustimmung", !isset($waiting["src"]) && str_starts_with($waiting["data-src"] ?? "", "https://evil.example/e/"), $out);

// Nach der Zustimmung setzt cookie.js den Player ohne Neuladen ein: Der Hinweis steht direkt vor seinem iframe, dessen
// eigene Rechte sind gemerkt - bis dahin hat es keine
$out = iframe_cookie_lazy_load('<p><iframe src="https://www.example.org/a" sandbox="allow-scripts allow-same-origin"></iframe><iframe src="https://www.example.org/b"></iframe></p>');
check("Hinweis und iframe stehen beieinander", preg_match_all('~<div data-djs-consent="">~', $out) === 2 && preg_match_all('~</div>\s*<iframe ~', $out) === 2, $out);
$rights = array_column(array_filter(attributes_of($out), static fn($a) => $a[0] === "iframe" && $a[1] === "data-sandbox"), 2);
$locked = array_column(array_filter(attributes_of($out), static fn($a) => $a[0] === "iframe" && $a[1] === "sandbox"), 2);
check("Rechte des iframes gemerkt, bis dahin keine", $rights === ["allow-scripts allow-same-origin"] && $locked === ["", ""], $out);

// Mit Zustimmung bleibt der Inhalt unberuehrt
$_COOKIE["cookieconsent_estatus"] = "allow";
$plain = '<p><iframe src="https://www.example.org/embed" width="600"></iframe></p>';
$out = iframe_cookie_lazy_load($plain);
check("Mit Zustimmung kein Hinweis", !str_contains($out, "cookies") && str_contains($out, 'src="https://www.example.org/embed"'), $out);

echo $failed === 0 ? "OK: $count Pruefungen\n" : "$failed von $count Pruefungen fehlgeschlagen\n";
exit($failed === 0 ? 0 : 1);
