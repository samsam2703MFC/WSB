// Vitrine d'agents IA (vitrine_agents.php) : le menu sur téléphone et le
// conseiller de Troop. Sans JavaScript, les boutons « conseille » mènent à
// la liste des agents, et tout reste lisible.
(function () {
  'use strict';

  // ---- Menu sur téléphone ------------------------------------------------
  var menu = document.querySelector('.va-menu');
  if (menu) {
    menu.addEventListener('click', function () {
      var haut = menu.closest('.va-haut');
      var ouvert = haut.classList.toggle('va-ouvert');
      menu.setAttribute('aria-expanded', ouvert ? 'true' : 'false');
    });
  }

  // ---- Le conseiller ------------------------------------------------------
  var dlg = document.getElementById('va-conseil');
  var src = document.getElementById('va-conseil-data');
  if (!dlg || !src || typeof dlg.showModal !== 'function') return;
  var D = JSON.parse(src.textContent);
  var ordre = Object.keys(D.agents);
  var humeurs = { 1: 'salut', 2: 'cherche', 3: 'idee', 4: 'ravi' };
  var etat, etape;
  var suivant = dlg.querySelector('[data-va-suivant]');
  var retour = dlg.querySelector('[data-va-retour]');
  var pied = dlg.querySelector('.va-conseil-pied');

  function reset() {
    etat = { besoin: [], activite: null, taille: null };
    dlg.querySelectorAll('.va-choix').forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
    montrer(1);
  }

  function choisi(n) {
    if (n === 1) return etat.besoin.length > 0;
    if (n === 2) return !!etat.activite;
    if (n === 3) return !!etat.taille;
    return true;
  }

  function montrer(n) {
    etape = n;
    dlg.querySelectorAll('.va-etape').forEach(function (s) { s.hidden = Number(s.dataset.etape) !== n; });
    dlg.querySelector('[data-va-humeur]').setAttribute('data-humor', humeurs[n]);
    retour.hidden = n === 1;
    pied.hidden = n === 4;
    suivant.disabled = !choisi(n);
    if (n === 4) recommander();
    var premier = dlg.querySelector('.va-etape[data-etape="' + n + '"] button, .va-etape[data-etape="' + n + '"] a');
    if (premier) premier.focus({ preventScroll: true });
  }

  function recommander() {
    var score = {}, pourquoi = {};
    function ajoute(liste, poids, raison) {
      liste.forEach(function (k) {
        if (!D.agents[k]) return;
        score[k] = (score[k] || 0) + poids;
        if (!pourquoi[k]) pourquoi[k] = raison;
      });
    }
    etat.besoin.forEach(function (b) { ajoute(D.besoins[b].a, 3, D.besoins[b].l); });
    if (etat.activite) ajoute(D.activites[etat.activite].a, 1, D.activites[etat.activite].l);
    var n = Math.min(D.max, (D.tailles[etat.taille] || { n: 3 }).n);
    var reco = Object.keys(score).sort(function (a, b) {
      return (score[b] - score[a]) || (ordre.indexOf(a) - ordre.indexOf(b));
    }).slice(0, n);
    var ul = dlg.querySelector('[data-va-reco]');
    ul.textContent = '';
    reco.forEach(function (k) {
      var a = D.agents[k];
      var li = document.createElement('li');
      var lien = document.createElement('a');
      lien.href = a.url;
      if (a.illu) { var img = document.createElement('img'); img.src = a.illu; img.alt = ''; lien.appendChild(img); }
      var txt = document.createElement('span');
      var b = document.createElement('b'); b.textContent = a.nom; txt.appendChild(b);
      var s = document.createElement('small'); s.textContent = a.accroche; txt.appendChild(s);
      var em = document.createElement('em'); em.textContent = D.t.pourquoi.replace('%s', pourquoi[k]); txt.appendChild(em);
      lien.appendChild(txt);
      li.appendChild(lien);
      ul.appendChild(li);
    });
    var essai = dlg.querySelector('[data-va-essai]');
    essai.href = D.essai.replace('__', encodeURIComponent(reco.join(',')));
    essai.textContent = reco.length === 1 ? D.t.essayer1 : D.t.essayerN.replace('%d', reco.length);
  }

  dlg.addEventListener('click', function (ev) {
    var b = ev.target.closest('.va-choix');
    if (b) {
      var g = b.dataset.groupe, id = b.dataset.id;
      if (g === 'besoin') {
        var i = etat.besoin.indexOf(id);
        if (i >= 0) etat.besoin.splice(i, 1);
        else { etat.besoin.push(id); if (etat.besoin.length > 2) etat.besoin.shift(); }
        dlg.querySelectorAll('.va-choix[data-groupe="besoin"]').forEach(function (x) {
          x.setAttribute('aria-pressed', etat.besoin.indexOf(x.dataset.id) >= 0 ? 'true' : 'false');
        });
      } else {
        etat[g] = id;
        dlg.querySelectorAll('.va-choix[data-groupe="' + g + '"]').forEach(function (x) {
          x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
        });
        setTimeout(function () { montrer(etape + 1); }, 160);
      }
      suivant.disabled = !choisi(etape);
      return;
    }
    if (ev.target === dlg || ev.target.closest('[data-va-fermer]')) { dlg.close(); return; }
    if (ev.target.closest('[data-va-recommencer]')) { reset(); }
  });
  suivant.addEventListener('click', function () { if (choisi(etape)) montrer(etape + 1); });
  retour.addEventListener('click', function () { if (etape > 1) montrer(etape - 1); });

  document.querySelectorAll('[data-va-conseil]').forEach(function (a) {
    a.addEventListener('click', function (ev) {
      ev.preventDefault();
      if (!etat) reset();
      dlg.showModal();
      montrer(etape);
    });
  });
  if (location.hash === '#conseil') { reset(); dlg.showModal(); montrer(1); }
})();
