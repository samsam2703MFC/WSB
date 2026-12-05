// Troop — les graphiques sous la réponse (29/11/2026, Sam : « est-ce que Troop est capable de rendre des graphiques ? »).
// Claude appelle l'outil `graphique` (src/outils.php, tr_graphique_valider) ; l'action `graphique` arrive avec la question
// et se dessine ici, en SVG. Méthode : une seule échelle ; couleurs dans un ordre fixe, celles du thème (plus bas ; la
// légende, les étiquettes et le tableau toujours là, une couleur seule ne porte pas l'information) ;
// le plus fin possible (Sam, 29/11/2026) : traits de 1,5 px, points de 2,5 px, barres de 12 px au plus aux bouts arrondis de 2 px,
// 2 px de blanc entre elles, texte de 9,5 px, grille en filet ; une bulle au survol.
(function () {
  'use strict';
  // Les couleurs viennent du thème du client (lot 3 du socle, Task 6 : api/theme.php, src/theme.php) : les séries
  // prennent --chart-1 à --chart-5, dans cet ordre (le défaut Trooper : la palette validée, CVD et vision normale,
  // contraste 3:1) ; jamais les couleurs d'état (vert, or, rouge d'arrêt). Lues à chaque dessin : le thème peut changer
  // (le back office l'enregistre et la feuille se recharge). Une valeur absente ou qui n'est pas #RRGGBB : celle du défaut.
  const DEFAUT = ['#B03048', '#1B6FA8', '#1E8E3E', '#6B4FBB', '#D6286F'];
  const variable = (nom, defaut) => {
    const v = getComputedStyle(document.documentElement).getPropertyValue(nom).trim();
    return /^#[0-9A-Fa-f]{6}$/.test(v) ? v : defaut;
  };
  const palette = () => DEFAUT.map((d, i) => variable('--chart-' + (i + 1), d));
  // Une série qui a un rôle prend la couleur de son rôle : réalisé (série 1), période précédente (la série 1, pâlie, en
  // barres ; l'encre douce en courbe : le pâle ne se lit pas en trait), objectif (série 2), réseau (l'encre douce).
  // #RRGGBB mêlé de blanc : p (0 à 1) de la couleur (un attribut SVG ne lit ni var() ni toujours color-mix()).
  const pali = (c, p) => '#' + [1, 3, 5].map(i => Math.round(parseInt(c.slice(i, i + 2), 16) * p + 255 * (1 - p)).toString(16).padStart(2, '0')).join('');
  const roles = (c) => {
    const doux = variable('--color-text-muted', '#4A4F86');
    return { realise: c[0], precedent: pali(c[0], 0.22), objectif: c[1], reseau: doux, precedentLigne: doux };
  };
  let COULEURS = palette(), ROLES = roles(COULEURS), FOND = '#FFFFFF';
  const relire = () => { COULEURS = palette(); ROLES = roles(COULEURS); FOND = variable('--color-surface', '#FFFFFF'); };
  const couleur = (g, j, ligne) => { const r = (g.series[j] || {}).role; if (r === 'precedent' && ligne) return ROLES.precedentLigne; return (r && r !== 'precedentLigne' && ROLES[r]) || COULEURS[j % COULEURS.length]; };
  const tirets = (g, j) => ['objectif', 'precedent', 'reseau'].includes((g.series[j] || {}).role) ? ' stroke-dasharray="5 4"' : '';
  const L = 340, H = 190, M = { h: 12, d: 8, b: 26, g: 40 };
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Les nombres dans la langue de l'écran (I18n.locale(), public/i18n.js), lue à chaque dessin : le dictionnaire se
  // charge après ce fichier.
  const loc = () => (window.I18n ? I18n.locale() : 'fr-BE');
  const nf = { format: v => new Intl.NumberFormat(loc(), { maximumFractionDigits: 2 }).format(v) };
  const court = { format: v => new Intl.NumberFormat(loc(), { notation: 'compact', maximumFractionDigits: 1 }).format(v) };
  // une valeur et son unité, échappées (l'unité vient du modèle) ; « 42 % » en fr, « 42% » en pl, en, nl (t('%s %%'))
  const val = (v, u) => esc(u === '%' ? t('%s %%', nf.format(v)) : nf.format(v) + (u ? ' ' + u : ''));

  // Une échelle « ronde », 4 ou 5 graduations : 0 inclus pour des barres et des aires (une longueur se lit depuis 0) ;
  // une courbe suit ses valeurs (sinon une tendance de +15 % paraît plate).
  function echelle(min, max, zero = true) {
    if (zero) { min = Math.min(0, min); max = Math.max(0, max); }
    else { const m = (max - min) * 0.12 || Math.abs(max) * 0.1 || 1; min -= m; max += m; }
    if (min === max) max = min + 1;
    const brut = (max - min) / 4, p = Math.pow(10, Math.floor(Math.log10(brut))), n = brut / p;
    const pas = (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p;
    const a = Math.floor(min / pas) * pas, b = Math.ceil(max / pas) * pas, g = [];
    for (let x = a; x <= b + pas / 2; x += pas) g.push(+x.toFixed(10));
    return { a, b, g };
  }

  function legende(g) {
    if (g.series.length < 2 && g.type !== 'camembert') return '';
    const noms = g.type === 'camembert' ? g.etiquettes : g.series.map(s => s.nom);
    const forme = g.type === 'courbe' ? 'trait' : 'case';
    return `<div class="gr-leg ${forme}">` + noms.map((n, i) => `<span><i style="background:${g.type === 'camembert' ? COULEURS[i % COULEURS.length] : couleur(g, i, g.type === 'courbe')}"></i>${esc(n)}</span>`).join('') + '</div>';
  }

  function tableau(g) {
    const tete = g.series.reduce((h, s) => h + `<th>${esc(s.nom)}</th>`, '<tr><th></th>') + '</tr>';
    const lignes = g.etiquettes.map((e, i) => `<tr><th>${esc(e)}</th>${g.series.map(s => `<td>${val(s.valeurs[i], g.unite)}</td>`).join('')}</tr>`).join('');
    return `<details class="gr-tab"><summary>${esc(t('Voir le tableau'))}</summary><table>${tete}${lignes}</table></details>`;
  }

  // Axes, grille et étiquettes (barres, courbes, aires).
  function cadre(g, ech, x, pasX) {
    const y = v => M.h + (H - M.h - M.b) * (1 - (v - ech.a) / (ech.b - ech.a));
    let s = '';
    ech.g.forEach(v => { s += `<line x1="${M.g}" x2="${L - M.d}" y1="${y(v)}" y2="${y(v)}" class="gr-grille${v === 0 ? ' zero' : ''}"/><text x="${M.g - 6}" y="${y(v) + 4}" class="gr-ax" text-anchor="end">${court.format(v)}</text>`; });
    const n = g.etiquettes.length, saut = Math.max(1, Math.ceil(n / Math.floor((L - M.g - M.d) / 46)));
    g.etiquettes.forEach((e, i) => { if (i % saut === 0 || i === n - 1) s += `<text x="${x(i)}" y="${H - M.b + 16}" class="gr-ax" text-anchor="middle">${esc(e.length > 9 ? e.slice(0, 8) + '…' : e)}</text>`; });
    return { s, y };
  }

  function barres(g, empile) {
    const n = g.etiquettes.length, k = g.series.length;
    const totaux = g.etiquettes.map((_, i) => g.series.reduce((t, s) => t + Math.max(0, s.valeurs[i]), 0));
    const negs = g.etiquettes.map((_, i) => g.series.reduce((t, s) => t + Math.min(0, s.valeurs[i]), 0));
    const toutes = g.series.flatMap(s => s.valeurs);
    const ech = empile ? echelle(Math.min(...negs), Math.max(...totaux)) : echelle(Math.min(...toutes), Math.max(...toutes));
    const bande = (L - M.g - M.d) / n, x = i => M.g + bande * (i + 0.5);
    const { s: fond, y } = cadre(g, ech, x, bande);
    let s = fond, cibles = '';
    const larg = Math.max(3, Math.min(12, (bande * 0.6) / (empile ? 1 : k) - 2));
    g.etiquettes.forEach((e, i) => {
      let haut = 0, bas = 0;
      g.series.forEach((se, j) => {
        const v = se.valeurs[i];
        const x0 = empile ? x(i) - larg / 2 : x(i) - ((larg + 2) * k - 2) / 2 + j * (larg + 2);
        let y1, y2;
        if (empile) { if (v >= 0) { y1 = y(haut + v); y2 = y(haut); haut += v; } else { y1 = y(bas); y2 = y(bas + v); bas += v; } }
        else { y1 = y(Math.max(0, v)); y2 = y(Math.min(0, v)); }
        const h = Math.max(0.5, y2 - y1 - (empile ? 2 : 0)), r = Math.min(2, larg / 2, h);
        // Bout arrondi côté valeur, pied droit sur la ligne de base.
        const d = v >= 0 ? `M${x0},${y1 + h}V${y1 + r}q0,-${r} ${r},-${r}h${larg - 2 * r}q${r},0 ${r},${r}V${y1 + h}Z`
          : `M${x0},${y1}V${y1 + h - r}q0,${r} ${r},${r}h${larg - 2 * r}q${r},0 ${r},-${r}V${y1}Z`;
        s += `<path d="${d}" fill="${couleur(g, j, false)}"/>`;
      });
      cibles += `<rect x="${x(i) - bande / 2}" y="${M.h}" width="${bande}" height="${H - M.h - M.b}" fill="transparent" data-i="${i}"/>`;
    });
    // Une étiquette par barre seulement pour une seule série (ou le total d'une pile) et peu de barres : jamais deux
    // nombres côte à côte qui se chevauchent ; la bulle et le tableau donnent le reste.
    if ((k === 1 || empile) && n <= 8) g.etiquettes.forEach((e, i) => {
      const t = empile ? totaux[i] : null;
      g.series.forEach((se, j) => {
        if (empile && j < k - 1) return;
        const v = empile ? t : se.valeurs[i];
        const x0 = empile ? x(i) : x(i) - ((larg + 2) * k - 2) / 2 + j * (larg + 2) + larg / 2;
        s += `<text x="${x0}" y="${v >= 0 ? y(v) - 5 : y(v) + 13}" class="gr-val" text-anchor="middle">${court.format(v)}</text>`;
      });
    });
    return s + cibles;
  }

  function courbes(g, aire) {
    const n = g.etiquettes.length, toutes = g.series.flatMap(s => s.valeurs), ech = echelle(Math.min(...toutes), Math.max(...toutes), aire);
    const x = i => n === 1 ? (M.g + L - M.d) / 2 : M.g + (L - M.g - M.d) * i / (n - 1);
    const { s: fond, y } = cadre(g, ech, x);
    let s = fond;
    g.series.forEach((se, j) => {
      const pts = se.valeurs.map((v, i) => `${x(i).toFixed(1)},${y(v).toFixed(1)}`);
      const c = couleur(g, j, true);
      if (aire && g.series.length === 1) s += `<path d="M${x(0)},${y(Math.max(ech.a, 0))}L${pts.join('L')}L${x(n - 1)},${y(Math.max(ech.a, 0))}Z" fill="${c}" opacity=".16"/>`;
      s += `<polyline points="${pts.join(' ')}" fill="none" stroke="${c}" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"${tirets(g, j)}/>`;
      if (n <= 14 && !tirets(g, j)) se.valeurs.forEach((v, i) => { s += `<circle cx="${x(i)}" cy="${y(v)}" r="2.5" fill="${c}" stroke="${FOND}" stroke-width="1.5"/>`; });
      // Le nom au bout de la ligne quand il y a peu de séries (étiquette directe).
      if (g.series.length > 1 && g.series.length <= 4) s += `<text x="${x(n - 1) - 2}" y="${y(se.valeurs[n - 1]) - 8}" class="gr-val" text-anchor="end">${esc(se.nom.slice(0, 14))}</text>`;
    });
    s += `<line class="gr-croix" x1="0" x2="0" y1="${M.h}" y2="${H - M.b}" hidden/>`;
    const pas = n > 1 ? (L - M.g - M.d) / (n - 1) : L;
    g.etiquettes.forEach((e, i) => { s += `<rect x="${x(i) - pas / 2}" y="${M.h}" width="${pas}" height="${H - M.h - M.b}" fill="transparent" data-i="${i}" data-x="${x(i)}"/>`; });
    return s;
  }

  function camembert(g) {
    const v = g.series[0].valeurs, tot = v.reduce((a, b) => a + b, 0) || 1, cx = L / 2, cy = (H - 10) / 2 + 4, R = 70, r = 54;
    let a = -Math.PI / 2, s = '';
    v.forEach((x, i) => {
      const b = a + 2 * Math.PI * x / tot, grand = b - a > Math.PI ? 1 : 0;
      const p = (ang, rr) => `${(cx + rr * Math.cos(ang)).toFixed(2)},${(cy + rr * Math.sin(ang)).toFixed(2)}`;
      if (x > 0) s += `<path d="M${p(a, R)}A${R},${R} 0 ${grand} 1 ${p(b, R)}L${p(b, r)}A${r},${r} 0 ${grand} 0 ${p(a, r)}Z" fill="${COULEURS[i % COULEURS.length]}" stroke="${FOND}" stroke-width="2" data-i="${i}"/>`;
      if (x / tot >= 0.06) { const m = (a + b) / 2; s += `<text x="${cx + (R + 16) * Math.cos(m)}" y="${cy + (R + 16) * Math.sin(m) + 4}" class="gr-val" text-anchor="middle">${esc(t('%d %%', Math.round(100 * x / tot)))}</text>`; }
      a = b;
    });
    return s + `<text x="${cx}" y="${cy + 5}" class="gr-tot" text-anchor="middle">${court.format(tot)}</text>`;
  }

  function carte(a) {
    const g = a.graphique || {};
    if (!g.series || !g.etiquettes) return '';
    relire();
    const corps = g.type === 'camembert' ? camembert(g) : g.type === 'courbe' || g.type === 'aire' ? courbes(g, g.type === 'aire') : barres(g, g.type === 'barres_empilees');
    const titreUnite = g.unite ? ` <small>(${esc(g.unite)})</small>` : '';
    return `<div class="carte detail gr" data-graphique="${a.id}"><b>${esc(g.titre || t('Graphique'))}${titreUnite}</b>${legende(g)}
      <div class="gr-zone"><svg viewBox="0 0 ${L} ${H}" role="img" aria-label="${esc(g.titre)}">${corps}</svg><div class="gr-tip" hidden></div></div>
      ${g.source ? `<small class="gr-src">${esc(t('Source : %s', g.source))}</small>` : ''}${tableau(g)}</div>`;
  }

  // La bulle au survol (ou au toucher) : toutes les séries du point, en texte, jamais la couleur seule.
  function brancher(racine, actions) {
    racine.querySelectorAll('[data-graphique]').forEach(el => {
      if (el.dataset.branche) return;
      el.dataset.branche = '1';
      const a = (actions || []).find(x => String(x.id) === el.dataset.graphique); if (!a) return;
      const g = a.graphique, tip = el.querySelector('.gr-tip'), svg = el.querySelector('svg'), croix = svg.querySelector('.gr-croix');
      const montrer = (e) => {
        const c = e.target.closest('[data-i]'); if (!c) { tip.hidden = true; if (croix) croix.setAttribute('hidden', ''); return; }
        const i = +c.dataset.i;
        const lignes = g.type === 'camembert'
          ? `<b>${esc(g.etiquettes[i])}</b>${val(g.series[0].valeurs[i], g.unite)} · ${esc(t('%d %%', Math.round(100 * g.series[0].valeurs[i] / (g.series[0].valeurs.reduce((x, y) => x + y, 0) || 1))))}`
          : `<b>${esc(g.etiquettes[i])}</b>` + g.series.map((s, j) => `<span><i style="background:${couleur(g, j, g.type === 'courbe')}"></i>${esc(s.nom)} : ${val(s.valeurs[i], g.unite)}</span>`).join('');
        tip.innerHTML = lignes; tip.hidden = false;
        const z = el.querySelector('.gr-zone').getBoundingClientRect(), p = e.touches ? e.touches[0] : e;
        tip.style.left = Math.min(z.width - 150, Math.max(0, p.clientX - z.left + 10)) + 'px';
        tip.style.top = Math.max(0, p.clientY - z.top - 54) + 'px';
        if (croix && c.dataset.x) { croix.removeAttribute('hidden'); croix.setAttribute('x1', c.dataset.x); croix.setAttribute('x2', c.dataset.x); }
      };
      svg.addEventListener('pointermove', montrer);
      svg.addEventListener('pointerdown', montrer);
      svg.addEventListener('pointerleave', () => { tip.hidden = true; if (croix) croix.setAttribute('hidden', ''); });
    });
  }

  window.TroopGraphique = { carte, brancher, couleurs: palette };
})();
