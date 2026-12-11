// Maquette « Assistant commercial » de Trooper : ?e=<écran>, sans paramètre la liste des écrans.
// Données d'exemple : une boulangerie de gros fictive (Fournil Mercier), ses produits, ses tarifs et ses catalogues en
// place. Aucune personne réelle, aucune marque réelle. Aucun tiret cadratin dans les textes d'écran.
(function () {
'use strict';

const DS = '../../webshops/trooper-agents/design-system/';
const ILLU = DS + 'obrazy/postes/commercial-fr.svg';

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
  couronne: '<circle cx="60" cy="48" r="30" fill="#D49A55"/><circle cx="60" cy="48" r="12" fill="#ECE4DB"/><g fill="#F7EBD3"><circle cx="40" cy="36" r="2"/><circle cx="52" cy="24" r="2"/><circle cx="72" cy="26" r="2"/><circle cx="84" cy="42" r="2"/><circle cx="80" cy="62" r="2"/><circle cx="62" cy="74" r="2"/><circle cx="42" cy="66" r="2"/><circle cx="34" cy="50" r="2"/></g><g fill="#C0392B"><circle cx="46" cy="30" r="2.2"/><circle cx="78" cy="34" r="2.2"/><circle cx="72" cy="70" r="2.2"/><circle cx="36" cy="58" r="2.2"/></g>',
  galpom: '<circle cx="60" cy="48" r="32" fill="#D9A15B"/><g stroke="#B5793A" stroke-width="3" fill="none"><path d="M38 30h44M32 42h56M32 54h56M38 66h44"/></g><g stroke="#F0C36D" stroke-width="2"><path d="M46 22v52M60 18v60M74 22v52"/></g>',
};
// Le dessin de la gamme Épiphanie (la couronne), comme les dessins de saison du module : un trait, une couleur.
const DESSIN_GAMME = c => `<svg viewBox="0 0 120 90" aria-hidden="true"><g fill="none" stroke="${c}" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"><path d="M30 62l-6-30 20 14 16-24 16 24 20-14-6 30z"/><path d="M30 70h60"/><circle cx="24" cy="30" r="3"/><circle cx="60" cy="20" r="3"/><circle cx="96" cy="30" r="3"/></g></svg>`;

// ---- Les produits : le webshop de la marque (le module les relit en direct dans l'ERP ; ici, fictifs) -------------------
const PRODUITS = [
  // id, nom, catégorie, gamme, prix (centimes, webshop), marque, sans photo
  ['baguette', 'Baguette tradition', 'Pains', '', 120, 'Meilleure vente'],
  ['campagne', 'Pain de campagne 1 kg', 'Pains', '', 450, ''],
  ['mie', 'Pain de mie 500 g', 'Pains', '', 300, ''],
  ['cereales', 'Pain aux céréales 800 g', 'Pains', '', 390, ''],
  ['seigle', 'Pain de seigle 800 g', 'Pains', '', 410, ''],
  ['fougasse', 'Fougasse aux olives', 'Pains', '', 330, 'Nouveau'],
  ['croissant', 'Croissant beurre', 'Viennoiseries', '', 110, 'Meilleure vente'],
  ['pac', 'Pain au chocolat', 'Viennoiseries', '', 120, ''],
  ['brioche', 'Brioche tressée', 'Viennoiseries', '', 480, ''],
  ['chausson', 'Chausson aux pommes', 'Viennoiseries', '', 140, ''],
  ['tarte', 'Tarte aux pommes, 6 parts', 'Pâtisseries', '', 1650, ''],
  ['eclair', 'Éclair au chocolat', 'Pâtisseries', '', 270, ''],
  ['cookie', 'Cookie noisette', 'Pâtisseries', '', 150, '', true],
  ['galette', 'Galette frangipane, 6 parts', 'Galettes', 'Épiphanie', 1950, ''],
  ['galpom', 'Galette pommes, 6 parts', 'Galettes', 'Épiphanie', 1790, ''],
  ['couronne', 'Couronne briochée', 'Galettes', 'Épiphanie', 1350, ''],
  ['buche', 'Bûche de Noël, 6 parts', 'Bûches', 'Noël', 2600, 'Jusqu\'au 31/12'],
].map(([id, nom, cat, gamme, c, mq, sansPhoto]) => ({ id, nom, cat, gamme, c, mq, sansPhoto: !!sansPhoto }));
const P = Object.fromEntries(PRODUITS.map(p => [p.id, p]));
const CHOISIS = ['baguette', 'campagne', 'mie', 'cereales', 'seigle', 'fougasse', 'croissant', 'pac', 'brioche', 'chausson', 'tarte', 'eclair', 'cookie', 'galette', 'galpom', 'couronne'];
const photo = (id, gris) => '<svg viewBox="0 0 120 90" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><rect width="120" height="90" fill="#ECE4DB"/>' + (gris ? '<g opacity=".35">' + (DESSINS[id] || '') + '</g>' : (DESSINS[id] || '')) + '</svg>';
const eur = c => (c / 100).toFixed(2).replace('.', ',') + ' €';
// Un QR dessiné (un motif fixe : la maquette ne pointe nulle part).
const QR = (() => { let s = ''; let x = 7; for (let i = 0; i < 21; i++) for (let j = 0; j < 21; j++) { x = (x * 1103515245 + 12345) & 0x7fffffff; const coin = (a, b) => a < 7 && b < 7; if (coin(i, j) || coin(20 - i, j) || coin(i, 20 - j)) continue; if (x % 3 === 0) s += `<rect x="${i}" y="${j}" width="1" height="1"/>`; }
  const oeil = (a, b) => `<rect x="${a}" y="${b}" width="7" height="7" fill="none" stroke="#23302A" stroke-width="1" transform="translate(.5 .5) scale(.857)" /><rect x="${a + 2}" y="${b + 2}" width="3" height="3"/>`;
  return `<svg viewBox="-1 -1 23 23" aria-hidden="true"><rect x="-1" y="-1" width="23" height="23" fill="#fff"/><g fill="#23302A">${s}<rect x="0" y="0" width="7" height="7" fill="none" stroke="#23302A"/><rect x="2" y="2" width="3" height="3"/><rect x="14" y="0" width="7" height="7" fill="none" stroke="#23302A"/><rect x="16" y="2" width="3" height="3"/><rect x="0" y="14" width="7" height="7" fill="none" stroke="#23302A"/><rect x="2" y="16" width="3" height="3"/></g></svg>`; })();

// ---- Le module « Imprimés et catalogues » : ses supports, ses mises en page, ses gabarits (mêmes mots que l'écran) ------
const SUPPORTS = [
  { k: 'catalogue', nom: 'Catalogue', fmt: 'A5 ou A4', pages: '8 à 16 pages, par 2', prod: 'une page ou plus par catégorie', note: 'les 4 pages de la marque + les pages intérieures' },
  { k: 'leaflet', nom: 'Leaflet A5', fmt: 'A5 recto verso', pages: '2 faces', prod: '6 produits au plus', note: 'huit modèles (Papier, Fêtes, Épuré…)' },
  { k: 'depliant', nom: 'Dépliant A4', fmt: 'A4 plié en 3', pages: '6 volets', prod: '9 produits au plus', note: 'les mêmes huit modèles' },
  { k: 'bon', nom: 'Bon de commande', fmt: 'A4', pages: '1 feuille, 2 si besoin', prod: 'tout le catalogue', note: 'conditions de la boutique, avec ou sans description' },
];
const MEP = [ // les mises en page d'une catégorie (LAYOUT_LABELS du module), avec leur place
  { k: 'vedette', nom: '1 vedette + 4', cap: 5 }, { k: 'grille', nom: 'Grille 2 × 3', cap: 6 }, { k: 'liste', nom: 'Liste avec prix', cap: 12 },
  { k: 'mosaique', nom: 'Grandes vignettes 2 × 2', cap: 4 }, { k: 'une_image', nom: '1 image', cap: 1 }, { k: 'deux_images', nom: '2 images', cap: 2 },
  { k: 'pleine', nom: 'Pleine page', cap: 1 }, { k: 'presentation', nom: 'Présentation seule', cap: 0 }, { k: 'presentation_liste', nom: 'Présentation + liste', cap: 8 },
];
const MEPN = Object.fromEntries(MEP.map(m => [m.k, m]));
const GABARITS = [['A', 'Classique', 'fond papier, titre centré'], ['B', 'Bandeau', 'bandeau de couleur, titre à gauche'], ['C', 'Épuré', 'fond blanc, titre à gauche']];
const ENTETES = [['titre', 'Titre + pictogramme'], ['bandeau', 'Bandeau illustré'], ['grande', 'Grande illustration']];
// Le petit plan de chaque mise en page (comme les icônes de l'assistant du module).
const W = { l: '#CDD0E3', f: '#E1E3F0', d: '#4A4F86', p: '#ECE4DB' };
const box = (x, y, w, h, c) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="1.4" fill="${c}"/>`;
const lignes = (x, y, n, w, pas) => Array.from({ length: n }, (_, i) => box(x, y + i * (pas || 3.4), i === n - 1 ? w * .6 : w, 1.4, W.l)).join('');
const PLANS = {
  couv: box(0, 0, 42, 59, W.d) + box(0, 16, 42, 26, W.p) + box(4, 5, 24, 3, '#AEB3DA') + box(4, 50, 12, 3, '#AEB3DA'),
  marque: box(4, 4, 34, 16, W.p) + lignes(4, 25, 7, 34),
  dos: box(4, 6, 16, 16, W.d) + lignes(23, 8, 3, 15) + box(0, 44, 42, 15, W.f),
  vedette: box(4, 4, 18, 2.6, W.d) + box(4, 9, 34, 20, W.p) + [0, 1].map(r => box(4 + r * 18, 32, 16, 10, W.p) + box(4 + r * 18, 45, 16, 10, W.p)).join(''),
  grille: box(4, 4, 18, 2.6, W.d) + [0, 1, 2].map(r => box(4, 10 + r * 16, 16, 11, W.p) + box(22, 10 + r * 16, 16, 11, W.p)).join(''),
  liste: box(4, 4, 20, 2.6, W.d) + Array.from({ length: 11 }, (_, i) => box(4, 10 + i * 4.2, 24, 1.3, W.l) + box(31, 10 + i * 4.2, 7, 1.3, W.l)).join(''),
  mosaique: box(4, 4, 18, 2.6, W.d) + [0, 1].map(r => box(4, 10 + r * 23, 16, 19, W.p) + box(22, 10 + r * 23, 16, 19, W.p)).join(''),
  une_image: box(4, 4, 18, 2.6, W.d) + box(4, 10, 34, 34, W.p) + lignes(4, 48, 2, 30),
  deux_images: box(4, 4, 18, 2.6, W.d) + box(4, 10, 34, 20, W.p) + box(4, 33, 34, 20, W.p),
  pleine: box(0, 0, 42, 40, W.p) + box(4, 44, 26, 3, W.d) + lignes(4, 50, 2, 30),
  presentation: box(0, 0, 42, 59, '#D7C29A') + `<path d="M13 30l-2-10 7 5 3-8 3 8 7-5-2 10z" fill="#fff"/>` + box(8, 40, 26, 3, '#fff'),
  presentation_liste: box(0, 0, 42, 26, '#D7C29A') + lignes(4, 30, 7, 34, 3.6),
  libre: box(0, 0, 42, 59, W.p),
};
const plan = (k, cls) => `<span class="gab${cls ? ' ' + cls : ''}"><svg viewBox="0 0 42 59" aria-hidden="true">${PLANS[k]}</svg></span>`;

// Les catalogues en place, lus dans le module (mar_catalogue) : leur support, leur format, leurs pages, leurs mises en page.
const EN_PLACE = [
  { nom: 'Fêtes de fin d\'année 2026', sup: 'Catalogue', fmt: 'A5', pages: 16, mep: { vedette: 2, grille: 5, liste: 1, pleine: 2, presentation: 2 }, etat: ['Imprimé', 'c-ok'], src: 'Gamme Noël' },
  { nom: 'Restaurants et hôtels, été 2026', sup: 'Catalogue', fmt: 'A4', pages: 10, mep: { grille: 3, liste: 2, pleine: 1 }, etat: ['Imprimé', 'c-ok'], src: 'Au choix' },
  { nom: 'Traiteur entreprises', sup: 'Dépliant A4', fmt: 'A4', pages: 6, mep: { grille: 1 }, etat: ['PDF prêt', 'c-ok'], src: 'Campagne Bureaux' },
  { nom: 'Saint-Valentin', sup: 'Leaflet A5', fmt: 'A5', pages: 2, mep: { grille: 1 }, etat: ['Brouillon', 'c-amb'], src: 'Campagne' },
];
const COLS_MEP = ['vedette', 'grille', 'liste', 'mosaique', 'une_image', 'deux_images', 'pleine', 'presentation'];

// La charte : celle de la page Marque de l'espace (couleurs, polices, logos, ton) et la Charte des catalogues (4 pages).
const CHARTE = {
  couleurs: [['Vert forêt', '#2F4A3A', 'principale : couvertures, titres'], ['Ocre', '#C8873A', 'accent : prix, rubans'], ['Encre', '#23302A', 'textes'], ['Crème', '#F4EDE1', 'fonds, papier'], ['Abricot', '#E7C58E', 'filets']],
  typos: [['Georgia', 'titres'], ['Work Sans', 'textes, prix'], ['Playwrite', 'catégories manuscrites']],
  ton: 'Chaleureux et artisanal ; on parle du levain, des farines et des boulangers.',
  eviter: '« industriel », « pas cher », « promo de folie »',
  version: 'version 7, publiée le 2 décembre',
};

// ---- L'habillage : l'en-tête et le menu de l'espace client (comme tr_head) ----------------------------------------
const MENU_T = { accueil: 'Accueil', 'mes-agents': 'Mes agents', taches: 'Tâches', validations: 'Validations', automatisations: 'Automatisations' };
const MENU_A = ['Mise en route', 'Entreprise', 'Marque', 'Médiathèque', 'Magasins', 'Agents', 'Connaissances', 'Connexions', 'Équipe', 'Consommation', 'Recharger', 'Abonnement', 'Confidentialité'];
function habiller(actif, qui) {
  qui = qui || ['Fournil Mercier', 'Sophie Mercier · Administrateur'];
  const t = Object.entries(MENU_T).map(([k, l]) => `<a href="#"${k === actif ? ' aria-current="page"' : ''}>${l}${k === 'validations' ? ' <b class="nb">2</b>' : ''}</a>`).join('');
  const a = MENU_A.map(l => `<a href="#"${l === actif ? ' aria-current="page"' : ''}>${l}</a>`).join('');
  return `<header class="haut"><a class="marque" href="?"><img src="${DS}obrazy/logo/troop-logo-clair.svg" alt="Trooper" width="101" height="36"></a>
    <div class="qui"><span class="firma">${qui[0]}</span><span class="moi">${qui[1]}</span>
    <span class="langues"><a href="#" aria-current="true">FR</a><a href="#">PL</a><a href="#">EN</a><a href="#">NL</a></span>
    <button class="lien" type="button">Se déconnecter</button></div></header>
    <nav class="menu" aria-label="Menu principal"><div class="groupe"><span class="gtitre">Travail</span>${t}</div><div class="groupe"><span class="gtitre">Administration</span>${a}</div></nav>`;
}
const FRANCHISE = ['Fournil Mercier Wavre', 'Julie Lambert · Propriétaire'];

// Les blocs communs de l'assistant
const tete = (titre, intro) => `<p class="fil"><a href="#">Mes agents</a> › Commercial</p>
  <div class="ac-tete"><img class="illu" src="${ILLU}" alt="" width="104">
    <div><div class="titre-ligne"><h1>${titre}</h1><span class="tag ok">Actif</span></div><p class="intro">${intro}</p></div></div>`;
const ONGLETS = [['accueil', 'Accueil'], ['catalogues', 'Imprimés et catalogues'], ['devis', 'Devis'], ['reponses', 'Réponses'], ['prospects', 'Prospects'], ['historique', 'Historique']];
const onglets = ici => `<nav class="ac-onglets" aria-label="Assistant commercial">${ONGLETS.map(([k, l]) => `<a href="#"${k === ici ? ' aria-current="page"' : ''}>${l}</a>`).join('')}</nav>`;
const troop = (html, moi) => `<div class="dit${moi ? ' moi' : ''}">${moi ? '' : `<span class="av" style="background-image:url('${ILLU}')" aria-hidden="true"></span>`}<div class="bulle">${html}</div></div>`;
// Les étapes : celles de l'assistant du module (Catalogue, Produits, Gamme par gamme, Validation, Feuilleter et imprimer),
// avec, en plus, les questions de Troop avant la validation.
const NOMS_ETAPES = ['Catalogue', 'Produits', 'Présentation', 'Questions de Troop', 'Validation', 'Feuilleter, imprimer'];
const etapes = n => `<div class="etapes"><div class="en-tete"><span>Nouveau catalogue · Étape ${n} sur 6</span><span>Restaurants et hôtels, hiver 2027</span></div>
  <div class="barre" aria-hidden="true"><span style="width:${Math.round(n / 6 * 100)}%"></span></div>
  <ol class="six">${NOMS_ETAPES.map((l, i) => `<li class="${i + 1 < n ? 'fait' : i + 1 === n ? 'ici' : ''}"><span>${i + 1}</span>${l}</li>`).join('')}</ol></div>`;
const ICO = {
  cat: '<path d="M4 4h7v16H4zM13 4h7v16h-7z"/><path d="M6.5 8h2M15.5 8h2M6.5 11h2M15.5 11h2"/>',
  devis: '<path d="M6 3h9l4 4v14H6z"/><path d="M15 3v4h4M9 12h7M9 16h5"/>',
  rep: '<path d="M4 5h16v11H9l-4 4v-4H4z"/>',
  qual: '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5M8.5 11l1.8 1.8 3.2-3.6"/>',
  sms: '<rect x="7" y="3" width="10" height="18" rx="2"/><path d="M11 17h2"/>',
  crm: '<circle cx="9" cy="9" r="3.2"/><path d="M3.5 19c.8-3.2 3-5 5.5-5s4.7 1.8 5.5 5M16 8h5M16 12h5"/>',
  cadenas: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
};
const ico = k => `<span class="ico"><svg viewBox="0 0 24 24" aria-hidden="true">${ICO[k]}</svg></span>`;
const cadenas = '<svg class="cad" viewBox="0 0 24 24" aria-label="Page de la marque, verrouillée"><path d="' + 'M8 11V8a4 4 0 0 1 8 0v3' + '"/><rect x="5" y="11" width="14" height="10" rx="2"/></svg>';

// ---- Les pages du catalogue (rendu) -------------------------------------------------------------------------------
// `v` : la version (null = générale ; sinon la boutique, ses prix, son nom, son QR, ses coordonnées).
const WAVRE = { nom: 'Wavre', adr: '14 place Exemple, 1300 Wavre', tel: '010 00 00 00', h: 'Du mardi au dimanche, 6 h 30 à 18 h 30', fetes: '31/12 : jusqu\'à 16 h · 1/01 : fermé', prix: { baguette: 130, campagne: 470 }, retires: ['seigle', 'eclair'] };
const vendu = v => id => !(v && v.retires.includes(id));
const prix = (id, v) => eur((v && v.prix[id]) || P[id].c);
const pied = (n, t) => `<div class="pied-pg"><span>${t}</span><span>${n}</span></div>`;
const fil = '<i class="filet-pg"></i>';
const PG = {
  couv: v => `<div class="pg couv"><div class="in"><span class="kick">Catalogue professionnel</span><h4>Restaurants et hôtels</h4><p>Hiver 2027 · pains, viennoiseries, pâtisseries et galettes</p>
    <div class="ph-pg">${photo('campagne')}</div><div class="logo-cl"><i>FM</i><span class="se">Fournil Mercier${v ? ' · ' + v.nom : ''}</span></div></div></div>`,
  page2: n => `<div class="pg"><div class="in"><span class="kick">Le mot de la boulangerie</span><h4>Du four à votre salle, avant 10 h</h4><div class="ph-pg" style="height:42cqw;margin-bottom:4cqw">${photo('seigle')}</div>
    <p>Chaque nuit, nos boulangers façonnent à la main des pains au levain longuement fermentés, avec des farines de nos régions.</p><p>Pour vos services du midi, nous livrons avant 10 h, trois fois par semaine.</p><div class="sign">L'équipe Fournil Mercier</div>${pied(n, 'Fournil Mercier')}</div></div>`,
  avant: n => `<div class="pg"><div class="in"><span class="kick">Nos services</span><h4>Simple et fiable</h4>
    <div class="bloc"><b>Livraison avant 10 h</b><p>Les lundis, mercredis et vendredis, offerte dès 100 € par livraison.</p></div>
    <div class="bloc"><b>Commande la veille</b><p>Avant 14 h, en ligne, par téléphone ou avec le bon de commande.</p></div>
    <div class="bloc mis"><b>Dégustation offerte</b><p>Dans votre établissement, sur rendez-vous.</p></div>${pied(n, 'Fournil Mercier')}</div></div>`,
  dos: (n, v) => `<div class="pg dos"><div class="in"><span class="kick">Commandez en ligne</span><h4>Scannez, c'est commandé</h4>
    <div class="qr-l"><span class="qr">${QR}</span><p>Votre commande prête à l'heure dite, en boutique ou livrée.<br><b>fournil-exemple.be${v ? '/wavre' : ''}</b></p></div>
    <div class="carte-v">${v ? `<p><b>Fournil Mercier ${v.nom}</b></p><p>${v.adr}</p><p>${v.tel}</p><p>${v.h}</p><p><b>Fêtes</b> : ${v.fetes}</p>` : '<p><b>Fournil Mercier</b></p><p>Trouvez votre boutique sur fournil-exemple.be</p><p>commandes@fournil-exemple.be</p>'}</div>${pied(n, v ? 'Boutique de ' + v.nom : 'Fournil Mercier')}</div></div>`,
  grille: (n, kick, titre, ids, v, o) => { o = o || {}; ids = ids.filter(vendu(v));
    const cases = ids.map(id => `<div><div class="ph-pg">${photo(id, P[id].sansPhoto)}</div><b>${P[id].nom}</b><span>${prix(id, v)}</span></div>`);
    if (o.bundle) cases.unshift(`<div class="vign-o"><span class="b">Bundle</span><b>3 galettes</b><span class="pr">45,00 €</span><s>54,00 €</s><small>du 2 au 31/01</small></div>`);
    if (o.libre) cases.push(`<div class="libre" style="grid-column:span 2"><div class="ph-pg">${photo('brioche')}</div></div>`);
    return `<div class="pg grille${o.bandeau ? ' bande' : ''}"><div class="in">${o.bandeau ? `<div class="band">${DESSIN_GAMME('#fff')}<span>${kick}</span></div>` : `<span class="kick">${kick}</span>`}<h4${o.script ? ' class="script"' : ''}>${titre}</h4><div class="g6">${cases.join('')}</div>${o.dispo ? `<div class="dispo">${o.dispo}</div>` : ''}${o.conseil ? `<p class="conseil">${o.conseil}</p>` : ''}${pied(n, 'Fournil Mercier' + (v ? ' ' + v.nom : ''))}</div></div>`; },
  mosaique: (n, v) => `<div class="pg grille"><div class="in"><span class="kick">Pur beurre</span><h4>Viennoiseries</h4><div class="m4">${['croissant', 'pac', 'brioche', 'chausson'].map(id => `<div><div class="ph-pg">${photo(id)}</div><b>${P[id].nom}</b><span>${id === 'pac' ? '<s>1,20 €</s> 1,08 € <em>−10 %</em>' : prix(id, v)}</span></div>`).join('')}</div>${pied(n, 'Fournil Mercier')}</div></div>`,
  pleine: (n, v) => `<div class="pg ved"><div class="in"><div class="ph-pg">${photo('fougasse')}</div><span class="ruban">Nouveau</span><span class="kick">À la carte cet hiver</span><h4>Fougasse aux olives</h4>
    <p>Pâte à l'huile d'olive, olives noires, cuite sur sole. Se coupe en 12 parts pour vos planches.</p><div class="prix-v">${prix('fougasse', v)}</div><div class="promo-v">−10 % du 4 au 31/01 dès 10 pièces</div>${pied(n, 'Fournil Mercier')}</div></div>`,
  presentation: n => `<div class="pg pres"><div class="in"><span class="kick">Gamme</span><h4>Épiphanie</h4><div class="dess">${DESSIN_GAMME('#fff')}</div>
    <p>La frangipane maison, la pâte feuilletée au beurre et la fève cachée : nos galettes se commandent du 2 au 31 janvier.</p>${pied(n, 'Fournil Mercier')}</div></div>`,
  libre: n => `<div class="pg libre-p"><div class="ph-pg">${photo('campagne')}</div><span class="leg">Photo de la médiathèque · le fournil</span><span class="num-p">${n}</span></div>`,
};
// Le plan des 12 pages : 4 de la marque (verrouillées) + 8 intérieures, rangées gamme par gamme (la présentation sur une page
// de gauche, une page libre intercalée pour la parité), comme le calcule le module.
const PLAN = [
  { t: 'Couverture', k: 'couv', marque: true, cont: 'Charte des catalogues : <b>photo</b>, titre, nom de la boutique', r: (n, v) => PG.couv(v) },
  { t: 'Page 2', k: 'marque', marque: true, cont: '<b>Le mot de la boulangerie</b>, image en haut (B)', r: n => PG.page2(n) },
  { t: 'Pains', k: 'grille', cat: 'Pains', mep: 'grille', gab: 'A', cont: '<b>Pains</b> · Grille 2 × 3 · 5 produits sur 6', r: (n, v) => PG.grille(n, 'Au levain', 'Nos pains', ['baguette', 'campagne', 'mie', 'cereales', 'seigle'], v, { libre: false }) },
  { t: 'Pleine page', k: 'pleine', cat: 'Pains', mep: 'pleine', gab: 'A', cont: '<b>Fougasse aux olives</b> et sa promotion', r: (n, v) => PG.pleine(n, v), q: true },
  { t: 'Viennoiseries', k: 'mosaique', cat: 'Viennoiseries', mep: 'mosaique', gab: 'A', cont: '<b>Viennoiseries</b> · Grandes vignettes 2 × 2 · 4 sur 4', r: (n, v) => PG.mosaique(n, v) },
  { t: 'Pâtisseries', k: 'grille', cat: 'Pâtisseries', mep: 'grille', gab: 'A', cont: '<b>Pâtisseries</b> · 3 produits, place libre : photo', r: (n, v) => PG.grille(n, 'Fait maison', 'Pâtisseries', ['tarte', 'eclair', 'cookie'], v, { libre: true, script: true }) },
  { t: 'Page libre', k: 'libre', cont: '<b>Page libre</b> (parité) : photo de la médiathèque', r: n => PG.libre(n), q: true },
  { t: 'Présentation', k: 'presentation', cat: 'Gamme Épiphanie', mep: 'presentation', gab: 'B', cont: '<b>Gamme Épiphanie</b> · Pleine couleur, page de gauche', r: n => PG.presentation(n) },
  { t: 'Galettes', k: 'grille', cat: 'Galettes', mep: 'grille', gab: 'B', cont: '<b>Galettes</b> · Bandeau illustré, 3 produits + le bundle', r: (n, v) => PG.grille(n, 'Épiphanie', 'Galettes', ['galette', 'galpom', 'couronne'], v, { bundle: true, bandeau: true, dispo: 'Disponible du 2/01 au 31/01 · sur commande 48 h', conseil: 'À réchauffer 10 minutes à 160 °C. Une fève et une couronne dorée dans chaque galette.' }) },
  { t: 'Nos prix', k: 'liste', mep: 'liste', gab: 'A', cont: '<b>Tous les produits</b> · Liste avec prix, par catégorie', r: (n, v) => PG.liste(n, v) },
  { t: 'Avant-dernière', k: 'marque', marque: true, cont: '<b>Nos services</b>, texte seul (A)', r: n => PG.avant(n) },
  { t: 'Dernière page', k: 'dos', marque: true, cont: '<b>QR et boutique</b> : le QR, l\'adresse, les horaires', r: (n, v) => PG.dos(n, v) },
];
PG.liste = (n, v) => `<div class="pg grille"><div class="in"><span class="kick">Tout le catalogue</span><h4>Nos prix</h4><table class="tar"><thead><tr><th>Produit</th><th class="r">Prix</th></tr></thead><tbody>${
  ['Pains', 'Viennoiseries', 'Pâtisseries', 'Galettes'].map(c => `<tr class="cat"><td colspan="2">${c}</td></tr>` + CHOISIS.filter(id => P[id].cat === c).filter(vendu(v)).map(id => `<tr><td>${P[id].nom}</td><td class="r">${prix(id, v)}</td></tr>`).join('')).join('')}</tbody></table>${pied(n, 'Fournil Mercier')}</div></div>`;
