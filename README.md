# DJS-Wallstreet-Pro Extensions

![Plugin](assets/images/screenshot.png)


## Developing

-   **Contributors:** DSchuppelius
-   **Version:** 1.32.0
-   **Requires at least:** 5.3
-   **Tested up to:** 6.0
-   **Requires PHP:** 5.6
-   **Requires MySQL:** 5.0
-   **License:** GNU General Public License v3 or later
-   **License URI:** http://www.gnu.org/licenses/gpl.html

## Description

A Plugin to extend the theme DJS-Wallstreet-Pro

## Embedded videos

Videos at ZDF, 3sat, ARTE, ARD and YouTube are checked by the server, without data of the visitors and
without access keys: in the background (25 posts twice a day, filter `djs_video_cron_step`), when a post
is shown and with the button under Tools > Check videos. Visitors see a notice instead of the player if
a video no longer exists, or a link if the provider does not allow the embedding.

**Tools > Check videos** lists the posts whose video ends within the next four weeks and those whose
video is gone, each with a ready-made search at the providers. A new address takes the place of the old
video in the text (block, shortcode, iframe or plain address; the caption stays); the previous state
remains as a revision.

For a video that is gone or ends soon, the background searches once a week for a new upload of the same
programme and suggests up to three addresses, all of them checked at the provider. If the title clearly
matches, the address is already in the field; no post changes by itself. Two sources:

