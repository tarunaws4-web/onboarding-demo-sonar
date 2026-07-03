/* =====================================================================
   iMoney Pay — minimal PWA service worker
   ---------------------------------------------------------------------
   Goal: sirf "installable app" banana. Koi stale/sensitive data cache
   NAHI karta — har request network se jaati hai (auth/data hamesha fresh).
   Fetch handler hone se hi app installable ban jaati hai.
   ===================================================================== */

self.addEventListener('install', function (e) {
    self.skipWaiting();
});

self.addEventListener('activate', function (e) {
    e.waitUntil(self.clients.claim());
});

/* Network passthrough — browser default behaviour, no caching. */
self.addEventListener('fetch', function (e) {
    /* intentionally empty: let the network handle every request */
});
