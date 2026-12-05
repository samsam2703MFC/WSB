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
  async function api(chemin, corps) {
    const o = corps === undefined ? { headers: { 'Accept': 'application/json' } }
      : { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) };
    const r = await fetch('api/' + chemin, o);
    const brut = await r.text();
    let j;
    try { j = JSON.parse(brut); } catch (e) {
      // Une réponse illisible n'est pas un succès, même en 200 : on le dit (avant, la page affichait « hors ligne »).
      throw new Error('réponse illisible de ' + chemin.split('?')[0] + ' (HTTP ' + r.status + (brut ? ', ' + brut.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140) : ', vide') + ')');
    }
    if (r.status === 401 && j.connexion) { connexion(); throw new Error('connexion'); }
    if (!r.ok) throw new Error(j.erreur || 'HTTP ' + r.status);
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
  function cxEntre(retour) {
    if (retour) { try { const u = new URL(retour, location.href); if (u.origin === location.origin) return location.assign(u.href); } catch (e) {} }
    $('#connexion').hidden = true; humeur('salut'); demarrer();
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
      <label>${esc(t('Code reçu au %s', telLisible(CX.tel)))}<input class="code" type="text" id="cx-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}"></label>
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

  /* ---------------------------------------------------------------- Robot */
  function humeurConnue(h) { return R() && R().byId[h] ? h : 'content'; }
  function ton(h) { const e = R().byId[humeurConnue(h)]; return R().TONES[e.tone] || R().TONES.calme; }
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
  function humeur(h) {
    S.humeur = humeurConnue(h);
    const t = ton(S.humeur);
    document.body.style.setProperty('--scene', t.bg);
    document.body.style.setProperty('--accent', t.accent);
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
    if (!a.humeur) return `<span class="jour vide"><svg viewBox="0 0 50 50"><circle cx="25" cy="25" r="20" fill="none" stroke="#ECE6DE" stroke-width="5"/><text x="25" y="29.5" text-anchor="middle" font-size="12" fill="#A0968A">—</text></svg><span><span class="hum">pas encore mesuré</span><small>aujourd'hui</small></span></span>`;
    const p = Math.max(0, Math.min(1, (+a.score || 0) / 150)), L = 2 * Math.PI * 20, col = COULEURS_H[a.humeur];
    return `<span class="jour h${a.humeur}"><svg viewBox="0 0 50 50"><circle cx="25" cy="25" r="20" fill="none" stroke="#F1ECE6" stroke-width="5"/>`
      + `<circle cx="25" cy="25" r="20" fill="none" stroke="${col}" stroke-width="5" stroke-linecap="round" stroke-dasharray="${(p * L).toFixed(1)} ${L.toFixed(1)}" transform="rotate(-90 25 25)"/>`
      + `<text x="25" y="28.5" text-anchor="middle" font-size="11.5" font-weight="700" fill="#3b3732">${Math.round(+a.score)}%</text></svg>`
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
    $('#bulle').innerHTML = `<span class="agent-carte"><b>${esc(a.nom)}</b>${vignette(a)}${a.phrase ? `<span class="phrase">${esc(a.phrase)}</span>` : ''}${a.humeur ? `<span class="quand">son humeur du jour · mesurée à ${esc(a.le)}</span>` : ''}</span>`;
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
  const quand = (d) => { if (!d) return ''; const t = new Date(d.replace(' ', 'T')), n = new Date(); const j = t.toDateString() === n.toDateString(); return j ? t.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) : t.toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }); };
  const duree = (s) => { if (s == null) return ''; s = Math.max(0, +s); return s < 60 ? Math.round(s) + ' s' : s < 3600 ? Math.round(s / 60) + ' min' : Math.round(s / 3600) + ' h'; };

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
      S.etat = lu;
      const e = S.etat, c = e.compteurs;
      // Le bouton en haut porte le nom de la personne et ouvre les réglages (Task 4) ; l'état de Troop dans sa bulle
      // d'aide, ou à sa place quand il manque quelque chose (la clé, le serveur).
      $('#etat span').textContent = e.cle.connectee ? (e.moi && e.moi.nom) || `${c.depots} repos · ${c.api} API` : 'clé Anthropic manquante';
      $('#etat').title = e.cle.connectee ? `${c.depots} repos · ${c.api} API` : '';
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
        bandeau.textContent = 'Accès support, lecture seule'; document.body.prepend(bandeau);
      }
      if (bandeau) bandeau.hidden = !moi.support;
      document.body.classList.toggle('en-support', !!moi.support);
    } catch (x) {
      if (x.message === 'connexion') return;
      $('#etat span').textContent = navigator.onLine === false ? 'hors ligne' : 'serveur en panne'; $('#etat').classList.add('ko'); humeur('hors-ligne');
      $('#etat').title = x.message;
      if (!S.panneDite) { S.panneDite = true; toast('État de Troop illisible : ' + x.message); }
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
    if (photo && !texte) texte = 'Est-ce bien poussé ? Est-ce bien cuit ?';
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
    statut('Je réfléchis…'); humeur('reflechit');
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
      if (!r.ok || !r.body) throw new Error('HTTP ' + r.status);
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
          else if (ev === 'modele') { if (d.relais) toast('Relais : ' + d.modele); }
          else if (ev === 'fin') fin = d;
          else if (ev === 'question') qid = d.id;
          else if (ev === 'role') poste(d.role, d.bilan);
          else if (ev === 'danse') danser(d.pct, d.cfg);
          else if (ev === 'equipe') { S.equipe = d.roles; $('#sous-bulle').innerHTML = carteEquipe(d.roles); }
          else if (ev === 'erreur') throw Object.assign(new Error(d.message), { code: d.code, serveur: true });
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
      if (!fin) throw new Error('la réponse s\'est coupée');
      if (!brut.trim() && fin.parole) brut = fin.parole;
      $('#bulle').textContent = fin.parole || parole();
      humeur(fin.humeur);
      poste(fin.role, fin.bilan);
      direLaSuite(true);
      S.derniere = fin;
      afficherSuite(fin);
      defiler();
      if (!Voix.parle()) apresParole();
    } catch (x) {
      clearTimeout(longue);
      humeur(/clé|401/.test(x.message) ? 'fache' : /429|quota|rate/i.test(x.message) ? 'etourdi' : 'erreur');
      $('#bulle').textContent = /clé/.test(x.message) && !/refusée/.test(x.message) ? 'Il me manque la clé Anthropic. Votre contact Trooper peut la poser.' : (x.serveur ? x.message : 'Ça a coincé : ' + x.message);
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
    statut('La connexion a sauté, je finis quand même…');
    for (let i = 0; i < 600; i++) {
      await new Promise(r => setTimeout(r, 3000));
      let q;
      try { q = (await api('questions.php?id=' + id)).question; } catch (e) { if (e.message === 'connexion') throw e; continue; }
      if (!q || q.statut === 'en_cours') continue;
      if (q.statut === 'erreur') throw Object.assign(new Error(q.parole || 'erreur'), { serveur: true });
      return { parole: q.parole || '', detail: q.detail || '', humeur: q.humeur, choix: q.choix || [], question: q };
    }
    throw new Error('toujours pas de réponse : regarde l\'onglet Questions');
  }

  function afficherSuite(f) {
    const q = f.question || {}, p = [];
    if (q.mission_id) p.push(`<button class="puce fonce" data-aller="questions">Sous-agents lancés →</button>`);
    (f.choix || []).forEach(c => p.push(`<button class="puce" data-dire="${esc(c)}">${esc(c)}</button>`));
    (q.sources || []).slice(0, 4).forEach(s => p.push(`<span class="puce src">${esc(s)}</span>`));
    $('#puces').innerHTML = p.join('');
    let h = '';
    (q.actions || []).filter(a => a.statut === 'attente').forEach(a => { h += carteAction(a); });
    h += graphiques(q) + affiches(q);
    if (f.detail) h += `<details class="carte detail" open><summary>Le détail</summary>${md(f.detail)}</details>`;
    if (f.equipe) h = carteEquipe(f.equipe) + h;
    $('#sous-bulle').innerHTML = h;
    if (window.TroopGraphique) TroopGraphique.brancher($('#sous-bulle'), q.actions);
  }
  // Le post Facebook tel que la Page le montrera (29/11/2026, Sam : « montre-moi ce que ça donne ») : en-tête de la
  // Page, texte, photo, barre J'aime · Commenter · Partager ; puis Publier / Refuser tant qu'il attend.
  // L'équipe de Troop (29/11/2026, « si je lui demande de présenter tous ces postes ») : la matrice, poste par poste.
  function carteEquipe(roles) {
    return `<div class="carte detail equipe"><b>L'équipe de Troop</b>` + (roles || []).map(r => `<div class="eq-ligne"><img src="${esc(r.portrait)}" alt="" loading="lazy">
      <div><b>${esc(r.nom)}</b><small><span>Prend :</span> ${esc(r.prend)}</small><small><span>Rend compte de :</span> ${esc(r.compte)}</small></div></div>`).join('') + '</div>';
  }
  function carteFacebook(a) {
    // le nom de la marque : celui du client (etat.php), plus celui du code (lot 2, tâche 7)
    const marque = (S.etat && S.etat.client && S.etat.client.nom) || '';
    const ap = a.apercu || {}, pages = ap.pages || [], p = pages[0] || { nom: marque || 'La marque', message: '' }, img = (ap.images || [])[0];
    const nomCourt = n => marque && n.toLowerCase().startsWith(marque.toLowerCase()) ? n.slice(marque.length).trim() : n;
    const autres = pages.slice(1).map(x => esc(x.nom)).join(', ');
    const etat = a.statut === 'attente' ? '' : `<p style="margin:8px 0 0"><b>${a.statut === 'fait' ? '✓ ' : ''}${esc(a.resultat || a.statut)}</b></p>`;
    const prog = ap.programme;   // programmé (03/12/2026) : « Programmer le lundi 30/11 à 19:00 »
    return `<div class="carte detail" data-action="${a.id}"><b>Post Facebook${a.statut === 'attente' ? (prog ? ' à programmer' : ' à publier') : ''}</b>
      <div class="fb"><div class="fb-tete"><span class="fb-av">${esc(nomCourt(p.nom || 'A').charAt(0) || 'A')}</span><span><b>${esc(p.nom)}</b><small>${prog ? esc(prog.texte.replace(/^le /, '')) : 'Maintenant'} · 🌐</small></span></div>
      <p class="fb-txt">${esc(p.message)}</p>${img ? `<img class="fb-img" src="${esc(img)}" alt="" loading="lazy">` : ''}
      <div class="fb-barre"><span>👍 J'aime</span><span>💬 Commenter</span><span>↗ Partager</span></div></div>
      ${autres ? `<small>Aussi sur : ${autres}</small>` : ''}${etat}`
      + (a.statut === 'attente' ? `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">${prog ? 'Programmer ' + esc(prog.texte) : 'Publier sur Facebook'}</button><button class="btn" data-op="refuser" data-id="${a.id}">Refuser</button></div>` : '') + '</div>';
  }
  // Les affiches A4 de la réponse (outil preparer_affiche, 03/12/2026) : l'aperçu, et le PDF à télécharger.
  function affiches(q) {
    return (q.actions || []).filter(a => a.genre === 'affiche').map(a => `<div class="carte detail affiche"><b>${esc((a.affiche && a.affiche.titre) || a.titre)}</b>
      <a href="api/affiche.php?id=${a.id}&f=pdf" target="_blank" rel="noopener"><img src="api/affiche.php?id=${a.id}&f=png" alt="Aperçu de l'affiche" loading="lazy"></a>
      <div class="btns"><a class="btn fonce" href="api/affiche.php?id=${a.id}&f=pdf&telecharger=1">Télécharger le PDF (A4)</a></div></div>`).join('');
  }
  // Les graphiques de la réponse (outil graphique, graphique.js).
  function graphiques(q) { return window.TroopGraphique ? (q.actions || []).filter(a => a.genre === 'graphique').map(a => TroopGraphique.carte(a)).join('') : ''; }
  function carteAction(a) {
    if (a.genre === 'sms') return `<div class="carte detail" data-action="${a.id}"><b>SMS à confirmer</b><p style="margin:6px 0">${esc(a.titre)}</p><p style="margin:6px 0;white-space:pre-wrap;background:var(--color-surface-muted, #f4efe7);padding:10px;border-radius:10px">${esc(a.message)}</p><small>${esc(a.numero)} · ${a.message.length} caractères</small>`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">Confirmer et envoyer</button><button class="btn" data-op="refuser" data-id="${a.id}">Refuser</button></div></div>`;
    if (a.genre === 'facebook') return carteFacebook(a);
    if (a.genre === 'audit') return `<div class="carte detail" data-action="${a.id}"><b>Analyse complète et audit à confirmer</b><p style="margin:6px 0">${esc(a.titre)}</p><small>L'activité dans le cockpit et le code de tous les dépôts, puis une synthèse ; en plus de ton plafond du jour.</small>`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">Lancer</button><button class="btn" data-op="refuser" data-id="${a.id}">Refuser</button></div></div>`;
    if (a.genre === 'formation') return `<div class="carte detail" data-action="${a.id}"><b>Suppression dans la Formation à confirmer</b><p style="margin:6px 0">${esc(a.titre)}</p><small><code>${esc(a.requete)}</code></small>`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">Confirmer</button><button class="btn" data-op="refuser" data-id="${a.id}">Refuser</button></div></div>`;
    return `<div class="carte detail" data-action="${a.id}"><b>Pull request à confirmer</b><p style="margin:6px 0">${esc(a.titre)} — <code>${esc(a.depot)}</code></p>`
      + `<small>${a.fichiers.map(f => esc(f.chemin) + ' (' + f.lignes + ' lignes)').join('<br>')}</small>${a.description ? md(a.description) : ''}`
      + `<div class="btns"><button class="btn fonce" data-op="confirmer" data-id="${a.id}">Confirmer et envoyer</button><button class="btn" data-op="refuser" data-id="${a.id}">Refuser</button></div></div>`;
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
        toast(b.dataset.op === 'confirmer' ? 'Envoyé. Troop te dira le résultat.' : b.dataset.op === 'refuser' ? 'Refusé.' : 'Arrêté.');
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
    $('#micro-txt').textContent = etat === 'ecoute' ? 'Je t\'écoute… relâche pour envoyer' : etat === 'stop' ? 'Touche pour couper Troop' : 'Maintiens pour parler à Troop';
  }
  function ecouterDebut(mainsLibres) {
    if (S.ecoute) return;
    if (!Voix.peutEcouter) { $('#saisie').classList.add('on'); $('#saisie-txt').focus(); toast('Ce navigateur n\'écoute pas : écris à Troop.'); return; }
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
        if (scribe && e !== 'not-allowed') { S.scribeEnPanne = true; Voix.regler({ ecoute: 'navigateur' }); toast('Scribe ne répond pas (' + e + ') : je repasse sur la dictée du téléphone. Redis-le.'); $('#dit-pdg').hidden = true; return; }
        toast(e === 'not-allowed' ? 'Le micro est refusé : autorise-le pour cette page.' : 'Micro : ' + e);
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
      try { S.photo = await photoReduite(f); } catch (x) { toast('Cette photo ne se lit pas : essaie en JPEG.'); return; }
      $('#saisie-photo img').src = S.photo; $('#saisie-photo').hidden = false;
      const s = $('#saisie'); s.classList.add('on');
      if (!$('#saisie-txt').value.trim()) $('#saisie-txt').value = 'Est-ce bien poussé ? Est-ce bien cuit ?';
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
    if (attente.length) h += `<h2 class="sec">À confirmer · ${attente.length}</h2><div class="liste">${attente.map(carteAction).join('')}</div>`;
    h += `<h2 class="sec">En cours · ${enCours.length}</h2>`;
    h += enCours.length ? '<div class="liste">' + enCours.map((m, i) => carteMission(m, i === 0)).join('') + '</div>' : '<p class="vide">Aucun sous-agent ne travaille. Demande un audit à Troop.</p>';
    const finies = j.questions.filter(q => !['en_cours', 'mission'].includes(q.statut));
    h += `<h2 class="sec">Terminées</h2>`;
    h += finies.length ? '<div class="carte lst">' + finies.map(q => `<button class="ligne" data-q="${q.id}"><span class="mini-r" aria-hidden="true">${q.portrait ? `<img src="${esc(q.portrait)}" alt="" style="width:34px;height:auto">` : R() ? R().svg(humeurConnue(q.humeur), { size: 34 }) : ''}</span><span class="t"><b>${q.genre === 'rapport' ? '📋 ' : ''}${esc(q.texte)}</b><small>${esc((q.parole || '').slice(0, 120))}</small></span><small>${quand(q.cree)}</small></button>`).join('') + '</div>' : '<p class="vide">Pas encore de question. Parle à Troop.</p>';
    $('#questions').innerHTML = h;
    planifierQuestions(enCours.length > 0);
  }
  function carteMission(m, ouverte) {
    const sub = m.enfants.find(e => e.statut === 'en_cours') || m.enfants[0] || {};
    return `<div class="carte mission"><div class="tete"><span>${esc(m.titre)}</span><span class="pc">${m.progression} %</span></div>`
      + `<div class="barre"><u style="width:${m.progression}%"></u></div>`
      + `<small>${m.enfants.length} sous-agent${m.enfants.length > 1 ? 's' : ''}${sub.titre ? ' · ' + esc(sub.titre) : ''} · ${duree(m.depuis)}</small>`
      + (ouverte ? `<ul class="etapes">${m.enfants.map(e => `<li class="${e.statut}">${esc(e.titre)}${e.statut === 'en_cours' ? ` — ${e.progression} %${e.etape ? ', ' + esc(e.etape) : ''}` : e.statut === 'erreur' ? ' — ' + esc(e.erreur || 'échec') : ''}</li>`).join('')}</ul>` : '')
      + `<div class="btns"><button class="btn" data-op="arreter" data-id="${m.id}">Arrêter</button></div></div>`;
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
      const phrase = (q.texte || '').replace(/^🔔\s*/, '') + (q.parole ? ' — ' + q.parole : '');
      if ('Notification' in window && Notification.permission === 'granted' && document.hidden) notifier(phrase); else toast('🔔 ' + phrase);
    });
    S.alertesVues = new Set(alertes.map(q => q.id));
    const finies = new Set(j.missions.filter(m => m.statut !== 'en_cours').map(m => m.id));
    S.missionsActives = j.missions.some(m => m.statut === 'en_cours');
    if (S.finies) {
      j.missions.filter(m => finies.has(m.id) && !S.finies.has(m.id)).forEach(m => {
        const q = j.questions.find(x => x.id === m.question_id);
        const phrase = (q && q.parole) || (m.statut === 'fini' ? `Mission accomplie : ${m.titre}.` : `La mission ${m.titre} a échoué.`);
        if ('Notification' in window && Notification.permission === 'granted' && document.hidden) notifier(phrase);
        if (!S.occupe && !S.parle && S.vue === 'troop') {
          humeur(m.statut === 'fini' ? 'mission-ok' : 'decu');
          $('#dit-pdg').hidden = true; $('#bulle').textContent = phrase;
          if (q) afficherSuite({ question: q, detail: q.detail, choix: q.choix });
          S.parle = true; Voix.dire(phrase, 'parle').then(() => { S.parle = false; S.vis = null; dessiner(); });
        } else toast('Mission finie : ' + m.titre);
      });
    }
    S.finies = finies;
  }
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-q]'); if (!b) return;
    api('questions.php').then(j => { const q = j.questions.find(x => x.id === +b.dataset.q); if (q) pageQuestion(q); });
  });
  function pageQuestion(q) {
    page(`<div class="hd"><button class="retour" data-fermer>‹ Retour</button><button class="ferme" data-fermer aria-label="Fermer">✕</button></div>
      <div style="display:flex;gap:12px;align-items:center"><div style="width:64px;flex:0 0 64px">${q.portrait ? `<img src="${esc(q.portrait)}" alt="" style="width:64px;height:auto">` : R().svg(humeurConnue(q.humeur), { size: 64 })}</div><div><small style="color:var(--color-text-muted)">${quand(q.cree)}${q.role_nom ? ' · ' + esc(q.role_nom) + (q.bilan ? ' · ' + esc(BILANS_NOMS[q.bilan] || '') : '') : ''} · ${esc(q.modele || '')}</small><h1 style="font-size:21px">${esc(q.texte)}</h1></div></div>
      <p style="font:500 16px/1.5 var(--font-ui)">${esc(q.parole || '')}</p>
      <div class="btns"><button class="btn" data-redire="${q.id}">▶ Réécouter</button></div>
      ${(q.actions || []).filter(a => a.statut === 'attente').map(carteAction).join('')}
      ${graphiques(q)}${affiches(q)}
      ${q.detail ? md(q.detail) : ''}
      ${(q.sources || []).length ? '<h2 class="sec">Sources</h2><div class="puces" style="justify-content:flex-start">' + q.sources.map(s => `<span class="puce src">${esc(s)}</span>`).join('') + '</div>' : ''}`);
    $('[data-redire]').onclick = () => { Voix.stop(); Voix.dire(q.parole || '', 'parle'); };
    if (window.TroopGraphique) TroopGraphique.brancher(document.body, q.actions);
  }

  /* ---------------------------------------------------------------- Mémoire */
  const CATS = [['idee', 'Idées'], ['decision', 'Décisions'], ['savoir_faire', 'Ton savoir-faire'], ['procedure', 'Procédures'], ['fait', 'Faits'],
    ['personne', 'Personnes'], ['risque', 'Risques'], ['classes', 'Classes'], ['depots', 'Repos'], ['api', 'API']];
  async function chargerMemoire() {
    const q = $('#mem-q').value.trim();
    let j;
    try { j = await api('memoire.php?' + new URLSearchParams({ q, genre: S.memGenre })); } catch (x) { $('#memoire').innerHTML = `<p class="vide">${esc(x.message)}</p>`; return; }
    const c = j.compteurs;
    let h = '';
    if (S.memGenre) {
      const nom = (CATS.find(x => x[0] === S.memGenre) || [0, ''])[1];
      h += `<div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px"><button class="retour" id="mem-retour">‹ Toute la mémoire</button><b>${esc(nom)}</b></div>`;
      if (S.memGenre === 'classes') h += j.items.length ? '<div class="carte lst" style="margin-top:10px">' + j.items.map(x => `<div class="ligne"><span class="t"><b>${esc(x.nom)} <small style="display:inline">${esc(x.genre)}</small></b><small>${esc(x.depot)}/${esc(x.fichier)}${x.ligne ? ':' + x.ligne : ''}</small>${x.resume ? `<small>${esc(x.resume)}</small>` : ''}</span></div>`).join('') + '</div>' : '<p class="vide">Aucune classe : synchronise les dépôts (Réglages de Troop → Dépôts et API).</p>';
      else if (S.memGenre === 'depots' || S.memGenre === 'api') { pageDepots(S.memGenre); S.memGenre = ''; return chargerMemoire(); }
      else h += (j.items.length ? '<div class="carte lst" style="margin-top:10px">' + j.items.map(x => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(x.titre)}</b> <small style="display:inline">${quand(x.cree)} · ${esc(x.source)}</small></summary>${md(x.contenu)}<div class="btns"><button class="btn" data-archiver="${x.id}">Archiver</button></div></details>`).join('') + '</div>' : '<p class="vide">Rien ici. Dicte-le à Troop : « Troop, note que… »</p>')
        + `<div class="carte" style="margin-top:14px"><b>Ajouter à la main</b><input class="recherche" id="mem-titre" placeholder="Titre" style="margin-top:8px;box-shadow:none"><textarea class="zone" id="mem-contenu" placeholder="Le détail, compréhensible par un inconnu"></textarea><div class="btns"><button class="btn fonce" id="mem-ajout">Ajouter</button></div></div>`;
    } else {
      h += '<div class="carte lst" style="margin-top:14px">' + CATS.map(([g, n]) => `<button class="ligne" data-cat="${g}"><span class="t"><b>${n}</b></span><span class="n">${c[g] || 0} ›</span></button>`).join('') + '</div>';
      if (q && j.items.length) h += '<h2 class="sec">Trouvé</h2><div class="carte lst">' + j.items.slice(0, 30).map(x => `<div class="ligne"><span class="t"><b>${esc(x.titre)}</b><small>${esc(x.genre)} · ${esc((x.contenu || '').slice(0, 140))}</small></span></div>`).join('') + '</div>';
      else if (!q) {
        const rec = await api('memoire.php').then(x => x.items.slice(0, 5)).catch(() => []);
        if (rec.length) h += '<h2 class="sec">Enregistré récemment</h2><div class="carte lst">' + rec.map(x => `<div class="ligne"><span class="t"><b>${esc(CATS.find(c => c[0] === x.genre)?.[1] || x.genre)} · ${esc(x.titre)}</b><small>${x.source === 'voix' ? 'Dicté' : x.source === 'audit' ? 'Audit' : 'Ajouté'} ${quand(x.cree)}</small></span></div>`).join('') + '</div>';
      }
      h += `<div style="margin-top:18px"><button class="btn fonce grand" id="dossier-gen">Générer le dossier de passation</button><p style="text-align:center;font-size:12.5px;color:var(--color-text-muted);margin:8px 0 0">Pour le futur repreneur · PDF + accès Troop · <button class="retour" id="dossier-voir" style="font-size:12.5px;text-decoration:underline">voir le dossier</button></p></div>`;
    }
    $('#memoire').innerHTML = h;
    const r = $('#mem-retour'); if (r) r.onclick = () => { S.memGenre = ''; chargerMemoire(); };
    $$('[data-cat]').forEach(b => b.onclick = () => { S.memGenre = b.dataset.cat; chargerMemoire(); });
    $$('[data-archiver]').forEach(b => b.onclick = async () => { await api('memoire.php', { op: 'archiver', id: +b.dataset.archiver }); chargerMemoire(); });
    const a = $('#mem-ajout'); if (a) a.onclick = async () => { try { await api('memoire.php', { op: 'ajouter', genre: S.memGenre, titre: $('#mem-titre').value, contenu: $('#mem-contenu').value }); humeur('memorise'); toast('C\'est noté.'); chargerMemoire(); } catch (x) { toast(x.message); } };
    const g = $('#dossier-gen'); if (g) g.onclick = async () => { g.disabled = true; try { await api('depots.php', { op: 'dossier' }); humeur('passation'); toast('Troop rédige le dossier : suis-le dans Questions.'); vue('questions'); } catch (x) { toast(x.message); g.disabled = false; } };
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
    return `<div class="reg"><div class="t"><b>${esc(m.nom)}</b><small>${esc(quoi)}</small></div><button class="btn" id="r-sortir">Se déconnecter</button></div>`;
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
  // Les réglages d'un consultant ou d'un franchisé : qui il est, sa langue, ce qu'il peut demander.
  function reglagesPersonne(e) {
    const m = e.moi;
    $('#reglages').innerHTML = `<div class="hd"><h1 id="reg-titre">Réglages</h1><button class="ferme" data-fermer aria-label="Fermer">✕</button></div>
      ${lignePersonne(e)}${sectionLangue(e)}
      <h2 class="sec">Ce que tu peux me demander</h2><div class="reg col"><small>${(m.fonctions || []).length ? esc(m.fonctions.join(', ').replace(/_/g, ' ')) : 'Rien pour le moment : demande au siège.'}</small></div>`;
    brancherPersonne();
  }
  async function reglages() {
    S.etat = null; await chargerEtat();
    const e = S.etat;
    if (e && e.moi && e.moi.profil && e.moi.profil !== 'pdg') return reglagesPersonne(e);
    if (!e) { $('#reglages').innerHTML = `<div class="hd"><h1 id="reg-titre">Réglages de Troop</h1><button class="ferme" data-fermer aria-label="Fermer">✕</button></div><p class="vide">Troop n'arrive pas à lire son état : ${esc($('#etat').title || 'serveur injoignable')}.</p><p class="vide">Recharge la page dans un instant ; si ça dure, envoie une capture de cet écran.</p>`; return; }
    const r = e.reglages, auto = r['modele.auto'] === '1';
    const modeles = e.modeles.length ? e.modeles.slice(0, 4) : ['claude-fable-5-2', 'claude-opus-5-5'];
    const nom = (id) => id.replace(/^claude-/, '').replace(/-(\d+)-(\d+)$/, ' $1.$2').replace(/-(\d+)$/, ' $1').replace(/^./, c => c.toUpperCase());
    const voix = Voix.voixFr();
    $('#reglages').innerHTML = `
      <div class="hd"><h1 id="reg-titre">Réglages de Troop</h1><button class="ferme" data-fermer aria-label="Fermer">✕</button></div>
      <div class="reg"><div class="t"><b>Back office</b><small>Qui a accès à quoi, personnes, budgets, postes, humeurs, danses</small></div><a class="btn" href="admin/">Ouvrir</a></div>
      ${e.moi && e.moi.session ? lignePersonne(e) + sectionLangue(e) : ''}
      <h2 class="sec">Moteur</h2>
      <div class="reg"><div class="t"><b>Toujours le plus puissant</b><small>Bascule seul sur le meilleur modèle (liste relue chaque jour)</small></div><button class="bascule" role="switch" aria-checked="${auto}" id="r-auto" aria-label="Toujours le plus puissant"></button></div>
      ${modeles.map((m, i) => `<div class="reg"><div class="t"><b>${esc(nom(m))}</b><small>${esc(m)}</small></div>${m === e.modele ? '<span class="ok-vert">● Actif</span>' : i < 2 ? `<small>${auto ? 'Relais' : `<button class="btn" data-modele="${esc(m)}">Choisir</button>`}</small>` : auto ? '' : `<button class="btn" data-modele="${esc(m)}">Choisir</button>`}</div>`).join('')}
      <div class="reg"><div class="t"><small><button class="retour" id="r-modeles" style="font-size:12.5px;text-decoration:underline">Relire la liste des modèles</button></small></div></div>
      <h2 class="sec">Effort</h2>
      <div class="reg"><div class="t"><b>Effort automatique</b><small>Rapide pour un bonjour ou une question simple ; l'effort du travail dès qu'il y a chiffres, code, analyses, SMS…</small></div><button class="bascule" role="switch" aria-checked="${e.effort_auto}" id="r-effort-auto" aria-label="Effort automatique"></button></div>
      <div class="reg col"><b>Effort du travail</b><div class="seg"><button aria-pressed="${e.effort !== 'xhigh'}" data-effort="high">Élevé (économe)</button><button aria-pressed="${e.effort === 'xhigh'}" data-effort="xhigh">Extra (cher)</button></div>
        <small style="color:var(--color-text-muted)">${e.effort_auto ? 'Pour un simple échange : rapide.' : 'Le même effort pour tout, même pour un bonjour.'}</small></div>
      <h2 class="sec">Voix</h2>
      <div class="reg"><div class="t"><b>Robot de dessin animé</b><small>Voix d'homme, accent ${esc((e.parametres || {}).accent || 'standard')}, bips de robot</small></div><button class="btn" id="r-ecouter">▶ Écouter</button></div>
      <div class="reg col"><b>Moteur de voix</b><div class="seg"><button aria-pressed="${(r['voix.moteur'] || 'elevenlabs') === 'elevenlabs'}" data-moteur="elevenlabs">ElevenLabs</button><button aria-pressed="${r['voix.moteur'] === 'navigateur'}" data-moteur="navigateur">Navigateur</button></div>
        <small style="display:block;margin-top:6px">${e.voix_el.cle ? (e.voix_el.voix ? 'Voix ElevenLabs active.' : 'Aucune voix choisie : choisis-en une.') : 'Pas de voix ElevenLabs pour l\'instant. Votre contact Trooper peut la poser.'}</small>
        ${e.voix_el.cle ? `<div class="champ"><select id="r-el-voix" aria-label="Voix ElevenLabs"><option value="">Chargement des voix…</option></select></div>` : ''}</div>
      <div class="reg col"><b>Voix ElevenLabs</b><div class="seg"><button aria-pressed="${(r['voix.elevenlabs_modele'] || 'eleven_flash_v2_5') === 'eleven_flash_v2_5'}" data-elmod="eleven_flash_v2_5">Rapide (Flash)</button><button aria-pressed="${r['voix.elevenlabs_modele'] === 'eleven_multilingual_v2'}" data-elmod="eleven_multilingual_v2">Qualité</button></div></div>
      <div class="reg col"><b>Dictée</b><div class="seg"><button aria-pressed="${(r['ecoute.moteur'] || 'scribe') === 'scribe'}" data-ecoute="scribe">ElevenLabs Scribe</button><button aria-pressed="${r['ecoute.moteur'] === 'navigateur'}" data-ecoute="navigateur">Téléphone</button></div>
        <small style="display:block;margin-top:6px">${e.voix_el.cle ? (S.scribeEnPanne ? 'Scribe en panne pendant cette session : dictée du téléphone.' : 'Scribe transcrit après coup (pas de texte en direct), bien mieux sur les noms.') : 'Scribe demande la clé ElevenLabs (permission Speech to Text).'}</small>
        <details style="margin-top:6px"><summary><small>Mots à bien reconnaître : ${e.mots && Object.keys(e.mots.familles).length ? esc(String(e.mots.gardes)) + ' envoyés à Scribe' : 'ceux de la maison'}</small></summary>
          <small style="display:block;margin-top:6px">${e.mots && Object.keys(e.mots.familles).length ? 'Du cockpit, relus chaque jour : ' + Object.entries(e.mots.familles).map(([f, n]) => esc(f) + ' ' + n).join(' · ') + (e.mots.le ? ' (le ' + esc(e.mots.le.slice(0, 16)) + ')' : '') : 'Les noms du cockpit (magasins, franchisés, consultants, catégories, fournisseurs, produits) arrivent en tâche de fond.'}${e.mots && e.mots.erreurs && e.mots.erreurs.length ? '<br>Sources en panne : ' + e.mots.erreurs.map(esc).join(' ; ') : ''}</small>
          <button class="btn" id="r-mots-relire" style="margin-top:6px">Relire le cockpit maintenant</button>
          <small style="display:block;margin-top:8px">Tes mots en plus (prioritaires) :</small><textarea id="r-mots" rows="3" style="width:100%;margin-top:6px" placeholder="un magasin, un prénom, une ville… (virgules ou une ligne par mot)">${esc(r['ecoute.mots'] || '')}</textarea><button class="btn" id="r-mots-ok" style="margin-top:6px">Enregistrer</button></details></div>
      <div class="reg col"><b>Effet robot <span style="float:right">${Math.round(+(r['voix.robot'] ?? 0.25) * 100)} %</span></b><input class="curseur" type="range" min="0" max="1" step="0.05" value="${esc(r['voix.robot'] ?? 0.25)}" data-reg="voix.robot" aria-label="Effet robot"></div>
      <div class="reg col"><b>Voix du téléphone (repli)</b><div class="champ"><select id="r-voix" aria-label="Voix"><option value="">Automatique (voix d'homme française)</option>${voix.map(v => `<option ${v.name === r['voix.nom'] ? 'selected' : ''}>${esc(v.name)}</option>`).join('')}</select></div></div>
      <div class="reg col"><b>Tonalité robot <span style="float:right">${Math.round(+r['voix.hauteur'] * 100)} %</span></b><input class="curseur" type="range" min="0.5" max="1.6" step="0.05" value="${esc(r['voix.hauteur'])}" data-reg="voix.hauteur" aria-label="Tonalité"></div>
      <div class="reg col"><b>Vitesse <span style="float:right">${Math.round(+r['voix.vitesse'] * 100)} %</span></b><input class="curseur" type="range" min="0.6" max="1.5" step="0.05" value="${esc(r['voix.vitesse'])}" data-reg="voix.vitesse" aria-label="Vitesse"></div>
      <div class="reg col"><b>Bips <span style="float:right">${Math.round(+r['voix.bips'] * 100)} %</span></b><input class="curseur" type="range" min="0" max="1" step="0.1" value="${esc(r['voix.bips'])}" data-reg="voix.bips" aria-label="Bips"></div>
      <div class="reg"><div class="t"><b>Mains libres</b><small>Après sa réponse, Troop t'écoute à nouveau</small></div><button class="bascule" role="switch" aria-checked="${r.mains_libres === '1'}" id="r-mains" aria-label="Mains libres"></button></div>
      <h2 class="sec">Clé API</h2>
      <div class="reg"><div class="t"><b>Claude (Anthropic)</b><small>${e.cle.connectee ? 'Fourni par Trooper.' : 'Votre contact Trooper peut la poser.'}</small></div>${e.cle.connectee ? '<span class="ok-vert">● Connectée</span>' : '<span class="ok-vert" style="color:var(--alert)">● Absente</span>'}</div>
      <h2 class="sec">Analyse complète et audit</h2>
      <div class="reg col"><div class="t"><b>Analyse complète et audit</b><small id="r-analyse-detail">L'activité de l'entreprise dans le cockpit (ventes, qualité, réseau, marketing, formation) et le code de tous les dépôts, puis une synthèse. Seulement quand tu le demandes, sous son propre plafond, en plus du plafond du jour.</small></div>
        <div class="champ"><input type="text" inputmode="decimal" id="r-analyse-plafond" value="${esc(r['budget.audit'] || '15')}" placeholder="plafond en euros"><button class="btn" id="r-analyse-plafond-ok">Plafond</button></div>
        <button class="btn fonce" id="r-analyse" style="margin-top:8px">Lancer l'analyse complète</button></div>
      <div class="reg col"><div class="t"><b>Plafond du jour (€)</b><small id="r-budget-detail">Calcul…</small></div>
        <div class="champ"><input type="text" inputmode="decimal" id="r-budget" value="${esc(r['budget.jour'] || '3')}" placeholder="euros par jour (0 = sans limite)"><button class="btn" id="r-budget-ok">Enregistrer</button></div></div>
      <div class="reg"><div class="t"><b>SMSAPI (SMS)</b><small>${e.sms.cle ? esc(e.sms.fin) + ' · ' + esc(e.sms.source) + (e.sms.expediteur ? ' · expéditeur « ' + esc(e.sms.expediteur) + ' »' : '') : 'Aucun jeton : colle-le ci-dessous (smsapi → Jetons API, permission « sms »)'}</small></div>${e.sms.cle ? '<span class="ok-vert">● Réglé</span>' : '<span class="ok-vert" style="color:var(--alert)">● Absent</span>'}</div>
      <details class="reg col" ${e.sms.cle ? '' : 'open'}><summary><small>${e.sms.cle ? 'Changer le jeton SMSAPI ou l\'expéditeur' : 'Coller le jeton SMSAPI'}</small></summary><div class="champ"><input type="password" id="r-sms-cle" placeholder="jeton SMSAPI" autocomplete="off"><button class="btn" id="r-sms-ok">Enregistrer</button></div>
        <div class="champ"><input type="text" id="r-sms-exp" maxlength="11" placeholder="expéditeur (nom validé chez SMSAPI, 11 car.)" value="${esc(e.sms.expediteur)}"><button class="btn" id="r-sms-exp-ok">Enregistrer</button></div></details>
      <div class="reg"><div class="t"><b>ElevenLabs (voix)</b><small>${e.voix_el.cle ? 'Fourni par Trooper.' : 'Votre contact Trooper peut la poser.'}</small></div>${e.voix_el.cle ? '<span class="ok-vert">● Réglée</span>' : '<span class="ok-vert" style="color:var(--alert)">● Absente</span>'}</div>
      <h2 class="sec">Ce que Troop sait</h2>
      <button class="reg" id="r-caractere" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>Caractère & algorithmes</b><small>Curseurs et table d'affinage</small></span><b>v1.${e.caractere} ›</b></button>
      <button class="reg" id="r-depots" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>Dépôts et API</b><small>${e.compteurs.depots} dépôts · ${e.compteurs.api} API · ${e.jetons_github} jeton(s) GitHub</small></span><b>›</b></button>
      <button class="reg" id="r-dossier" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>Dossier du repreneur</b><small>Tout ce que Troop sait, en un document</small></span><b>›</b></button>
      <h2 class="sec">Conversation</h2>
      <div class="reg"><div class="t"><b>Recommencer à zéro</b><small>Troop garde sa mémoire, la conversation repart de rien</small></div><button class="btn" id="r-nouvelle">Nouvelle</button></div>
      <div class="reg"><div class="t"><b>Sous-agents en même temps</b></div><select id="r-max" class="btn">${[2, 3, 4, 6, 8, 10].map(n => `<option ${String(n) === r['sousagents.max'] ? 'selected' : ''}>${n}</option>`).join('')}</select></div>
      <div class="reg"><div class="t"><b>Notifications</b><small>Quand une mission finit, téléphone verrouillé</small></div><button class="btn" id="r-notif">Activer</button></div>
      <h2 class="sec">Application</h2>
      ${ligneInstaller()}`;
    const ecr = async (cle, val, msg) => { try { await api('reglages.php', { cle, val }); if (msg) toast(msg); await chargerEtat(); } catch (x) { toast(x.message); } };
    brancherPersonne();
    $('#r-auto').onclick = async () => { await ecr('modele.auto', auto ? '0' : '1'); reglages(); };
    $$('[data-modele]').forEach(b => b.onclick = async () => { await ecr('modele.choisi', b.dataset.modele, 'Modèle choisi'); reglages(); });
    $('#r-modeles').onclick = async () => { try { await api('reglages.php?op=modeles'); toast('Liste relue'); reglages(); } catch (x) { toast(x.message); } };
    $$('[data-effort]').forEach(b => b.onclick = async () => { await ecr('effort', b.dataset.effort, 'Effort du travail : ' + b.textContent); reglages(); });
    $('#r-effort-auto').onclick = async () => { await ecr('effort.auto', e.effort_auto ? '0' : '1', e.effort_auto ? 'Extra pour tout' : 'Effort automatique'); reglages(); };
    $('#r-ecouter').onclick = () => { Voix.debloquer(); Voix.stop(); S.parle = true; humeur('salut'); Voix.dire('Hello ! Comment puis-je t\'aider ?', 'parle').then(() => { S.parle = false; }); };
    $('#r-voix').onchange = (ev) => ecr('voix.nom', ev.target.value, 'Voix changée');
    $$('[data-elmod]').forEach(b => b.onclick = async () => { await ecr('voix.elevenlabs_modele', b.dataset.elmod, 'Voix ElevenLabs : ' + b.textContent); reglages(); });
    $$('[data-ecoute]').forEach(b => b.onclick = async () => { S.scribeEnPanne = false; await ecr('ecoute.moteur', b.dataset.ecoute, 'Dictée : ' + b.textContent); reglages(); });
    $('#r-mots-relire').onclick = async () => { await ecr('ecoute.relire', '1', 'Troop relit les noms du cockpit en tâche de fond'); };
    $('#r-mots-ok').onclick = async () => { await ecr('ecoute.mots', $('#r-mots').value.trim(), 'Mots enregistrés'); };
    $$('[data-moteur]').forEach(b => b.onclick = async () => { await ecr('voix.moteur', b.dataset.moteur, 'Moteur de voix : ' + b.textContent); reglages(); });
    const elVoix = $('#r-el-voix');
    if (elVoix) api('voix.php?op=voix').then(j => {
      elVoix.innerHTML = '<option value="">Choisis la voix de Troop</option>' + j.voix.map(v => `<option value="${esc(v.id)}" ${v.id === e.voix_el.voix ? 'selected' : ''}>${esc(v.nom)}${v.details ? ' — ' + esc(v.details) : ''}</option>`).join('');
      elVoix.onchange = async () => { await ecr('voix.elevenlabs_voix', elVoix.value, 'Voix de Troop choisie'); };
    }).catch(x => { elVoix.innerHTML = `<option>${esc(x.message)}</option>`; });
    $$('[data-reg]').forEach(i => i.onchange = () => ecr(i.dataset.reg, i.value));
    $('#r-mains').onclick = async () => { await ecr('mains_libres', r.mains_libres === '1' ? '0' : '1'); reglages(); };
    // Le plafond du jour (credit.php, c.jour). Le solde Anthropic est à la plateforme (lot 3) : la roue ne le montre plus.
    const credit = (frais) => api('credit.php' + (frais ? '?frais=1' : '')).then(c => {
      const bj = $('#r-budget-detail');
      const eur = v => (+v).toFixed(2).replace('.', ',') + ' €';
      if (bj && c.jour) bj.textContent = `Aujourd'hui : ≈ ${eur(c.jour.depense)}` + (c.jour.budget > 0 ? ` sur ${eur(c.jour.budget)}. Dès ${eur(c.jour.souple)} : réponses courtes, sans mission ; à ${eur(c.jour.arret)}, Troop s'arrête jusqu'à minuit. Compté 1 € = 1 $, par prudence.` : ' (sans limite)');
    }).catch(x => { const bj = $('#r-budget-detail'); if (bj) bj.textContent = x.message; });
    credit(false);
    const eur2 = v => (+v).toFixed(2).replace('.', ',') + ' €';
    api('analyse.php').then(a => {
      const d = $('#r-analyse-detail'), m = a.derniere; if (!d || !m) return;
      d.textContent = `Dernière : #${m.id}, ${m.statut === 'en_cours' ? 'en cours (' + m.progression + ' %)' : m.statut}, ${eur2(m.depense)} sur ${eur2(m.plafond)}.`;
      if (m.statut === 'en_cours') { $('#r-analyse').disabled = true; $('#r-analyse').textContent = 'Analyse en cours…'; }
    }).catch(() => {});
    $('#r-analyse-plafond-ok').onclick = async () => { const v = $('#r-analyse-plafond').value.trim().replace(',', '.'); if (!v) return; await ecr('budget.audit', v, 'Plafond de l\'analyse : ' + v + ' €'); };
    $('#r-analyse').onclick = async () => {
      const p = $('#r-analyse-plafond').value.trim().replace(',', '.') || r['budget.audit'] || '15';
      if (!confirm(`Lancer l'analyse complète et l'audit ?\n\nL'activité dans le cockpit et le code de tous les dépôts. Jusqu'à ${p} €, en plus de ton plafond du jour.`)) return;
      try {
        if (p !== (r['budget.audit'] || '15')) await ecr('budget.audit', p);
        const j = await api('analyse.php', { op: 'lancer' });
        fermer(); toast(`Analyse complète #${j.mission_id} lancée`); vue('questions');
      } catch (x) { toast(x.message); }
    };
    $('#r-budget-ok').onclick = async () => { const v = $('#r-budget').value.trim().replace(',', '.'); if (!v) return; await ecr('budget.jour', v, 'Plafond du jour : ' + v + ' €'); credit(true); };
    $('#r-sms-ok').onclick = async () => { const v = $('#r-sms-cle').value.trim(); if (!v) return; await ecr('sms.smsapi_cle', v, 'Jeton SMSAPI enregistré'); reglages(); };
    $('#r-sms-exp-ok').onclick = async () => { await ecr('sms.expediteur', $('#r-sms-exp').value.trim(), 'Expéditeur des SMS enregistré'); reglages(); };
    $('#r-caractere').onclick = pageCaractere;
    $('#r-depots').onclick = () => pageDepots();
    $('#r-dossier').onclick = pageDossier;
    $('#r-nouvelle').onclick = async () => { fermer(); toast('Nouvelle conversation'); repos(true); $('#bulle').textContent = ''; S.nouvelle = true; };
    $('#r-max').onchange = (ev) => ecr('sousagents.max', ev.target.value);
    const ri = $('#r-installer'); if (ri) ri.onclick = installerTroop;
    $('#r-notif').onclick = async () => { if (!('Notification' in window)) return toast('Pas de notifications ici'); const p = await Notification.requestPermission(); toast(p === 'granted' ? 'Notifications actives' : 'Refusées'); };
  }

  /* ---------------------------------------------------------------- Caractère */
  const CURSEURS = [['humour', 'Humour'], ['franchise', 'Franchise'], ['concision', 'Concision'], ['autonomie', 'Autonomie des sous-agents']];
  async function pageCaractere() {
    let j; try { j = await api('caractere.php'); } catch (x) { return toast(x.message); }
    const p = Object.fromEntries(j.regles.filter(r => r.type === 'parametre').map(r => [r.cle, r.texte]));
    const regles = j.regles.filter(r => r.type !== 'parametre');
    page(`<div class="hd"><button class="retour" id="c-retour">‹ Réglages</button><button class="ferme" data-fermer aria-label="Fermer">✕</button></div>
      <div style="display:flex;gap:12px;align-items:center"><div style="width:60px;flex:0 0 60px">${R().svg('sur-de-lui', { size: 60 })}</div><div><h1>Caractère</h1><small style="color:var(--color-text-muted)">Chaque réglage crée une version · v1.${j.version}</small></div></div>
      <div class="carte" style="margin-top:14px">${CURSEURS.map(([k, n]) => `<div class="reg col" style="padding:8px 0"><b>${n} <span style="float:right" id="v-${k}">${esc(p[k] ?? 50)}</span></b><input class="curseur" type="range" min="0" max="100" step="5" value="${esc(p[k] ?? 50)}" data-param="${k}" aria-label="${n}"></div>`).join('')}
        <div class="reg col" style="padding:8px 0;border:0"><b>Accent</b><div class="seg"><button aria-pressed="${p.accent === 'street'}" data-accent="street">Street</button><button aria-pressed="${p.accent !== 'street'}" data-accent="standard">Standard</button></div></div></div>
      <h2 class="sec">Règles (caractère et algorithmes)</h2>
      <div class="carte lst">${regles.map(r => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(r.libelle)}</b> <small style="display:inline">${r.type === 'caractere' ? 'caractère' : 'algorithme'} · v${r.version}${+r.actif ? '' : ' · retirée'}</small></summary><textarea class="zone" data-texte="${r.id}">${esc(r.texte)}</textarea><div class="btns"><button class="btn fonce" data-sauver="${r.id}">Enregistrer (nouvelle version)</button><button class="btn" data-actif="${r.id}">${+r.actif ? 'Retirer' : 'Remettre'}</button></div></details>`).join('')}</div>
      <details class="carte" style="margin-top:12px"><summary><b>+ Ajouter une règle</b></summary><div class="seg"><button aria-pressed="true" data-ntype="caractere">Caractère</button><button aria-pressed="false" data-ntype="algorithme">Algorithme</button></div><input class="recherche" id="n-lib" placeholder="Nom court (ex. Réunions)" style="margin-top:8px;box-shadow:none"><textarea class="zone" id="n-txt" placeholder="La règle, comme tu la dirais à Troop"></textarea><div class="btns"><button class="btn fonce" id="n-ok">Ajouter</button></div></details>
      <h2 class="sec">Table d'affinage</h2>
      <div class="carte" style="padding:6px 10px"><table class="tbl"><tr><th>Ver.</th><th>Date</th><th>Changement</th><th></th></tr>${j.historique.map(h => `<tr><td class="v">1.${h.version_globale}</td><td>${quand(h.quand)}</td><td><b>${esc(h.libelle)}</b> ${h.type === 'parametre' ? '→ ' + esc(h.texte) : ''}<br><small style="color:var(--color-text-muted)">${esc(h.raison || (h.auteur === 'troop' ? 'changé par Troop' : ''))}</small></td><td>${h.version > 1 || h.type === 'parametre' ? `<button class="btn" style="padding:3px 9px;font-size:12px" data-revenir="${h.id}" title="Revenir à cette version">↺</button>` : ''}</td></tr>`).join('')}</table></div>`);
    $('#c-retour').onclick = () => { reglages(); ouvrir('feuille-reglages'); $('#feuille-page').classList.remove('on'); };
    const ecrire = async (o, msg) => { try { await api('caractere.php', Object.assign({ op: 'ecrire' }, o)); humeur('daccord'); toast(msg || 'Nouvelle version'); pageCaractere(); chargerEtat(); } catch (x) { toast(x.message); } };
    $$('[data-param]').forEach(i => { i.oninput = () => { $('#v-' + i.dataset.param).textContent = i.value; }; i.onchange = () => ecrire({ type: 'parametre', cle: i.dataset.param, texte: i.value, raison: 'curseur ' + i.dataset.param }); });
    $$('[data-accent]').forEach(b => b.onclick = () => ecrire({ type: 'parametre', cle: 'accent', texte: b.dataset.accent, raison: 'accent ' + b.dataset.accent }));
    $$('[data-sauver]').forEach(b => b.onclick = () => { const r = regles.find(x => x.id == b.dataset.sauver); ecrire({ type: r.type, cle: r.cle, texte: $(`[data-texte="${r.id}"]`).value, raison: 'modifié par le PDG' }); });
    $$('[data-actif]').forEach(b => b.onclick = () => { const r = regles.find(x => x.id == b.dataset.actif); ecrire({ type: r.type, cle: r.cle, texte: r.texte, actif: !+r.actif, raison: +r.actif ? 'règle retirée' : 'règle remise' }); });
    let ntype = 'caractere';
    $$('[data-ntype]').forEach(b => b.onclick = () => { ntype = b.dataset.ntype; $$('[data-ntype]').forEach(x => x.setAttribute('aria-pressed', String(x === b))); });
    $('#n-ok').onclick = () => { const lib = $('#n-lib').value.trim(); ecrire({ type: ntype, cle: lib.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '_'), libelle: lib, texte: $('#n-txt').value, raison: 'ajoutée par le PDG' }); };
    $$('[data-revenir]').forEach(b => b.onclick = async () => { try { await api('caractere.php', { op: 'revenir', id: +b.dataset.revenir }); toast('Version rétablie (nouvelle version)'); pageCaractere(); } catch (x) { toast(x.message); } });
  }

  /* ---------------------------------------------------------------- Dépôts et API */
  async function pageDepots(focus) {
    let j; try { j = await api('depots.php'); } catch (x) { return toast(x.message); }
    page(`<div class="hd"><button class="retour" data-fermer>‹ Retour</button><button class="ferme" data-fermer aria-label="Fermer">✕</button></div>
      <h1>Dépôts et API</h1>
      <h2 class="sec">GitHub</h2>
      <div class="carte"><div class="reg" style="border:0"><div class="t"><b>${j.jetons} jeton(s)</b><small>Un par compte${(j.comptes || []).length ? ' (' + j.comptes.map(esc).join(', ') + '…)' : ' GitHub'}. GitHub → Settings → Developer settings → Personal access tokens. Lecture des dépôts ; écriture seulement pour les pull requests que tu confirmes.</small></div></div>
        <div class="champ"><input type="password" id="d-jeton" placeholder="ghp_… ou github_pat_…" autocomplete="off"><button class="btn" id="d-jeton-ok">Ajouter</button></div>
        <div class="btns"><button class="btn fonce" id="d-synchro">Synchroniser</button><button class="btn fonce" id="d-audit">Analyse complète et audit</button>${j.jetons ? '<button class="btn" id="d-vider">Oublier les jetons</button>' : ''}</div></div>
      <h2 class="sec" id="sec-depots">Repos · ${j.depots.length}</h2>
      ${j.depots.length ? '<div class="carte lst">' + j.depots.map(d => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(d.nom_complet)}</b> <small style="display:inline">${esc(d.langage || '?')}${+d.prive ? ' · privé' : ''} · push ${quand(d.pousse)}${d.instantane ? ' · ' + d.fichiers + ' fichiers' : ' · pas copié'}${d.audit_maj ? ' · audité' : ''}</small></summary>${md(d.resume || d.description || '_Pas encore audité._')}</details>`).join('') + '</div>' : '<p class="vide">Aucun dépôt : ajoute un jeton GitHub puis Synchroniser.</p>'}
      <h2 class="sec" id="sec-api">API · ${j.api.length}</h2>
      ${j.api.length ? '<div class="carte lst">' + j.api.map(a => `<details class="ligne" style="display:block"><summary><b style="display:inline">${esc(a.nom)}</b> <small style="display:inline">${esc(a.source)}${a.cle_reglee ? ' · clé réglée' : ''}${+a.lecture ? ' · lecture permise' : ''}</small></summary>
        <small>${esc(a.role || 'Rôle à préciser')}</small>${a.cle_ou ? `<small>Clé : ${esc(a.cle_ou)}</small>` : ''}${a.depots ? `<small>Appelée dans : ${esc(a.depots.split('\n').slice(0, 4).join(', '))}</small>` : ''}
        <div class="champ"><input value="${esc(a.base_url)}" data-base="${a.id}" aria-label="Adresse de base"></div>
        <div class="champ"><input type="password" placeholder="${a.cle_reglee ? 'clé réglée — en coller une autre' : 'clé de lecture (facultatif)'}" data-cle="${a.id}" autocomplete="off"></div>
        <div class="reg" style="border:0"><div class="t"><b>Troop peut lire (GET)</b></div><button class="bascule" role="switch" aria-checked="${+a.lecture === 1}" data-lecture="${a.id}" aria-label="Lecture permise"></button></div>
        <div class="btns"><button class="btn fonce" data-api-ok="${a.id}">Enregistrer</button></div></details>`).join('') + '</div>' : '<p class="vide">Les API apparaissent à la synchronisation (détectées dans le code) ou quand Troop les note.</p>'}`);
    if (focus === 'api') $('#sec-api').scrollIntoView();
    const lancer = async (op, msg, h) => { try { await api('depots.php', { op }); humeur(h); toast(msg); fermer(); vue('questions'); } catch (x) { toast(x.message); } };
    $('#d-synchro').onclick = () => lancer('synchro', 'Synchronisation lancée', 'synchro');
    $('#d-audit').onclick = () => { if (confirm(`Lancer l'analyse complète et l'audit ?\n\nL'activité dans le cockpit et le code de tous les dépôts. Jusqu'à ${(S.etat && S.etat.reglages['budget.audit']) || '15'} €, en plus de ton plafond du jour.`)) lancer('audit', 'Analyse complète et audit lancés', 'audit'); };
    $('#d-jeton-ok').onclick = async () => { try { await api('reglages.php', { cle: 'github.jeton', val: $('#d-jeton').value.trim() }); toast('Jeton ajouté'); pageDepots(); } catch (x) { toast(x.message); } };
    const v = $('#d-vider'); if (v) v.onclick = async () => { if (confirm('Oublier tous les jetons GitHub ?')) { await api('reglages.php', { cle: 'github.vider', val: '' }); pageDepots(); } };
    $$('[data-lecture]').forEach(b => b.onclick = () => b.setAttribute('aria-checked', String(b.getAttribute('aria-checked') !== 'true')));
    $$('[data-api-ok]').forEach(b => b.onclick = async () => {
      const id = b.dataset.apiOk;
      try {
        await api('depots.php', { op: 'api', id: +id, base_url: $(`[data-base="${id}"]`).value.trim(), lecture: $(`[data-lecture="${id}"]`).getAttribute('aria-checked') === 'true' });
        const c = $(`[data-cle="${id}"]`).value.trim(); if (c) await api('reglages.php', { cle: `api.${id}.cle`, val: c });
        toast('API enregistrée'); pageDepots('api');
      } catch (x) { toast(x.message); }
    });
  }

  /* ---------------------------------------------------------------- Dossier du repreneur */
  async function pageDossier() {
    let j; try { j = await api('dossier.php'); } catch (x) { return toast(x.message); }
    const lst = (t, l) => l.length ? `<h2>${t}</h2>` + l.map(x => `<h3>${esc(x.titre)}</h3>${md(x.contenu)}`).join('') : '';
    page(`<div class="hd"><button class="retour" data-fermer>‹ Retour</button><span><button class="btn fonce" id="imprimer">PDF</button> <button class="ferme" data-fermer aria-label="Fermer">✕</button></span></div>
      <h1>Dossier de passation — ${esc(j.entreprise || '')}</h1><p style="color:var(--color-text-muted);font-size:13px">Établi par Troop le ${esc(j.genere)}. Caractère v1.${j.caractere.version}.${j.derniere_redaction ? ' Dernière rédaction : ' + esc(j.derniere_redaction.statut) + ', ' + esc(j.derniere_redaction.maj) + '.' : ' Pas encore rédigé : bouton « Générer » dans Mémoire.'}</p>
      ${j.chapitres.map(c => `<section><h2>${esc(c.titre)}</h2>${md(c.contenu)}</section>`).join('')}
      <div class="md">${lst('Décisions', j.memoire.decision)}${lst('Savoir-faire et procédures', j.memoire.savoir_faire)}${lst('Faits', j.memoire.fait)}${lst('Personnes', j.memoire.personne)}${lst('Risques', j.memoire.risque)}${lst('Idées en cours', j.memoire.idee)}
      ${j.depots.length ? '<h2>Les dépôts</h2><table>' + j.depots.map(d => `<tr><td><b>${esc(d.nom_complet)}</b><br><small>${esc(d.langage || '')}</small></td><td>${esc(d.resume || d.description || '')}</td></tr>`).join('') + '</table>' : ''}
      ${j.api.length ? '<h2>Les API</h2><table><tr><td><b>API</b></td><td><b>Rôle</b></td><td><b>Où est la clé</b></td></tr>' + j.api.map(a => `<tr><td>${esc(a.nom)}</td><td>${esc(a.role || '')}</td><td>${esc(a.cle_ou || '')}</td></tr>`).join('') + '</table>' : ''}
      <h2>Le caractère de Troop</h2><ul>${j.caractere.regles.map(r => `<li><b>${esc(r.libelle)}</b> : ${esc(r.texte)}</li>`).join('')}</ul></div>`);
    $('#imprimer').onclick = () => window.print();
  }

  /* ---------------------------------------------------------------- PWA (28/11/2026) */
  // Le service worker : Troop s'installe sur l'écran d'accueil et s'ouvre même sans réseau (sw.js).
  let installer = null;
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});
  addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); installer = e; });
  addEventListener('appinstalled', () => { installer = null; toast('Troop est sur ton écran d\'accueil'); });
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
    if (installee()) return '<div class="reg"><div class="t"><b>Troop est installé</b><small>Il s\'ouvre depuis son icône, en plein écran</small></div><span class="ok-vert">● Installé</span></div>';
    if (iphone()) return '<div class="reg col"><b>Installer Troop</b><small>Dans Safari : bouton Partager (le carré avec la flèche) → « Sur l\'écran d\'accueil ».</small></div>';
    return '<div class="reg"><div class="t"><b>Installer Troop</b><small>Son icône sur l\'écran d\'accueil, en plein écran, même sans réseau</small></div><button class="btn" id="r-installer">Installer</button></div>';
  }
  async function installerTroop() {
    if (installer) { installer.prompt(); const r = await installer.userChoice.catch(() => null); installer = null; if (r && r.outcome === 'accepted') toast('Troop s\'installe…'); return; }
    toast('Menu du navigateur (⋮) → « Installer l\'application » ou « Ajouter à l\'écran d\'accueil »');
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
    el.querySelector('.danse-pct').textContent = `${n ?? 100} %`;
    el.querySelector('.danse-obj').textContent = n ? (cfg.texte || "de l'objectif du jour") : 'objectif';
    el.setAttribute('aria-label', `Troop danse : ${n ?? 100} % de l'objectif du jour`);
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
    if (e && !e.cle.connectee) { humeur('fache'); $('#bulle').textContent = 'Il me manque la clé Anthropic. Votre contact Trooper peut la poser.';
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
  window.addEventListener('load', demarrer);
  window.Troop = { envoyer, humeur, vue, danser, pose: prendrePose, agent: montrerAgent };
})();