const vignette = (i, v, cls) => `<figure class="${cls || ''}">${PLAN[i].r(i + 1, v)}${PLAN[i].marque ? `<span class="verrou" title="Page de la marque">${cadenas}</span>` : ''}<figcaption><b>${i + 1}. ${PLAN[i].t}</b><span class="doux">${PLAN[i].marque ? 'Marque' : ''}</span></figcaption></figure>`;

// ---- Les écrans ---------------------------------------------------------------------------------------------------
const E = {};

E.accueil = {
  titre: 'L\'assistant commercial : sa page d\'accueil', actif: 'mes-agents',
  html: () => tete('Assistant commercial', 'Catalogues, leaflets, bons de commande, devis, réponses et relances, préparés avec vos produits, vos prix et votre charte. Rien ne part sans votre accord.') + onglets('accueil') + `
  <section class="carte">
    <h2>Que voulez-vous préparer ?</h2>
    <div class="ac-demande"><textarea rows="2" placeholder="Par exemple : un catalogue A4 pour les restaurants, avec les galettes de janvier"></textarea><button class="btn sombre" type="button">Demander</button></div>
    <div class="ac-actions">
      <a class="ac-action vedette" href="?e=cat-1-catalogue">${ico('cat')}<span><b>Créer un imprimé <span class="tag warn">Nouveau</span></b><small>Catalogue, leaflet A5, dépliant A4 ou bon de commande, avec le module Imprimés et catalogues.</small></span></a>
      <a class="ac-action" href="?e=devis">${ico('devis')}<span><b>Préparer un devis</b><small>Calculé avec vos prix et vos règles de remise.</small></span></a>
      <a class="ac-action" href="#">${ico('rep')}<span><b>Répondre à un e-mail</b><small>Collez la demande reçue, la réponse est prête à relire.</small></span></a>
      <a class="ac-action" href="?e=prospects">${ico('qual')}<span><b>Qualifier un prospect</b><small>Selon vos propres critères, avec un plan de relance.</small></span></a>
      <a class="ac-action" href="#">${ico('sms')}<span><b>Relancer par SMS</b><small>Aux contacts qui l'ont accepté, après votre accord.</small></span></a>
      <a class="ac-action" href="#">${ico('crm')}<span><b>Mettre à jour le CRM</b><small>Fiches, étapes et prochaines actions.</small></span></a>
    </div>
  </section>
  <div class="kpis"><a class="kpi" href="#"><b>2</b><span>devis à valider</span></a><a class="kpi" href="#"><b>3</b><span>relances prévues jeudi</span></a><a class="kpi" href="#"><b>312</b><span>crédits restants jusqu'au 31/12</span></a></div>
  <div class="colonnes"><div>
    <section class="carte"><h2>En cours</h2><ul class="afaire">
      <li><div class="txt"><b>Catalogue Restaurants et hôtels, hiver 2027</b><small class="c-amb">Étape 4 sur 6 : une question de Troop vous attend</small></div><a class="btn" href="?e=cat-4-questions">Reprendre</a></li>
      <li><div class="txt"><b>Devis Brasserie Garnier, 3 livraisons par semaine</b><small class="c-amb">À valider avant envoi</small></div><a class="btn" href="?e=devis">Ouvrir</a></li>
      <li><div class="txt"><b>Hôtel Les Tilleuls, prospect qualifié 4 sur 4</b><small>Relance prévue jeudi 17 décembre</small></div><a class="btn" href="?e=prospects">Voir</a></li>
      <li><div class="txt"><b>Réponse à La Table de Léon</b><small class="c-ok">Envoyée hier, après validation</small></div><a class="btn" href="#">Voir</a></li>
    </ul></section>
  </div><aside>
    <section class="carte"><h2>Vos imprimés en place</h2><ul class="afaire">${EN_PLACE.map(m => `<li><div class="txt"><b>${m.nom}</b><small>${m.sup === 'Catalogue' ? m.sup + ' ' + m.fmt : m.sup} · ${m.pages} ${m.pages > 2 ? 'pages' : 'faces'} · <span class="${m.etat[1]}">${m.etat[0]}</span></small></div></li>`).join('')}</ul>
      <p class="petit" style="margin-top:12px"><a href="?e=matrice">La matrice des imprimés</a> · <a href="?e=charte">La charte</a></p></section>
    <section class="carte petit"><h2>Ses limites</h2><ul><li>N'accorde aucune remise hors des règles fournies.</li><li>N'envoie et n'imprime rien sans validation.</li><li>N'invente aucun prix : ceux du webshop, ceux de la boutique pour sa version.</li><li>Ne touche pas aux 4 pages de la marque.</li></ul></section>
  </aside></div>`,
};

