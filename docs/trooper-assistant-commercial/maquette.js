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

// ---- Les devis : la deuxième mission de l'assistant -------------------------------------------------------------
// Un devis part d'une demande (un e-mail, une demande libre, un devis précédent), suit les tarifs et les règles de remise
// du client (page « Règles des devis »), prend sa charte et passe par Validations avant de partir. Le client l'accepte
// en ligne ou signe le PDF. Données fictives.
const NOMS_DV = ['La demande', 'Les lignes et les prix', 'Conditions et message', 'Validation et envoi'];
const etapesDv = n => `<div class="etapes"><div class="en-tete"><span>Nouveau devis · Étape ${n} sur 4</span><span>Brasserie Garnier, D-2026-0042</span></div>
  <div class="barre" aria-hidden="true"><span style="width:${n * 25}%"></span></div>
  <ol class="quatre">${NOMS_DV.map((l, i) => `<li class="${i + 1 < n ? 'fait' : i + 1 === n ? 'ici' : ''}"><span>${i + 1}</span>${l}</li>`).join('')}</ol></div>`;
// Les tarifs professionnels : la colonne « prix_pro » du fichier produits (le prix public reste le prix du webshop).
const PRO = { campagne: 390, baguette: 105, croissant: 95, pac: 105, mie: 260, cereales: 330 };
const LIGNES_DV = [
  { id: 'campagne', q: 20 }, { id: 'baguette', q: 40 },
];
const ldv = (o) => `<li class="${o.cls || ''}"><span class="ph">${o.id ? photo(o.id) : '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17" r="1.8"/><circle cx="17" cy="17" r="1.8"/></svg>'}</span>
  <span class="nom"><b>${o.nom}</b><small>${o.sous}</small></span>
  <span class="qte">${o.qIn ? `<input type="number" value="${o.q}" aria-label="Quantité">` : o.q}</span>
  <span class="prix">${o.prix}</span><span class="tva">${o.tva || '6 %'}</span><span class="tot">${o.tot}</span></li>`;
const LIGNES_HTML = () => LIGNES_DV.map(l => ldv({ id: l.id, nom: P[l.id].nom, sous: `Tarif professionnel · public ${eur(P[l.id].c)}`, q: l.q, qIn: true, prix: eur(PRO[l.id]), tot: eur(PRO[l.id] * l.q) })).join('')
  + ldv({ cls: 'livr', nom: 'Livraison avant 10 h', sous: 'Depuis Namur, 12 km · offerte dès 100 € HT', q: 1, prix: 'offerte', tot: '0,00 €' })
  + ldv({ id: 'croissant', cls: 'opt', nom: 'Croissant beurre, en option', sous: 'Le vendredi seulement · non compté dans le total', q: 30, qIn: true, prix: eur(PRO.croissant), tot: '28,50 €' });
const TOTAUX = `<ul class="tot-dv">
  <li><span>Par livraison, HT</span><b>120,00 €</b></li><li><span>TVA 6 %</span><b>7,20 €</b></li><li class="fort"><span>Par livraison, TTC</span><b>127,20 €</b></li>
  <li class="sep"><span>Par mois (13 livraisons), HT</span><b>1 560,00 €</b></li><li><span>Par mois, TTC</span><b>1 653,60 €</b></li>
  <li class="doux"><span>Dès le 3e mois, fidélité −3 %</span><b>1 513,20 € HT</b></li></ul>`;
const MAIL_GARNIER = `<div class="mail"><div class="mail-t"><span><b>Paul Garnier</b> · Brasserie Garnier</span><span class="date">Mercredi 9 décembre, 18 h 42</span></div><p class="obj">Objet : Pain pour la brasserie</p>
  <p>Bonjour,</p><p>Nous ouvrons le service du midi en janvier. Il nous faudrait <mark>20 pains de campagne</mark> et <mark>40 baguettes</mark>, le <mark>lundi, le mercredi et le vendredi</mark>, livrés <mark>vers 6 h</mark> si possible, à partir du <mark>4 janvier</mark>.</p>
  <p>Et <mark>des croissants le vendredi</mark> ? Pouvez-vous faire <mark>un geste sur le prix</mark> ?</p><p>Bien à vous,<br>Paul Garnier</p></div>`;
const INTRO_DV = 'Merci pour votre demande. Voici notre proposition pour le service du midi : des pains au levain façonnés à la main pendant la nuit, livrés avant 10 h les lundis, mercredis et vendredis, à partir du lundi 4 janvier 2027.';
// Le devis, au format A4, dans la charte du client (pas celle de Trooper).
const devisDoc = () => `<div class="dv-doc"><div class="in">
  <div class="dv-haut"><div class="dv-marque"><i>FM</i><span><b>Fournil Mercier</b><small>Rue Exemple 1, 5000 Namur<br>commandes@fournil-exemple.be · 081 00 00 00</small></span></div>
    <div class="dv-ref"><b>Devis D-2026-0042</b><span>Namur, le 11 décembre 2026</span><span>Valable jusqu'au 10 janvier 2027</span></div></div>
  <div class="dv-client"><span class="kick">Pour</span><b>Brasserie Garnier</b><span>À l'attention de M. Paul Garnier</span><span>Rue Fictive 8, 5000 Namur</span><span>TVA BE 0000.000.001</span></div>
  <h4>Vos pains du midi, trois fois par semaine</h4><p>${INTRO_DV}</p>
  <table><thead><tr><th>Produit</th><th class="r">Qté</th><th class="r">Prix HT</th><th class="r">TVA</th><th class="r">Total HT</th></tr></thead><tbody>
    <tr><td>Pain de campagne 1 kg</td><td class="r">20</td><td class="r">3,90 €</td><td class="r">6 %</td><td class="r">78,00 €</td></tr>
    <tr><td>Baguette tradition</td><td class="r">40</td><td class="r">1,05 €</td><td class="r">6 %</td><td class="r">42,00 €</td></tr>
    <tr><td>Livraison avant 10 h</td><td class="r">1</td><td class="r">offerte</td><td class="r">6 %</td><td class="r">0,00 €</td></tr></tbody>
    <tfoot><tr><td colspan="4">Par livraison, HT</td><td class="r">120,00 €</td></tr><tr><td colspan="4">TVA 6 %</td><td class="r">7,20 €</td></tr><tr class="fort"><td colspan="4">Par livraison, TTC</td><td class="r">127,20 €</td></tr>
    <tr class="mois"><td colspan="4">Par mois, 13 livraisons en moyenne</td><td class="r">1 560,00 € HT<br><small>1 653,60 € TTC</small></td></tr></tfoot></table>
  <p class="opt-d"><b>En option, le vendredi</b> : 30 croissants beurre à 0,95 € HT, soit 28,50 € HT par vendredi.</p>
  <div class="dv-cond"><span class="kick">Conditions</span><ul><li>Livraison les lundis, mercredis et vendredis, avant 10 h, dès le 4 janvier 2027.</li><li>Commande modifiable la veille avant 14 h.</li><li>Remise fidélité de 3 % à partir du troisième mois.</li><li>Prix fermes jusqu'au 31 mars 2027. Paiement à 30 jours fin de mois, par virement.</li></ul></div>
  <div class="dv-accord"><div class="qr-a"><span class="qr">${QR}</span><span><b>Accepter en ligne</b><small>Scannez le code ou suivez le lien de l'e-mail.</small></span></div>
    <div class="sig"><b>Ou bon pour accord</b><small>Date, nom et signature</small></div></div>
  <div class="dv-pied">Fournil Mercier SRL · BE 0000.000.000 · IBAN BE00 0000 0000 0000 · page 1 sur 1</div>
</div></div>`;
const ETATS_DV = { valider: ['À valider', 'c-amb'], vu: ['Vu 2 fois, sans réponse', 'c-amb'], accepte: ['Accepté en ligne le 5/12', 'c-ok'], brouillon: ['Brouillon', 'doux'], expire: ['Expiré le 30/11', 'doux'], refuse: ['Refusé : le prix', 'c-err'] };
const LISTE_DV = [
  ['D-2026-0042', 'Brasserie Garnier', '1 560 € HT par mois', 'valider', 'Préparé ce matin depuis un e-mail', '?e=devis-4-validation', 'Ouvrir'],
  ['D-2026-0041', 'Le Comptoir', '640 € HT par mois', 'vu', 'Envoyé le 8/12 · relance proposée lundi', '?e=devis-suivi', 'Suivre'],
  ['D-2026-0040', 'Auberge du Moulin', '890 € HT par mois', 'accepte', 'Premières livraisons le 4/01', '?e=devis-suivi', 'Voir'],
  ['D-2026-0039', 'Mairie de Jambes, réception du 19/12', '420 € HT, une fois', 'brouillon', 'Il manque le nombre d\'invités', '?e=devis-1-demande', 'Reprendre'],
  ['D-2026-0036', 'Hôtel Les Tilleuls', '1 120 € HT par mois', 'expire', 'Prospect qualifié : le refaire avec le catalogue hiver', '#', 'Refaire'],
  ['D-2026-0035', 'Traiteur Delvaux', '260 € HT, une fois', 'refuse', 'Raison notée dans Contacts', '#', 'Voir'],
];

