(function () {
    window.__beaconDeferredInstall = window.__beaconDeferredInstall || null;

    window.addEventListener("beforeinstallprompt", function (event) {
        event.preventDefault();
        window.__beaconDeferredInstall = event;
        window.dispatchEvent(new Event("beacon:pwa-install-ready"));
    });

    window.addEventListener("appinstalled", function () {
        window.__beaconDeferredInstall = null;
        window.dispatchEvent(new Event("beacon:pwa-installed"));
    });

    if ("serviceWorker" in navigator && window.isSecureContext) {
        navigator.serviceWorker.register("/sw.js", { type: "module", updateViaCache: "none" }).catch(function () {
            // The app still works if the worker cannot register yet.
        });
    }
})();
