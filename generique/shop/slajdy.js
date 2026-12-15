(function () {
  'use strict';

  // ---- Les slajdy du haut de la page d'accueil ----------------------------
  //
  // Le défilement automatique se règle dans la console (Slajdy) : marche ou
  // arrêt, et le temps par slajd. Il s'arrête quand la souris ou le clavier
  // est dessus (on lit), quand l'onglet est caché, et il ne démarre pas du
  // tout pour qui a demandé moins d'animations à son système. Le bouton
  // pause est là pour les autres : un contenu qui bouge seul doit pouvoir
  // être arrêté.
  document.querySelectorAll('[data-slajdy]').forEach(function (box) {
    var slajdy = box.querySelectorAll('[data-slajd]');
    if (slajdy.length < 2) return;
    var tor = box.querySelector('.slajdy-tor');
    var kropki = box.querySelectorAll('[data-slajdy-idz]');
    var nav = box.querySelector('[data-slajdy-nav]');
    var pauza = box.querySelector('[data-slajdy-pauza]');
    var co = parseInt(box.getAttribute('data-co'), 10) || 5000;
    var calme = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var auto = box.getAttribute('data-auto') === '1' && !calme;
    var i = 0, minut = null, arret = false, dessus = false;

    box.classList.add('is-zywe');
    slajdy.forEach(function (s) { s.hidden = false; });
    if (nav) nav.hidden = false;
    if (pauza && !auto) pauza.hidden = true;

    var stop = function () { clearTimeout(minut); minut = null; };
    var start = function () {
      stop();
      if (tor) tor.setAttribute('aria-live', auto && !arret ? 'off' : 'polite');
      if (auto && !arret && !dessus && !document.hidden) minut = setTimeout(function () { idz(i + 1); }, co);
    };
    var idz = function (n) {
      i = (n + slajdy.length) % slajdy.length;
      slajdy.forEach(function (s, k) { s.classList.toggle('is-on', k === i); });
      kropki.forEach(function (d, k) {
        if (k === i) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current');
      });
      start();
    };

    box.addEventListener('mouseenter', function () { dessus = true; stop(); });
    box.addEventListener('mouseleave', function () { dessus = false; start(); });
    box.addEventListener('focusin', function () { dessus = true; stop(); });
    box.addEventListener('focusout', function (ev) {
      if (!box.contains(ev.relatedTarget)) { dessus = false; start(); }
    });
    document.addEventListener('visibilitychange', start);

    var wstecz = box.querySelector('[data-slajdy-wstecz]');
    var dalej = box.querySelector('[data-slajdy-dalej]');
    if (wstecz) wstecz.addEventListener('click', function () { idz(i - 1); });
    if (dalej) dalej.addEventListener('click', function () { idz(i + 1); });
    kropki.forEach(function (d) {
      d.addEventListener('click', function () { idz(parseInt(d.getAttribute('data-slajdy-idz'), 10) || 0); });
    });
    if (pauza) {
      pauza.setAttribute('aria-pressed', 'false');
      pauza.addEventListener('click', function () {
        arret = !arret;
        pauza.setAttribute('aria-pressed', arret ? 'true' : 'false');
        pauza.setAttribute('aria-label', pauza.getAttribute(arret ? 'data-t-graj' : 'data-t-pauza') || '');
        start();
      });
    }

    // Au doigt : un glissement horizontal change de slajd.
    var x0 = null;
    box.addEventListener('pointerdown', function (ev) { if (ev.pointerType !== 'mouse') x0 = ev.clientX; });
    box.addEventListener('pointerup', function (ev) {
      if (x0 === null) return;
      var dx = ev.clientX - x0;
      x0 = null;
      if (Math.abs(dx) > 50) idz(i + (dx < 0 ? 1 : -1));
    });

    // Le premier délai commence quand le navigateur peut afficher le carrousel.
    requestAnimationFrame(start);
  });
})();
