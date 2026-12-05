/* Troop — le service worker de la PWA (28/11/2026, Sam : « faire de Trooper une vraie PWA, avec le logo en icône »).
   La coquille (page, scripts, styles, icônes) : le réseau d'abord, le cache en secours — une mise en ligne arrive tout
   de suite, et Troop s'ouvre même sans réseau. L'API (/api/) ne passe jamais par le cache : les réponses de Troop, les
   réglages et les clés restent en direct ; sauf le thème du client (lot 3, Task 6) : sa feuille (api/theme.php) et le
   manifeste de son appli (api/manifest.php), le réseau d'abord eux aussi, pour que l'appli hors ligne garde ses
   couleurs. Un clic sur une notification rouvre Troop. */
const CACHE = 'troop-v4';
const COQUILLE = ['./', 'index.html', 'app.css', 'motions.css', 'app.js', 'i18n.js', 'graphique.js', 'voix.js', 'trooper-robot.js',
  'troop-192.png', 'troop-512.png', 'troop-maskable-512.png', 'troop-180.png', 'troop-32.png'];
/** Le thème du client : la feuille (sans paramètre : ?json reste en direct) et le manifeste. */
const THEME = (u) => !u.search && (u.pathname.endsWith('/api/theme.php') || u.pathname.endsWith('/api/manifest.php'));

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(COQUILLE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys()
    .then(cles => Promise.all(cles.filter(k => k.startsWith('troop-') && k !== CACHE).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});

self.addEventListener('fetch', (e) => {
  const r = e.request, u = new URL(r.url);
  if (r.method !== 'GET' || u.origin !== self.location.origin || (u.pathname.includes('/api/') && !THEME(u))) return;
  e.respondWith(
    fetch(r).then((rep) => {
      if (rep.ok && rep.type === 'basic') { const copie = rep.clone(); caches.open(CACHE).then(c => c.put(r, copie)); }
      return rep;
    }).catch(() => caches.match(r, { ignoreSearch: r.mode === 'navigate' })
      .then(m => m || (r.mode === 'navigate' ? caches.match('index.html') : Response.error())))
  );
});

self.addEventListener('notificationclick', (e) => {
  e.notification.close();
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true })
    .then(fen => fen.length ? fen[0].focus() : self.clients.openWindow('./')));
});
