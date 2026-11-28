// motyw.js — clair, sombre, auto (php-api/motyw.php) : bascule sur place, sans
// recharger ; le cookie fait que le serveur pose le bon thème dès la page
// suivante. Sans ce fichier, les liens « ?motyw=… » font la même chose.
document.addEventListener('click', function (e) {
  var a = e.target.closest('a[data-motyw]');
  if (!a) return;
  e.preventDefault();
  var m = a.getAttribute('data-motyw');
  document.documentElement.setAttribute('data-motyw', m);
  document.cookie = 'wsb_motyw=' + m + '; path=/; max-age=31536000; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
  document.querySelectorAll('a[data-motyw]').forEach(function (x) {
    x.setAttribute('aria-pressed', x.getAttribute('data-motyw') === m ? 'true' : 'false');
  });
});

// La roue ⚙ (console.php) : un <details>, qui s'ouvre et se ferme sans script.
// Ici seulement le confort : il se referme d'un clic à côté, ou d'Échap.
document.addEventListener('click', function (e) {
  document.querySelectorAll('details.zebatka[open]').forEach(function (d) {
    if (!d.contains(e.target)) d.removeAttribute('open');
  });
});
document.addEventListener('keydown', function (e) {
  if (e.key !== 'Escape') return;
  document.querySelectorAll('details.zebatka[open]').forEach(function (d) {
    d.removeAttribute('open');
    var s = d.querySelector('summary'); if (s) s.focus();
  });
});
// La rangée des réglages défile sur un téléphone : on l'amène sur l'écran ouvert.
(function () {
  var on = document.querySelector('.ust-pasek a.on');
  if (on) on.parentNode.scrollLeft = on.offsetLeft - (on.parentNode.clientWidth - on.offsetWidth) / 2;
})();
