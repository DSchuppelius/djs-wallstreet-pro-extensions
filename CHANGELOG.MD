### Versionhistory

#### Version 1.32.2:
    1. Fixed: with PHP 8.0 and WordPress before 6.5, reading the data of a video from the page of its
       broadcaster ended in a fatal error. array_is_list() only exists from PHP 8.1 on, WordPress
       supplies it from 6.5 on
    2. .htaccess: composer.json, composer.lock and the files of PHPStan are not delivered by Apache (404)
    3. Tests: GitHub runs them with PHP 8.0 and 8.4 on every push to main and every pull request, together
       with a static analysis (.github/workflows/ci.yml, composer stan)

#### Version 1.32.1:
    1. .htaccess: Git data, tests and command line scripts are no longer delivered by Apache (404).
       Before, .git/config could be read where the plugin is a Git working copy, and the tests
       could be run by visitors

#### Version 1.32.0:
    1. Videos at Facebook that may not be embedded: instead of a player that only shows an error, visitors
       get the notice "Video only available at Facebook" with a link, as for ARD. They do not have to agree
       to external content for it. Shortcode: [facebook url="..." minutes="52" locked="1"]
    2. Tools > Check videos has a new list "At Facebook" with all videos there. Running time and "does not
       allow embedding" can be entered for videos that are already in a post, until now only when an
       address was replaced
    3. Fixed: in an embed block, a player of ZDF, 3sat, ARTE, ARD or Facebook brought its own frame along: one
       figure inside the other, with an empty caption and too much space below. The block keeps its frame,
       alignment and caption. Shortcodes without a caption no longer print an empty one either
    4. Fixed: the short text of a video ended after a date or an abbreviation ("On 6.", "Prof."), and a list
       of addresses left only its dashes. Texts already stored are renewed with the next check of the video
    5. Tests: locked videos, frames, short texts (tests/video-facts.test.php, tests/shortcodes.test.php)

#### Version 1.31.0:
    1. Videos at Facebook can be embedded: by pasting the address in the editor, with the shortcode
       [facebook url="..." minutes="48"] or under Tools > Check videos, where they take the place of a
       video that is gone. The player appears after "Allow external content", like that of any other
       provider, and needs no script of Facebook
    2. Fixed: with Jetpack, such an address left an empty space. Jetpack relies on the script of Facebook,
       which is only loaded for visitors who agreed to third-party scripts. Posts and photos of Facebook
       are still left to Jetpack
    3. Facebook does not allow automatic queries, so the server never asks it anything. The running time is
       entered by hand: Tools > Check videos shows a field for it as soon as the address is one of Facebook
    4. Tools > Check videos also links to the search at Facebook and explains what to do with a short
       address (fb.watch, facebook.com/share)
    5. Tests: addresses, shortcode, replacing, no query to Facebook (tests/video-facts.test.php,
       tests/shortcodes.test.php)

#### Version 1.30.0:
    1. Embedded videos: for a video that no longer exists or ends within four weeks, the background
       searches once a week for a new upload of the same programme. Tools > Check videos lists the
       suggestions under "New address found": title, broadcaster, running time and deadline, up to
       three per video, all of them checked at the provider. If the title clearly matches, the address
       is already in the field. "None of them fits" keeps a suggestion away for good. No post changes by
       itself
    2. The search covers the media libraries of ARD, ZDF, 3sat and ARTE (directory: MediathekViewWeb) and,
       with a key of your own for the YouTube Data API, the YouTube channels from which a video is
       already shown on the website. The key is entered on the same page or set as DJS_YOUTUBE_API_KEY
       in wp-config.php
    3. Posts with several videos: the facts now cover every one of them ("parts"), so far only the first.
       The deadline is that of the video that ends next, a part that is gone gets its notice even if the
       first one still runs. After the update these posts are checked once more in the background
    4. Allowing external content no longer reloads the page: the players appear in the place of the
       notices. A press on the button of a preview image therefore starts the video as well - after a
       reload the browser did not let it play by itself. Other scripts can join in with the event
       "djs-cookie-consent"
    5. Tools > Check videos can be used on a phone: the rows are stacked instead of running off the screen
    6. Tests: comparing titles, ranking and checking the finds (tests/video-finds.test.php), several
       videos in a post (tests/video-facts.test.php), consent without a reload (tests/shortcodes.test.php)

