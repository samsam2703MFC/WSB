/* Trooper — la voix et l'oreille de Troop.
   Parler : synthèse du navigateur, voix d'homme française si elle existe,
   texte réécrit selon l'accent (street) et le volume (chuchote → hurle :
   plus il monte, moins il est poli), bouche synchronisée mot à mot
   (événements « boundary », sinon minuterie) — l'algorithme du design.
   Petits bips de robot de dessin animé (Web Audio) en début et fin de phrase.
   Écouter : reconnaissance vocale du navigateur, en direct. */
window.Voix = (function () {
  const T = () => window.TrooperRobot;
  const synth = window.speechSynthesis || null;
  const Reco = window.SpeechRecognition || window.webkitSpeechRecognition || null;
  const reglages = { nom: '', hauteur: 1, vitesse: 1, bips: 0.5, style: 'street', langue: 'fr-FR', moteur: 'navigateur', robot: 0.25, elActif: false };
  let surVis = () => {};          // (visème | null, mode)
  let file = [], enCours = false, run = 0, minuteurs = [];
  let ctxAudio = null, debloque = false, sequence = false;

  function regler(r) { Object.assign(reglages, r); }
  function voixFr() { return synth ? T().frenchVoices(synth.getVoices()) : []; }
  function voixChoisie() {
    if (!synth) return null;
    const all = synth.getVoices();
    return all.find(v => v.name === reglages.nom) || (T().pickMaleVoice(all) || {}).v || all.find(v => /^fr/i.test(v.lang)) || null;
  }
  function effacer() { minuteurs.forEach(clearTimeout); minuteurs = []; }
  function plus(fn, ms) { const t = setTimeout(fn, ms); minuteurs.push(t); return t; }

  /* Bips : trois notes carrées très courtes, comme un robot de dessin animé. */
  function bip(genre) {
    if (!reglages.bips) return;
    try {
      ctxAudio = ctxAudio || new (window.AudioContext || window.webkitAudioContext)();
      const notes = genre === 'fin' ? [880, 660] : genre === 'ecoute' ? [660, 990] : [740, 1180, 940];
      let t = ctxAudio.currentTime + 0.01;
      notes.forEach(f => {
        const o = ctxAudio.createOscillator(), g = ctxAudio.createGain();
        o.type = 'square'; o.frequency.setValueAtTime(f, t); o.frequency.exponentialRampToValueAtTime(f * 1.25, t + 0.05);
        g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.06 * reglages.bips, t + 0.01); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.07);
        o.connect(g).connect(ctxAudio.destination); o.start(t); o.stop(t + 0.08); t += 0.075;
      });
    } catch (e) { /* pas d'audio : tant pis */ }
  }

  /* iOS : la voix ne parle qu'après un geste. On la réveille au premier appui. */
  function debloquer() {
    if (debloque) return;
    debloque = true;
    try { if (synth) { const u = new SpeechSynthesisUtterance(' '); u.volume = 0; synth.speak(u); } } catch (e) {}
    try { ctxAudio = ctxAudio || new (window.AudioContext || window.webkitAudioContext)(); ctxAudio.resume(); } catch (e) {}
  }

  /** Dit un morceau de texte. Rend une promesse résolue à la fin. */
  function dire(texte, mode) {
    texte = (texte || '').trim();
    if (!texte) return Promise.resolve();
    return new Promise(res => { file.push({ texte, mode: mode || 'parle', res }); suivant(); });
  }

  function suivant() {
    if (enCours || !file.length) return;
    const { texte, mode, res } = file.shift();
    enCours = true;
    const R = T(), m = R.SPEECH[mode] || R.SPEECH.parle, vs = R.VOICE_STYLES[reglages.style] || R.VOICE_STYLES.standard;
    const dit = R.rewrite(texte, mode, reglages.style);
    const vitesse = m.voice.rate * vs.rate * reglages.vitesse;
    const mots = R.words(dit);
    const ce = ++run, vivant = () => ce === run;
    const fini = () => { if (!vivant()) return; effacer(); surVis(null, mode); enCours = false; res(); if (!file.length) { sequence = false; bip('fin'); } suivant(); };
    const jouerMot = (i) => {
      const w = mots[i]; if (!w) return;
      let j = 0;
      const pas = () => { if (!vivant()) return; if (j >= w.vis.length) { surVis('rest', mode); return; } const f = w.vis[j++]; surVis(f.v, mode); plus(pas, f.d / vitesse); };
      pas();
    };
    const minuterie = (de) => { let i = de; const n = () => { if (!vivant()) return; if (i >= mots.length) { plus(fini, 120); return; } jouerMot(i); const d = mots[i].dur / vitesse + 70; i++; plus(n, d); }; n(); };
    if (!sequence) { sequence = true; bip('debut'); }
    if (reglages.moteur === 'elevenlabs' && reglages.elActif) {
      direEleven(dit, mode, m, mots, vivant, fini, jouerMot, vitesse).catch((e) => {
        // En panne : la voix du navigateur pour la suite de la session.
        console.warn('ElevenLabs :', e.message); reglages.elActif = false;
        if (vivant()) { enCours = false; file.unshift({ texte, mode, res }); run++; suivant(); }
      });
      return;
    }
    if (synth) {
      const v = voixChoisie();
      const male = v && (R.frenchVoices([v])[0] || {}).male;
      let hauteur = m.voice.pitch * vs.pitch * reglages.hauteur;
      if (!male) hauteur = Math.min(hauteur, R.MALE_FALLBACK_PITCH * reglages.hauteur);
      const u = new SpeechSynthesisUtterance(dit);
      u.lang = reglages.langue; if (v) u.voice = v;
      u.pitch = Math.max(0.1, Math.min(2, hauteur)); u.rate = Math.max(0.5, Math.min(2, vitesse)); u.volume = m.voice.volume;
      let recu = false;
      u.onstart = () => { if (!vivant()) return; jouerMot(0); plus(() => { if (!recu && vivant()) minuterie(1); }, 900); };
      u.onboundary = (e) => { if (!vivant() || (e.name && e.name !== 'word')) return; const i = mots.findIndex(w => e.charIndex >= w.start && e.charIndex < w.end); if (i > 0) { recu = true; jouerMot(i); } };
      u.onend = fini; u.onerror = fini;
      // Filet : certaines voix ne rendent jamais onend.
      plus(() => { if (vivant() && enCours) fini(); }, Math.max(4000, dit.length * 160 / vitesse));
      synth.speak(u);
    } else minuterie(0);
  }

  /* ElevenLabs : l'audio vient du serveur avec le minutage de chaque caractère ; la bouche se cale dessus, et l'effet
     robot de dessin animé (modulateur en anneau ~42 Hz, mélangé selon « Effet robot ») s'ajoute ici. */
  let sourceEl = null;
  async function direEleven(dit, mode, m, mots, vivant, fini, jouerMot, vitesse) {
    const r = await fetch('api/voix.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify({ texte: dit, mode }) });
    const j = await r.json().catch(() => ({}));
    if (!r.ok || !j.audio) throw new Error(j.erreur || 'HTTP ' + r.status);
    ctxAudio = ctxAudio || new (window.AudioContext || window.webkitAudioContext)();
    if (ctxAudio.state === 'suspended') await ctxAudio.resume();
    const bin = Uint8Array.from(atob(j.audio), c => c.charCodeAt(0));
    const buf = await ctxAudio.decodeAudioData(bin.buffer);
    if (!vivant()) return;
    const c = ctxAudio, src = c.createBufferSource(); src.buffer = buf; src.playbackRate.value = vitesse;
    const mix = Math.max(0, Math.min(1, reglages.robot)), sortie = c.createGain(); sortie.gain.value = m.voice.volume;
    const sec = c.createGain(); sec.gain.value = 1 - mix * 0.7;
    const anneau = c.createGain(); anneau.gain.value = 0;
    const osc = c.createOscillator(); osc.frequency.value = 42; osc.connect(anneau.gain);
    const mouille = c.createGain(); mouille.gain.value = mix;
    const passe = c.createBiquadFilter(); passe.type = 'highpass'; passe.frequency.value = 140;
    src.connect(sec).connect(passe); src.connect(anneau).connect(mouille).connect(passe); passe.connect(sortie).connect(c.destination);
    sourceEl = src;
    src.onended = () => { try { osc.stop(); } catch (e) {} sourceEl = null; fini(); };
    // La bouche : chaque mot à l'instant où ElevenLabs le prononce.
    const a = j.alignement || {}, debuts = a.character_start_times_seconds || [];
    mots.forEach((w, i) => { const t = debuts[w.start]; plus(() => { if (vivant()) jouerMot(i); }, (t != null ? t : i * 0.3) * 1000 / vitesse); });
    osc.start(); src.start();
  }

  function stop() {
    if (sourceEl) { try { sourceEl.stop(); } catch (e) {} sourceEl = null; }
    run++; effacer();
    file.forEach(x => x.res()); file = [];
    if (synth) synth.cancel();
    enCours = false; sequence = false; surVis(null, 'parle');
  }

  /* ---- L'oreille ---- */
  function ecouter({ surBrouillon, surFin, surErreur }) {
    if (!Reco) { surErreur && surErreur('pas de reconnaissance vocale sur ce navigateur'); return null; }
    const r = new Reco();
    r.lang = reglages.langue; r.interimResults = true; r.continuous = true; r.maxAlternatives = 1;
    let final = '', arrete = false, rendu = false;
    r.onresult = (e) => {
      let brouillon = '';
      for (let i = e.resultIndex; i < e.results.length; i++) {
        const t = e.results[i][0].transcript;
        if (e.results[i].isFinal) final += t; else brouillon += t;
      }
      surBrouillon && surBrouillon((final + brouillon).trim());
    };
    r.onerror = (e) => { if (e.error !== 'no-speech' && e.error !== 'aborted') surErreur && surErreur(e.error); };
    r.onend = () => { if (!arrete) { try { r.start(); } catch (x) { rendre(); } return; } rendre(); };
    const rendre = () => { if (rendu) return; rendu = true; surFin && surFin(final.trim()); };
    try { r.start(); } catch (e) { surErreur && surErreur(e.message); return null; }
    return { stop() { arrete = true; try { r.stop(); } catch (e) { rendre(); } setTimeout(rendre, 1500); }, annuler() { arrete = true; rendu = true; try { r.abort(); } catch (e) {} } };
  }

  return {
    regler, dire, stop, bip, debloquer, ecouter, voixFr,
    parle: () => enCours || file.length > 0,
    peutEcouter: !!Reco, peutParler: !!synth,
    surVisemes(f) { surVis = f; },
  };
})();
if (window.speechSynthesis) speechSynthesis.onvoiceschanged = () => {};
