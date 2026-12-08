/* Besucherstatistik (functions/basic/stats.php): meldet den Aufruf der Seite und beim Verlassen
   Verweildauer und Scrolltiefe. Speichert nichts im Browser (kein Cookie, kein Storage). */
(function (w, d) {
    var c = w.djsStats;
    if (!c || !w.fetch || navigator.webdriver) return;
    var token = "", secs = 0, depth = 0, sentSecs = 0, sentDepth = 0, active = Date.now(), started = false;

    function measure() {
        var e = d.documentElement, h = Math.max(e.scrollHeight, d.body ? d.body.scrollHeight : 0);
        if (h > 0) depth = Math.max(depth, Math.min(100, Math.round((((w.pageYOffset || e.scrollTop || 0) + w.innerHeight) / h) * 100)));
    }
    function touch() {
        active = Date.now();
    }
    function leave() {
        measure();
        if (!token || (secs === sentSecs && depth === sentDepth)) return;
        sentSecs = secs;
        sentDepth = depth;
        var body = JSON.stringify({ t: token, s: secs, d: depth });
        if (navigator.sendBeacon) navigator.sendBeacon(c.u + "leave", new Blob([body], { type: "text/plain" }));
        else fetch(c.u + "leave", { method: "POST", body: body, keepalive: true, credentials: "omit" });
    }
    function start() {
        if (started) return;
        started = true;
        fetch(c.u + "view", {
            method: "POST",
            credentials: "omit",
            keepalive: true,
            headers: { "Content-Type": "text/plain" },
            body: JSON.stringify({ p: location.pathname + location.search, r: d.referrer, i: c.i, k: c.k, q: c.q }),
        })
            .then(function (r) { return r.status === 200 ? r.json() : null; })
            .then(function (j) { if (j && j.t) token = j.t; })
            .catch(function () {});
        // Gezaehlt wird nur Zeit, in der die Seite zu sehen ist und in der letzten Minute benutzt wurde.
        setInterval(function () {
            if (d.visibilityState === "visible" && Date.now() - active < 60000) secs++;
        }, 1000);
        ["scroll", "mousemove", "keydown", "touchstart", "click"].forEach(function (name) {
            w.addEventListener(name, touch, { passive: true });
        });
        w.addEventListener("scroll", measure, { passive: true });
        w.addEventListener("pagehide", leave);
    }
    d.addEventListener("visibilitychange", function () {
        if (d.visibilityState === "visible") { touch(); start(); } else leave();
    });
    // Erst zaehlen, wenn die Seite wirklich zu sehen ist (kein Vorabladen im Hintergrund).
    if (d.visibilityState === "visible") start();
})(window, document);