E['cat-1-catalogue'] = {
  titre: 'Étape 1 sur 6 : le catalogue (support, source, format, pages, langues, versions) et la charte', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(1) + `
  <section class="carte"><div class="fil-troop">
    ${troop('<p>Je prépare votre imprimé avec le module <b>Imprimés et catalogues</b> : ses formats, ses mises en page et votre charte. Dites-moi le support et pour qui ; je reprends le reste de votre dernier catalogue Restaurants.</p>')}
  </div></section>
  <div class="colonnes"><div>
  <section class="carte"><h2>Le support</h2><div class="choix-sup">${SUPPORTS.map((s, i) => `<label class="sup${i === 0 ? ' oui' : ''}"><input type="radio" name="sup"${i === 0 ? ' checked' : ''}><span><b>${s.nom}</b><small>${s.fmt} · ${s.pages}</small><small>${s.prod}</small></span></label>`).join('')}</div></section>
  <section class="carte"><h2>Ce catalogue</h2><div class="champs-cat">
    <label>Titre <input type="text" value="Restaurants et hôtels, hiver 2027"></label>
    <label>Source <select><option>Au choix</option><option>Une gamme du webshop</option><option>Une campagne</option></select></label>
    <label>Format <select><option>A4</option><option>A5</option></select></label>
    <label>Pages <select><option>12 (calculé)</option><option>8</option><option>10</option><option>12</option><option>14</option><option>16</option></select></label>
  </div>
  <div class="lignes-opt">
    <div><span class="lab">Langues</span><span class="seg"><a href="#" aria-current="true">FR</a><a href="#" aria-current="true">NL</a></span></div>
    <div><span class="lab">Versions</span><label class="coche"><input type="checkbox" checked> Générale</label><label class="coche"><input type="checkbox" checked> Namur</label><label class="coche"><input type="checkbox" checked> Wavre</label><label class="coche"><input type="checkbox"> Liège</label></div>
  </div>
  <label class="coche" style="margin-top:12px"><input type="checkbox"> Fixer le nombre de pages <small class="doux" style="margin-left:6px">sinon il suit les catégories cochées, par 2, de 8 à 16</small></label>
  <p class="doux petit" style="margin-top:8px">Une version par boutique : ses prix, son QR, son adresse et ses horaires à la dernière page.</p></section>
  <section class="carte"><h2>Partir d'un imprimé en place</h2><ul class="afaire">${EN_PLACE.map((m, i) => `<li><div class="txt"><label class="coche"><input type="radio" name="base"${i === 1 ? ' checked' : ''}><span><b>${m.nom}</b><small class="doux" style="display:block">${m.sup === 'Catalogue' ? m.sup + ' ' + m.fmt : m.sup} · ${m.pages} ${m.pages > 2 ? 'pages' : 'faces'} · ${m.src}</small></span></label></div><span class="mini-plan">${Object.entries(m.mep).map(([k, nb]) => `<span title="${MEPN[k].nom} × ${nb}">${plan(k)}<small>${nb}</small></span>`).join('')}</span></li>`).join('')}</ul>
    <p class="doux petit" style="margin-top:10px">Je reprends ses mises en page, ses gabarits et ses en-têtes par catégorie ; les produits et les prix sont relus en direct.</p></section>
  </div><aside>
    <section class="carte"><div class="entete-carte"><h2>La charte appliquée</h2><a class="petit" href="?e=charte">Voir</a></div>
      <p class="doux petit">De la page <b>Marque</b> et de la <b>Charte des catalogues</b>, ${CHARTE.version}.</p>
      <div class="pastilles">${CHARTE.couleurs.map(c => `<span title="${c[0]} : ${c[2]}" style="background:${c[1]}"></span>`).join('')}</div>
      <ul class="resume"><li><span>Logo</span><b>Fournil Mercier, foncé et clair</b></li><li><span>Polices</span><b>Georgia, Work Sans</b></li><li><span>Ton</span><b>chaleureux, artisanal</b></li></ul>
      <div class="pages-marque">${[0, 1, 10, 11].map(i => `<span>${PLAN[i].r(i + 1)}${'<i class="verrou">' + cadenas + '</i>'}</span>`).join('')}</div>
      <p class="doux petit" style="margin-top:8px">Les 4 pages de la marque sont verrouillées : couverture, page 2, avant-dernière, dernière.</p></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=accueil">Annuler</a><a class="btn primaire" href="?e=cat-2-produits">Continuer : les produits</a></div>`,
};

