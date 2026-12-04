/* Trooper — la voix et l'oreille de Troop.
   Parler : synthèse du navigateur, voix d'homme française si elle existe,
   texte réécrit selon l'accent (standard, ou street) et le volume (chuchote → hurle :
   plus il monte, moins il est poli), bouche synchronisée mot à mot
   (événements « boundary », sinon minuterie) — l'algorithme du design.
   Petits bips de robot de dessin animé (Web Audio) en début et fin de phrase.
   Écouter : reconnaissance vocale du navigateur, en direct. */
window.Voix = (function () {
  const T = () => window.TrooperRobot;
  const synth = window.speechSynthesis || null;
  const Reco = window.SpeechRecognition || window.webkitSpeechRecognition || null;
  const Rec = window.MediaRecorder || null;
  const peutEnregistrer = !!(Rec && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
  const reglages = { nom: '', hauteur: 1, vitesse: 1, bips: 0.5, style: 'standard', langue: 'fr-FR', moteur: 'navigateur', robot: 0.25, elActif: false, ecoute: 'navigateur' };
  let surVis = () => {};          // (visème | null, mode)
  let file = [], enCours = false, run = 0, minuteurs = [];
  let ctxAudio = null, debloque = false, sequence = false;

  function regler(r) { Object.assign(reglages, r); }

  /* La bouche fluide (design v2, 28/11/2026) : la phrase devient une suite de cibles (buildTimeline : phonèmes du
     français, mots liés, accent de fin de groupe), lissées (sampleMouth : coarticulation, anticipation de 35 ms) et
     suivies par un ressort (MouthSpring), à chaque image. L'horloge : le minutage d'ElevenLabs quand il est là, sinon la
     vitesse de la voix recalée sur chaque début de mot (événements « boundary »). */
  const RAIDEUR = { chuchote: 30, parle: 38, crie: 44, hurle: 50 }, ENERGIE = { chuchote: 0.85, parle: 1, crie: 1.08, hurle: 1.15 };
  let bouche = null;
  const fluide = () => !!(T() && T().buildTimeline && T().MouthSpring && window.requestAnimationFrame);
  function boucheDemarrer(dit, mode, vitesse, horloge) {
    const R = T();
    if (bouche) cancelAnimationFrame(bouche.raf);
    const b = { tl: R.buildTimeline(dit), mode, clock: 0, vitesse: vitesse || 1, horloge, sync: null, fini: false, finLe: 0,
      spring: R.MouthSpring(RAIDEUR[mode] || 38), last: performance.now(), k: (R.SPEECH[mode] || R.SPEECH.parle).k };
    const image = (now) => {
      if (bouche !== b) return;
      const dt = Math.max(0, (now - b.last) / 1000); b.last = now;
      const h = b.horloge ? b.horloge() : null;
      if (h != null) b.clock = h;
      else {
        b.clock += dt * 1000 * b.vitesse;
        if (b.sync != null) { const e = b.sync - b.clock; b.clock += e * Math.min(1, dt * 10); if (Math.abs(e) < 4) b.sync = null; }
      }
      b.clock = Math.min(Math.max(0, b.clock), b.tl.duration);
      const p = b.fini ? b.spring.step(R.MOUTH.rest, dt) : b.spring.step(R.sampleMouth(b.tl, b.clock, { energy: ENERGIE[mode] || 1 }), dt);
      surVis(Object.assign({}, p), mode, R.headBob(p, b.k));
      if (b.fini && now - b.finLe > 320) { bouche = null; surVis(null, mode); return; }
      b.raf = requestAnimationFrame(image);
    };
    bouche = b; b.raf = requestAnimationFrame(image);
    return b;
  }
  /** Le navigateur annonce le mot qui commence (caractère n° c du texte dit) : on recale l'horloge dessus. */
  function boucheMot(c) {
    if (!bouche) return;
    const w = bouche.tl.words, i = w.findIndex(x => c >= x.start && c < x.end);
    if (i >= 0) bouche.sync = w[i].t;
  }
  function boucheFinir() { if (bouche && !bouche.fini) { bouche.fini = true; bouche.finLe = performance.now(); } }
  function boucheArreter() { if (bouche) cancelAnimationFrame(bouche.raf); bouche = null; }
  /** L'horloge d'ElevenLabs : l'instant de chaque mot dans l'audio (alignement) ↔ son instant dans la timeline,
   *  interpolés ; rend une fonction (temps de l'audio en ms) → temps de la timeline. */
  function horlogeEleven(tl, debuts, dureeAudioMs) {
    const a = [[0, 0]];
    tl.words.forEach(w => { const s = debuts[w.start]; if (s != null && s * 1000 > a[a.length - 1][0]) a.push([s * 1000, w.t]); });
    a.push([Math.max(dureeAudioMs, a[a.length - 1][0] + 1), tl.duration]);
    return (ms) => {
      let i = 1; while (i < a.length - 1 && a[i][0] < ms) i++;
      const [x0, y0] = a[i - 1], [x1, y1] = a[i];
      return y0 + (y1 - y0) * Math.max(0, Math.min(1, (ms - x0) / Math.max(1, x1 - x0)));
    };
  }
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
    const fini = () => { if (!vivant()) return; effacer(); if (bouche) boucheFinir(); else surVis(null, mode); enCours = false; res(); if (!file.length) { sequence = false; bip('fin'); } suivant(); };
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
      const fl = fluide();
      u.onstart = () => { if (!vivant()) return; if (fl) { boucheDemarrer(dit, mode, vitesse, null); return; } jouerMot(0); plus(() => { if (!recu && vivant()) minuterie(1); }, 900); };
      u.onboundary = (e) => { if (!vivant() || (e.name && e.name !== 'word')) return; if (fl) { boucheMot(e.charIndex); return; } const i = mots.findIndex(w => e.charIndex >= w.start && e.charIndex < w.end); if (i > 0) { recu = true; jouerMot(i); } };
      u.onend = fini; u.onerror = fini;
      // Filet : certaines voix ne rendent jamais onend.
      plus(() => { if (vivant() && enCours) fini(); }, Math.max(4000, dit.length * 160 / vitesse));
      synth.speak(u);
    } else if (fluide()) { const b = boucheDemarrer(dit, mode, vitesse, null); plus(fini, b.tl.duration / vitesse + 120); }
    else minuterie(0);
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
    if (fluide()) {
      const tl = T().buildTimeline(dit), h = horlogeEleven(tl, debuts, buf.duration * 1000);
      const debut = c.currentTime + 0.01;
      boucheDemarrer(dit, mode, vitesse, () => h(Math.max(0, (c.currentTime - debut) * 1000 * vitesse)));
      osc.start(debut); src.start(debut);
      return;
    }
    mots.forEach((w, i) => { const t = debuts[w.start]; plus(() => { if (vivant()) jouerMot(i); }, (t != null ? t : i * 0.3) * 1000 / vitesse); });
    osc.start(); src.start();
  }

  function stop() {
    boucheArreter();
    if (sourceEl) { try { sourceEl.stop(); } catch (e) {} sourceEl = null; }
    run++; effacer();
    file.forEach(x => x.res()); file = [];
    if (synth) synth.cancel();
    enCours = false; sequence = false; surVis(null, 'parle');
  }

  /* ---- L'oreille ---- */
  /* ElevenLabs Scribe (28/11/2026) : le téléphone enregistre (MediaRecorder), le serveur fait transcrire (api/ecoute.php).
     Pas de texte en direct : « je t'écoute » quand le son passe (le mode mains libres s'en sert pour finir au silence),
     puis « je transcris… ». En panne, surErreur(…, true) : la page repasse sur la reconnaissance du téléphone. */
  function ecouterScribe({ surBrouillon, surFin, surErreur }) {
    let flux = null, rec = null, morceaux = [], arrete = false, annule = false, rendu = false, ctx = null, minut = null;
    const rendre = (t) => { if (rendu) return; rendu = true; surFin && surFin(t); };
    const couper = () => { clearInterval(minut); try { if (flux) flux.getTracks().forEach(t => t.stop()); } catch (e) {} try { if (ctx) ctx.close(); } catch (e) {} };
    navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true } }).then(f => {
      flux = f;
      if (arrete) { couper(); rendre(''); return; }
      const types = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/webm', 'audio/ogg;codecs=opus'];
      const type = types.find(t => Rec.isTypeSupported && Rec.isTypeSupported(t)) || '';
      rec = new Rec(f, type ? { mimeType: type } : undefined);
      rec.ondataavailable = e => { if (e.data && e.data.size) morceaux.push(e.data); };
      rec.onstop = async () => {
        couper();
        if (annule) return;
        const blob = new Blob(morceaux, { type: (rec.mimeType || type || 'audio/webm') });
        if (blob.size < 1500) { rendre(''); return; }
        if (surBrouillon) surBrouillon('je transcris…', true);
        try {
          const r = await fetch('api/ecoute.php', { method: 'POST', headers: { 'Content-Type': blob.type, 'X-Trooper': '1' }, body: blob });
          const j = await r.json().catch(() => ({}));
          if (!r.ok) throw new Error(j.erreur || 'HTTP ' + r.status);
          rendre((j.texte || '').trim());
        } catch (x) { if (rendu) return; rendu = true; if (surErreur) surErreur('dictée : ' + x.message, true); }
      };
      rec.start(250);
      try {
        ctx = new (window.AudioContext || window.webkitAudioContext)();
        const an = ctx.createAnalyser(); an.fftSize = 512; ctx.createMediaStreamSource(f).connect(an);
        const buf = new Uint8Array(an.fftSize);
        minut = setInterval(() => { an.getByteTimeDomainData(buf); let m = 0; for (const v of buf) m = Math.max(m, Math.abs(v - 128)); if (m > 14 && surBrouillon) surBrouillon('je t\'écoute…', true); }, 150);
      } catch (e) { /* pas de mesure du son : tant pis pour le mode mains libres */ }
    }).catch(e => { if (rendu) return; rendu = true; if (surErreur) surErreur(e && e.name === 'NotAllowedError' ? 'not-allowed' : 'micro : ' + ((e && e.message) || e), true); });
    return {
      stop() { arrete = true; if (rec && rec.state !== 'inactive') rec.stop(); },
      annuler() { annule = true; arrete = true; rendu = true; if (rec && rec.state !== 'inactive') rec.stop(); else couper(); },
    };
  }

  function ecouter(o) {
    if (reglages.ecoute === 'scribe' && peutEnregistrer) return ecouterScribe(o);
    return ecouterNavigateur(o);
  }

  function ecouterNavigateur({ surBrouillon, surFin, surErreur }) {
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
    peutEcouter: !!Reco || peutEnregistrer, peutParler: !!synth,
    surVisemes(f) { surVis = f; },
    fluide,
  };
})();
if (window.speechSynthesis) speechSynthesis.onvoiceschanged = () => {};
