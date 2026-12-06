<?php
/*
 * Created on   : Sun Dec 06 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : content.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 *
 * Fremdinhalte, die nicht ueber WordPress' Skriptverwaltung und nicht als <iframe> kommen:
 *   1. <script src="fremder Host"> im Inhalt und in Widgets (HTML-Block) - ohne Zustimmung zu
 *      Skripten entfernt. Der Spendenknopf von PayPal (Donate SDK) wird dabei durch einen
 *      schlichten Link auf dieselbe Spendenseite ersetzt, der nichts von PayPal laedt.
 *   2. Avatare von Gravatar - ohne Zustimmung zu Fremdinhalten ein eigenes Platzhalterbild.
 * Ausnahmen: Filter djs_scriptconsent_allow (Skripte) und djs_avatar_consent (Avatare).
 */
defined("ABSPATH") || exit;

$current_setup = Extensions_Plugin_Setup::instance();

if ($current_setup->get("scriptconsent_enabled")) {
    /**
     * Fremde <script src>-Angaben aus einem HTML-Stueck nehmen (ohne Zustimmung zu Skripten).
     */
    function djs_strip_foreign_scripts($html) {
        if (!is_string($html) || $html === "" || stripos($html, "<script") === false || is_admin() || is_feed() || isWebBot()
            || (isset($_COOKIE["scriptconsent_estatus"]) && $_COOKIE["scriptconsent_estatus"] === "allow")) {
            return $html;
        }

        // Spendenknopf von PayPal: SDK und Aufruf gehoeren zusammen - ersetzt durch einen Link
        $html = preg_replace_callback(
            '~<script\b[^>]*\bsrc=(["\'])[^"\']*paypalobjects\.com/donate/sdk/donate-sdk\.js[^"\']*\1[^>]*>\s*</script>\s*<script\b[^>]*>(.*?)</script>~is',
            static function ($m) {
                if (!preg_match('~hosted_button_id\s*:\s*(["\'])([A-Za-z0-9]+)\1~', $m[2], $id)) {
                    return "";
                }
                $url = "https://www.paypal.com/donate/?hosted_button_id=" . rawurlencode($id[2]);
                return '<a class="btn btn-primary djs-donate-link" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer"'
                    // Linkfarbe und Unterstreichung der Seitenleiste nicht erben
                    . ' style="margin:0.5rem 0;color:#fff;text-decoration:none">'
                    . esc_html__("Donate with PayPal", DJS_EXTENSIONS_PLUGIN) . "</a>";
            },
            $html
        ) ?? $html;

        // Alle uebrigen Skripte von fremden Hosts. An der Stelle des ersten steht ein Hinweis mit
        // Knopf - sonst bliebe z. B. eine Karte ohne jede Erklaerung leer.
        $hosts = [];
        $out = preg_replace_callback(
            '~<script\b[^>]*\bsrc=(["\'])([^"\']+)\1[^>]*>\s*</script>~is',
            static function ($m) use (&$hosts) {
                $src = html_entity_decode($m[2], ENT_QUOTES);
                if (!djs_script_is_foreign($src) || apply_filters("djs_scriptconsent_allow", false, "", $src)) {
                    return $m[0];
                }
                $host = (string) parse_url(strpos($src, "//") === 0 ? "https:" . $src : $src, PHP_URL_HOST);
                $first = empty($hosts);
                if ($host !== "") {
                    $hosts[$host] = true;
                }
                return $first ? "<!--djs-script-notice-->" : "";
            },
            $html
        );
        if ($out === null) {
            return $html;
        }
        if (strpos($out, "<!--djs-script-notice-->") !== false) {
            $notice = '<div class="cookies djs-script-notice"><h3>' . esc_html__("Third-party scripts", DJS_EXTENSIONS_PLUGIN) . '</h3><div class="inner cookies">'
                . '<p class="cookies">' . esc_html(sprintf(
                    /* translators: %s: Liste der Hostnamen */
                    __("This content needs scripts from %s. They are only loaded once you allow it.", DJS_EXTENSIONS_PLUGIN),
                    implode(", ", array_keys($hosts))
                )) . '</p>'
                . '<form class="cookies center"><button class="btn" type="button" onclick="allowScriptConsent();">'
                . esc_html__("Allow scripts", DJS_EXTENSIONS_PLUGIN) . '</button></form></div></div>';
            $out = str_replace("<!--djs-script-notice-->", apply_filters("djs_script_notice", $notice, array_keys($hosts)), $out);
        }
        return $out;
    }
    add_filter("the_content", "djs_strip_foreign_scripts", 16);
    add_filter("widget_block_content", "djs_strip_foreign_scripts", 16);
    add_filter("widget_custom_html_content", "djs_strip_foreign_scripts", 16);
    add_filter("widget_text", "djs_strip_foreign_scripts", 16);
}

if ($current_setup->get("cookieconsent_enabled")) {
    /*
     * Gravatar: Schon die Anfrage nach dem Bild uebertraegt die IP-Adresse und einen Hash der
     * E-Mail-Adresse des Kommentierenden an einen fremden Dienst. Ohne Zustimmung zu Fremdinhalten
     * steht dort ein eigenes Platzhalterbild.
     */
    add_filter("pre_get_avatar_data", static function ($args, $id_or_email) {
        if (is_admin() || isWebBot() || (isset($_COOKIE["cookieconsent_estatus"]) && $_COOKIE["cookieconsent_estatus"] === "allow")
            || apply_filters("djs_avatar_consent", false, $id_or_email)) {
            return $args;
        }
        $file = "images/avatar.svg";
        $args["url"]          = DJS_EXTENSIONS_PLUGIN_ASSETS_PATH_URI . $file . "?ver=" . (string) @filemtime(DJS_EXTENSIONS_PLUGIN_ASSETS_PATH . $file);
        $args["found_avatar"] = true;
        return $args;
    }, 20, 2);
}