#### Version 1.29.0:
    1. Embedded videos: the background goes on every five minutes as long as posts are waiting for their
       check. With 25 posts twice a day, a website with 800 videos needed more than two weeks until
       every running time was known - and the evening programme of the media library drew from the
       few that were. Tools > Check videos names the number that is left
    2. Fixed: if a provider only said that a video exists, but gave no details (YouTube asking for a
       sign-in, for example), the known running time was replaced by nothing. It stays now, and a
       post whose running time is still missing is checked again after two days instead of two weeks
    3. Tests: known details stay, the background goes on and stops (tests/video-facts.test.php)

#### Version 1.28.0:
    1. Embedded videos: running time, channel or series, day of publication and - at ZDF, 3sat, ARTE
       and ARD - the day until which a video is available are read by the server and stored with the
       post (functions/basic/video-facts.php). Without access keys and without data of the visitors;
       in the background (25 posts twice a day), after saving a post and in the manual run, never
       while a page is being shown. djs_video_post_facts() gives them to other plugins
    2. A video past its deadline now counts as gone. ZDF keeps the page of such a video and answers
       with 200 - visitors got an empty player
    3. A YouTube video whose owner does not allow the embedding is recognised; the notice links to the
       video at the provider (so far only ARD)
    4. Tools > Check videos: new list "Ending soon" (the next four weeks), a ready-made search for
       every video and a field for its new address. The new video takes the place of the old one in
       the text - block, shortcode, iframe or plain address -, the caption stays, the previous state
       remains as a revision. The list of missing videos is split into pages of 50 (it ended at 500)
    5. The notice for a missing video offers a search for the title at the provider and at YouTube. It
       also appears where WordPress only had the plain address left: a provider no longer delivers a
       player for a video that is gone, so the page showed a dead link or nothing at all. If the video
       still runs and the provider just did not answer, a link "Watch at ..." takes that place
    6. The check finds the videos of a post in its stored text (djs_video_find) instead of rendering it:
       no shortcodes run and no oEmbed request goes out just to read an address
    7. Tests: tests/video-facts.test.php (addresses, finding and replacing in all forms, answers of the
       five providers, deadline)

#### Version 1.27.3:
    1. Notice for a video that can no longer be played (or only at the broadcaster): the text was
       dimmed with opacity 0.8, which dimmed the link in it as well - measured live in the dark
       scheme 3.8:1 for the text and 3.3:1 for the link "Bei ARD ansehen". The text is now dimmed
       through its color with the token of the theme (--text-muted-share, 92 % without the theme,
       theme 3.63.11), the link keeps its full color; on the notice, which is lighter than the
       content, it takes the theme color for tiles (--primary-text-on-tile) like the related posts
    2. Tests: tests/muted-text.test.php - no fixed value below 92 % for text in the stylesheets of
       the site (embed, popup, style), the exceptions (icon, preview image) with a reason
    3. tests/stats.test.php failed on PHP 8.0 to 8.2: the case for IPv6 addresses of one /64 used
       the documentation range 2001:db8::/32, which PHP up to 8.2 counts as reserved - those
       addresses were no visitor addresses there and the limit per network did not apply. The
       case now uses a public prefix; the plugin itself is unchanged (such addresses never visit)

#### Version 1.27.2:
    1. Visitor statistics, [djs_stat_chart]: the home page no longer loads Chart.js and
       djs-charts.js (about 85 kB compressed) because a listed post contains a statistics chart.
       The plugin reported the shortcode itself through the filter djs_charts_needed, for every
       post of the main query - also on lists, where the post is not shown at all (here: a post
       with the format aside, which the home page leaves out). The shortcode is now added to the
       chart shortcodes of the AngularJS plugin (filter djs_charts_shortcodes, AngularJS 1.16.0),
       so the same rules as for [djs-chart] apply: single posts, pages and widgets load from the
       start, lists only once a chart is actually put out. With an older AngularJS plugin (from
       1.15.1) the shortcode still loads the scripts when it is put out, only the stylesheet then
       comes at the end of the page
    2. Tests: tests/stats-public.test.php checks the filter; new tests/stats-chart-loading.test.php
       runs the real chart module of the AngularJS plugin next to it (5 cases: home page with a
       listed statistics chart, single view, widget, list and single view without a chart) and
       is skipped when that plugin is missing or older than 1.16.0