-   the media libraries of ARD, ZDF, 3sat and ARTE via the directory [MediathekViewWeb](https://mediathekviewweb.de),
    without an access key. Only the title is sent, no address of the website
-   YouTube via the YouTube Data API, with a key of your own (free): on the same page, or as
    `DJS_YOUTUBE_API_KEY` in `wp-config.php`. Only channels from which a video is already shown on the
    website are considered

`add_filter( 'djs_video_find_enabled', '__return_false' )` turns the search off.

Videos at Facebook are embedded with the player of Facebook, without its script: paste the address
(`facebook.com/<page>/videos/<number>/`, `/watch/?v=<number>`, `/reel/<number>`) in the editor, enter it under
Tools > Check videos, or use the shortcode:

    [facebook url="https://www.facebook.com/<page>/videos/<number>/" minutes="48"]Caption[/facebook]

Facebook does not allow automatic queries. The server therefore never asks it anything: such a video always counts
as available, and its running time is what `minutes` says. Short addresses (`fb.watch`, `facebook.com/share/`) do
not contain the number of the video; open them and take the address of the page. Posts and photos of Facebook are
left to Jetpack.

Some pages do not allow their videos to be embedded; the player then only says so. `locked="1"` replaces it with a
notice and a link to Facebook, for which visitors do not have to agree to external content. Tools > Check videos >
"At Facebook" lists all videos there and has fields for both, so nobody needs to write the shortcode.

The check also reads the running time, the channel or series, the day of publication and - except for
YouTube - the day until which the video is available. A video past that day counts as gone, even if
the page of the provider still answers. For other plugins and themes:

| Function | Result |
| --- | --- |
| `djs_video_post_facts( $post_id )` | stored facts of the first video of a post that still exists: `provider`, `name`, `id`, `link`, `state` (`ok`, `gone`, `locked`, `unknown`), `seconds`, `title`, `source`, `published`, `until`, `text`. With several videos in the post, `parts` holds these facts for each of them. Empty without a checked video; never asks a provider |
| `djs_video_parts( $facts )` | the facts of all videos of a post, also if there is only one |
| `djs_video_post_finds( $post_id )` | new addresses found for the videos of a post |
| `djs_video_find( $content )` | the videos in a stored text, without rendering it |
| `djs_video_check_post( $post_id )` | checks a post now; action `djs_video_post_checked` afterwards |

## Figures for the site: [djs_stat]

Shows figures of the site as a list, e.g. in the sidebar block "Blog Statistik" next to
`[jp_bf_count]` and `[ak_spam_count]`:

    [djs_stat value="visitors_today, views_30, views_total, countries_30, posts, comments"]
    [djs_stat value="devices_30, browsers_30, origins_total" top="3"]
    [djs_stat value="online"]Right now: [/djs_stat]

| Value | Meaning |
| --- | --- |
| `visitors`, `visits`, `views`, `countries` | visitor statistics, with a period: `_today`, `_yesterday`, `_2` to `_365` (days up to today) or `_total` (everything in the monthly statistics; page views and visitors include the months taken over from Jetpack). Without a period: 30 days |
| `devices`, `browsers`, `systems`, `sources`, `languages`, `origins` | distribution of the visits by device, browser, operating system, source (search engines, social networks ...), language and country: one line with the most frequent entries and their share ("Devices: 62 % Desktop, 35 % Phone, 3 % Tablet"). Period as above, number of entries with `top="3"` (1 to 10) |
| `online` | visits with a page view in the last five minutes |
| `posts`, `comments` | published posts and approved comments |

Several values give one line each with its own label ("Today: 12 visitors"); a single value takes
the text between the tags as label. `class`, `style` and `id` as with `[div]`.

The figures of the visitor statistics only appear once the site allows it under Settings >
Visitor statistics ("Show figures publicly") - shortcodes can be set by everyone who writes posts,
the evaluation is reserved for those who may open it. Results are kept for five minutes (`online`:
one minute, filter `djs_stat_cache_seconds`).

### Charts: [djs_stat_chart]

Draws the same figures with the chart component of DJS-Wallstreet-Pro AngularJS (`[djs-chart]`,
Chart.js served locally). The data is part of the page, nothing is fetched afterwards:

    [djs_stat_chart value="months_24" title="Visitors and page views per month"]
    [djs_stat_chart value="days_30" type="area"]
    [djs_stat_chart value="origins_365" top="8" title="Countries"]

| Value | Chart |
| --- | --- |
| `days_30` | visitors and page views per day (2 to 365 days), line |
| `months_12` | per month (2 to 240, including the months taken over from Jetpack), bars |
| `years` | per year, bars |
| `devices`, `browsers`, `systems`, `sources`, `languages`, `origins` | distribution of the visits as a ring, period as for `[djs_stat]`, `top="5"` entries, the rest as "Other" |

In `days`, `months` and `years` a dashed line shows the page views of automated visits (possible
bots, see below) next to the counted figures - they are not part of visitors and page views.
Over the bars of `months` and `years` it runs as a line (chart type `combo`). `bots="0"` leaves
it out. Needs DJS-Wallstreet-Pro AngularJS 1.15.0 (`dashed`); with an older version the line is
solid.

Chart.js is loaded like for `[djs-chart]`: the shortcode is one of the chart shortcodes of the
AngularJS plugin (filter `djs_charts_shortcodes`, AngularJS 1.16.0). Single posts, pages and
widgets load it from the start, lists (home page, archives) only once a chart is put out.

`type` takes any chart type of `[djs-chart]` (bar, hbar, line, area, pie, doughnut ...), `title`,
`height`, `class` and `id` are passed on. The setting "Show figures publicly" applies here too.

## Visitor statistics: automated visits

Crawlers and test runs that execute JavaScript and do not identify themselves as bots report
their page views like a visitor. A visit counts as automated when it reached the maximum of 300
page views, or when it viewed at least 20 pages with less than 2 seconds per page on average
(crawlers usually report no time at all). Such visits stay stored but are left out everywhere:
evaluation, monthly statistics, `[djs_stat]` and `[djs_stat_chart]`. The evaluation states how
many there are in the period and shows them on request; its course shows their page views as a
dashed line. The monthly statistics keep them per month in a row of their own (dim `auto`). Filters: `djs_stats_auto_views`,
`djs_stats_auto_seconds`.

## Tests

PHP tests run on the command line without a database. They load only the plain helper files of
the WordPress installation the plugin lives in (or of the directory given as first argument):

    php tests/shortcodes.test.php [wordpress-directory]
    php tests/stats.test.php [wordpress-directory]
    php tests/stats-public.test.php [wordpress-directory]

`tests/customizer-defaults.test.php` runs without WordPress: settings in `wallstreet_pro_options`
are registered with `option_setting()` (`functions/customizer/customizer-extensions.php`), their
default comes only from `plugin_setup_data.php`. `tests/includes.test.php` fails on any
`include`/`require` with a relative path.
