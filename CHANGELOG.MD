### Versionhistory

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