#### Version 1.27.1:
    1. Block editor, "Justify" button for paragraphs: the script no longer depends on
       "wp-editor". The hook also runs in the widgets editor, where WordPress reported the package
       as enqueued incorrectly and the editor threw "Store core/interface is already registered".
       It now depends on exactly the packages it uses (block-editor, blocks, components, compose,
       dom-ready, element, hooks) - before, some of them only arrived through wp-editor
    2. The button and the block style are labelled in the language of the website ("Justify",
       German "Blocksatz") instead of always in German
    3. tests/editor-scripts.test.php: every wp.<package> a script uses is a dependency, no unused
       ones, and no block editor script depends on wp-editor

#### Version 1.27.0:
    1. New option in the Customizer, section of the script consent: "Serve search engines from
       the page cache" (default: off). Search engines were excluded from the page cache of
       WP-Optimize because they got their own version of every page - external scripts and
       embedded content without the consent notice. With the option they count as visitors who
       have not decided: same page, so the same cached file. Both belong together - a search
       engine that reached the cache and still got everything would leave its version there for
       visitors who have not consented. Filter djs_extensions_cache_for_bots
    2. The exceptions for user agents in WP-Optimize follow the option: the identifiers of the
       search engines are added, or removed again with the option on. Other entries stay. A
       change rewrites the settings of WP-Optimize and empties its cache once, right after
       saving in the Customizer
    3. All places that ask for consent use djs_consent_bot() instead of isWebBot().
       tests/page-cache.test.php: the exceptions, that nobody served from the cache gets a
       version of their own, and that no file asks past the option

#### Version 1.26.0:
    1. Possible bots as a dashed line: the course in the evaluation and the charts days, months
       and years of [djs_stat_chart] show the page views of automated visits next to the counted
       figures (which stay without them). Over bars the line runs on top (chart type combo);
       [djs_stat_chart bots="0"] leaves it out. Needs DJS-Wallstreet-Pro AngularJS 1.15.0 for
       the dashes
    2. Monthly statistics: the automated visits of a month are kept in a row of their own (dim
       "auto"), from the next summary of the current month on - earlier months have none
    3. Evaluation: the table below the course lists the page views of possible bots per day

#### Version 1.25.0:
    1. Visitor statistics: automated visits are no longer counted. Crawlers and test runs that
       execute JavaScript and do not identify themselves as bots reported their page views like
       a visitor - on one day 15 of 203 visits accounted for 3,400 of 3,850 page views. A visit
       counts as automated when it reached the maximum of 300 page views or viewed at least 20
       pages with less than 2 seconds per page on average (filters djs_stats_auto_views,
       djs_stats_auto_seconds). Such visits stay stored but are left out of the evaluation, the
       network view, the monthly statistics, [djs_stat] and [djs_stat_chart]
    2. Evaluation: a line below the key figures states how many automated visits and page views
       are left out in the period; "Show them" lists only these (also for the CSV export)
    3. The summary of the current month follows with its next daily run; months that are already
       closed keep their figures
    4. Tests: the rule is checked with the visits of that day (tests/stats.test.php)

#### Version 1.24.0:
    1. New shortcode [djs_stat_chart]: the figures of the visitor statistics as charts, drawn by
       the chart component of DJS-Wallstreet-Pro AngularJS ([djs-chart]). days_30, months_12 and
       years show visitors and page views over time; devices, browsers, systems, sources,
       languages and origins show the distribution of the visits as a ring (top="5", the rest as
       "Other"). type, title, height, class and id are passed on to [djs-chart]. The data is part
       of the page - no request afterwards, nothing new for the Content-Security-Policy
    2. Pages with [djs_stat_chart] report themselves to the chart component (filter
       djs_charts_needed), so Chart.js is loaded there
    3. The setting "Show figures publicly with the shortcode [djs_stat]" applies to the charts too

