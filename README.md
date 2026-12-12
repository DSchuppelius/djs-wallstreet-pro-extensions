# DJS-Wallstreet-Pro Extensions

![Plugin](assets/images/screenshot.png)


## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.22.6
-   **Requires at least:** 5.3
-   **Tested up to:** 6.0
-   **Requires PHP:** 5.6
-   **Requires MySQL:** 5.0
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## Description

A Plugin to extend the theme DJS-Wallstreet-Pro

## Tests

PHP tests run on the command line without a database. They load only the plain helper files of
the WordPress installation the plugin lives in (or of the directory given as first argument):

    php tests/shortcodes.test.php [wordpress-directory]
    php tests/stats.test.php [wordpress-directory]

`tests/customizer-defaults.test.php` runs without WordPress: settings in `wallstreet_pro_options`
are registered with `option_setting()` (`functions/customizer/customizer-extensions.php`), their
default comes only from `plugin_setup_data.php`. `tests/includes.test.php` fails on any
`include`/`require` with a relative path.
