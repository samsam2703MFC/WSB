/* Trooper — la page. Trois onglets (Trooper · Questions · Mémoire), la roue
   des réglages en bas à droite, le robot du design (trooper-robot.js) dont
   l'humeur suit les événements, et la conversation en flux avec Claude. */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const R = () => window.TrooperRobot;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const S = { etat: null, humeur: 'salut', mode: 'parle', parle: false, ecoute: null, vue: 'troop', missions: [], finies: null,
              occupe: false, dernierGeste: Date.now(), cligne: false, vis: null, visMode: 'parle', minuteurQ: null, memGenre: '' };

  /* ---------------------------------------------------------------- API */
  // Un refus du serveur (une réponse qui n'est pas 2xx : 403 de l'accès support ou d'un client suspendu, 402, 422…) :
  // l'erreur porte son message, déjà dans la langue de la personne, et refus vaut vrai quand le serveur en a dit un.
  // api() et envoyer() la lèvent de la même façon (revue finale du lot 3, B1).
  function refusServeur(statut, j) {
    const m = j && typeof j.erreur === 'string' ? j.erreur : '';
    return Object.assign(new Error(m || 'HTTP ' + statut), { code: statut, refus: m !== '' });
  }
  async function api(chemin, corps) {
    const o = corps === undefined ? { headers: { 'Accept': 'application/json' } }
      : { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) };
    const r = await fetch('api/' + chemin, o);
    const brut = await r.text();
    let j;
    try { j = JSON.parse(brut); } catch (e) {
      // Une réponse illisible n'est pas un succès, même en 200 : on le dit (avant, la page affichait « hors ligne »).
      throw new Error(t('réponse illisible de %s (HTTP %s)', chemin.split('?')[0], r.status + (brut ? ', ' + brut.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140) : ', ' + t('vide'))));
    }
    if (r.status === 401 && j.connexion) { connexion(); throw new Error('connexion'); }
    if (!r.ok) throw refusServeur(r.status, j);
    return j;
  }
  /* La connexion (lot 3, maquettes validées par le PDG le 04/12/2026) : un geste par écran. Le téléphone, puis le code
     à 6 chiffres reçu par SMS, puis le compte quand le numéro est chez plusieurs clients ; un seul compte : on entre
     tout de suite. Le serveur répond la même chose, que le numéro ait accès ou non. Les textes passent par t()
     (public/i18n.js, Task 4) : la langue du cookie trooper_langue (les liens FR PL EN NL sous la carte), sinon celle
     du navigateur, dite par le serveur et chargée avant le premier écran. */
  const profilNom = (p) => ({ pdg: t('Dirigeant'), consultant: t('Consultant'), franchise: t('Franchisé') }[p] || '');
  // retour : où la page allait (?retour=/admin/, le lien du back office) ; le serveur le rend s'il est un chemin de ce site.
  const CX = { tel: '', retour: new URLSearchParams(location.search).get('retour') || '' };
  // Le numéro tel que le serveur le lit (chiffres E.164, l'indicatif 32 pour « 0470… »), pour l'afficher ; null : sans
  // « + », sans 00 et sans 0 en tête (« 600 000 000 »), son pays ne se devine pas (T1-8). Il part avec son « + ».
  function telChiffres(t) {
    const b = String(t || '').trim(); let d = b.replace(/\D+/g, '');
    if (!b.startsWith('+')) { if (d.startsWith('00')) d = d.slice(2); else if (d.startsWith('0')) d = '32' + d.slice(1); else if (d) return null; }
    return /^[1-9]\d{7,14}$/.test(d) ? d : '';
  }
  function telLisible(d) { return d.length === 11 && d.startsWith('32') ? `+32 ${d.slice(2, 5)} ${d.slice(5, 7)} ${d.slice(7, 9)} ${d.slice(9)}` : '+' + d; }
  async function cxPost(corps) {
    const r = await fetch('api/connexion.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) });
    const j = await r.json().catch(() => ({}));
    return { ok: r.ok, statut: r.status, j };
  }
  // redessiner : l'écran dans la langue qu'un lien FR PL EN NL vient de choisir (ce qui était saisi reste).
  function cxEcran(titre, html, redessiner) {
    $('#cx-titre').textContent = titre;
    $('#cx-corps').innerHTML = html;
    if (R() && !$('#cx-robot svg')) $('#cx-robot').innerHTML = R().svg('salut');
    const pied = $('#cx-pied');
    pied.innerHTML = I18n.liens(t('Langue'));
    I18n.brancher(pied, redessiner);
  }
  // L'entrée recharge toujours la page (revue finale du lot 3, B3) : après une session tombée (30 jours, la fin des
  // 2 heures du support, une suspension), l'écran du compte d'avant (bulles, agents, Questions, Mémoire) ne reste pas
  // sous celui du compte choisi.
  function cxEntre(retour) {
    if (retour) { try { const u = new URL(retour, location.href); if (u.origin === location.origin) return location.assign(u.href); } catch (e) {} }
    location.reload();
  }
  /* Le thème du client (lot 3, Task 6 : api/theme.php, src/theme.php) : la feuille de ses couleurs et de ses polices
     (chargée par index.html), le nom de son appli (l'en-tête, le titre, l'écran d'accueil du téléphone) et son logo.
     Sans session : le thème Trooper. À l'entrée, la page se recharge (cxEntre) : la feuille est relue avec la session
     (api/theme.php, no-cache, Vary: Cookie). Troop garde son nom dans ce qu'il dit. */
  async function theme() {
    let th = null;
    try { th = (await (await fetch('api/theme.php?json', { headers: { Accept: 'application/json' } })).json()).theme; } catch (e) { return; }
    if (!th) return;
    const nom = th.nom_app || 'Trooper';
    document.title = nom;
    $$('meta[name="apple-mobile-web-app-title"], meta[name="application-name"]').forEach(m => { m.content = th.nom_court || nom; });
    const couleur = $('meta[name="theme-color"]'); if (couleur && th.couleurs) couleur.content = th.couleurs['--color-bg'];
    $('#nom-app').innerHTML = (th.logo ? `<img src="api/fichier.php?f=theme/${encodeURIComponent(th.logo)}" alt="">` : '') + `<span>${esc(nom)}</span>`;
    // l'icône de son appli : celle de l'onglet et de l'écran d'accueil de l'iPhone (le manifeste a la sienne)
    if (th.icone) $$('link[rel="icon"], link[rel="apple-touch-icon"]').forEach(l => { l.href = 'api/fichier.php?f=theme/' + encodeURIComponent(th.icone); });
  }
  function cxOccupe(form, oui) { const b = $('button[type=submit]', form); if (b) b.disabled = oui; }
  // La langue d'avant la connexion (le serveur la dit : le cookie, sinon le navigateur), chargée avant le premier écran.
  async function connexion() {
    if (!$('#connexion').hidden || CX.ouverture) return;
    CX.ouverture = true;
    fermer();
    try { const r = await fetch('api/connexion.php', { headers: { Accept: 'application/json' } }); await I18n.charger((await r.json()).langue); }
    catch (e) { /* le français */ }
    CX.ouverture = false;
    $('#connexion').hidden = false;
    cxTelephone('');
  }
  function cxTelephone(erreur) {
    cxEcran(t('Se connecter'), `<form id="cx-form" novalidate><label>${esc(t('Numéro de portable'))}<input type="tel" id="cx-tel" autocomplete="tel" inputmode="tel" value="${esc(CX.tel ? telLisible(CX.tel) : '')}"></label>
      <button class="cx-bouton" type="submit">${esc(t('Recevoir un code'))}</button>
      <p class="${erreur ? 'err' : 'message'}" id="cx-msg" role="status">${esc(erreur || t('Un code de 6 chiffres arrive par SMS.'))}</p></form>`,
      () => { const v = $('#cx-tel').value; cxTelephone(''); $('#cx-tel').value = v; });
    $('#cx-form').onsubmit = async (e) => {
      e.preventDefault();
      const d = telChiffres($('#cx-tel').value);
      if (!d) { $('#cx-msg').className = 'err'; $('#cx-msg').textContent = d === null ? t("Ajoutez l'indicatif du pays, par exemple +48.") : t('Ce numéro est illisible.'); return; }
      cxOccupe(e.target, true);
      const r = await cxPost({ op: 'code', telephone: '+' + d }).catch(() => ({ ok: false, j: {} }));
      cxOccupe(e.target, false);
      if (!r.ok) { $('#cx-msg').className = 'err'; $('#cx-msg').textContent = r.j.erreur || t('Le serveur ne répond pas. Réessaie.'); return; }
      CX.tel = d;
      cxCode(r.j.message || '');
    };
    setTimeout(() => $('#cx-tel') && $('#cx-tel').focus(), 200);
  }
  function cxCode(message, erreur) {
    cxEcran(t('Le code'), `<form id="cx-form" novalidate><p class="message">${esc(message)}</p>
      <label>${esc(t('Code reçu au %s', telLisible(CX.tel)))}<input class="code" type="text" id="cx-code" inputmode="numeric" autocomplete="one-time-code" maxlength="8"></label>
      <button class="cx-bouton" type="submit">${esc(t('Valider'))}</button>
      <p class="err" id="cx-msg" role="status">${esc(erreur || '')}</p>
      <div class="cx-liens"><button type="button" id="cx-renvoyer">${esc(t('Renvoyer le code'))}</button><button type="button" id="cx-changer">${esc(t('Changer de numéro'))}</button></div></form>`,
      () => { const v = $('#cx-code').value; cxCode(t('Si ce numéro a accès à Trooper, un code vient de partir.')); $('#cx-code').value = v; });
    const champ = $('#cx-code');
    const valider = async () => {
      const code = champ.value.replace(/\D+/g, '');
      if (code.length !== 6) { $('#cx-msg').textContent = t('Le code a 6 chiffres.'); return; }
      cxOccupe($('#cx-form'), true);
      const r = await cxPost({ op: 'verifier', telephone: '+' + CX.tel, code, retour: CX.retour }).catch(() => ({ ok: false, j: {} }));
      cxOccupe($('#cx-form'), false);
      if (!r.ok) { $('#cx-msg').textContent = r.j.erreur || t('Le serveur ne répond pas. Réessaie.'); champ.value = ''; champ.focus(); humeur('non'); return; }
      if (r.j.connecte) return cxEntre(r.j.retour);
      cxComptes(r.j.comptes || []);
    };
    $('#cx-form').onsubmit = (e) => { e.preventDefault(); valider(); };
    champ.oninput = () => { if (champ.value.replace(/\D+/g, '').length === 6) valider(); };
    $('#cx-renvoyer').onclick = async () => {
      const r = await cxPost({ op: 'code', telephone: '+' + CX.tel }).catch(() => ({ ok: false, j: {} }));
      cxCode(r.ok ? (r.j.message || message) : message, r.ok ? '' : (r.j.erreur || t('Le serveur ne répond pas. Réessaie.')));
    };
    $('#cx-changer').onclick = () => cxTelephone('');
    setTimeout(() => champ.focus(), 200);
  }
  function cxComptes(comptes) {
    cxEcran(t('Quel compte ?'), `<div class="liste-comptes">${comptes.map(c => `<button class="choix" type="button" data-client="${+c.client_id}"><span class="t"><b>${esc(c.client)}</b><span>${esc(profilNom(c.profil))}</span></span><span class="fl" aria-hidden="true">›</span></button>`).join('')}</div>
      <p class="err" id="cx-msg" role="status"></p>`, () => cxComptes(comptes));
    $$('#cx-corps .choix').forEach(b => b.onclick = async () => {
      $$('#cx-corps .choix').forEach(x => x.disabled = true);
      const r = await cxPost({ op: 'choisir', client_id: +b.dataset.client, retour: CX.retour }).catch(() => ({ ok: false, statut: 0, j: {} }));
      if (r.ok && r.j.connecte) return cxEntre(r.j.retour);
      if (r.statut === 401) return cxTelephone(r.j.erreur || t('Le choix a expiré. Recommence.'));
      $$('#cx-corps .choix').forEach(x => x.disabled = false);
      $('#cx-msg').textContent = r.j.erreur || t('Le serveur ne répond pas. Réessaie.');
    });
  }
  function toast(t) { const e = $('#toast'); e.textContent = t; e.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => e.classList.remove('on'), 3200); }
  // Les textes de la page elle-même (index.html, écrite en français), posés dans la langue chargée (Task 5).
  function textesPage() {
    const a = (s, nom, v) => { const el = $(s); if (el) el.setAttribute(nom, v); };
    a('.tabs', 'aria-label', t('Onglets'));
    $('#tab-questions').firstChild.textContent = t('Questions') + ' ';
    $('#tab-memoire').textContent = t('Mémoire');
    a('#mem-q', 'placeholder', t('Chercher une idée, une classe, une API…')); a('#mem-q', 'aria-label', t('Chercher dans la mémoire'));
    a('#saisie-photo img', 'alt', t('La photo à envoyer')); a('#saisie-photo-x', 'aria-label', t('Retirer la photo'));
    a('#saisie-txt', 'placeholder', t('Écris à Troop…')); a('#saisie-txt', 'aria-label', t('Message à Troop'));
    $('#saisie button[type=submit]').textContent = t('Envoyer');
    a('#clavier', 'aria-label', t('Écrire au lieu de parler')); a('#photo', 'aria-label', t('Envoyer une photo à Troop'));
    a('#micro', 'aria-label', t('Maintiens pour parler à Troop'));
    if (!S.ecoute && !S.occupe) micro('repos');
  }

  /* ---------------------------------------------------------------- Robot */
  function humeurConnue(h) { return R() && R().byId[h] ? h : 'content'; }
  function dessiner() {
    if (!R()) return;
    const box = $('#robot > div');
    let svg, motion;
    if (S.vis) {
      svg = typeof S.vis === 'object' && R().speakParams ? R().speakParams(S.visMode, S.vis, { blink: S.cligne, headDy: S.visTete || 0 }) : R().speak(S.visMode, S.vis, { blink: S.cligne });
      motion = (R().SPEECH[S.visMode] || {}).motion || 'float';
    }
    else if (S.pose && POSES[S.pose]) { svg = poseSVG(S.pose, S.cligne); motion = POSES[S.pose].motion; }
    else {
      const e = R().byId[humeurConnue(S.humeur)];
      svg = S.cligne && !['dort', 'veille', 'baille'].includes(e.id) ? R().draw(Object.assign({}, e, { eyes: 'line' })) : R().svg(e.id);
      motion = e.motion;
    }
    box.innerHTML = svg;
    const anim = (R().MOTIONS[motion] || R().MOTIONS.float).animation;
    if (box.style.animation !== anim) box.style.animation = anim;
    const mini = $('#mini');
    if (!mini.hidden) mini.innerHTML = R().svg(humeurConnue(S.humeur), { size: 40 });
  }
  // L'humeur change le robot seulement : les couleurs de la page sont celles du thème du client (api/theme.php).
  function humeur(h) {
    S.humeur = humeurConnue(h);
    dessiner();
  }
  // Clignement toutes les ≈ 3,4 s ; veille après 2 min, dodo après 15 min.
  setInterval(() => { S.cligne = true; dessiner(); setTimeout(() => { S.cligne = false; dessiner(); }, 140); }, 3400);
  setInterval(() => {
    if (S.parle || S.ecoute || S.occupe) return;
    const inactif = (Date.now() - S.dernierGeste) / 1000;
    // Une minute sans rien : les bulles s'en vont, Troop revient au milieu (la réponse reste dans l'onglet Questions).
    if (inactif > 60 && !auRepos()) { repos(true); $('#bulle').textContent = ''; $('#puces').innerHTML = ''; $('#sous-bulle').innerHTML = ''; }
    if (S.agentI) { if (inactif > 120) montrerAgent(0); return; }   // un agent montré : retour à Troop après 2 min
    if (inactif > 900 && auRepos()) { if (S.pose !== 'couche') prendrePose('couche'); }   // un quart d'heure : il se couche et dort
    else if (inactif > 900 && S.humeur !== 'dort') humeur('dort');
    else if (inactif > 120 && inactif <= 900 && !S.pose && !['veille', 'dort'].includes(S.humeur)) humeur('veille');
  }, 10000);
  // Les positions (01/12/2026, Sam : « auto-créer de nouvelles positions de Troop — quand il dort, couché, assis, contre le
  // téléphone — de façon régulière ») : au repos, sans geste depuis 30 s, Troop change de position toutes les 40 à 60 s ; la
  // nuit (22 h – 6 h), il est couché ou dort. Composées avec le robot du design (trooper-robot.js), jamais redessiné : un
  // tabouret, un coussin, un téléphone, et sa pose tournée.
  function prendrePose(nom) {
    const p = POSES[nom]; if (!p) return;
    S.pose = nom; humeur(p.humeur);
  }
  function quitterPose() { if (S.pose) { S.pose = null; dessiner(); } }
  setInterval(() => {
    if (!auRepos() || S.occupe || S.parle || S.ecoute || S.agentI || !R() || document.hidden) return;
    const inactif = (Date.now() - S.dernierGeste) / 1000;
    if (inactif < 30 || inactif > 900) return;
    const h = new Date().getHours(), nuit = h >= 22 || h < 6;
    const choix = (nuit ? CYCLE_NUIT : CYCLE_JOUR).filter(x => x !== (S.pose || S.humeur));
    const x = choix[Math.floor(Math.random() * choix.length)];
    if (POSES[x]) prendrePose(x); else { S.pose = null; humeur(x); }
  }, 40000 + Math.floor(Math.random() * 20000));
  ['pointerdown', 'keydown'].forEach(ev => addEventListener(ev, () => {
    const etaitEndormi = ['veille', 'dort'].includes(S.humeur);
    S.dernierGeste = Date.now();
    if (S.pose) { S.pose = null; if (!S.occupe) humeur(etaitEndormi ? 'reveil' : 'content'); return; }
    if (etaitEndormi && !S.occupe) humeur('reveil');
  }, true));

  /* ---------------------------------------------------------------- Les positions de Troop */
  // Un bras qui monte à l'oreille droite (le téléphone), ajouté aux bras du design sans toucher son fichier.
  const BRAS_TEL = { L: 'M62 162 Q44 174 48 192', R: 'M138 158 Q182 140 170 100', front: 'R' };
  const CYCLE_JOUR = ['assis', 'telephone', 'assis', 'telephone', 'couche', 'zen', 'reveur', 'chante', 'lit-code', 'baille', 'content'];
  const CYCLE_NUIT = ['couche', 'couche', 'dort', 'baille'];
  const POSES = {
    // assis sur un tabouret, une tasse à côté
    assis: { humeur: 'content', motion: 'breathe', vb: '-50 -6 300 266', avant: (I) =>
      `<ellipse cx="100" cy="252" rx="84" ry="7" fill="${I}" opacity=".12"/><rect x="58" y="194" width="84" height="14" rx="7" fill="#E9B98A" stroke="${I}" stroke-width="4"/>`
      + `<path d="M70 208 L62 250 M130 208 L138 250 M76 232 H124" stroke="${I}" stroke-width="5" stroke-linecap="round"/>`
      + `<rect x="170" y="206" width="34" height="8" rx="3" fill="#C98B5A" stroke="${I}" stroke-width="3.5"/><path d="M176 214 V250 M198 214 V250" stroke="${I}" stroke-width="4" stroke-linecap="round"/>`,
      apres: (I) => `<rect x="176" y="186" width="20" height="20" rx="4" fill="#fff" stroke="${I}" stroke-width="3.5"/><path d="M196 190 q8 0 8 6 q0 6 -8 6" fill="none" stroke="${I}" stroke-width="3.5"/>`
        + `<path d="M182 180 q-4 -6 0 -12 M190 180 q-4 -6 0 -12" fill="none" stroke="${I}" stroke-width="2.5" stroke-linecap="round" opacity=".45"/>`,
      robot: { y: -18 } },
    // au téléphone, la main à l'oreille
    telephone: { humeur: 'parle-a', bras: 'tel', motion: 'sway', vb: '-30 -10 260 244',
      apres: (I) => `<g transform="rotate(14 172 84)"><rect x="162" y="58" width="22" height="42" rx="6" fill="${I}"/><rect x="166" y="64" width="14" height="28" rx="2" fill="#9FE7F5"/></g>`
        + `<path d="M196 64 q8 8 0 16 M204 58 q14 14 0 28" fill="none" stroke="${I}" stroke-width="3" stroke-linecap="round" opacity=".5"/>` },
    // couché sur un coussin (le soir, et après un quart d'heure sans geste) : il dort
    couche: { humeur: 'dort', motion: 'breathe', vb: '-40 -20 290 260', sansOmbre: true, extras: [], avant: (I) =>
      `<ellipse cx="100" cy="232" rx="128" ry="7" fill="${I}" opacity=".12"/><rect x="-30" y="196" width="260" height="30" rx="14" fill="#CAD4FF" stroke="${I}" stroke-width="4"/>`
      + `<ellipse cx="66" cy="190" rx="50" ry="15" fill="#fff" stroke="${I}" stroke-width="4"/>`,
      apres: (I) => `<text x="150" y="40" fill="${I}" style="font-family:'Baloo 2',sans-serif;font-weight:800;font-size:22px">z</text><text x="166" y="22" fill="${I}" style="font-family:'Baloo 2',sans-serif;font-weight:800;font-size:30px">Z</text>`
        + `<text x="190" y="0" fill="${I}" style="font-family:'Baloo 2',sans-serif;font-weight:800;font-size:38px">Z</text>`,
      robot: { tourne: -90, x: 0, y: 12 } },
  };
  function poseSVG(nom, cligne) {
    const T = R(), p = POSES[nom], I = '#1B1F4B';
    if (!T.ARMS.tel) T.ARMS.tel = BRAS_TEL;
    const e = Object.assign({}, T.byId[humeurConnue(p.humeur)], p.bras ? { arms: p.bras } : {}, p.extras ? { extras: p.extras } : {},
      cligne && !['dort', 'veille', 'baille'].includes(p.humeur) ? { eyes: 'line' } : {});
    const r = p.robot || {};
    let rob = T.draw(e, { size: 200 }).replace('<svg ', `<svg x="0" y="0" `);
    if (p.sansOmbre) rob = rob.replace(/<ellipse cx="100" cy="216"[^>]*\/>/, '');   // couché : son ombre de robot debout n'a plus de sens
    rob = `<g transform="translate(${r.x || 0} ${r.y || 0})${r.tourne ? ` rotate(${r.tourne} 100 112)` : ''}">${rob}</g>`;
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${p.vb}" width="100%" height="100%" style="overflow:visible;display:block" role="img" aria-label="Troop ${nom}">`
      + (p.avant ? p.avant(I) : '') + rob + (p.apres ? p.apres(I) : '') + '</svg>';
  }

  /* ---------------------------------------------------------------- Les agents, à faire défiler */
  // Au repos, un glissement à gauche ou à droite montre chaque agent à son humeur du jour (accueil.php → agents) ; Troop est
  // le premier ; les flèches du clavier aussi. Rien n'est demandé au serveur pendant le défilement.
  // L'anneau : Troop et les agents sur un cercle vu en perspective, autour des pieds du poste montré ; le poste montré est au
  // centre (en grand), ses voisins sur les côtés, les plus loin derrière, de plus en plus petits et pâles.
  const COULEURS_H = ['', '#1E8E3E', '#5FAF74', '#A0968A', '#E3962F', '#C0392B'];
  function pointsAgents() {
    const z = $('#anneau'); if (!z) return;
    const ag = S.agents || [], n = ag.length + 1;
    z.hidden = n < 2;
    if (n < 2) return;
    if (z.children.length !== n) {
      z.innerHTML = [null, ...ag].map((a, k) => `<button class="mini" data-agent="${k}" aria-label="${a ? esc(a.nom) : 'Troop'}">${a ? `<img src="${esc(a.portrait)}" alt="">` : R() ? R().svg('content', { size: 58 }) : ''}</button>`).join('');
    }
    const i = S.agentI || 0, Rx = 168, Ry = 40;
    [...z.children].forEach((b, k) => {
      let d = ((k - i) % n + n) % n; if (d > n / 2) d -= n;             // la place sur l'anneau, de −n/2 à n/2
      const th = d * 2 * Math.PI / n, c = Math.cos(th);
      const x = Rx * Math.sin(th), y = Ry * c, s = 0.38 + 0.5 * (1 + c) / 2;   // devant : grand et bas ; derrière : petit et haut
      b.style.transform = `translate(${x.toFixed(1)}px, ${y.toFixed(1)}px) scale(${s.toFixed(3)})`;
      b.style.opacity = d === 0 ? '0' : (0.35 + 0.65 * (1 + c) / 2).toFixed(2);   // le poste montré est le grand, au centre
      b.style.pointerEvents = d === 0 ? 'none' : '';
      b.classList.toggle('devant', c > 0.2);
    });
  }
  // la vignette de l'humeur du jour : une petite jauge ronde (le score sur 150 %, à la couleur de l'humeur), le score au centre
  function vignette(a) {
    if (!a.humeur) return `<span class="jour vide"><svg viewBox="0 0 50 50"><circle cx="25" cy="25" r="20" fill="none" style="stroke:var(--color-border)" stroke-width="5"/><text x="25" y="29.5" text-anchor="middle" font-size="12" style="fill:var(--color-text-muted)">–</text></svg><span><span class="hum">${esc(t('pas encore mesuré'))}</span><small>${esc(t("aujourd'hui"))}</small></span></span>`;
    const p = Math.max(0, Math.min(1, (+a.score || 0) / 150)), L = 2 * Math.PI * 20, col = COULEURS_H[a.humeur];
    return `<span class="jour h${a.humeur}"><svg viewBox="0 0 50 50"><circle cx="25" cy="25" r="20" fill="none" style="stroke:var(--color-border)" stroke-width="5"/>`
      + `<circle cx="25" cy="25" r="20" fill="none" stroke="${col}" stroke-width="5" stroke-linecap="round" stroke-dasharray="${(p * L).toFixed(1)} ${L.toFixed(1)}" transform="rotate(-90 25 25)"/>`
      + `<text x="25" y="28.5" text-anchor="middle" font-size="11.5" font-weight="700" style="fill:var(--color-text)">${esc(t('%d %%', Math.round(+a.score)))}</text></svg>`
      + `<span><span class="hum">H${a.humeur} · ${esc(a.humeur_nom)}</span><small>${esc(a.ton)}</small></span></span>`;
  }
  function montrerAgent(i) {
    const n = (S.agents || []).length; if (!n) return;
    i = ((i % (n + 1)) + n + 1) % (n + 1);
    S.agentI = i;
    if (!i) { direAgent(null); poste(null); $('#bulle').textContent = S.accueilTexte || 'Hello ! Comment puis-je t\'aider ?'; dessiner(); pointsAgents(); return; }
    const a = S.agents[i - 1];
    poste(a.id, a.humeur || 2);
    // son humeur ET pourquoi (03/12/2026, Sam : « il me donne son humeur et une phrase qui explique son humeur et pourquoi ») :
    // la phrase vient du serveur (tr_humeur_phrase), il la dit s'il reste montré un instant
    $('#bulle').innerHTML = `<span class="agent-carte"><b>${esc(a.nom)}</b>${vignette(a)}${a.phrase ? `<span class="phrase">${esc(a.phrase)}</span>` : ''}${a.humeur ? `<span class="quand">${esc(t('son humeur du jour · mesurée à %s', a.le))}</span>` : ''}</span>`;
    pointsAgents();
    direAgent(a);
  }
  function direAgent(a) {
    clearTimeout(S.agentDire); Voix.stop(); S.parle = false; S.vis = null;
    if (!a || !a.phrase) return;
    S.agentDire = setTimeout(() => {
      if (S.agents[(S.agentI || 0) - 1] !== a || S.occupe) return;
      S.parle = true; Voix.dire(a.phrase, 'parle').then(() => { S.parle = false; S.vis = null; dessiner(); }).catch(() => { S.parle = false; });
    }, 700);
  }
  (function glisser() {
    const v = $('#vue-troop'); let x0 = null, y0 = 0;
    v.addEventListener('pointerdown', e => { if (!auRepos() || S.occupe || !(S.agents || []).length) return; x0 = e.clientX; y0 = e.clientY; });
    v.addEventListener('pointerup', e => {
      if (x0 === null) return; const dx = e.clientX - x0, dy = e.clientY - y0; x0 = null;
      if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy) * 1.5) montrerAgent((S.agentI || 0) + (dx < 0 ? 1 : -1));
    });
    $('#anneau').addEventListener('click', e => { const b = e.target.closest('[data-agent]'); if (b) montrerAgent(+b.dataset.agent); });
    addEventListener('keydown', e => { if (!auRepos() || S.occupe || e.target.closest('input, textarea')) return;
      if (e.key === 'ArrowRight') montrerAgent((S.agentI || 0) + 1); else if (e.key === 'ArrowLeft') montrerAgent((S.agentI || 0) - 1); });
  })();

  /* ---------------------------------------------------------------- Markdown (sûr) */
  function md(src) {
    const lignes = String(src || '').replace(/\r/g, '').split('\n');
    const out = []; let liste = null, code = null, table = null;
    const inl = (t) => esc(t).replace(/`([^`]+)`/g, '<code>$1</code>').replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>')
      .replace(/\[([^\]]+)\]\((https:\/\/[^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    const fermer = () => { if (liste) { out.push(`</${liste}>`); liste = null; } if (table) { out.push('</table></div>'); table = null; } };
    // Les tableaux des rapports (29/11/2026, Sam : « des tableaux pour toutes ces données, c'est plus compréhensible ») : la
    // première ligne en en-tête, les chiffres à droite, ✅ / ❌ / ❓ en couleur, défilement de côté sur un téléphone.
    const cellule = (c, th) => { const t = c.trim(), num = /^[−+-]?[\d\s.,]+\s*(%|€|k€|h|pts?)?$/.test(t) && /\d/.test(t);
      const etat = /^✅/.test(t) ? ' class="ok"' : /^❌/.test(t) ? ' class="ko"' : /^❓/.test(t) ? ' class="nsp"' : num ? ' class="num"' : '';
      return `<${th ? 'th' : 'td'}${etat}>${inl(t)}</${th ? 'th' : 'td'}>`; };
    for (const l of lignes) {
      if (code !== null) { if (/^```/.test(l)) { out.push('<pre><code>' + esc(code) + '</code></pre>'); code = null; } else code += l + '\n'; continue; }
      if (/^```/.test(l)) { fermer(); code = ''; continue; }
      let m;
      if ((m = l.match(/^(#{1,4})\s+(.*)/))) { fermer(); const n = Math.min(3, m[1].length); out.push(`<h${n}>${inl(m[2])}</h${n}>`); continue; }
      if (/^\s*\|.*\|\s*$/.test(l)) {
        if (/^\s*\|[\s:|-]+\|\s*$/.test(l)) continue;
        const premiere = !table;
        if (!table) { fermer(); out.push('<div class="tab"><table>'); table = true; }
        out.push('<tr>' + l.trim().slice(1, -1).split('|').map(c => cellule(c, premiere)).join('') + '</tr>'); continue;
      }
      if ((m = l.match(/^\s*[-*]\s+(.*)/))) { if (liste !== 'ul') { fermer(); out.push('<ul>'); liste = 'ul'; } out.push('<li>' + inl(m[1]) + '</li>'); continue; }
      if ((m = l.match(/^\s*\d+[.)]\s+(.*)/))) { if (liste !== 'ol') { fermer(); out.push('<ol>'); liste = 'ol'; } out.push('<li>' + inl(m[1]) + '</li>'); continue; }
      fermer();
      if (l.trim()) out.push('<p>' + inl(l) + '</p>');
    }
    if (code !== null) out.push('<pre><code>' + esc(code) + '</code></pre>');
    fermer();
    return '<div class="md">' + out.join('') + '</div>';
  }
  const quand = (d) => { if (!d) return ''; const t = new Date(d.replace(' ', 'T')), n = new Date(); const j = t.toDateString() === n.toDateString(); return j ? t.toLocaleTimeString(I18n.locale(), { hour: '2-digit', minute: '2-digit' }) : t.toLocaleDateString(I18n.locale(), { day: 'numeric', month: 'short' }); };
  const duree = (s) => { if (s == null) return ''; s = Math.max(0, +s); return s < 60 ? t('%d s', Math.round(s)) : s < 3600 ? t('%d min', Math.round(s / 60)) : t('%d h', Math.round(s / 3600)); };
  // Un montant en euros, à la façon de la langue de l'écran (« 1,23 € », « 1,23 zł » non : toujours l'euro).
  const eur = (v) => Number.isFinite(+v) ? new Intl.NumberFormat(I18n.locale(), { style: 'currency', currency: 'EUR' }).format(+v) : String(v) + ' €';
  // Les états dits à l'écran, jamais leur code (des fonctions : traduites à l'appel, le dictionnaire chargé) : une action
  // sans résultat écrit, la dernière analyse complète.
  const STATUTS_ACTION = () => ({ en_cours: t('En cours…'), fait: t('Fait'), refuse: t('Refusé'), erreur: t('Erreur') });
  const STATUTS_ANALYSE = () => ({ fini: t('finie'), erreur: t('en erreur'), arrete: t('arrêtée') });

  /* ---------------------------------------------------------------- Onglets */
  function vue(v) {
    S.vue = v;
    $$('.tabs button').forEach(b => b.setAttribute('aria-selected', String(b.dataset.vue === v)));
    $$('.vue').forEach(e => e.classList.toggle('on', e.id === 'vue-' + v));
    $('#mini').hidden = v === 'troop'; $('#etat').hidden = v !== 'troop';
    $('#micro').style.display = v === 'troop' ? '' : 'none'; $('#micro-txt').style.display = v === 'troop' ? '' : 'none'; $('#clavier').style.display = v === 'troop' ? '' : 'none'; $('#photo').style.display = v === 'troop' ? '' : 'none';
    if (v !== 'troop') $('#saisie').classList.remove('on');
    if (v === 'questions') chargerQuestions();
    if (v === 'memoire') chargerMemoire();
    dessiner();
  }
  $$('.tabs button').forEach(b => b.addEventListener('click', () => vue(b.dataset.vue)));

  /* ---------------------------------------------------------------- État */
  async function chargerEtat() {
    try {
      const lu = await api('etat.php');
      await I18n.charger(lu.langue);   // la langue de la personne (Task 4), avant d'écrire quoi que ce soit
      textesPage();
      S.etat = lu;
      const e = S.etat, c = e.compteurs;
      // Le bouton en haut porte le nom de la personne et ouvre les réglages (Task 4) ; l'état de Troop dans sa bulle
      // d'aide, ou à sa place quand il manque quelque chose (la clé, le serveur).
      const resume = t('%d repos · %d API', c.depots, c.api);
      $('#etat span').textContent = e.cle.connectee ? (e.moi && e.moi.nom) || resume : t('clé Anthropic manquante');
      $('#etat').title = e.cle.connectee ? resume : '';
      $('#etat').classList.toggle('ko', !e.cle.connectee);
      Voix.regler({ nom: e.reglages['voix.nom'] || '', hauteur: +e.reglages['voix.hauteur'] || 1, vitesse: +e.reglages['voix.vitesse'] || 1,
                    bips: +e.reglages['voix.bips'], style: (e.parametres || {}).accent || 'standard', langue: e.reglages.langue || 'fr-FR',
                    moteur: e.reglages['voix.moteur'] || 'elevenlabs', robot: +(e.reglages['voix.robot'] ?? 0.25),
                    elActif: !!(e.voix_el && e.voix_el.cle && e.voix_el.voix),
                    ecoute: (e.reglages['ecoute.moteur'] || 'scribe') === 'scribe' && e.voix_el && e.voix_el.cle && !S.scribeEnPanne ? 'scribe' : 'navigateur' });
      pastille(c.en_cours + c.attente);
      // Qui parle (29/11/2026) : un consultant ou un franchisé n'a ni la Mémoire du PDG ni ses réglages.
      const moi = e.moi || {}, pdg = !moi.profil || moi.profil === 'pdg';
      document.body.classList.toggle('pas-pdg', !pdg);
      $('#tab-memoire').hidden = !pdg;
      if (!pdg) { $('#etat span').textContent = moi.nom; $('#etat').title = (moi.magasins || []).map(m => m.nom).join(', '); }
      // L'accès support (lot 3) : l'exploitant regarde l'appli du client, sans rien pouvoir écrire (le serveur refuse).
      let bandeau = $('#bandeau-support');
      if (moi.support && !bandeau) {
        bandeau = document.createElement('div'); bandeau.id = 'bandeau-support'; bandeau.className = 'bandeau-support'; bandeau.setAttribute('role', 'status');
        bandeau.textContent = t('Accès support, lecture seule'); document.body.prepend(bandeau);
      }
      if (bandeau) bandeau.hidden = !moi.support;
      document.body.classList.toggle('en-support', !!moi.support);
    } catch (x) {
      if (x.message === 'connexion') return;
      // un refus du serveur (un client suspendu : 403) se dit tel quel : ce n'est pas une panne (B5)
      $('#etat span').textContent = x.refus ? x.message : navigator.onLine === false ? t('hors ligne') : t('serveur en panne'); $('#etat').classList.add('ko'); humeur(x.refus ? 'non' : 'hors-ligne');
      $('#etat').title = x.message;
      if (!S.panneDite) { S.panneDite = true; toast(x.refus ? x.message : t('État de Troop illisible : %s', x.message)); }
      console.error('Troop, état :', x);
    }
  }
  function pastille(n) { const p = $('#pastille'); p.hidden = !n; p.textContent = n; }

  /* ---------------------------------------------------------------- La photo */
  function photoRetirer() { S.photo = ''; $('#saisie-photo').hidden = true; $('#saisie-photo img').removeAttribute('src'); }
  function photoReduite(f, max = 1600) {
    return new Promise((ok, ko) => {
      const url = URL.createObjectURL(f), img = new Image();
      img.onload = () => {
        const k = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight)), c = document.createElement('canvas');
        c.width = Math.round(img.naturalWidth * k); c.height = Math.round(img.naturalHeight * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url);
        ok(c.toDataURL('image/jpeg', 0.85));
      };
      img.onerror = () => { URL.revokeObjectURL(url); ko(new Error('illisible')); };
      img.src = url;
    });
  }

  /* ---------------------------------------------------------------- Parler */
  function nettoyer(t) { return t.replace(/\[\[[a-z\-]+(\s*:\s*[^\]]*)?\]\]/g, '').replace(/\[\[[^\]]*$/, '').replace(/\s+/g, ' ').trim(); }
  async function envoyer(texte, photo) {
    texte = (texte || '').trim(); photo = photo || '';
    if (photo && !texte) texte = t('Est-ce bien poussé ? Est-ce bien cuit ?');
    if (!texte || S.occupe) return;
    Voix.stop(); S.vis = null;
    S.occupe = true; S.dernierGeste = Date.now();
    if (auRepos()) { $('#bulle').textContent = ''; repos(false); }   // la salutation du repos ne passe pas dans le fil
    else archiver();
    S.qCourante = texte; S.agentI = 0; S.pose = null; pointsAgents();
    $('#dit-pdg').hidden = false; $('#dit-pdg').textContent = (photo ? '📷 ' : '') + texte;
    $('#bulle').textContent = ''; $('#puces').innerHTML = ''; $('#sous-bulle').innerHTML = '';
    poste(null);
    defiler();
    statut(t('Je réfléchis…')); humeur('reflechit');
    micro('stop');
    let brut = '', ditJusqua = 0, fini = false, longue = setTimeout(() => { if (S.occupe && !S.parle) humeur('calcule'); }, 10000);
    const parole = () => nettoyer(brut.split('[[ecran]]')[0]);
    const dernierMarqueur = () => {
      const avant = brut.split('[[ecran]]')[0];
      const hs = [...avant.matchAll(/\[\[([a-z\-]+)\]\]/g)].map(m => m[1]).filter(h => h !== 'ecran');
      const vs = [...avant.matchAll(/\[\[voix\s*:\s*(chuchote|parle|crie|hurle)\]\]/g)].map(m => m[1]);
      if (vs.length) S.mode = vs[vs.length - 1];
      return hs.length ? hs[hs.length - 1] : null;
    };
    const direLaSuite = (tout) => {
      const p = parole();
      let fin = -1;
      const re = /[.!?…:](\s|$)/g; let m;
      while ((m = re.exec(p))) if (m.index + 1 > ditJusqua) fin = m.index + 1;
      if (tout) fin = p.length;
      if (fin > ditJusqua) {
        const morceau = p.slice(ditJusqua, fin); ditJusqua = fin;
        if (morceau.trim()) { S.parle = true; $('#onde').classList.add('on'); Voix.dire(morceau, S.mode).then(() => { if (!Voix.parle()) { S.parle = false; $('#onde').classList.remove('on'); if (fini) apresParole(); } }); }
      }
    };
    S.mode = 'parle';
    try {
      const r = await fetch('api/parler.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(photo ? { texte, nouvelle: !!S.nouvelle, photo } : { texte, nouvelle: !!S.nouvelle }) });
      S.nouvelle = false;
      if (r.status === 401) { connexion(); throw new Error('connexion'); }
      if (!r.ok || !r.body) throw refusServeur(r.status, await r.json().catch(() => null));
      const lecteur = r.body.getReader(), dec = new TextDecoder();
      let tampon = '', fin = null, qid = 0;
      try {
      for (;;) {
        const { value, done } = await lecteur.read();
        if (done) break;
        tampon += dec.decode(value, { stream: true });
        let i;
        while ((i = tampon.indexOf('\n\n')) >= 0) {
          const bloc = tampon.slice(0, i); tampon = tampon.slice(i + 2);
          const ev = (bloc.match(/^event: (.*)$/m) || [])[1], data = (bloc.match(/^data: (.*)$/m) || [])[1];
          if (!ev || !data) continue;
          const d = JSON.parse(data);
          if (ev === 'texte') {
            brut += d.t;
            const h = dernierMarqueur(); if (h && h !== S.humeur && !S.parle) humeur(h); else if (h) S.humeur = humeurConnue(h);
            const ro = brut.match(/\[\[role\s*:\s*([a-z-]+)\]\]/), bi = brut.match(/\[\[bilan\s*:\s*h?([1-5])\]\]/);
            if (ro && ROLES[ro[1]]) poste(ro[1], bi ? bi[1] : 3);
            $('#bulle').textContent = parole(); statut('');
            direLaSuite(false);
          } else if (ev === 'statut') { statut(d.texte); if (!S.parle) humeur(d.humeur); }
          else if (ev === 'reflexion') { statut(d.t.trim().split('\n').pop().slice(0, 140)); }
          else if (ev === 'modele') { if (d.relais) toast(t('Relais : %s', d.modele)); }
          else if (ev === 'fin') fin = d;
          else if (ev === 'question') qid = d.id;
          else if (ev === 'role') poste(d.role, d.bilan);
          else if (ev === 'danse') danser(d.pct, d.cfg);
          else if (ev === 'equipe') { S.equipe = d.roles; $('#sous-bulle').innerHTML = carteEquipe(d.roles); }
          else if (ev === 'erreur') throw Object.assign(new Error(d.message), { code: d.code, type: d.type, serveur: true });
        }
      }
      } catch (x) {
        // Le flux s'est coupé (réseau, relais) : le serveur, lui, continue (ignore_user_abort) et range la réponse
        // dans la question. On la suit au lieu d'afficher « network error ».
        if (x.serveur || !qid || x.message === 'connexion') throw x;
        fin = await suivreQuestion(qid);
      }
      clearTimeout(longue);
      fini = true;
      if (!fin && qid) fin = await suivreQuestion(qid);
      if (!fin) throw new Error(t("la réponse s'est coupée"));
      // un refus du système (budget, plafond : l'humeur quota, sans un mot du modèle) : hors fr, affiché traduit, pas dit
      const refus = !brut.trim() && fin.humeur === 'quota';
      if (!brut.trim() && fin.parole) brut = fin.parole;
      $('#bulle').textContent = fin.parole || parole();
      humeur(fin.humeur);
      poste(fin.role, fin.bilan);
      if (I18n.dire(brut, refus)) direLaSuite(true);
      S.derniere = fin;
      afficherSuite(fin);
      defiler();
      if (!Voix.parle()) apresParole();
    } catch (x) {
      clearTimeout(longue);
      // un refus du serveur avant le flux (403 de l'accès support ou d'un client suspendu, B1) : dit comme les autres
      // refus, par un toast, sans l'humeur « erreur »
      if (x.refus) { humeur('non'); toast(x.message); $('#bulle').textContent = x.message; statut(''); return; }
      // le code et la sorte du refus (parler.php, Task 5) : son message arrive dans la langue de la personne
      const sansCle = x.type === 'cle' || (/clé/.test(x.message) && !/refusée/.test(x.message));
      humeur(sansCle || x.code === 401 || /clé|401/.test(x.message) ? 'fache' : x.code === 429 || x.code === 529 || /429|quota|rate/i.test(x.message) ? 'etourdi' : 'erreur');
      $('#bulle').textContent = sansCle ? t('Il me manque la clé Anthropic. Votre contact Trooper peut la poser.') : (x.serveur ? x.message : t('Ça a coincé : %s', x.message));
      if ($('#vue-troop').classList.contains('poste-on')) { const src = ($('#poste').getAttribute('src') || '').match(/_(MET-\d+)_([a-z-]+)_H/); if (src) poste(src[2], 5); }   // le poste, pas content du tout
      statut(''); S.parle = false; $('#onde').classList.remove('on');
    } finally {
      S.occupe = false; S.dernierGeste = Date.now(); micro('repos'); chargerEtat();
    }
  }
  function apresParole() {
    S.vis = null; dessiner(); S.dernierGeste = Date.now();
    if (S.etat && S.etat.reglages.mains_libres === '1' && Voix.peutEcouter && S.vue === 'troop' && !S.occupe) setTimeout(() => { if (!S.parle && !S.occupe) ecouterDebut(true); }, 500);
  }
  function statut(t) { $('#statut').textContent = t || ''; }

  /** Attend qu'une question soit répondue (toutes les 3 s, 30 min au plus) ; rend ce que « fin » aurait apporté. */
  async function suivreQuestion(id) {
    statut(t('La connexion a sauté, je finis quand même…'));
    for (let i = 0; i < 600; i++) {
      await new Promise(r => setTimeout(r, 3000));
      let q;
      try { q = (await api('questions.php?id=' + id)).question; } catch (e) { if (e.message === 'connexion') throw e; continue; }
      if (!q || q.statut === 'en_cours') continue;
      if (q.statut === 'erreur') throw Object.assign(new Error(q.parole || t('erreur')), { serveur: true });
      return { parole: q.parole || '', detail: q.detail || '', humeur: q.humeur, choix: q.choix || [], question: q };
    }
    throw new Error(t("toujours pas de réponse : regarde l'onglet Questions"));
  }

  function afficherSuite(f) {
    const q = f.question || {}, p = [];
    if (q.mission_id) p.push(`<button class="puce fonce" data-aller="questions">${esc(t('Sous-agents lancés →'))}</button>`);
    (f.choix || []).forEach(c => p.push(`<button class="puce" data-dire="${esc(c)}">${esc(c)}</button>`));
    (q.sources || []).slice(0, 4).forEach(s => p.push(`<span class="puce src">${esc(s)}</span>`));
    $('#puces').innerHTML = p.join('');
    let h = '';
    (q.actions || []).filter(a => a.statut === 'attente').forEach(a => { h += carteAction(a); });
    h += graphiques(q) + affiches(q);
    if (f.detail) h += `<details class="carte detail" open><summary>${esc(t('Le détail'))}</summary>${md(f.detail)}</details>`;
    if (f.equipe) h = carteEquipe(f.equipe) + h;
    $('#sous-bulle').innerHTML = h;
    if (window.TroopGraphique) TroopGraphique.brancher($('#sous-bulle'), q.actions);
  }
  // Le post Facebook tel que la Page le montrera (29/11/2026, Sam : « montre-moi ce que ça donne ») : en-tête de la
  // Page, texte, photo, barre J'aime · Commenter · Partager ; puis Publier / Refuser tant qu'il attend.
  // L'équipe de Troop (29/11/2026, « si je lui demande de présenter tous ces postes ») : la matrice, poste par poste.
  function carteEquipe(roles) {
    return `<div class="carte detail equipe"><b>${esc(t("L'équipe de Troop"))}</b>` + (roles || []).map(r => `<div class="eq-ligne"><img src="${esc(r.portrait)}" alt="" loading="lazy">
      <div><b>${esc(r.nom)}</b><small><span>${esc(t('Prend :'))}</span> ${esc(r.prend)}</small><small><span>${esc(t('Rend compte de :'))}</span> ${esc(r.compte)}</small></div></div>`).join('') + '</div>';
  }
  // La date d'un post programmé dans la langue de l'écran (« lundi 30/11 à 19:00 ») ; illisible : le texte du serveur.
  function quandFb(prog) {
    const d = new Date(prog.date + 'T' + prog.heure);
    return isNaN(d) ? String(prog.texte || '').replace(/^le /, '') : t('%s à %s', d.toLocaleDateString(I18n.locale(), { weekday: 'long', day: '2-digit', month: '2-digit' }), prog.heure);
  }
  function carteFacebook(a) {
    // le nom de la marque : celui du client (etat.php), plus celui du code (lot 2, tâche 7)
    const marque = (S.etat && S.etat.client && S.etat.client.nom) || '';
    const ap = a.apercu || {}, pages = ap.pages || [], p = pages[0] || { nom: marque || t('La marque'), message: '' }, img = (ap.images || [])[0];
    const nomCourt = n => marque && n.toLowerCase().startsWith(marque.toLowerCase()) ? n.slice(marque.length).trim() : n;
    const autres = pages.slice(1).map(x => esc(x.nom)).join(', ');
    const etat = a.statut === 'attente' ? '' : `<p style="margin:8px 0 0"><b>${a.statut === 'fait' ? '✓ ' : ''}${esc(a.resultat || STATUTS_ACTION()[a.statut] || a.statut)}</b></p>`;
    const prog = ap.programme;   // programmé (03/12/2026) : « Programmer le lundi 30/11 à 19:00 »
    return `<div class="carte detail" data-action="${a.id}"><b>${esc(a.statut !== 'attente' ? t('Post Facebook') : prog ? t('Post Facebook à programmer') : t('Post Facebook à publier'))}</b>
      <div class="fb"><div class="fb-tete"><span class="fb-av">${esc(nomCourt(p.nom || 'A').charAt(0) || 'A')}</span><span><b>${esc(p.nom)}</b><small>${esc(prog ? quandFb(prog) : t('Maintenant'))} · 🌐</small></span></div>
      <p class="fb-txt">${esc(p.message)}</p>${img ? `<img class="fb-img" src="${esc(img)}" alt="" loading="lazy">` : ''}
      <div class="fb-barre"><span>👍 ${esc(t("J'aime"))}</span><span>💬 ${esc(t('Commenter'))}</span><span>↗ ${esc(t('Partager'))}</span></div></div>
      ${autres ? `<small>${esc(t('Aussi sur :'))} ${autres}</small>` : ''}${etat}`
      + (a.statut === 'attente' ? `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">${esc(prog ? t('Programmer le %s', quandFb(prog)) : t('Publier sur Facebook'))}</button><button class="btn" data-op="refuser" data-id="${a.id}">${esc(t('Refuser'))}</button></div>` : '') + '</div>';
  }
  // Les affiches A4 de la réponse (outil preparer_affiche, 03/12/2026) : l'aperçu, et le PDF à télécharger.
  function affiches(q) {
    return (q.actions || []).filter(a => a.genre === 'affiche').map(a => `<div class="carte detail affiche"><b>${esc((a.affiche && a.affiche.titre) || a.titre)}</b>
      <a href="api/affiche.php?id=${a.id}&f=pdf" target="_blank" rel="noopener"><img src="api/affiche.php?id=${a.id}&f=png" alt="${esc(t("Aperçu de l'affiche"))}" loading="lazy"></a>
      <div class="btns"><a class="btn fonce" href="api/affiche.php?id=${a.id}&f=pdf&telecharger=1">${esc(t('Télécharger le PDF (A4)'))}</a></div></div>`).join('');
  }
  // Les graphiques de la réponse (outil graphique, graphique.js).
  function graphiques(q) { return window.TroopGraphique ? (q.actions || []).filter(a => a.genre === 'graphique').map(a => TroopGraphique.carte(a)).join('') : ''; }
  function carteAction(a) {
    if (a.genre === 'sms') return `<div class="carte detail" data-action="${a.id}"><b>${esc(t('SMS à confirmer'))}</b><p style="margin:6px 0">${esc(a.titre)}</p><p style="margin:6px 0;white-space:pre-wrap;background:var(--color-bg);padding:10px;border-radius:10px">${esc(a.message)}</p><small>${esc(a.numero)} · ${esc(t('%s caractères', a.message.length))}</small>`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">${esc(t('Confirmer et envoyer'))}</button><button class="btn" data-op="refuser" data-id="${a.id}">${esc(t('Refuser'))}</button></div></div>`;
    if (a.genre === 'facebook') return carteFacebook(a);
    if (a.genre === 'audit') return `<div class="carte detail" data-action="${a.id}"><b>${esc(t('Analyse complète et audit à confirmer'))}</b><p style="margin:6px 0">${esc(a.titre)}</p><small>${esc(t("L'activité dans le cockpit et le code de tous les dépôts, puis une synthèse ; en plus de ton plafond du jour."))}</small>`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">${esc(t('Lancer'))}</button><button class="btn" data-op="refuser" data-id="${a.id}">${esc(t('Refuser'))}</button></div></div>`;
    if (a.genre === 'formation') return `<div class="carte detail" data-action="${a.id}"><b>${esc(t('Suppression dans la Formation à confirmer'))}</b><p style="margin:6px 0">${esc(a.titre)}</p><small><code>${esc(a.requete)}</code></small>`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">${esc(t('Confirmer'))}</button><button class="btn" data-op="refuser" data-id="${a.id}">${esc(t('Refuser'))}</button></div></div>`;
    // une écriture dans une API saisie (lot 4, Task 3) : ce qui partira, confirmé par la personne qui l'a demandée
    if (a.genre === 'api') return `<div class="carte detail" data-action="${a.id}"><b>${esc(t('Écriture dans une API à confirmer'))}</b><p style="margin:6px 0">${esc(a.titre)}</p><small><code>${esc(a.requete)}</code>${a.arguments && !['[]', '{}'].includes(a.arguments) ? '<br><code>' + esc(a.arguments) + '</code>' : ''}</small>`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">${esc(t('Confirmer'))}</button><button class="btn" data-op="refuser" data-id="${a.id}">${esc(t('Refuser'))}</button></div></div>`;
    return `<div class="carte detail" data-action="${a.id}"><b>${esc(t('Pull request à confirmer'))}</b><p style="margin:6px 0">${esc(a.titre)} · <code>${esc(a.depot)}</code></p>`
      + `<small>${a.fichiers.map(f => esc(f.chemin) + ' (' + esc(I18n.pluriel(f.lignes, t('%d ligne', f.lignes), t('%d lignes', f.lignes))) + ')').join('<br>')}</small>${a.description ? md(a.description) : ''}`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">${esc(t('Confirmer et envoyer'))}</button><button class="btn" data-op="refuser" data-id="${a.id}">${esc(t('Refuser'))}</button></div></div>`;
  }
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-dire],[data-aller],[data-op]');
    if (!b) return;
    if (b.dataset.dire) envoyer(b.dataset.dire);
    else if (b.dataset.aller) vue(b.dataset.aller);
    else if (b.dataset.op) {
      b.disabled = true;
      try {
        await api('questions.php', { op: b.dataset.op, id: +b.dataset.id });
        toast(b.dataset.op === 'confirmer' ? t('Envoyé. Troop te dira le résultat.') : b.dataset.op === 'refuser' ? t('Refusé.') : t('Arrêté.'));
        humeur(b.dataset.op === 'confirmer' ? 'pouce' : b.dataset.op === 'refuser' ? 'daccord' : 'oui');
        const c = b.closest('[data-action]'); if (c) c.remove();
        chargerQuestions();
      } catch (x) { toast(x.message); b.disabled = false; }
    }
  });

  /* ---------------------------------------------------------------- Micro */
  function micro(etat) {
    const m = $('#micro');
    m.classList.toggle('on', etat === 'ecoute' || etat === 'stop');
    $('#micro-ico').innerHTML = etat === 'stop' ? '<rect x="7" y="7" width="10" height="10" rx="2" fill="#fff" stroke="none"/>' : '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5V21"/>';
    $('#micro-txt').textContent = etat === 'ecoute' ? t("Je t'écoute… relâche pour envoyer") : etat === 'stop' ? t('Touche pour couper Troop') : t('Maintiens pour parler à Troop');
  }
  function ecouterDebut(mainsLibres) {
    if (S.ecoute) return;
    if (!Voix.peutEcouter) { $('#saisie').classList.add('on'); $('#saisie-txt').focus(); toast(t("Ce navigateur n'écoute pas : écris à Troop.")); return; }
    Voix.stop(); S.vis = null;
    humeur('ecoute'); Voix.bip('ecoute'); micro('ecoute');
    $('#dit-pdg').hidden = false; $('#dit-pdg').textContent = '…';
    S.mainsLibres = !!mainsLibres;
    let dernier = Date.now();
    S.ecoute = Voix.ecouter({
      surBrouillon: (t, etat) => { $('#dit-pdg').textContent = etat ? t : (t ? '« ' + t + ' »' : '…'); dernier = Date.now(); },
      surFin: (t) => { S.ecoute = null; micro('repos'); if (t) envoyer(t); else { $('#dit-pdg').hidden = true; humeur('hein'); } },
      surErreur: (e, scribe) => {
        S.ecoute = null; micro('repos'); humeur(e === 'not-allowed' ? 'fache' : 'confus');
        if (scribe && e !== 'not-allowed') { S.scribeEnPanne = true; Voix.regler({ ecoute: 'navigateur' }); toast(t('Scribe ne répond pas (%s) : je repasse sur la dictée du téléphone. Redis-le.', e)); $('#dit-pdg').hidden = true; return; }
        toast(e === 'not-allowed' ? t('Le micro est refusé : autorise-le pour cette page.') : t('Micro : %s', e));
      },
    });
    if (mainsLibres && S.ecoute) {   // mains libres : on envoie après 1,6 s de silence
      const t = setInterval(() => { if (!S.ecoute) return clearInterval(t); if (Date.now() - dernier > 1600 && $('#dit-pdg').textContent.length > 4) { clearInterval(t); ecouterFin(); } }, 300);
    }
  }
  function ecouterFin() { if (S.ecoute) S.ecoute.stop(); }
  (function brancherMicro() {
    const m = $('#micro'); let appui = 0, maintenu = false;
    m.addEventListener('pointerdown', (e) => {
      e.preventDefault(); Voix.debloquer();
      if (S.occupe || S.parle) { Voix.stop(); S.parle = false; S.vis = null; $('#onde').classList.remove('on'); humeur('pardon'); return; }
      if (S.ecoute) { ecouterFin(); return; }       // mode « touche » : second appui = envoyer
      appui = Date.now(); maintenu = true; ecouterDebut(false);
    });
    const relache = () => { if (!maintenu) return; maintenu = false; if (Date.now() - appui > 450) ecouterFin(); /* sinon : appui court = on écoute jusqu'au prochain appui */ };
    m.addEventListener('pointerup', relache); m.addEventListener('pointercancel', relache); m.addEventListener('pointerleave', relache);
    m.addEventListener('contextmenu', e => e.preventDefault());
    $('#clavier').addEventListener('click', () => { Voix.debloquer(); const s = $('#saisie'); s.classList.toggle('on'); if (s.classList.contains('on')) $('#saisie-txt').focus(); });
    $('#saisie').addEventListener('submit', (e) => { e.preventDefault(); const t = $('#saisie-txt').value, ph = S.photo || ''; $('#saisie-txt').value = ''; $('#saisie').classList.remove('on'); photoRetirer(); envoyer(t, ph); });
    // Une photo (29/11/2026, Sam : « Assistant technique (possibilité de mettre une photo) : est-ce que c'est poussé, est-ce
    // bien cuit ? ») : l'appareil du téléphone (ou un fichier), réduite à 1 600 px en JPEG, puis la question dans la saisie.
    $('#photo').addEventListener('click', () => { Voix.debloquer(); $('#photo-fichier').value = ''; $('#photo-fichier').click(); });
    $('#photo-fichier').addEventListener('change', async (e) => {
      const f = e.target.files && e.target.files[0]; if (!f) return;
      try { S.photo = await photoReduite(f); } catch (x) { toast(t('Cette photo ne se lit pas : essaie en JPEG.')); return; }
      $('#saisie-photo img').src = S.photo; $('#saisie-photo').hidden = false;
      const s = $('#saisie'); s.classList.add('on');
      if (!$('#saisie-txt').value.trim()) $('#saisie-txt').value = t('Est-ce bien poussé ? Est-ce bien cuit ?');
      $('#saisie-txt').focus(); $('#saisie-txt').select();
    });
    $('#saisie-photo-x').addEventListener('click', () => photoRetirer());
  })();
  Voix.surVisemes((v, mode, tete) => { S.vis = v; S.visMode = mode || 'parle'; S.visTete = tete || 0; dessiner(); });

  /* ---------------------------------------------------------------- Questions */
  async function chargerQuestions() {
    let j;
    try { j = await api('questions.php'); } catch (x) { $('#questions').innerHTML = `<p class="vide">${esc(x.message)}</p>`; return; }
    const enCours = j.missions.filter(m => m.statut === 'en_cours');
    const attente = j.questions.flatMap(q => (q.actions || []).filter(a => a.statut === 'attente'));
    pastille(enCours.length + attente.length);
    surveillerMissions(j);
    let h = '';
    if (attente.length) h += `<h2 class="sec">${esc(t('À confirmer · %d', attente.length))}</h2><div class="liste">${attente.map(carteAction).join('')}</div>`;
    h += `<h2 class="sec">${esc(t('En cours · %d', enCours.length))}</h2>`;
    h += enCours.length ? '<div class="liste">' + enCours.map((m, i) => carteMission(m, i === 0)).join('') + '</div>' : `<p class="vide">${esc(t('Aucun sous-agent ne travaille. Demande un audit à Troop.'))}</p>`;
    const finies = j.questions.filter(q => !['en_cours', 'mission'].includes(q.statut));
    h += `<h2 class="sec">${esc(t('Terminées'))}</h2>`;
    h += finies.length ? '<div class="carte lst">' + finies.map(q => `<button class="ligne" data-q="${q.id}"><span class="mini-r" aria-hidden="true">${q.portrait ? `<img src="${esc(q.portrait)}" alt="" style="width:34px;height:auto">` : R() ? R().svg(humeurConnue(q.humeur), { size: 34 }) : ''}</span><span class="t"><b>${q.genre === 'rapport' ? '📋 ' : ''}${esc(q.texte)}</b><small>${esc((q.parole || '').slice(0, 120))}</small></span><small>${quand(q.cree)}</small></button>`).join('') + '</div>' : `<p class="vide">${esc(t('Pas encore de question. Parle à Troop.'))}</p>`;
    $('#questions').innerHTML = h;
    planifierQuestions(enCours.length > 0);
  }
  function carteMission(m, ouverte) {
    const sub = m.enfants.find(e => e.statut === 'en_cours') || m.enfants[0] || {};
    const n = m.enfants.length;
    return `<div class="carte mission"><div class="tete"><span>${esc(m.titre)}</span><span class="pc">${esc(t('%d %%', m.progression))}</span></div>`
      + `<div class="barre"><u style="width:${m.progression}%"></u></div>`
      + `<small>${esc(I18n.pluriel(n, t('%d sous-agent', n), t('%d sous-agents', n)))}${sub.titre ? ' · ' + esc(sub.titre) : ''} · ${esc(duree(m.depuis))}</small>`
      + (ouverte ? `<ul class="etapes">${m.enfants.map(e => `<li class="${e.statut}">${esc(e.titre)}${e.statut === 'en_cours' ? ` · ${esc(t('%d %%', e.progression))}${e.etape ? ', ' + esc(e.etape) : ''}` : e.statut === 'erreur' ? ' · ' + esc(e.erreur || t('échec')) : ''}</li>`).join('')}</ul>` : '')
      + `<div class="btns"><button class="btn" data-op="arreter" data-id="${m.id}">${esc(t('Arrêter'))}</button></div></div>`;
  }
  function planifierQuestions(vite) {
    clearTimeout(S.minuteurQ);
    S.minuteurQ = setTimeout(async () => { if (S.vue === 'questions') chargerQuestions(); else { try { surveillerMissions(await api('questions.php')); } catch (x) {} planifierQuestions(S.missionsActives); } }, vite ? 4000 : 30000);
  }
  // Quand une mission se termine, Troop l'annonce (s'il n'est pas occupé).
  function surveillerMissions(j) {
    // Les alertes des contrôles automatiques (29/11/2026) : une notification sur le téléphone, et un mot à l'écran.
    const alertes = (j.questions || []).filter(q => q.genre === 'alerte');
    if (S.alertesVues) alertes.filter(q => !S.alertesVues.has(q.id)).forEach(q => {
      const phrase = (q.texte || '').replace(/^🔔\s*/, '') + (q.parole ? ' · ' + q.parole : '');
      if ('Notification' in window && Notification.permission === 'granted' && document.hidden) notifier(phrase); else toast('🔔 ' + phrase);
    });
    S.alertesVues = new Set(alertes.map(q => q.id));
    const finies = new Set(j.missions.filter(m => m.statut !== 'en_cours').map(m => m.id));
    S.missionsActives = j.missions.some(m => m.statut === 'en_cours');
    if (S.finies) {
      j.missions.filter(m => finies.has(m.id) && !S.finies.has(m.id)).forEach(m => {
        const q = j.questions.find(x => x.id === m.question_id);
        const phrase = (q && q.parole) || (m.statut === 'fini' ? t('Mission accomplie : %s.', m.titre) : t('La mission %s a échoué.', m.titre));
        // la phrase de secours et un arrêt pour le budget (humeur quota) viennent du système : hors fr, affichés, pas dits
        const dite = I18n.dire(phrase, !(q && q.parole) || q.humeur === 'quota');
        if ('Notification' in window && Notification.permission === 'granted' && document.hidden) notifier(phrase);
        if (!S.occupe && !S.parle && S.vue === 'troop') {
          humeur(m.statut === 'fini' ? 'mission-ok' : 'decu');
          $('#dit-pdg').hidden = true; $('#bulle').textContent = phrase;
          if (q) afficherSuite({ question: q, detail: q.detail, choix: q.choix });
          S.parle = true; Voix.dire(dite, 'parle').then(() => { S.parle = false; S.vis = null; dessiner(); });
        } else toast(t('Mission finie : %s', m.titre));
      });
    }
    S.finies = finies;
  }
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-q]'); if (!b) return;
    api('questions.php').then(j => { const q = j.questions.find(x => x.id === +b.dataset.q); if (q) pageQuestion(q); });
  });
  function pageQuestion(q) {
    // un refus du système (humeur quota), hors fr : affiché, pas dit, donc pas de « Réécouter »
    const aDire = I18n.dire(q.parole || '', q.humeur === 'quota'), muet = !!q.parole && !aDire;
    page(`<div class="hd"><button class="retour" data-fermer>‹ ${esc(t('Retour'))}</button><button class="ferme" data-fermer aria-label="${esc(t('Fermer'))}">✕</button></div>
      <div style="display:flex;gap:12px;align-items:center"><div style="width:64px;flex:0 0 64px">${q.portrait ? `<img src="${esc(q.portrait)}" alt="" style="width:64px;height:auto">` : R().svg(humeurConnue(q.humeur), { size: 64 })}</div><div><small style="color:var(--color-text-muted)">${quand(q.cree)}${q.role_nom ? ' · ' + esc(q.role_nom) + (q.bilan ? ' · ' + esc(BILANS_NOMS[q.bilan] || '') : '') : ''} · ${esc(q.modele || '')}</small><h1 style="font-size:21px">${esc(q.texte)}</h1></div></div>
      <p style="font:500 16px/1.5 var(--font-ui)">${esc(q.parole || '')}</p>
      ${muet ? '' : `<div class="btns"><button class="btn" data-redire="${q.id}">▶ ${esc(t('Réécouter'))}</button></div>`}
      ${(q.actions || []).filter(a => a.statut === 'attente').map(carteAction).join('')}
      ${graphiques(q)}${affiches(q)}
      ${q.detail ? md(q.detail) : ''}
      ${(q.sources || []).length ? `<h2 class="sec">${esc(t('Sources'))}</h2><div` + ' class="puces" style="justify-content:flex-start">' + q.sources.map(s => `<span class="puce src">${esc(s)}</span>`).join('') + '</div>' : ''}`);
    const redire = $('[data-redire]'); if (redire) redire.onclick = () => { Voix.stop(); Voix.dire(aDire, 'parle'); };
    if (window.TroopGraphique) TroopGraphique.brancher(document.body, q.actions);
  }

  /* ---------------------------------------------------------------- Mémoire */
  // une fonction : les noms se traduisent à l'appel, une fois le dictionnaire chargé
  const CATS = () => [['idee', t('Idées')], ['decision', t('Décisions')], ['savoir_faire', t('Ton savoir-faire')], ['procedure', t('Procédures')], ['fait', t('Faits')],
    ['personne', t('Personnes')], ['risque', t('Risques')], ['classes', t('Classes')], ['depots', t('Repos')], ['api', t('API')]];
  const nomGenre = (g) => (CATS().find(c => c[0] === g) || [g, g])[1];
  // d'où vient un souvenir : dicté à Troop (voix), relevé par un audit, ajouté à la main
  const origineSouvenir = (x) => x.source === 'voix' ? t('Dicté %s', quand(x.cree)) : x.source === 'audit' ? t('Audit %s', quand(x.cree)) : t('Ajouté %s', quand(x.cree));
  async function chargerMemoire() {
    const q = $('#mem-q').value.trim();
    let j;
    try { j = await api('memoire.php?' + new URLSearchParams({ q, genre: S.memGenre })); } catch (x) { $('#memoire').innerHTML = `<p class="vide">${esc(x.message)}</p>`; return; }
    const c = j.compteurs;
    let h = '';
    if (S.memGenre) {
      const nom = (CATS().find(x => x[0] === S.memGenre) || [0, ''])[1];
      h += `<div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px"><button class="retour" id="mem-retour">‹ ${esc(t('Toute la mémoire'))}</button><b>${esc(nom)}</b></div>`;
      if (S.memGenre === 'classes') h += j.items.length ? '<div class="carte lst" style="margin-top:10px">' + j.items.map(x => `<div class="ligne"><span class="t"><b>${esc(x.nom)} <small style="display:inline">${esc(x.genre)}</small></b><small>${esc(x.depot)}/${esc(x.fichier)}${x.ligne ? ':' + x.ligne : ''}</small>${x.resume ? `<small>${esc(x.resume)}</small>` : ''}</span></div>`).join('') + '</div>' : `<p class="vide">${esc(t('Aucune classe : synchronise les dépôts (Réglages de Troop → Dépôts et API).'))}</p>`;
      else if (S.memGenre === 'depots' || S.memGenre === 'api') { pageDepots(S.memGenre); S.memGenre = ''; return chargerMemoire(); }
      else h += (j.items.length ? '<div class="carte lst" style="margin-top:10px">' + j.items.map(x => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(x.titre)}</b> <small style="display:inline">${esc(origineSouvenir(x))}</small></summary>${md(x.contenu)}<div class="btns"><button class="btn" data-archiver="${x.id}">${esc(t('Archiver'))}</button></div></details>`).join('') + '</div>' : `<p class="vide">${esc(t('Rien ici. Dicte-le à Troop : « Troop, note que… »'))}</p>`)
        + `<div class="carte" style="margin-top:14px"><b>${esc(t('Ajouter à la main'))}</b><input class="recherche" id="mem-titre" placeholder="${esc(t('Titre'))}" style="margin-top:8px;box-shadow:none"><textarea class="zone" id="mem-contenu" placeholder="${esc(t('Le détail, compréhensible par un inconnu'))}"></textarea><div class="btns"><button class="btn fonce" id="mem-ajout">${esc(t('Ajouter'))}</button></div></div>`;
    } else {
      h += '<div class="carte lst" style="margin-top:14px">' + CATS().map(([g, n]) => `<button class="ligne" data-cat="${g}"><span class="t"><b>${esc(n)}</b></span><span class="n">${c[g] || 0} ›</span></button>`).join('') + '</div>';
      if (q && j.items.length) h += `<h2 class="sec">${esc(t('Trouvé'))}</h2><div class="carte lst">` + j.items.slice(0, 30).map(x => `<div class="ligne"><span class="t"><b>${esc(x.titre)}</b><small>${esc(nomGenre(x.genre))} · ${esc((x.contenu || '').slice(0, 140))}</small></span></div>`).join('') + '</div>';
      else if (!q) {
        const rec = await api('memoire.php').then(x => x.items.slice(0, 5)).catch(() => []);
        if (rec.length) h += `<h2 class="sec">${esc(t('Enregistré récemment'))}</h2><div class="carte lst">` + rec.map(x => `<div class="ligne"><span class="t"><b>${esc(nomGenre(x.genre))} · ${esc(x.titre)}</b><small>${esc(origineSouvenir(x))}</small></span></div>`).join('') + '</div>';
      }
      h += `<div style="margin-top:18px"><button class="btn fonce grand" id="dossier-gen">${esc(t('Générer le dossier de passation'))}</button><p style="text-align:center;font-size:12.5px;color:var(--color-text-muted);margin:8px 0 0">${esc(t('Pour le futur repreneur · PDF + accès Troop'))} · <button class="retour" id="dossier-voir" style="font-size:12.5px;text-decoration:underline">${esc(t('voir le dossier'))}</button></p></div>`;
    }
    $('#memoire').innerHTML = h;
    const r = $('#mem-retour'); if (r) r.onclick = () => { S.memGenre = ''; chargerMemoire(); };
    $$('[data-cat]').forEach(b => b.onclick = () => { S.memGenre = b.dataset.cat; chargerMemoire(); });
    $$('[data-archiver]').forEach(b => b.onclick = async () => { await api('memoire.php', { op: 'archiver', id: +b.dataset.archiver }); chargerMemoire(); });
    const a = $('#mem-ajout'); if (a) a.onclick = async () => { try { await api('memoire.php', { op: 'ajouter', genre: S.memGenre, titre: $('#mem-titre').value, contenu: $('#mem-contenu').value }); humeur('memorise'); toast(t("C'est noté.")); chargerMemoire(); } catch (x) { toast(x.message); } };
    const g = $('#dossier-gen'); if (g) g.onclick = async () => { g.disabled = true; try { await api('depots.php', { op: 'dossier' }); humeur('passation'); toast(t('Troop rédige le dossier : suis-le dans Questions.')); vue('questions'); } catch (x) { toast(x.message); g.disabled = false; } };
    const v = $('#dossier-voir'); if (v) v.onclick = pageDossier;
  }
  let tMem; $('#mem-q').addEventListener('input', () => { clearTimeout(tMem); tMem = setTimeout(chargerMemoire, 250); });

  /* ---------------------------------------------------------------- Feuilles */
  function ouvrir(id) { $('#voile').classList.add('on'); $('#' + id).classList.add('on'); }
  function fermer() { $$('.feuille').forEach(f => f.classList.remove('on')); $('#voile').classList.remove('on'); if (location.hash === '#reglages') history.replaceState(null, '', location.pathname + location.search); }
  function page(html) { $('#page').innerHTML = html; $('#feuille-reglages').classList.remove('on'); ouvrir('feuille-page'); $('#feuille-page').scrollTop = 0; }
  $('#voile').onclick = fermer;
  document.addEventListener('click', e => { if (e.target.closest('[data-fermer]')) fermer(); });
  addEventListener('keydown', e => { if (e.key === 'Escape') fermer(); });

  /* ---------------------------------------------------------------- La roue */
  // Plus de roue sur l'écran (29/11/2026, Sam : « take off paramètre dans l'application ») : les réglages s'ouvrent à
  // l'adresse #reglages (lien « Réglages de Troop » du back office) ; fermés, l'adresse redevient celle de la page.
  function reglagesParAdresse() { if (location.hash === '#reglages') { reglages(); ouvrir('feuille-reglages'); } }
  window.addEventListener('hashchange', reglagesParAdresse);
  setTimeout(reglagesParAdresse, 0);
  // Le bouton au nom de la personne, en haut (Task 4, maquette roue-langue) : ses réglages.
  $('#etat').onclick = () => { if (location.hash === '#reglages') reglagesParAdresse(); else location.hash = '#reglages'; };
  // La personne connectée : son nom ; son profil, ses magasins, son client ; se déconnecter.
  function lignePersonne(e) {
    const m = e.moi, quoi = [m.profil_nom, (m.magasins || []).map(x => x.nom).join(', '), e.client && e.client.nom].filter(Boolean).join(' · ');
    return `<div class="reg"><div class="t"><b>${esc(m.nom)}</b><small>${esc(quoi)}</small></div><button class="btn" id="r-sortir">${esc(t('Se déconnecter'))}</button></div>`;
  }
  // Sa langue (Task 4) : les quatre, chacune dans sa langue ; Troop, lui, parle toujours français. Le choix s'écrit
  // (connexion.php, op langue ; l'accès support est refusé), sert aussi à l'écran de connexion suivant (le cookie), puis
  // la page se recharge dans la langue choisie, réglages ouverts.
  function sectionLangue(e) {
    const l = e.langue || I18n.langue();
    return `<h2 class="sec" id="r-langue-titre">${esc(t('Langue'))}</h2>
      <div class="langues-choix" role="radiogroup" aria-labelledby="r-langue-titre">${Object.entries(I18n.LANGUES).map(([k, n]) =>
        `<button type="button" class="langue${k === l ? ' on' : ''}" role="radio" aria-checked="${k === l}" lang="${k}" data-choix-langue="${k}">${esc(n)}<span class="coche" aria-hidden="true"></span></button>`).join('')}</div>
      <p class="note-langue">${esc(t('Troop parle toujours français.'))}</p>`;
  }
  function brancherPersonne() {
    const sortir = $('#r-sortir'); if (sortir) sortir.onclick = async () => { await api('connexion.php', { op: 'deconnexion' }).catch(() => {}); location.reload(); };
    $$('#reglages [data-choix-langue]').forEach(b => b.onclick = async () => {
      if (b.classList.contains('on')) return;
      try { await api('connexion.php', { op: 'langue', langue: b.dataset.choixLangue }); } catch (x) { if (x.message !== 'connexion') toast(x.message); return; }
      await I18n.choisir(b.dataset.choixLangue);
      location.hash = '#reglages'; location.reload();
    });
  }
  // Le nom d'une fonction (src/acces.php, TR_FONCTIONS : les mêmes noms français, traduits ici) ; inconnue : son identifiant.
  function nomFonction(id) {
    const n = {
      kpi_magasins: t('KPI de ses magasins'), commandes: t('Commandes'), graphiques: t('Graphiques'), web: t('Recherche web'),
      formation_lire: t('Formation (lecture)'), marketing_lire: t('Marketing (lecture)'), reseau_kpi: t('KPI de tout le réseau'),
      formation_ecrire: t('Formation (écriture)'), facebook: t('Posts Facebook et affiches'), sms: t('SMS'),
      memoire_lire: t('Mémoire du PDG (lecture)'), memoire_ecrire: t('Mémoire du PDG (écriture)'), code: t('Code et dépôts'),
      api_registre: t('Registre des API'), missions: t('Missions de fond'), audit: t('Analyse complète et audit'),
      caractere: t('Caractère de Troop'), former_postes: t('Former les postes'),
    }[id];
    return n || String(id).replace(/_/g, ' ');
  }
  // Les réglages d'un consultant ou d'un franchisé : qui il est, sa langue, ce qu'il peut demander.
  function reglagesPersonne(e) {
    const m = e.moi;
    $('#reglages').innerHTML = `<div class="hd"><h1 id="reg-titre">${esc(t('Réglages'))}</h1><button class="ferme" data-fermer aria-label="${esc(t('Fermer'))}">✕</button></div>
      ${lignePersonne(e)}${sectionLangue(e)}
      <h2 class="sec">${esc(t('Ce que tu peux me demander'))}</h2><div class="reg col"><small>${(m.fonctions || []).length ? esc(m.fonctions.map(f => (m.fonctions_noms || {})[f] || nomFonction(f)).join(', ')) : esc(t('Rien pour le moment : demande au siège.'))}</small></div>`;
    brancherPersonne();
  }
  async function reglages() {
    S.etat = null; await chargerEtat();
    const e = S.etat;
    if (e && e.moi && e.moi.profil && e.moi.profil !== 'pdg') return reglagesPersonne(e);
    if (!e) { $('#reglages').innerHTML = `<div class="hd"><h1 id="reg-titre">${esc(t('Réglages de Troop'))}</h1><button class="ferme" data-fermer aria-label="${esc(t('Fermer'))}">✕</button></div><p class="vide">${esc(t("Troop n'arrive pas à lire son état : %s.", $('#etat').title || t('serveur injoignable')))}</p><p class="vide">${esc(t('Recharge la page dans un instant ; si ça dure, envoie une capture de cet écran.'))}</p>`; return; }
    const r = e.reglages, auto = r['modele.auto'] === '1';
    const modeles = e.modeles.length ? e.modeles.slice(0, 4) : ['claude-fable-5-2', 'claude-opus-5-5'];
    const nom = (id) => id.replace(/^claude-/, '').replace(/-(\d+)-(\d+)$/, ' $1.$2').replace(/-(\d+)$/, ' $1').replace(/^./, c => c.toUpperCase());
    const voix = Voix.voixFr();
    $('#reglages').innerHTML = `
      <div class="hd"><h1 id="reg-titre">${esc(t('Réglages de Troop'))}</h1><button class="ferme" data-fermer aria-label="${esc(t('Fermer'))}">✕</button></div>
      <div class="reg"><div class="t"><b>${esc(t('Back office'))}</b><small>${esc(t('Qui a accès à quoi, personnes, budgets, postes, humeurs, danses'))}</small></div><a class="btn" href="admin/">${esc(t('Ouvrir'))}</a></div>
      ${e.moi && e.moi.session ? lignePersonne(e) + sectionLangue(e) : ''}
      <h2 class="sec">${esc(t('Moteur'))}</h2>
      <div class="reg"><div class="t"><b>${esc(t('Toujours le plus puissant'))}</b><small>${esc(t('Bascule seul sur le meilleur modèle (liste relue chaque jour)'))}</small></div><button class="bascule" role="switch" aria-checked="${auto}" id="r-auto" aria-label="${esc(t('Toujours le plus puissant'))}"></button></div>
      ${modeles.map((m, i) => `<div class="reg"><div class="t"><b>${esc(nom(m))}</b><small>${esc(m)}</small></div>${m === e.modele ? `<span class="ok-vert">${esc(t('Actif'))}</span>` : i < 2 ? `<small>${auto ? esc(t('Relais')) : `<button class="btn" data-modele="${esc(m)}">${esc(t('Choisir'))}</button>`}</small>` : auto ? '' : `<button class="btn" data-modele="${esc(m)}">${esc(t('Choisir'))}</button>`}</div>`).join('')}
      <div class="reg"><div class="t"><small><button class="retour" id="r-modeles" style="font-size:12.5px;text-decoration:underline">${esc(t('Relire la liste des modèles'))}</button></small></div></div>
      <h2 class="sec">${esc(t('Effort'))}</h2>
      <div class="reg"><div class="t"><b>${esc(t('Effort automatique'))}</b><small>${esc(t("Rapide pour un bonjour ou une question simple ; l'effort du travail dès qu'il y a chiffres, code, analyses, SMS…"))}</small></div><button class="bascule" role="switch" aria-checked="${e.effort_auto}" id="r-effort-auto" aria-label="${esc(t('Effort automatique'))}"></button></div>
      <div class="reg col"><b>${esc(t('Effort du travail'))}</b><div class="seg"><button aria-pressed="${e.effort !== 'xhigh'}" data-effort="high">${esc(t('Élevé (économe)'))}</button><button aria-pressed="${e.effort === 'xhigh'}" data-effort="xhigh">${esc(t('Extra (cher)'))}</button></div>
        <small style="color:var(--color-text-muted)">${esc(e.effort_auto ? t('Pour un simple échange : rapide.') : t('Le même effort pour tout, même pour un bonjour.'))}</small></div>
      <h2 class="sec">${esc(t('Voix'))}</h2>
      <div class="reg"><div class="t"><b>${esc(t('Robot de dessin animé'))}</b><small>${esc(t("Voix d'homme, accent %s, bips de robot", (e.parametres || {}).accent || 'standard'))}</small></div><button class="btn" id="r-ecouter">▶ ${esc(t('Écouter'))}</button></div>
      <div class="reg col"><b>${esc(t('Moteur de voix'))}</b><div class="seg"><button aria-pressed="${(r['voix.moteur'] || 'elevenlabs') === 'elevenlabs'}" data-moteur="elevenlabs">ElevenLabs</button><button aria-pressed="${r['voix.moteur'] === 'navigateur'}" data-moteur="navigateur">${esc(t('Navigateur'))}</button></div>
        <small style="display:block;margin-top:6px">${esc(e.voix_el.cle ? (e.voix_el.voix ? t('Voix ElevenLabs active.') : t('Aucune voix choisie : choisis-en une.')) : t("Pas de voix ElevenLabs pour l'instant. Votre contact Trooper peut la poser."))}</small>
        ${e.voix_el.cle ? `<div class="champ"><select id="r-el-voix" aria-label="${esc(t('Voix ElevenLabs'))}"><option value="">${esc(t('Chargement des voix…'))}</option></select></div>` : ''}</div>
      <div class="reg col"><b>${esc(t('Voix ElevenLabs'))}</b><div class="seg"><button aria-pressed="${(r['voix.elevenlabs_modele'] || 'eleven_flash_v2_5') === 'eleven_flash_v2_5'}" data-elmod="eleven_flash_v2_5">${esc(t('Rapide (Flash)'))}</button><button aria-pressed="${r['voix.elevenlabs_modele'] === 'eleven_multilingual_v2'}" data-elmod="eleven_multilingual_v2">${esc(t('Qualité'))}</button></div></div>
      <div class="reg col"><b>${esc(t('Dictée'))}</b><div class="seg"><button aria-pressed="${(r['ecoute.moteur'] || 'scribe') === 'scribe'}" data-ecoute="scribe">ElevenLabs Scribe</button><button aria-pressed="${r['ecoute.moteur'] === 'navigateur'}" data-ecoute="navigateur">${esc(t('Téléphone'))}</button></div>
        <small style="display:block;margin-top:6px">${esc(e.voix_el.cle ? (S.scribeEnPanne ? t('Scribe en panne pendant cette session : dictée du téléphone.') : t('Scribe transcrit après coup (pas de texte en direct), bien mieux sur les noms.')) : t('Scribe demande la clé ElevenLabs (permission Speech to Text).'))}</small>
        <details style="margin-top:6px"><summary><small>${esc(e.mots && Object.keys(e.mots.familles).length ? t('Mots à bien reconnaître : %s envoyés à Scribe', String(e.mots.gardes)) : t('Mots à bien reconnaître : ceux de la maison'))}</small></summary>
          <small style="display:block;margin-top:6px">${e.mots && Object.keys(e.mots.familles).length ? esc(t('Du cockpit, relus chaque jour :')) + ' ' + Object.entries(e.mots.familles).map(([f, n]) => esc(f) + ' ' + n).join(' · ') + (e.mots.le ? ' (' + esc(t('le %s', e.mots.le.slice(0, 16))) + ')' : '') : esc(t('Les noms du cockpit (magasins, franchisés, consultants, catégories, fournisseurs, produits) arrivent en tâche de fond.'))}${e.mots && e.mots.erreurs && e.mots.erreurs.length ? '<br>' + esc(t('Sources en panne :')) + ' ' + e.mots.erreurs.map(esc).join(' ; ') : ''}</small>
          <button class="btn" id="r-mots-relire" style="margin-top:6px">${esc(t('Relire le cockpit maintenant'))}</button>
          <small style="display:block;margin-top:8px">${esc(t('Tes mots en plus (prioritaires) :'))}</small><textarea id="r-mots" rows="3" style="width:100%;margin-top:6px" placeholder="${esc(t('un magasin, un prénom, une ville… (virgules ou une ligne par mot)'))}">${esc(r['ecoute.mots'] || '')}</textarea><button class="btn" id="r-mots-ok" style="margin-top:6px">${esc(t('Enregistrer'))}</button></details></div>
      <div class="reg col"><b>${esc(t('Effet robot'))} <span style="float:right">${esc(t('%d %%', Math.round(+(r['voix.robot'] ?? 0.25) * 100)))}</span></b><input class="curseur" type="range" min="0" max="1" step="0.05" value="${esc(r['voix.robot'] ?? 0.25)}" data-reg="voix.robot" aria-label="${esc(t('Effet robot'))}"></div>
      <div class="reg col"><b>${esc(t('Voix du téléphone (repli)'))}</b><div class="champ"><select id="r-voix" aria-label="${esc(t('Voix'))}"><option value="">${esc(t("Automatique (voix d'homme française)"))}</option>${voix.map(v => `<option ${v.name === r['voix.nom'] ? 'selected' : ''}>${esc(v.name)}</option>`).join('')}</select></div></div>
      <div class="reg col"><b>${esc(t('Tonalité robot'))} <span style="float:right">${esc(t('%d %%', Math.round(+r['voix.hauteur'] * 100)))}</span></b><input class="curseur" type="range" min="0.5" max="1.6" step="0.05" value="${esc(r['voix.hauteur'])}" data-reg="voix.hauteur" aria-label="${esc(t('Tonalité'))}"></div>
      <div class="reg col"><b>${esc(t('Vitesse'))} <span style="float:right">${esc(t('%d %%', Math.round(+r['voix.vitesse'] * 100)))}</span></b><input class="curseur" type="range" min="0.6" max="1.5" step="0.05" value="${esc(r['voix.vitesse'])}" data-reg="voix.vitesse" aria-label="${esc(t('Vitesse'))}"></div>
      <div class="reg col"><b>${esc(t('Bips'))} <span style="float:right">${esc(t('%d %%', Math.round(+r['voix.bips'] * 100)))}</span></b><input class="curseur" type="range" min="0" max="1" step="0.1" value="${esc(r['voix.bips'])}" data-reg="voix.bips" aria-label="${esc(t('Bips'))}"></div>
      <div class="reg"><div class="t"><b>${esc(t('Mains libres'))}</b><small>${esc(t("Après sa réponse, Troop t'écoute à nouveau"))}</small></div><button class="bascule" role="switch" aria-checked="${r.mains_libres === '1'}" id="r-mains" aria-label="${esc(t('Mains libres'))}"></button></div>
      <h2 class="sec">${esc(t('Clé API'))}</h2>
      <div class="reg"><div class="t"><b>Claude (Anthropic)</b><small>${esc(e.cle.connectee ? t('Fourni par Trooper.') : t('Votre contact Trooper peut la poser.'))}</small></div>${e.cle.connectee ? `<span class="ok-vert">${esc(t('Connectée'))}</span>` : `<span class="ok-vert" style="color:var(--alerte)">${esc(t('Absente'))}</span>`}</div>
      <h2 class="sec">${esc(t('Analyse complète et audit'))}</h2>
      <div class="reg col"><div class="t"><b>${esc(t('Analyse complète et audit'))}</b><small id="r-analyse-detail">${esc(t("L'activité de l'entreprise dans le cockpit (ventes, qualité, réseau, marketing, formation) et le code de tous les dépôts, puis une synthèse. Seulement quand tu le demandes, sous son propre plafond, en plus du plafond du jour."))}</small></div>
        <div class="champ"><input type="text" inputmode="decimal" id="r-analyse-plafond" value="${esc(r['budget.audit'] || '15')}" placeholder="${esc(t('plafond en euros'))}"><button class="btn" id="r-analyse-plafond-ok">${esc(t('Plafond'))}</button></div>
        <button class="btn fonce" id="r-analyse" style="margin-top:8px">${esc(t("Lancer l'analyse complète"))}</button></div>
      <div class="reg col"><div class="t"><b>${esc(t('Plafond du jour (€)'))}</b><small id="r-budget-detail">${esc(t('Calcul…'))}</small></div>
        <div class="champ"><input type="text" inputmode="decimal" id="r-budget" value="${esc(r['budget.jour'] || '3')}" placeholder="${esc(t('euros par jour (0 = sans limite)'))}"><button class="btn" id="r-budget-ok">${esc(t('Enregistrer'))}</button></div></div>
      <div class="reg"><div class="t"><b>SMSAPI (SMS)</b><small>${e.sms.cle ? esc(e.sms.fin) + ' · ' + esc(e.sms.source) + (e.sms.expediteur ? ' · ' + esc(t('expéditeur « %s »', e.sms.expediteur)) : '') : esc(t('Aucun jeton : colle-le ci-dessous (smsapi → Jetons API, permission « sms »)'))}</small></div>${e.sms.cle ? `<span class="ok-vert">${esc(t('Réglé'))}</span>` : `<span class="ok-vert" style="color:var(--alerte)">${esc(t('Absent'))}</span>`}</div>
      <details class="reg col" ${e.sms.cle ? '' : 'open'}><summary><small>${esc(e.sms.cle ? t("Changer le jeton SMSAPI ou l'expéditeur") : t('Coller le jeton SMSAPI'))}</small></summary><div class="champ"><input type="password" id="r-sms-cle" placeholder="${esc(t('jeton SMSAPI'))}" autocomplete="off"><button class="btn" id="r-sms-ok">${esc(t('Enregistrer'))}</button></div>
        <div class="champ"><input type="text" id="r-sms-exp" maxlength="11" placeholder="${esc(t('expéditeur (nom validé chez SMSAPI, 11 car.)'))}" value="${esc(e.sms.expediteur)}"><button class="btn" id="r-sms-exp-ok">${esc(t('Enregistrer'))}</button></div></details>
      <div class="reg"><div class="t"><b>${esc(t('ElevenLabs (voix)'))}</b><small>${esc(e.voix_el.cle ? t('Fourni par Trooper.') : t('Votre contact Trooper peut la poser.'))}</small></div>${e.voix_el.cle ? `<span class="ok-vert">${esc(t('Réglée'))}</span>` : `<span class="ok-vert" style="color:var(--alerte)">${esc(t('Absente'))}</span>`}</div>
      <h2 class="sec">${esc(t('Ce que Troop sait'))}</h2>
      <button class="reg" id="r-caractere" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>${esc(t('Caractère & algorithmes'))}</b><small>${esc(t("Curseurs et table d'affinage"))}</small></span><b>v1.${e.caractere} ›</b></button>
      <button class="reg" id="r-depots" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>${esc(t('Dépôts et API'))}</b><small>${esc(t('%d dépôts · %d API · %d jeton(s) GitHub', e.compteurs.depots, e.compteurs.api, e.jetons_github))}</small></span><b>›</b></button>
      <button class="reg" id="r-dossier" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>${esc(t('Dossier du repreneur'))}</b><small>${esc(t('Tout ce que Troop sait, en un document'))}</small></span><b>›</b></button>
      <h2 class="sec">${esc(t('Conversation'))}</h2>
      <div class="reg"><div class="t"><b>${esc(t('Recommencer à zéro'))}</b><small>${esc(t('Troop garde sa mémoire, la conversation repart de rien'))}</small></div><button class="btn" id="r-nouvelle">${esc(t('Nouvelle'))}</button></div>
      <div class="reg"><div class="t"><b>${esc(t('Sous-agents en même temps'))}</b></div><select id="r-max" class="btn">${[2, 3, 4, 6, 8, 10].map(n => `<option ${String(n) === r['sousagents.max'] ? 'selected' : ''}>${n}</option>`).join('')}</select></div>
      <div class="reg"><div class="t"><b>${esc(t('Notifications'))}</b><small>${esc(t('Quand une mission finit, téléphone verrouillé'))}</small></div><button class="btn" id="r-notif">${esc(t('Activer'))}</button></div>
      <h2 class="sec">${esc(t('Application'))}</h2>
      ${ligneInstaller()}`;
    const ecr = async (cle, val, msg) => { try { await api('reglages.php', { cle, val }); if (msg) toast(msg); await chargerEtat(); } catch (x) { toast(x.message); } };
    brancherPersonne();
    $('#r-auto').onclick = async () => { await ecr('modele.auto', auto ? '0' : '1'); reglages(); };
    $$('[data-modele]').forEach(b => b.onclick = async () => { await ecr('modele.choisi', b.dataset.modele, t('Modèle choisi')); reglages(); });
    $('#r-modeles').onclick = async () => { try { await api('reglages.php?op=modeles'); toast(t('Liste relue')); reglages(); } catch (x) { toast(x.message); } };
    $$('[data-effort]').forEach(b => b.onclick = async () => { await ecr('effort', b.dataset.effort, t('Effort du travail : %s', b.textContent)); reglages(); });
    $('#r-effort-auto').onclick = async () => { await ecr('effort.auto', e.effort_auto ? '0' : '1', e.effort_auto ? t('Extra pour tout') : t('Effort automatique')); reglages(); };
    $('#r-ecouter').onclick = () => { Voix.debloquer(); Voix.stop(); S.parle = true; humeur('salut'); Voix.dire('Hello ! Comment puis-je t\'aider ?', 'parle').then(() => { S.parle = false; }); };
    $('#r-voix').onchange = (ev) => ecr('voix.nom', ev.target.value, t('Voix changée'));
    $$('[data-elmod]').forEach(b => b.onclick = async () => { await ecr('voix.elevenlabs_modele', b.dataset.elmod, t('Voix ElevenLabs : %s', b.textContent)); reglages(); });
    $$('[data-ecoute]').forEach(b => b.onclick = async () => { S.scribeEnPanne = false; await ecr('ecoute.moteur', b.dataset.ecoute, t('Dictée : %s', b.textContent)); reglages(); });
    $('#r-mots-relire').onclick = async () => { await ecr('ecoute.relire', '1', t('Troop relit les noms du cockpit en tâche de fond')); };
    $('#r-mots-ok').onclick = async () => { await ecr('ecoute.mots', $('#r-mots').value.trim(), t('Mots enregistrés')); };
    $$('[data-moteur]').forEach(b => b.onclick = async () => { await ecr('voix.moteur', b.dataset.moteur, t('Moteur de voix : %s', b.textContent)); reglages(); });
    const elVoix = $('#r-el-voix');
    if (elVoix) api('voix.php?op=voix').then(j => {
      elVoix.innerHTML = `<option value="">${esc(t('Choisis la voix de Troop'))}</option>` + j.voix.map(v => `<option value="${esc(v.id)}" ${v.id === e.voix_el.voix ? 'selected' : ''}>${esc(v.nom)}${v.details ? ' · ' + esc(v.details) : ''}</option>`).join('');
      elVoix.onchange = async () => { await ecr('voix.elevenlabs_voix', elVoix.value, t('Voix de Troop choisie')); };
    }).catch(x => { elVoix.innerHTML = `<option>${esc(x.message)}</option>`; });
    $$('[data-reg]').forEach(i => i.onchange = () => ecr(i.dataset.reg, i.value));
    $('#r-mains').onclick = async () => { await ecr('mains_libres', r.mains_libres === '1' ? '0' : '1'); reglages(); };
    // Le plafond du jour (credit.php, c.jour). Le solde Anthropic est à la plateforme (lot 3) : la roue ne le montre plus.
    const credit = (frais) => api('credit.php' + (frais ? '?frais=1' : '')).then(c => {
      const bj = $('#r-budget-detail');
      if (bj && c.jour) bj.textContent = c.jour.budget > 0
        ? t("Aujourd'hui : ≈ %s sur %s. Dès %s : réponses courtes, sans mission ; à %s, Troop s'arrête jusqu'à minuit. Compté 1 € = 1 $, par prudence.", eur(c.jour.depense), eur(c.jour.budget), eur(c.jour.souple), eur(c.jour.arret))
        : t("Aujourd'hui : ≈ %s (sans limite)", eur(c.jour.depense));
    }).catch(x => { const bj = $('#r-budget-detail'); if (bj) bj.textContent = x.message; });
    credit(false);
    api('analyse.php').then(a => {
      const d = $('#r-analyse-detail'), m = a.derniere; if (!d || !m) return;
      d.textContent = t('Dernière : #%s, %s, %s sur %s.', m.id, m.statut === 'en_cours' ? t('en cours (%d %%)', m.progression) : STATUTS_ANALYSE()[m.statut] || m.statut, eur(m.depense), eur(m.plafond));
      if (m.statut === 'en_cours') { $('#r-analyse').disabled = true; $('#r-analyse').textContent = t('Analyse en cours…'); }
    }).catch(() => {});
    $('#r-analyse-plafond-ok').onclick = async () => { const v = $('#r-analyse-plafond').value.trim().replace(',', '.'); if (!v) return; await ecr('budget.audit', v, t("Plafond de l'analyse : %s", eur(v))); };
    $('#r-analyse').onclick = async () => {
      const p = $('#r-analyse-plafond').value.trim().replace(',', '.') || r['budget.audit'] || '15';
      if (!confirm(t("Lancer l'analyse complète et l'audit ?") + '\n\n' + t("L'activité dans le cockpit et le code de tous les dépôts. Jusqu'à %s, en plus de ton plafond du jour.", eur(p)))) return;
      try {
        if (p !== (r['budget.audit'] || '15')) await ecr('budget.audit', p);
        const j = await api('analyse.php', { op: 'lancer' });
        fermer(); toast(t('Analyse complète #%s lancée', j.mission_id)); vue('questions');
      } catch (x) { toast(x.message); }
    };
    $('#r-budget-ok').onclick = async () => { const v = $('#r-budget').value.trim().replace(',', '.'); if (!v) return; await ecr('budget.jour', v, t('Plafond du jour : %s', eur(v))); credit(true); };
    $('#r-sms-ok').onclick = async () => { const v = $('#r-sms-cle').value.trim(); if (!v) return; await ecr('sms.smsapi_cle', v, t('Jeton SMSAPI enregistré')); reglages(); };
    $('#r-sms-exp-ok').onclick = async () => { await ecr('sms.expediteur', $('#r-sms-exp').value.trim(), t('Expéditeur des SMS enregistré')); reglages(); };
    $('#r-caractere').onclick = pageCaractere;
    $('#r-depots').onclick = () => pageDepots();
    $('#r-dossier').onclick = pageDossier;
    $('#r-nouvelle').onclick = async () => { fermer(); toast(t('Nouvelle conversation')); repos(true); $('#bulle').textContent = ''; S.nouvelle = true; };
    $('#r-max').onchange = (ev) => ecr('sousagents.max', ev.target.value);
    const ri = $('#r-installer'); if (ri) ri.onclick = installerTroop;
    $('#r-notif').onclick = async () => { if (!('Notification' in window)) return toast(t('Pas de notifications ici')); const p = await Notification.requestPermission(); toast(p === 'granted' ? t('Notifications actives') : t('Refusées')); };
  }

  /* ---------------------------------------------------------------- Caractère */
  const CURSEURS = () => [['humour', t('Humour')], ['franchise', t('Franchise')], ['concision', t('Concision')], ['autonomie', t('Autonomie des sous-agents')]];
  async function pageCaractere() {
    let j; try { j = await api('caractere.php'); } catch (x) { return toast(x.message); }
    const p = Object.fromEntries(j.regles.filter(r => r.type === 'parametre').map(r => [r.cle, r.texte]));
    const regles = j.regles.filter(r => r.type !== 'parametre');
    page(`<div class="hd"><button class="retour" id="c-retour">‹ ${esc(t('Réglages'))}</button><button class="ferme" data-fermer aria-label="${esc(t('Fermer'))}">✕</button></div>
      <div style="display:flex;gap:12px;align-items:center"><div style="width:60px;flex:0 0 60px">${R().svg('sur-de-lui', { size: 60 })}</div><div><h1>${esc(t('Caractère'))}</h1><small style="color:var(--color-text-muted)">${esc(t('Chaque réglage crée une version · v1.%s', j.version))}</small></div></div>
      <div class="carte" style="margin-top:14px">${CURSEURS().map(([k, n]) => `<div class="reg col" style="padding:8px 0"><b>${esc(n)} <span style="float:right" id="v-${k}">${esc(p[k] ?? 50)}</span></b><input class="curseur" type="range" min="0" max="100" step="5" value="${esc(p[k] ?? 50)}" data-param="${k}" aria-label="${esc(n)}"></div>`).join('')}
        <div class="reg col" style="padding:8px 0;border:0"><b>${esc(t('Accent'))}</b><div class="seg"><button aria-pressed="${p.accent === 'street'}" data-accent="street">Street</button><button aria-pressed="${p.accent !== 'street'}" data-accent="standard">Standard</button></div></div></div>
      <h2 class="sec">${esc(t('Règles (caractère et algorithmes)'))}</h2>
      <div class="carte lst">${regles.map(r => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(r.libelle)}</b> <small style="display:inline">${esc(r.type === 'caractere' ? t('caractère') : t('algorithme'))} · v${r.version}${+r.actif ? '' : ' · ' + esc(t('retirée'))}</small></summary><textarea class="zone" data-texte="${r.id}">${esc(r.texte)}</textarea><div class="btns"><button class="btn fonce" data-sauver="${r.id}">${esc(t('Enregistrer (nouvelle version)'))}</button><button class="btn" data-actif="${r.id}">${esc(+r.actif ? t('Retirer') : t('Remettre'))}</button></div></details>`).join('')}</div>
      <details class="carte" style="margin-top:12px"><summary><b>+ ${esc(t('Ajouter une règle'))}</b></summary><div class="seg"><button aria-pressed="true" data-ntype="caractere">${esc(t('Caractère'))}</button><button aria-pressed="false" data-ntype="algorithme">${esc(t('Algorithme'))}</button></div><input class="recherche" id="n-lib" placeholder="${esc(t('Nom court (ex. Réunions)'))}" style="margin-top:8px;box-shadow:none"><textarea class="zone" id="n-txt" placeholder="${esc(t('La règle, comme tu la dirais à Troop'))}"></textarea><div class="btns"><button class="btn fonce" id="n-ok">${esc(t('Ajouter'))}</button></div></details>
      <h2 class="sec">${esc(t("Table d'affinage"))}</h2>
      <div class="carte" style="padding:6px 10px"><table class="tbl"><tr><th>${esc(t('Ver.'))}</th><th>${esc(t('Date'))}</th><th>${esc(t('Changement'))}</th><th></th></tr>${j.historique.map(h => `<tr><td class="v">1.${h.version_globale}</td><td>${quand(h.quand)}</td><td><b>${esc(h.libelle)}</b> ${h.type === 'parametre' ? '→ ' + esc(h.texte) : ''}<br><small style="color:var(--color-text-muted)">${esc(h.raison || (h.auteur === 'troop' ? t('changé par Troop') : ''))}</small></td><td>${h.version > 1 || h.type === 'parametre' ? `<button class="btn" style="padding:3px 9px;font-size:12px" data-revenir="${h.id}" title="${esc(t('Revenir à cette version'))}">↺</button>` : ''}</td></tr>`).join('')}</table></div>`);
    $('#c-retour').onclick = () => { reglages(); ouvrir('feuille-reglages'); $('#feuille-page').classList.remove('on'); };
    const ecrire = async (o, msg) => { try { await api('caractere.php', Object.assign({ op: 'ecrire' }, o)); humeur('daccord'); toast(msg || t('Nouvelle version')); pageCaractere(); chargerEtat(); } catch (x) { toast(x.message); } };
    $$('[data-param]').forEach(i => { i.oninput = () => { $('#v-' + i.dataset.param).textContent = i.value; }; i.onchange = () => ecrire({ type: 'parametre', cle: i.dataset.param, texte: i.value, raison: 'curseur ' + i.dataset.param }); });
    $$('[data-accent]').forEach(b => b.onclick = () => ecrire({ type: 'parametre', cle: 'accent', texte: b.dataset.accent, raison: 'accent ' + b.dataset.accent }));
    $$('[data-sauver]').forEach(b => b.onclick = () => { const r = regles.find(x => x.id == b.dataset.sauver); ecrire({ type: r.type, cle: r.cle, texte: $(`[data-texte="${r.id}"]`).value, raison: 'modifié par le PDG' }); });
    $$('[data-actif]').forEach(b => b.onclick = () => { const r = regles.find(x => x.id == b.dataset.actif); ecrire({ type: r.type, cle: r.cle, texte: r.texte, actif: !+r.actif, raison: +r.actif ? 'règle retirée' : 'règle remise' }); });
    let ntype = 'caractere';
    $$('[data-ntype]').forEach(b => b.onclick = () => { ntype = b.dataset.ntype; $$('[data-ntype]').forEach(x => x.setAttribute('aria-pressed', String(x === b))); });
    $('#n-ok').onclick = () => { const lib = $('#n-lib').value.trim(); ecrire({ type: ntype, cle: lib.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_'), libelle: lib, texte: $('#n-txt').value, raison: 'ajoutée par le PDG' }); };
    $$('[data-revenir]').forEach(b => b.onclick = async () => { try { await api('caractere.php', { op: 'revenir', id: +b.dataset.revenir }); toast(t('Version rétablie (nouvelle version)')); pageCaractere(); } catch (x) { toast(x.message); } });
  }

  /* ---------------------------------------------------------------- Dépôts et API */
  async function pageDepots(focus) {
    let j; try { j = await api('depots.php'); } catch (x) { return toast(x.message); }
    page(`<div class="hd"><button class="retour" data-fermer>‹ ${esc(t('Retour'))}</button><button class="ferme" data-fermer aria-label="${esc(t('Fermer'))}">✕</button></div>
      <h1>${esc(t('Dépôts et API'))}</h1>
      <h2 class="sec">GitHub</h2>
      <div class="carte"><div class="reg" style="border:0"><div class="t"><b>${esc(t('%d jeton(s)', j.jetons))}</b><small>${esc((j.comptes || []).length ? t('Un par compte (%s…).', j.comptes.join(', ')) : t('Un par compte GitHub.'))} ${esc(t('GitHub → Settings → Developer settings → Personal access tokens. Lecture des dépôts ; écriture seulement pour les pull requests que tu confirmes.'))}</small></div></div>
        <div class="champ"><input type="password" id="d-jeton" placeholder="${esc(t('ghp_… ou github_pat_…'))}" autocomplete="off"><button class="btn" id="d-jeton-ok">${esc(t('Ajouter'))}</button></div>
        <div class="btns"><button class="btn fonce" id="d-synchro">${esc(t('Synchroniser'))}</button><button class="btn fonce" id="d-audit">${esc(t('Analyse complète et audit'))}</button>${j.jetons ? `<button class="btn" id="d-vider">${esc(t('Oublier les jetons'))}</button>` : ''}</div></div>
      <h2 class="sec" id="sec-depots">${esc(t('Repos · %d', j.depots.length))}</h2>
      ${j.depots.length ? '<div class="carte lst">' + j.depots.map(d => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(d.nom_complet)}</b> <small style="display:inline">${esc(d.langage || '?')}${+d.prive ? ' · ' + esc(t('privé')) : ''} · ${esc(t('push %s', quand(d.pousse)))}${d.instantane ? ' · ' + esc(t('%d fichiers', d.fichiers)) : ' · ' + esc(t('pas copié'))}${d.audit_maj ? ' · ' + esc(t('audité')) : ''}</small></summary>${md(d.resume || d.description || '_' + t('Pas encore audité.') + '_')}</details>`).join('') + '</div>' : `<p class="vide">${esc(t('Aucun dépôt : ajoute un jeton GitHub puis Synchroniser.'))}</p>`}
      <h2 class="sec" id="sec-api">${esc(t('API · %d', j.api.length))}</h2>
      ${j.api.length ? '<div class="carte lst">' + j.api.map(a => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(a.nom)}</b> <small style="display:inline">${esc(a.source)}${a.cle_reglee ? ' · ' + esc(t('clé réglée')) : ''}${+a.lecture ? ' · ' + esc(t('lecture permise')) : ''}</small></summary>
        <small>${esc(a.role || t('Rôle à préciser'))}</small>${a.cle_ou ? `<small>${esc(t('Clé : %s', a.cle_ou))}</small>` : ''}${a.depots ? `<small>${esc(t('Appelée dans : %s', a.depots.split('\n').slice(0, 4).join(', ')))}</small>` : ''}
        <div class="champ"><input value="${esc(a.base_url)}" data-base="${a.id}" aria-label="${esc(t('Adresse de base'))}"></div>
        <div class="champ"><input type="password" placeholder="${esc(a.cle_reglee ? t('clé réglée : en coller une autre') : t('clé de lecture (facultatif)'))}" data-cle="${a.id}" autocomplete="off"></div>
        <div class="reg" style="border:0"><div class="t"><b>${esc(t('Troop peut lire (GET)'))}</b></div><button class="bascule" role="switch" aria-checked="${+a.lecture === 1}" data-lecture="${a.id}" aria-label="${esc(t('Lecture permise'))}"></button></div>
        <div class="btns"><button class="btn fonce" data-api-ok="${a.id}">${esc(t('Enregistrer'))}</button></div></details>`).join('') + '</div>' : `<p class="vide">${esc(t('Les API apparaissent à la synchronisation (détectées dans le code) ou quand Troop les note.'))}</p>`}`);
    if (focus === 'api') $('#sec-api').scrollIntoView();
    const lancer = async (op, msg, h) => { try { await api('depots.php', { op }); humeur(h); toast(msg); fermer(); vue('questions'); } catch (x) { toast(x.message); } };
    $('#d-synchro').onclick = () => lancer('synchro', t('Synchronisation lancée'), 'synchro');
    $('#d-audit').onclick = () => { if (confirm(t("Lancer l'analyse complète et l'audit ?") + '\n\n' + t("L'activité dans le cockpit et le code de tous les dépôts. Jusqu'à %s, en plus de ton plafond du jour.", eur((S.etat && S.etat.reglages['budget.audit']) || '15')))) lancer('audit', t('Analyse complète et audit lancés'), 'audit'); };
    $('#d-jeton-ok').onclick = async () => { try { await api('reglages.php', { cle: 'github.jeton', val: $('#d-jeton').value.trim() }); toast(t('Jeton ajouté')); pageDepots(); } catch (x) { toast(x.message); } };
    const v = $('#d-vider'); if (v) v.onclick = async () => { if (confirm(t('Oublier tous les jetons GitHub ?'))) { await api('reglages.php', { cle: 'github.vider', val: '' }); pageDepots(); } };
    $$('[data-lecture]').forEach(b => b.onclick = () => b.setAttribute('aria-checked', String(b.getAttribute('aria-checked') !== 'true')));
    $$('[data-api-ok]').forEach(b => b.onclick = async () => {
      const id = b.dataset.apiOk;
      try {
        await api('depots.php', { op: 'api', id: +id, base_url: $(`[data-base="${id}"]`).value.trim(), lecture: $(`[data-lecture="${id}"]`).getAttribute('aria-checked') === 'true' });
        const c = $(`[data-cle="${id}"]`).value.trim(); if (c) await api('reglages.php', { cle: `api.${id}.cle`, val: c });
        toast(t('API enregistrée')); pageDepots('api');
      } catch (x) { toast(x.message); }
    });
  }

  /* ---------------------------------------------------------------- Dossier du repreneur */
  async function pageDossier() {
    let j; try { j = await api('dossier.php'); } catch (x) { return toast(x.message); }
    const lst = (titre, l) => l.length ? `<h2>${esc(titre)}</h2>` + l.map(x => `<h3>${esc(x.titre)}</h3>${md(x.contenu)}`).join('') : '';
    page(`<div class="hd"><button class="retour" data-fermer>‹ ${esc(t('Retour'))}</button><span><button class="btn fonce" id="imprimer">PDF</button> <button class="ferme" data-fermer aria-label="${esc(t('Fermer'))}">✕</button></span></div>
      <h1>${esc(t('Dossier de passation : %s', j.entreprise || ''))}</h1><p style="color:var(--color-text-muted);font-size:13px">${esc(t('Établi par Troop le %s. Caractère v1.%s.', j.genere, j.caractere.version))} ${esc(j.derniere_redaction ? t('Dernière rédaction : %s, %s.', j.derniere_redaction.statut, j.derniere_redaction.maj) : t('Pas encore rédigé : bouton « Générer » dans Mémoire.'))}</p>
      ${j.chapitres.map(c => `<section><h2>${esc(c.titre)}</h2>${md(c.contenu)}</section>`).join('')}
      <div class="md">${lst(t('Décisions'), j.memoire.decision)}${lst(t('Savoir-faire et procédures'), j.memoire.savoir_faire)}${lst(t('Faits'), j.memoire.fait)}${lst(t('Personnes'), j.memoire.personne)}${lst(t('Risques'), j.memoire.risque)}${lst(t('Idées en cours'), j.memoire.idee)}
      ${j.depots.length ? `<h2>${esc(t('Les dépôts'))}</h2><table>` + j.depots.map(d => `<tr><td><b>${esc(d.nom_complet)}</b><br><small>${esc(d.langage || '')}</small></td><td>${esc(d.resume || d.description || '')}</td></tr>`).join('') + '</table>' : ''}
      ${j.api.length ? `<h2>${esc(t('Les API'))}</h2><table><tr><td><b>API</b></td><td><b>${esc(t('Rôle'))}</b></td><td><b>${esc(t('Où est la clé'))}</b></td></tr>` + j.api.map(a => `<tr><td>${esc(a.nom)}</td><td>${esc(a.role || '')}</td><td>${esc(a.cle_ou || '')}</td></tr>`).join('') + '</table>' : ''}
      <h2>${esc(t('Le caractère de Troop'))}</h2><ul>${j.caractere.regles.map(r => `<li><b>${esc(r.libelle)}</b> : ${esc(r.texte)}</li>`).join('')}</ul></div>`);
    $('#imprimer').onclick = () => window.print();
  }

  /* ---------------------------------------------------------------- PWA (28/11/2026) */
  // Le service worker : Troop s'installe sur l'écran d'accueil et s'ouvre même sans réseau (sw.js).
  let installer = null;
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});
  addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); installer = e; });
  addEventListener('appinstalled', () => { installer = null; toast(t("Troop est sur ton écran d'accueil")); });
  const installee = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const iphone = () => /iphone|ipad|ipod/i.test(navigator.userAgent);
  /** Une notification : par le service worker (Chrome Android n'accepte que celle-là), sinon par la page. */
  async function notifier(texte) {
    try {
      const reg = 'serviceWorker' in navigator ? await navigator.serviceWorker.getRegistration() : null;
      if (reg) return reg.showNotification('Troop', { body: texte, icon: 'troop-192.png', badge: 'troop-192.png', tag: 'troop' });
      new Notification('Troop', { body: texte, icon: 'troop-192.png' });
    } catch (e) { /* pas de notification : tant pis */ }
  }
  function ligneInstaller() {
    if (installee()) return `<div class="reg"><div class="t"><b>${esc(t('Troop est installé'))}</b><small>${esc(t("Il s'ouvre depuis son icône, en plein écran"))}</small></div><span class="ok-vert">${esc(t('Installé'))}</span></div>`;
    if (iphone()) return `<div class="reg col"><b>${esc(t('Installer Troop'))}</b><small>${esc(t("Dans Safari : bouton Partager (le carré avec la flèche) → « Sur l'écran d'accueil »."))}</small></div>`;
    return `<div class="reg"><div class="t"><b>${esc(t('Installer Troop'))}</b><small>${esc(t("Son icône sur l'écran d'accueil, en plein écran, même sans réseau"))}</small></div><button class="btn" id="r-installer">${esc(t('Installer'))}</button></div>`;
  }
  async function installerTroop() {
    if (installer) { installer.prompt(); const r = await installer.userChoice.catch(() => null); installer = null; if (r && r.outcome === 'accepted') toast(t("Troop s'installe…")); return; }
    toast(t("Menu du navigateur (⋮) → « Installer l'application » ou « Ajouter à l'écran d'accueil »"));
  }

  /* ---------------------------------------------------------------- La scène (C2) : le fil des échanges */
  // L'échange qui se termine passe dans le fil, pâli, sans son détail ni ses boutons ; deux échanges gardés au plus.
  function archiver() {
    const r = ($('#bulle').textContent || '').trim(), fil = $('#fil');
    if (!r || !fil) return;
    if (S.qCourante) fil.insertAdjacentHTML('beforeend', `<p class="b toi vieux">${esc(S.qCourante)}</p>`);
    fil.insertAdjacentHTML('beforeend', `<div class="b lui vieux"><span class="qui">${esc(($('#qui') || {}).textContent || 'Troop')}</span>${esc(r)}</div>`);
    while (fil.children.length > 4) fil.firstElementChild.remove();
  }
  // Le repos : plus de bulles, le robot au milieu (à l'ouverture, après « Nouvelle », une minute sans réponse).
  function auRepos() { return $('#vue-troop').classList.contains('repos'); }
  function repos(on) {
    if (on) { $('#fil').innerHTML = ''; S.qCourante = ''; $('#dit-pdg').hidden = true; poste(null); }
    $('#vue-troop').classList.toggle('repos', on);
  }
  // Le rôle qui répond (29/11/2026, Sam : « quand la question est pour un des rôles spécifiques, c'est le poste spécifique
  // qui revient ») : son portrait (pack M04 du design, 5 humeurs, de très content à pas content du tout) à la place du
  // robot, et son nom dans la bulle. La matrice des rôles est côté serveur (TR_ROLES, src/caractere.php).
  const ROLES = { 'assistant-direction': ['Assistant de direction', 'MET-21'], 'specialiste-marketing': ['Spécialiste marketing', 'MET-22'],
    'controle-qualite': ['Contrôle qualité', 'MET-23'], 'recruteur': ['Spécialiste R.H.', 'MET-24'], 'directeur-financier': ['Directeur financier', 'MET-25'],
    'community-manager': ['Community manager', 'MET-26'], 'specialiste-vente': ['Spécialiste vente et planogramme', 'MET-27'],
    'assistant-technique': ['Assistant technique', 'MET-28'], 'animateur-reseau': ['Animateur réseau', 'MET-29'], 'acheteur': ["Acheteur (centrale d'achat)", 'MET-30'],
    'responsable-production': ['Responsable production', 'MET-31'], 'formateur': ['Formateur', 'MET-32'] };
  const BILANS = ['', 'tres-content', 'content', 'neutre', 'pas-content', 'pas-content-du-tout'];
  let BILANS_NOMS = ['', 'très content', 'content', 'neutre', 'pas content', 'pas content du tout'];   // le back office peut les renommer
  // La danse (29/11/2026, Sam : « si on dépasse les 100 %, un Trooper dansant », puis « 5 s en plein écran, puis
  // revenir à Troop ») : un clip du design (10 danses × 6 moments, SVG animés) en fond plein écran, 5 s, puis il
  // s'efface et Troop revient ; un toucher l'arrête. Le clip entier à la largeur de l'écran, son ciel prolongé au-dessus
  // et son sol en dessous (un recadrage « cover » coupait le robot). Le pack suit l'heure (très tôt 5–7 h, tôt 7–11 h, midi 11–14 h,
  // après-midi 14–18 h, soir 18–22 h, nuit 22–5 h), la danse est tirée au hasard.
  const DANSES = ['01_twist', '02_moonwalk', '03_disco', '04_robot', '05_vague', '06_floss', '07_dab', '08_electro', '09_toupie', '10_slow'];
  const DANSE_MS = 5000;
  const DANSE_FONDS = { 'D01-tres-tot': ['#E6DCF7', '#D2C4F0'], 'D02-tot': ['#FFEBB0', '#FFD98A'], 'D03-midi': ['#BEEAF0', '#9ADBE4'],
    'D04-apres-midi': ['#C8F0DA', '#A3E3BF'], 'D05-soir': ['#FFD6E8', '#FFB6D3'], 'D06-nuit': ['#2A2F6B', '#20255A'] };   // ciel, sol de chaque pack
  // Le back office règle la durée, les danses permises et le texte (danse_cfg, src/personnalisation.php).
  function danser(pct, cfg) {
    cfg = cfg || S.danseCfg || {};
    const permises = (cfg.danses || []).filter(x => DANSES.includes(x));
    const h = new Date().getHours();
    const p = h >= 5 && h < 7 ? 'D01-tres-tot' : h >= 7 && h < 11 ? 'D02-tot' : h >= 11 && h < 14 ? 'D03-midi' : h >= 14 && h < 18 ? 'D04-apres-midi' : h >= 18 && h < 22 ? 'D05-soir' : 'D06-nuit';
    const liste = permises.length ? permises : DANSES, d = liste[Math.floor(Math.random() * liste.length)].split('_');
    let el = $('#danse');
    if (!el) {
      el = document.createElement('div'); el.id = 'danse'; el.setAttribute('role', 'img');
      el.innerHTML = '<i class="ciel"><b class="danse-pct"></b><span class="danse-obj"></span></i><img alt=""><i class="sol"></i>'; el.addEventListener('click', finDanse); document.body.appendChild(el);
    }
    // Le chiffre (Sam : « rajouter 100 % objectif ») : « 112 % » / « de l'objectif du jour » ; sans chiffre, « 100 % » / « objectif ».
    const n = Number.isFinite(+pct) && +pct > 0 ? Math.round(+pct) : null;
    // le texte du back office, sinon celui d'origine (src/personnalisation.php, TR_DANSE_DEFAUT), traduit
    const texte = cfg.texte && cfg.texte !== "de l'objectif du jour" ? cfg.texte : t("de l'objectif du jour");
    el.querySelector('.danse-pct').textContent = t('%d %%', n ?? 100);
    el.querySelector('.danse-obj').textContent = n ? texte : t('objectif');
    el.setAttribute('aria-label', t("Troop danse : %d %% de l'objectif du jour", n ?? 100));
    el.classList.toggle('nuit', p === 'D06-nuit');
    el.style.setProperty('--ciel', DANSE_FONDS[p][0]); el.style.setProperty('--sol', DANSE_FONDS[p][1]);
    el.querySelector('img').src = `danses/trooper_${p}_DNS-${d[0]}_${d[1]}.svg`;
    el.classList.remove('fin'); el.hidden = false;
    clearTimeout(S.danseFin); S.danseFin = setTimeout(finDanse, cfg.duree ? cfg.duree * 1000 : DANSE_MS);
  }
  function finDanse() {
    const el = $('#danse'); clearTimeout(S.danseFin);
    if (!el || el.hidden) return;
    el.classList.add('fin');
    setTimeout(() => { if (el.classList.contains('fin')) { el.hidden = true; el.querySelector('img').removeAttribute('src'); } }, 400);
  }
  function poste(role, bilan) {
    const r = ROLES[role], img = $('#poste'), qui = $('#qui');
    if (!img) return;
    if (!r) { img.hidden = true; img.removeAttribute('src'); $('#vue-troop').classList.remove('poste-on'); if (qui) qui.textContent = 'Troop'; return; }
    const n = Math.min(5, Math.max(1, +bilan || 3));
    const src = `metiers/trooper_M04-direction_${r[1]}_${role}_H${n}-${BILANS[n]}.svg`;
    if (img.getAttribute('src') !== src) img.src = src;
    img.alt = `Troop, ${r[0]}, ${BILANS_NOMS[n]}`;
    img.hidden = false; $('#vue-troop').classList.add('poste-on');
    if (qui) qui.textContent = 'Troop · ' + r[0];
  }
  function defiler() { requestAnimationFrame(() => { const e = document.scrollingElement || document.documentElement; e.scrollTop = e.scrollHeight; }); }

  /* ---------------------------------------------------------------- Départ */
  async function demarrer() {
    if (!R()) return setTimeout(demarrer, 50);
    const h = new Date().getHours();
    humeur(h >= 22 || h < 6 ? 'mode-nuit' : 'salut');
    await chargerEtat();
    const e = S.etat;
    if (e && !e.cle.connectee) { humeur('fache'); $('#bulle').textContent = t('Il me manque la clé Anthropic. Votre contact Trooper peut la poser.');
      // les agents et leur humeur du jour ne demandent pas Claude : ils se font défiler même sans clé
      api('accueil.php').then(j => { if (Array.isArray(j.agents)) { S.agents = j.agents; pointsAgents(); } }).catch(() => {}); }
    else {
      // L'ouverture (29/11/2026, le PDG : « il est l'assistant : Hello, on est à xxx % de l'objectif aujourd'hui. Comment
      // puis-je t'aider ? ») : la phrase sans chiffre tout de suite, puis avec le chiffre du jour dès que le cockpit répond.
      $('#bulle').textContent = 'Hello ! Comment puis-je t\'aider ?';
      api('accueil.php').then(j => { if (j.texte) S.accueilTexte = j.texte; if (j.texte && !S.occupe && !S.qCourante && !S.agentI) $('#bulle').textContent = j.texte;
        if (Array.isArray(j.agents)) { S.agents = j.agents; pointsAgents(); }
        // La danse ne dépend plus de la bulle (29/11/2026, Sam : « j'ai 100 % et il ne danse pas ») : à l'ouverture, toujours.
        if (j.danse) { danser(j.objectif && j.objectif.pct, j.danse_cfg); localStorage.setItem('troop.danse', new Date().toDateString()); }
        if (j.danse_cfg) S.danseCfg = j.danse_cfg;
        if (j.humeurs) BILANS_NOMS = ['', ...[1, 2, 3, 4, 5].map(n => j.humeurs[n] || BILANS_NOMS[n])]; }).catch(() => {});
    }
    if (e && !e.derniere && e.cle.connectee) humeur('bienvenue');
    // L'objectif atteint pendant que Troop est ouvert : il le voit (toutes les 5 minutes) et danse, une fois par jour.
    clearInterval(S.guetDanse);
    S.guetDanse = setInterval(() => {
      if (localStorage.getItem('troop.danse') === new Date().toDateString()) return;
      api('accueil.php').then(j => { if (j.danse_cfg) S.danseCfg = j.danse_cfg;
        if (j.danse) { danser(j.objectif && j.objectif.pct, j.danse_cfg); localStorage.setItem('troop.danse', new Date().toDateString()); } }).catch(() => {});
    }, 300000);
    try { surveillerMissions(await api('questions.php')); } catch (x) {}
    planifierQuestions(S.missionsActives);
    const v = new URLSearchParams(location.search).get('vue');   // raccourcis de l'icône (appui long)
    if (v === 'questions' || v === 'memoire') vue(v);
  }
  window.addEventListener('load', () => { theme(); demarrer(); });
  window.Troop = { envoyer, humeur, vue, danser, pose: prendrePose, agent: montrerAgent };
})();