E.devis = {
  titre: 'Devis : la liste, leur état, et une nouvelle demande', actif: 'mes-agents',
  html: () => tete('Assistant commercial', 'Catalogues, leaflets, bons de commande, devis, réponses et relances, préparés avec vos produits, vos prix et votre charte. Rien ne part sans votre accord.') + onglets('devis') + `
  <section class="carte"><h2>Que voulez-vous chiffrer ?</h2>
    <div class="ac-demande"><textarea rows="2" placeholder="Collez l'e-mail du client, ou écrivez : 60 petits-déjeuners par jour pour l'Hôtel Les Tilleuls"></textarea><button class="btn sombre" type="button">Demander</button></div>
    <p class="doux petit" style="margin-top:8px">Troop chiffre avec vos tarifs et vos règles de remise ; il vous pose une question plutôt que d'inventer un prix.</p></section>
  <div class="kpis"><a class="kpi" href="#"><b>1</b><span>devis à valider</span></a><a class="kpi" href="#"><b>1</b><span>relance proposée lundi</span></a><a class="kpi" href="#"><b>3 sur 5</b><span>devis acceptés depuis septembre</span></a></div>
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>Vos devis</h2><span class="seg"><a href="#" aria-current="true">Tous (6)</a><a href="#">En cours</a><a href="#">Acceptés</a></span></div><ul class="afaire liste-dv">
      ${LISTE_DV.map(d => `<li><div class="txt"><b>${d[1]}</b><small><span class="mono">${d[0]}</span> · ${d[2]} · <span class="${ETATS_DV[d[3]][1]}">${ETATS_DV[d[3]][0]}</span></small><small>${d[4]}</small></div><a class="btn" href="${d[5]}">${d[6]}</a></li>`).join('')}
    </ul></section>
  </div><aside>
    <section class="carte"><h2>Nouveau devis</h2><div class="pile"><a class="btn primaire" href="?e=devis-1-demande">Partir d'un e-mail reçu</a><a class="btn" href="?e=devis-1-demande">Partir d'un devis précédent</a><a class="btn" href="?e=devis-1-demande">Devis vierge</a></div></section>
    <section class="carte petit"><div class="entete-carte"><h2>Ses règles</h2><a href="?e=devis-regles">Voir</a></div><ul class="resume"><li><span>Tarif</span><b>professionnel ou public, selon le contact</b></li><li><span>Remise sans accord</span><b>fidélité 3 % dès le 3e mois</b></li><li><span>Remise avec accord</span><b>jusqu'à 5 %</b></li><li><span>Livraison</span><b>offerte dès 100 € HT</b></li><li><span>Validité</span><b>30 jours</b></li></ul></section>
  </aside></div>`,
};

E['devis-1-demande'] = {
  titre: 'Devis, étape 1 sur 4 : la demande du client, lue par Troop', actif: 'mes-agents',
  html: () => onglets('devis') + etapesDv(1) + `
  <section class="carte"><div class="fil-troop">${troop('<p>J\'ai lu l\'e-mail de <b>M. Garnier</b>. La Brasserie Garnier est déjà dans vos contacts, au <b>tarif professionnel</b>, livrée depuis Namur. J\'ai relevé sa demande ; trois points sont à décider à l\'étape suivante.</p>')}</div></section>
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>La demande</h2><span class="seg"><a href="#" aria-current="true">E-mail reçu</a><a href="#">Demande libre</a><a href="#">Devis précédent</a></span></div>${MAIL_GARNIER}</section>
    <section class="carte"><h2>Ce que Troop a relevé</h2><ul class="resume releve">
      <li><span>Produits</span><b>20 pains de campagne, 40 baguettes</b></li>
      <li><span>Jours</span><b>lundi, mercredi, vendredi</b></li>
      <li><span>Début</span><b>lundi 4 janvier 2027</b></li>
      <li><span>Heure</span><b class="c-amb">vers 6 h ; votre tournée part à 7 h</b></li>
      <li><span>Croissants</span><b class="c-amb">le vendredi, sans quantité</b></li>
      <li><span>Prix</span><b class="c-amb">un geste demandé</b></li></ul></section>
  </div><aside>
    <section class="carte"><div class="entete-carte"><h2>Le client</h2><a class="petit" href="#">Fiche Contacts</a></div><ul class="resume">
      <li><span>Société</span><b>Brasserie Garnier</b></li><li><span>Contact</span><b>Paul Garnier</b></li><li><span>Adresse</span><b>Rue Fictive 8, 5000 Namur</b></li><li><span>TVA</span><b class="mono">BE 0000.000.001</b></li><li><span>Tarif</span><b>Professionnel</b></li><li><span>Livré par</span><b>la boutique de Namur, 12 km</b></li></ul></section>
    <section class="carte"><h2>Le devis</h2><ul class="resume"><li><span>Numéro</span><b class="mono">D-2026-0042</b></li><li><span>Validité</span><b>30 jours, au 10/01/2027</b></li></ul>
      <div class="lignes-opt" style="margin-top:0"><div><span class="lab">Langue</span><span class="seg"><a href="#" aria-current="true">FR</a><a href="#">NL</a></span></div></div></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=devis">Annuler</a><a class="btn primaire" href="?e=devis-2-lignes">Continuer : les lignes et les prix</a></div>`,
};

