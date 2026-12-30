<?php
/*
 * Created on   : Wed Dec 30 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : phpstan-bootstrap.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */
// Nur fuer PHPStan (phpstan.neon.dist): Konstanten, die erst zur Laufzeit feststehen, weil WordPress
// den Ordner des Plugins liefert. Ohne sie haelt die Analyse jede Verwendung fuer einen Fehler.
if (PHP_SAPI !== "cli") {
    exit;
}

define("WPINC", "wp-includes");
define("DJS_EXTENSIONS_PLUGIN", "djs-wallstreet-pro-extensions");
define("DJS_EXTENSIONS_PLUGIN_DIR", dirname(__DIR__) . "/");
define("DJS_EXTENSIONS_PLUGIN_DIR_URI", "https://example.org/wp-content/plugins/djs-wallstreet-pro-extensions/");
define("DJS_EXTENSIONS_PLUGIN_ASSETS_PATH", DJS_EXTENSIONS_PLUGIN_DIR . "assets/");
define("DJS_EXTENSIONS_PLUGIN_ASSETS_PATH_URI", DJS_EXTENSIONS_PLUGIN_DIR_URI . "assets/");
define("DJS_EXTENSIONS_PLUGIN_FUNCTIONS_PATH", DJS_EXTENSIONS_PLUGIN_DIR . "functions/");

// Aus dem AngularJS-Plugin, wenn es aktiv ist (functions/basic/stats-admin.php prueft das mit defined())
define("DJS_ANGULARJS_PLUGIN_ASSETS_PATH", dirname(__DIR__, 2) . "/djs-wallstreet-pro-angularjs/assets/");
define("DJS_ANGULARJS_PLUGIN_ASSETS_PATH_URI", "https://example.org/wp-content/plugins/djs-wallstreet-pro-angularjs/assets/");
