### Versionhistory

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