E['devis-2-lignes'] = {
  titre: 'Devis, étape 2 sur 4 : les lignes, les prix, la remise et les totaux', actif: 'mes-agents',
  html: () => onglets('devis') + etapesDv(2) + `
  <div class="colonnes"><div>
  <section class="carte"><div class="fil-troop">
    ${troop('<p>Vos <b>tarifs professionnels</b> sont appliqués et la livraison est offerte : 120 € HT par livraison dépasse 100 €. Les croissants du vendredi n\'ont pas de quantité : je les mets en option, 30 comme chez Le Comptoir, ou je lui demande ?</p><div class="choix-rapides"><button class="exemple" type="button"><b>30 en option</b></button><button class="exemple" type="button">Lui demander</button></div>')}
    ${troop('30 en option', true)}
    ${troop('<p>Pour le geste : vos règles permettent la <b>fidélité de 3 % dès le 3e mois</b>, sans accord. Une remise immédiate, jusqu\'à 5 %, demande l\'accord de Sophie Mercier.</p><div class="choix-rapides"><button class="exemple" type="button"><b>Fidélité 3 % dès le 3e mois</b></button><button class="exemple" type="button">5 % tout de suite, avec accord</button></div>')}
    ${troop('Fidélité 3 % dès le 3e mois', true)}
  </div></section>
  <section class="carte"><div class="entete-carte"><h2>Les lignes <small class="doux petit" style="font-family:var(--t-font);font-weight:400">par livraison</small></h2><span class="seg"><a href="#">Une fois</a><a href="#" aria-current="true">À chaque livraison</a></span></div>
    <div class="ldv-t" aria-hidden="true"><span></span><span>Produit</span><span>Qté</span><span>Prix HT</span><span>TVA</span><span>Total HT</span></div>
    <ul class="ldv">${LIGNES_HTML()}</ul>
    <div class="repondre"><input type="search" placeholder="Ajouter un produit de votre liste, ou une ligne libre"><button class="btn" type="button">Ajouter</button></div>
    <p class="doux petit" style="margin-top:10px">3 livraisons par semaine, 13 par mois en moyenne. Les prix viennent de votre liste de produits, colonne « prix_pro ».</p></section>
  </div><aside>
    <section class="carte"><h2>Les totaux</h2>${TOTAUX}</section>
    <section class="carte"><h2>Le contrôle</h2><ul class="verif"><li>2 produits au tarif professionnel</li><li>Livraison offerte : 120 € HT dépasse 100 €</li><li>Remise dans vos règles : fidélité 3 %, sans accord</li><li>TVA 6 % sur chaque ligne</li><li class="amb">Il demande 6 h ; votre tournée part à 7 h : à dire dans le message</li></ul>
      <p class="petit" style="margin-top:10px"><a href="?e=devis-regles">Les règles des devis</a></p></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=devis-1-demande">Retour</a><a class="btn primaire" href="?e=devis-3-conditions">Continuer : conditions et message</a></div>`,
};

E['devis-3-conditions'] = {
  titre: 'Devis, étape 3 sur 4 : les conditions, le mot d\'introduction et l\'e-mail', actif: 'mes-agents',
  html: () => onglets('devis') + etapesDv(3) + `
  <div class="colonnes"><div>
  <section class="carte"><h2>Les conditions</h2><div class="champs-cat deux">
    <label>Validité <select><option>30 jours, jusqu'au 10/01/2027</option><option>15 jours</option><option>60 jours</option></select></label>
    <label>Paiement <select><option>30 jours fin de mois, virement</option><option>À la livraison</option><option>Acompte de 30 %</option></select></label>
    <label>Début des livraisons <input type="text" value="Lundi 4 janvier 2027"></label>
    <label>Heure de livraison <select><option>Avant 10 h, votre tournée</option><option>Vers 6 h, à confirmer</option></select></label>
    <label>Prix fermes <select><option>Jusqu'au 31/03/2027</option><option>3 mois</option><option>6 mois</option></select></label>
    <label>Modification <select><option>La veille avant 14 h</option><option>48 h avant</option></select></label></div>
    <p class="doux petit" style="margin-top:10px">Proposées par vos règles ; ce devis seul peut s'en écarter, la règle ne change pas.</p></section>
  <section class="carte"><h2>Le mot d'introduction</h2><textarea rows="4">${INTRO_DV}</textarea>
    <p class="doux petit" style="margin:8px 0 10px">Écrit par Troop dans le ton de votre charte : chaleureux et artisanal. Aucun mot à éviter.</p>
    <div class="choix-rapides"><button class="exemple" type="button">Plus court</button><button class="exemple" type="button">Plus formel</button><button class="exemple" type="button">Proposer la dégustation offerte</button></div></section>
  <section class="carte"><h2>L'e-mail qui l'accompagne</h2>
    <ul class="resume"><li><span>À</span><b>Paul Garnier, Brasserie Garnier</b></li><li><span>Objet</span><b>Votre devis : le pain du midi dès le 4 janvier</b></li></ul>
    <textarea rows="7">Bonjour Monsieur Garnier,

Merci pour votre demande. Vous trouverez notre devis en pièce jointe : 20 pains de campagne et 40 baguettes, les lundis, mercredis et vendredis, livrés avant 10 h, à partir du 4 janvier. Notre tournée part à 7 h : une livraison à 6 h n'est pas possible pour l'instant.

Les croissants du vendredi sont en option. Dès le troisième mois, nous appliquons une remise fidélité de 3 %.

Vous pouvez accepter le devis en ligne, en un clic.

L'équipe Fournil Mercier</textarea>
    <div class="lignes-opt"><div><span class="lab">Joindre</span><label class="coche"><input type="checkbox" checked> Le devis en PDF</label><label class="coche"><input type="checkbox" checked> Le lien pour l'accepter en ligne</label><label class="coche"><input type="checkbox" checked> Le catalogue « Restaurants et hôtels, hiver 2027 », version Namur</label></div></div></section>
  </div><aside>
    <section class="carte"><h2>Résumé</h2><ul class="resume"><li><span>Client</span><b>Brasserie Garnier</b></li><li><span>Par livraison</span><b>120,00 € HT</b></li><li><span>Par mois</span><b>1 560,00 € HT</b></li><li><span>Remise</span><b>fidélité 3 % dès le 3e mois</b></li><li><span>Option</span><b>30 croissants le vendredi</b></li></ul></section>
    <section class="carte petit"><h2>La charte</h2><p>Le PDF prend votre logo, vos couleurs et vos polices, comme vos catalogues : <b>${CHARTE.version}</b>.</p><div class="pastilles">${CHARTE.couleurs.map(c => `<span title="${c[0]}" style="background:${c[1]}"></span>`).join('')}</div></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=devis-2-lignes">Retour</a><a class="btn primaire" href="?e=devis-4-validation">Continuer : la validation</a></div>`,
};

const CHECKS_DV = [
  ['ok', 'Prix', 'Tarif professionnel du 2 décembre, sur chaque ligne', ''],
  ['ok', 'Remise', 'Fidélité 3 % dès le 3e mois : dans vos règles, sans accord', ''],
  ['ok', 'TVA et totaux', '6 % ; HT, TVA et TTC justes, par livraison et par mois', ''],
  ['ok', 'Mentions', 'Numéro d\'entreprise, IBAN, validité, conditions de paiement', ''],
  ['question', 'Heure', 'Il demande 6 h ; le devis dit avant 10 h, l\'e-mail l\'explique', ''],
  ['ok', 'Charte', 'Logo, couleurs, polices ; le texte suit votre ton', ''],
  ['ok', 'Pièces jointes', 'Catalogue hiver, version Namur : PDF prêt', ''],
];
E['devis-4-validation'] = {
  titre: 'Devis, étape 4 sur 4 : le devis dans votre charte, les contrôles, l\'envoi par Validations', actif: 'mes-agents',
  html: () => onglets('devis') + etapesDv(4) + `
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>Le devis</h2><span class="doux petit">A4, 1 page · <a href="?e=devis-document">Agrandir</a></span></div>${devisDoc()}</section>
  </div><aside>
    <section class="carte"><h2>Les contrôles</h2><ul class="checks">${CHECKS_DV.map(c => `<li class="k-${c[0]}"><b>${c[1]}</b><span>${c[2]}</span></li>`).join('')}</ul></section>
    <section class="carte"><h2>Envoyer</h2><div class="pile"><a class="btn primaire" href="#">Envoyer pour validation</a><a class="btn" href="?e=devis-client">Voir comme le client</a><a class="btn" href="#">Télécharger le PDF</a></div>
      <p class="doux petit" style="margin-top:10px">Sophie Mercier le valide dans Validations ; il part ensuite par e-mail, avec le lien pour l'accepter en ligne. Coût : 2 crédits.</p></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=devis-3-conditions">Retour</a></div>`,
};

E['devis-document'] = {
  titre: 'Le devis en PDF : A4, dans la charte du client', actif: 'mes-agents',
  html: () => onglets('devis') + `<p class="fil"><a href="?e=devis">Devis</a> › Brasserie Garnier › D-2026-0042</p>
  <div class="dv-seul">${devisDoc()}</div>
  <div class="actions"><a class="btn" href="?e=devis-4-validation">Retour</a><a class="btn" href="#">Télécharger le PDF</a></div>`,
};

