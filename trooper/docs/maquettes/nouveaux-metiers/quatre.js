// Les quatre métiers ajoutés le 29/11/2026 au soir (Sam : « 1 - 2 - 3 - 6 » : animateur réseau, acheteur, responsable
// production, formateur), dans la liste JOBS du générateur du design, avec ses pièces (box, pallet, croissant, check,
// cross, dash, marks, stamp) et sa tenue. Le robot reste celui du design (trooper-robot.js).
module.exports = String.raw`
    // l'animateur réseau est ÂGÉ, avec des lunettes RONDES (Sam, 29/11/2026) : sourcils et touffes gris, une canne
    J(29, 'direction', 'animateur-reseau', 'Animator sieci franczyzowej', 'Animateur réseau', { outfit: ['blazer-navy'], R: [150, 150], L: [22, 180],
      over: () => '<circle cx="76" cy="77" r="16" fill="#9FE7F5" fill-opacity=".22" stroke="' + W + '" stroke-width="3.5"/><circle cx="124" cy="77" r="16" fill="#9FE7F5" fill-opacity=".22" stroke="' + W + '" stroke-width="3.5"/>' +
        '<path d="M92 76 Q100 70 108 76 M60 74 H52 M140 74 H148" fill="none" stroke="' + W + '" stroke-width="3.5" stroke-linecap="round"/>' +
        '<path d="M60 56 Q76 46 92 55 M108 55 Q124 46 140 56" fill="none" stroke="' + I + '" stroke-width="8" stroke-linecap="round"/><path d="M60 56 Q76 46 92 55 M108 55 Q124 46 140 56" fill="none" stroke="#E4E8F5" stroke-width="4.5" stroke-linecap="round"/>' +
        '<path d="M38 40 q-10 -4 -8 -14 q6 6 12 2 q-2 -10 8 -12 q0 8 6 10" fill="#E4E8F5" ' + sw(3) + '/><path d="M162 40 q10 -4 8 -14 q-6 6 -12 2 q2 -10 -8 -12 q0 8 -6 10" fill="#E4E8F5" ' + sw(3) + '/>' +
        '<path d="M22 180 V224 M22 180 Q22 166 34 166 Q42 166 42 174" fill="none" stroke="' + I + '" stroke-width="7" stroke-linecap="round"/><path d="M22 180 V224 M22 180 Q22 166 34 166 Q42 166 42 174" fill="none" stroke="' + KRAFT2 + '" stroke-width="3.5" stroke-linecap="round"/>',
      back: (m) => { const verts = { 2: 4, 1: 3, 0: 2, '-1': 1, '-2': 0 }[m.trend], pins = [[-30, 70], [2, 92], [-18, 118], [12, 54]];
        return '<rect x="-50" y="40" width="80" height="100" rx="6" fill="' + W + '" ' + sw(4) + '/><path d="M-42 120 Q-20 96 -6 106 Q10 116 22 84" fill="none" stroke="#CAD4FF" stroke-width="5" stroke-linecap="round"/>' +
          '<path d="M-36 60 L-4 76 L18 62" fill="none" stroke="#CAD4FF" stroke-width="3" stroke-dasharray="4 4"/>' +
          pins.map(([x, y], i) => '<path d="M' + x + ' ' + (y + 12) + ' Q' + (x - 8) + ' ' + (y + 2) + ' ' + x + ' ' + (y - 6) + ' Q' + (x + 8) + ' ' + (y + 2) + ' ' + x + ' ' + (y + 12) + ' Z" fill="' + (i < verts ? '#2FCB7A' : (m.trend <= -1 ? '#FF5E6C' : '#FF9940')) + '" ' + sw(2.5) + '/><circle cx="' + x + '" cy="' + (y + 1) + '" r="2.6" fill="' + W + '"/>').join(''); },
      front: (m) => '<rect x="140" y="128" width="44" height="56" rx="4" fill="' + KRAFT2 + '" ' + sw(3) + '/><rect x="145" y="135" width="34" height="44" rx="2" fill="' + W + '"/><rect x="154" y="124" width="16" height="8" rx="2" fill="' + STEEL + '" ' + sw(2.5) + '/>' +
        marks(m).split('').map((k, i) => (k === 'v' ? check(152, 144 + i * 11) : k === 'x' ? cross(152, 144 + i * 11) : dash(152, 144 + i * 11)) + '<rect x="160" y="' + (142 + i * 11) + '" width="15" height="3" rx="1.5" fill="#CAD4FF"/>').join('') }),
    J(30, 'direction', 'acheteur', 'Kupiec (centrala zakupów)', "Acheteur (centrale d'achat)", { outfit: ['vest'], R: [176, 136], L: [34, 166],
      back: (m) => pallet(-52, 84) + box(-50, 168, 38, 44, { label: '#FFC933' }) + box(-10, 168, 38, 44, { label: '#CFEFFF' }) + box(-32, 124, 40, 44, { label: '#FFB6D3' }) + (m.trend <= -1 ? box(10, 132, 26, 36, { tape: false, fill: '#E9C9A5' }) : ''),
      front: (m) => { const t = { 2: '−8 %', 1: '−3 %', 0: '0 %', '-1': '+4 %', '-2': '+12 %' }[m.trend], bon = m.trend >= 0;
        return '<path d="M172 112 H220 L232 132 L220 152 H172 Z" fill="' + W + '" ' + sw(3.5) + '/><circle cx="180" cy="132" r="4" fill="' + I + '"/>' +
          '<text x="206" y="137" text-anchor="middle" fill="' + I + '" style="font-family:\'Baloo 2\',sans-serif;font-weight:800;font-size:13px">' + t + '</text>' +
          '<path d="' + (bon ? 'M224 160 V176 M218 170 L224 176 L230 170' : 'M224 176 V160 M218 166 L224 160 L230 166') + '" fill="none" stroke="' + m.color + '" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>' +
          '<rect x="18" y="158" width="26" height="18" rx="3" fill="' + W + '" ' + sw(2.5) + '/><path d="M22 164 H40 M22 170 H34" stroke="#CAD4FF" stroke-width="2.5" stroke-linecap="round"/>'; } }),
    J(31, 'direction', 'responsable-production', 'Kierownik produkcji', 'Responsable production', { hat: 'toque', outfit: ['bib'], R: [150, 172], L: [62, 172],
      back: (m) => { const feu = { 2: '#FFC933', 1: '#FFC933', 0: '#FF9940', '-1': '#FF6B4A', '-2': '#FF5E6C' }[m.trend];
        return '<rect x="160" y="70" width="84" height="154" rx="8" fill="' + DARK + '" ' + sw(4) + '/><rect x="170" y="96" width="64" height="48" rx="6" fill="' + feu + '" ' + sw(3) + '/>' +
          '<path d="M176 110 H228 M176 128 H228" stroke="' + I + '" stroke-width="2" opacity=".35"/><rect x="176" y="80" width="52" height="8" rx="2" fill="' + STEEL + '" ' + sw(2) + '/>' +
          '<circle cx="186" cy="164" r="7" fill="' + STEEL + '" ' + sw(2.5) + '/><circle cx="214" cy="164" r="7" fill="' + STEEL + '" ' + sw(2.5) + '/>' +
          '<text x="202" y="200" text-anchor="middle" fill="' + W + '" style="font-family:\'Baloo 2\',sans-serif;font-weight:800;font-size:12px">' + { 2: '230°', 1: '230°', 0: '225°', '-1': '250°', '-2': '280°' }[m.trend] + '</text>' +
          (m.trend === -2 ? '<path d="M190 62 q-6 -8 0 -16 M210 62 q-6 -8 0 -16" fill="none" stroke="' + DARK + '" stroke-width="3.5" stroke-linecap="round" opacity=".7"/>' : ''); },
      front: (m) => { const c = { 2: DOUGH, 1: DOUGH, 0: '#F2C487', '-1': '#B7743E', '-2': '#6B4A3A' }[m.trend];
        return '<rect x="50" y="176" width="112" height="7" rx="2" fill="' + STEEL2 + '" ' + sw(3) + '/>' + [76, 106, 136].map(x => croissant(x, 172).replace('fill="' + DOUGH + '"', 'fill="' + c + '"')).join(''); } }),
    J(32, 'direction', 'formateur', 'Trener', 'Formateur', { outfit: ['tie', 'lanyard'], R: [170, 124], L: [62, 180],
      back: (m) => '<rect x="170" y="30" width="88" height="76" rx="5" fill="' + W + '" ' + sw(4) + '/><path d="M214 106 V150 M200 150 H228" stroke="' + I + '" stroke-width="4" stroke-linecap="round"/>' +
        croissant(236, 56) + marks(m).split('').map((k, i) => '<text x="178" y="' + (52 + i * 18) + '" fill="' + I + '" style="font-family:\'Baloo 2\',sans-serif;font-weight:800;font-size:11px">' + (i + 1) + '</text>' +
          (k === 'v' ? check(192, 48 + i * 18) : k === 'x' ? cross(192, 48 + i * 18) : dash(192, 48 + i * 18)) + '<rect x="202" y="' + (46 + i * 18) + '" width="16" height="3.5" rx="1.5" fill="#CAD4FF"/>').join(''),
      front: (m) => '<path d="M170 124 L190 84" stroke="' + I + '" stroke-width="4" stroke-linecap="round"/><circle cx="191" cy="82" r="3" fill="#FF5E6C"/>' +
        '<rect x="44" y="170" width="38" height="26" rx="3" fill="#6F8BFF" ' + sw(3) + '/><path d="M63 170 V196" stroke="' + I + '" stroke-width="2.5"/><path d="M49 178 H59 M49 184 H59 M67 178 H77 M67 184 H77" stroke="' + W + '" stroke-width="2" stroke-linecap="round"/>' + stamp(30, 160, m) }),
`;
