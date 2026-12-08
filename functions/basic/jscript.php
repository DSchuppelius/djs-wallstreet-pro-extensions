<?php
/*
 * Created on   : Wed Apr 22 2023
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : jscript.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
$current_setup = Extensions_Plugin_Setup::instance();

if ($current_setup->get("scriptconsent_enabled")) {
    /**
     * Merker: Wurde auf dieser Seite ein Fremdskript gesperrt, fuer das es im Inhalt keinen
     * eigenen Hinweis gibt? Nur dann leuchtet das Cookie-Symbol (siehe unten).
     */
    function djs_scriptconsent_blocked(bool $mark = false): bool {
        static $blocked = false;
        if ($mark) {
            $blocked = true;
        }
        return $blocked;
    }

    function script_cookie_lazy_load() {
        $wp_scripts = wp_scripts();
        // Fremdskripte nur mit ausdruecklicher Zustimmung laden ("dismiss" blockiert weiter)
        if ((!isset($_COOKIE["scriptconsent_estatus"]) || $_COOKIE["scriptconsent_estatus"] !== "allow") && !isWebBot()) {
            foreach ($wp_scripts->registered as $jscript) {
                if (!djs_script_is_foreign($jscript->src))
                    continue;
                // Nur angemeldet, aber auf dieser Seite gar nicht gebraucht: fehlt auch nicht
                if (wp_script_is($jscript->handle, "enqueued"))
                    djs_scriptconsent_blocked(true);
                wp_deregister_script($jscript->handle);
            }
        }
    }
    add_action("wp_enqueue_scripts", "script_cookie_lazy_load", 15);

    /**
     * Ist die Adresse eines Skripts fremd (anderer Host als diese Website)?
     */
    function djs_script_is_foreign($src): bool {
        if (!is_string($src) || $src === "" || (str_starts_with($src, "/") && !str_starts_with($src, "//"))) {
            return false;
        }
        $host = wp_parse_url($src, PHP_URL_HOST);
        if (!is_string($host) || $host === "") {
            return false;
        }
        $own = array_filter([
            wp_parse_url(home_url(), PHP_URL_HOST),
            wp_parse_url(site_url(), PHP_URL_HOST),
            wp_parse_url(content_url(), PHP_URL_HOST),
            isset($_SERVER["HTTP_HOST"]) ? preg_replace('/:\d+$/', "", (string) $_SERVER["HTTP_HOST"]) : "",
        ]);
        foreach ($own as $mine) {
            if (strcasecmp($host, (string) $mine) === 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * Adresse einer Datei, die Jetpack ueber sein CDN ausliefert (Site Accelerator:
     * c0.wp.com/c/<Version>/wp-includes/..., /p/<Plugin>/<Version>/..., /t/<Theme>/<Version>/...),
     * wieder auf dieser Website. Leer, wenn die Adresse nicht von dort stammt oder die Datei fehlt.
     */
    function djs_script_from_jetpack_cdn($src): string {
        if (!is_string($src) || !preg_match('~^(?:https?:)?//c0\.wp\.com/([cpt])/([^?#]+)~', $src, $m)) {
            return "";
        }
        $parts = explode("/", $m[2]);
        if ($m[1] === "c") {
            $ver  = array_shift($parts);
            $path = implode("/", $parts);
            $file = ABSPATH . $path;
            $url  = site_url("/" . $path);
        } else {
            $slug = array_shift($parts);
            $ver  = array_shift($parts);
            $path = implode("/", $parts);
            $root = $m[1] === "p" ? WP_PLUGIN_DIR : get_theme_root($slug);
            $file = $root . "/" . $slug . "/" . $path;
            $url  = ($m[1] === "p" ? plugins_url() : get_theme_root_uri($slug)) . "/" . $slug . "/" . $path;
        }
        if ($path === "" || str_contains($path, "..") || !is_file($file)) {
            return "";
        }
        return add_query_arg("ver", rawurlencode((string) $ver), $url);
    }

    /*
     * Zweite Sperre, beim Ausgeben: script_cookie_lazy_load sieht nur Skripte, die bis dahin
     * angemeldet sind. Was spaeter kommt (Jetpack-Statistik im Footer, Google-Tag von Site Kit)
     * oder erst beim Ausgeben auf einen fremden Host umgeschrieben wird (Jetpack liefert
     * WordPress-eigene Skripte ueber c0.wp.com), wurde trotzdem geladen. Ohne Zustimmung gilt:
     * Ein eigentlich lokales Skript kommt wieder von dieser Website, ein fremdes entfaellt samt
     * seinen Inline-Zusaetzen. Ausnahmen: Filter djs_scriptconsent_allow (Handle, Adresse).
     */
    add_filter("script_loader_src", static function ($src, $handle) {
        if (is_admin() || !djs_script_is_foreign($src) || isWebBot()
            || (isset($_COOKIE["scriptconsent_estatus"]) && $_COOKIE["scriptconsent_estatus"] === "allow")
            || apply_filters("djs_scriptconsent_allow", false, $handle, $src)) {
            return $src;
        }
        // Jetpack hat die Anmeldung selbst schon umgeschrieben (c0.wp.com): zurueck zur eigenen Datei
        $own = djs_script_from_jetpack_cdn($src);
        if ($own !== "") {
            return $own;
        }
        $scripts = wp_scripts();
        $item    = $scripts->registered[$handle] ?? null;
        $local   = $item ? (string) $item->src : "";
        if ($local === "" || djs_script_is_foreign($local)) {
            djs_scriptconsent_blocked(true);
            return "";
        }
        // Wie WP_Scripts::do_item: relative Adresse ergaenzen, Version anhaengen
        if (!preg_match('|^(https?:)?//|', $local) && !($scripts->content_url && str_starts_with($local, $scripts->content_url))) {
            $local = $scripts->base_url . $local;
        }
        $ver = $item->ver === null ? "" : ($item->ver ?: $scripts->default_version);
        if (isset($scripts->args[$handle])) {
            $ver = $ver ? $ver . "&amp;" . $scripts->args[$handle] : $scripts->args[$handle];
        }
        return $ver ? add_query_arg("ver", $ver, $local) : $local;
    }, PHP_INT_MAX, 2);

    // Stylesheets entfallen nie - aber die ueber Jetpacks CDN kommen ohne Zustimmung von hier
    add_filter("style_loader_src", static function ($src, $handle) {
        if (is_admin() || isWebBot() || (isset($_COOKIE["scriptconsent_estatus"]) && $_COOKIE["scriptconsent_estatus"] === "allow")
            || apply_filters("djs_scriptconsent_allow", false, $handle, $src)) {
            return $src;
        }
        $own = djs_script_from_jetpack_cdn($src);
        return $own !== "" ? $own : $src;
    }, PHP_INT_MAX, 2);

    /*
     * Cookie-Symbol: oeffnet den Dialog. Der Dialog geht nicht mehr von selbst auf - solange noch
     * nichts entschieden ist und auf dieser Seite wirklich ein Fremdskript gesperrt wurde, leuchtet
     * stattdessen das Symbol (Klasse is-pending, Aussehen im Theme; cookie.js nimmt sie mit der
     * Entscheidung wieder weg). Spaet im Footer, weil die Skripte des Footers erst mit Prioritaet 20
     * ausgegeben werden und der Merker vorher unvollstaendig waere.
     */
    add_action('wp_footer', function() {
        $pending = !isset($_COOKIE["scriptconsent_estatus"]) && !isWebBot() && djs_scriptconsent_blocked();
        $title   = $pending
            ? __("Third-party scripts are switched off on this page. Click to decide.", DJS_EXTENSIONS_PLUGIN)
            : __("Third-party scripts", DJS_EXTENSIONS_PLUGIN);
        echo '<div class="cookie-control' . ($pending ? ' is-pending' : '') . '"><button id="cookie-settings" class="not cookie-settings-btn material-icons"
                    type="button" title="' . esc_attr($title) . '" aria-label="' . esc_attr($title) . '"
                    aria-haspopup="dialog" aria-controls="script_fullscreen"
                    onclick="toggleScriptConsent();">cookie</button></div>';
    }, 1000);

    /**
     * Beschriftung eines Dialog-Knopfs. Die Vorgaben sind seit 1.19.0 kurz; steht in den
     * Einstellungen noch der fruehere lange Satz (unveraendert uebernommen, englisch oder
     * uebersetzt), gilt ebenfalls die kurze Vorgabe. Eigene Texte bleiben, wie sie sind.
     */
    function djs_scriptconsent_label(string $key): string {
        $short = [
            "script_link"          => __("Allow scripts", DJS_EXTENSIONS_PLUGIN),
            "noscript_link"        => __("Decline", DJS_EXTENSIONS_PLUGIN),
            "script_cookie_link"   => __("Allow scripts and external content", DJS_EXTENSIONS_PLUGIN),
            "script_cookie_nolink" => __("Decline", DJS_EXTENSIONS_PLUGIN),
        ];
        $long = [
            "script_link"          => "Yes, I would like to activate the external scripts on this page...",
            "noscript_link"        => "No, I do not like to activate the external scripts on this page...",
            "script_cookie_link"   => "Yes, I want to accept the third-party cookies, the external content and the external scripts.",
            "script_cookie_nolink" => "No, I do not want to accept the third-party cookies, the external content and the external scripts.",
        ];
        $text = trim((string) Extensions_Plugin_Setup::instance()->get($key));
        // translate(): die frueheren Saetze stehen weiter in der Sprachdatei
        if ($text === "" || $text === $long[$key] || $text === translate($long[$key], DJS_EXTENSIONS_PLUGIN)) {
            return $short[$key];
        }
        return $text;
    }

    function show_scriptconsent() {
        $setup       = Extensions_Plugin_Setup::instance();
        $actual_link = esc_url(home_url(add_query_arg(null, null)));

        echo '<div id="script_fullscreen" role="dialog" aria-labelledby="script_title">';

        echo '<div class="title_row">';
        echo '<h3 id="script_title">' . esc_html__("Third-party scripts", DJS_EXTENSIONS_PLUGIN) . '</h3>';
        echo '<button type="button" class="not close material-icons"
                        aria-label="' . esc_attr__("Close", DJS_EXTENSIONS_PLUGIN) . '"
                        onclick="closeScriptConsent();">close</button>';
        echo '</div>';

        echo '<p>' . wp_kses_post($setup->get("script_before")) . '</p>';

        // Zwei Knoepfe: erlauben oder ablehnen. Werden auch Fremdinhalte abgefragt (eingebettete
        // Videos und Karten, Gravatar), gelten beide fuer alles zusammen - fuer Gravatar gibt es im
        // Beitrag keinen eigenen Hinweis, und zuruecknehmen laesst sich die Zustimmung nur hier.
        $all   = (bool) $setup->get("cookieconsent_enabled");
        $allow = $all ? "allowAllConsent();" : "allowScriptConsent();";
        $deny  = $all ? "denyAllConsent();" : "dismissScriptConsent();";
        $yes   = djs_scriptconsent_label($all ? "script_cookie_link" : "script_link");
        $no    = djs_scriptconsent_label($all ? "script_cookie_nolink" : "noscript_link");
        echo '<form class="script center" action="' . $actual_link . '">';
        echo '<button class="btn ok" type="button" onclick="' . $allow . '">'
           . esc_html($yes) . '</button> ';
        echo '<button class="btn no" type="button" onclick="' . $deny . '">'
           . esc_html($no) . '</button>';
        echo '</form>';
        echo '</div>';
    }

    add_action('wp_footer', 'show_scriptconsent');
}
