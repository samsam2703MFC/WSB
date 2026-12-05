/* Trooper ("Troop") — robot + bibliothèque d'émotions.
   Agnostique du framework : TrooperRobot.svg(id) renvoie une chaîne SVG.
   Style : robot blanc cerné marine, écran marine, accent coloré par humeur (TONES). */
(function (root) {
  // Jetons remplacés au rendu : %A% accent d'humeur, %P% rouge chaud, %I% encre marine, %B% encre (extras), %S% blanc, %L% lilas
  const P = '%P%', A = '%A%', I = '%I%', B = '%B%', S = '%S%', L = '%L%';
  const INK = '#1B1F4B';
  const TONES = {
    calme:     { label: 'Calme',     bg: '#CAD4FF', accent: '#FFC933' },
    ecoute:    { label: 'Écoute',    bg: '#BEEAF0', accent: '#4FE0EC' },
    soleil:    { label: 'Soleil',    bg: '#FFE6A3', accent: '#FFC933' },
    reflexion: { label: 'Réflexion', bg: '#E0D4FF', accent: '#B48CFF' },
    travail:   { label: 'Travail',   bg: '#FFD9B8', accent: '#FF9940' },
    surprise:  { label: 'Surprise',  bg: '#FFD6E8', accent: '#FF6FA8' },
    alerte:    { label: 'Alerte',    bg: '#FFD0C8', accent: '#FF6B4A' },
    nuit:      { label: 'Nuit',      bg: '#D9DCF2', accent: '#8E95E0' },
    menthe:    { label: 'Menthe',    bg: '#C8F0DA', accent: '#2FCB7A' }
  };
  const COLORS = { P: '#FF5E6C', I: INK, B: INK, S: '#FFFFFF', L: '#DCE0FA', blush: '#FF9BB5', water: '#9FE7F5', text: INK, textMuted: '#4A4F86', page: '#F6F6FF' };
  const s = (w = 7, c = A) => `fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round"`;
  const both = (f) => f(78) + f(122);
  const star = (cx, cy, R, r, fill) => { let p = []; for (let i = 0; i < 10; i++) { const a = -Math.PI / 2 + i * Math.PI / 5, d = i % 2 ? r : R; p.push((cx + d * Math.cos(a)).toFixed(1) + ' ' + (cy + d * Math.sin(a)).toFixed(1)); } return `<path d="M${p.join(' L')} Z" fill="${fill}"/>`; };
  const heart = (cx, cy, k, fill) => `<path d="M${cx} ${cy + 10 * k} C${cx - 14 * k} ${cy} ${cx - 12 * k} ${cy - 12 * k} ${cx} ${cy - 4 * k} C${cx + 12 * k} ${cy - 12 * k} ${cx + 14 * k} ${cy} ${cx} ${cy + 10 * k} Z" fill="${fill}"/>`;
  const txt = (x, y, t, size, fill) => `<text x="${x}" y="${y}" fill="${fill}" style="font-family:Gotham,sans-serif;font-weight:700;font-size:${size}px">${t}</text>`;

  const EYES = {
    arc: both(c => `<path d="M${c - 12} 86 Q${c} 70 ${c + 12} 86" ${s()}/>`),
    chevron: both(c => `<path d="M${c - 12} 86 L${c} 74 L${c + 12} 86" ${s()}/>`),
    dot: both(c => `<circle cx="${c}" cy="80" r="6.5" fill="${A}"/>`),
    oval: both(c => `<ellipse cx="${c}" cy="80" rx="9" ry="11" fill="${A}"/><circle cx="${c - 3}" cy="75" r="2.6" fill="${S}" opacity=".85"/>`),
    wide: both(c => `<ellipse cx="${c}" cy="80" rx="11" ry="14" fill="${A}"/><circle cx="${c + 4}" cy="74" r="3" fill="${S}"/>`),
    ring: both(c => `<circle cx="${c}" cy="80" r="12" fill="none" stroke="${A}" stroke-width="5"/><circle cx="${c}" cy="80" r="4" fill="${A}"/>`),
    line: both(c => `<path d="M${c - 10} 84 L${c + 10} 84" ${s()}/>`),
    squint: `<path d="M68 72 L86 80 L68 88" ${s()}/><path d="M132 72 L114 80 L132 88" ${s()}/>`,
    heart: both(c => heart(c, 80, 1, A)),
    star: both(c => star(c, 80, 13, 5.5, A)),
    x: both(c => `<path d="M${c - 8} 72 L${c + 8} 88 M${c + 8} 72 L${c - 8} 88" ${s(6)}/>`),
    lookL: both(c => `<circle cx="${c - 8}" cy="80" r="7" fill="${A}"/>`),
    lookR: both(c => `<circle cx="${c + 8}" cy="80" r="7" fill="${A}"/>`),
    lookUp: both(c => `<circle cx="${c + 6}" cy="72" r="6.5" fill="${A}"/>`),
    half: both(c => `<path d="M${c - 12} 78 L${c + 12} 78" ${s(5)}/><path d="M${c - 10} 78 A10 10 0 0 0 ${c + 10} 78 Z" fill="${A}"/>`),
    wink: `<path d="M66 86 Q78 70 90 86" ${s()}/><ellipse cx="122" cy="80" rx="9" ry="11" fill="${A}"/>`,
    angry: `<path d="M66 68 L88 76" ${s()}/><path d="M134 68 L112 76" ${s()}/>` + both(c => `<circle cx="${c}" cy="87" r="6" fill="${A}"/>`),
    sad: `<path d="M66 76 L88 68" ${s()}/><path d="M134 76 L112 68" ${s()}/>` + both(c => `<circle cx="${c}" cy="86" r="6" fill="${A}"/>`),
    uneven: `<ellipse cx="78" cy="82" rx="9" ry="11" fill="${A}"/><circle cx="122" cy="84" r="5" fill="${A}"/><path d="M112 66 L134 70" ${s(5)}/>`,
    cryU: both(c => `<path d="M${c - 12} 78 Q${c} 92 ${c + 12} 78" ${s()}/>`),
    loading: both(c => `<circle cx="${c - 11}" cy="80" r="4.5" fill="${A}"/><circle cx="${c}" cy="80" r="4.5" fill="${A}" opacity=".6"/><circle cx="${c + 11}" cy="80" r="4.5" fill="${A}" opacity=".3"/>`),
    narrow: both(c => `<path d="M${c - 12} 80 L${c + 12} 80" ${s(4)}/><circle cx="${c - 3}" cy="85" r="3.5" fill="${A}"/>`),
    square: both(c => `<rect x="${c - 8}" y="72" width="16" height="16" rx="2" fill="${A}"/>`),
    spiral: both(c => `<path d="M${c} 80 m-3 0 a3 3 0 1 1 6 0 a6 6 0 1 1 -12 0 a9 9 0 1 1 18 0" ${s(3.5)}/>`)
  };
  const MOUTHS = {
    smile: `<path d="M86 102 Q100 114 114 102" ${s()}/>`,
    big: `<path d="M84 100 Q100 118 116 100 Z" fill="${A}" stroke="${A}" stroke-width="4" stroke-linejoin="round"/>`,
    open: `<ellipse cx="100" cy="106" rx="11" ry="7" fill="${A}"/>`,
    talkO: `<ellipse cx="100" cy="106" rx="7" ry="9" fill="${A}"/>`,
    o: `<circle cx="100" cy="108" r="5" fill="none" stroke="${A}" stroke-width="4"/>`,
    flat: `<path d="M88 106 L112 106" ${s()}/>`,
    small: `<path d="M94 106 L106 106" ${s()}/>`,
    tilt: `<path d="M90 106 L112 102" ${s()}/>`,
    frown: `<path d="M86 112 Q100 100 114 112" ${s()}/>`,
    zigzag: `<path d="M84 108 L92 102 L100 108 L108 102 L116 108" ${s(5)}/>`,
    wavy: `<path d="M84 106 Q89 100 94 106 Q99 112 104 106 Q109 100 114 106" ${s(5)}/>`,
    smirk: `<path d="M88 106 Q104 108 114 98" ${s()}/>`,
    tongue: `<path d="M84 100 Q100 118 116 100 Z" fill="${A}" stroke="${A}" stroke-width="4" stroke-linejoin="round"/><ellipse cx="106" cy="110" rx="5" ry="4" fill="${P}"/>`,
    grimace: `<rect x="84" y="100" width="32" height="13" rx="4" fill="${A}"/><path d="M92 100 V113 M100 100 V113 M108 100 V113" stroke="${I}" stroke-width="2"/>`,
    cat: `<path d="M86 102 Q93 110 100 102 Q107 110 114 102" ${s(5)}/>`,
    yawn: `<ellipse cx="100" cy="108" rx="9" ry="12" fill="${A}"/>`,
    none: ''
  };
  const ARMS = {
    down: { L: 'M62 162 Q44 174 48 192', R: 'M138 162 Q156 174 152 192' },
    wave: { L: 'M62 162 Q44 174 48 192', R: 'M138 160 Q162 144 160 118' },
    up: { L: 'M62 160 Q42 150 36 132', R: 'M138 160 Q158 150 164 132' },
    cheer: { L: 'M62 158 Q40 140 44 108', R: 'M138 158 Q160 140 156 108' },
    shrug: { L: 'M62 162 Q40 162 30 146', R: 'M138 162 Q160 162 170 146' },
    hips: { L: 'M62 156 Q36 166 60 186', R: 'M138 156 Q164 166 140 186' },
    point: { L: 'M62 162 Q44 174 48 192', R: 'M138 160 Q160 158 182 150' },
    chin: { L: 'M62 162 Q44 174 48 192', R: 'M138 160 Q158 150 130 134', front: 'R' },
    face: { L: 'M62 162 Q44 174 48 192', R: 'M138 158 Q152 122 126 96', front: 'R' },
    thumbs: { L: 'M62 162 Q44 174 48 192', R: 'M138 160 Q158 150 160 130', thumb: true },
    salute: { L: 'M62 162 Q44 174 48 192', R: 'M138 156 Q174 130 162 62' },
    whisper: { L: 'M62 162 Q44 174 48 192', R: 'M138 160 Q162 140 142 110', front: 'R' },
    hug: { L: 'M62 160 Q86 178 112 166', R: 'M138 160 Q114 178 88 166', front: 'LR' }
  };
  const EXTRAS = {
    thought: `<circle cx="160" cy="32" r="4" fill="${S}" stroke="${I}" stroke-width="3"/><circle cx="172" cy="20" r="6" fill="${S}" stroke="${I}" stroke-width="3"/><circle cx="187" cy="8" r="8.5" fill="${S}" stroke="${I}" stroke-width="3"/>`,
    rays: `<path d="M84 4 L90 9 M116 4 L110 9 M80 15 L88 15 M120 15 L112 15" fill="none" stroke="${A}" stroke-width="3.5" stroke-linecap="round"/>`,
    rings: `<circle cx="100" cy="13" r="13" fill="none" stroke="${A}" stroke-width="2.5" opacity=".7"/><circle cx="100" cy="13" r="19" fill="none" stroke="${A}" stroke-width="2" opacity=".35"/>`,
    zzz: txt(160, 36, 'z', 22, B) + txt(177, 18, 'z', 15, B),
    zzzBig: txt(152, 40, 'Z', 28, B) + txt(174, 20, 'z', 20, B) + txt(190, 4, 'z', 14, B),
    bang: txt(170, 42, '!', 32, P),
    bang2: txt(162, 42, '!!', 32, P),
    question: txt(166, 42, '?', 32, B),
    sparkle: star(176, 34, 11, 4, A),
    sparkles: star(176, 34, 11, 4, A) + star(22, 30, 8, 3, A),
    sweat: `<path d="M164 42 Q173 56 164 62 Q155 56 164 42 Z" fill="#9FE7F5" stroke="${I}" stroke-width="2.5"/>`,
    tears: `<path d="M70 92 Q66 104 70 110 Q74 104 70 92 Z M130 92 Q126 104 130 110 Q134 104 130 92 Z" fill="#9FE7F5"/>`,
    hearts: heart(178, 30, 0.9, P) + heart(24, 40, 0.6, P),
    note: `<circle cx="168" cy="44" r="6" fill="${B}"/><path d="M174 44 V18 L188 22 V30" fill="none" stroke="${B}" stroke-width="3.5" stroke-linecap="round"/>`,
    bolt: `<path d="M178 14 L164 38 L176 38 L168 58 L190 30 L178 30 L186 14 Z" fill="${P}"/>`,
    gear: `<circle cx="176" cy="32" r="11" fill="none" stroke="${B}" stroke-width="7" stroke-dasharray="4.5 3.2"/><circle cx="176" cy="32" r="4" fill="${B}"/>`,
    check: `<circle cx="176" cy="32" r="13" fill="${P}"/><path d="M170 32 L175 37 L183 27" fill="none" stroke="${S}" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>`,
    blush: `<ellipse cx="62" cy="100" rx="7" ry="4" fill="${A}" opacity=".5"/><ellipse cx="138" cy="100" rx="7" ry="4" fill="${A}" opacity=".5"/>`,
    steam: `<path d="M40 30 Q32 20 40 10 M30 40 Q22 30 28 20 M160 30 Q168 20 160 10 M170 40 Q178 30 172 20" fill="none" stroke="${B}" stroke-width="4" stroke-linecap="round"/>`,
    bulb: `<circle cx="178" cy="28" r="12" fill="${A}" stroke="${B}" stroke-width="2.5"/><rect x="173" y="40" width="10" height="8" rx="2" fill="${B}"/><path d="M178 6 V2 M196 28 H200 M193 13 L196 10" stroke="${B}" stroke-width="3" stroke-linecap="round"/>`,
    waves: `<path d="M8 72 Q2 86 8 100 M196 72 Q202 86 196 100" fill="none" stroke="${B}" stroke-width="4" stroke-linecap="round"/><path d="M-2 64 Q-10 86 -2 108 M206 64 Q214 86 206 108" fill="none" stroke="${B}" stroke-width="3" stroke-linecap="round" opacity=".5"/>`,
    confetti: `<rect x="20" y="20" width="8" height="5" rx="1" fill="${P}" transform="rotate(25 24 22)"/><rect x="170" y="16" width="8" height="5" rx="1" fill="${A}" transform="rotate(-30 174 18)"/><rect x="184" y="48" width="7" height="4" rx="1" fill="${B}" transform="rotate(40 187 50)"/><rect x="6" y="52" width="7" height="4" rx="1" fill="${A}" transform="rotate(-20 9 54)"/><circle cx="40" cy="8" r="3" fill="${B}"/><circle cx="156" cy="4" r="3" fill="${P}"/>`,
    battery: `<rect x="164" y="22" width="24" height="13" rx="3" fill="none" stroke="${B}" stroke-width="2.5"/><rect x="188" y="26" width="3" height="5" rx="1" fill="${B}"/><rect x="167" y="25" width="5" height="7" rx="1" fill="${P}"/>`,
    signal: `<path d="M166 28 A12 12 0 1 1 178 42" fill="none" stroke="${B}" stroke-width="4" stroke-linecap="round"/><path d="M160 22 L166 30 L174 26" fill="none" stroke="${B}" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>`,
    loupe: `<circle cx="190" cy="142" r="10" fill="${S}" stroke="${B}" stroke-width="4"/><path d="M197 149 L205 157" stroke="${B}" stroke-width="5" stroke-linecap="round"/>`,
    code: txt(156, 36, '&lt;/&gt;', 20, B),
    shield: `<path d="M176 14 L192 20 V32 Q192 44 176 52 Q160 44 160 32 V20 Z" fill="${P}"/>` + txt(172, 41, '!', 20, S),
    subagents: [[162, 14], [182, 30], [160, 44]].map(([x, y]) => `<rect x="${x}" y="${y}" width="16" height="13" rx="4" fill="${P}"/><circle cx="${x + 5}" cy="${y + 6.5}" r="1.8" fill="${A}"/><circle cx="${x + 11}" cy="${y + 6.5}" r="1.8" fill="${A}"/>`).join(''),
    ellipsis: `<circle cx="162" cy="34" r="4" fill="${B}"/><circle cx="175" cy="34" r="4" fill="${B}" opacity=".6"/><circle cx="188" cy="34" r="4" fill="${B}" opacity=".3"/>`,
    bookmark: `<path d="M168 14 H186 V46 L177 38 L168 46 Z" fill="${P}"/>`,
    rocket: `<path d="M176 6 Q190 20 184 40 L168 40 Q162 20 176 6 Z" fill="${P}"/><circle cx="176" cy="22" r="4" fill="${A}"/><path d="M172 42 Q176 58 180 42 Z" fill="${A}"/>`,
    doc: `<rect x="164" y="12" width="24" height="30" rx="3" fill="${S}" stroke="${B}" stroke-width="2.5"/><path d="M169 21 H183 M169 27 H183 M169 33 H178" stroke="${B}" stroke-width="2"/>`,
    moon: `<path d="M184 12 A16 16 0 1 0 192 40 A12 12 0 1 1 184 12 Z" fill="${A}" stroke="${B}" stroke-width="2"/>`,
    wifiOff: `<path d="M162 34 Q176 22 190 34 M167 40 Q176 32 185 40" fill="none" stroke="${B}" stroke-width="3.5" stroke-linecap="round"/><circle cx="176" cy="46" r="3" fill="${B}"/><path d="M164 20 L190 50" stroke="${P}" stroke-width="4" stroke-linecap="round"/>`,
    shout: `<path d="M176 94 L194 88 M178 108 L198 108 M176 122 L192 130 M24 94 L6 88 M22 108 L2 108 M24 122 L8 130" fill="none" stroke="${B}" stroke-width="4" stroke-linecap="round"/>`,
    shoutBig: `<path d="M176 88 L200 76 M180 104 L208 102 M178 120 L204 132 M172 134 L190 152 M24 88 L0 76 M20 104 L-8 102 M22 120 L-4 132 M28 134 L10 152" fill="none" stroke="${P}" stroke-width="5" stroke-linecap="round"/>`,
    whisper: `<path d="M150 112 Q158 106 166 112 M156 124 Q164 118 172 124" fill="none" stroke="${B}" stroke-width="2.5" stroke-linecap="round" opacity=".6"/>`,
    dizzy: star(26, 26, 7, 3, B) + star(176, 20, 7, 3, B) + star(186, 50, 5, 2, B)
  };

  const GROUPS = [
    { id: 'humeur', label: 'Bonne humeur' }, { id: 'travail', label: 'Au travail' }, { id: 'attention', label: 'Attention' },
    { id: 'durs', label: 'Coups durs' }, { id: 'repos', label: 'Repos' }, { id: 'fun', label: 'Pour rire' },
    { id: 'reactions', label: 'Réactions' }, { id: 'systeme', label: 'États système' }, { id: 'perso', label: 'Personnalité' }
  ];
  // id, libellé, groupe, yeux, bouche, bras, extras, options, déclencheur, réplique type
  const E = (id, label, group, eyes, mouth, arms, extras, opt, trigger, line) => Object.assign({ id, label, group, eyes, mouth, arms, extras, trigger, line }, opt || {});
  const EMOTIONS = [
    E('content', 'Content', 'humeur', 'arc', 'smile', 'down', [], 0, 'État par défaut en conversation', "Je suis là, chef."),
    E('joyeux', 'Joyeux', 'humeur', 'arc', 'big', 'down', ['sparkle'], 0, 'Bonne nouvelle, test au vert', "Ça, c'est une bonne nouvelle !"),
    E('rire', 'Rire', 'humeur', 'squint', 'open', 'down', [], 0, "L'utilisateur fait une blague", "Ha ha ! Mes circuits rigolent."),
    E('salut', 'Salut', 'humeur', 'arc', 'big', 'wave', [], 0, "Ouverture de l'app", "Salut chef ! On construit quoi ?"),
    E('clin-oeil', "Clin d'œil", 'humeur', 'wink', 'smirk', 'down', [], 0, "Trait d'humour, astuce", "Petit secret entre nous."),
    E('amoureux', 'Touché', 'humeur', 'heart', 'smile', 'hug', ['hearts'], 0, "L'utilisateur le félicite", "Oh, ça me chauffe les boulons !"),
    E('fier', 'Fier', 'humeur', 'chevron', 'big', 'hips', ['sparkle'], 0, 'Audit ou livrable terminé', "Et voilà le travail !"),
    E('cool', 'Cool', 'humeur', 'half', 'smirk', 'hips', [], 0, 'Tout est sous contrôle', "Tranquille, je gère."),
    E('reconnaissant', 'Reconnaissant', 'humeur', 'arc', 'cat', 'down', ['blush'], 0, "L'utilisateur dit merci", "Avec plaisir, chef."),
    E('emerveille', 'Émerveillé', 'humeur', 'star', 'o', 'up', ['sparkles'], 0, 'Découvre un code très propre', "Wouah, c'est beau ça !"),
    E('ecoute', 'Écoute', 'travail', 'oval', 'small', 'down', ['waves'], 0, 'Micro ouvert', "Je t'écoute…"),
    E('parle-a', 'Parle · A', 'travail', 'oval', 'open', 'down', [], { lipsync: true }, 'Lip-sync : voyelle ouverte', ''),
    E('parle-o', 'Parle · O', 'travail', 'oval', 'talkO', 'down', [], { lipsync: true }, 'Lip-sync : voyelle ronde', ''),
    E('parle-m', 'Parle · M', 'travail', 'oval', 'flat', 'down', [], { lipsync: true }, 'Lip-sync : bouche fermée', ''),
    E('reflechit', 'Réfléchit', 'travail', 'lookUp', 'tilt', 'chin', ['thought'], 0, 'Le modèle raisonne', "Hmm, laisse-moi cogiter."),
    E('concentre', 'Concentré', 'travail', 'half', 'flat', 'down', [], 0, 'Sous-agent en cours', "Je suis dans le code."),
    E('calcule', 'Calcule', 'travail', 'loading', 'small', 'down', ['gear'], 0, 'Traitement long (> 10 s)', "Les engrenages tournent…"),
    E('cherche', 'Cherche', 'travail', 'lookR', 'small', 'point', ['loupe'], 0, 'Recherche dans les repos', "Je fouille les repos."),
    E('lit-code', 'Lit le code', 'travail', 'lookL', 'flat', 'down', ['code'], 0, 'Lecture de fichiers', "Je lis ligne par ligne."),
    E('idee', 'Idée', 'travail', 'wide', 'big', 'wave', ['bulb'], { antenna: 'glow' }, "Propose ou enregistre une idée", "J'ai une idée !"),
    E('delegue', 'Délègue', 'travail', 'chevron', 'smile', 'point', ['subagents'], 0, 'Lance des sous-agents', "Escouade, en mission !"),
    E('synchro', 'Synchronise', 'travail', 'dot', 'small', 'down', ['signal'], 0, 'Sync repos / API', "Je synchronise tout."),
    E('attend', 'Attend', 'travail', 'dot', 'flat', 'down', ['ellipsis'], 0, "Attend une réponse de l'utilisateur", "J'attends ton feu vert."),
    E('memorise', 'Mémorise', 'travail', 'arc', 'smile', 'salute', ['bookmark'], 0, 'Écrit dans la mémoire', "C'est noté, gravé dans mes puces."),
    E('mission-ok', 'Mission accomplie', 'travail', 'chevron', 'big', 'cheer', ['check'], 0, 'Tous les sous-agents ont fini', "Mission accomplie !"),
    E('surpris', 'Surpris', 'attention', 'ring', 'o', 'up', [], 0, 'Résultat inattendu', "Oh ! Je ne m'y attendais pas."),
    E('choque', 'Choqué', 'attention', 'ring', 'yawn', 'cheer', ['bang2'], 0, 'Découverte grave', "Quoi ?! Tu as vu ça ?"),
    E('curieux', 'Curieux', 'attention', 'uneven', 'o', 'chin', [], 0, 'Pose une question de précision', "Intéressant… dis-m'en plus."),
    E('confus', 'Confus', 'attention', 'uneven', 'wavy', 'shrug', ['question'], 0, 'Demande ambiguë', "Je n'ai pas tout capté."),
    E('sceptique', 'Sceptique', 'attention', 'uneven', 'flat', 'down', [], 0, 'Doute sur une hypothèse', "Mouais… je vérifie."),
    E('alerte', 'Alerte', 'attention', 'angry', 'zigzag', 'up', ['bang'], { antenna: 'red' }, 'Problème détecté', "Attention, chef !"),
    E('bug', 'Bug trouvé', 'attention', 'angry', 'grimace', 'point', ['bolt'], { antenna: 'red' }, "Erreur dans un repo", "Je tiens un bug !"),
    E('securite', 'Sécurité', 'attention', 'wide', 'grimace', 'up', ['shield'], { antenna: 'red' }, 'Secret ou clé exposé', "Une clé traîne en clair !"),
    E('triste', 'Triste', 'durs', 'sad', 'frown', 'down', [], 0, 'Mauvaise nouvelle', "Ah… dommage."),
    E('pleure', 'Pleure', 'durs', 'cryU', 'wavy', 'down', ['tears'], 0, 'Suppression ou perte de données', "Snif… c'est perdu."),
    E('decu', 'Déçu', 'durs', 'half', 'frown', 'down', [], 0, 'Build ou test en échec', "Raté, on réessaie."),
    E('inquiet', 'Inquiet', 'durs', 'sad', 'wavy', 'down', ['sweat'], 0, 'Risque identifié', "Ça m'inquiète un peu."),
    E('gene', 'Gêné', 'durs', 'arc', 'wavy', 'down', ['blush', 'sweat'], 0, "Il s'est trompé, petite erreur", "Oups, pardon chef."),
    E('frustre', 'Frustré', 'durs', 'angry', 'flat', 'hips', ['steam'], 0, 'Même erreur répétée', "Grr, encore elle."),
    E('fache', 'Fâché', 'durs', 'angry', 'grimace', 'hips', ['steam'], { antenna: 'red' }, 'Quota ou accès refusé', "Accès refusé, ça m'énerve."),
    E('epuise', 'Épuisé', 'durs', 'half', 'open', 'down', ['sweat'], { dim: true }, 'Très longue tâche', "Pfiou… presque fini."),
    E('erreur', 'En erreur', 'durs', 'x', 'wavy', 'down', [], { antenna: 'red' }, 'API hors ligne, crash', "Système en panne…"),
    E('desole', 'Désolé', 'durs', 'sad', 'small', 'face', [], 0, 'Doit annoncer un échec', "Je suis désolé."),
    E('etourdi', 'Étourdi', 'durs', 'spiral', 'wavy', 'shrug', ['dizzy'], 0, 'Trop de requêtes / rate limit', "La tête me tourne."),
    E('veille', 'En veille', 'repos', 'line', 'small', 'down', ['zzz'], 0, 'Inactif > 2 min', ""),
    E('baille', 'Bâille', 'repos', 'line', 'yawn', 'cheer', [], 0, 'Passage en veille', "Aaah… petite pause."),
    E('dort', 'Dort', 'repos', 'line', 'none', 'down', ['zzzBig'], { dim: true }, 'Inactif > 15 min', ""),
    E('batterie', 'Batterie faible', 'repos', 'half', 'flat', 'down', ['battery'], { dim: true }, 'Batterie < 15 % / crédits API bas', "Il me faut du jus."),
    E('reveil', 'Réveil', 'repos', 'dot', 'o', 'up', ['sparkle'], 0, 'Sortie de veille', "Hop, je suis réveillé !"),
    E('zen', 'Zen', 'repos', 'cryU', 'smile', 'down', [], 0, 'Rien à signaler', "Tout est calme."),
    E('danse', 'Danse', 'fun', 'arc', 'big', 'cheer', ['note'], 0, 'Fin de journée réussie', "C'est la fête du code !"),
    E('chante', 'Chante', 'fun', 'line', 'open', 'wave', ['note'], 0, 'Easter egg', "La la laaa…"),
    E('fete', 'Fête', 'fun', 'star', 'tongue', 'cheer', ['confetti'], 0, 'Mise en prod réussie', "En prod ! Champagne !"),
    E('malicieux', 'Malicieux', 'fun', 'half', 'cat', 'chin', [], 0, 'Suggère un raccourci', "J'ai une combine…"),
    E('haussement', 'Bof', 'fun', 'dot', 'flat', 'shrug', [], 0, 'Question sans réponse claire', "Aucune idée, franchement."),
    E('pouce', 'Pouce levé', 'fun', 'wink', 'smile', 'thumbs', [], 0, 'Validation rapide', "Validé !"),
    E('panique', 'Paniqué', 'attention', 'ring', 'wavy', 'cheer', ['sweat', 'bang'], { antenna: 'red' }, 'Plusieurs services tombent', "Ah ! Tout clignote !"),
    E('mefiant', 'Méfiant', 'attention', 'narrow', 'flat', 'hips', [], 0, 'Dépendance douteuse', "Je ne le sens pas, ce paquet."),
    E('stupefait', 'Stupéfait', 'attention', 'wide', 'yawn', 'down', [], 0, 'Chiffre hors norme', "Attends… vraiment ?"),
    E('vigilant', 'Vigilant', 'attention', 'lookR', 'flat', 'hips', ['shield'], 0, 'Surveillance active', "Je garde un œil."),
    E('vexe', 'Vexé', 'durs', 'half', 'smirk', 'hips', [], 0, 'Réponse rejetée', "Bon. Je refais."),
    E('boude', 'Boude', 'durs', 'lookL', 'frown', 'hug', [], 0, 'Easter egg : ignoré longtemps', "Hmpf."),
    E('honteux', 'Honteux', 'durs', 'cryU', 'small', 'face', ['blush'], 0, 'Grosse erreur de sa part', "J'ai merdé, je corrige."),
    E('nauseeux', 'Barbouillé', 'durs', 'half', 'wavy', 'down', ['sweat'], { dim: true }, 'Code legacy très sale', "Ce code me donne la nausée."),
    E('detective', 'Détective', 'fun', 'narrow', 'smirk', 'point', ['loupe'], 0, 'Enquête sur un bug', "Élémentaire, mon cher chef."),
    E('magicien', 'Magicien', 'fun', 'wink', 'big', 'point', ['sparkles'], 0, 'Refacto automatique', "Et hop, abracadabra !"),
    E('chef-orchestre', "Chef d'orchestre", 'fun', 'line', 'smile', 'cheer', ['note', 'subagents'], 0, 'Coordonne 5+ sous-agents', "Tout le monde en rythme !"),
    E('sportif', 'Sportif', 'fun', 'chevron', 'open', 'cheer', ['sweat'], 0, 'Sprint de tâches', "Allez, on accélère !"),
    E('anniversaire', 'Anniversaire', 'fun', 'arc', 'big', 'hug', ['confetti', 'hearts'], 0, "Date anniversaire d'un repo", "Joyeux anniversaire au repo !"),
    E('robot', 'Mode robot', 'fun', 'square', 'grimace', 'down', [], 0, 'Réponse très technique', "BIP. Analyse terminée. BOUP."),
    E('oui', 'Oui', 'reactions', 'arc', 'smile', 'thumbs', [], 0, 'Confirme', "Oui !"),
    E('non', 'Non', 'reactions', 'lookL', 'flat', 'down', [], 0, 'Refuse ou corrige', "Non, pas comme ça."),
    E('daccord', "D'accord", 'reactions', 'dot', 'smile', 'down', [], 0, 'Accuse réception', "D'accord, je m'y mets."),
    E('peut-etre', 'Peut-être', 'reactions', 'uneven', 'tilt', 'shrug', [], 0, 'Incertitude', "Peut-être bien…"),
    E('hein', 'Hein ?', 'reactions', 'ring', 'tilt', 'down', ['question'], 0, "N'a pas entendu", "Hein ? Tu peux répéter ?"),
    E('bravo', 'Bravo', 'reactions', 'arc', 'big', 'cheer', ['sparkles'], 0, "Félicite l'utilisateur", "Bravo chef !"),
    E('merci', 'Merci', 'reactions', 'cryU', 'cat', 'hug', ['blush'], 0, 'Remercie', "Merci, c'est gentil."),
    E('au-revoir', 'Au revoir', 'reactions', 'arc', 'smile', 'wave', [], 0, "Fermeture de l'app", "À plus tard, chef !"),
    E('bienvenue', 'Bienvenue', 'reactions', 'wide', 'big', 'up', ['sparkle'], 0, 'Premier lancement / repreneur', "Bienvenue dans la troupe !"),
    E('pardon', 'Pardon', 'reactions', 'sad', 'smile', 'chin', [], 0, "Interrompt l'utilisateur", "Pardon, je t'ai coupé."),
    E('connexion', 'Connexion', 'systeme', 'dot', 'o', 'down', ['signal'], 0, "Connexion à une API", "Je me branche…"),
    E('hors-ligne', 'Hors ligne', 'systeme', 'line', 'flat', 'down', ['wifiOff'], { dim: true }, 'Pas de réseau', "Plus de réseau."),
    E('chargement', 'Chargement', 'systeme', 'loading', 'none', 'down', ['ellipsis'], 0, 'Écran de chargement', ""),
    E('mise-a-jour', 'Mise à jour', 'systeme', 'chevron', 'small', 'down', ['signal', 'sparkle'], 0, 'Nouvelle version de Troop', "Je me mets à jour."),
    E('sauvegarde', 'Sauvegarde', 'systeme', 'arc', 'small', 'down', ['bookmark'], 0, 'Backup mémoire', "Sauvegarde faite."),
    E('audit', 'Audit', 'systeme', 'narrow', 'flat', 'point', ['loupe', 'doc'], 0, 'Audit général en cours', "Audit en cours, repo par repo."),
    E('deploiement', 'Déploiement', 'systeme', 'wide', 'big', 'up', ['rocket'], 0, 'Déploiement lancé', "Décollage !"),
    E('rapport', 'Rapport prêt', 'systeme', 'chevron', 'smile', 'point', ['doc'], 0, 'Rapport généré', "Ton rapport est prêt."),
    E('passation', 'Passation', 'systeme', 'arc', 'smile', 'hug', ['doc'], 0, 'Dossier de passation', "Tout est transmis, rien n'est perdu."),
    E('mode-nuit', 'Mode nuit', 'systeme', 'half', 'small', 'down', ['moon'], { dim: true }, 'Après 22 h', "Mode nuit activé."),
    E('quota', 'Quota atteint', 'systeme', 'angry', 'flat', 'down', ['battery'], { antenna: 'red' }, 'Limite API atteinte', "Quota atteint, je patiente."),
    E('conflit-git', 'Conflit Git', 'systeme', 'uneven', 'zigzag', 'shrug', ['bolt'], 0, 'Conflit de merge', "Conflit de merge en vue."),
    E('reveur', 'Rêveur', 'perso', 'lookUp', 'smile', 'chin', ['thought'], 0, 'Brainstorm libre', "Et si on imaginait…"),
    E('timide', 'Timide', 'perso', 'lookL', 'small', 'down', ['blush'], 0, 'Propose sans insister', "Je peux proposer un truc ?"),
    E('sur-de-lui', 'Sûr de lui', 'perso', 'chevron', 'smirk', 'hips', [], 0, 'Recommandation forte', "Fais-moi confiance."),
    E('heroique', 'Héroïque', 'perso', 'wide', 'big', 'salute', ['sparkle'], 0, 'Sauve une prod', "Troop à la rescousse !"),
    E('serieux', 'Sérieux', 'perso', 'dot', 'flat', 'down', [], 0, 'Sujet sensible (argent, juridique)', "Parlons sérieusement."),
    E('nostalgique', 'Nostalgique', 'perso', 'cryU', 'small', 'down', ['thought'], 0, 'Relit un vieux commit', "Ah, le premier commit…"),
    E('philosophe', 'Philosophe', 'perso', 'half', 'tilt', 'chin', ['thought'], 0, "Question d'architecture", "Tout est question de structure."),
    E('gourmand', 'Gourmand', 'perso', 'arc', 'tongue', 'down', [], 0, 'Beaucoup de données à analyser', "Miam, des données !"),
    E('amuse', 'Amusé', 'perso', 'arc', 'smirk', 'down', [], 0, 'Remarque drôle', "Tu me fais rire."),
    E('sarcastique', 'Sarcastique', 'perso', 'half', 'smirk', 'shrug', [], 0, 'Humour réglé haut', "Oh, encore un TODO ? Super."),
    E('determine', 'Déterminé', 'perso', 'angry', 'smile', 'hips', [], 0, 'Tâche difficile acceptée', "On ne lâche rien."),
    E('blase', 'Blasé', 'perso', 'half', 'flat', 'down', [], 0, 'Tâche répétitive', "Encore ? D'accord."),
    E('presse', 'Pressé', 'travail', 'lookR', 'tilt', 'point', ['sweat'], { motion: 'pace' }, 'Deadline proche, tâche urgente', "Vite, vite, on n'a pas le temps !"),
    E('impatient', 'Impatient', 'travail', 'half', 'flat', 'hips', ['ellipsis'], { motion: 'fidget' }, 'Attend une réponse depuis longtemps', "Alors, chef ? J'attends…")
  ];
  /* ---- MOUVEMENTS : appliqués au conteneur du robot (translate en % de sa largeur) ---- */
  const MOTIONS = {
    float:  { label: 'Flotte', animation: 'trooper-float 3.2s ease-in-out infinite', keyframes: '@keyframes trooper-float{0%,100%{transform:translateY(0)}50%{transform:translateY(-4%)}}' },
    pace:   { label: 'Va et vient (pressé)', animation: 'trooper-pace 1.4s ease-in-out infinite', keyframes: '@keyframes trooper-pace{0%,100%{transform:translateX(-35%) rotate(-4deg)}25%{transform:translateX(0) translateY(-3%) rotate(0)}50%{transform:translateX(35%) rotate(4deg)}75%{transform:translateX(0) translateY(-3%) rotate(0)}}' },
    fidget: { label: 'Piétine', animation: 'trooper-fidget 0.5s ease-in-out infinite', keyframes: '@keyframes trooper-fidget{0%,100%{transform:translateX(-5%)}50%{transform:translateX(5%) translateY(-2%)}}' },
    bounce: { label: 'Rebondit', animation: 'trooper-bounce 0.55s cubic-bezier(.3,0,.5,1) infinite alternate', keyframes: '@keyframes trooper-bounce{0%{transform:translateY(0) scaleY(.97)}100%{transform:translateY(-9%) scaleY(1.02)}}' },
    sway:   { label: 'Se dandine', animation: 'trooper-sway 0.8s ease-in-out infinite', keyframes: '@keyframes trooper-sway{0%,100%{transform:translateX(-6%) rotate(-9deg)}50%{transform:translateX(6%) rotate(9deg)}}' },
    shake:  { label: 'Tremble', animation: 'trooper-shake 0.12s linear infinite', keyframes: '@keyframes trooper-shake{0%,100%{transform:translateX(-1.5%)}50%{transform:translateX(1.5%)}}' },
    shakeHard: { label: 'Tremble fort', animation: 'trooper-shakehard 0.08s linear infinite', keyframes: '@keyframes trooper-shakehard{0%,100%{transform:translate(-3%,1%) rotate(-2deg)}50%{transform:translate(3%,-1%) rotate(2deg)}}' },
    shiver: { label: 'Frissonne', animation: 'trooper-shiver 0.05s linear infinite', keyframes: '@keyframes trooper-shiver{0%,100%{transform:translateX(-1%)}50%{transform:translateX(1%)}}' },
    wobble: { label: 'Vacille', animation: 'trooper-wobble 1.1s ease-in-out infinite', keyframes: '@keyframes trooper-wobble{0%,100%{transform:rotate(-8deg)}50%{transform:rotate(8deg)}}' },
    droop:  { label: 'Affaissé', animation: 'trooper-droop 4s ease-in-out infinite', keyframes: '@keyframes trooper-droop{0%,100%{transform:translateY(0)}50%{transform:translateY(3%) scaleY(.98)}}' },
    breathe:{ label: 'Respire (sommeil)', animation: 'trooper-breathe 4s ease-in-out infinite', keyframes: '@keyframes trooper-breathe{0%,100%{transform:scale(1)}50%{transform:scale(1.03)}}' },
    none:   { label: 'Immobile', animation: 'none', keyframes: '' }
  };
  const MOTION_OF = { joyeux: 'bounce', rire: 'bounce', fete: 'bounce', bravo: 'bounce', anniversaire: 'bounce', deploiement: 'bounce', 'mission-ok': 'bounce',
    danse: 'sway', chante: 'sway', 'chef-orchestre': 'sway', sportif: 'pace', etourdi: 'wobble', panique: 'shiver', erreur: 'shiver',
    alerte: 'shake', fache: 'shake', bug: 'shake', choque: 'shakeHard', securite: 'shake', frustre: 'fidget',
    triste: 'droop', epuise: 'droop', decu: 'droop', batterie: 'droop', dort: 'breathe', veille: 'breathe', 'mode-nuit': 'breathe', 'hors-ligne': 'none', robot: 'none' };
  EMOTIONS.forEach(e => { e.motion = e.motion || MOTION_OF[e.id] || 'float'; });
  const TONE_OF_GROUP = { humeur: 'soleil', travail: 'travail', attention: 'surprise', durs: 'alerte', repos: 'nuit', fun: 'menthe', reactions: 'calme', systeme: 'ecoute', perso: 'reflexion' };
  const TONE_OF = { content: 'calme', cool: 'calme', reconnaissant: 'calme', ecoute: 'ecoute', 'parle-a': 'soleil', 'parle-o': 'soleil', 'parle-m': 'soleil',
    reflechit: 'reflexion', cherche: 'reflexion', 'lit-code': 'reflexion', idee: 'soleil', 'mission-ok': 'menthe', memorise: 'calme', synchro: 'ecoute',
    alerte: 'travail', bug: 'alerte', securite: 'alerte', panique: 'alerte', curieux: 'reflexion', confus: 'reflexion', sceptique: 'reflexion',
    inquiet: 'alerte', gene: 'surprise', triste: 'nuit', pleure: 'ecoute', decu: 'nuit', zen: 'menthe', reveil: 'soleil', fier: 'soleil',
    bravo: 'soleil', oui: 'menthe', non: 'alerte', merci: 'surprise', bienvenue: 'soleil', deploiement: 'travail', rapport: 'menthe', passation: 'calme',
    quota: 'alerte', 'conflit-git': 'travail', 'hors-ligne': 'nuit', 'mode-nuit': 'nuit', amoureux: 'surprise', anniversaire: 'surprise', presse: 'travail', impatient: 'travail' };
  const TILT = { ecoute: -7, reflechit: 6, curieux: 8, confus: -8, reveur: 6, timide: -6, hein: 9, 'peut-etre': -6, malicieux: 5, sceptique: -5, philosophe: 6, gene: -5, amoureux: 5, chante: -6, nostalgique: 5, boude: -8 };
  const RAYS = ['surpris', 'alerte', 'choque', 'panique', 'stupefait', 'bienvenue', 'securite', 'bug', 'reveil'];
  const RINGS = ['ecoute', 'connexion', 'synchro', 'vigilant', 'parle-a', 'parle-o', 'parle-m'];
  const STAR = ['fier', 'heroique', 'mission-ok', 'bravo', 'sur-de-lui'];
  EMOTIONS.forEach(e => {
    e.tone = TONE_OF[e.id] || TONE_OF_GROUP[e.group];
    if (TILT[e.id]) e.tilt = TILT[e.id];
    if (STAR.includes(e.id)) e.chest = 'star';
    if (RAYS.includes(e.id)) e.extras = ['rays'].concat(e.extras);
    if (RINGS.includes(e.id)) e.extras = ['rings'].concat(e.extras.filter(x => x !== 'waves'));
  });
  const motionCSS = () => Object.values(MOTIONS).map(m => m.keyframes).join('\n');
  const gi = (g) => GROUPS.findIndex(x => x.id === g);
  EMOTIONS.sort((a, b) => gi(a.group) - gi(b.group));
  GROUPS.forEach((g, i) => { g.pack = 'P' + String(i + 1).padStart(2, '0'); });
  const byId = {}; EMOTIONS.forEach((e, i) => { e.code = 'TRP-' + String(i + 1).padStart(3, '0'); e.pack = GROUPS[gi(e.group)].pack; byId[e.id] = e; });

  /* ---- PAROLE : visèmes × modes de voix ---- */
  const VISEMES = [
    { id: 'rest', label: 'Silence', letters: 'pause, espace' },
    { id: 'A', label: 'A', letters: 'a, à, an, en' }, { id: 'E', label: 'E', letters: 'e, é, è, ê, in' },
    { id: 'I', label: 'I', letters: 'i, y' }, { id: 'O', label: 'O', letters: 'o, au, eau, on' },
    { id: 'U', label: 'U / OU', letters: 'u, ou, oi (début)' }, { id: 'M', label: 'M B P', letters: 'm, b, p' },
    { id: 'F', label: 'F V', letters: 'f, v' }, { id: 'L', label: 'L T D N', letters: 'l, t, d, n' },
    { id: 'S', label: 'S Z CH J', letters: 's, z, c, ç, ch, j, x' }, { id: 'R', label: 'R G K', letters: 'r, g, k, q' },
    { id: 'EU', label: 'EU / E muet', letters: 'eu, œu, e (le, de)' }, { id: 'AN', label: 'AN nasal', letters: 'an, am, en, em' },
    { id: 'ON', label: 'ON nasal', letters: 'on, om' }, { id: 'IN', label: 'IN nasal', letters: 'in, ain, ein, un' },
    { id: 'CH', label: 'CH J', letters: 'ch, j, ge, gi' }
  ];
  function visemeSVG(v, k, cy) {
    const f = (n) => (n * k).toFixed(1), x0 = (w) => (100 - w * k).toFixed(1), x1 = (w) => (100 + w * k).toFixed(1);
    switch (v) {
      case 'A': return `<ellipse cx="100" cy="${cy}" rx="${f(11)}" ry="${f(8)}" fill="${A}"/><ellipse cx="100" cy="${cy + 4 * k}" rx="${f(6)}" ry="${f(3)}" fill="${P}"/>`;
      case 'E': return `<ellipse cx="100" cy="${cy}" rx="${f(13)}" ry="${f(5)}" fill="${A}"/>`;
      case 'I': return `<rect x="${x0(14)}" y="${(cy - 3 * k).toFixed(1)}" width="${f(28)}" height="${f(6)}" rx="${f(3)}" fill="${A}"/>`;
      case 'O': return `<ellipse cx="100" cy="${cy}" rx="${f(7)}" ry="${f(9)}" fill="${A}"/><ellipse cx="100" cy="${cy}" rx="${f(3)}" ry="${f(4.5)}" fill="${I}"/>`;
      case 'U': return `<circle cx="100" cy="${cy}" r="${f(4.5)}" fill="none" stroke="${A}" stroke-width="${f(4)}"/>`;
      case 'M': return `<path d="M${x0(11)} ${cy} L${x1(11)} ${cy}" ${s(Math.max(4, 8 * k))}/>`;
      case 'F': return `<path d="M${x0(11)} ${cy + 2 * k} Q100 ${cy - 2 * k} ${x1(11)} ${cy + 2 * k}" ${s(Math.max(3, 5 * k))}/><rect x="${x0(7)}" y="${(cy - 6 * k).toFixed(1)}" width="${f(14)}" height="${f(4)}" rx="1.5" fill="${S}"/>`;
      case 'L': return `<ellipse cx="100" cy="${cy}" rx="${f(9)}" ry="${f(5)}" fill="${A}"/><ellipse cx="100" cy="${cy - 2 * k}" rx="${f(4)}" ry="${f(2)}" fill="${P}"/>`;
      case 'S': return `<rect x="${x0(12)}" y="${(cy - 4 * k).toFixed(1)}" width="${f(24)}" height="${f(8)}" rx="${f(3)}" fill="${A}"/><path d="M${x0(12)} ${cy} H${x1(12)}" stroke="${I}" stroke-width="1.5"/>`;
      case 'R': return `<rect x="${x0(10)}" y="${(cy - 5 * k).toFixed(1)}" width="${f(20)}" height="${f(10)}" rx="${f(5)}" fill="${A}"/>`;
      default: return `<path d="M${x0(9)} ${cy} L${x1(9)} ${cy}" ${s(Math.max(3, 6 * k))}/>`;
    }
  }
  // Le mode "pressé" se combine à n'importe quelle voix : motion 'pace' + vitesse × 1,3
  const SPEECH = {
    parle:    { id: 'parle', label: 'Parle', politeness: 2, k: 1, cy: 106, eyes: 'oval', arms: 'down', voice: { volume: 0.9, rate: 1.0, pitch: 0.9 }, tone: 'soleil', extras: ['rings'], motion: 'float', shake: 0, note: 'Voix normale. Bouche taille 1.' },
    chuchote: { id: 'chuchote', label: 'Chuchote', politeness: 3, k: 0.55, cy: 108, eyes: 'half', arms: 'whisper', extras: ['whisper'], tone: 'reflexion', tilt: -5, voice: { volume: 0.35, rate: 0.92, pitch: 0.85 }, motion: 'float', shake: 0, note: 'Main près de la bouche, écran atténué, bouche 0,55.' },
    crie:     { id: 'crie', label: 'Crie', politeness: 1, k: 1.35, cy: 104, eyes: 'wide', arms: 'up', extras: ['rays', 'shout'], tone: 'travail', voice: { volume: 1, rate: 1.05, pitch: 1.0 }, motion: 'shake', shake: 1, note: 'Yeux grands, bras levés, traits sonores, bouche 1,35.' },
    hurle:    { id: 'hurle', label: 'Hurle', politeness: 0, k: 1.7, cy: 101, eyes: 'squint', arms: 'cheer', extras: ['shoutBig', 'steam'], antenna: 'red', tone: 'alerte', voice: { volume: 1, rate: 1.1, pitch: 1.1 }, motion: 'shakeHard', shake: 2, note: 'Yeux > <, antenne rouge, vapeur, tremblement, bouche 1,7.' }
  };
  // Plus il monte le volume, moins il est poli. Chuchote = très poli … Hurle = cash (jamais insultant).
  const POLITENESS = [
    { level: 0, label: 'Cash', note: 'Majuscules, phrases coupées, aucune formule.' },
    { level: 1, label: 'Direct', note: 'Impératif, pas de formules, ponctuation forte.' },
    { level: 2, label: 'Poli', note: 'Ton normal.' },
    { level: 3, label: 'Très poli', note: 'Formules de politesse, ponctuation douce.' }
  ];
  const POLITE_OUT = [/,?\s*s'il te pla[iî]t/gi, /,?\s*si tu veux bien/gi, /\bmerci( frère)?\b[ ,]*/gi, /\bpardon[ ,]*/gi, /\bexcuse-moi[ ,]*/gi];
  function rewrite(text, mode, style) {
    const m = SPEECH[mode] || SPEECH.parle, street = style === 'street';
    let t = street ? streetify(text) : (text || '');
    const lvl = m.politeness, addr = street ? 'frérot' : 'chef';
    const G = /^(wesh|salut|hé|oh)\b[ !,]*((frérot|chef)\b)?[ !,.]*/i;
    if (lvl <= 1) POLITE_OUT.forEach(re => { t = t.replace(re, ''); });
    if (lvl === 3) {
      t = t.replace(G, '');
      t = t.replace(/!+/g, '.').replace(/\?/g, ", s'il te plaît ?");
      if (!/s'il te pla/i.test(t)) t = t.replace(/[.\s]*$/, ', si tu veux bien.');
      t = 'Psst, ' + addr + '… ' + t.charAt(0).toLowerCase() + t.slice(1);
    } else if (lvl === 1) {
      t = t.replace(/\.(\s|$)/g, ' !$1').replace(/\?/g, ' ?!');
      t = (street ? 'Wesh ' : 'Hé ') + addr + ' ! ' + t.replace(G, '');
    } else if (lvl === 0) {
      t = t.replace(/[.!]+(\s|$)/g, ' !!$1').replace(/\?/g, ' ?!!');
      t = ('OH ' + addr + ' !! ' + t.replace(G, '') + (street ? ' GROUILLE !' : ' VITE !')).toUpperCase();
    }
    return t.replace(/\s+([!?,.])/g, (s, p) => (p === '!' || p === '?') ? ' ' + p : p).replace(/\s{2,}/g, ' ').trim();
  }
  const SPEECH_PACKS = ['parle', 'chuchote', 'crie', 'hurle'].map((m, i) => ({ mode: m, pack: 'P' + String(GROUPS.length + 1 + i).padStart(2, '0'), label: 'Parole · ' + SPEECH[m].label }));

  // Texte français -> suite de visèmes avec durées (ms, à vitesse 1)
  function visemesFromText(text) {
    const t = (text || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    const out = []; let i = 0;
    const push = (v, d) => { const last = out[out.length - 1]; if (last && last.v === v && v !== 'rest') last.d += d * 0.5; else out.push({ v, d }); };
    while (i < t.length) {
      const two = t.slice(i, i + 2), three = t.slice(i, i + 3);
      if (three === 'eau') { push('O', 110); i += 3; continue; }
      if (two === 'ou') { push('U', 100); i += 2; continue; }
      if (two === 'au' || two === 'on') { push('O', 100); i += 2; continue; }
      if (two === 'an' || two === 'en') { push('A', 100); i += 2; continue; }
      if (two === 'in') { push('E', 90); i += 2; continue; }
      if (two === 'oi') { push('U', 60); push('A', 90); i += 2; continue; }
      if (two === 'ch') { push('S', 80); i += 2; continue; }
      const ch = t[i]; i++;
      if ('a'.includes(ch)) push('A', 100); else if ('e'.includes(ch)) push('E', 80); else if ('iy'.includes(ch)) push('I', 80);
      else if (ch === 'o') push('O', 100); else if (ch === 'u') push('U', 90);
      else if ('mbp'.includes(ch)) push('M', 70); else if ('fv'.includes(ch)) push('F', 70);
      else if ('ltdn'.includes(ch)) push('L', 60); else if ('szcjx'.includes(ch)) push('S', 70);
      else if ('rgkq'.includes(ch)) push('R', 60);
      else if (ch === ' ') push('rest', 50); else if ('.!?;:'.includes(ch)) push('rest', 260); else if (ch === ',') push('rest', 160);
    }
    push('rest', 120);
    return smooth(out);
  }
  // Lissage : fusionne les consonnes très courtes dans la voyelle voisine (évite l'effet haché), garde M/F (lèvres fermées visibles)
  const VOWELS = ['A', 'E', 'I', 'O', 'U'];
  function smooth(seq) {
    const r = [];
    seq.forEach(f => {
      const last = r[r.length - 1];
      if (last && last.v === f.v) { last.d += f.d; return; }
      if (last && ['L', 'R', 'S'].includes(f.v) && f.d <= 70 && VOWELS.includes(last.v)) { last.d += f.d; return; }
      r.push({ v: f.v, d: f.d });
    });
    r.forEach(f => { if (f.v !== 'rest' && f.d < 80) f.d = 80; });
    return r;
  }
  // Découpe en mots avec index de caractères, pour se caler sur les événements 'boundary' de la synthèse vocale
  function words(text) {
    const out = [], re = /\S+/g; let m;
    while ((m = re.exec(text))) { const vis = visemesFromText(m[0]).filter(x => x.v !== 'rest'); out.push({ word: m[0], start: m.index, end: m.index + m[0].length, vis, dur: vis.reduce((n, x) => n + x.d, 0) }); }
    return out;
  }
  /* ---- STYLE DE VOIX ----
     'street' : réécrit le texte (tournures parlées, argot léger) + prosodie posée.
     Le navigateur ne sait pas faire un vrai accent : en production, utiliser une voix TTS dédiée (voir README). */
  const VOICE_STYLES = {
    standard: { label: 'Standard', pitch: 1, rate: 1, brief: 'Français neutre.' },
    street:   { label: 'Street', pitch: 0.9, rate: 1.04, brief: 'Voix masculine jeune, flow posé et chaleureux, accent de banlieue parisienne, finales traînantes, petit grain métallique de robot de dessin animé.' }
  };
  const STREET = [
    [/\bje ne sais pas\b/gi, "j'sais pas"], [/\bje suis\b/gi, 'chuis'], [/\btu es\b/gi, "t'es"], [/\bil y a\b/gi, "y'a"], [/\bil n'y a pas\b/gi, "y'a pas"],
    [/\bn'(\w+) pas\b/gi, '$1 pas'], [/\bne (\w+) pas\b/gi, '$1 pas'], [/\bne (\w+) plus\b/gi, '$1 plus'],
    [/\bje te\b/gi, "j'te"], [/\bje (?=[bcdfgjklmnpqrstvwxz])/gi, "j'"], [/\btu (?=[aeiouéè])/gi, "t'"],
    [/\bsalut\b/gi, 'Wesh'], [/\bchef\b/gi, 'frérot'], [/\bd'accord\b/gi, 'ça marche'], [/\btrès\b/gi, 'grave'], [/\bbeaucoup\b/gi, 'un max'],
    [/\bun problème\b/gi, 'une galère'], [/\ble problème\b/gi, 'la galère'], [/\bsuper\b|\bgénial\b/gi, 'de ouf'], [/\bproblème(s?)\b/gi, 'galère$1'], [/\bmaintenant\b/gi, 'là'], [/\bargent\b/gi, 'thunes'],
    [/\bvraiment\b/gi, 'carrément'], [/\bc'est bon\b/gi, "c'est carré"], [/\bregarde\b/gi, 'check'], [/\bon regarde ensemble\b/gi, 'on check ensemble'],
    [/\bdésolé\b/gi, "dsl, j'avoue"], [/\bmerci\b/gi, 'merci frère'], [/\bvoilà\b/gi, 'et voilà le travail']
  ];
  // Voix d'homme : on choisit une voix française masculine du système ; sinon on grave la voix par défaut
  const MALE_HINTS = /henri|remy|rémy|paul|thomas|jacques|nicolas|antoine|jean|mathieu|fabrice|claude|gérard|gerard|denis|alain|yves|guillaume|male|homme|masculin/i;
  const FEMALE_HINTS = /amélie|amelie|audrey|aurélie|aurelie|marie|julie|denise|eloise|élodie|hortense|virginie|celine|céline|chantal|sylvie|google français|female|femme/i;
  function frenchVoices(list) { return (list || []).filter(v => /^fr/i.test(v.lang)).map(v => ({ v, name: v.name, male: MALE_HINTS.test(v.name) && !FEMALE_HINTS.test(v.name) })); }
  function pickMaleVoice(list) { const fr = frenchVoices(list); const m = fr.filter(x => x.male); const nat = m.find(x => /natural|online|premium|enhanced/i.test(x.name)); return (nat || m[0] || null); }
  const MALE_FALLBACK_PITCH = 0.62; // si aucune voix masculine n'est installée
  function streetify(text) { let t = text || ''; STREET.forEach(([re, to]) => { t = t.replace(re, to); }); return t.replace(/^./, ch => ch.toUpperCase()); }
  // Pour l'audio réel : amplitude 0..1 -> visème (repli quand pas de texte)
  function visemeFromAmplitude(a) { return a < 0.08 ? 'rest' : a < 0.2 ? 'M' : a < 0.35 ? 'E' : a < 0.55 ? 'O' : 'A'; }


  /* =====================================================================
     PAROLE FLUIDE (français)
     1. frenchPhones(texte)   : graphème -> phonème simplifié (règles du français : lettres muettes, nasales, digrammes, liaison des mots)
     2. buildTimeline(texte)  : phonèmes -> clés de bouche datées (ms), mots enchaînés sans fermer la bouche, accent de fin de groupe
     3. sampleMouth(tl, t)    : interpolation Catmull-Rom des paramètres + coarticulation (les consonnes empruntent la forme de la voyelle voisine)
     4. MouthSpring           : ressort critique par paramètre, rendu 60 i/s -> aucune saccade
     ===================================================================== */
  // open: ouverture mâchoire · wide: étirement · round: arrondi des lèvres · teeth: dents · tongue: langue · smile: coins relevés
  const MOUTH = {
    rest: { open: 0.02, wide: 0.45, round: 0.05, teeth: 0, tongue: 0, smile: 0.25 },
    A:  { open: 0.95, wide: 0.62, round: 0.1, teeth: 0.25, tongue: 0.35, smile: 0.15 },
    E:  { open: 0.5, wide: 0.85, round: 0, teeth: 0.7, tongue: 0.15, smile: 0.25 },
    I:  { open: 0.22, wide: 1, round: 0, teeth: 0.95, tongue: 0, smile: 0.45 },
    O:  { open: 0.68, wide: 0.28, round: 0.85, teeth: 0.1, tongue: 0.2, smile: 0 },
    U:  { open: 0.22, wide: 0.08, round: 1, teeth: 0, tongue: 0, smile: 0 },
    EU: { open: 0.42, wide: 0.32, round: 0.6, teeth: 0.2, tongue: 0.1, smile: 0.05 },
    AN: { open: 0.58, wide: 0.45, round: 0.35, teeth: 0.15, tongue: 0.2, smile: 0.05 },
    ON: { open: 0.45, wide: 0.2, round: 0.92, teeth: 0, tongue: 0.1, smile: 0 },
    IN: { open: 0.4, wide: 0.72, round: 0.05, teeth: 0.5, tongue: 0.1, smile: 0.3 },
    M:  { open: 0, wide: 0.48, round: 0.15, teeth: 0, tongue: 0, smile: 0.05, press: 1 },
    F:  { open: 0.1, wide: 0.6, round: 0, teeth: 1, tongue: 0, smile: 0.1 },
    L:  { open: 0.38, wide: 0.55, round: 0.05, teeth: 0.5, tongue: 1, smile: 0.15 },
    S:  { open: 0.14, wide: 0.8, round: 0, teeth: 1, tongue: 0, smile: 0.25 },
    CH: { open: 0.22, wide: 0.3, round: 0.75, teeth: 0.85, tongue: 0, smile: 0 },
    R:  { open: 0.34, wide: 0.45, round: 0.2, teeth: 0.3, tongue: 0.2, smile: 0.1 }
  };
  const KEYS = ['open', 'wide', 'round', 'teeth', 'tongue', 'smile', 'press'];
  // dominance : 1 = la forme s'impose ; < 1 = la consonne garde la forme de la voyelle voisine (coarticulation)
  const DOM = { M: 1, F: 0.9, CH: 0.75, S: 0.45, L: 0.4, R: 0.3 };
  const DUR = { A: 115, E: 95, I: 90, O: 110, U: 95, EU: 85, AN: 130, ON: 125, IN: 120, M: 70, F: 70, L: 50, S: 75, CH: 80, R: 55 };
  const VOWEL_SET = new Set(['A', 'E', 'I', 'O', 'U', 'EU', 'AN', 'ON', 'IN']);

  function mouthSVG(p, k, cy) {
    const g = (key) => p[key] || 0, f = (n) => n.toFixed(1);
    const open = Math.max(0, g('open')), round = g('round');
    const hw = (7 + g('wide') * 11) * (1 - 0.42 * round) * k;           // demi-largeur
    const corner = cy - (g('smile') * 3 - round * 0.8) * k;              // coins
    const up = cy - (1.6 + open * 6.5 + round * 1.5) * k;                // contrôle lèvre sup.
    const lo = cy + (1.6 + open * 14 + round * 2) * k - g('press') * 1 * k; // contrôle lèvre inf.
    const L = 100 - hw, R = 100 + hw;
    let s = `<path d="M${f(L)} ${f(corner)} Q100 ${f(up)} ${f(R)} ${f(corner)} Q100 ${f(lo)} ${f(L)} ${f(corner)} Z" fill="${A}" stroke="${A}" stroke-width="${f(Math.max(2.5, 3.5 * k))}" stroke-linejoin="round"/>`;
    if (open > 0.12) {
      const ihw = hw * (0.72 - 0.1 * round), iup = cy - open * 4.2 * k, ilo = cy + open * 10.5 * k, ic = corner + 0.5 * k;
      const cav = `M${f(100 - ihw)} ${f(ic)} Q100 ${f(iup)} ${f(100 + ihw)} ${f(ic)} Q100 ${f(ilo)} ${f(100 - ihw)} ${f(ic)} Z`;
      const a = Math.min(1, (open - 0.12) / 0.25);
      s += `<path d="${cav}" fill="${P}" opacity="${a.toFixed(2)}"/>`;
      if (g('tongue') > 0.05) s += `<ellipse cx="100" cy="${f(cy + open * 6.5 * k)}" rx="${f(ihw * 0.55)}" ry="${f((1.5 + open * 2.5) * k)}" fill="${COLORS.blush}" opacity="${(a * Math.min(1, g('tongue') * 1.4)).toFixed(2)}"/>`;
    }
    if (g('teeth') > 0.05) {
      const tw = hw * (0.62 - 0.15 * round), th = (1.4 + g('teeth') * 2) * k, ty = (open > 0.12 ? cy - open * 3.2 * k : cy - th / 2);
      s += `<rect x="${f(100 - tw)}" y="${f(ty)}" width="${f(tw * 2)}" height="${f(th)}" rx="${f(th / 2)}" fill="${S}" opacity="${Math.min(1, g('teeth') * 1.2).toFixed(2)}"/>`;
    }
    return s;
  }

  // --- nombres -> lettres (0 à 999 999) pour bien prononcer « 14 repos »
  const U19 = ['zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix', 'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf'];
  const TENS = ['', '', 'vingt', 'trente', 'quarante', 'cinquante', 'soixante', 'soixante', 'quatre-vingt', 'quatre-vingt'];
  function n2w(n) {
    if (n < 20) return U19[n];
    if (n < 100) { const t = Math.floor(n / 10), u = n % 10; if (t === 7 || t === 9) return TENS[t] + (u === 1 && t === 7 ? ' et ' : '-') + U19[10 + u]; return TENS[t] + (u === 0 ? (t === 8 ? 's' : '') : u === 1 && t !== 8 ? ' et un' : '-' + U19[u]); }
    if (n < 1000) { const h = Math.floor(n / 100), r = n % 100; return (h > 1 ? U19[h] + ' ' : '') + 'cent' + (r ? ' ' + n2w(r) : (h > 1 ? 's' : '')); }
    const th = Math.floor(n / 1000), r = n % 1000; return (th > 1 ? n2w(th) + ' ' : '') + 'mille' + (r ? ' ' + n2w(r) : '');
  }
  function normalizeFR(text) {
    return (text || '').replace(/(\d+)\s?%/g, '$1 pour cent').replace(/\d+/g, d => d.length > 6 ? d.split('').map(x => U19[+x]).join(' ') : n2w(+d))
      .replace(/&/g, ' et ').replace(/\bAPI\b/g, 'a pé i').replace(/\bIA\b/g, 'i a').replace(/\bPR\b/g, 'pé ère').replace(/\bPDF\b/g, 'pé dé èf');
  }

  // --- graphème -> phonème simplifié (règles principales du français)
  const isV = (ch) => !!ch && 'aàâeéèêëiîïoôuùûüyœæ'.includes(ch);
  function wordPhones(w) {
    w = w.toLowerCase().replace(/[’']/g, '');
    // lettres finales muettes
    if (w.length > 2) w = w.replace(/(er|ez)$/, 'é').replace(/et$/, 'è').replace(/([^aeiouyéèê])e?s$/, '$1').replace(/es$/, '').replace(/ent$/, w.length > 5 && /(ils|elles)?/.test(w) ? 'e' : 'an');
    w = w.replace(/[tdxzps]$/, (m) => (w.length > 2 ? '' : m)).replace(/e$/, w.length > 2 ? '' : 'e');
    const out = [], push = (v, d) => out.push({ v, d: d || DUR[v] });
    let i = 0;
    while (i < w.length) {
      const c0 = w[i], c1 = w[i + 1] || '', c2 = w[i + 2] || '', nx = w.slice(i, i + 4);
      const nasal = (n) => (c1 === 'n' || c1 === 'm') && !isV(c2) && c2 !== 'n' && c2 !== 'm';
      if (nx.startsWith('eau')) { push('O'); i += 3; continue; }
      if (nx.startsWith('ill') && i > 0) { push('I', 60); i += 3; continue; }
      if (nx.startsWith('ain') || nx.startsWith('ein')) { if (!isV(w[i + 3])) { push('IN'); i += 3; continue; } }
      if (c0 === 'o' && c1 === 'i') { push('U', 45); push('A', 100); i += 2; continue; }
      if (c0 === 'o' && (c1 === 'u' || c1 === 'ù')) { push('U'); i += 2; continue; }
      if (c0 === 'a' && c1 === 'u') { push('O'); i += 2; continue; }
      if ((c0 === 'a' || c0 === 'e') && c1 === 'i') { push('E'); i += 2; continue; }
      if ((c0 === 'e' || c0 === 'œ') && c1 === 'u') { push('EU'); i += 2; continue; }
      if ((c0 === 'a' || c0 === 'e') && nasal()) { push('AN'); i += 2; continue; }
      if (c0 === 'o' && nasal()) { push('ON'); i += 2; continue; }
      if ((c0 === 'i' || c0 === 'u') && nasal()) { push('IN'); i += 2; continue; }
      if (c0 === 'c' && c1 === 'h') { push('CH'); i += 2; continue; }
      if (c0 === 'g' && c1 === 'n') { push('L'); push('I', 40); i += 2; continue; }
      if (c0 === 'p' && c1 === 'h') { push('F'); i += 2; continue; }
      if (c0 === 'q' && c1 === 'u') { push('R'); i += 2; continue; }
      if (c0 === 't' && c1 === 'h') { push('L'); i += 2; continue; }
      if (c0 === c1 && !isV(c0)) { i++; continue; } // consonne double
      i++;
      switch (c0) {
        case 'a': case 'à': case 'â': push('A'); break;
        case 'é': case 'è': case 'ê': case 'ë': push('E'); break;
        case 'e': push(i >= w.length || !isV(w[i]) && i === 1 ? 'EU' : 'E', i >= w.length ? 70 : null); break;
        case 'i': case 'î': case 'ï': case 'y': push('I'); break;
        case 'o': case 'ô': push('O'); break;
        case 'u': case 'ù': case 'û': case 'ü': push('U'); break;
        case 'm': case 'b': case 'p': push('M'); break;
        case 'f': case 'v': push('F'); break;
        case 'l': case 't': case 'd': case 'n': push('L'); break;
        case 's': case 'z': case 'ç': push('S'); break;
        case 'x': push('R', 40); push('S', 60); break;
        case 'j': push('CH'); break;
        case 'g': push(/[eiy]/.test(c1) ? 'CH' : 'R'); break;
        case 'c': push(/[eiy]/.test(c1) ? 'S' : 'R'); break;
        case 'r': case 'k': case 'q': push('R'); break;
        case 'w': push('U', 50); break;
        default: break; // h muet, ponctuation
      }
    }
    return out;
  }
  // Texte -> timeline : [{v, t, d, w}] + index de début de chaque mot (ms, vitesse 1)
  function buildTimeline(text, o) {
    o = o || {};
    const src = normalizeFR(text), keys = [], wordsIdx = [];
    const re = /([^\s.,;:!?…]+)|([.,;:!?…]+)/g; let m, t = 0, wi = 0;
    const rate = o.rate || 1;
    keys.push({ v: 'rest', t: 0, d: 80 }); t = 80;
    // index de mots sur le texte d'origine (pour l'événement 'boundary')
    const orig = []; const ro = /\S+/g; let mo; while ((mo = ro.exec(text || ''))) orig.push({ word: mo[0], start: mo.index, end: mo.index + mo[0].length });
    while ((m = re.exec(src))) {
      if (m[2]) { const p = m[2]; const d = /[.!?…]/.test(p) ? 340 : 190; // accent de fin de groupe : allonge la dernière voyelle
        for (let j = keys.length - 1; j >= 0; j--) if (VOWEL_SET.has(keys[j].v)) { const add = keys[j].d * 0.45; keys[j].d += add; t += add; for (let q = j + 1; q < keys.length; q++) keys[q].t += add; break; }
        keys.push({ v: 'rest', t, d, pause: true }); t += d; continue; }
      const ph = wordPhones(m[1]); if (!ph.length) continue;
      wordsIdx.push({ i: wordsIdx.length, t }); // mots enchaînés : pas de fermeture entre deux mots
      ph.forEach(x => { const d = x.d / rate; keys.push({ v: x.v, t, d, w: wordsIdx.length - 1 }); t += d; });
      wi++;
    }
    keys.push({ v: 'rest', t, d: 160 }); t += 160;
    // map mots d'origine -> temps (même ordre, au mieux)
    const wordTimes = orig.map((w, i) => Object.assign({}, w, { t: (wordsIdx[Math.min(i, wordsIdx.length - 1)] || { t: 0 }).t }));
    return { keys, duration: t, words: wordTimes };
  }
  // cible effective d'une clé (coarticulation avec les voyelles voisines)
  function target(keys, i) {
    const k = keys[i], base = MOUTH[k.v] || MOUTH.rest;
    if (VOWEL_SET.has(k.v) || k.v === 'rest') return base;
    const dom = DOM[k.v] ?? 0.6;
    let n = null; for (let d = 1; d < 4 && !n; d++) { const a = keys[i + d], b = keys[i - d]; if (a && VOWEL_SET.has(a.v)) n = MOUTH[a.v]; else if (b && VOWEL_SET.has(b.v)) n = MOUTH[b.v]; }
    if (!n) return base;
    const r = {}; KEYS.forEach(q => { r[q] = (n[q] || 0) * (1 - dom) + (base[q] || 0) * dom; });
    if (k.v === 'M') r.open = 0; // les lèvres se ferment vraiment
    return r;
  }
  const cr = (p0, p1, p2, p3, u) => { const u2 = u * u, u3 = u2 * u; return 0.5 * ((2 * p1) + (-p0 + p2) * u + (2 * p0 - 5 * p1 + 4 * p2 - p3) * u2 + (-p0 + 3 * p1 - 3 * p2 + p3) * u3); };
  function sampleMouth(tl, t, o) {
    o = o || {}; const K = tl.keys; if (!K.length) return Object.assign({}, MOUTH.rest);
    const ANT = o.anticipation ?? 35; // ms : la bouche prépare le son suivant
    const tt = t + ANT;
    let i = 0; while (i < K.length - 1 && K[i].t + K[i].d * 0.5 <= tt) i++;
    const c = (j) => K[Math.max(0, Math.min(K.length - 1, j))];
    const mid = (j) => c(j).t + c(j).d * 0.5;
    const i1 = Math.max(0, i - 1), i2 = i;
    const span = Math.max(1, mid(i2) - mid(i1)), u = Math.max(0, Math.min(1, (tt - mid(i1)) / span));
    const T0 = target(K, Math.max(0, i1 - 1)), T1 = target(K, i1), T2 = target(K, i2), T3 = target(K, Math.min(K.length - 1, i2 + 1));
    const out = {}; KEYS.forEach(q => { out[q] = Math.max(0, Math.min(1.15, cr(T0[q] || 0, T1[q] || 0, T2[q] || 0, T3[q] || 0, u))); });
    // micro-variation d'énergie par syllabe (vivant, pas mécanique)
    const seg = K[i2]; if (seg && VOWEL_SET.has(seg.v)) out.open *= 0.92 + 0.16 * ((Math.sin(seg.t * 0.013) + 1) / 2);
    out.open *= o.energy ?? 1;
    return out;
  }
  // Ressort critique : suit la cible sans à-coups (rendu par image)
  function MouthSpring(stiffness) {
    const st = { p: Object.assign({}, MOUTH.rest), v: {} }; KEYS.forEach(q => { st.v[q] = 0; st.p[q] = st.p[q] || 0; });
    const w = stiffness || 38; // rad/s
    return {
      step(tgt, dt) { dt = Math.min(dt, 0.05); KEYS.forEach(q => { const x = st.p[q], v = st.v[q], g = tgt[q] || 0; const a = w * w * (g - x) - 2 * w * v; st.v[q] = v + a * dt; st.p[q] = x + st.v[q] * dt; }); return st.p; },
      get value() { return st.p; }
    };
  }
  // Mouvement de tête lié à la parole (hochement léger sur les syllabes ouvertes)
  function headBob(p, k) { return -(p.open || 0) * 1.6 * k; }
  const end = (d) => d.trim().split(/[ ,]+/).slice(-2).map(Number);
  const HAPPY = ['arc', 'chevron', 'heart', 'star', 'wink'];
  function svg(id, o) { return draw(byId[id] || byId.content, o); }
  function speak(mode, viseme, o) {
    const m = SPEECH[mode] || SPEECH.parle; o = o || {};
    return draw(Object.assign({ label: m.label + ' ' + viseme }, m, { eyes: o.blink ? 'line' : m.eyes, mouthRaw: mouthSVG(MOUTH[viseme] || MOUTH.rest, m.k, m.cy), extras: m.extras || [] }), o);
  }
  // Frame fluide : paramètres de bouche continus (sortie de sampleMouth)
  function speakParams(mode, p, o) {
    const m = SPEECH[mode] || SPEECH.parle; o = o || {};
    return draw(Object.assign({ label: m.label }, m, { eyes: o.blink ? 'line' : m.eyes, mouthRaw: mouthSVG(p, m.k, m.cy), extras: m.extras || [] }), o);
  }
  function paint(str, tone) {
    return str.replace(/%A%/g, tone.accent).replace(/%P%/g, COLORS.P).replace(/%I%/g, COLORS.I).replace(/%B%/g, COLORS.B).replace(/%S%/g, COLORS.S).replace(/%L%/g, COLORS.L);
  }
  function draw(e, o) {
    o = o || {};
    const tone = TONES[o.tone || e.tone] || TONES.calme, a = ARMS[e.arms] || ARMS.down, ex = e.extras || [];
    const limb = (d) => `<path d="${d}" fill="none" stroke="${I}" stroke-width="15" stroke-linecap="round" stroke-linejoin="round"/><path d="${d}" fill="none" stroke="${S}" stroke-width="8" stroke-linecap="round" stroke-linejoin="round"/>`;
    const front = a.front || '';
    const back = ['L', 'R'].filter(k => !front.includes(k)).map(k => limb(a[k])).join('');
    const fore = ['L', 'R'].filter(k => front.includes(k)).map(k => limb(a[k])).join('') + (a.thumb ? `<rect x="154" y="104" width="12" height="20" rx="6" fill="${S}" stroke="${I}" stroke-width="3.5"/>` : '');
    const antC = e.antenna === 'red' ? '#FF6B4A' : A;
    const headExtras = ['rays', 'rings'];
    const ant = (e.antenna === 'glow' ? `<circle cx="100" cy="13" r="15" fill="${A}" opacity=".35"/>` : '') + ex.filter(x => headExtras.includes(x)).map(x => EXTRAS[x]).join('') +
      `<line x1="100" y1="36" x2="100" y2="18" stroke="${I}" stroke-width="4" stroke-linecap="round"/><circle cx="100" cy="13" r="7.5" fill="${antC}" stroke="${I}" stroke-width="3.5"/>`;
    const ears = `<rect x="25" y="72" width="16" height="32" rx="7" fill="${L}" stroke="${I}" stroke-width="4"/><rect x="159" y="72" width="16" height="32" rx="7" fill="${L}" stroke="${I}" stroke-width="4"/>`;
    const head = `<rect x="36" y="34" width="128" height="104" rx="36" fill="${S}"/><path d="M40.8 120 H159.2 A36 36 0 0 1 128 138 H72 A36 36 0 0 1 40.8 120 Z" fill="${L}"/><rect x="36" y="34" width="128" height="104" rx="36" fill="none" stroke="${I}" stroke-width="5"/>` +
      `<rect x="50" y="48" width="100" height="66" rx="22" fill="${I}"/><path d="M62 60 Q67 55 76 55" fill="none" stroke="${S}" stroke-width="3.5" stroke-linecap="round" opacity=".35"/>`;
    const onScreen = ['tears'];
    const face = EYES[e.eyes] + (e.mouthRaw != null ? e.mouthRaw : MOUTHS[e.mouth]) + ex.filter(x => onScreen.includes(x)).map(x => EXTRAS[x]).join('');
    const blush = (ex.includes('blush') || HAPPY.includes(e.eyes) && e.mouth !== 'wavy') ? `<ellipse cx="60" cy="127" rx="8" ry="4.5" fill="${COLORS.blush}"/><ellipse cx="140" cy="127" rx="8" ry="4.5" fill="${COLORS.blush}"/>` : '';
    const chest = e.chest === 'star' ? `<circle cx="100" cy="174" r="11" fill="${I}"/>` + star(100, 174, 7, 3, A) : `<circle cx="100" cy="174" r="11" fill="${I}"/><circle cx="100" cy="174" r="5.5" fill="${A}"/>`;
    const body = `<rect x="90" y="134" width="20" height="14" rx="3" fill="${I}"/><rect x="66" y="146" width="68" height="56" rx="24" fill="${S}" stroke="${I}" stroke-width="5"/>` + chest;
    const tilt = o.tilt != null ? o.tilt : (e.tilt || 0);
    const w = o.size ? ` width="${o.size}" height="${Math.round(o.size * 1.12)}"` : ' width="100%" height="100%"';
    const skip = headExtras.concat(onScreen, ['blush', 'waves']);
    const out = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 224"${w} style="overflow:visible;display:block" role="img" aria-label="Troop ${e.label}">` +
      `<ellipse cx="100" cy="216" rx="46" ry="6" fill="${I}" opacity=".13"/>` + back + body +
      `<g transform="translate(0 ${(o.headDy || 0).toFixed(2)}) rotate(${tilt} 100 140)">` + ant + ears + head + `<g transform="translate(100 81) scale(0.86) translate(-100 -85)"${e.dim ? ' opacity=".45"' : ''}>${face}</g>` + blush + `</g>` +
      fore + ex.filter(x => !skip.includes(x)).map(x => EXTRAS[x] || '').join('') + (ex.includes('waves') ? EXTRAS.waves : '') + `</svg>`;
    return paint(out, tone);
  }
  const api = { MOUTH, mouthSVG, speakParams, buildTimeline, sampleMouth, MouthSpring, headBob, wordPhones, normalizeFR, TONES, COLORS, EMOTIONS, GROUPS, EYES, MOUTHS, ARMS, EXTRAS, byId, svg, speak, draw, MOTIONS, motionCSS, VISEMES, SPEECH, SPEECH_PACKS, visemesFromText, visemeFromAmplitude, words, smooth, VOICE_STYLES, streetify, rewrite, POLITENESS, frenchVoices, pickMaleVoice, MALE_FALLBACK_PITCH, visemeSVG };
  root.TrooperRobot = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})(typeof window !== 'undefined' ? window : globalThis);