#### Version 1.23.0:
    1. New shortcode [djs_stat]: figures of the site as a list, e.g. for the sidebar block
       "Blog Statistik" - visitors, visits, page views and countries of origin from the visitor
       statistics (today, yesterday, the last 2 to 365 days or in total, the total including the
       months taken over from Jetpack), visitors online now, published posts and approved comments.
       [djs_stat value="visitors_today, views_30, views_total, posts"] prints one labelled line
       per value; a single value takes the text between the tags as label, like [jp_bf_count].
       Distributions: devices, browsers, systems, sources, languages and origins (countries) print
       the most frequent entries with their share of the visits ("Devices: 62 % Desktop, 35 % Phone,
       3 % Tablet"), number of entries with top="3"
    2. Visitor statistics: new setting "Show figures publicly with the shortcode [djs_stat]",
       off by default. Shortcodes can be set by everyone who writes posts - without the setting
       the shortcode shows no figures of the visitor statistics (posts and comments are public anyway)
    3. The queries run at most every five minutes (online: every minute), filter djs_stat_cache_seconds
    4. Test: tests/stats-public.test.php

#### Version 1.22.6:
    1. Files are included with their full path (__DIR__). A bare file name is looked up in the
       current working directory first: WP-CLI run in the theme folder found the theme's files
    2. Test: tests/includes.test.php fails on any include with a relative path
    3. Note: the log entry "Translation loading for the djs-wallstreet-pro-extensions domain was
       triggered too early" on every admin request came from DJS-Wallstreet-Pro-Core (the setup
       of this plugin is created while loading) and is gone with core 1.0.4

#### Version 1.22.5:
    1. Customizer defaults only from the setup: every setting in wallstreet_pro_options is
       registered with option_setting() (functions/customizer/customizer-extensions.php), which takes
       the default from plugin_setup_data.php. Before, every registration brought its own copy of the
       value (texts of the consent notices, switches, days of the consent cookie) - the same values
       so far, but a second place to keep in step. The theme sets the same defaults itself since
       3.48.2; with an older theme or another theme they come from the plugin
    2. Removed: an unused variable in the settings of the consent notices that pointed to the setup
       of the theme when it is active - the keys of the notices belong to this plugin
    3. Test: tests/customizer-defaults.test.php - with the theme DJS-Wallstreet-Pro and with another
       one every option comes from option_setting() with the value of the setup, switches have
       true/false

#### Version 1.22.4:
    1. Visitor statistics: the limit of new visits per IP address only applies to addresses of
       visitors. A private or reserved address (10/8, 172.16/12, 192.168/16, fc00::/7, loopback,
       link-local) belongs to a proxy or cache in front of the site as long as the filter
       djs_stats_client_ip does not return the forwarded address - all visitors would then share
       one address and the limit of 30 per hour would turn real visits away. The limit per site
       still applies

#### Version 1.22.3:
    1. Security: the shortcodes [div], [column], [iframe], [paypal_donation], [age], [jp_bf_count]
       and [ak_spam_count] put their values into the page unchecked. Authors and contributors
       (in a network also editors and administrators of a site, who may not use own scripts)
       could add event attributes such as onmouseover or a javascript: address and so run
       script code for every visitor. Classes, ids and sizes are now cleaned word by word, style
       goes through the same CSS check as in the post text, [iframe] only accepts http(s)
       addresses, the PayPal button id only letters and digits, and [age] prints plain text
    2. Security: the notice before embedded content showed the address of the content as it came
       from the provider (oEmbed). An address with encoded quotes could add own attributes to
       the link. The link, the form address and the two notice texts are now escaped; the
       notice texts keep links only, without event attributes or style
    3. Visitor statistics: new visits are limited per hour - 30 per IP address (IPv6: per /64
       network) and 3000 per site (filters djs_stats_new_visits_per_ip and
       djs_stats_new_visits_per_site, 0 = no limit). Before, a script with changing browser ids
       could fill the tables without end. Running visits keep counting. The counters hold only
       a hash, not the IP address
    4. Visitor statistics: a custom period ends today and reaches back at most as far as single
       visits are kept (older ones are under "Months and years")
    5. Preview images and availability checks of videos fetch only public addresses
       (wp_safe_remote_get), also after a redirect
    6. [jp_bf_count] and [ak_spam_count] no longer stop the page when no other plugin has loaded
       the plugin functions of WordPress
    7. Every PHP file stops when it is called directly instead of through WordPress
    8. Tests for shortcodes, the notice before embedded content and the statistics limits
       (tests/, see README)