// La page que reçoit le client : aux couleurs du Fournil, pas de Trooper ; il l'ouvre depuis l'e-mail, sans compte.
E['devis-client'] = {
  titre: 'Côté client : le devis en ligne, accepté en un clic', nu: true,
  html: () => `<div class="dvc"><header class="dvc-haut"><span class="dv-marque"><i>FM</i><b>Fournil Mercier</b></span><span class="langues"><a href="#" aria-current="true">FR</a><a href="#">NL</a></span></header>
  <main class="dvc-corps">
    <p class="kick">Devis D-2026-0042 · valable jusqu'au 10 janvier 2027</p>
    <h1>Vos pains du midi, trois fois par semaine</h1>
    <p class="dvc-pour">Pour la <b>Brasserie Garnier</b>, à l'attention de M. Paul Garnier</p>
    <section class="dvc-carte"><ul class="dvc-l">
      <li><span>${photo('campagne')}</span><b>Pain de campagne 1 kg</b><small>20 × 3,90 €</small><em>78,00 €</em></li>
      <li><span>${photo('baguette')}</span><b>Baguette tradition</b><small>40 × 1,05 €</small><em>42,00 €</em></li>
      <li><span class="livr"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17" r="1.8"/><circle cx="17" cy="17" r="1.8"/></svg></span><b>Livraison avant 10 h</b><small>offerte</small><em>0,00 €</em></li></ul>
      <ul class="dvc-tot"><li><span>Par livraison, HT</span><b>120,00 €</b></li><li><span>TVA 6 %</span><b>7,20 €</b></li><li class="fort"><span>Par livraison, TTC</span><b>127,20 €</b></li><li><span>Par mois, 13 livraisons</span><b>1 560,00 € HT</b></li></ul>
      <p class="dvc-opt"><b>En option, le vendredi</b> : 30 croissants beurre, 28,50 € HT. <label><input type="checkbox"> Je les ajoute à chaque vendredi</label></p></section>
    <section class="dvc-carte"><h2>Conditions</h2><ul class="dvc-cond"><li>Les lundis, mercredis et vendredis, avant 10 h, dès le 4 janvier 2027</li><li>Commande modifiable la veille avant 14 h</li><li>Remise fidélité de 3 % à partir du troisième mois</li><li>Prix fermes jusqu'au 31 mars 2027 ; paiement à 30 jours fin de mois</li></ul></section>
    <section class="dvc-carte"><h2>Votre accord</h2>
      <label class="dvc-champ">Nom <input type="text" value="Paul Garnier"></label>
      <label class="dvc-coche"><input type="checkbox" checked> J'accepte ce devis et ses conditions, au nom de la Brasserie Garnier.</label>
      <div class="dvc-btns"><a class="dvc-btn plein" href="#">Accepter le devis</a><a class="dvc-btn" href="#">Demander une modification</a></div>
      <p class="dvc-note"><a href="#">Télécharger le PDF</a> · Une question ? 081 00 00 00</p></section>
  </main>
  <footer class="dvc-pied">Fournil Mercier SRL · Rue Exemple 1, 5000 Namur · BE 0000.000.000</footer></div>`,
};

E['devis-suivi'] = {
  titre: 'Le suivi d\'un devis envoyé : ouvert, relancé, accepté', actif: 'mes-agents',
  html: () => onglets('devis') + `<p class="fil"><a href="?e=devis">Devis</a> › Le Comptoir › D-2026-0041</p>
  <h2>Le Comptoir, 640 € HT par mois <span class="c-amb petit" style="font-family:var(--t-font);font-weight:500;margin-left:6px">Vu 2 fois, sans réponse</span></h2>
  <div class="colonnes"><div>
    <section class="carte"><div class="fil-troop">${troop('<p>Le Comptoir a ouvert le devis le <b>8</b> et le <b>10 décembre</b> et téléchargé le PDF, sans répondre. Il expire le 7 janvier. Je propose une relance <b>lundi 14 décembre à 10 h</b>, par e-mail, avec une dégustation offerte.</p><div class="choix-rapides"><button class="exemple" type="button"><b>Oui, cette relance</b></button><button class="exemple" type="button">Sans la dégustation</button><button class="exemple" type="button">Attendre une semaine</button></div>')}</div></section>
    <section class="carte"><h2>La relance proposée</h2><ul class="resume"><li><span>À</span><b>Claire Fontaine, Le Comptoir</b></li><li><span>Quand</span><b>lundi 14 décembre, 10 h</b></li></ul>
      <textarea rows="5">Bonjour Madame Fontaine,

Avez-vous pu regarder notre devis pour vos pains et viennoiseries ? Si vous le souhaitez, nous passons vous faire goûter le pain de campagne et le croissant, sans engagement, la semaine prochaine.

L'équipe Fournil Mercier</textarea>
      <div class="actions" style="margin-top:12px"><a class="btn" href="#">Modifier le devis</a><a class="btn primaire" href="#">Envoyer la relance pour validation</a></div></section>
  </div><aside>
    <section class="carte"><h2>Son histoire</h2><ol class="chrono">
      <li><b>7/12</b><span>Préparé par Troop depuis un appel noté dans Contacts</span></li>
      <li><b>8/12</b><span>Validé par Sophie Mercier, envoyé à 9 h 12</span></li>
      <li><b>8/12</b><span>Ouvert, 14 h 30</span></li>
      <li><b>10/12</b><span>Ouvert de nouveau, PDF téléchargé</span></li>
      <li class="a-venir"><b>14/12</b><span>Relance proposée</span></li>
      <li class="a-venir"><b>7/01</b><span>Fin de validité</span></li></ol></section>
    <section class="carte petit"><h2>Après un accord</h2><p>Auberge du Moulin a accepté en ligne le 5/12. Troop a proposé, chaque envoi par Validations :</p><ul class="verif"><li>La fiche mise à jour dans Contacts : client, tarif professionnel</li><li>La boutique de Namur prévenue : première livraison le 4/01</li><li>Le bon de commande et le catalogue envoyés au client</li></ul></section>
  </aside></div>`,
};

