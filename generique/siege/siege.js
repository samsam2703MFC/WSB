// siege.js — les petits gestes du superadmin. Tout marche sans : ce fichier
// ne fait qu'éviter de recopier une commande à la main et de taper deux fois
// le même nom.
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-kopiuj]');
  if (!b) return;
  var el = document.getElementById(b.getAttribute('data-kopiuj'));
  if (!el || !navigator.clipboard) return;
  navigator.clipboard.writeText(el.textContent.trim()).then(function () {
    var t = b.lastChild.textContent;
    b.classList.add('skopiowano'); b.lastChild.textContent = 'Skopiowano';
    setTimeout(function () { b.classList.remove('skopiowano'); b.lastChild.textContent = t; }, 1800);
  });
});

// Nowy sklep : l'identifiant se propose depuis le nom, tant qu'on ne l'a pas touché.
document.addEventListener('DOMContentLoaded', function () {
  var n = document.querySelector('[data-nazwa]'), s = document.querySelector('[data-slug]');
  if (!n || !s) return;
  var dotkniety = s.value !== '';
  s.addEventListener('input', function () { dotkniety = true; });
  n.addEventListener('input', function () {
    if (dotkniety) return;
    s.value = n.value.normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ł/g, 'l').replace(/Ł/g, 'L')
      .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40);
  });
});

// La roue ⚙ (colonne, et barre du téléphone) se referme quand on touche
// ailleurs, ou d'Échap.
document.addEventListener('click', function (e) {
  document.querySelectorAll('.wiecej-menu[open], .zebatka[open]').forEach(function (d) {
    if (!d.contains(e.target)) d.removeAttribute('open');
  });
});
document.addEventListener('keydown', function (e) {
  if (e.key !== 'Escape') return;
  document.querySelectorAll('.wiecej-menu[open], .zebatka[open]').forEach(function (d) { d.removeAttribute('open'); });
});

// Apparence : clair, sombre, auto — tout de suite, sans recharger ; le cookie
// fait que le serveur pose le bon thème dès la page suivante (pas de flash).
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
