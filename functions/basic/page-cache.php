<?php
/*
 * Created on   : Wed Dec 02 2026
 * Author       : Daniel Jörg Schuppelius
 * Author Uri   : https://schuppelius.org
 * Filename     : page-cache.php
 * License      : GNU General Public License v3 or later
 * License Uri  : http://www.gnu.org/licenses/gpl.html
 */

defined('ABSPATH') or die('Hm, Are you ok?');

// Zusammenspiel mit dem Seiten-Cache von WP-Optimize.
//
// Dieses Plugin liefert dieselbe Adresse je nach Besucher unterschiedlich aus:
//   - scriptconsent_estatus: ohne Cookie steht der Dialog "Skripte von Drittanbietern" offen da,
//     nur mit "allow" werden Fremdskripte geladen (jscript.php)
//   - cookieconsent_estatus: nur mit "allow" stehen eingebettete Inhalte (iframes) direkt da,
//     sonst ein Hinweis mit Schaltflaeche (iframe.php)
//   - Suchmaschinen (isWebBot) bekommen alles ohne Dialog
// Ein Seiten-Cache, der das nicht unterscheidet, wuerde die Seite eines Besuchers mit Zustimmung
// an jemanden ausliefern, der abgelehnt hat. Deshalb:
//   1. Der Cache legt je Wert der beiden Cookies eine eigene Datei an (wpo_cache_cookies).
//   2. Suchmaschinen sind vom Cache ausgenommen - sie bekommen keine gespeicherte Seite und
//      erzeugen keine (Ausnahme bei den User-Agents, dasselbe Muster wie isWebBot).
//   3. Gespeichert wird nur bei den Werten, die cookie.js setzt (allow, dismiss) - sonst koennte
//      jemand mit erfundenen Cookie-Werten beliebig viele Cache-Dateien erzeugen.
// Ohne WP-Optimize bleibt das alles ohne Wirkung.

// Hochzaehlen, wenn sich die Regeln aendern oder der Aufbau des Skript-Dialogs: Die Einstellungen
// von WP-Optimize werden dann einmal neu geschrieben und der Cache geleert.
// 2: Der Dialog steht nicht mehr offen im HTML und hat zwei Knoepfe (1.16.0) - gespeicherte Seiten
//    zeigten sonst weiter den alten, offenen Dialog mit einer Fusszeile, die das Theme nicht mehr kennt.
// 3: "Ja" und "Nein" gelten fuer Skripte und Fremdinhalte zusammen, mit eigenen Texten (1.18.0)
// 4: kurze Knopftexte (1.19.0)
// 5: kurzer Knopftext auch im Hinweis fuer eingebettete Inhalte (1.20.0)
// 6: kurze Hinweistexte ueber und unter dem Knopf fuer eingebettete Inhalte (1.21.0)
// 7: Ueberschrift "Externer Inhalt" im Hinweis fuer eingebettete Inhalte (1.21.1)
// 8: Dialog des Cookie-Symbols mit kurzer Ueberschrift und kurzem Text (1.22.0)
const DJS_EXTENSIONS_CACHE_RULES = 8;
const DJS_EXTENSIONS_CACHE_RULES_OPTION = "djs_extensions_cache_rules";
const DJS_EXTENSIONS_CONSENT_COOKIES = ["scriptconsent_estatus", "cookieconsent_estatus"];
const DJS_EXTENSIONS_CONSENT_VALUES = ["allow", "dismiss"];
// Dieselben Kennungen wie isWebBot() (iframe.php und Core-Plugin) - bei Aenderungen dort hier
// nachziehen. WP-Optimize vergleicht jede Ausnahme woertlich (ohne Beachtung der Gross-/Kleinschreibung,
// irgendwo im User-Agent) und ohne Leerzeichen am Rand, darum einzeln; "ask" und "aol" greifen
// dadurch etwas weiter als bei isWebBot() - im Zweifel wird eine Seite nicht gecacht.
const DJS_EXTENSIONS_BOT_AGENTS = ["rambler", "abacho", "acoi", "accona", "aspseek", "altavista", "estyle", "scrubby", "lycos", "geona", "ia_archiver", "alexa", "sogou", "skype", "facebook", "twitter", "pinterest", "linkedin", "naver", "bing", "google", "yahoo", "duckduckgo", "yandex", "baidu", "teoma", "xing", "bot", "crawl", "slurp", "spider", "mediapartners", "ask", "aol"];

// 1. Je Cookie-Wert eine eigene Cache-Datei
add_filter("wpo_cache_cookies", function ($cookies) {
    return array_values(array_unique(array_merge((array) $cookies, DJS_EXTENSIONS_CONSENT_COOKIES)));
});

// 2. Suchmaschinen ausnehmen: ihre Kennungen kommen zu den Ausnahmen bei den User-Agents
//    (WP-Optimize > Cache > Erweiterte Einstellungen), vorhandene Eintraege bleiben stehen.
add_filter("wpo_cache_update_config", function ($config) {
    if (!is_array($config)) {
        return $config;
    }
    $agents = $config["cache_exception_browser_agents"] ?? [];
    $agents = is_array($agents) ? $agents : preg_split('/\R/', (string) $agents);
    $agents = array_values(array_filter(array_map("trim", array_filter((array) $agents, "is_string")), static fn(string $agent): bool => $agent !== ""));
    $known = array_map("strtolower", $agents);
    foreach (DJS_EXTENSIONS_BOT_AGENTS as $agent) {
        if (!in_array($agent, $known, true)) {
            $agents[] = $agent;
        }
    }
    $config["cache_exception_browser_agents"] = $agents;
    return $config;
});

// 3. Nur bekannte Cookie-Werte speichern
add_filter("wpo_can_cache_page", function ($can_cache) {
    foreach (DJS_EXTENSIONS_CONSENT_COOKIES as $cookie) {
        if (isset($_COOKIE[$cookie]) && $_COOKIE[$cookie] !== "" && !in_array($_COOKIE[$cookie], DJS_EXTENSIONS_CONSENT_VALUES, true)) {
            return false;
        }
    }
    return $can_cache;
});

// Die Regeln stehen in den Einstellungen von WP-Optimize, die nur beim Speichern neu entstehen.
// Nach einem Update dieses Plugins einmal von selbst: Einstellungen neu schreiben und den Cache
// leeren (seine Dateien sind noch ohne Unterscheidung nach Cookie entstanden).
add_action("admin_init", function (): void {
    if (!class_exists("WPO_Cache_Config") || !current_user_can("manage_options") || (int) get_option(DJS_EXTENSIONS_CACHE_RULES_OPTION) === DJS_EXTENSIONS_CACHE_RULES) {
        return;
    }
    $config = WPO_Cache_Config::instance();
    // true: die Konfigurationsdatei nur schreiben, wenn es sie schon gibt (Cache war schon einmal an)
    $config->update($config->get(), true);
    if (function_exists("WP_Optimize") && method_exists(WP_Optimize(), "get_page_cache")) {
        WP_Optimize()->get_page_cache()->purge();
    }
    update_option(DJS_EXTENSIONS_CACHE_RULES_OPTION, DJS_EXTENSIONS_CACHE_RULES, false);
});