#### Version 1.22.2:
    1. Shortcode [age]: an invalid or missing date no longer stops the whole page with an error,
       the shortcode stays empty instead
    2. Fixed: [age] with a fixed end date (end="31.08.2018") stopped the page with an error

#### Version 1.22.1:
    1. Visitor statistics, network settings: a changed value under "The same settings for all
       sites" (delete visits after, Do Not Track, country) is now saved for all sites even
       when the box "Apply the following settings to all sites" was not ticked - before, the
       entry was dropped without a word and the former value was shown again. Changing one of
       the values ticks the box, so it is visible what will happen

#### Version 1.22.0:
    1. Dialog of the cookie symbol: short heading "External scripts" ("External scripts and
       content" when the dialog also covers embedded content) instead of "Third-party scripts",
       and a short default text with a link to the privacy policy instead of the long paragraph.
       Sites that still have the former long default stored get the short text as well; own
       texts are kept
    2. The notice for a post that needs external scripts and the tooltip of the cookie symbol
       use the same wording. The page cache is emptied once

#### Version 1.21.1:
    1. Notice for embedded third-party content in posts: the heading reads "External content"
       instead of "Third-party cookies" - it matches the button "Allow external content" and
       the text, which is about loading the content, not only about cookies. The page cache
       is emptied once

#### Version 1.21.0:
    1. Notice for embedded third-party content in posts: short texts above and below the
       button. Above: the content comes from an external provider, loading it transmits data
       such as the IP address and the provider may set cookies, with a link to the privacy
       policy. Below: the consent applies to all embedded content of the website, the link
       underneath leads directly to the provider - and, if the cookie symbol exists, that the
       consent can be withdrawn there. A site that still has the former long text stored gets
       the short one; own texts from the Customizer stay. The page cache is emptied once

#### Version 1.20.1:
    1. Visitor statistics, network view: referring websites according to Jetpack also leave out
       subdomains of the network's own domains and Google's AMP copies of the own pages
       (...cdn.ampproject.org)

#### Version 1.20.0:
    1. Notice for embedded third-party content in posts (videos, maps): the button reads
       "Allow external content" instead of "Yes, I would like to activate the content on this
       page..." - short like the buttons of the dialog, and correct: the consent applies to all
       embedded content of the website, not only to this page. Also on the video preview image.
       A site that still has the former sentence stored unchanged gets the short text; own
       texts from the Customizer stay. The page cache is emptied once

#### Version 1.19.1:
    1. Visitor statistics, network view: referring websites according to Jetpack no longer
       list the network's own domains - those are clicks between the own sites, not referrals
       from outside. The view of a single site still shows them

#### Version 1.19.0:
    1. Third-party scripts dialog: short button texts - "Allow scripts and external content"
       (or "Allow scripts" if third-party content is not asked for) and "Decline" instead of
       two long sentences, so both buttons fit next to each other. A site that still has the
       former sentence stored unchanged gets the short text as well; own texts from the
       Customizer stay as they are. The page cache is emptied once

#### Version 1.18.0:
    1. Third-party scripts dialog: if third-party content is asked for as well (embedded videos
       and maps, Gravatar), "Yes" and "No" apply to both together again - scripts and content.
       Since 1.16.0 "Yes" only allowed scripts, and Gravatar images could only be unlocked by
       clicking the notice of an embedded video somewhere. The two Customizer texts for this
       pair of buttons are back; the page cache is emptied once

#### Version 1.17.1:
    1. Page cache (WP-Optimize): is emptied once after the update, as soon as an administrator
       opens the backend of a site. Pages stored before 1.16.0 still contained the old dialog -
       open and with four buttons - which the current theme no longer styles

#### Version 1.17.0:
    1. Visitor statistics, network view "Months and years": the details taken over from Jetpack
       (pages, referring websites, countries, search terms) for all sites together - pages with
       their domain, the rest added up. A click on a month or year shows its details, without a
       choice the whole time

#### Version 1.16.0:
    1. Third-party scripts: the dialog no longer opens by itself on the first visit - it
       overwhelmed visitors. It opens with a click on the cookie symbol. As long as nothing
       has been decided and a third-party script was really blocked on the page, the symbol
       gets the class is-pending (the theme lets it glow); the decision removes it. Nothing
       changes about the blocking: without consent no third-party script is loaded
    2. The dialog has two buttons instead of four: allow scripts or decline. Embedded
       third-party content (videos, maps) is still unlocked by the notice in the post
       itself; "No" also withdraws that consent. The two Customizer texts for "accept all"
       and "decline all" are gone
    3. Cookie symbol: has a label for screen readers and a tooltip; opening the dialog moves
       the keyboard focus into it

#### Version 1.15.0:
    1. Visitor statistics: taking over from Jetpack now also stores the page views per page,
       referring website, country and search term for every month Jetpack still has them for
       (a few years back; the monthly totals reach further). Shown under "Months and years"
       in own tables "According to Jetpack" for the chosen month or year - also for periods
       that were only taken over - and never added to the own figures
    2. The takeover runs in steps (one site and one period per request) with a progress page,
       so that a network with many sites does not run into a time limit of the server

#### Version 1.14.1:
    1. Visitor statistics, months and years: in the month in which the own recording started,
       the page views and visitors taken over from Jetpack apply as long as they are higher
       than the own ones - the month is only partly recorded and looked far too small. Marked
       "partly taken over from Jetpack"; visits, bounce rate and duration stay the own figures

#### Version 1.14.0:
    1. Visitor statistics: take over figures from Jetpack (Settings > Visitor statistics, for
       all sites at once in the network administration). Stores the page views and visitors per
       month counted by Jetpack in the monthly statistics, as far back as WordPress.com
       delivers them - so the time before the own statistics has figures. They are incomplete
       (only visitors who consented; no pages, countries, durations), are marked "taken over
       from Jetpack" and only count for months in which nothing was recorded here, so nothing
       counts twice. Can be repeated at any time
    2. Network view: sites that only have Jetpack are listed too - with Jetpack's page views
       and dashes for everything else; in "Months and years" their Jetpack figures are marked
       with * and not part of the sum until they are taken over

#### Version 1.13.0:
    1. Visitor statistics, network view: the page views counted by Jetpack for comparison - as
       a line over the stacked bars (sum of the sites shown), as a tile and as a column per site,
       in "Months and years" also for the time before the own statistics. Fetched per site from
       WordPress.com (each site has its own connection), at most once an hour; sites without
       Jetpack show a dash
    2. The charts of the network view now stack page views instead of visits, so the bars and
       the Jetpack line measure the same; the table of months and years shows page views as well

#### Version 1.12.0:
    1. Visitor statistics in a multisite: Network administration > Settings > Visitor statistics
       switches the recording on or off for all sites at once (one tick per site) and can apply
       the same settings (days until visits are deleted, "Do Not Track", country) to all sites.
       The settings stay stored per site and can still be changed there; sites added to the
       network later start switched off

#### Version 1.11.0:
    1. Visitor statistics: the page views counted by Jetpack as a line for comparison (with
       the Jetpack module "Stats" active) - in the course of the evaluation per day, as long as
       no filter is set (Jetpack only knows the whole site), and in "Months and years" per month
       or year, also for the time before the own statistics were switched on. Jetpack counts
       only visitors who consented; its figures stand beside the own ones and are never added.
       Fetched from WordPress.com at most once an hour. Filter: djs_stats_jetpack

#### Version 1.10.0:
    1. Visitor statistics: months and years. Single visits are still deleted after the set
       number of days (400 by default), but every month is summarised before and kept for good:
       its totals and, per evaluation, the most frequent entries (pages, entry pages, source,
       referring websites, campaigns, countries, languages, devices, browsers, operating
       systems). New tab "Months and years" with a chart and a table per month or year; a
       click on a month or year shows its evaluations. Filters can only be combined as long as
       the single visits exist - months within that time link to the evaluation
    2. Network administration: the same tab for all sites of the network - visits per month or
       year stacked per site, with a column per site and their sum
    3. The settings of the visitor statistics moved to Settings > Visitor statistics; the
       evaluation links there

#### Version 1.9.1:
    1. Visitor statistics, country database: "The folder ... is not writable" although the
       server can write there. The check relied on the file permissions, which say nothing
       reliable on mounted network drives or with ACLs - now a file is really created. If
       wp-content/uploads/djs-stats cannot be used, the upload folder of the site is taken
       (filter djs_stats_geo_dirs, before: djs_stats_geo_dir); the message names the folders
       that were tried

#### Version 1.9.0:
    1. Visitor statistics without cookies and without third parties (Dashboard > Visitor
       statistics, off by default, switched on per site in its settings). Nothing is stored on
       the visitor's device and the IP address is never saved: page views of one visit are told
       apart by an identifier from IP address, browser and a random value that changes daily
       and is deleted after two days. Recorded per visit: pages, entry and exit page, time spent
       and scroll depth, source (search engine, social network, AI assistant, other website,
       campaign via utm_ parameters), country, device, browser, operating system, language;
       also searches on the site and pages not found. Bots, logged-in editors and browsers
       sending "Do Not Track" / "Global Privacy Control" are not counted, reloading a page does
       not count twice
    2. Evaluation with freely combinable filters: period (with comparison to the period before),
       source, device, pages per visit (bounce / with further pages), visit duration - and by
       clicking a table row: page, entry page, exit page, referring website, campaign, country,
       language, browser, operating system. Charts by the plugin DJS-Wallstreet-Pro AngularJS
       ([djs-chart]); without it the tables remain. Visits can be saved as CSV
    3. Network administration > Dashboard > Visitor statistics: all sites of a multisite
       together - visits stacked per site in one chart, shares, and a table comparing the sites
    4. The country is determined on the own server with the free database "IP to Country Lite"
       of DB-IP (CC BY 4.0), downloaded once a month to uploads/djs-stats; can be switched off.
       Filters: djs_stats_enabled, djs_stats_capability, djs_stats_client_ip (behind a proxy),
       djs_stats_country, djs_stats_geo_dirs
    5. Suggested text for the privacy policy under Settings > Privacy > Policy guide; visits are
       deleted after 400 days (adjustable)

#### Version 1.8.0:
    1. Tools > Check videos: lists the posts whose embedded video no longer exists at the
       provider or may not be embedded. The check remembers its result at the post whenever the
       post is viewed; the button "Check all posts with videos now" runs through all posts with
       videos in small steps
    2. Preview images for videos (Customizer > cookie settings, off by default): the video's
       preview image with a play button stands above the consent notice. The server fetches the
       image once from the provider (YouTube directly, ZDF/3sat/ARTE/ARD from the programme
       page), re-encodes it as JPEG (960px at most) and keeps it in uploads/djs-video-previews -
       visitors load nothing from the provider. Off by default because the images belong to the
       provider or the video's author. Filters: djs_video_preview_enabled, djs_video_preview_budget
    3. With preview images switched on, Jetpack uses them for posts without an image of their
       own (related posts, Open Graph)

#### Version 1.7.0:
    1. 3sat videos can be embedded: [3sat url="https://www.3sat.de/.../folge-100.html"] with the
       same options as [zdf] (media_id, start, caption). A 3sat programme address alone on a
       line becomes the player as well. Same player as ZDF, same frame
    2. The check for videos that no longer exist covers 3sat (www.3sat.de/<id>.html answers 404)

#### Version 1.6.0:
    1. ZDF player fills its frame: the player has its own header and footer bar, so in a 16:9
       frame the picture stood smaller between dark borders (on a phone 131 instead of 182
       pixels high). The frame is now higher by those bars
    2. [zdf] accepts every address of the Mediathek - old (.html) and new ones, with a trailing
       slash or parameters (before, a ?parameter ended up in the video id) - and the player's
       own address. New: start="12:30" (or seconds) starts the video there
    3. A ZDF video address (zdf.de/video/... or /play/...) alone on a line becomes the player

#### Version 1.5.0:
    1. Videos from the ARD Mediathek can be embedded:
       [ard url="https://www.ardmediathek.de/video/.../<id>"]caption[/ard] or [ard media_id="<id>"].
       An ARD Mediathek address alone on a line becomes the player as well
    2. ARD does not allow every programme to be embedded (the player then only says "only
       available in the ARD Mediathek", after asking for consent). For those a notice with a
       link to the Mediathek takes the player's place - no consent needed, nothing is loaded
       from ARD. Detected by www.ardmediathek.de/embed/<id> answering 423; 404 counts as gone.
       Filter: djs_video_locked_notice

#### Version 1.4.0:
    1. ARTE videos can be embedded like ZDF videos:
       [arte url="https://www.arte.tv/de/videos/120441-000-A/das-sklaverei-netzwerk/"]caption[/arte]
       or [arte media_id="120441-000-A" lang="de"]. An ARTE address alone on a line (or in the
       embed block) becomes the player as well. Consent notice as for every third-party iframe
    2. The check for videos that no longer exist covers ARTE too
       (www.arte.tv/<language>/videos/<id>/ answers 404)

#### Version 1.3.0:
    1. Embedded videos that no longer exist at the provider: instead of the player (which only
       shows the provider's error message, after asking for consent first) a notice "Video no
       longer available" takes its place. Checked from the server, without visitor data and
       without an access key - ZDF: www.zdf.de/<video id> answers 404; YouTube: the oEmbed query
       answers 401/403/404 and the preview image is gone as well. Any other answer counts as
       available. The result is cached network-wide (available one week, gone 30 days, unclear
       six hours); at most two videos are queried per page view.
       Filters: djs_video_check_enabled, djs_video_check_budget, djs_video_gone_notice

#### Version 1.2.2:
    1. The notice for left-out third-party scripts stands before the content instead of at the
       position of the script - there it often followed a tall empty area (a map) and was not
       seen, least of all on a phone

#### Version 1.2.1:
    1. Where third-party scripts are left out of the content without consent, a notice with a
       button now takes their place ("This content needs scripts from ..."). Before, a map or
       another embedded application simply stayed empty. Filter: djs_script_notice
    2. Content without an <iframe> is no longer passed through DOMDocument: every page carried
       a stray <!DOCTYPE><html><body> in the middle of its content. With an <iframe> only the
       content of <body> is returned

#### Version 1.2.0:
    1. Third-party scripts written directly into the content or a widget (HTML block) are left
       out without consent to scripts - they bypass WordPress' script handling and were loaded
       anyway. The PayPal donate button (Donate SDK) is replaced by a plain link to the same
       donation page, which loads nothing from PayPal
    2. Avatars: without consent to external content a placeholder image of the plugin instead
       of Gravatar (the request alone transfers the IP address and a hash of the commenter's
       e-mail address). Exception: filter djs_avatar_consent

#### Version 1.1.1:
    1. Third-party scripts without consent: a second block at output time. The existing block only
       saw scripts registered early; what is added later (Jetpack statistics in the footer, the
       Google tag of Site Kit) was loaded anyway. Such a script is now left out together with its
       inline additions until consent is given. Exceptions: filter djs_scriptconsent_allow
    2. Jetpack Site Accelerator: without consent, WordPress' own scripts and style sheets come
       from this website again instead of c0.wp.com
    3. An address starting with "//" (other host, same protocol) no longer counts as local

#### Version 1.1.0:
    1. Works together with the page cache of WP-Optimize (functions/basic/page-cache.php). The
       plugin delivers the same address differently depending on the consent cookies
       (scriptconsent_estatus, cookieconsent_estatus) and for search engines. The cache now
       keeps a separate file per cookie value, search engines are excluded from the cache,
       and only the known cookie values (allow, dismiss) are stored. After the update the
       settings of WP-Optimize are rewritten once and its cache is emptied

#### Version 1.0.1:
    1. Styles and scripts of the plugin carry the date of their last change as version. Without
       it a changed file stayed in the browser cache of visitors for up to four weeks

#### Version 1.0.0:
    released
