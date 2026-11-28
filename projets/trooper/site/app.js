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
    const j = await r.json().catch(() => ({ erreur: 'réponse illisible (HTTP ' + r.status + ')' }));
    if (r.status === 401 && j.connexion) { connexion(); throw new Error('connexion'); }
    if (!r.ok) throw new Error(j.erreur || 'HTTP ' + r.status);
    return j;
  }
  /* Le cockpit : le mot de passe du siège (le même que celui du cockpit). */
  function connexion() {
    if ($('#c-mdp')) return;
    humeur('vigilant');
    page(`<h1>Bonjour chef</h1><p style="color:var(--color-text-muted)">Troop ouvre la mémoire de l'entreprise : le mot de passe du siège du cockpit, s'il te plaît.</p>
      <form id="c-form"><div class="champ"><input type="password" id="c-mdp" autocomplete="current-password" placeholder="Mot de passe du siège" aria-label="Mot de passe du siège"></div>
      <div class="btns"><button class="btn fonce" type="submit">Se connecter</button></div><p id="c-err" style="color:var(--alerte);font-size:13px"></p></form>`);
    $('#voile').onclick = null;
    $('#c-form').onsubmit = async (e) => {
      e.preventDefault();
      const r = await fetch('api/connexion.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify({ mot_de_passe: $('#c-mdp').value }) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok || !j.connecte) { $('#c-err').textContent = j.erreur || 'Connexion refusée.'; humeur('non'); return; }
      $('#voile').onclick = fermer; fermer(); humeur('salut'); demarrer();
    };
    setTimeout(() => $('#c-mdp') && $('#c-mdp').focus(), 300);
  }
  function toast(t) { const e = $('#toast'); e.textContent = t; e.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => e.classList.remove('on'), 3200); }

  /* ---------------------------------------------------------------- Robot */
  function humeurConnue(h) { return R() && R().byId[h] ? h : 'content'; }
  function ton(h) { const e = R().byId[humeurConnue(h)]; return R().TONES[e.tone] || R().TONES.calme; }
  function dessiner() {
    if (!R()) return;
    const box = $('#robot > div');
    let svg, motion;
    if (S.vis) { svg = R().speak(S.visMode, S.vis, { blink: S.cligne }); motion = (R().SPEECH[S.visMode] || {}).motion || 'float'; }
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
    if (inactif > 900 && S.humeur !== 'dort') humeur('dort');
    else if (inactif > 120 && inactif <= 900 && !['veille', 'dort'].includes(S.humeur)) humeur('veille');
  }, 10000);
  ['pointerdown', 'keydown'].forEach(ev => addEventListener(ev, () => {
    const etaitEndormi = ['veille', 'dort'].includes(S.humeur);
    S.dernierGeste = Date.now();
    if (etaitEndormi && !S.occupe) humeur('reveil');
  }, true));

  /* ---------------------------------------------------------------- Markdown (sûr) */
  function md(src) {
    const lignes = String(src || '').replace(/\r/g, '').split('\n');
    const out = []; let liste = null, code = null, table = null;
    const inl = (t) => esc(t).replace(/`([^`]+)`/g, '<code>$1</code>').replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>')
      .replace(/\[([^\]]+)\]\((https:\/\/[^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    const fermer = () => { if (liste) { out.push(`</${liste}>`); liste = null; } if (table) { out.push('</table>'); table = null; } };
    for (const l of lignes) {
      if (code !== null) { if (/^```/.test(l)) { out.push('<pre><code>' + esc(code) + '</code></pre>'); code = null; } else code += l + '\n'; continue; }
      if (/^```/.test(l)) { fermer(); code = ''; continue; }
      let m;
      if ((m = l.match(/^(#{1,4})\s+(.*)/))) { fermer(); const n = Math.min(3, m[1].length); out.push(`<h${n}>${inl(m[2])}</h${n}>`); continue; }
      if (/^\s*\|.*\|\s*$/.test(l)) {
        if (/^\s*\|[\s:|-]+\|\s*$/.test(l)) continue;
        if (!table) { fermer(); out.push('<table>'); table = true; }
        out.push('<tr>' + l.trim().slice(1, -1).split('|').map(c => '<td>' + inl(c.trim()) + '</td>').join('') + '</tr>'); continue;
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
    $('#micro').style.display = v === 'troop' ? '' : 'none'; $('#micro-txt').style.display = v === 'troop' ? '' : 'none'; $('#clavier').style.display = v === 'troop' ? '' : 'none';
    if (v !== 'troop') $('#saisie').classList.remove('on');
    if (v === 'questions') chargerQuestions();
    if (v === 'memoire') chargerMemoire();
    dessiner();
  }
  $$('.tabs button').forEach(b => b.addEventListener('click', () => vue(b.dataset.vue)));

  /* ---------------------------------------------------------------- État */
  async function chargerEtat() {
    try {
      S.etat = await api('etat.php');
      const e = S.etat, c = e.compteurs;
      $('#etat span').textContent = e.cle.connectee ? `${c.depots} repos · ${c.api} API` : 'clé Anthropic manquante';
      $('#etat').classList.toggle('ko', !e.cle.connectee);
      Voix.regler({ nom: e.reglages['voix.nom'] || '', hauteur: +e.reglages['voix.hauteur'] || 1, vitesse: +e.reglages['voix.vitesse'] || 1,
                    bips: +e.reglages['voix.bips'], style: (e.parametres || {}).accent || 'street', langue: e.reglages.langue || 'fr-FR',
                    moteur: e.reglages['voix.moteur'] || 'elevenlabs', robot: +(e.reglages['voix.robot'] ?? 0.25),
                    elActif: !!(e.voix_el && e.voix_el.cle && e.voix_el.voix) });
      pastille(c.en_cours + c.attente);
    } catch (x) { if (x.message === 'connexion') return; $('#etat span').textContent = 'hors ligne'; $('#etat').classList.add('ko'); humeur('hors-ligne'); }
  }
  function pastille(n) { const p = $('#pastille'); p.hidden = !n; p.textContent = n; }

  /* ---------------------------------------------------------------- Parler */
  function nettoyer(t) { return t.replace(/\[\[[a-z\-]+(\s*:\s*[^\]]*)?\]\]/g, '').replace(/\[\[[^\]]*$/, '').replace(/\s+/g, ' ').trim(); }
  async function envoyer(texte) {
    texte = (texte || '').trim();
    if (!texte || S.occupe) return;
    Voix.stop(); S.vis = null;
    S.occupe = true; S.dernierGeste = Date.now();
    $('#dit-pdg').hidden = false; $('#dit-pdg').textContent = '« ' + texte + ' »';
    $('#bulle').textContent = ''; $('#puces').innerHTML = ''; $('#sous-bulle').innerHTML = '';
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
      const r = await fetch('api/parler.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify({ texte, nouvelle: !!S.nouvelle }) });
      S.nouvelle = false;
      if (r.status === 401) { connexion(); throw new Error('connexion'); }
      if (!r.ok || !r.body) throw new Error('HTTP ' + r.status);
      const lecteur = r.body.getReader(), dec = new TextDecoder();
      let tampon = '', fin = null;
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
            $('#bulle').textContent = parole(); statut('');
            direLaSuite(false);
          } else if (ev === 'statut') { statut(d.texte); if (!S.parle) humeur(d.humeur); }
          else if (ev === 'reflexion') { statut(d.t.trim().split('\n').pop().slice(0, 140)); }
          else if (ev === 'modele') { if (d.relais) toast('Relais : ' + d.modele); }
          else if (ev === 'fin') fin = d;
          else if (ev === 'erreur') throw Object.assign(new Error(d.message), { code: d.code });
        }
      }
      clearTimeout(longue);
      fini = true;
      if (!fin) throw new Error('la réponse s\'est coupée');
      if (!brut.trim() && fin.parole) brut = fin.parole;
      $('#bulle').textContent = fin.parole || parole();
      humeur(fin.humeur);
      direLaSuite(true);
      S.derniere = fin;
      afficherSuite(fin);
      if (!Voix.parle()) apresParole();
    } catch (x) {
      clearTimeout(longue);
      humeur(/clé|401/.test(x.message) ? 'fache' : /429|quota|rate/i.test(x.message) ? 'etourdi' : 'erreur');
      $('#bulle').textContent = /clé/.test(x.message) ? 'Il me manque la clé Anthropic. Ouvre la roue, chef.' : 'Ça a coincé : ' + x.message;
      statut(''); S.parle = false; $('#onde').classList.remove('on');
    } finally {
      S.occupe = false; micro('repos'); chargerEtat();
    }
  }
  function apresParole() {
    S.vis = null; dessiner();
    if (S.etat && S.etat.reglages.mains_libres === '1' && Voix.peutEcouter && S.vue === 'troop' && !S.occupe) setTimeout(() => { if (!S.parle && !S.occupe) ecouterDebut(true); }, 500);
  }
  function statut(t) { $('#statut').textContent = t || ''; }

  function afficherSuite(f) {
    const q = f.question || {}, p = [];
    if (q.mission_id) p.push(`<button class="puce fonce" data-aller="questions">Sous-agents lancés →</button>`);
    (f.choix || []).forEach(c => p.push(`<button class="puce" data-dire="${esc(c)}">${esc(c)}</button>`));
    (q.sources || []).slice(0, 4).forEach(s => p.push(`<span class="puce src">${esc(s)}</span>`));
    $('#puces').innerHTML = p.join('');
    let h = '';
    (q.actions || []).filter(a => a.statut === 'attente').forEach(a => { h += carteAction(a); });
    if (f.detail) h += `<details class="carte detail" open><summary>Le détail</summary>${md(f.detail)}</details>`;
    $('#sous-bulle').innerHTML = h;
  }
  function carteAction(a) {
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
      surBrouillon: (t) => { $('#dit-pdg').textContent = t ? '« ' + t + ' »' : '…'; dernier = Date.now(); },
      surFin: (t) => { S.ecoute = null; micro('repos'); if (t) envoyer(t); else { $('#dit-pdg').hidden = true; humeur('hein'); } },
      surErreur: (e) => { S.ecoute = null; micro('repos'); humeur(e === 'not-allowed' ? 'fache' : 'confus'); toast(e === 'not-allowed' ? 'Le micro est refusé : autorise-le pour cette page.' : 'Micro : ' + e); },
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
    $('#saisie').addEventListener('submit', (e) => { e.preventDefault(); const t = $('#saisie-txt').value; $('#saisie-txt').value = ''; $('#saisie').classList.remove('on'); envoyer(t); });
  })();
  Voix.surVisemes((v, mode) => { S.vis = v; S.visMode = mode || 'parle'; dessiner(); });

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
    h += finies.length ? '<div class="carte lst">' + finies.map(q => `<button class="ligne" data-q="${q.id}"><span class="mini-r" aria-hidden="true">${R() ? R().svg(humeurConnue(q.humeur), { size: 34 }) : ''}</span><span class="t"><b>${esc(q.texte)}</b><small>${esc((q.parole || '').slice(0, 120))}</small></span><small>${quand(q.cree)}</small></button>`).join('') + '</div>' : '<p class="vide">Pas encore de question. Parle à Troop.</p>';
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
    const finies = new Set(j.missions.filter(m => m.statut !== 'en_cours').map(m => m.id));
    S.missionsActives = j.missions.some(m => m.statut === 'en_cours');
    if (S.finies) {
      j.missions.filter(m => finies.has(m.id) && !S.finies.has(m.id)).forEach(m => {
        const q = j.questions.find(x => x.id === m.question_id);
        const phrase = (q && q.parole) || (m.statut === 'fini' ? `Mission accomplie : ${m.titre}.` : `La mission ${m.titre} a échoué.`);
        if ('Notification' in window && Notification.permission === 'granted' && document.hidden) new Notification('Troop', { body: phrase, icon: 'icone-192.png' });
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
      <div style="display:flex;gap:12px;align-items:center"><div style="width:64px;flex:0 0 64px">${R().svg(humeurConnue(q.humeur), { size: 64 })}</div><div><small style="color:var(--color-text-muted)">${quand(q.cree)} · ${esc(q.modele || '')}</small><h1 style="font-size:21px">${esc(q.texte)}</h1></div></div>
      <p style="font:500 16px/1.5 var(--font-ui)">${esc(q.parole || '')}</p>
      <div class="btns"><button class="btn" data-redire="${q.id}">▶ Réécouter</button></div>
      ${(q.actions || []).filter(a => a.statut === 'attente').map(carteAction).join('')}
      ${q.detail ? md(q.detail) : ''}
      ${(q.sources || []).length ? '<h2 class="sec">Sources</h2><div class="puces" style="justify-content:flex-start">' + q.sources.map(s => `<span class="puce src">${esc(s)}</span>`).join('') + '</div>' : ''}`);
    $('[data-redire]').onclick = () => { Voix.stop(); Voix.dire(q.parole || '', 'parle'); };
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
      if (S.memGenre === 'classes') h += j.items.length ? '<div class="carte lst" style="margin-top:10px">' + j.items.map(x => `<div class="ligne"><span class="t"><b>${esc(x.nom)} <small style="display:inline">${esc(x.genre)}</small></b><small>${esc(x.depot)}/${esc(x.fichier)}${x.ligne ? ':' + x.ligne : ''}</small>${x.resume ? `<small>${esc(x.resume)}</small>` : ''}</span></div>`).join('') + '</div>' : '<p class="vide">Aucune classe : synchronise les dépôts (roue → Dépôts et API).</p>';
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
  function fermer() { $$('.feuille').forEach(f => f.classList.remove('on')); $('#voile').classList.remove('on'); }
  function page(html) { $('#page').innerHTML = html; $('#feuille-reglages').classList.remove('on'); ouvrir('feuille-page'); $('#feuille-page').scrollTop = 0; }
  $('#voile').onclick = fermer;
  document.addEventListener('click', e => { if (e.target.closest('[data-fermer]')) fermer(); });
  addEventListener('keydown', e => { if (e.key === 'Escape') fermer(); });

  /* ---------------------------------------------------------------- La roue */
  $('#roue').onclick = () => { reglages(); ouvrir('feuille-reglages'); };
  async function reglages() {
    await chargerEtat();
    const e = S.etat; if (!e) return;
    const r = e.reglages, auto = r['modele.auto'] === '1';
    const modeles = e.modeles.length ? e.modeles.slice(0, 4) : ['claude-fable-5-2', 'claude-opus-5-5'];
    const nom = (id) => id.replace(/^claude-/, '').replace(/-(\d+)-(\d+)$/, ' $1.$2').replace(/-(\d+)$/, ' $1').replace(/^./, c => c.toUpperCase());
    const voix = Voix.voixFr();
    $('#reglages').innerHTML = `
      <div class="hd"><h1 id="reg-titre">Réglages de Troop</h1><button class="ferme" data-fermer aria-label="Fermer">✕</button></div>
      <h2 class="sec">Moteur</h2>
      <div class="reg"><div class="t"><b>Toujours le plus puissant</b><small>Bascule seul sur le meilleur modèle (liste relue chaque jour)</small></div><button class="bascule" role="switch" aria-checked="${auto}" id="r-auto" aria-label="Toujours le plus puissant"></button></div>
      ${modeles.map((m, i) => `<div class="reg"><div class="t"><b>${esc(nom(m))}</b><small>${esc(m)}</small></div>${m === e.modele ? '<span class="ok-vert">● Actif</span>' : i < 2 ? `<small>${auto ? 'Relais' : `<button class="btn" data-modele="${esc(m)}">Choisir</button>`}</small>` : auto ? '' : `<button class="btn" data-modele="${esc(m)}">Choisir</button>`}</div>`).join('')}
      <div class="reg"><div class="t"><small><button class="retour" id="r-modeles" style="font-size:12.5px;text-decoration:underline">Relire la liste des modèles</button></small></div></div>
      <h2 class="sec">Effort</h2>
      <div class="reg col"><div class="seg" role="group" aria-label="Effort"><button aria-pressed="false" data-effort>Normal</button><button aria-pressed="false" data-effort>Élevé</button><button aria-pressed="true">Extra · toujours</button></div><small style="display:block;margin-top:6px;color:var(--color-text-muted)">Verrouillé : Troop réfléchit toujours au maximum (${esc(e.effort)}).</small></div>
      <h2 class="sec">Voix</h2>
      <div class="reg"><div class="t"><b>Robot de dessin animé</b><small>Voix d'homme, accent ${esc((e.parametres || {}).accent || 'street')}, bips de robot</small></div><button class="btn" id="r-ecouter">▶ Écouter</button></div>
      <div class="reg col"><b>Moteur de voix</b><div class="seg"><button aria-pressed="${(r['voix.moteur'] || 'elevenlabs') === 'elevenlabs'}" data-moteur="elevenlabs">ElevenLabs</button><button aria-pressed="${r['voix.moteur'] === 'navigateur'}" data-moteur="navigateur">Navigateur</button></div>
        <small style="display:block;margin-top:6px">${e.voix_el.cle ? 'Clé ElevenLabs : ' + esc(e.voix_el.source) + (e.voix_el.voix ? '' : ' — choisis une voix') : 'Aucune clé ElevenLabs : colle-la ci-dessous (elevenlabs.io → Profile → API keys), ou range-la dans erp_cles sous elevenlabs_api_key.'}</small>
        ${e.voix_el.cle ? '' : '<div class="champ"><input type="password" id="r-el-cle" placeholder="clé ElevenLabs" autocomplete="off"><button class="btn" id="r-el-ok">Enregistrer</button></div>'}
        ${e.voix_el.cle ? `<div class="champ"><select id="r-el-voix" aria-label="Voix ElevenLabs"><option value="">Chargement des voix…</option></select></div>` : ''}</div>
      <div class="reg col"><b>Effet robot <span style="float:right">${Math.round(+(r['voix.robot'] ?? 0.25) * 100)} %</span></b><input class="curseur" type="range" min="0" max="1" step="0.05" value="${esc(r['voix.robot'] ?? 0.25)}" data-reg="voix.robot" aria-label="Effet robot"></div>
      <div class="reg col"><b>Voix du téléphone (repli)</b><div class="champ"><select id="r-voix" aria-label="Voix"><option value="">Automatique (voix d'homme française)</option>${voix.map(v => `<option ${v.name === r['voix.nom'] ? 'selected' : ''}>${esc(v.name)}</option>`).join('')}</select></div></div>
      <div class="reg col"><b>Tonalité robot <span style="float:right">${Math.round(+r['voix.hauteur'] * 100)} %</span></b><input class="curseur" type="range" min="0.5" max="1.6" step="0.05" value="${esc(r['voix.hauteur'])}" data-reg="voix.hauteur" aria-label="Tonalité"></div>
      <div class="reg col"><b>Vitesse <span style="float:right">${Math.round(+r['voix.vitesse'] * 100)} %</span></b><input class="curseur" type="range" min="0.6" max="1.5" step="0.05" value="${esc(r['voix.vitesse'])}" data-reg="voix.vitesse" aria-label="Vitesse"></div>
      <div class="reg col"><b>Bips <span style="float:right">${Math.round(+r['voix.bips'] * 100)} %</span></b><input class="curseur" type="range" min="0" max="1" step="0.1" value="${esc(r['voix.bips'])}" data-reg="voix.bips" aria-label="Bips"></div>
      <div class="reg"><div class="t"><b>Mains libres</b><small>Après sa réponse, Troop t'écoute à nouveau</small></div><button class="bascule" role="switch" aria-checked="${r.mains_libres === '1'}" id="r-mains" aria-label="Mains libres"></button></div>
      <h2 class="sec">Clé API</h2>
      <div class="reg"><div class="t"><b>Anthropic Console</b><small>${e.cle.connectee ? esc(e.cle.fin) + ' · ' + esc(e.cle.source) : 'Aucune clé trouvée (console WSB, variable ANTHROPIC_API_KEY)'}</small></div>${e.cle.connectee ? '<span class="ok-vert">● Connectée</span>' : '<span class="ok-vert" style="color:var(--alert)">● Absente</span>'}</div>
      <details class="reg col"><summary><small>Coller une autre clé (remplace la clé existante pour Troop seulement)</small></summary><div class="champ"><input type="password" id="r-cle" placeholder="sk-ant-…" autocomplete="off"><button class="btn" id="r-cle-ok">Enregistrer</button></div></details>
      <h2 class="sec">Ce que Troop sait</h2>
      <button class="reg" id="r-caractere" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>Caractère & algorithmes</b><small>Curseurs et table d'affinage</small></span><b>v1.${e.caractere} ›</b></button>
      <button class="reg" id="r-depots" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>Dépôts et API</b><small>${e.compteurs.depots} dépôts · ${e.compteurs.api} API · ${e.jetons_github} jeton(s) GitHub</small></span><b>›</b></button>
      <button class="reg" id="r-dossier" style="width:100%;background:none;border-left:0;border-right:0;border-top:0;text-align:left"><span class="t"><b>Dossier du repreneur</b><small>Tout ce que Troop sait, en un document</small></span><b>›</b></button>
      <h2 class="sec">Conversation</h2>
      <div class="reg"><div class="t"><b>Recommencer à zéro</b><small>Troop garde sa mémoire, la conversation repart de rien</small></div><button class="btn" id="r-nouvelle">Nouvelle</button></div>
      <div class="reg"><div class="t"><b>Sous-agents en même temps</b></div><select id="r-max" class="btn">${[2, 3, 4, 6, 8, 10].map(n => `<option ${String(n) === r['sousagents.max'] ? 'selected' : ''}>${n}</option>`).join('')}</select></div>
      <div class="reg"><div class="t"><b>Notifications</b><small>Quand une mission finit, téléphone verrouillé</small></div><button class="btn" id="r-notif">Activer</button></div>`;
    const ecr = async (cle, val, msg) => { try { await api('reglages.php', { cle, val }); if (msg) toast(msg); await chargerEtat(); } catch (x) { toast(x.message); } };
    $('#r-auto').onclick = async () => { await ecr('modele.auto', auto ? '0' : '1'); reglages(); };
    $$('[data-modele]').forEach(b => b.onclick = async () => { await ecr('modele.choisi', b.dataset.modele, 'Modèle choisi'); reglages(); });
    $('#r-modeles').onclick = async () => { try { await api('reglages.php?op=modeles'); toast('Liste relue'); reglages(); } catch (x) { toast(x.message); } };
    $$('[data-effort]').forEach(b => b.onclick = () => { humeur('non'); toast('L\'effort reste sur Extra : c\'est la règle.'); });
    $('#r-ecouter').onclick = () => { Voix.debloquer(); Voix.stop(); S.parle = true; humeur('salut'); Voix.dire('Salut chef ! Moteurs chauds, antennes branchées. On construit quoi aujourd\'hui ?', 'parle').then(() => { S.parle = false; }); };
    $('#r-voix').onchange = (ev) => ecr('voix.nom', ev.target.value, 'Voix changée');
    $$('[data-moteur]').forEach(b => b.onclick = async () => { await ecr('voix.moteur', b.dataset.moteur, 'Moteur de voix : ' + b.textContent); reglages(); });
    const elOk = $('#r-el-ok'); if (elOk) elOk.onclick = async () => { await ecr('voix.elevenlabs_cle', $('#r-el-cle').value.trim(), 'Clé ElevenLabs enregistrée'); reglages(); };
    const elVoix = $('#r-el-voix');
    if (elVoix) api('voix.php?op=voix').then(j => {
      elVoix.innerHTML = '<option value="">Choisis la voix de Troop</option>' + j.voix.map(v => `<option value="${esc(v.id)}" ${v.id === e.voix_el.voix ? 'selected' : ''}>${esc(v.nom)}${v.details ? ' — ' + esc(v.details) : ''}</option>`).join('');
      elVoix.onchange = async () => { await ecr('voix.elevenlabs_voix', elVoix.value, 'Voix de Troop choisie'); };
    }).catch(x => { elVoix.innerHTML = `<option>${esc(x.message)}</option>`; });
    $$('[data-reg]').forEach(i => i.onchange = () => ecr(i.dataset.reg, i.value));
    $('#r-mains').onclick = async () => { await ecr('mains_libres', r.mains_libres === '1' ? '0' : '1'); reglages(); };
    $('#r-cle-ok').onclick = async () => { await ecr('anthropic.cle', $('#r-cle').value.trim(), 'Clé enregistrée'); reglages(); };
    $('#r-caractere').onclick = pageCaractere;
    $('#r-depots').onclick = () => pageDepots();
    $('#r-dossier').onclick = pageDossier;
    $('#r-nouvelle').onclick = async () => { fermer(); toast('Nouvelle conversation'); $('#bulle').textContent = ''; $('#dit-pdg').hidden = true; S.nouvelle = true; };
    $('#r-max').onchange = (ev) => ecr('sousagents.max', ev.target.value);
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
        <div class="reg col" style="padding:8px 0;border:0"><b>Accent</b><div class="seg"><button aria-pressed="${p.accent !== 'standard'}" data-accent="street">Street</button><button aria-pressed="${p.accent === 'standard'}" data-accent="standard">Standard</button></div></div></div>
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
      <div class="carte"><div class="reg" style="border:0"><div class="t"><b>${j.jetons} jeton(s)</b><small>Un par compte (samsam2703MFC, ThaiZu…). GitHub → Settings → Developer settings → Personal access tokens. Lecture des dépôts ; écriture seulement pour les pull requests que tu confirmes.</small></div></div>
        <div class="champ"><input type="password" id="d-jeton" placeholder="ghp_… ou github_pat_…" autocomplete="off"><button class="btn" id="d-jeton-ok">Ajouter</button></div>
        <div class="btns"><button class="btn fonce" id="d-synchro">Synchroniser</button><button class="btn fonce" id="d-audit">Audit général</button>${j.jetons ? '<button class="btn" id="d-vider">Oublier les jetons</button>' : ''}</div></div>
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
    $('#d-audit').onclick = () => lancer('audit', 'Audit général lancé : un auditeur par dépôt', 'audit');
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
      <h1>Dossier de passation — L'Atelier by</h1><p style="color:var(--color-text-muted);font-size:13px">Établi par Troop le ${esc(j.genere)}. Caractère v1.${j.caractere.version}.${j.derniere_redaction ? ' Dernière rédaction : ' + esc(j.derniere_redaction.statut) + ', ' + esc(j.derniere_redaction.maj) + '.' : ' Pas encore rédigé : bouton « Générer » dans Mémoire.'}</p>
      ${j.chapitres.map(c => `<section><h2>${esc(c.titre)}</h2>${md(c.contenu)}</section>`).join('')}
      <div class="md">${lst('Décisions', j.memoire.decision)}${lst('Savoir-faire et procédures', j.memoire.savoir_faire)}${lst('Faits', j.memoire.fait)}${lst('Personnes', j.memoire.personne)}${lst('Risques', j.memoire.risque)}${lst('Idées en cours', j.memoire.idee)}
      ${j.depots.length ? '<h2>Les dépôts</h2><table>' + j.depots.map(d => `<tr><td><b>${esc(d.nom_complet)}</b><br><small>${esc(d.langage || '')}</small></td><td>${esc(d.resume || d.description || '')}</td></tr>`).join('') + '</table>' : ''}
      ${j.api.length ? '<h2>Les API</h2><table><tr><td><b>API</b></td><td><b>Rôle</b></td><td><b>Où est la clé</b></td></tr>' + j.api.map(a => `<tr><td>${esc(a.nom)}</td><td>${esc(a.role || '')}</td><td>${esc(a.cle_ou || '')}</td></tr>`).join('') + '</table>' : ''}
      <h2>Le caractère de Troop</h2><ul>${j.caractere.regles.map(r => `<li><b>${esc(r.libelle)}</b> : ${esc(r.texte)}</li>`).join('')}</ul></div>`);
    $('#imprimer').onclick = () => window.print();
  }

  /* ---------------------------------------------------------------- Départ */
  async function demarrer() {
    if (!R()) return setTimeout(demarrer, 50);
    const h = new Date().getHours();
    humeur(h >= 22 || h < 6 ? 'mode-nuit' : 'salut');
    await chargerEtat();
    const e = S.etat;
    if (e && !e.cle.connectee) { humeur('fache'); $('#bulle').textContent = 'Il me manque la clé Anthropic. Ouvre la roue en bas à droite, chef.'; }
    else if (e && e.derniere && e.derniere.parole) { $('#bulle').textContent = e.derniere.parole; }
    else $('#bulle').textContent = 'Salut chef ! Moteurs chauds, antennes branchées. On construit quoi aujourd\'hui ?';
    if (e && !e.derniere && e.cle.connectee) humeur('bienvenue');
    try { surveillerMissions(await api('questions.php')); } catch (x) {}
    planifierQuestions(S.missionsActives);
  }
  window.addEventListener('load', demarrer);
  window.Troop = { envoyer, humeur, vue };
})();