E['cat-2-produits'] = {
  titre: 'Étape 2 sur 6 : les produits du webshop, par catégorie, et les promotions', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(2) + `
  <section class="carte"><div class="fil-troop">
    ${troop('<p>J\'ai repris les 13 produits de votre catalogue d\'été et ajouté la <b>gamme Épiphanie</b> (en vente du 2 au 31 janvier) : 16 produits, <b>12 pages</b> calculées. La bûche finit le 31/12 : je la laisse de côté.</p><p>Deux promotions touchent vos produits : je les coche ?</p><div class="choix-rapides"><button class="exemple" type="button">Oui, les deux</button><button class="exemple" type="button">Seulement le bundle</button></div>')}
  </div></section>
  <section class="carte">
    <div class="filtres-p"><input type="search" placeholder="Chercher un produit"><span class="seg"><a href="#" aria-current="true">Tous (17)</a><a href="#">Pains</a><a href="#">Viennoiseries</a><a href="#">Pâtisseries</a><a href="#">Galettes</a></span><span class="doux petit">Webshop lu en direct · <a href="#">Recharger</a></span></div>
    <div class="produits">${PRODUITS.map(p => `<div class="prod${CHOISIS.includes(p.id) ? ' oui' : ''}" role="checkbox" aria-checked="${CHOISIS.includes(p.id)}"><span class="ph">${photo(p.id, p.sansPhoto)}</span><span class="coche"></span>${p.mq ? `<span class="tag ${p.mq === 'Nouveau' ? 'warn' : ''} marque-p">${p.mq}</span>` : ''}${p.sansPhoto ? '<span class="tag marque-p">Sans photo</span>' : ''}<span class="t"><b>${p.nom}</b><span>${p.cat}${p.gamme ? ' · ' + p.gamme : ''} · ${eur(p.c)}</span></span></div>`).join('')}</div>
  </section>
  <section class="carte"><h2>Les promotions <small class="doux petit" style="font-family:var(--t-font);font-weight:400">lues dans l'ERP, actives pendant la diffusion</small></h2><ul class="afaire">
    <li><div class="txt"><label class="coche"><input type="checkbox" checked><span><b>Bundle · 3 galettes pour 45,00 €</b><small class="doux" style="display:block">au lieu de 54,00 € · du 2 au 31/01 · une vignette dans la page Galettes</small></span></label></div></li>
    <li><div class="txt"><label class="coche"><input type="checkbox" checked><span><b>Remise programmée · Pain au chocolat −10 %</b><small class="doux" style="display:block">prix barré · du 4 au 31/01</small></span></label></div></li>
    <li><div class="txt"><label class="coche"><input type="checkbox"><span><b>2 + 1 · Croissants</b><small class="doux" style="display:block">avec un bon seulement : jamais imprimée</small></span></label></div></li>
  </ul></section>
  <div class="selection"><span class="txt"><b>16</b> produits · 4 catégories · 1 gamme · <b>12 pages</b> (calculé)</span><span class="vign" aria-hidden="true">${CHOISIS.map(id => `<i>${photo(id, P[id].sansPhoto)}</i>`).join('')}</span>
    <span class="actions"><a class="btn" href="?e=cat-1-catalogue">Retour</a><a class="btn primaire" href="?e=cat-3-presentation">Continuer : la présentation</a></span></div>`,
};

