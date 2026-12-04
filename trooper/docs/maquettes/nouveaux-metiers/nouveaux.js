// Les deux métiers ajoutés le 29/11/2026 (Sam : « rajouter 2 métiers : Spécialiste Vente et Planogramme et Assistant
// Technique ») : insérés dans la liste JOBS du générateur du design (trooper-metiers.js), avec ses pièces et sa tenue.
// Le robot reste celui du design (trooper-robot.js) ; seuls les accessoires sont nouveaux.
module.exports = String.raw`
    J(27, 'direction', 'specialiste-vente', 'Specjalista ds. sprzedaży i planogramu', 'Spécialiste vente et planogramme', { outfit: ['blazer-mint', 'lanyard'], R: [170, 140], L: [34, 150],
      back: (m) => { const fill = { 2: [1, 1, 1, 1, 1, 1, 1, 1, 1], 1: [1, 1, 1, 1, 1, 0, 1, 1, 1], 0: [1, 0, 1, 1, 1, 0, 1, 1, 0], '-1': [1, 0, 0, 1, 0, 0, 1, 0, 1], '-2': [0, 0, 1, 0, 0, 0, 1, 0, 0] }[m.trend];
        const col = ['#FF6FA8', '#FFC933', '#6F8BFF'];
        return '<rect x="-46" y="96" width="74" height="128" rx="5" fill="' + WOOD + '" ' + sw(4) + '/>' + [126, 162, 198].map(y => '<rect x="-46" y="' + y + '" width="74" height="7" fill="' + KRAFT2 + '" ' + sw(3) + '/>').join('') +
          fill.map((f, i) => { const r = Math.floor(i / 3), c = i % 3, x = -40 + c * 22, y = 104 + r * 36;
            return f ? '<rect x="' + x + '" y="' + y + '" width="17" height="21" rx="3" fill="' + col[c] + '" ' + sw(2.5) + '/><rect x="' + (x + 4) + '" y="' + (y + 6) + '" width="9" height="5" rx="1.5" fill="' + W + '"/>'
              : '<rect x="' + x + '" y="' + (y + 15) + '" width="17" height="6" rx="2" fill="none" stroke="' + I + '" stroke-width="2" stroke-dasharray="3 3" opacity=".5"/>'; }).join(''); },
      front: (m) => { const H = { 2: [12, 20, 30, 42], 1: [14, 20, 24, 32], 0: [22, 24, 22, 23], '-1': [32, 26, 18, 12], '-2': [40, 28, 14, 6] }[m.trend];
        return '<rect x="166" y="112" width="62" height="46" rx="6" fill="' + DARK + '" ' + sw(3.5) + '/><rect x="171" y="117" width="52" height="36" rx="3" fill="#E4E8F5"/>' +
          H.map((h, i) => '<rect x="' + (176 + i * 11) + '" y="' + (149 - h * 0.7) + '" width="7" height="' + (h * 0.7) + '" rx="1.5" fill="' + m.color + '"/>').join('') +
          '<path d="M' + H.map((h, i) => (179.5 + i * 11) + ' ' + (145 - h * 0.7)).join(' L') + '" fill="none" stroke="' + I + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>' +
          (m.trend > 0 ? '<text x="197" y="106" text-anchor="middle" fill="' + I + '" style="font-family:\'Baloo 2\',sans-serif;font-weight:800;font-size:11px">' + (m.trend === 2 ? '+18 %' : '+6 %') + '</text>' : m.trend < 0 ? '<text x="197" y="106" text-anchor="middle" fill="' + I + '" style="font-family:\'Baloo 2\',sans-serif;font-weight:800;font-size:11px">' + (m.trend === -2 ? '−22 %' : '−7 %') + '</text>' : '') +
          '<rect x="22" y="142" width="16" height="20" rx="3" fill="#FFC933" ' + sw(2.5) + '/>'; } }),
    J(28, 'direction', 'assistant-technique', 'Asystent techniczny (piekarnia)', 'Assistant technique (boulangerie)', { hat: 'toque', outfit: ['apron'], R: [182, 130], L: [30, 172],
      front: (m) => { const c = { 2: DOUGH, 1: DOUGH, 0: '#F2C487', '-1': '#B7743E', '-2': '#6B4A3A' }[m.trend], pousse = m.trend >= 0 ? 7 : m.trend === -1 ? 5 : 3.5;
        const pain = (x) => '<ellipse cx="' + x + '" cy="' + (174 - pousse) + '" rx="13" ry="' + pousse + '" fill="' + c + '" ' + sw(2.5) + '/><path d="M' + (x - 6) + ' ' + (172 - pousse) + ' l5 -3 M' + x + ' ' + (173 - pousse) + ' l5 -3" stroke="' + I + '" stroke-width="1.8" stroke-linecap="round" opacity=".55"/>';
        return '<rect x="-34" y="174" width="96" height="7" rx="2" fill="' + STEEL2 + '" ' + sw(3) + '/>' + [-18, 14, 46].map(pain).join('') +
          (m.trend === -2 ? '<path d="M6 156 q-5 -7 0 -14 M22 156 q-5 -7 0 -14" fill="none" stroke="' + DARK + '" stroke-width="3" stroke-linecap="round" opacity=".7"/>' : '') +
          '<rect x="172" y="98" width="30" height="50" rx="6" fill="' + I + '"/><rect x="176" y="104" width="22" height="34" rx="3" fill="#9FE7F5"/>' +
          '<ellipse cx="187" cy="124" rx="8" ry="' + (pousse * 0.6 + 1) + '" fill="' + c + '" ' + sw(1.8) + '/>' + stamp(204, 98, m) +
          (m.trend >= 0 ? '<path d="M206 112 l8 -5 M208 122 h9 M206 132 l8 5" stroke="#FFC933" stroke-width="3" stroke-linecap="round"/>' : ''); } }),
`;
