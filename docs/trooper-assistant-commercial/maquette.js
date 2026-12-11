// Maquette « Assistant commercial » de Trooper : ?e=<écran>, sans paramètre la liste des écrans.
// Données d'exemple : une boulangerie de gros fictive (Fournil Mercier), ses produits, ses tarifs et ses catalogues en
// place. Aucune personne réelle, aucune marque réelle. Aucun tiret cadratin dans les textes d'écran.
(function () {
'use strict';

const DS = '../../webshops/trooper-agents/design-system/';
const ILLU = DS + 'obrazy/postes/commercial-fr.svg';

// ---- Les produits (photos dessinées : la maquette n'a pas de vraies photos) ------------------------------------------
const DESSINS = {
  baguette: '<rect x="8" y="38" width="104" height="17" rx="8.5" fill="#D9A15B"/><path d="M24 43l10 6M42 43l10 6M60 43l10 6M78 43l10 6" stroke="#F5DDAE" stroke-width="2.4" stroke-linecap="round"/>',
  campagne: '<ellipse cx="60" cy="48" rx="36" ry="25" fill="#B8783E"/><path d="M38 40q22-10 44 0M38 54q22 10 44 0M60 26v44" stroke="#E9C894" stroke-width="2.2" fill="none" stroke-linecap="round"/><circle cx="48" cy="34" r="1.2" fill="#fff" opacity=".7"/><circle cx="72" cy="60" r="1.2" fill="#fff" opacity=".7"/>',
  mie: '<rect x="30" y="40" width="60" height="32" rx="4" fill="#EBC58A"/><ellipse cx="60" cy="41" rx="32" ry="13" fill="#C98A4B"/><rect x="34" y="46" width="52" height="24" rx="3" fill="#F6E3BF"/>',
  fougasse: '<path d="M60 16c26 8 38 30 30 52-6 10-54 10-60 0-8-22 4-44 30-52z" fill="#D7A25E"/><ellipse cx="48" cy="46" rx="5" ry="9" fill="#F1DDBA"/><ellipse cx="72" cy="46" rx="5" ry="9" fill="#F1DDBA"/><ellipse cx="60" cy="60" rx="6" ry="4" fill="#F1DDBA"/><circle cx="56" cy="32" r="3" fill="#3B3A2A"/><circle cx="66" cy="38" r="3" fill="#3B3A2A"/><circle cx="44" cy="62" r="3" fill="#3B3A2A"/><circle cx="76" cy="62" r="3" fill="#56603A"/>',
  cereales: '<ellipse cx="60" cy="48" rx="38" ry="21" fill="#A86C3A"/><g fill="#EBD6A8"><ellipse cx="44" cy="40" rx="2.4" ry="1.2"/><ellipse cx="56" cy="36" rx="2.4" ry="1.2" transform="rotate(30 56 36)"/><ellipse cx="68" cy="42" rx="2.4" ry="1.2"/><ellipse cx="80" cy="46" rx="2.4" ry="1.2" transform="rotate(-20 80 46)"/><ellipse cx="50" cy="54" rx="2.4" ry="1.2" transform="rotate(40 50 54)"/><ellipse cx="64" cy="56" rx="2.4" ry="1.2"/><ellipse cx="38" cy="50" rx="2.4" ry="1.2"/><ellipse cx="74" cy="58" rx="2.4" ry="1.2" transform="rotate(20 74 58)"/></g>',
  seigle: '<rect x="22" y="30" width="76" height="36" rx="16" fill="#7A4B2A"/><path d="M34 40l8 16M50 40l8 16M66 40l8 16M82 40l6 12" stroke="#B88A60" stroke-width="2" stroke-linecap="round"/>',
  croissant: '<path d="M16 58C26 30 94 30 104 58c-8-6-16-8-22-6-6-8-38-8-44 0-6-2-14 0-22 6z" fill="#D9A15B"/><path d="M38 50c4-8 8-12 10-14M60 48V32M82 50c-4-8-8-12-10-14" stroke="#B5793A" stroke-width="2" fill="none" stroke-linecap="round"/>',
  pac: '<rect x="26" y="34" width="68" height="28" rx="9" fill="#D9A15B"/><rect x="26" y="34" width="68" height="10" rx="5" fill="#E7B873"/><rect x="38" y="44" width="5" height="18" fill="#5A3420"/><rect x="77" y="44" width="5" height="18" fill="#5A3420"/>',
  brioche: '<circle cx="40" cy="50" r="17" fill="#C98A4B"/><circle cx="60" cy="44" r="18" fill="#D49A55"/><circle cx="80" cy="50" r="17" fill="#C98A4B"/><circle cx="56" cy="38" r="4" fill="#E8C083"/><circle cx="36" cy="44" r="3" fill="#E0AE6C"/>',
  chausson: '<path d="M22 62a38 34 0 0 1 76 0z" fill="#E0A85E"/><path d="M40 52l8-6M56 48l8-6M72 52l8-6" stroke="#B5793A" stroke-width="2" stroke-linecap="round"/><path d="M22 62h76" stroke="#C98A4B" stroke-width="3"/>',
  tarte: '<circle cx="60" cy="47" r="31" fill="#D9A15B"/><circle cx="60" cy="47" r="25" fill="#F0C36D"/><g fill="none" stroke="#D08A3A" stroke-width="2"><path d="M60 47l0-22M60 47l19-11M60 47l19 11M60 47l0 22M60 47l-19 11M60 47l-19-11"/></g><circle cx="60" cy="47" r="5" fill="#E9B04F"/>',
  eclair: '<rect x="16" y="42" width="88" height="18" rx="9" fill="#E3B36E"/><rect x="18" y="38" width="84" height="11" rx="5.5" fill="#5A3420"/><path d="M30 42h20" stroke="#7E5038" stroke-width="2" stroke-linecap="round"/>',
  cookie: '<circle cx="60" cy="47" r="27" fill="#C98A4B"/><g fill="#4A2A18"><circle cx="50" cy="38" r="3.2"/><circle cx="68" cy="42" r="3.6"/><circle cx="56" cy="56" r="3"/><circle cx="72" cy="58" r="2.6"/><circle cx="44" cy="52" r="2.4"/></g>',
  buche: '<rect x="16" y="38" width="80" height="28" rx="7" fill="#6B3E26"/><path d="M24 46h30M40 56h34M60 44h20" stroke="#8A5434" stroke-width="2" stroke-linecap="round"/><ellipse cx="96" cy="52" rx="9" ry="14" fill="#8A5434"/><path d="M96 46a5 6 0 1 1-1 12" stroke="#B07A52" stroke-width="1.6" fill="none"/><circle cx="40" cy="34" r="3" fill="#C0392B"/><path d="M44 34c4-4 8-4 10 0-4 2-8 2-10 0z" fill="#2F6B3A"/>',
  galette: '<circle cx="60" cy="48" r="32" fill="#E0A85E"/><g stroke="#C07A33" stroke-width="1.6"><path d="M36 32l48 32M44 24l44 30M30 42l42 28M84 32L36 64M76 24L32 54M90 42L48 70"/></g><path d="M50 22l4 6 6-8 6 8 4-6v6H50z" fill="#E7C24A"/>',
};
const PRODUITS = [
  // id, nom, catégorie, prix HT, unité, marque
  ['baguette', 'Baguette tradition', 'Pains', 1.05, 'pièce', 'Meilleure vente'],
  ['campagne', 'Pain de campagne 1 kg', 'Pains', 3.90, 'pièce', ''],
  ['mie', 'Pain de mie 500 g', 'Pains', 2.60, 'pièce', ''],
  ['fougasse', 'Fougasse aux olives', 'Pains', 2.90, 'pièce', 'Nouveau'],
  ['cereales', 'Pain aux céréales 800 g', 'Pains', 3.40, 'pièce', ''],
  ['seigle', 'Pain de seigle 800 g', 'Pains', 3.60, 'pièce', ''],
  ['croissant', 'Croissant beurre', 'Viennoiseries', 0.95, 'pièce', 'Meilleure vente'],
  ['pac', 'Pain au chocolat', 'Viennoiseries', 1.05, 'pièce', ''],
  ['brioche', 'Brioche tressée', 'Viennoiseries', 4.20, 'pièce', ''],
  ['chausson', 'Chausson aux pommes', 'Viennoiseries', 1.25, 'pièce', ''],
  ['tarte', 'Tarte aux pommes, 6 parts', 'Pâtisseries', 14.50, 'pièce', ''],
  ['eclair', 'Éclair au chocolat', 'Pâtisseries', 2.40, 'pièce', ''],
  ['cookie', 'Cookie noisette', 'Pâtisseries', 1.30, 'pièce', ''],
  ['buche', 'Bûche de Noël, 6 parts', 'Saison', 24.00, 'pièce', 'Jusqu\'au 31/12'],
  ['galette', 'Galette des rois, 6 parts', 'Saison', 18.00, 'pièce', 'Du 2 au 31/01'],
].map(([id, nom, cat, prix, u, mq]) => ({ id, nom, cat, prix, u, mq }));
const P = Object.fromEntries(PRODUITS.map(p => [p.id, p]));
const CHOISIS = ['baguette', 'campagne', 'mie', 'fougasse', 'cereales', 'seigle', 'croissant', 'pac', 'brioche', 'chausson', 'tarte', 'eclair'];
const photo = id => '<svg viewBox="0 0 120 90" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="120" height="90" fill="#ECE4DB"/>' + (DESSINS[id] || '') + '</svg>';
const prixFr = (n, u) => n.toFixed(2).replace('.', ',') + ' €' + (u ? ' HT' : '');

// ---- Les gabarits de page (la matrice) ----------------------------------------------------------------------------
const W = { l: '#CDD0E3', f: '#E1E3F0', d: '#4A4F86', p: '#ECE4DB' };
const box = (x, y, w, h, c) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="1.4" fill="${c}"/>`;
const lignes = (x, y, n, w, pas) => Array.from({ length: n }, (_, i) => box(x, y + i * (pas || 3.4), i === n - 1 ? w * .6 : w, 1.4, W.l)).join('');
const GAB = {
  couv:  { nom: 'Couverture', cap: 'une photo', svg: box(0, 0, 42, 59, W.d) + box(0, 16, 42, 26, W.p) + box(4, 5, 24, 3, '#AEB3DA') + box(4, 50, 12, 3, '#AEB3DA') },
  edito: { nom: 'Édito', cap: 'un texte', svg: box(4, 4, 34, 16, W.p) + lignes(4, 25, 7, 34) },
  somm:  { nom: 'Sommaire', cap: 'automatique', svg: box(4, 5, 20, 3, W.d) + lignes(4, 14, 8, 34, 4.4) },
  g6:    { nom: 'Grille de 6', cap: '6 produits', n: 6, svg: box(4, 4, 18, 2.6, W.d) + [0, 1, 2].map(r => box(4, 10 + r * 16, 16, 11, W.p) + box(22, 10 + r * 16, 16, 11, W.p)).join('') },
  g9:    { nom: 'Grille de 9', cap: '9 produits', n: 9, svg: box(4, 4, 18, 2.6, W.d) + [0, 1, 2].map(r => [0, 1, 2].map(c => box(4 + c * 11.6, 10 + r * 16, 10, 11, W.p)).join('')).join('') },
  ved:   { nom: 'Produit vedette', cap: '1 produit', n: 1, svg: box(0, 0, 42, 30, W.p) + box(4, 35, 26, 3, W.d) + lignes(4, 42, 3, 30) + box(4, 52, 10, 3, '#C8873A') },
  duo:   { nom: 'Duo', cap: '2 produits', n: 2, svg: box(4, 4, 34, 22, W.p) + box(4, 31, 34, 22, W.p) },
  tar:   { nom: 'Tarifs', cap: '24 lignes', n: 24, svg: box(4, 4, 20, 2.6, W.d) + Array.from({ length: 11 }, (_, i) => box(4, 10 + i * 4.2, 24, 1.3, W.l) + box(31, 10 + i * 4.2, 7, 1.3, W.l)).join('') },
  cond:  { nom: 'Conditions', cap: 'textes', svg: box(4, 4, 20, 2.6, W.d) + box(4, 10, 34, 12, W.f) + box(4, 25, 34, 12, W.f) + box(4, 40, 34, 12, '#FBEBD3') },
  bon:   { nom: 'Bon de commande', cap: '24 lignes', n: 24, svg: box(4, 4, 20, 2.6, W.d) + Array.from({ length: 10 }, (_, i) => box(4, 10 + i * 4.4, 22, 1.3, W.l) + `<rect x="31" y="${9 + i * 4.4}" width="7" height="3.2" rx=".8" fill="none" stroke="${W.l}" stroke-width=".6"/>`).join('') },
  dos:   { nom: '4e de couverture', cap: 'contacts', svg: box(0, 0, 42, 59, W.p) + box(4, 36, 34, 18, '#fff') + lignes(7, 40, 3, 26) },
};
const ORDRE_GAB = ['couv', 'edito', 'somm', 'g6', 'g9', 'ved', 'duo', 'tar', 'cond', 'bon', 'dos'];
const gab = (k, cls) => `<span class="gab${cls ? ' ' + cls : ''}" title="${GAB[k].nom}"><svg viewBox="0 0 42 59" aria-hidden="true">${GAB[k].svg}</svg></span>`;

// Les catalogues en place : combien de pages de chaque gabarit.
const MODELES = [
  { id: 'resto', nom: 'Restaurants et hôtels', note: 'A4, imprimé et PDF · utilisé en septembre', c: { couv: 1, edito: 1, g6: 2, ved: 1, tar: 1, cond: 1, dos: 1 } },
  { id: 'fetes', nom: 'Fêtes de fin d\'année', note: 'A4, imprimé · utilisé en novembre', c: { couv: 1, edito: 1, somm: 1, g6: 3, ved: 3, duo: 1, bon: 1, dos: 1 } },
  { id: 'traiteur', nom: 'Traiteur entreprises', note: 'A4, PDF · utilisé en juin', c: { couv: 1, g6: 2, duo: 1, tar: 1, dos: 1 } },
  { id: 'flyer', nom: 'Flyer boutique', note: 'A5 recto verso · utilisé en octobre', c: { couv: 1, g9: 1 } },
];
const total = m => Object.values(m.c).reduce((a, b) => a + b, 0);

// ---- L'habillage : l'en-tête et le menu de l'espace client (comme tr_head) ----------------------------------------
const MENU_T = { accueil: 'Accueil', 'mes-agents': 'Mes agents', taches: 'Tâches', validations: 'Validations', automatisations: 'Automatisations' };
const MENU_A = ['Mise en route', 'Entreprise', 'Marque', 'Médiathèque', 'Magasins', 'Agents', 'Connaissances', 'Connexions', 'Équipe', 'Consommation', 'Recharger', 'Abonnement', 'Confidentialité'];
function habiller(actif) {
  const t = Object.entries(MENU_T).map(([k, l]) => `<a href="#"${k === actif ? ' aria-current="page"' : ''}>${l}${k === 'validations' ? ' <b class="nb">2</b>' : ''}</a>`).join('');
  const a = MENU_A.map(l => `<a href="#"${l === actif ? ' aria-current="page"' : ''}>${l}</a>`).join('');
  return `<header class="haut"><a class="marque" href="?"><img src="${DS}obrazy/logo/troop-logo-clair.svg" alt="Trooper" width="101" height="36"></a>
    <div class="qui"><span class="firma">Fournil Mercier</span><span class="moi">Sophie Mercier · Administrateur</span>
    <span class="langues"><a href="#" aria-current="true">FR</a><a href="#">PL</a><a href="#">EN</a><a href="#">NL</a></span>
    <button class="lien" type="button">Se déconnecter</button></div></header>
    <nav class="menu" aria-label="Menu principal"><div class="groupe"><span class="gtitre">Travail</span>${t}</div><div class="groupe"><span class="gtitre">Administration</span>${a}</div></nav>`;
}

// Les blocs communs de l'assistant
const tete = (titre, intro) => `<p class="fil"><a href="#">Mes agents</a> › Commercial</p>
  <div class="ac-tete"><img class="illu" src="${ILLU}" alt="" width="104">
    <div><div class="titre-ligne"><h1>${titre}</h1><span class="tag ok">Actif</span></div><p class="intro">${intro}</p></div></div>`;
const ONGLETS = [['accueil', 'Accueil'], ['catalogues', 'Catalogues'], ['devis', 'Devis'], ['reponses', 'Réponses'], ['prospects', 'Prospects'], ['historique', 'Historique']];
const onglets = ici => `<nav class="ac-onglets" aria-label="Assistant commercial">${ONGLETS.map(([k, l]) => `<a href="#"${k === ici ? ' aria-current="page"' : ''}>${l}</a>`).join('')}</nav>`;
const troop = (html, moi) => `<div class="dit${moi ? ' moi' : ''}">${moi ? '' : `<span class="av" style="background-image:url('${ILLU}')" aria-hidden="true"></span>`}<div class="bulle">${html}</div></div>`;
const NOMS_ETAPES = ['Modèle', 'Produits', 'Pages', 'Questions', 'Aperçu'];
const etapes = n => `<div class="etapes"><div class="en-tete"><span>Nouveau catalogue · Étape ${n} sur 5</span><span>Restaurants et hôtels, hiver 2027</span></div>
  <div class="barre" aria-hidden="true"><span style="width:${n * 20}%"></span></div>
  <ol>${NOMS_ETAPES.map((l, i) => `<li class="${i + 1 < n ? 'fait' : i + 1 === n ? 'ici' : ''}"><span>${i + 1}</span>${l}</li>`).join('')}</ol></div>`;
const ICO = {
  cat: '<path d="M4 4h7v16H4zM13 4h7v16h-7z"/><path d="M6.5 8h2M15.5 8h2M6.5 11h2M15.5 11h2"/>',
  devis: '<path d="M6 3h9l4 4v14H6z"/><path d="M15 3v4h4M9 12h7M9 16h5"/>',
  rep: '<path d="M4 5h16v11H9l-4 4v-4H4z"/>',
  qual: '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5M8.5 11l1.8 1.8 3.2-3.6"/>',
  sms: '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17h2"/>',
  crm: '<circle cx="9" cy="9" r="3.2"/><path d="M3.5 19c.8-3.2 3-5 5.5-5s4.7 1.8 5.5 5M16 8h5M16 12h5"/>',
};
const ico = k => `<span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">${ICO[k]}</svg></span>`;

// ---- Les pages du catalogue (aperçu) -------------------------------------------------------------------------------
const pied = (n, t) => `<div class="pied-pg"><span>Fournil Mercier · ${t}</span><span>${n}</span></div>`;
const PAGES = {
  couv: () => `<div class="pg couv"><div class="in"><span class="kick">Catalogue professionnel</span><h4>Restaurants et hôtels</h4><p>Hiver 2027 · pains, viennoiseries et pâtisseries livrés chaque matin</p>
    <div class="ph-pg">${photo('fougasse')}</div><div class="logo-cl"><i>FM</i><span class="se">Fournil Mercier</span></div></div></div>`,
  edito: n => `<div class="pg edito"><div class="in"><span class="kick">Le mot du fournil</span><h4>Du four à votre salle, avant 10 h</h4><div class="ph-pg">${photo('campagne')}</div>
    <p>Chaque nuit, nos boulangers façonnent à la main des pains au levain longuement fermentés. Pour vos services du midi, nous livrons avant 10 h, les lundis, mercredis et vendredis.</p>
    <p>Cet hiver, une nouveauté : la fougasse aux olives, pensée pour vos planches et vos apéritifs.</p><div class="sign">Sophie Mercier</div>${pied(n, 'Hiver 2027')}</div></div>`,
  g6: (n, titre, ids) => `<div class="pg grille"><div class="in"><span class="kick">${titre[0]}</span><h4>${titre[1]}</h4><div class="g6">${ids.map(id => `<div><div class="ph-pg">${photo(id)}</div><b>${P[id].nom}</b><span>${prixFr(P[id].prix, 1)}</span></div>`).join('')}</div>${pied(n, 'Hiver 2027')}</div></div>`,
  ved: (n, attend) => `<div class="pg ved"><div class="in"><div class="ph-pg">${photo('fougasse')}</div><span class="ruban">Nouveau</span><span class="kick">À la carte cet hiver</span><h4>Fougasse aux olives</h4>
    <p>Pâte à l'huile d'olive, olives noires de Nyons, cuite sur sole. Se coupe en 12 parts pour vos planches.</p><div class="prix-v">2,90 € HT</div>${pied(n, 'Hiver 2027')}${attend ? '<span class="attend">Question en attente</span>' : ''}</div></div>`,
  tar: n => {
    const cats = ['Pains', 'Viennoiseries', 'Pâtisseries'];
    const rows = cats.map(c => `<tr class="cat"><td colspan="2">${c}</td></tr>` + CHOISIS.filter(id => P[id].cat === c).map(id => `<tr><td>${P[id].nom}</td><td class="r">${prixFr(P[id].prix)}</td></tr>`).join('')).join('');
    return `<div class="pg grille"><div class="in"><span class="kick">Tarifs professionnels</span><h4>Prix hors taxes</h4><table class="tar"><thead><tr><th>Produit</th><th class="r">Prix HT</th></tr></thead><tbody>${rows}</tbody></table>${pied(n, 'Tarifs valables du 01/01 au 31/03/2027')}</div></div>`;
  },
  cond: (n, attend) => `<div class="pg"><div class="in"><span class="kick">Simple et fiable</span><h4>Conditions et livraison</h4>
    <div class="bloc"><b>Livraison avant 10 h</b><p>Les lundis, mercredis et vendredis, dans un rayon de 25 km. Offerte dès 100 € HT par livraison.</p></div>
    <div class="bloc"><b>Commande la veille</b><p>Avant 14 h, par e-mail, par téléphone ou avec le bon de commande.</p></div>
    <div class="bloc mis"><b>Remise fidélité 3 %</b><p>Dès le troisième mois de livraisons régulières.</p></div>${pied(n, 'Hiver 2027')}${attend ? '<span class="attend">Question en attente</span>' : ''}</div></div>`,
  dos: n => `<div class="pg dos"><div class="in"><span class="kick">Votre contact</span><h4>Parlons de votre carte</h4><p>Dégustation offerte dans votre établissement, sur rendez-vous.</p>
    <div class="carte-v"><p><b>Sophie Mercier</b>, commerciale</p><p>06 00 00 00 00</p><p>commandes@fournil-exemple.fr</p><p>12 rue des Meuniers, 00000 Exempleville</p></div>${pied(n, 'fournil-exemple.fr')}</div></div>`,
};
const PLAN = [
  { k: 'couv', titre: 'Couverture', cont: 'Photo : <b>Fougasse aux olives</b>', etat: ['Prête', 'c-ok'], rendu: () => PAGES.couv() },
  { k: 'edito', titre: 'Édito', cont: 'Écrit par Troop d\'après vos <b>Arguments commerciaux</b>', etat: ['À relire', 'c-amb'], rendu: n => PAGES.edito(n) },
  { k: 'g6', titre: 'Grille de 6', cont: '<b>Nos pains</b> · 6 produits sur 6', etat: ['Prête', 'c-ok'], rendu: n => PAGES.g6(n, ['Au levain', 'Nos pains'], CHOISIS.slice(0, 6)) },
  { k: 'g6', titre: 'Grille de 6', cont: '<b>Viennoiseries et pâtisseries</b> · 6 sur 6', etat: ['Prête', 'c-ok'], rendu: n => PAGES.g6(n, ['Pur beurre', 'Viennoiseries et pâtisseries'], CHOISIS.slice(6, 12)) },
  { k: 'ved', titre: 'Produit vedette', cont: '<b>Fougasse aux olives</b>, la nouveauté', etat: ['Prête', 'c-ok'], rendu: (n, q) => PAGES.ved(n, q) },
  { k: 'tar', titre: 'Tarifs', cont: '<b>12 produits</b>, prix HT', etat: ['Prête', 'c-ok'], rendu: n => PAGES.tar(n) },
  { k: 'cond', titre: 'Conditions', cont: 'Livraison, commande, <b>remise fidélité</b>', etat: ['1 question', 'c-amb'], rendu: (n, q) => PAGES.cond(n, q) },
  { k: 'dos', titre: '4e de couverture', cont: '<b>Sophie Mercier</b>, coordonnées', etat: ['Prête', 'c-ok'], rendu: n => PAGES.dos(n) },
];

// ---- Les écrans ---------------------------------------------------------------------------------------------------
const E = {};

E.accueil = {
  titre: 'L\'assistant commercial : sa page d\'accueil', actif: 'mes-agents',
  html: () => tete('Assistant commercial', 'Catalogues, devis, réponses et relances, préparés avec vos tarifs et votre charte. Rien ne part sans votre accord.') + onglets('accueil') + `
  <section class="carte">
    <h2>Que voulez-vous préparer ?</h2>
    <div class="ac-demande"><textarea rows="2" placeholder="Par exemple : un catalogue pour les restaurants avec nos pains et la nouvelle fougasse"></textarea><button class="btn sombre" type="button">Demander</button></div>
    <div class="ac-actions">
      <a class="ac-action vedette" href="?e=cat-1-modele">${ico('cat')}<span><b>Créer un catalogue <span class="tag warn">Nouveau</span></b><small>D'après vos catalogues en place : vous choisissez les pages et les produits.</small></span></a>
      <a class="ac-action" href="?e=devis">${ico('devis')}<span><b>Préparer un devis</b><small>Calculé avec vos tarifs et vos règles de remise.</small></span></a>
      <a class="ac-action" href="#">${ico('rep')}<span><b>Répondre à un e-mail</b><small>Collez la demande reçue, la réponse est prête à relire.</small></span></a>
      <a class="ac-action" href="?e=prospects">${ico('qual')}<span><b>Qualifier un prospect</b><small>Selon vos propres critères, avec un plan de relance.</small></span></a>
      <a class="ac-action" href="#">${ico('sms')}<span><b>Relancer par SMS</b><small>Aux contacts qui l'ont accepté, après votre accord.</small></span></a>
      <a class="ac-action" href="#">${ico('crm')}<span><b>Mettre à jour le CRM</b><small>Fiches, étapes et prochaines actions.</small></span></a>
    </div>
  </section>
  <div class="kpis"><a class="kpi" href="#"><b>2</b><span>devis à valider</span></a><a class="kpi" href="#"><b>3</b><span>relances prévues jeudi</span></a><a class="kpi" href="#"><b>312</b><span>crédits restants jusqu'au 31/12</span></a></div>
  <div class="colonnes"><div>
    <section class="carte"><h2>En cours</h2><ul class="afaire">
      <li><div class="txt"><b>Catalogue Restaurants et hôtels, hiver 2027</b><small class="c-amb">Étape 4 sur 5 : une question de Troop vous attend</small></div><a class="btn" href="?e=cat-4-questions">Reprendre</a></li>
      <li><div class="txt"><b>Devis Brasserie Garnier, 3 livraisons par semaine</b><small class="c-amb">À valider avant envoi</small></div><a class="btn" href="?e=devis">Ouvrir</a></li>
      <li><div class="txt"><b>Hôtel Les Tilleuls, prospect qualifié 4 sur 4</b><small>Relance prévue jeudi 17 décembre</small></div><a class="btn" href="?e=prospects">Voir</a></li>
      <li><div class="txt"><b>Réponse à La Table de Léon</b><small class="c-ok">Envoyée hier, après validation</small></div><a class="btn" href="#">Voir</a></li>
    </ul></section>
  </div><aside>
    <section class="carte"><h2>Vos catalogues en place</h2><ul class="afaire">${MODELES.map(m => `<li><div class="txt"><b>${m.nom}</b><small>${total(m)} pages · ${m.note.split(' · ')[1]}</small></div></li>`).join('')}</ul>
      <p class="petit" style="margin-top:12px"><a href="?e=modeles">Gérer la matrice des catalogues</a></p></section>
    <section class="carte petit"><h2>Ses limites</h2><ul><li>N'accorde aucune remise hors des règles fournies.</li><li>N'envoie rien sans validation.</li><li>N'invente aucun prix : seuls vos tarifs en vigueur.</li></ul></section>
  </aside></div>`,
};

E['cat-1-modele'] = {
  titre: 'Catalogue, étape 1 sur 5 : partir d\'un catalogue en place (la matrice)', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(1) + `
  <section class="carte"><div class="fil-troop">
    ${troop('<p>Sur quel catalogue en place voulez-vous partir ? Je reprends ses <b>pages</b> et leur ordre ; vous choisirez ensuite les <b>produits</b>, puis je vous demanderai ce qui manque, page par page.</p>')}
  </div></section>
  <section class="carte">
    <div class="titre-ligne" style="justify-content:space-between"><h2 style="margin:0">Vos catalogues et leurs pages</h2><span class="doux petit">Nombre de pages de chaque type</span></div>
    <div class="matrice-wrap"><table class="matrice"><thead><tr><th>Catalogue</th>${ORDRE_GAB.map(k => `<th class="g">${gab(k)}${GAB[k].nom}</th>`).join('')}<th class="num">Pages</th></tr></thead><tbody>
      ${MODELES.map((m, i) => `<tr class="${i === 0 ? 'choisi' : ''}"><td><label class="nom coche"><input type="radio" name="m"${i === 0 ? ' checked' : ''}><span><b>${m.nom}</b><small>${m.note}</small></span></label></td>${ORDRE_GAB.map(k => `<td class="n${m.c[k] ? '' : ' zero'}">${m.c[k] || '·'}</td>`).join('')}<td class="num"><b>${total(m)}</b></td></tr>`).join('')}
      <tr><td colspan="${ORDRE_GAB.length + 2}"><label class="nom coche"><input type="radio" name="m"><span><b>Partir d'une page blanche</b><small>Vous choisissez chaque page parmi les types ci-dessus</small></span></label></td></tr>
    </tbody></table></div>
  </section>
  <section class="carte"><h2>Ce nouveau catalogue</h2><div class="champs-cat">
    <label>Nom <input type="text" value="Restaurants et hôtels, hiver 2027"></label>
    <label>Pour qui <select><option>Restaurants et hôtels</option><option>Boutiques</option><option>Entreprises</option></select></label>
    <label>Format <select><option>A4, PDF imprimable</option><option>A4, PDF écran</option><option>A5 recto verso</option></select></label>
    <label>Langue <select><option>Français</option><option>Polski</option><option>English</option><option>Nederlands</option></select></label>
  </div><p class="doux petit" style="margin-top:10px">Mise en page dans votre charte (Administration › Marque) : couleurs, logo et polices de Fournil Mercier.</p></section>
  <div class="actions"><a class="btn" href="?e=accueil">Annuler</a><a class="btn primaire" href="?e=cat-2-produits">Continuer : les produits</a></div>`,
};

E['cat-2-produits'] = {
  titre: 'Catalogue, étape 2 sur 5 : choisir les produits', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(2) + `
  <section class="carte"><div class="fil-troop">
    ${troop('<p>Le modèle « Restaurants et hôtels » a <b>2 grilles de 6 produits</b> et <b>1 produit vedette</b> : 12 produits remplissent les grilles. Vous en avez choisi 12.</p><p>La <b>galette des rois</b> est en vente du 2 au 31 janvier d\'après vos tarifs : pour un catalogue d\'hiver, je l\'ajoute ? J\'ajouterai alors une page « Duo ».</p><div class="choix-rapides"><button class="exemple" type="button">Oui, ajouter la galette</button><button class="exemple" type="button">Non, garder 12 produits</button></div>')}
  </div></section>
  <section class="carte">
    <div class="filtres-p"><input type="search" placeholder="Chercher un produit"><span class="seg"><a href="#" aria-current="true">Tous (15)</a><a href="#">Pains</a><a href="#">Viennoiseries</a><a href="#">Pâtisseries</a><a href="#">Saison</a></span><span class="doux petit">Source : Offres et tarifs en vigueur (11/2026)</span></div>
    <div class="produits">${PRODUITS.map(p => `<div class="prod${CHOISIS.includes(p.id) ? ' oui' : ''}" role="checkbox" aria-checked="${CHOISIS.includes(p.id)}"><span class="ph">${photo(p.id)}</span><span class="coche"></span>${p.mq ? `<span class="tag ${p.mq === 'Nouveau' ? 'warn' : ''} marque-p">${p.mq}</span>` : ''}<span class="t"><b>${p.nom}</b><span>${p.cat} · ${prixFr(p.prix, 1)}</span></span></div>`).join('')}</div>
    <div class="selection"><span class="txt"><b>12</b> produits choisis · 2 grilles pleines</span><span class="vign" aria-hidden="true">${CHOISIS.map(id => `<i>${photo(id)}</i>`).join('')}</span>
      <span class="actions"><a class="btn" href="?e=cat-1-modele">Retour</a><a class="btn primaire" href="?e=cat-3-pages">Continuer : les pages</a></span></div>
  </section>`,
};

E['cat-3-pages'] = {
  titre: 'Catalogue, étape 3 sur 5 : les pages et leur type', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(3) + `
  <div class="colonnes"><div>
  <section class="carte"><div class="fil-troop">
    ${troop('<p>Voici le plan tiré du modèle, rempli avec vos 12 produits : les <b>pains</b> en page 3, les <b>viennoiseries et pâtisseries</b> en page 4. Changez le type d\'une page, déplacez-la ou ajoutez-en une ; je redistribue les produits.</p>')}
  </div></section>
  <section class="carte"><h2>8 pages</h2><ul class="plan">
    ${PLAN.map((p, i) => `<li><span class="poignee" aria-hidden="true">⋮⋮</span><span class="no">${i + 1}</span>${gab(p.k)}<select aria-label="Type de la page ${i + 1}">${ORDRE_GAB.map(k => `<option${k === p.k ? ' selected' : ''}>${GAB[k].nom}${GAB[k].n ? ' (' + GAB[k].cap + ')' : ''}</option>`).join('')}</select><span class="cont">${p.cont}</span><span class="etat ${p.etat[1]}">${p.etat[0]}</span></li>`).join('')}
    <li class="ajout"><button class="btn" type="button">Ajouter une page</button></li>
  </ul></section>
  </div><aside>
    <section class="carte"><h2>Le contrôle</h2><ul class="verif">
      <li>12 produits placés, aucun oublié</li><li>Chaque grille est pleine (6 sur 6)</li><li>Prix : vos tarifs en vigueur</li><li class="amb">2 pages attendent une réponse</li></ul></section>
    <section class="carte petit"><h2>Types permis</h2><p class="doux">Les types de ce modèle d'abord ; les autres viennent de la matrice de vos catalogues.</p>
      <div style="display:flex;flex-wrap:wrap;gap:8px">${ORDRE_GAB.map(k => `<span title="${GAB[k].nom}" style="display:flex;flex-direction:column;align-items:center;gap:3px;width:56px;font-size:11px;text-align:center;color:var(--t-soft)">${gab(k)}${GAB[k].nom}</span>`).join('')}</div></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=cat-2-produits">Retour</a><a class="btn primaire" href="?e=cat-4-questions">Continuer : les questions de Troop</a></div>`,
};

E['cat-4-questions'] = {
  titre: 'Catalogue, étape 4 sur 5 : Troop demande ce qui manque, page par page', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(4) + `
  <div class="colonnes"><div>
  <section class="carte"><h2>Les questions de Troop <span class="doux petit" style="font-family:var(--t-font);font-weight:400">2 sur 3 répondues</span></h2><div class="fil-troop">
    ${troop('<p><b>Page 5, produit vedette.</b> Votre modèle met un seul produit en avant. Lequel ?</p><div class="choix-rapides"><button class="exemple" type="button"><b>Fougasse aux olives</b>, la nouveauté</button><button class="exemple" type="button">Pain de campagne 1 kg</button><button class="exemple" type="button">Croissant beurre</button></div>')}
    ${troop('Fougasse aux olives', true)}
    ${troop('<p><b>Page 6, tarifs.</b> Prix hors taxes, comme dans votre dernier catalogue Restaurants ?</p>')}
    ${troop('Oui, en HT, valables jusqu\'au 31 mars', true)}
    ${troop('<p><b>Page 7, conditions.</b> J\'affiche la <b>remise fidélité de 3 %</b> dès le troisième mois ? C\'est votre règle « fidélité » (Offres et tarifs en vigueur, page 2).</p><div class="choix-rapides"><button class="exemple" type="button">Oui, l\'afficher</button><button class="exemple" type="button">Non</button><button class="exemple" type="button">Seulement pour les hôtels</button></div>')}
  </div>
  <div class="repondre"><input type="text" placeholder="Répondre à Troop, ou lui demander une autre page"><button class="btn sombre" type="button">Envoyer</button></div></section>
  </div><aside>
    <section class="carte"><h2>La page en question</h2>${PLAN[6].rendu(7, true)}<p class="doux petit" style="margin-top:10px">Page 7 sur 8 · Conditions</p></section>
    <section class="carte petit"><h2>Déjà répondu</h2><ul class="verif"><li>Vedette : Fougasse aux olives</li><li>Prix HT, valables jusqu'au 31/03/2027</li></ul></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=cat-3-pages">Retour</a><a class="btn primaire" href="?e=cat-5-apercu">Voir l'aperçu</a></div>`,
};

E['cat-5-apercu'] = {
  titre: 'Catalogue, étape 5 sur 5 : l\'aperçu, puis le PDF', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(5) + `
  <div class="colonnes"><div>
  <section class="carte"><div class="titre-ligne" style="justify-content:space-between"><h2 style="margin:0">Restaurants et hôtels, hiver 2027</h2><span class="doux petit">Touchez une page pour la modifier</span></div>
    <div class="apercu" style="margin-top:14px">${PLAN.map((p, i) => `<figure>${p.rendu(i + 1)}<figcaption><b>${i + 1}. ${p.titre}</b><span class="${p.etat[1] === 'c-amb' && i === 1 ? 'c-amb' : 'c-ok'}">${i === 1 ? 'À relire' : 'Prête'}</span></figcaption></figure>`).join('')}</div>
  </section>
  </div><aside>
    <section class="carte"><h2>Résumé</h2><ul class="resume">
      <li><span>Modèle</span><b>Restaurants et hôtels</b></li><li><span>Pages</span><b>8, A4</b></li><li><span>Produits</span><b>12</b></li>
      <li><span>Prix</span><b>HT, jusqu'au 31/03/2027</b></li><li><span>Remise affichée</span><b>Fidélité 3 %</b></li><li><span>Charte</span><b>Fournil Mercier</b></li><li><span>Coût estimé</span><b>≈ 14 crédits</b></li></ul>
      <div class="pile"><a class="btn primaire" href="#">Créer le PDF</a><a class="btn" href="?e=cat-page">Modifier une page</a><a class="btn" href="#">Envoyer à des prospects</a></div>
      <p class="doux petit" style="margin-top:10px">L'envoi passe par Validations : rien ne part sans votre accord.</p></section>
    <section class="carte petit"><h2>Le contrôle</h2><ul class="verif"><li>Les 12 prix viennent de vos tarifs en vigueur</li><li>La remise suit votre règle fidélité</li><li>Logo et couleurs de votre charte</li><li class="amb">Page 2 : l'édito est écrit par Troop, à relire</li></ul></section>
  </aside></div>`,
};

E['cat-page'] = {
  titre: 'Catalogue : modifier une page avec Troop', actif: 'mes-agents',
  html: () => onglets('catalogues') + `
  <p class="fil"><a href="#">Catalogues</a> › Restaurants et hôtels, hiver 2027 › Page 5</p>
  <div class="vignettes">${PLAN.map((p, i) => `<a href="#"${i === 4 ? ' aria-current="page"' : ''}>${p.rendu(i + 1)}<small>${i + 1}</small></a>`).join('')}</div>
  <div class="edition"><div class="grande">${PAGES.ved(5)}</div>
  <div>
    <section class="carte"><h2>Page 5 sur 8 · Produit vedette</h2><div class="pile">
      <label>Type de page <select>${ORDRE_GAB.map(k => `<option${k === 'ved' ? ' selected' : ''}>${GAB[k].nom}</option>`).join('')}</select></label>
      <div><span style="font-size:13px;font-weight:500">Produit</span><div class="cases-prod" style="margin-top:4px"><span class="case"><i>${photo('fougasse')}</i><span>Fougasse aux olives</span></span></div></div>
      <label>Titre <input type="text" value="Fougasse aux olives"></label>
      <label>Texte <small>Écrit par Troop d'après la fiche produit ; modifiable.</small><textarea rows="3">Pâte à l'huile d'olive, olives noires de Nyons, cuite sur sole. Se coupe en 12 parts pour vos planches.</textarea></label>
      <label class="coche"><input type="checkbox" checked> Afficher le ruban « Nouveau »</label>
    </div></section>
    <section class="carte"><h2>Demander à Troop</h2><div class="choix-rapides"><button class="exemple" type="button">Plus court</button><button class="exemple" type="button">Plus chaleureux</button><button class="exemple" type="button">Ajouter les allergènes</button><button class="exemple" type="button">Autre photo (Médiathèque)</button></div>
      <div class="repondre"><input type="text" placeholder="Par exemple : propose une idée d'accord avec un fromage"><button class="btn sombre" type="button">Demander</button></div></section>
    <div class="actions"><a class="btn" href="?e=cat-5-apercu">Annuler</a><a class="btn primaire" href="?e=cat-5-apercu">Enregistrer la page</a></div>
  </div></div>`,
};

E.modeles = {
  titre: 'Administration : la matrice des catalogues en place', actif: 'Agents',
  html: () => `<p class="fil"><a href="#">Agents</a> › <a href="#">Commercial</a> › Modèles de catalogue</p>
  <h1>Modèles de catalogue</h1><p class="intro">Vos catalogues en place et leurs pages : l'assistant commercial part d'eux pour en créer un nouveau. Changez un nombre pour changer le modèle.</p>
  <section class="carte"><div class="matrice-wrap"><table class="matrice"><thead><tr><th>Catalogue</th>${ORDRE_GAB.map(k => `<th class="g">${gab(k)}${GAB[k].nom}</th>`).join('')}<th class="num">Pages</th></tr></thead><tbody>
    ${MODELES.map(m => `<tr><td><span class="nom"><span><b>${m.nom}</b><small>${m.note}</small></span></span></td>${ORDRE_GAB.map(k => `<td class="n${m.c[k] ? '' : ' zero'}">${m.c[k] || '·'}</td>`).join('')}<td class="num"><b>${total(m)}</b></td></tr>`).join('')}
    <tr><td><span class="nom"><span><b>Traiteur 2025.pdf</b><small class="c-amb">6 pages reconnues par Troop, à vérifier</small></span></span></td>${ORDRE_GAB.map(k => { const c = { couv: 1, g6: 1, g9: 1, duo: 1, tar: 1, dos: 1 }[k]; return `<td class="n${c ? '' : ' zero'}">${c || '·'}</td>`; }).join('')}<td class="num"><b>6</b></td></tr>
    </tbody><tfoot><tr><td colspan="${ORDRE_GAB.length + 2}">Capacité : ${ORDRE_GAB.filter(k => GAB[k].n).map(k => `${GAB[k].nom}, ${GAB[k].cap}`).join(' · ')}</td></tr></tfoot></table></div>
    <div class="actions" style="margin-top:12px"><button class="btn" type="button">Vérifier Traiteur 2025</button><button class="btn" type="button">Ajouter un type de page</button></div></section>
  <div class="colonnes"><section class="carte"><h2>Ajouter un catalogue en place</h2><p class="doux">Déposez un ancien catalogue (PDF). Troop reconnaît ses pages, propose sa ligne dans la matrice et retrouve ses produits dans vos tarifs. Vous vérifiez avant qu'il serve de modèle.</p>
    <div class="depot-pdf">Déposez le PDF ici, ou <a href="#">choisissez un fichier</a><small>PDF, 40 pages et 50 Mo au plus</small></div><div class="actions" style="margin-top:12px"><button class="btn primaire" type="button">Analyser le catalogue</button></div></section>
  <aside><section class="carte petit"><h2>D'où viennent les produits</h2><p>De vos <b>Offres et tarifs en vigueur</b> (Connaissances) et des photos de la Médiathèque. Un produit sans prix n'entre dans aucun catalogue.</p></section></aside></div>`,
};

E.devis = {
  titre: 'Devis : préparé depuis un e-mail, contrôlé, à valider', actif: 'mes-agents',
  html: () => onglets('devis') + `<h2>Devis Brasserie Garnier, 3 livraisons par semaine</h2>
  <div class="colonnes"><div>
    <section class="carte"><div class="fil-troop">${troop('<p>J\'ai lu l\'e-mail de M. Garnier : <b>20 pains de campagne</b> et <b>40 baguettes</b> par livraison, les lundis, mercredis et vendredis. Voici le devis avec vos tarifs ; la livraison est offerte (plus de 100 € HT).</p>')}</div></section>
    <section class="carte"><div class="matrice-wrap"><table class="devis"><thead><tr><th>Produit</th><th class="num">Qté</th><th class="num">Prix HT</th><th class="num">Total HT</th></tr></thead><tbody>
      <tr><td>Pain de campagne 1 kg</td><td class="num"><input type="number" value="20"></td><td class="num">3,90 €</td><td class="num">78,00 €</td></tr>
      <tr><td>Baguette tradition</td><td class="num"><input type="number" value="40"></td><td class="num">1,05 €</td><td class="num">42,00 €</td></tr>
      <tr><td>Livraison avant 10 h</td><td class="num">1</td><td class="num">offerte</td><td class="num">0,00 €</td></tr></tbody>
      <tfoot><tr><td colspan="3">Par livraison</td><td class="num">120,00 €</td></tr><tr><td colspan="3">Par mois (13 livraisons)</td><td class="num">1 560,00 €</td></tr></tfoot></table></div>
      <label class="coche" style="margin-top:12px"><input type="checkbox" checked> Joindre le catalogue « Restaurants et hôtels, hiver 2027 » (PDF, 8 pages)</label></section>
  </div><aside>
    <section class="carte"><h2>Le contrôle</h2><ul class="verif"><li>Prix conformes à vos tarifs en vigueur</li><li>Livraison offerte : 120 € dépasse 100 € HT</li><li>Remise fidélité 3 % annoncée dès le 3e mois, sans remise immédiate</li><li class="amb">Il demande 6 h ; votre tournée part à 7 h : à confirmer</li></ul></section>
    <div class="pile"><a class="btn primaire" href="#">Envoyer pour validation</a><a class="btn" href="#">Voir l'e-mail de réponse</a></div>
  </aside></div>`,
};

E.prospects = {
  titre: 'Prospects : le suivi et les relances proposées', actif: 'mes-agents',
  html: () => onglets('prospects') + `
  <section class="carte"><div class="fil-troop">${troop('<p>Jeudi, <b>3 relances</b> sont prêtes : l\'Hôtel Les Tilleuls (dégustation avant la fin de son contrat), Le Bistrot du Port et Café Lumière (le nouveau catalogue). Elles partiront après votre accord.</p><div class="choix-rapides"><button class="exemple" type="button">Voir les 3 relances</button><button class="exemple" type="button">Joindre le catalogue hiver</button></div>')}</div></section>
  <div class="colonnes-p">
    <div class="colonne-p"><h3>À qualifier <small>3</small></h3>${[['Le Bistrot du Port', 'Reçu par le formulaire du site', 'Qualifier : 2 critères connus sur 4'], ['Café Lumière', 'Salon pro, 9 décembre', 'Qualifier avant jeudi'], ['Résidence Les Ormes', 'Appel entrant', 'Volume à demander']].map(f => `<div class="fiche-p"><b>${f[0]}</b><small>${f[1]}</small><div class="proch c-amb">${f[2]}</div></div>`).join('')}</div>
    <div class="colonne-p"><h3>Qualifié <small>2</small></h3>${[['Hôtel Les Tilleuls', '4 critères sur 4 · 60 petits-déjeuners par jour', 'Relance jeudi 17/12'], ['La Table de Léon', '3 sur 4 · décision à deux', 'Réponse envoyée hier']].map(f => `<div class="fiche-p"><b>${f[0]}</b><small>${f[1]}</small><div class="proch">${f[2]}</div></div>`).join('')}</div>
    <div class="colonne-p"><h3>Devis <small>2</small></h3>${[['Brasserie Garnier', '1 560 € HT par mois', 'À valider'], ['Le Comptoir', '640 € HT par mois', 'Envoyé le 8/12']].map(f => `<div class="fiche-p"><b>${f[0]}</b><small>${f[1]}</small><div class="proch ${f[2] === 'À valider' ? 'c-amb' : ''}">${f[2]}</div></div>`).join('')}</div>
    <div class="colonne-p"><h3>Gagné <small>1</small></h3><div class="fiche-p"><b>Auberge du Moulin</b><small>890 € HT par mois</small><div class="proch c-ok">Premières livraisons le 4/01</div></div></div>
  </div>`,
};

// ---- Aiguillage ---------------------------------------------------------------------------------------------------
const e = new URLSearchParams(location.search).get('e');
const corps = document.getElementById('corps');
if (!e || !E[e]) {
  document.title = 'Maquette · Assistant commercial · Trooper';
  corps.innerHTML = `<div class="ix"><h1>Assistant commercial, maquette</h1><p class="intro">L'agent Commercial de Trooper devient un assistant complet ; il crée des catalogues d'après la matrice de vos catalogues en place et les produits choisis. Données fictives.</p>
    <ol class="ix-liste">${Object.entries(E).map(([k, v]) => `<li><a href="?e=${k}">${k}</a> <small>${v.titre}</small></li>`).join('')}</ol></div>`;
} else {
  document.title = E[e].titre + ' · Maquette Trooper';
  corps.innerHTML = habiller(E[e].actif) + '<main id="contenu"><div class="bandeau demo"><b>Maquette</b> : données fictives, rien n\'est envoyé.</div>' + E[e].html() + '</main>';
}
})();