E['cat-3-presentation'] = {
  titre: 'Étape 3 sur 6 : la présentation, catégorie par catégorie, et les pages', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(3) + `
  <div class="colonnes"><div>
  <section class="carte"><div class="entete-carte"><h2>Pains <small class="doux petit" style="font-family:var(--t-font);font-weight:400">catégorie 1 sur 4 · 6 produits</small></h2><span class="seg"><a href="#" aria-current="true">Pains</a><a href="#">Viennoiseries</a><a href="#">Pâtisseries</a><a href="#">Galettes</a></span></div>
    <span class="lab-c">Comment présenter ses produits</span>
    <div class="choix-mep">${MEP.slice(0, 6).map(m => `<label class="mep${m.k === 'grille' ? ' oui' : ''}"><input type="radio" name="mep"${m.k === 'grille' ? ' checked' : ''}>${plan(m.k)}<b>${m.nom}</b><small>${m.cap} produit${m.cap > 1 ? 's' : ''}</small></label>`).join('')}</div>
    <div class="lignes-opt">
      <div><span class="lab">Pleine page</span><label class="coche"><input type="checkbox" checked> Un produit seul sur sa page, avec sa promotion</label><select style="max-width:220px"><option>Fougasse aux olives</option></select></div>
      <div><span class="lab">Gabarit</span><span class="seg">${GABARITS.map((g, i) => `<a href="#"${i === 0 ? ' aria-current="true"' : ''} title="${g[2]}">${g[0]} · ${g[1]}</a>`).join('')}</span></div>
      <div><span class="lab">En-tête</span><span class="seg">${ENTETES.map((g, i) => `<a href="#"${i === 0 ? ' aria-current="true"' : ''}>${g[1]}</a>`).join('')}</span></div>
      <div><span class="lab">Catégorie</span><label class="coche"><input type="checkbox"> En lettres manuscrites</label><label class="coche"><input type="checkbox" checked> Description sous les photos, 2 lignes</label></div>
    </div></section>
  <section class="carte"><div class="entete-carte"><h2>Les 12 pages</h2><span class="doux petit">12 pages (calculé) · <a href="#">Fixer le nombre de pages</a></span></div><ul class="plan">
    ${PLAN.map((p, i) => `<li class="${p.marque ? 'marque-l' : ''}"><span class="poignee" aria-hidden="true">${p.marque ? '' : '⋮⋮'}</span><span class="no">${i + 1}</span>${plan(p.k)}${p.marque ? `<span class="sel-fixe">${cadenas} ${p.t}</span>` : `<select aria-label="Mise en page de la page ${i + 1}">${(p.k === 'libre' ? [{ k: 'libre', nom: 'Page libre' }] : MEP).map(m => `<option${m.k === p.k ? ' selected' : ''}>${m.nom}</option>`).join('')}</select>`}<span class="cont">${p.cont}</span><span class="etat ${p.marque ? 'doux' : p.q ? 'c-amb' : 'c-ok'}">${p.marque ? 'Marque' : p.q ? 'Question' : 'Prête'}</span></li>`).join('')}
    <li class="ajout"><button class="btn" type="button">Répartir automatiquement</button></li>
  </ul></section>
  </div><aside>
    <section class="carte"><h2>Le contrôle</h2><ul class="verif">
      <li>16 produits placés, aucun sans page</li><li>Chaque catégorie sur sa page</li><li>La gamme Épiphanie commence sur une page de gauche (8)</li><li>12 pages, pair, entre 8 et 16</li><li class="amb">Page 7 libre pour la parité : à décider</li></ul></section>
    <section class="carte petit"><h2>Le bundle</h2><p>La vignette « 3 galettes » occupe une case de la page Galettes, devant ses produits, comme dans le module.</p></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=cat-2-produits">Retour</a><a class="btn primaire" href="?e=cat-4-questions">Continuer : les questions de Troop</a></div>`,
};

