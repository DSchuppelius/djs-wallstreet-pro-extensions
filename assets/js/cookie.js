// Gueltigkeit aus dem Customizer (djsConsentCookieDays, siehe scripts.php):
// 0 = Sitzungs-Cookie, gilt bis zum Schliessen des Browsers
function setConsentCookie(name, value) {
    var secure = location.protocol === "https:" ? ";Secure" : "";
    var days = typeof djsConsentCookieDays === "number" ? djsConsentCookieDays : 0;
    var maxAge = days > 0 ? ";Max-Age=" + Math.round(days * 86400) : "";
    document.cookie = name + "=" + value + ";path=/;SameSite=Lax" + maxAge + secure;
}
function getConsentCookie(name) {
    var match = document.cookie.match(new RegExp("(?:^|;\\s*)" + name + "=([^;]*)"));
    return match ? match[1] : null;
}
// Entschieden: das Cookie-Symbol hoert auf zu leuchten (Klasse is-pending, siehe jscript.php)
function clearConsentPending() {
    var control = document.querySelector(".cookie-control.is-pending");
    if (control) control.classList.remove("is-pending");
}
// Setzt die zurueckgehaltenen iframes ein (iframe.php): Der Hinweis davor verschwindet, der Player steht da, ohne dass die
// Seite neu laedt. Das neu geladene Video duerfte der Browser nicht von selbst abspielen - nach einem Druck auf dieser
// Seite darf er. button: der gedrueckte Knopf; ist es der auf dem Vorschaubild, spielt sein Video gleich.
function showConsentFrames(button) {
    var chosen = button && button.closest ? button.closest("[data-djs-consent]") : null;
    var wantsPlay = !!(chosen && button.classList.contains("djs-video-preview__play"));
    var notices = document.querySelectorAll("[data-djs-consent]");
    Array.prototype.forEach.call(notices, function (notice) {
        var frame = notice.nextElementSibling;
        if (!frame || frame.nodeName !== "IFRAME" || !frame.hasAttribute("data-src")) return;
        var src = frame.getAttribute("data-src");
        if (notice === chosen && wantsPlay && frame.hasAttribute("data-play")) {
            src = frame.getAttribute("data-play");
            var allow = frame.getAttribute("allow") || "";
            if (allow.indexOf("autoplay") < 0) frame.setAttribute("allow", (allow ? allow + "; " : "") + "autoplay");
        }
        // Die Rechte des Players vor der Adresse: Sie gelten erst mit dem naechsten Laden
        if (frame.hasAttribute("data-sandbox")) {
            frame.setAttribute("sandbox", frame.getAttribute("data-sandbox"));
        } else {
            frame.removeAttribute("sandbox");
        }
        frame.classList.remove("lazy", "notShow");
        if (notice === chosen) frame.removeAttribute("loading");
        if (frame.hasAttribute("data-srcset")) frame.setAttribute("srcset", frame.getAttribute("data-srcset"));
        frame.setAttribute("src", src);
        ["data-src", "data-srcset", "data-sandbox", "data-play"].forEach(function (name) { frame.removeAttribute(name); });
        notice.parentNode.removeChild(notice);
        // Der Knopf ist weg: Wer mit der Tastatur kam, steht jetzt am Player
        if (notice === chosen) frame.focus({ preventScroll: true });
    });
    return !!chosen && !document.contains(chosen);
}
// Externe Inhalte erlauben. button: der Knopf an einem Hinweis; ohne ihn fragt ein anderes Skript. Hoert eines auf
// "djs-cookie-consent" und zeigt seine Inhalte selbst, sagt es das mit preventDefault(); sonst laedt die Seite neu.
function allowCookieConsent(button) {
    setConsentCookie("cookieconsent_estatus", "allow");
    var shown = showConsentFrames(button);
    var taken = !document.dispatchEvent(new CustomEvent("djs-cookie-consent", { cancelable: true }));
    if (!shown && !taken) location.reload(true);
}

function allowScriptConsent() {
    setConsentCookie("scriptconsent_estatus", "allow");
    location.reload(true);
}
function dismissScriptConsent() {
    var oldStatus = getConsentCookie("scriptconsent_estatus");
    setConsentCookie("scriptconsent_estatus", "dismiss");
    document.getElementById("script_fullscreen").classList.remove("open");
    clearConsentPending();

    // bereits geladene Skripte verschwinden erst mit dem Neuladen
    if (oldStatus === "allow") {
        location.reload();
    }
}

// Schliessen (X, Escape) ohne Auswahl gilt als Ablehnung - sonst leuchtet das Symbol bei
// jedem Seitenaufruf erneut. Eine frueher getroffene Entscheidung bleibt dabei unveraendert.
function closeScriptConsent() {
    if (getConsentCookie("scriptconsent_estatus") === null) {
        setConsentCookie("scriptconsent_estatus", "dismiss");
    }
    clearConsentPending();
    var el = document.getElementById("script_fullscreen");
    if (el) el.classList.remove("open");
}
function allowAllConsent() {
    setConsentCookie("cookieconsent_estatus", "allow");
    setConsentCookie("scriptconsent_estatus", "allow");
    location.reload(true);
}

function denyAllConsent() {
    // bisherigen Status auslesen
    var oldStatus = getConsentCookie("cookieconsent_estatus");
    var oldScriptStatus = getConsentCookie("scriptconsent_estatus");

    setConsentCookie("cookieconsent_estatus", "dismiss");
    setConsentCookie("scriptconsent_estatus", "dismiss");

    var el = document.getElementById("script_fullscreen");
    if (el) el.classList.remove("open");
    clearConsentPending();

    // wenn vorher "allow", dann Reload
    if (oldStatus === "allow" || oldScriptStatus === "allow") {
        location.reload();
    }
}

function toggleScriptConsent() {
    var el = document.getElementById("script_fullscreen");
    if (!el) return;

    if (el.classList.contains("open")) {
        el.classList.remove("open");
    } else {
        el.classList.add("open");
        // Der Dialog oeffnet nur noch auf Klick: Tastatur und Vorleser landen gleich darin
        // (kurz danach: solange der Dialog noch als unsichtbar gilt, nimmt er keinen Fokus an)
        var first = el.querySelector("form .btn");
        if (first) setTimeout(function () { first.focus({ preventScroll: true }); }, 60);
    }
}
