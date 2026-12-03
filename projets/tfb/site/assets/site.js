/* The Franchise Buddy, le site : la boutique, le devis et le panier.
   Les tarifs viennent d'assets/tarifs.json, le seul endroit où ils sont écrits ; le
   serveur (_wsb/app/demande.php) recalcule chaque demande avec le même fichier.
   Le panier reste dans ce navigateur (localStorage « tfb_panier ») jusqu'à l'envoi
   de la demande de devis. Aucun paiement en ligne : l'équipe confirme le devis. */
(function () {
  'use strict';

  var CLE = 'tfb_panier';
  var PAYS = { BE: 'Belgique', FR: 'France', LU: 'Luxembourg', NL: 'Pays-Bas' };
  var ICO = {
    plus: 'M12 5v14M5 12h14',
    check: 'M5 12l5 5L20 7',
    poubelle: 'M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3',
    formule: 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
    con: 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
    fou: 'M4 7h16v13H4zM9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2M3 12h18',
    web: 'M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L20 8H6M9 20h.01M17 20h.01',
    liv: 'M3 6h11v10H3zM14 10h4l3 3v3h-7M7 19a2 2 0 1 0 0-.01M17 19a2 2 0 1 0 0-.01',
    pla: 'M9 2v5M15 2v5M6 7h12v4a6 6 0 0 1-12 0zM12 17v5',
    cui: 'M4 3v8a3 3 0 0 0 6 0V3M7 3v18M17 3c-2 2-3 5-3 8h3v10',
    aff: 'M3 4h18v12H3zM8 20h8M12 16v4',
    pos: 'M3 4h18v12H3zM8 20h8M12 16v4',
    eti: 'M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z',
    tab: 'M5 3h14a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM11 18h2',
    lec: 'M4 7h16v10H4zM9 21h6M12 17v4',
    mer: 'M12 8v4l3 3M3 12a9 9 0 1 0 9-9 9 9 0 0 0-9 9',
    imp: 'M12 21V9M7 14l5-5 5 5M4 5h16',
    frm: 'M22 10L12 5 2 10l10 5 10-5zM6 12v5c3 2 9 2 12 0v-5',
    carte: 'M3 6h18v12H3zM3 10h18M7 15h3',
    sepa: 'M3 10h18M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18M12 3l9 5H3z'
  };
  var RAYONS = [
    { k: 'tout', nom: 'Tout', d: 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z', titre: 'La boutique.', suite: ' Modules, matériel et services.', note: 'Modules : prix HT par mois et par point de vente' },
    { k: 'siege', nom: 'Siège', d: 'M4 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16M16 9h3a1 1 0 0 1 1 1v11M2 21h20M8 7h4M8 11h4M8 15h4', titre: 'Pour le siège.', suite: ' Piloter tout le réseau.', note: 'Prix HT par mois et par point de vente' },
    { k: 'magasin', nom: 'Magasin', d: 'M3 9l1.5-5h15L21 9M3 9h18v2a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0zM5 13v8h14v-8M10 21v-5h4v5', titre: 'Pour les magasins.', suite: ' La journée du franchisé.', note: 'Prix HT par mois et par point de vente' },
    { k: 'ventes', nom: 'Ventes', d: ICO.web, titre: 'Pour vendre.', suite: ' En ligne et en livraison.', note: 'Prix HT par mois et par point de vente' },
    { k: 'materiel', nom: 'Matériel', d: ICO.pos, titre: 'Le matériel.', suite: ' Prêt à brancher.', note: 'Achat unique, prix HT' },
    { k: 'services', nom: 'Mise en route', d: ICO.mer, titre: 'La mise en route.', suite: ' On s’occupe du démarrage.', note: 'Une fois, prix HT' }
  ];
  // Les sites du groupe : sur l'adresse IP du serveur, ils sont voisins (serveur/chemins-ip.conf) ;
  // sur un nom de domaine, seul celui qui est connu reçoit un lien (jamais un lien mort).
  var BC = {
    mycobotbuddy: { nom: 'MyCobotBuddy', logo: 'mycobotbuddy.svg', adresse: '', ip: '/coboty/shop/' },
    trooper: { nom: 'Trooper', logo: 'trooper.svg', adresse: '', ip: '/trooper-agents/shop/' },
    tfb: { nom: 'The Franchise Buddy', logo: 'the-franchise-buddy.png', ici: true }
  };

  var T = null;
  var ui = { rayon: 'tout', q: '' };
  var etat = lire();

  // ---- Outils ---------------------------------------------------------------
  function h(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function eur(n, cents) {
    var o = cents || Math.round(n * 100) % 100 ? { minimumFractionDigits: 2, maximumFractionDigits: 2 } : { maximumFractionDigits: 0 };
    return n.toLocaleString('fr-FR', o) + ' €';
  }
  function svg(d, cls) { return '<svg class="ico' + (cls ? ' ' + cls : '') + '" viewBox="0 0 24 24" aria-hidden="true"><path d="' + d + '"></path></svg>'; }
  function $(s) { return document.querySelector(s); }
  function sansAccents(s) { return String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function lien(k, chemin) {
    var s = BC[k];
    if (!s) return '';
    if (s.ici) return './' + (chemin || '');
    var host = location.hostname.replace(/^\[|\]$/g, '');
    var parIp = /^\d{1,3}(\.\d{1,3}){3}$/.test(host) || host.indexOf(':') >= 0;
    var a = parIp ? s.ip : s.adresse;
    return a ? a.replace(/\/+$/, '') + '/' + (chemin || '') : '';
  }

  // ---- Le panier --------------------------------------------------------------
  function vide() { return { formule: '', pdv: 1, facturation: 'mois', modules: {}, materiel: {}, services: {} }; }
  function lire() {
    var e = vide();
    try {
      var v = JSON.parse(localStorage.getItem(CLE) || 'null');
      if (v && typeof v === 'object') {
        e.formule = typeof v.formule === 'string' ? v.formule : '';
        e.pdv = Math.max(1, Math.min(9999, parseInt(v.pdv, 10) || 1));
        e.facturation = v.facturation === 'annee' ? 'annee' : 'mois';
        ['modules', 'materiel', 'services'].forEach(function (g) { if (v[g] && typeof v[g] === 'object') e[g] = v[g]; });
      }
    } catch (x) { /* panier illisible : on repart d'un panier vide */ }
    return e;
  }
  function ecrire() { try { localStorage.setItem(CLE, JSON.stringify(etat)); } catch (x) { /* navigation privée */ } }
  function formule(k) { return T.formules.filter(function (f) { return f.k === k; })[0] || null; }
  // Le nombre de points de vente choisit la formule possible : Starter jusqu'à 9, Pro jusqu'à 49.
  function normaliser() {
    var f = formule(etat.formule);
    if (!f) etat.formule = '';
    else if (f.max != null && etat.pdv > f.max) {
      var suivante = T.formules.filter(function (g) { return g.max == null || g.max >= etat.pdv; })[0];
      etat.formule = suivante ? suivante.k : etat.formule;
    }
    T.materiel.forEach(function (m) {
      var q = parseInt(etat.materiel[m.k], 10) || 0;
      if (q > 0) etat.materiel[m.k] = Math.min(99, q); else delete etat.materiel[m.k];
    });
    Object.keys(etat.modules).forEach(function (k) { if (!etat.modules[k]) delete etat.modules[k]; });
    Object.keys(etat.services).forEach(function (k) { if (!etat.services[k]) delete etat.services[k]; });
  }
  function inclus(m, f) { return !!f && m.inclus && m.inclus.indexOf(f.k) >= 0; }
  function parMois(prix) { // le prix mensuel affiché, payé à l'année : 2 mois offerts
    return etat.facturation === 'annee' ? Math.round(prix * (12 - T.annuel_mois_offerts) / 12 * 100) / 100 : prix;
  }

  /** Le devis du panier, calculé comme le serveur le recalcule. */
  function devis() {
    var f = formule(etat.formule), n = etat.pdv, an = etat.facturation === 'annee';
    var mois = [], une = [], tMois = 0, tUne = 0, surDevis = false;
    if (f && f.prix == null) { surDevis = true; mois.push({ type: 'formule', k: f.k, nom: 'Formule ' + f.nom, qte: n, unit: null, montant: null, d: ICO.formule }); }
    else if (f) { tMois += f.prix * n; mois.push({ type: 'formule', k: f.k, nom: 'Formule ' + f.nom, qte: n, unit: f.prix, montant: f.prix * n, d: ICO.formule }); }
    T.modules.forEach(function (m) {
      if (!etat.modules[m.k] || inclus(m, f)) return;
      tMois += m.prix * n;
      mois.push({ type: 'modules', k: m.k, nom: m.nom, qte: n, unit: m.prix, montant: m.prix * n, d: ICO[m.k] });
    });
    T.materiel.forEach(function (m) {
      var q = etat.materiel[m.k] || 0;
      if (!q) return;
      tUne += m.prix * q;
      une.push({ type: 'materiel', k: m.k, nom: m.nom, qte: q, unit: m.prix, montant: m.prix * q, d: ICO[m.k] });
    });
    T.services.forEach(function (s) {
      if (!etat.services[s.k]) return;
      tUne += s.prix;
      une.push({ type: 'services', k: s.k, nom: s.nom, qte: 1, unit: s.prix, montant: s.prix, d: ICO[s.k] });
    });
    var off = T.annuel_mois_offerts;
    // Payé à l'année : chaque ligne d'abonnement compte 12 mois, puis les mois offerts sont déduits.
    mois.forEach(function (l) { l.periode = l.montant == null ? null : l.montant * (an ? 12 : 1); });
    return {
      f: f, n: n, an: an, surDevis: surDevis, mois: mois, une: une,
      mensuel: surDevis ? null : tMois,
      recurrent: surDevis ? null : (an ? tMois * (12 - off) : tMois),
      remise: an && !surDevis ? tMois * off : 0,
      unique: tUne,
      nb: mois.length + une.length
    };
  }

  function changer(fn) {
    fn();
    normaliser();
    ecrire();
    rendre();
  }

  // ---- Les morceaux communs ---------------------------------------------------
  function rendreEntete(d) {
    var nb = $('#panier-nb'), a = $('#panier-lien');
    if (nb) nb.textContent = String(d.nb);
    if (a) a.setAttribute('aria-label', 'Panier, ' + d.nb + (d.nb > 1 ? ' lignes' : ' ligne'));
    document.querySelectorAll('[data-act="fact"]').forEach(function (b) {
      var on = b.getAttribute('data-v') === etat.facturation;
      b.classList.toggle('is-active', on);
      b.setAttribute('aria-pressed', on ? 'true' : 'false');
    });
  }
  function lignesResume(lignes) {
    return lignes.map(function (l) {
      return '<div class="ws-line"><span class="ws-line__qty">' + h(l.qte + ' ×') + '</span><span class="ws-line__name">' + h(l.nom) + '</span><span class="ws-line__amount">' + h(l.montant == null ? 'Sur devis' : eur(l.periode != null ? l.periode : l.montant)) + '</span></div>';
    }).join('');
  }
  /** Le devis en carte à droite (boutique, abonnement). */
  function rendreResume(d, cta) {
    var el = $('#resume');
    if (!el) return;
    var html = '<h2 id="t-resume" class="ws-basket__title">Votre devis</h2>';
    if (!d.nb) {
      html += '<p class="ws-basket__sub">Il est vide. Choisissez une formule, puis ajoutez les modules et le matériel dont vous avez besoin.</p>'
        + '<a class="ws-cta ws-cta--block" href="abonnement.html">Composer mon abonnement</a>';
      el.innerHTML = html;
      return;
    }
    html += '<p class="ws-basket__sub">' + h(d.f ? 'Formule ' + d.f.nom + ', ' + d.n + (d.n > 1 ? ' points de vente' : ' point de vente') + ', facturation ' + (d.an ? 'annuelle.' : 'mensuelle.') : 'Choisissez encore une formule.') + '</p>';
    if (d.mois.length) {
      var mois = d.mois.slice();
      html += '<div class="ws-lines">' + lignesResume(mois) + (d.remise ? '<div class="ws-line"><span class="ws-line__qty"></span><span class="ws-line__name">' + h(T.annuel_mois_offerts + ' mois offerts sur l’année') + '</span><span class="ws-line__amount">' + h('−' + eur(d.remise)) + '</span></div>' : '') + '</div>'
        + '<div class="ws-total"><span>' + (d.an ? 'Par an' : 'Par mois') + '</span><span class="ws-total__amount">' + h(d.recurrent == null ? 'Sur devis' : eur(d.recurrent)) + '</span></div>';
    }
    if (d.une.length) {
      html += '<p class="ws-kicker" style="margin-top: 8px">Une fois</p><div class="ws-lines">' + lignesResume(d.une) + '</div>'
        + '<div class="ws-total"><span>Matériel et mise en route</span><span class="ws-total__amount">' + h(eur(d.unique)) + '</span></div>';
    }
    html += cta + '<p class="ws-basket__sub">Montants HT, prix indicatifs. La TVA est calculée dans le panier, le devis est confirmé par notre équipe.</p>';
    el.innerHTML = html;
  }

  /** La ligne BuddyCorp et les liens vers les sites du groupe (attribut data-bc). */
  function rendreGroupe() {
    var nav = $('#bc-sites');
    if (nav) {
      nav.innerHTML = Object.keys(BC).map(function (k) {
        var s = BC[k], href = lien(k, ''), img = '<img src="assets/buddycorp/' + h(s.logo) + '" alt="" width="18" height="18">';
        return href
          ? '<a class="bc-site" href="' + h(href) + '"' + (s.ici ? ' aria-current="page"' : '') + '>' + img + h(s.nom) + '</a>'
          : '<span class="bc-site">' + img + h(s.nom) + '</span>';
      }).join('<span class="bc-sep" aria-hidden="true">·</span>');
    }
    var an = $('#bc-annee');
    if (an) an.textContent = String(new Date().getFullYear());
    document.querySelectorAll('[data-bc]').forEach(function (a) {
      var href = lien(a.getAttribute('data-bc'), a.getAttribute('data-bc-chemin') || '');
      if (href) { a.setAttribute('href', href); a.hidden = false; } else a.hidden = true;
    });
  }

  // ---- La boutique (index.html) ---------------------------------------------
  function articles() {
    var out = [];
    T.socle.forEach(function (s) { out.push({ g: 'socle', k: s.k, nom: s.nom, desc: s.desc, rayon: s.rayon, ecran: s.ecran }); });
    T.modules.forEach(function (m) { out.push({ g: 'modules', k: m.k, nom: m.nom, desc: m.desc, rayon: m.rayon, prix: m.prix, inclus: m.inclus }); });
    T.materiel.forEach(function (m) { out.push({ g: 'materiel', k: m.k, nom: m.nom, desc: m.desc, rayon: 'materiel', prix: m.prix }); });
    T.services.forEach(function (s) { out.push({ g: 'services', k: s.k, nom: s.nom, desc: s.desc, rayon: 'services', prix: s.prix }); });
    return out;
  }
  function carte(a, f) {
    var photo = a.ecran
      ? '<img src="assets/ecrans/' + h(a.ecran) + '.webp" alt="" width="1440" height="1000" loading="lazy" decoding="async">'
      : svg(ICO[a.k] || ICO.formule);
    var prix = '', bouton = '';
    if (a.g === 'socle') prix = '<span class="ws-card__note">Inclus dans toutes les formules</span>';
    else {
      var dedans = a.g === 'modules' && inclus(a, f);
      var on = a.g === 'materiel' ? !!etat.materiel[a.k] : !!etat[a.g][a.k];
      if (dedans) prix = '<span class="ws-card__note">' + h('Inclus dans ' + f.nom) + '</span>';
      else {
        prix = '<span class="ws-card__price">' + h(a.g === 'modules' ? eur(parMois(a.prix)) + ' / mois' : eur(a.prix) + ' HT') + '</span>';
        bouton = '<button type="button" class="ws-add' + (on ? ' is-on' : '') + '" data-act="bascule" data-g="' + a.g + '" data-k="' + h(a.k) + '" aria-pressed="' + on + '" aria-label="' + h((on ? 'Retirer ' : 'Ajouter ') + a.nom) + '">' + svg(on ? ICO.check : ICO.plus) + '</button>';
      }
    }
    return '<article class="ws-card"><div class="ws-card__photo">' + photo + '</div><div class="ws-card__body">'
      + '<h3 class="ws-card__name">' + h(a.nom) + '</h3><span class="ws-card__desc">' + h(a.desc) + '</span>'
      + '<div class="ws-card__foot">' + prix + bouton + '</div></div></article>';
  }
  function rendreBoutique(d) {
    var r = RAYONS.filter(function (x) { return x.k === ui.rayon; })[0] || RAYONS[0];
    var q = sansAccents(ui.q.trim());
    $('#rayons').innerHTML = RAYONS.map(function (x) {
      var on = x.k === ui.rayon;
      return '<button type="button" class="ws-cat' + (on ? ' is-active' : '') + '" data-act="rayon" data-v="' + x.k + '" aria-pressed="' + on + '"><span class="ws-cat__tile">' + svg(x.d) + '</span><span class="ws-cat__lbl">' + h(x.nom) + '</span></button>';
    }).join('');
    $('#rayon-titre').innerHTML = h(r.titre) + '<em>' + h(r.suite) + '</em>';
    $('#rayon-note').textContent = r.note;
    var liste = articles().filter(function (a) {
      return (ui.rayon === 'tout' || a.rayon === ui.rayon) && (!q || sansAccents(a.nom + ' ' + a.desc).indexOf(q) >= 0);
    });
    $('#grille').innerHTML = liste.length ? liste.map(function (a) { return carte(a, d.f); }).join('')
      : '<p class="ws-empty">Rien ne correspond à « ' + h(ui.q.trim()) + ' ». Essayez « caisse », « livraison » ou « étiquettes ».</p>';
    var depart = T.formules.filter(function (f) { return f.prix != null; })[0];
    $('#hero-prix').textContent = eur(parMois(depart.prix));
    rendrePlateformes();
    rendreComparatif();
    rendreResume(d, '<a class="ws-cta ws-cta--block" href="panier.html">Voir le panier</a>');
  }
  // La section des plateformes de livraison : son prix et son bouton suivent le panier.
  function rendrePlateformes() {
    var m = T.modules.filter(function (x) { return x.k === 'pla'; })[0], b = $('#plat-ajout');
    if (!m || !b) return;
    var f = formule(etat.formule), dedans = inclus(m, f), on = !!etat.modules.pla;
    $('#plat-prix').textContent = dedans ? 'Inclus dans ' + f.nom + '.' : eur(parMois(m.prix)) + ' HT par mois et par point de vente, inclus dans Enterprise.';
    b.hidden = dedans;
    b.className = on ? 'ws-btn' : 'ws-cta';
    b.setAttribute('aria-pressed', on);
    b.textContent = on ? 'Ajouté au devis, retirer' : 'Ajouter à mon devis';
  }
  function rendreComparatif() {
    var Y = { t: 'Inclus', s: 'color: var(--color-ok); font-weight: 500' };
    var O = { t: 'En option', s: 'color: var(--color-text-muted)' };
    var N = { t: 'Non', s: 'color: var(--color-border-secondary)' };
    function T_(t) { return { t: t, s: '' }; }
    var lignes = [
      ['Back office franchiseur et franchisé', [Y, Y, Y]],
      ['Points de vente', [T_('Jusqu’à 9'), T_('Jusqu’à 49'), T_('Sans limite')]],
      ['Webshop, Livraison, Cuisine', [O, Y, Y]],
      ['Consultant, Fournisseurs, Affichage', [O, O, Y]],
      ['Plateformes de livraison', [O, O, Y]],
      ['Plusieurs enseignes', [N, N, Y]],
      ['API et intégrations', [N, N, Y]],
      ['Assistance', [T_('E-mail'), T_('E-mail et téléphone'), T_('Interlocuteur dédié')]]
    ];
    var html = '<div class="ws-cmp__row ws-cmp__head" role="row"><span role="columnheader"></span>'
      + T.formules.map(function (f) { return '<span role="columnheader" class="c">' + h(f.nom) + '</span>'; }).join('') + '</div>'
      + '<div class="ws-cmp__row" role="row"><span role="rowheader" class="ws-muted">Par point de vente</span>'
      + T.formules.map(function (f) {
        return '<span role="cell" class="c"><span class="ws-cmp__price">' + h(f.prix == null ? 'Sur devis' : eur(parMois(f.prix))) + '</span><span class="ws-cmp__sub">'
          + h(f.prix == null ? 'selon votre réseau' : (etat.facturation === 'annee' ? 'par mois, payé à l’année' : 'par mois')) + '</span></span>';
      }).join('') + '</div>'
      + lignes.map(function (l) {
        return '<div class="ws-cmp__row" role="row"><span role="rowheader">' + h(l[0]) + '</span>'
          + l[1].map(function (c) { return '<span role="cell" class="c" style="' + c.s + '">' + h(c.t) + '</span>'; }).join('') + '</div>';
      }).join('')
      + '<div class="ws-cmp__row" role="row" style="padding-bottom: 8px"><span role="cell"></span>'
      + T.formules.map(function (f) {
        var on = etat.formule === f.k;
        return '<span role="cell" class="c"><button type="button" class="' + (on ? 'ws-cta' : 'ws-btn') + '" data-act="formule" data-v="' + f.k + '" aria-pressed="' + on + '">' + (on ? 'Choisie' : 'Choisir') + '</button></span>';
      }).join('') + '</div>';
    $('#comparatif').innerHTML = html;
  }

  // ---- L'abonnement (abonnement.html) ---------------------------------------
  function opt(on, act, attrs, gauche, droite, off) {
    return '<button type="button" class="ws-opt' + (on ? ' is-on' : '') + '" data-act="' + act + '" ' + attrs + ' aria-pressed="' + on + '"' + (off ? ' disabled' : '') + '>'
      + '<span>' + gauche + '</span>' + droite + '</button>';
  }
  var CASE = '<span class="ws-check" aria-hidden="true">' + svg(ICO.check) + '</span>';
  function stepper(label, act, k, q, min) {
    return '<span class="ws-stepper" role="group" aria-label="' + h(label) + '">'
      + '<button type="button" aria-label="Un de moins" data-act="' + act + '" data-k="' + h(k) + '" data-v="-1"' + (q <= min ? ' disabled' : '') + '>−</button>'
      + '<span class="ws-stepper__n">' + q + '</span>'
      + '<button type="button" aria-label="Un de plus" data-act="' + act + '" data-k="' + h(k) + '" data-v="1">+</button></span>';
  }
  function rendreFormules(el) {
    el.innerHTML = T.formules.map(function (f) {
      var trop = f.max != null && etat.pdv > f.max;
      return opt(etat.formule === f.k, 'formule', 'data-v="' + f.k + '"',
        '<span class="ws-opt__name">' + h(f.nom) + '</span><span class="ws-opt__sub">' + h(f.desc) + '</span>',
        '<span class="ws-opt__side">' + h(f.prix == null ? 'Sur devis' : eur(f.prix) + ' / mois') + '</span>', trop);
    }).join('');
  }
  function rendrePdv(el) {
    var f = formule(etat.formule);
    el.innerHTML = '<div class="ws-stepper" role="group" aria-label="Nombre de points de vente">'
      + '<button type="button" aria-label="Un point de vente de moins" data-act="pdv" data-v="-1"' + (etat.pdv <= 1 ? ' disabled' : '') + '>−</button>'
      + '<span class="ws-stepper__n" aria-live="polite">' + etat.pdv + '</span>'
      + '<button type="button" aria-label="Un point de vente de plus" data-act="pdv" data-v="1">+</button></div>'
      + '<span class="ws-muted" style="font-size: 13px">' + h(f && f.max != null ? f.nom + ' va jusqu’à ' + f.max + ' points de vente.' : 'Vous pourrez en ajouter à tout moment.') + '</span>';
  }
  function rendreAbonnement(d) {
    rendreFormules($('#choix-formule'));
    rendrePdv($('#choix-pdv'));
    $('#choix-modules').innerHTML = T.modules.map(function (m) {
      var dedans = inclus(m, d.f), on = !dedans && !!etat.modules[m.k];
      return opt(on, 'bascule', 'data-g="modules" data-k="' + m.k + '"',
        '<span class="ws-opt__name">' + h(m.nom) + '</span><span class="ws-opt__sub">' + h(eur(m.prix) + ' par mois et par point de vente') + '</span>',
        dedans ? '<span class="ws-opt__side" style="color: var(--color-ok)">Inclus</span>' : CASE, dedans);
    }).join('');
    $('#choix-materiel').innerHTML = T.materiel.map(function (m) {
      var q = etat.materiel[m.k] || 0;
      return '<li class="ws-row" style="grid-template-columns: 48px minmax(0, 1fr) auto auto"><span class="ws-row__ico">' + svg(ICO[m.k]) + '</span>'
        + '<span class="ws-row__main"><strong>' + h(m.nom) + '</strong><span>' + h(eur(m.prix) + ' HT l’unité') + '</span></span>'
        + stepper('Quantité, ' + m.nom, 'qte', m.k, q, 0)
        + '<span class="ws-row__amount" style="color: ' + (q ? 'var(--color-text)' : 'var(--color-border-secondary)') + '">' + h(eur(q * m.prix)) + '</span></li>';
    }).join('');
    $('#choix-services').innerHTML = T.services.map(function (s) {
      return opt(!!etat.services[s.k], 'bascule', 'data-g="services" data-k="' + s.k + '"',
        '<span class="ws-opt__name">' + h(s.nom) + '</span><span class="ws-opt__sub">' + h(eur(s.prix) + ' HT, une fois') + '</span>', CASE);
    }).join('');
    rendreResume(d, '<a class="ws-cta ws-cta--block" href="panier.html">Continuer vers le panier</a>'
      + '<button type="button" class="ws-btn" style="width: 100%" data-act="imprimer">' + svg('M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z') + 'Imprimer le devis</button>');
  }

  // ---- Le panier (panier.html) ----------------------------------------------
  function tva(d) {
    var pays = ($('#f-pays') || {}).value || 'BE';
    var num = (($('#f-tva') || {}).value || '').trim();
    var premier = (d.recurrent || 0) + d.unique;
    var auto = pays !== T.pays_tva && num.length >= 8;
    var montant = auto ? 0 : Math.round(premier * T.tva_pct) / 100;
    return { premier: premier, auto: auto, montant: montant, ttc: premier + montant };
  }
  function ligneRow(l, d) {
    var sous = l.type === 'materiel' ? eur(l.unit) + ' HT l’unité'
      : l.type === 'services' ? 'Service, une fois'
      : l.unit == null ? d.n + (d.n > 1 ? ' points de vente' : ' point de vente') + ', prix selon votre réseau'
      : eur(l.unit) + ' HT × ' + d.n + (d.n > 1 ? ' points de vente' : ' point de vente') + (d.an ? ' × 12 mois' : '');
    var milieu = l.type === 'materiel' ? stepper('Quantité, ' + l.nom, 'qte', l.k, l.qte, 1)
      : l.type === 'formule' ? '<a class="ws-linkbtn" href="abonnement.html" style="font-size: 15px">Modifier</a>'
      : '<span></span>';
    var retirer = l.type === 'formule' ? '<span class="ws-row__vide"></span>'
      : '<button type="button" class="ws-iconbtn" data-act="retirer" data-g="' + l.type + '" data-k="' + h(l.k) + '" aria-label="' + h('Retirer ' + l.nom) + '">' + svg(ICO.poubelle) + '</button>';
    return '<li class="ws-row"><span class="ws-row__ico">' + svg(l.d || ICO.formule) + '</span>'
      + '<span class="ws-row__main"><strong>' + h(l.nom) + '</strong><span>' + h(sous) + '</span></span>'
      + milieu + '<span class="ws-row__amount">' + h(l.montant == null ? 'Sur devis' : eur(l.periode != null ? l.periode : l.montant, true)) + '</span>' + retirer + '</li>';
  }
  function rendrePanier(d) {
    var plein = d.nb > 0;
    $('#panier-vide').hidden = plein;
    $('#panier-plein').hidden = !plein;
    var sansFormule = $('#sans-formule');
    sansFormule.hidden = !!d.f;
    if (!d.f) rendreFormules($('#panier-formules'));
    rendrePdv($('#panier-pdv'));
    $('#t-mois').textContent = d.an ? 'Chaque année' : 'Chaque mois';
    $('#lignes-mois').innerHTML = (d.mois.map(function (l) { return ligneRow(l, d); }).join('')
      + (d.remise ? '<li class="ws-row"><span class="ws-row__ico">' + svg(ICO.check) + '</span><span class="ws-row__main"><strong>' + h(T.annuel_mois_offerts + ' mois offerts') + '</strong><span>Facturation annuelle</span></span><span></span><span class="ws-row__amount" style="color: var(--color-ok)">' + h('−' + eur(d.remise, true)) + '</span><span class="ws-row__vide"></span></li>' : ''))
      || '<li class="ws-row ws-row--seule"><span class="ws-muted" style="font-size: 15px">Aucun abonnement pour l’instant.</span></li>';
    $('#lignes-une').innerHTML = d.une.map(function (l) { return ligneRow(l, d); }).join('')
      || '<li class="ws-row ws-row--seule"><span class="ws-muted" style="font-size: 15px">Pas de matériel ni de mise en route. <a class="ws-linkbtn" style="font-size: 15px" href="abonnement.html#t-mat">En ajouter ›</a></span></li>';
    rendreRecap(d);
  }
  function rendreRecap(d) {
    var el = $('#recap-lignes');
    if (!el) return;
    var t = tva(d);
    var premier = d.surDevis ? 'Sur devis' : eur(d.recurrent || 0, true);
    el.innerHTML = '<div class="ws-line"><span class="ws-line__name">' + (d.an ? 'Première année' : 'Premier mois') + '</span><span class="ws-line__amount">' + h(premier) + '</span></div>'
      + '<div class="ws-line"><span class="ws-line__name">Matériel et mise en route</span><span class="ws-line__amount">' + h(eur(d.unique, true)) + '</span></div>'
      + '<div class="ws-line"><span class="ws-line__name">Total HT</span><span class="ws-line__amount">' + h(eur(t.premier, true)) + '</span></div>'
      + '<div class="ws-line"><span class="ws-line__name">' + h(t.auto ? 'TVA, autoliquidation' : 'TVA ' + T.tva_pct + ' %') + '</span><span class="ws-line__amount">' + h(eur(t.montant, true)) + '</span></div>';
    $('#recap-ttc').textContent = eur(t.ttc, true) + (d.surDevis ? ' + formule' : '');
    $('#recap-suite').textContent = d.surDevis
      ? 'La formule Enterprise est chiffrée avec vous, selon votre réseau.'
      : d.recurrent ? 'Ensuite ' + eur(d.recurrent, true) + ' HT ' + (d.an ? 'par an' : 'par mois') + (t.auto ? ', TVA autoliquidée sous réserve de vérification du n° de TVA.' : '.') : 'Aucun abonnement dans le panier.';
  }
  function envoyer(e) {
    e.preventDefault();
    var form = e.target, d = devis(), msg = $('#form-alerte');
    msg.hidden = true;
    form.querySelectorAll('[aria-invalid]').forEach(function (x) { x.removeAttribute('aria-invalid'); });
    if (!d.f) { msg.textContent = 'Choisissez une formule pour envoyer la demande.'; msg.hidden = false; $('#sans-formule').scrollIntoView({ behavior: 'smooth', block: 'center' }); return; }
    var manque = [];
    ['f-societe', 'f-nom', 'f-email'].forEach(function (id) { var x = $('#' + id); if (!x.value.trim()) manque.push(x); });
    var mail = $('#f-email');
    if (mail.value.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(mail.value.trim())) manque.push(mail);
    if (manque.length) {
      manque.forEach(function (x) { x.setAttribute('aria-invalid', 'true'); });
      msg.textContent = 'Complétez les champs marqués : société, votre nom et un e-mail valide.';
      msg.hidden = false;
      manque[0].focus();
      return;
    }
    if (!$('#f-accord').checked) { msg.textContent = 'Cochez la case pour que nous puissions vous recontacter.'; msg.hidden = false; return; }
    var bouton = $('#envoyer');
    bouton.disabled = true;
    bouton.textContent = 'Envoi…';
    var choisi = form.querySelector('[data-act="paiement"].is-on');
    var paiement = choisi ? choisi.getAttribute('data-v') : 'carte';
    var corps = {
      panier: etat,
      client: {
        societe: $('#f-societe').value, nom: $('#f-nom').value, email: $('#f-email').value, telephone: $('#f-tel').value,
        tva: $('#f-tva').value, pays: $('#f-pays').value, adresse: $('#f-adresse').value, message: $('#f-message').value,
        paiement: paiement, accord: true
      },
      site_web: $('#f-site').value
    };
    fetch('_wsb/app/demande.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(corps), credentials: 'same-origin' })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
      .then(function (r) {
        if (r.ok && r.j.ok) {
          try { localStorage.removeItem(CLE); sessionStorage.setItem('tfb_demande', r.j.numero || ''); } catch (x) { /* rien */ }
          location.href = 'merci.html';
          return;
        }
        throw r;
      })
      .catch(function (r) {
        bouton.disabled = false;
        bouton.textContent = 'Envoyer ma demande';
        msg.textContent = r && r.status === 429 ? 'Plusieurs demandes viennent d’être envoyées d’ici. Réessayez dans une heure.'
          : r && r.status === 422 ? 'Une information manque ou n’est pas valable : vérifiez la société, votre nom et l’e-mail.'
          : 'La demande n’est pas partie. Vérifiez votre connexion et réessayez.';
        msg.hidden = false;
      });
  }

  // ---- La page de remerciement ---------------------------------------------
  function rendreMerci() {
    var n = '';
    try { n = sessionStorage.getItem('tfb_demande') || ''; } catch (x) { /* rien */ }
    var el = $('#merci-numero');
    if (el && n) { el.textContent = 'Demande ' + n; el.hidden = false; }
  }

  // ---- Les clics ------------------------------------------------------------
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b || !T) return;
    var act = b.getAttribute('data-act'), k = b.getAttribute('data-k'), g = b.getAttribute('data-g'), v = b.getAttribute('data-v');
    if (act === 'rayon') { ui.rayon = v; rendre(); return; }
    if (act === 'imprimer') { window.print(); return; }
    if (act === 'paiement') {
      document.querySelectorAll('[data-act="paiement"]').forEach(function (x) { var on = x === b; x.classList.toggle('is-on', on); x.setAttribute('aria-pressed', on); });
      return;
    }
    changer(function () {
      if (act === 'fact') etat.facturation = v === 'annee' ? 'annee' : 'mois';
      else if (act === 'formule') {
        var f = formule(v);
        etat.formule = v;
        if (f && f.max != null && etat.pdv > f.max) etat.pdv = f.max;
      } else if (act === 'pdv') etat.pdv = Math.max(1, Math.min(9999, etat.pdv + parseInt(v, 10)));
      else if (act === 'bascule') {
        if (g === 'materiel') etat.materiel[k] = etat.materiel[k] ? 0 : 1;
        else etat[g][k] = !etat[g][k];
      } else if (act === 'qte') etat.materiel[k] = Math.max(0, (etat.materiel[k] || 0) + parseInt(v, 10));
      else if (act === 'retirer') { if (g === 'materiel') etat.materiel[k] = 0; else delete etat[g][k]; }
    });
  });
  window.addEventListener('storage', function (e) { if (e.key === CLE && T) { etat = lire(); normaliser(); rendre(); } });

  function rendre() {
    var d = devis();
    rendreEntete(d);
    var page = document.body.getAttribute('data-page');
    if (page === 'boutique') rendreBoutique(d);
    else if (page === 'abonnement') rendreAbonnement(d);
    else if (page === 'panier') rendrePanier(d);
  }

  rendreGroupe();
  if (document.body.getAttribute('data-page') === 'merci') rendreMerci();
  fetch('assets/tarifs.json', { cache: 'no-cache' })
    .then(function (r) { if (!r.ok) throw new Error('tarifs'); return r.json(); })
    .then(function (t) {
      T = t;
      normaliser();
      var q = $('#recherche');
      if (q) q.addEventListener('input', function () { ui.q = q.value; if (ui.q.trim()) ui.rayon = 'tout'; rendre(); });
      var form = $('#demande');
      if (form) {
        form.addEventListener('submit', envoyer);
        ['#f-pays', '#f-tva'].forEach(function (s) { $(s).addEventListener('input', function () { rendreRecap(devis()); }); });
      }
      rendre();
    })
    .catch(function () {
      var el = $('#erreur-tarifs');
      if (el) el.hidden = false;
    });
}());