E['devis-regles'] = {
  titre: 'Les règles des devis : tarifs, TVA, remises, livraison, conditions, franchisés', actif: 'mes-agents',
  html: () => onglets('devis') + `<h1>Les règles de vos devis</h1><p class="intro">Troop chiffre seulement avec ces règles. Ce qu'elles ne disent pas, il vous le demande.</p>
  <div class="colonnes"><div>
    <section class="carte"><h2>Les tarifs</h2><ul class="resume"><li><span>Public</span><b>le prix de votre liste de produits</b></li><li><span>Professionnel</span><b>la colonne « prix_pro », 17 produits sur 17</b></li><li><span>Par contact</span><b>le tarif se choisit dans Contacts</b></li></ul>
      <p class="doux petit">Un produit sans prix professionnel n'est pas chiffré : Troop le signale.</p></section>
    <section class="carte"><h2>Les remises</h2><table class="regles-t"><thead><tr><th>Remise</th><th>Quand</th><th>Accord</th></tr></thead><tbody>
      <tr><td>Fidélité 3 %</td><td>dès le 3e mois d'un contrat</td><td class="c-ok">sans accord</td></tr>
      <tr><td>Volume 5 %</td><td>au-delà de 2 000 € HT par mois</td><td class="c-ok">sans accord</td></tr>
      <tr><td>Immédiate, jusqu'à 5 %</td><td>sur demande du client</td><td class="c-amb">Sophie Mercier</td></tr>
      <tr><td>Au-delà de 5 %</td><td>jamais proposée par Troop</td><td class="doux">vous-même</td></tr></tbody></table></section>
    <section class="carte"><h2>Livraison et TVA</h2><ul class="resume"><li><span>Livraison</span><b>offerte dès 100 € HT, sinon 8,00 € HT</b></li><li><span>Zone</span><b>20 km autour de la boutique</b></li><li><span>Tournée</span><b>départ 7 h, livré avant 10 h</b></li><li><span>TVA</span><b>6 % : pains, viennoiseries, pâtisseries, livraison</b></li></ul></section>
  </div><aside>
    <section class="carte"><h2>Le devis</h2><ul class="resume"><li><span>Numéro</span><b class="mono">D-AAAA-0000</b></li><li><span>Validité</span><b>30 jours</b></li><li><span>Paiement</span><b>30 jours fin de mois</b></li><li><span>Prix fermes</span><b>3 mois</b></li><li><span>Validation</span><b>toujours, par Validations</b></li></ul>
      <p class="doux petit">Mentions lues sur la page Entreprise : numéro d'entreprise, adresse, IBAN.</p></section>
    <section class="carte"><h2>Les franchisés</h2><ul class="verif"><li>Chaque boutique a ses tarifs et sa numérotation (D-WAV-…)</li><li>La marque fixe la remise maximale et les mentions</li><li>Une boutique ne voit pas les devis des autres</li><li>Le devis prend la charte de la marque, avec l'adresse de la boutique</li></ul></section>
    <div class="pile"><a class="btn primaire" href="#">Enregistrer les règles</a></div>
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

// ---- Les bureaux : les demandes de bureau et leur onboarding (12/12/2026) ---------------------------------------
// Une demande arrive par le formulaire Meta ou par la page d'atterrissage (ou se saisit à la main). Elle va au magasin dont
// la zone de chalandise contient son code postal ; sinon, au siège, qui la relie. Le franchisé mène l'onboarding avec
// l'assistant (Fiche, Devis, Accord, Livraison, En ligne). « En ligne » : le bureau est client actif, livré.
const ONGLETS_BX = [['accueil', 'Accueil'], ['catalogues', 'Imprimés et catalogues'], ['devis', 'Devis'], ['bureaux', 'Bureaux'], ['prospects', 'Prospects'], ['historique', 'Historique']];
const onglBx = ici => `<nav class="ac-onglets" aria-label="Assistant commercial">${ONGLETS_BX.map(([k, l]) => `<a href="${k === 'bureaux' ? '?e=bx-bureaux' : '#'}"${k === ici ? ' aria-current="page"' : ''}>${l}${k === 'bureaux' ? ' <b class="nb">2</b>' : ''}</a>`).join('')}</nav>`;
const SIEGE = ['Fournil Mercier', 'Sophie Mercier · Administrateur'];
const NOMS_BX = ['Fiche', 'Devis', 'Accord', 'Livraison', 'En ligne'];
const pas = n => `<span class="bx-pas" aria-label="${n} étapes sur 5">${[1, 2, 3, 4, 5].map(i => `<i${i <= n ? ' class="f"' : ''}></i>`).join('')}</span>`;
const etapesBx = n => `<div class="etapes"><div class="en-tete"><span>Onboarding · Étape ${n} sur 5</span><span>Assurances Delcour, Wavre</span></div>
  <div class="barre" aria-hidden="true"><span style="width:${n * 20}%"></span></div>
  <ol>${NOMS_BX.map((l, i) => `<li class="${i + 1 < n ? 'fait' : i + 1 === n ? 'ici' : ''}"><span>${i + 1}</span>${l}</li>`).join('')}</ol></div>`;
const src = s => `<span class="tag ${s === 'Meta' ? 'info' : ''}">${s}</span>`;
const DEMANDE_DELCOUR = `<ul class="resume">
  <li><span>Société</span><b>Assurances Delcour</b></li><li><span>Contact</span><b>Anne Delcour</b></li>
  <li><span>E-mail</span><b>a.delcour@exemple.be</b></li><li><span>Téléphone</span><b>010 00 00 12</b></li>
  <li><span>Adresse</span><b>Avenue Fictive 21, 1300 Wavre</b></li><li><span>Personnes</span><b>40</b></li></ul>`;

E['bx-bureaux'] = {
  titre: 'Bureaux (franchisé) : les demandes reçues, l\'onboarding, les bureaux en ligne', actif: 'mes-agents', qui: FRANCHISE,
  html: () => tete('Assistant commercial', 'Les demandes des bureaux de votre zone arrivent ici, depuis la publicité Meta et la page de la marque. Troop vous guide jusqu\'à la première livraison. Rien ne part sans votre accord.') + onglBx('bureaux') + `
  <div class="kpis"><a class="kpi" href="#"><b>2</b><span>demandes à commencer, dont 1 depuis 26 h</span></a><a class="kpi" href="#"><b>3</b><span>bureaux en onboarding</span></a><a class="kpi" href="#"><b>12</b><span>bureaux en ligne</span></a></div>
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>Demandes reçues</h2><span class="seg"><a href="#" aria-current="true">Wavre</a><a href="#">Rixensart</a></span></div><ul class="afaire">
      <li class="bx-li"><div class="txt"><b>Assurances Delcour, 1300 Wavre</b><small class="bx-ligne">${src('Meta')} 40 personnes · reçue hier à 8 h 14 <span class="c-amb">en attente depuis 26 h</span></small></div><a class="btn primaire" href="?e=bx-demande">Commencer</a></li>
      <li class="bx-li"><div class="txt"><b>Studio Pixelle, 1310 La Hulpe</b><small class="bx-ligne">${src('Page de la marque')} 12 personnes · reçue ce matin à 9 h 02</small></div><a class="btn" href="?e=bx-demande">Ouvrir</a></li>
    </ul></section>
    <section class="carte"><h2>En onboarding</h2><ul class="afaire">
      <li class="bx-li"><div class="txt"><b>Cabinet Verhaegen</b><small class="bx-ligne">${pas(3)} Accord reçu · reste la livraison</small></div><a class="btn" href="?e=bx-4-livraison">Reprendre</a></li>
      <li class="bx-li"><div class="txt"><b>Coworking La Verrière</b><small class="bx-ligne">${pas(2)} <span class="c-amb">Devis envoyé le 8/12, sans réponse</span></small></div><a class="btn" href="?e=bx-3-accord">Reprendre</a></li>
      <li class="bx-li"><div class="txt"><b>Bureau d'études Moreau</b><small class="bx-ligne">${pas(1)} Fiche à compléter : numéro de TVA</small></div><a class="btn" href="?e=bx-1-fiche">Reprendre</a></li>
    </ul></section>
    <section class="carte"><div class="entete-carte"><h2>En ligne</h2><a class="petit" href="#">Voir les 12</a></div><ul class="afaire">
      <li><div class="txt"><b>Agence Lumen</b><small class="c-ok">En ligne depuis le 2/12 · mardi et jeudi, 8 h à 9 h</small></div></li>
      <li><div class="txt"><b>Notaires Dumont et Lebrun</b><small class="c-ok">En ligne depuis le 18/11 · du lundi au vendredi, 7 h 30</small></div></li>
    </ul></section>
  </div><aside>
    <section class="carte"><div class="entete-carte"><h2>Votre zone</h2><span class="doux petit">fixée par la marque</span></div><ul class="resume">
      <li><span>Wavre</span><b class="mono">1300, 1301, 1310, 1320</b></li><li><span>Rixensart</span><b class="mono">1330, 1331, 1332</b></li></ul>
      <p class="doux petit">Une demande d'un code postal de votre zone vous arrive directement. Hors zone, elle va au siège.</p></section>
    <section class="carte"><h2>Une demande par téléphone ?</h2><div class="pile"><a class="btn" href="?e=bx-saisie">Ajouter une demande</a></div></section>
    <section class="carte petit"><h2>Ses limites</h2><ul><li>Ne répond pas au bureau sans votre accord.</li><li>Ne supprime aucune demande : on la classe, avec un motif.</li><li>Ne passe un bureau « En ligne » qu'avec un devis accepté et une livraison planifiée.</li><li>Ne montre jamais les demandes d'un autre magasin.</li></ul></section>
  </aside></div>`,
};

E['bx-demande'] = {
  titre: 'Une demande de bureau : la demande Meta, sa zone, et Commencer', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + `<p class="fil"><a href="?e=bx-bureaux">Bureaux</a> › Demandes reçues › Assurances Delcour</p>
  <h2>Assurances Delcour <span class="c-amb petit" style="font-family:var(--t-font);font-weight:500;margin-left:6px">En attente depuis 26 h</span></h2>
  <div class="colonnes"><div>
    <section class="carte"><div class="fil-troop">${troop('<p>Une demande de la publicité <b>« Bureaux, hiver 2027 »</b> : <b>40 personnes</b>, à Wavre, dans votre zone. Aucun bureau de ce nom ni cette adresse e-mail dans vos contacts. Je peux préparer la fiche et un devis depuis cette demande.</p>')}</div></section>
    <section class="carte"><h2>La demande</h2>${DEMANDE_DELCOUR}</section>
    <section class="carte"><h2>Les réponses au formulaire</h2><ul class="resume">
      <li><span>Pour quoi ?</span><b>Petits-déjeuners d'équipe</b></li><li><span>Quels jours ?</span><b>mardi et jeudi</b></li>
      <li><span>À partir de quand ?</span><b>début janvier</b></li><li><span>Message</span><b>Plutôt sucré, quelques options sans gluten.</b></li></ul></section>
  </div><aside>
    <section class="carte"><h2>D'où elle vient</h2><ul class="resume">
      <li><span>Source</span><b>Formulaire Meta</b></li><li><span>Publicité</span><b>Bureaux, hiver 2027</b></li><li><span>Page</span><b>Fournil Mercier</b></li><li><span>Reçue</span><b>hier, 8 h 14</b></li>
      <li><span>Zone</span><b class="c-ok">1300 : Wavre</b></li><li><span>Doublon</span><b class="c-ok">aucun</b></li></ul></section>
    <section class="carte"><h2>Que faire ?</h2><div class="pile"><a class="btn primaire" href="?e=bx-1-fiche">Commencer l'onboarding</a><a class="btn" href="#">Rendre au siège</a><a class="btn" href="?e=bx-classer">Classer</a></div>
      <p class="doux petit" style="margin-top:10px">Rendre au siège : la demande n'est pas pour votre magasin. Classer : elle n'aboutira pas ; elle reste lisible.</p></section>
  </aside></div>`,
};

E['bx-1-fiche'] = {
  titre: 'Onboarding, étape 1 sur 5 : la fiche du bureau, remplie depuis la demande', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + etapesBx(1) + `
  <section class="carte"><div class="fil-troop">${troop('<p>J\'ai rempli la fiche avec la demande. Il manque le <b>numéro de TVA</b> et l\'<b>adresse de facturation</b> : je ne les invente pas.</p>')}</div></section>
  <div class="colonnes"><div>
    <section class="carte"><h2>Le bureau</h2><div class="champs-cat deux">
      <label>Société <input type="text" value="Assurances Delcour"></label><label>Contact <input type="text" value="Anne Delcour"></label>
      <label>E-mail <input type="email" value="a.delcour@exemple.be"></label><label>Téléphone <input type="text" value="010 00 00 12"></label>
      <label>Adresse <input type="text" value="Avenue Fictive 21"></label><label>Code postal, ville <input type="text" value="1300 Wavre"></label>
      <label>Numéro de TVA <small class="c-amb">à demander</small><input type="text" placeholder="BE 0000.000.000"></label><label>Personnes <input type="number" value="40"></label>
      <label>Facturation <select><option>À la même adresse</option><option>À une autre adresse</option></select></label><label>Langue <select><option>Français</option><option>Néerlandais</option></select></label></div></section>
  </div><aside>
    <section class="carte"><h2>La demande</h2><ul class="resume"><li><span>Source</span><b>Formulaire Meta</b></li><li><span>Reçue</span><b>hier, 8 h 14</b></li><li><span>Pour quoi ?</span><b>petits-déjeuners</b></li><li><span>Jours</span><b>mardi et jeudi</b></li></ul></section>
    <section class="carte"><h2>Livré par</h2><ul class="resume"><li><span>Magasin</span><b>Wavre</b></li><li><span>Tarif</span><b>professionnel</b></li></ul></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=bx-demande">Retour</a><a class="btn primaire" href="?e=bx-2-devis">Continuer : le devis</a></div>`,
};