E['cat-4-questions'] = {
  titre: 'Étape 4 sur 6 : Troop demande ce qui manque, page par page, selon les règles du module', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(4) + `
  <div class="colonnes"><div>
  <section class="carte"><h2>Les questions de Troop <span class="doux petit" style="font-family:var(--t-font);font-weight:400">2 sur 3 répondues</span></h2><div class="fil-troop">
    ${troop('<p><b>Viennoiseries, 4 produits.</b> Grandes vignettes 2 × 2 (elles remplissent la page), ou Grille 2 × 3 avec 2 cases libres ?</p><div class="choix-rapides"><button class="exemple" type="button"><b>Grandes vignettes 2 × 2</b></button><button class="exemple" type="button">Grille 2 × 3</button></div>')}
    ${troop('Grandes vignettes 2 × 2', true)}
    ${troop('<p><b>Page 4, pleine page.</b> La fougasse avec sa remise de 10 % dès 10 pièces (du 4 au 31/01) ?</p>')}
    ${troop('Oui, avec la remise', true)}
    ${troop('<p><b>Page 7, page libre.</b> La gamme Épiphanie doit commencer sur une page de gauche : il reste une page. J\'y mets une photo de la médiathèque, l\'illustration de la gamme, ou je fixe 10 pages et passe les pâtisseries en liste ?</p><div class="choix-rapides"><button class="exemple" type="button">Photo de la médiathèque</button><button class="exemple" type="button">Illustration de la gamme</button><button class="exemple" type="button">Fixer 10 pages</button></div>')}
  </div>
  <div class="repondre"><input type="text" placeholder="Répondre à Troop, ou lui demander une autre page"><button class="btn sombre" type="button">Envoyer</button></div></section>
  </div><aside>
    <section class="carte"><h2>La page en question</h2>${PG.libre(7)}<p class="doux petit" style="margin-top:10px">Page 7 sur 12 · Page libre, face à la page 6</p></section>
    <section class="carte petit"><h2>Déjà répondu</h2><ul class="verif"><li>Viennoiseries : grandes vignettes 2 × 2</li><li>Fougasse en pleine page, avec sa remise</li></ul></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=cat-3-presentation">Retour</a><a class="btn primaire" href="?e=cat-5-validation">Continuer : la validation</a></div>`,
};

const CHECKS = [
  ['ok', 'Pages', '12 pages, par 2 ; aucune page vide', ''],
  ['ok', 'Pages de la marque', 'Charte publiée, version 7', ''],
  ['ok', 'Promotions', 'Le bundle et la remise sont valables pendant la diffusion', ''],
  ['question', 'Produit sans photo', 'Cookie noisette : le dessin de sa famille le remplace', 'page 6'],
  ['question', 'Prix', 'Wavre : 2 prix diffèrent au comptoir (baguette, campagne)', 'pages 3, 10'],
  ['alerte', 'NL', '2 produits sans description néerlandaise : rien n\'est imprimé, jamais le français', 'pages 4, 9'],
  ['ok', 'QR et adresse', 'Webshop de chaque boutique, adresses et horaires des fêtes', 'page 12'],
];
E['cat-5-validation'] = {
  titre: 'Étape 5 sur 6 : la validation, version par version (les contrôles du module)', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(5) + `
  <div class="colonnes"><div>
  <section class="carte"><div class="entete-carte"><h2>Ce qui s'imprimera</h2><span class="seg"><a href="#" aria-current="true">Générale FR</a><a href="#">Générale NL</a><a href="#">Namur</a><a href="#">Wavre</a></span></div>
    <div class="apercu" style="margin-top:14px">${PLAN.map((_, i) => vignette(i, null)).join('')}</div>
  </section>
  </div><aside>
    <section class="carte"><h2>Les contrôles</h2><ul class="checks">${CHECKS.map(c => `<li class="k-${c[0]}"><b>${c[1]}</b><span>${c[2]}</span>${c[3] ? `<small>${c[3]}</small>` : ''}</li>`).join('')}</ul>
      <p class="doux petit" style="margin-top:10px">Une alerte n'empêche pas d'imprimer : elle se lit, se corrige ou se marque « vu ».</p></section>
    <section class="carte petit"><h2>Résumé</h2><ul class="resume"><li><span>Support</span><b>Catalogue A4</b></li><li><span>Pages</span><b>12 (calculé)</b></li><li><span>Produits</span><b>16, 4 catégories</b></li><li><span>Versions</span><b>Générale, Namur, Wavre · FR, NL</b></li><li><span>Charte</span><b>version 7</b></li><li><span>Coût estimé</span><b>≈ 18 crédits</b></li></ul></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=cat-4-questions">Retour</a><a class="btn primaire" href="?e=cat-6-imprimer">Continuer : feuilleter, imprimer</a></div>`,
};

E['cat-6-imprimer'] = {
  titre: 'Étape 6 sur 6 : feuilleter, puis imprimer (PDF imprimeur, livret, bon de commande, en ligne)', actif: 'mes-agents',
  html: () => onglets('catalogues') + etapes(6) + `
  <div class="colonnes"><div>
  <section class="carte"><div class="entete-carte"><h2>Feuilleter</h2><span class="seg"><a href="#" aria-current="true">Générale FR</a><a href="#">Générale NL</a><a href="#">Namur</a><a href="#">Wavre</a></span></div>
    <div class="double">${PLAN[7].r(8)}${PLAN[8].r(9)}</div>
    <div class="feuil"><button class="btn" type="button">‹</button><span class="doux petit">Pages 8 et 9 sur 12</span><button class="btn" type="button">›</button></div>
    <div class="vignettes">${PLAN.map((p, i) => `<a href="#"${i === 7 || i === 8 ? ' aria-current="page"' : ''}>${p.r(i + 1)}<small>${i + 1}</small></a>`).join('')}</div>
  </section>
  </div><aside>
    <section class="carte"><h2>Imprimer</h2><div class="pile">
      <a class="btn primaire" href="#">PDF imprimeur · cette version</a>
      <a class="btn" href="#">Aperçu au format fini</a>
      <a class="btn" href="#">Livret A4 plié</a>
      <a class="btn" href="#">Bon de commande FR + NL</a>
      <a class="btn" href="#">Affiche A3 avec le QR du catalogue</a>
      <a class="btn" href="#">Lien du catalogue en ligne</a></div>
      <p class="doux petit" style="margin-top:10px">Imprimeur : fond perdu 3 mm, traits de coupe. Chaque PDF passe par Validations avant de partir.</p></section>
    <section class="carte petit"><h2>État</h2><span class="seg"><a href="#">Brouillon</a><a href="#" aria-current="true">PDF prêt</a><a href="#">Imprimé</a></span><p class="doux" style="margin-top:8px">« Imprimé » fige la version de la charte : ses pages de la marque ne bougent plus.</p>
      <p style="margin-top:8px"><a href="#">Envoyer à des prospects</a> : par Validations.</p></section>
  </aside></div>`,
};

