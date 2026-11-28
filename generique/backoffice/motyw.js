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