E['bx-2-devis'] = {
  titre: 'Onboarding, étape 2 sur 5 : le devis, préparé avec l\'assistant Devis', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + etapesBx(2) + `
  <section class="carte"><div class="fil-troop">${troop('<p>J\'ai ouvert un devis <b>brouillon</b> pour Assurances Delcour, au tarif professionnel de Wavre : 40 viennoiseries et 4 pains de mie, <b>mardi et jeudi</b>, à partir du 5 janvier. Les options sans gluten ne sont pas dans vos produits : je les ai laissées de côté et je le dis dans le message.</p>')}</div></section>
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>Le devis lié</h2><span class="c-amb petit">Brouillon</span></div><ul class="resume">
      <li><span>Numéro</span><b class="mono">D-WAV-2026-0012</b></li><li><span>Livraisons</span><b>mardi et jeudi, 9 par mois</b></li>
      <li><span>Par livraison, HT</span><b>59,20 €</b></li><li><span>Par mois, HT</span><b>532,80 €</b></li><li><span>Validité</span><b>30 jours, au 13/01/2027</b></li></ul>
      <div class="actions"><a class="btn" href="?e=devis-2-lignes">Ouvrir dans Devis</a><a class="btn" href="?e=devis-4-validation">Envoyer pour validation</a></div></section>
  </div><aside>
    <section class="carte petit"><h2>Cette étape</h2><ul class="verif"><li>Faite dès qu'un devis est lié au bureau</li><li>Le devis suit vos règles : tarif, remises, livraison</li><li>Il part après Validations, comme tout devis</li></ul></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=bx-1-fiche">Retour</a><a class="btn primaire" href="?e=bx-3-accord">Continuer : l'accord</a></div>`,
};

E['bx-3-accord'] = {
  titre: 'Onboarding, étape 3 sur 5 : l\'accord du bureau sur le devis', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + etapesBx(3) + `
  <section class="carte"><div class="fil-troop">${troop('<p>Anne Delcour a <b>accepté le devis en ligne</b> le 16 décembre à 11 h 40. L\'étape est faite ; il reste à planifier la livraison.</p>')}</div></section>
  <div class="colonnes"><div>
    <section class="carte"><h2>Le devis D-WAV-2026-0012</h2><ol class="chrono">
      <li><b>14/12</b><span>Validé par Julie Lambert, envoyé à 10 h 05</span></li>
      <li><b>14/12</b><span>Ouvert, 14 h 20</span></li>
      <li><b>16/12</b><span class="c-ok">Accepté en ligne, 11 h 40</span></li></ol></section>
  </div><aside>
    <section class="carte petit"><h2>Sans réponse ?</h2><p>Tant que le devis n'est pas accepté, l'étape attend. Troop propose une relance, que vous validez, depuis le <a href="?e=devis-suivi">suivi du devis</a>.</p></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=bx-2-devis">Retour</a><a class="btn primaire" href="?e=bx-4-livraison">Continuer : la livraison</a></div>`,
};

