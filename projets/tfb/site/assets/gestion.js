/* The Franchise Buddy, le Back office : les demandes de devis du site.
   Lit et marque les demandes par l'API privée du projet (_wsb/prive/app/demandes.php),
   derrière la même porte que cette page (session SMS ou mot de passe du projet). */
(function () {
  'use strict';
  var API = '_wsb/prive/app/demandes.php';
  var PAYS = { BE: 'Belgique', FR: 'France', LU: 'Luxembourg', NL: 'Pays-Bas' };
  var FORMULES = { starter: 'Starter', pro: 'Pro', enterprise: 'Enterprise' };
  var demandes = [], filtre = 'nouvelle', ouverte = null;

  function h(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function eur(c) { return c == null ? 'Sur devis' : (c / 100).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' €'; }
  function quand(s) {
    var d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d) ? s : d.toLocaleString('fr-BE', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
  }
  function $(s) { return document.querySelector(s); }
  function alerte(t) { var a = $('#g-alerte'); a.textContent = t; a.hidden = !t; }
  function connexion() { location.href = 'logowanie?wroc=' + encodeURIComponent('Back office.dc.html'); }

  function charger() {
    fetch(API, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) {
        if (r.status === 401) { connexion(); throw null; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (j) { demandes = j.demandes || []; alerte(''); rendre(); })
      .catch(function (e) { if (e) alerte('Les demandes n’ont pas pu être chargées (' + e.message + '). Rechargez la page.'); });
  }

  function marquer(id, statut) {
    fetch(API, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: id, statut: statut }) })
      .then(function (r) {
        if (r.status === 401) { connexion(); throw null; }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        charger();
      })
      .catch(function (e) { if (e) alerte('Le changement n’a pas été enregistré (' + e.message + ').'); });
  }

  function detail(d) {
    var lignes = (d.lignes || []).map(function (l) {
      var mensuel = l.type === 'formule' || l.type === 'module';
      var montant = l.unit == null ? null : l.unit * l.qte;
      return '<div class="ws-line"><span class="ws-line__qty">' + h(l.qte + ' ×') + '</span><span class="ws-line__name">' + h(l.nom) + (mensuel ? ' <span class="ws-muted">par mois</span>' : '') + '</span><span class="ws-line__amount">' + h(eur(montant)) + '</span></div>';
    }).join('');
    var champ = function (n, v) { return v ? '<div><dt>' + h(n) + '</dt><dd>' + h(v) + '</dd></div>' : ''; };
    return '<div class="ws-g-detail"><dl class="ws-g-fiche">'
      + champ('Contact', d.contact) + champ('E-mail', d.email) + champ('Téléphone', d.telephone)
      + champ('N° de TVA', d.tva) + champ('Pays', PAYS[d.pays] || d.pays) + champ('Adresse', d.adresse)
      + champ('Paiement souhaité', d.paiement === 'sepa' ? 'Domiciliation SEPA' : d.paiement === 'carte' ? 'Carte bancaire' : '')
      + champ('Traitée par', d.traitee_par ? d.traitee_par + ', ' + quand(d.traitee_le) : '')
      + '</dl>'
      + (d.message ? '<p class="ws-g-message">' + h(d.message) + '</p>' : '')
      + '<div class="ws-lines">' + lignes + '</div>'
      + '<div class="ws-g-actions"><a class="ws-btn" href="mailto:' + h(encodeURIComponent(d.email).replace(/%40/g, '@')) + '?subject=' + h(encodeURIComponent('Votre devis The Franchise Buddy ' + d.numero)) + '">Répondre par e-mail</a>'
      + '<button type="button" class="' + (d.statut === 'traitee' ? 'ws-btn' : 'ws-cta') + '" data-marquer="' + d.id + '" data-statut="' + (d.statut === 'traitee' ? 'nouvelle' : 'traitee') + '">'
      + (d.statut === 'traitee' ? 'Remettre à traiter' : 'Marquer comme traitée') + '</button></div></div>';
  }

  function rendre() {
    var liste = demandes.filter(function (d) { return !filtre || d.statut === filtre; });
    var a = demandes.filter(function (d) { return d.statut === 'nouvelle'; }).length;
    $('#g-compte').textContent = a ? a + (a > 1 ? ' à traiter.' : ' à traiter.') : 'Tout est traité.';
    document.querySelectorAll('[data-filtre]').forEach(function (b) {
      var on = b.getAttribute('data-filtre') === filtre;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
    if (!liste.length) {
      $('#g-liste').innerHTML = '<p class="ws-empty">' + (demandes.length ? 'Aucune demande dans ce filtre.' : 'Aucune demande pour l’instant. Elles arrivent ici dès qu’un visiteur envoie son panier.') + '</p>';
      return;
    }
    $('#g-liste').innerHTML = liste.map(function (d) {
      var ouvert = ouverte === d.id;
      return '<article class="ws-g-carte' + (d.statut === 'traitee' ? ' is-traitee' : '') + '">'
        + '<button type="button" class="ws-g-tete" data-ouvrir="' + d.id + '" aria-expanded="' + ouvert + '">'
        + '<span class="ws-g-num">' + h(d.numero) + '</span>'
        + '<span class="ws-g-qui"><strong>' + h(d.societe) + '</strong><span>' + h(quand(d.recue_le)) + '</span></span>'
        + '<span class="ws-g-formule">' + h((FORMULES[d.formule] || d.formule) + ', ' + d.points_de_vente + ' PdV, ' + (d.facturation === 'annee' ? 'annuel' : 'mensuel')) + '</span>'
        + '<span class="ws-g-montant"><b>' + h(eur(d.mensuel_ht_cents)) + '</b><span>par mois HT</span></span>'
        + '<span class="ws-g-montant"><b>' + h(eur(d.unique_ht_cents)) + '</b><span>une fois HT</span></span>'
        + '</button>' + (ouvert ? detail(d) : '') + '</article>';
    }).join('');
  }

  document.addEventListener('click', function (e) {
    var f = e.target.closest('[data-filtre]');
    if (f) { filtre = f.getAttribute('data-filtre'); ouverte = null; rendre(); return; }
    var o = e.target.closest('[data-ouvrir]');
    if (o) { var id = +o.getAttribute('data-ouvrir'); ouverte = ouverte === id ? null : id; rendre(); return; }
    var m = e.target.closest('[data-marquer]');
    if (m) marquer(+m.getAttribute('data-marquer'), m.getAttribute('data-statut'));
  });
  charger();
}());