E['cat-page'] = {
  titre: 'Une page : mise en page, gabarit, en-tête, place libre, description, avec Troop', actif: 'mes-agents',
  html: () => onglets('catalogues') + `
  <p class="fil"><a href="#">Imprimés et catalogues</a> › Restaurants et hôtels, hiver 2027 › Page 9</p>
  <div class="vignettes">${PLAN.map((p, i) => `<a href="#"${i === 8 ? ' aria-current="page"' : ''}>${p.r(i + 1)}<small>${i + 1}</small></a>`).join('')}</div>
  <div class="edition"><div class="grande">${PLAN[8].r(9)}</div>
  <div>
    <section class="carte"><h2>Page 9 sur 12 · Galettes</h2><div class="pile">
      <label>Mise en page <select>${MEP.map(m => `<option${m.k === 'grille' ? ' selected' : ''}>${m.nom}</option>`).join('')}</select></label>
      <div class="lignes-opt" style="margin:0">
        <div><span class="lab">Gabarit</span><span class="seg">${GABARITS.map((g, i) => `<a href="#"${i === 1 ? ' aria-current="true"' : ''}>${g[0]} · ${g[1]}</a>`).join('')}</span></div>
        <div><span class="lab">En-tête</span><span class="seg">${ENTETES.map((g, i) => `<a href="#"${i === 1 ? ' aria-current="true"' : ''}>${g[1]}</a>`).join('')}</span></div>
        <div><span class="lab">Gamme</span><select style="max-width:200px"><option>Épiphanie</option></select></div>
        <div><span class="lab">Place libre</span><span class="seg"><a href="#">Photo</a><a href="#">Illustration</a><a href="#" aria-current="true">Aucune (page pleine)</a></span></div>
        <div><span class="lab">Description</span><label class="coche"><input type="checkbox" checked> Sous les photos, 2 lignes</label></div>
        <div><span class="lab">Disponibilité</span><label class="coche"><input type="checkbox" checked> En pied de page</label></div>
      </div>
    </div></section>
    <section class="carte"><h2>Demander à Troop</h2><div class="choix-rapides"><button class="exemple" type="button">Grande illustration en en-tête</button><button class="exemple" type="button">Catégorie en manuscrite</button><button class="exemple" type="button">Image de la médiathèque pour le bundle</button></div>
      <div class="repondre"><input type="text" placeholder="Par exemple : mets la couronne briochée en premier"><button class="btn sombre" type="button">Demander</button></div></section>
    <div class="actions"><a class="btn" href="?e=cat-5-validation">Annuler</a><a class="btn primaire" href="?e=cat-5-validation">Enregistrer la page</a></div>
  </div></div>`,
};

E.charte = {
  titre: 'La charte appliquée : la page Marque et la Charte des catalogues', actif: 'mes-agents',
  html: () => onglets('catalogues') + `<h1>La charte de vos imprimés</h1><p class="intro">Troop ne choisit ni couleur ni police : il lit votre page <b>Marque</b> et la <b>Charte des catalogues</b>. Ce qu'il écrit suit votre ton.</p>
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>Les 4 pages de la marque</h2><span class="doux petit">Charte des catalogues, ${CHARTE.version}</span></div>
      <div class="apercu">${[0, 1, 10, 11].map(i => vignette(i, null)).join('')}</div>
      <ul class="resume" style="margin-top:14px"><li><span>Couverture</span><b>Photo (C), nom de la boutique dessous</b></li><li><span>Page 2</span><b>Image en haut (B)</b></li><li><span>Avant-dernière</span><b>Texte seul (A)</b></li><li><span>Dernière page</span><b>QR et boutique (A)</b></li></ul></section>
    <section class="carte"><h2>Ce que Troop en fait</h2><ul class="resume">
      <li><span>Couleurs</span><b>couvertures, bandeaux, prix, rubans de promotion</b></li>
      <li><span>Polices</span><b>titres en Georgia, textes et prix en Work Sans</b></li>
      <li><span>Ton</span><b>les présentations de gamme et les descriptions qu'il rédige</b></li>
      <li><span>Mots à éviter</span><b>relus à la validation, page par page</b></li>
      <li><span>Logos</span><b>couverture et dernière page, foncé ou clair selon le fond</b></li>
      <li><span>Franchisés</span><b>la même charte, en lecture seule</b></li></ul>
      <p class="doux petit" style="margin-top:10px">Un imprimé marqué « Imprimé » garde la version de la charte qui l'a fait.</p></section>
  </div><aside>
    <section class="carte"><div class="entete-carte"><h2>De la page Marque</h2><a class="petit" href="#">Modifier</a></div>
      <ul class="couleurs-l">${CHARTE.couleurs.map(c => `<li><i style="background:${c[1]}"></i><b>${c[0]}</b><span class="mono">${c[1]}</span><small>${c[2]}</small></li>`).join('')}</ul>
      <ul class="resume"><li><span>Titres</span><b>Georgia</b></li><li><span>Textes</span><b>Work Sans</b></li><li><span>Manuscrite</span><b>Playwrite</b></li><li><span>Logos</span><b>foncé, clair (Médiathèque)</b></li></ul>
      <p class="petit"><b>Ton</b> : ${CHARTE.ton}</p><p class="petit"><b>Mots à éviter</b> : ${CHARTE.eviter}</p></section>
    <section class="carte petit"><h2>Avant de publier</h2><ul class="verif"><li>FR et NL remplis</li><li>QR de chaque boutique</li><li>Les textes tiennent dans leurs pages</li><li class="amb">Liège : horaires des fêtes manquants</li></ul></section>
  </aside></div>`,
};

E.matrice = {
  titre: 'La matrice des imprimés : supports, formats, pages et mises en page (le module) et vos imprimés en place', actif: 'mes-agents',
  html: () => onglets('catalogues') + `<h1>La matrice des imprimés</h1><p class="intro">Ce que le module Imprimés et catalogues sait faire, et ce que vos imprimés en place utilisent. Troop part de là pour chaque nouvel imprimé.</p>
  <section class="carte"><h2>Les supports</h2><div class="matrice-wrap"><table class="matrice sup-t"><thead><tr><th>Support</th><th>Format</th><th>Pages</th><th>Produits</th><th>Modèles</th></tr></thead><tbody>
    ${SUPPORTS.map(s => `<tr><td><b>${s.nom}</b></td><td>${s.fmt}</td><td>${s.pages}</td><td>${s.prod}</td><td class="doux">${s.note}</td></tr>`).join('')}
    <tr><td><b>Carte de visite</b></td><td>85 × 55 mm</td><td>recto verso</td><td>aucun</td><td class="doux">couleur de la charte, police, illustration</td></tr></tbody></table></div></section>
  <section class="carte"><h2>Vos imprimés et leurs mises en page</h2><div class="matrice-wrap"><table class="matrice"><thead><tr><th>Imprimé</th><th>Format</th>${COLS_MEP.map(k => `<th class="g">${plan(k)}${MEPN[k].nom}</th>`).join('')}<th class="num">Pages</th></tr></thead><tbody>
    ${EN_PLACE.map(m => `<tr><td><span class="nom"><span><b>${m.nom}</b><small>${m.sup} · ${m.src} · <span class="${m.etat[1]}">${m.etat[0]}</span></small></span></span></td><td>${m.fmt}</td>${COLS_MEP.map(k => `<td class="n${m.mep[k] ? '' : ' zero'}">${m.mep[k] || '·'}</td>`).join('')}<td class="num"><b>${m.pages}</b></td></tr>`).join('')}
    </tbody><tfoot><tr><td colspan="${COLS_MEP.length + 3}">Capacité par page : ${MEP.filter(m => m.cap).map(m => `${m.nom}, ${m.cap}`).join(' · ')}. Gabarits A · B · C ; en-têtes : ${ENTETES.map(e => e[1]).join(', ')}.</td></tr></tfoot></table></div></section>`,
};