E['bx-4-livraison'] = {
  titre: 'Onboarding, étape 4 sur 5 : la livraison planifiée (jours, créneau, accès, contact)', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + etapesBx(4) + `
  <div class="colonnes"><div>
    <section class="carte"><h2>Les jours et le créneau</h2>
      <div class="lignes-opt" style="margin-top:0"><div><span class="lab">Jours</span><div class="bx-jours">${['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi'].map(j => `<label class="coche"><input type="checkbox"${j === 'mardi' || j === 'jeudi' ? ' checked' : ''}> ${j}</label>`).join('')}</div></div></div>
      <div class="champs-cat deux" style="margin-top:12px"><label>Créneau <select><option>8 h à 9 h</option><option>7 h à 8 h</option><option>9 h à 10 h</option></select></label><label>Première livraison <input type="text" value="mardi 5 janvier 2027"></label></div></section>
    <section class="carte"><h2>Sur place</h2><div class="champs-cat deux">
      <label>Adresse de livraison <input type="text" value="Avenue Fictive 21, 1300 Wavre"></label><label>Contact sur place <input type="text" value="Accueil, Marc · 010 00 00 13"></label></div>
      <label style="margin-top:12px">Accès <textarea rows="2">Entrée par le parking arrière, sonnette « Livraisons », 2e étage, cuisine à gauche.</textarea></label></section>
  </div><aside>
    <section class="carte"><h2>Ce que dit le devis</h2><ul class="resume"><li><span>Jours</span><b>mardi et jeudi</b></li><li><span>Début</span><b>mardi 5 janvier</b></li><li><span>Livré</span><b>avant 10 h</b></li></ul>
      <p class="doux petit">Troop signale un écart entre le devis et la livraison planifiée.</p></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=bx-3-accord">Retour</a><a class="btn primaire" href="?e=bx-5-en-ligne">Continuer : passer en ligne</a></div>`,
};

E['bx-5-en-ligne'] = {
  titre: 'Onboarding, étape 5 sur 5 : les contrôles, puis « Passer en ligne »', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + etapesBx(5) + `
  <div class="colonnes"><div>
    <section class="carte"><h2>Avant de passer en ligne</h2><ul class="verif">
      <li>Fiche complète : TVA BE 0000.000.012, facturation à la même adresse</li>
      <li>Devis D-WAV-2026-0012 accepté le 16/12</li>
      <li>Livraison planifiée : mardi et jeudi, 8 h à 9 h, à partir du 5/01</li>
      <li>Accès et contact sur place renseignés</li></ul></section>
    <section class="carte"><h2>Une fois en ligne</h2><p>Assurances Delcour passe dans vos bureaux <b>En ligne</b>, avec ses jours de livraison. Ses commandes suivent le devis accepté.</p></section>
  </div><aside>
    <section class="carte"><h2>Passer en ligne</h2><div class="pile"><a class="btn primaire" href="?e=bx-bureaux">Passer Assurances Delcour en ligne</a></div>
      <p class="doux petit" style="margin-top:10px">Réservé aux personnes qui valident : Julie Lambert.</p></section>
  </aside></div>
  <div class="actions"><a class="btn" href="?e=bx-4-livraison">Retour</a></div>`,
};

E['bx-classer'] = {
  titre: 'Classer une demande qui n\'aboutit pas : le motif, et elle reste lisible', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + `<p class="fil"><a href="?e=bx-bureaux">Bureaux</a> › Studio Pixelle › Classer</p>
  <div class="colonnes"><div>
    <section class="carte"><h2>Classer la demande de Studio Pixelle</h2>
      <div class="pile" style="gap:8px">${['Pas intéressé', 'Hors budget', 'Doublon', 'Injoignable après 3 essais', 'Autre'].map((m, i) => `<label class="coche"><input type="radio" name="motif"${i === 3 ? ' checked' : ''}> ${m}</label>`).join('')}</div>
      <label style="margin-top:12px">Note <small>facultative</small><textarea rows="2">Appelée le 12, le 14 et le 16 décembre, sans réponse ; e-mail resté sans réponse.</textarea></label>
      <div class="actions" style="margin-top:14px"><a class="btn" href="?e=bx-bureaux">Annuler</a><a class="btn primaire" href="?e=bx-bureaux">Classer la demande</a></div></section>
  </div><aside>
    <section class="carte petit"><h2>Une demande classée</h2><ul><li>Ne se supprime pas : elle reste dans « Classées ».</li><li>Se rouvre, à l'étape où elle était.</li><li>Sur demande de la personne, ses coordonnées s'effacent (RGPD).</li></ul></section>
  </aside></div>`,
};

E['bx-saisie'] = {
  titre: 'Ajouter une demande reçue par téléphone ou par e-mail', actif: 'mes-agents', qui: FRANCHISE,
  html: () => onglBx('bureaux') + `<p class="fil"><a href="?e=bx-bureaux">Bureaux</a> › Ajouter une demande</p>
  <div class="colonnes"><div>
    <section class="carte"><h2>La demande</h2><div class="champs-cat deux">
      <label>Reçue par <select><option>Téléphone</option><option>E-mail</option><option>Salon ou visite</option><option>Autre</option></select></label><label>Personnes <input type="number" value="25"></label>
      <label>Société <input type="text" value="Fiduciaire Lambeau"></label><label>Contact <input type="text" value="Paul Lambeau"></label>
      <label>E-mail <input type="email" value="p.lambeau@exemple.be"></label><label>Téléphone <input type="text" value="02 000 00 40"></label>
      <label>Code postal <input type="text" value="1332"></label><label>Ville <input type="text" value="Genval"></label></div>
      <label style="margin-top:12px">Ce qu'il demande <textarea rows="2">Des sandwichs pour une réunion mensuelle, puis peut-être chaque vendredi.</textarea></label>
      <label class="coche" style="margin-top:12px"><input type="checkbox" checked> La personne accepte d'être recontactée</label>
      <div class="actions" style="margin-top:14px"><a class="btn" href="?e=bx-bureaux">Annuler</a><a class="btn primaire" href="?e=bx-bureaux">Ajouter la demande</a></div></section>
  </div><aside>
    <section class="carte"><h2>Sa zone</h2><ul class="resume"><li><span>1332 Genval</span><b class="c-ok">Rixensart, votre magasin</b></li></ul><p class="doux petit">Hors de votre zone, la demande irait au siège, qui la relie.</p></section>
  </aside></div>`,
};

E['bx-siege'] = {
  titre: 'Bureaux (siège) : les demandes à relier, les sources, le tableau par magasin', actif: 'mes-agents', qui: SIEGE,
  html: () => tete('Assistant commercial', 'Les demandes des bureaux de la marque. Chacune va au magasin de sa zone ; celles qu\'aucune zone ne couvre restent ici, à relier.') + onglBx('bureaux') + `
  <div class="colonnes"><div>
    <section class="carte"><div class="entete-carte"><h2>Demandes à relier</h2><span class="doux petit">3</span></div><ul class="afaire">
      <li class="bx-li"><div class="txt"><b>Groupe Hennaux, 1340 Ottignies</b><small class="bx-ligne">${src('Meta')} 60 personnes · <span class="c-amb">deux magasins couvrent 1340</span></small></div>
        <div class="bx-relier"><select aria-label="Magasin"><option>Louvain-la-Neuve</option><option>Wavre</option></select><a class="btn primaire" href="#">Relier</a></div></li>
      <li class="bx-li"><div class="txt"><b>Clinique vétérinaire Saint-Roch, 1410 Waterloo</b><small class="bx-ligne">${src('Page de la marque')} 15 personnes · <span class="c-amb">hors zone</span></small></div>
        <div class="bx-relier"><select aria-label="Magasin"><option>Choisir un magasin</option><option>Wavre</option><option>Namur</option></select><a class="btn" href="#">Relier</a><a class="btn" href="#">Classer</a></div></li>
      <li class="bx-li"><div class="txt"><b>Bureau Vanbel</b><small class="bx-ligne">${src('Meta')} 8 personnes · <span class="c-amb">code postal manquant</span></small></div>
        <div class="bx-relier"><select aria-label="Magasin"><option>Choisir un magasin</option><option>Namur</option><option>Wavre</option><option>Louvain-la-Neuve</option></select><a class="btn" href="#">Relier</a></div></li>
    </ul></section>
    <section class="carte"><div class="entete-carte"><h2>Par magasin</h2><span class="seg"><a href="#" aria-current="true">30 jours</a><a href="#">Depuis septembre</a></span></div>
      <table class="bx-t"><thead><tr><th>Magasin</th><th>Reçues</th><th>En onboarding</th><th>En ligne</th><th class="opt">Classées</th><th class="opt">Délai</th></tr></thead><tbody>
        <tr><td>Namur</td><td>9</td><td>2</td><td>4</td><td class="opt">3</td><td class="opt">5 h</td></tr>
        <tr><td>Wavre</td><td>7</td><td>3</td><td>2</td><td class="opt">1</td><td class="opt">14 h</td></tr>
        <tr><td>Louvain-la-Neuve</td><td>4</td><td>1</td><td>1</td><td class="opt">2</td><td class="opt">31 h</td></tr></tbody></table>
      <p class="doux petit" style="margin-top:8px">Délai : temps moyen entre l'arrivée d'une demande et « Commencer ». Les coordonnées des bureaux restent chez le magasin.</p></section>
  </div><aside>
    <section class="carte"><h2>Les sources</h2><ul class="resume">
      <li><span>Page d'atterrissage</span><b class="c-ok">reçue il y a 2 h</b></li><li><span>Meta, page de la marque</span><b class="c-ok">lue il y a 6 min</b></li>
      <li><span>Meta, page Namur</span><b class="c-amb">à relier de nouveau</b></li><li><span>Meta, page Wavre</span><b class="c-ok">lue il y a 6 min</b></li></ul>
      <p class="petit"><a href="?e=bx-atterrissage">L'adresse de réception</a> · <a href="?e=bx-zones">Les zones des magasins</a></p></section>
    <section class="carte petit"><h2>Ses limites</h2><ul><li>Relie selon les zones, jamais au hasard.</li><li>Ne lit Meta qu'avec les pages que vous avez reliées.</li><li>N'utilise pas Claude pour lire ni répartir : aucun crédit.</li></ul></section>
  </aside></div>`,
};

E['bx-zones'] = {
  titre: 'Les zones de chalandise des magasins : les codes postaux (page Magasins, siège)', actif: 'Magasins', qui: SIEGE,
  html: () => `<h1>Magasins</h1><p class="intro">La zone de chalandise d'un magasin : les codes postaux dont les demandes de bureau lui arrivent directement.</p>
  <section class="carte bx-zone"><h2>Les zones</h2>
    ${[['Namur', 'Fournil Mercier, en propre', '5000, 5001, 5002, 5003, 5004, 5020, 5100, 5101', ''], ['Wavre', 'Julie Lambert, franchisée', '1300, 1301, 1310, 1320, 1340', '1340 est aussi dans la zone de Louvain-la-Neuve : ses demandes iront au siège.'], ['Rixensart', 'Julie Lambert, franchisée', '1330, 1331, 1332', ''], ['Louvain-la-Neuve', 'Marc Dufrane, franchisé', '1340, 1341, 1348, 1435*', '1340 est aussi dans la zone de Wavre : ses demandes iront au siège. 1435* couvre les codes qui commencent par 1435.']].map(([m, e, z, n]) => `<div class="bx-mag"><div><h3>${m}</h3><small class="doux">${e}</small></div><label>Codes postaux <small>séparés par des virgules ; 13* pour une plage</small><textarea rows="2">${z}</textarea>${n ? `<small class="${n.includes('siège') ? 'c-amb' : 'doux'}">${n}</small>` : ''}</label></div>`).join('')}
    <div class="actions" style="margin-top:14px"><a class="btn primaire" href="#">Enregistrer les zones</a></div></section>`,
};

E['bx-atterrissage'] = {
  titre: 'La page d\'atterrissage : l\'adresse de réception et l\'exemple de formulaire (siège)', actif: 'mes-agents', qui: SIEGE,
  html: () => onglBx('bureaux') + `<p class="fil"><a href="?e=bx-siege">Bureaux</a> › Page d'atterrissage</p>
  <div class="colonnes"><div>
    <section class="carte"><h2>L'adresse de réception</h2><ul class="resume"><li><span>Adresse</span><b class="mono">trooper.exemple/bureaux/fm-7k2q</b></li><li><span>Sites autorisés</span><b class="mono">fournil-exemple.be</b></li></ul>
      <p class="doux petit">Collez ce formulaire dans votre page. Les demandes arrivent dans Bureaux, réparties par code postal.</p>
      <pre class="bx-code">&lt;form method="post" action="https://trooper.exemple/bureaux/fm-7k2q"&gt;
  &lt;input name="societe" required&gt; &lt;input name="contact" required&gt;
  &lt;input name="email" type="email" required&gt; &lt;input name="telephone"&gt;
  &lt;input name="code_postal" required&gt; &lt;input name="personnes" type="number"&gt;
  &lt;textarea name="message"&gt;&lt;/textarea&gt;
  &lt;input name="site_web" hidden&gt;
  &lt;label&gt;&lt;input name="accord" type="checkbox" required&gt; J'accepte d'être recontacté&lt;/label&gt;
  &lt;button&gt;Envoyer&lt;/button&gt;
&lt;/form&gt;</pre></section>
  </div><aside>
    <section class="carte petit"><h2>Les protections</h2><ul class="verif"><li>Seuls les sites autorisés peuvent envoyer</li><li>Un champ piège arrête les robots</li><li>5 envois par heure au plus depuis une même adresse</li><li>La case d'accord est obligatoire</li></ul></section>
    <section class="carte"><h2>Dernières demandes</h2><ul class="afaire"><li><div class="txt"><b>Studio Pixelle</b><small>ce matin, 9 h 02 · Wavre</small></div></li><li><div class="txt"><b>Clinique vétérinaire Saint-Roch</b><small class="c-amb">hier · à relier</small></div></li></ul></section>
  </aside></div>`,
};

// ---- Aiguillage ---------------------------------------------------------------------------------------------------
const e = new URLSearchParams(location.search).get('e');
const corps = document.getElementById('corps');
if (!e || !E[e]) {
  document.title = 'Maquette · Assistant commercial · Trooper';
  corps.innerHTML = `<div class="ix"><h1>Assistant commercial, maquette</h1><p class="intro">L'agent Commercial de Trooper devient un assistant complet ; il crée catalogues, leaflets, dépliants et bons de commande avec le module Imprimés et catalogues, et prépare les devis clients, dans la charte de la marque, pour la marque et pour chaque franchisé. Données fictives.</p>
    <ol class="ix-liste">${Object.entries(E).map(([k, v]) => `<li><a href="?e=${k}">${k}</a> <small>${v.titre}</small></li>`).join('')}</ol></div>`;
} else {
  document.title = E[e].titre + ' · Maquette Trooper';
  corps.innerHTML = E[e].nu ? `<div class="bandeau demo" style="margin:0;border-radius:0"><b>Maquette</b> : données fictives, rien n'est envoyé.</div>` + E[e].html() : habiller(E[e].actif, E[e].qui) + '<main id="contenu"><div class="bandeau demo"><b>Maquette</b> : données fictives, rien n\'est envoyé ni imprimé.</div>' + E[e].html() + '</main>';
}
// L'onglet courant de l'assistant reste en vue quand la barre défile (iPhone, pl, nl).
const ong = document.querySelector('.ac-onglets');
const ici = ong && ong.querySelector('[aria-current]');
if (ici && ong.scrollWidth > ong.clientWidth) ong.scrollLeft = Math.max(0, ici.offsetLeft - ong.offsetLeft - (ong.clientWidth - ici.offsetWidth) / 2);
})();