// ---- Le cas franchisé : la boutique de Wavre reçoit le catalogue de la marque -----------------------------------------
E['franchise-recu'] = {
  titre: 'Franchisé : le catalogue de la marque arrive, Troop l\'adapte à la boutique', actif: 'mes-agents', qui: FRANCHISE,
  html: () => tete('Assistant commercial', 'Les imprimés de votre marque, adaptés à votre boutique : vos produits, vos prix, votre QR et vos coordonnées. La charte reste celle de la marque.') + onglets('catalogues') + `
  <section class="carte"><div class="fil-troop">
    ${troop('<p>La marque vous a préparé <b>« Restaurants et hôtels, hiver 2027 »</b> (12 pages, A4). Je l\'ai comparé à votre boutique : <b>2 produits</b> ne sont pas vendus chez vous (Pain de seigle, Éclair au chocolat) et <b>2 prix</b> diffèrent au comptoir. Il manque vos horaires du 31 décembre.</p><p>Je l\'adapte à Wavre ? Les 4 pages de la marque ne changent pas.</p><div class="choix-rapides"><button class="exemple" type="button"><b>Adapter à ma boutique</b></button><button class="exemple" type="button">Le prendre tel quel</button><button class="exemple" type="button">Voir d\'abord</button></div>')}
  </div></section>
  <div class="colonnes"><div>
    <section class="carte"><h2>Les imprimés de la marque</h2><ul class="afaire">
      <li><div class="txt"><b>Restaurants et hôtels, hiver 2027</b><small class="c-amb">Reçu ce matin · à adapter</small></div><a class="btn" href="?e=franchise-version">Ouvrir</a></li>
      <li><div class="txt"><b>Fêtes de fin d'année 2026</b><small class="c-ok">Adapté · imprimé, 300 exemplaires</small></div><a class="btn" href="#">Voir</a></li>
      <li><div class="txt"><b>Saint-Valentin, leaflet A5</b><small>Pas encore prêt à la marque</small></div></li>
    </ul></section>
    <section class="carte"><h2>Vos imprimés</h2><ul class="afaire"><li><div class="txt"><b>Bon de commande de la boutique</b><small>18 produits · avec description</small></div><a class="btn" href="#">Ouvrir</a></li><li><div class="txt"><b>Cartes de visite</b><small>Logo de la boutique, vert forêt</small></div><a class="btn" href="#">Ouvrir</a></li></ul>
      <div class="actions" style="margin-top:12px"><a class="btn" href="?e=cat-1-catalogue">Créer mon catalogue</a></div></section>
  </div><aside>
    <section class="carte"><h2>Ce qui reste de la marque</h2><ul class="verif"><li>Couverture (avec votre nom), page 2, avant-dernière</li><li>Couleurs, polices, logo de la marque</li><li>Ton des textes</li></ul></section>
    <section class="carte"><h2>Ce qui est à vous</h2><ul class="verif"><li>Vos produits seulement, à vos prix</li><li>La dernière page : votre logo, QR, adresse, horaires</li><li>Vos conditions de commande</li><li>Les pages se recalculent sans les produits retirés, de 8 à 16</li></ul></section>
  </aside></div>`,
};

E['franchise-version'] = {
  titre: 'Franchisé : la version de Wavre, ses prix, sa dernière page, ses conditions de commande', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglets('catalogues') + `<p class="fil"><a href="#">Imprimés de la marque</a> › Restaurants et hôtels, hiver 2027 › Version Wavre</p>
  <h2>Version Wavre <span class="tag ok" style="margin-left:6px">Adaptée</span></h2>
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>Ce qui change chez vous</h2><span class="seg"><a href="#" aria-current="true">FR</a><a href="#">NL</a></span></div>
      <div class="apercu">${vignette(0, WAVRE)}${vignette(2, WAVRE)}${vignette(9, WAVRE)}${vignette(11, WAVRE)}</div>
      <ul class="verif" style="margin-top:14px"><li>Pain de seigle et Éclair au chocolat retirés (non vendus à Wavre) ; toujours 12 pages</li><li>Vos prix : Baguette 1,30 €, Pain de campagne 4,70 €</li><li>Dernière page : votre adresse, vos horaires, le QR de votre webshop</li><li>Couverture : « Fournil Mercier · Wavre »</li></ul></section>
  </div><aside>
    <section class="carte"><h2>Vos conditions de commande</h2><ul class="resume"><li><span>Délai</span><b>48 h</b></li><li><span>Acompte</span><b>30 %</b></li><li><span>Retrait</span><b>en boutique</b></li><li><span>Livraison</span><b>15 km, 5,00 €</b></li><li><span>Fêtes</span><b>commande avant le 28/12</b></li></ul>
      <p class="doux petit">Imprimées sur le bon de commande.</p></section>
    <section class="carte"><h2>Imprimer</h2><div class="pile"><a class="btn primaire" href="#">PDF imprimeur · Wavre</a><a class="btn" href="#">Bon de commande</a><a class="btn" href="#">Lien en ligne</a></div>
      <p class="doux petit" style="margin-top:10px">Exemplaires imprimés : <b>0</b>. Le PDF passe par Validations.</p></section>
  </aside></div>`,
};

E.devis = {
  titre: 'Devis : préparé depuis un e-mail, contrôlé, à valider', actif: 'mes-agents',
  html: () => onglets('devis') + `<h2>Devis Brasserie Garnier, 3 livraisons par semaine</h2>
  <div class="colonnes"><div>
    <section class="carte"><div class="fil-troop">${troop('<p>J\'ai lu l\'e-mail de M. Garnier : <b>20 pains de campagne</b> et <b>40 baguettes</b> par livraison, les lundis, mercredis et vendredis. Voici le devis avec vos tarifs professionnels ; la livraison est offerte (plus de 100 €).</p>')}</div></section>
    <section class="carte"><div class="matrice-wrap"><table class="devis"><thead><tr><th>Produit</th><th class="num">Qté</th><th class="num">Prix HT</th><th class="num">Total HT</th></tr></thead><tbody>
      <tr><td>Pain de campagne 1 kg</td><td class="num"><input type="number" value="20"></td><td class="num">3,90 €</td><td class="num">78,00 €</td></tr>
      <tr><td>Baguette tradition</td><td class="num"><input type="number" value="40"></td><td class="num">1,05 €</td><td class="num">42,00 €</td></tr>
      <tr><td>Livraison avant 10 h</td><td class="num">1</td><td class="num">offerte</td><td class="num">0,00 €</td></tr></tbody>
      <tfoot><tr><td colspan="3">Par livraison</td><td class="num">120,00 €</td></tr><tr><td colspan="3">Par mois (13 livraisons)</td><td class="num">1 560,00 €</td></tr></tfoot></table></div>
      <label class="coche" style="margin-top:12px"><input type="checkbox" checked> Joindre le catalogue « Restaurants et hôtels, hiver 2027 » (PDF, 12 pages, version Namur) et son bon de commande</label></section>
  </div><aside>
    <section class="carte"><h2>Le contrôle</h2><ul class="verif"><li>Prix conformes à vos tarifs professionnels</li><li>Livraison offerte : 120 € dépasse 100 €</li><li>Remise fidélité 3 % annoncée dès le 3e mois, sans remise immédiate</li><li class="amb">Il demande 6 h ; votre tournée part à 7 h : à confirmer</li></ul></section>
    <div class="pile"><a class="btn primaire" href="#">Envoyer pour validation</a><a class="btn" href="#">Voir l'e-mail de réponse</a></div>
  </aside></div>`,
};

E.prospects = {
  titre: 'Prospects : le suivi et les relances proposées', actif: 'mes-agents',
  html: () => onglets('prospects') + `
  <section class="carte"><div class="fil-troop">${troop('<p>Jeudi, <b>3 relances</b> sont prêtes : l\'Hôtel Les Tilleuls (dégustation avant la fin de son contrat), Le Bistrot du Port et Café Lumière (le nouveau catalogue, version de leur boutique). Elles partiront après votre accord.</p><div class="choix-rapides"><button class="exemple" type="button">Voir les 3 relances</button><button class="exemple" type="button">Joindre le catalogue hiver</button></div>')}</div></section>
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
  corps.innerHTML = `<div class="ix"><h1>Assistant commercial, maquette</h1><p class="intro">L'agent Commercial de Trooper devient un assistant complet ; il crée catalogues, leaflets, dépliants et bons de commande avec le module Imprimés et catalogues, dans la charte de la marque, pour la marque et pour chaque franchisé. Données fictives.</p>
    <ol class="ix-liste">${Object.entries(E).map(([k, v]) => `<li><a href="?e=${k}">${k}</a> <small>${v.titre}</small></li>`).join('')}</ol></div>`;
} else {
  document.title = E[e].titre + ' · Maquette Trooper';
  corps.innerHTML = habiller(E[e].actif, E[e].qui) + '<main id="contenu"><div class="bandeau demo"><b>Maquette</b> : données fictives, rien n\'est envoyé ni imprimé.</div>' + E[e].html() + '</main>';
}
})();
