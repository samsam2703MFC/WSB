// troop.js — le robot Trooper (« Troop »), dessiné en SVG, une humeur par appel.
// troop('joie') → une chaîne <svg>. Les humeurs : voir HUMEURS plus bas.
(function () {
  const INK = '#14183A', BODY = '#FFFFFF', SHADE = '#DCE2FF', VISOR = '#1B2150';
  let n = 0;

  // Couleur des yeux LED et teinte de la scène, par humeur.
  const HUMEURS = {
    content:   { eye: '#FFD23F', stage: '#C9D4FF', bras: [20, -20] },
    ecoute:    { eye: '#5EE6F0', stage: '#BDEBF0', bras: [20, -135], tilt: -7 },
    parle:     { eye: '#FFD23F', stage: '#FFE7A3', bras: [20, -75] },
    joie:      { eye: '#FFD23F', stage: '#FFE7A3', bras: [132, -132] },
    reflechit: { eye: '#C3A6FF', stage: '#E0D4FF', bras: [20, -20], tilt: 5 },
    travail:   { eye: '#FFA24C', stage: '#FFD8B5', bras: [38, -38] },
    surpris:   { eye: '#FF8FC0', stage: '#FFD3E6', bras: [100, -100] },
    inquiet:   { eye: '#FF7A5C', stage: '#FFCFC6', bras: [8, -8] },
    fier:      { eye: '#FFD23F', stage: '#FFE2B0', bras: [42, -42] },
  };

  function yeux(h, c) {
    const L = 126, R = 194, Y = 140;
    const rr = (x, y, w, hh, r) => `<rect x="${x}" y="${y}" width="${w}" height="${hh}" rx="${r}" fill="${c}"/>`;
    const arc = (cx, up, w) => up
      ? `<path d="M${cx - 16} ${Y + 8} Q${cx} ${Y - 18} ${cx + 16} ${Y + 8}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round"/>`
      : `<path d="M${cx - 16} ${Y - 4} Q${cx} ${Y + 18} ${cx + 16} ${Y - 4}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round"/>`;
    const brow = (x1, y1, x2, y2) => `<path d="M${x1} ${y1} L${x2} ${y2}" stroke="${c}" stroke-width="6" stroke-linecap="round"/>`;
    const shine = (cx, cy) => `<circle cx="${cx}" cy="${cy}" r="5" fill="#fff" opacity=".85"/>`;
    switch (h) {
      case 'ecoute':
        return `<circle cx="${L}" cy="${Y}" r="19" fill="${c}"/><circle cx="${R}" cy="${Y}" r="19" fill="${c}"/>` + shine(L - 6, Y - 7) + shine(R - 6, Y - 7);
      case 'joie':
        return arc(L, true, 9) + arc(R, true, 9);
      case 'fier':
        return arc(L, true, 7) + arc(R, true, 7);
      case 'parle':
        return rr(L - 13, Y - 15, 26, 30, 13) + rr(R - 13, Y - 15, 26, 30, 13) + shine(L - 5, Y - 7) + shine(R - 5, Y - 7);
      case 'reflechit':
        return rr(L - 4, Y - 26, 24, 22, 11) + rr(R - 4, Y - 26, 24, 22, 11);
      case 'travail':
        return rr(L - 15, Y - 4, 30, 11, 5.5) + rr(R - 15, Y - 4, 30, 11, 5.5) + brow(L - 18, Y - 26, L + 12, Y - 15) + brow(R + 18, Y - 26, R - 12, Y - 15);
      case 'surpris':
        return `<circle cx="${L}" cy="${Y}" r="21" fill="none" stroke="${c}" stroke-width="7"/><circle cx="${R}" cy="${Y}" r="21" fill="none" stroke="${c}" stroke-width="7"/><circle cx="${L}" cy="${Y}" r="7" fill="${c}"/><circle cx="${R}" cy="${Y}" r="7" fill="${c}"/>`;
      case 'inquiet':
        return rr(L - 12, Y - 10, 24, 30, 12) + rr(R - 12, Y - 10, 24, 30, 12) + brow(L - 16, Y - 18, L + 12, Y - 30) + brow(R + 16, Y - 18, R - 12, Y - 30);
      default:
        return rr(L - 13, Y - 18, 26, 36, 13) + rr(R - 13, Y - 18, 26, 36, 13) + shine(L - 5, Y - 9) + shine(R - 5, Y - 9);
    }
  }

  function bouche(h, c) {
    const s = (d, w = 5) => `<path d="${d}" fill="none" stroke="${c}" stroke-width="${w}" stroke-linecap="round" stroke-linejoin="round"/>`;
    switch (h) {
      case 'joie':    return `<path d="M138 172 H182 Q178 194 160 194 Q142 194 138 172Z" fill="${c}"/>`;
      case 'fier':    return s('M142 176 Q160 190 178 176', 6);
      case 'parle': {
        const hs = [6, 14, 22, 16, 24, 12, 6];
        return hs.map((hh, i) => `<rect x="${134 + i * 8}" y="${182 - hh / 2}" width="5" height="${hh}" rx="2.5" fill="${c}"/>`).join('');
      }
      case 'reflechit': return s('M154 182 H176');
      case 'travail':   return s('M148 182 H172');
      case 'surpris':   return `<circle cx="160" cy="183" r="8" fill="none" stroke="${c}" stroke-width="5"/>`;
      case 'inquiet':   return s('M138 184 q5.5 -6 11 0 t11 0 t11 0 t11 0');
      case 'ecoute':    return s('M148 180 Q160 186 172 180');
      default:          return s('M144 178 Q160 188 176 178');
    }
  }

  function extras(h, c) {
    let out = '';
    if (h === 'joie' || h === 'fier' || h === 'parle')
      out += `<ellipse cx="96" cy="214" rx="12" ry="7" fill="#FF9DB8"/><ellipse cx="224" cy="214" rx="12" ry="7" fill="#FF9DB8"/>`;
    if (h === 'reflechit')
      out += `<circle cx="238" cy="64" r="6" fill="#fff" stroke="${INK}" stroke-width="4"/><circle cx="256" cy="40" r="9" fill="#fff" stroke="${INK}" stroke-width="4"/><circle cx="276" cy="17" r="12" fill="#fff" stroke="${INK}" stroke-width="4"/>`;
    if (h === 'inquiet')
      out += `<path d="M258 92 q-10 16 0 22 q10 -6 0 -22Z" fill="#8FD8FF" stroke="${INK}" stroke-width="3.5" stroke-linejoin="round"/>`;
    if (h === 'surpris')
      out += `<path d="M126 16 l10 12 M194 16 l-10 12" stroke="${INK}" stroke-width="5" stroke-linecap="round"/>`;
    if (h === 'travail')
      out += `<path d="M184 20 l10 -8 M188 32 l13 0 M136 20 l-10 -8 M132 32 l-13 0" stroke="${c}" stroke-width="5" stroke-linecap="round"/>`;
    return out;
  }

  function bras(a, side) {
    const x = side < 0 ? 98 : 222;
    return `<g transform="translate(${x} 262) rotate(${a})"><rect x="-13" y="-4" width="26" height="62" rx="13" fill="${BODY}" stroke="${INK}" stroke-width="5"/></g>`;
  }

  function antenne(h, c) {
    let rings = '';
    if (h === 'ecoute') rings = `<circle cx="160" cy="24" r="21" fill="none" stroke="${c}" stroke-width="4" opacity=".7"/><circle cx="160" cy="24" r="31" fill="none" stroke="${c}" stroke-width="3" opacity=".35"/>`;
    return `<path d="M160 64 V34" stroke="${INK}" stroke-width="6" stroke-linecap="round"/>${rings}<circle cx="160" cy="24" r="12" fill="${c}" stroke="${INK}" stroke-width="5"/>`;
  }

  function poitrine(h, c) {
    if (h === 'fier')
      return `<circle cx="160" cy="292" r="20" fill="${VISOR}"/><path d="M160 279 l4 8.5 9.5 1.2 -7 6.5 2 9.3 -8.5 -4.8 -8.5 4.8 2 -9.3 -7 -6.5 9.5 -1.2Z" fill="${c}"/>`;
    return `<circle cx="160" cy="292" r="20" fill="${VISOR}"/><circle cx="160" cy="292" r="9" fill="${c}"/>`;
  }

  function troop(h = 'content', opts = {}) {
    const H = HUMEURS[h] || HUMEURS.content;
    const c = H.eye, id = 'tp' + (++n);
    const tilt = H.tilt ? ` transform="rotate(${H.tilt} 160 240)"` : '';
    const shadow = opts.ombre === false ? '' : `<ellipse cx="160" cy="366" rx="86" ry="11" fill="${INK}" opacity=".13"/>`;
    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 380" role="img" aria-label="Troop, ${h}">
${shadow}
${bras(H.bras[0], -1)}${bras(H.bras[1], 1)}
<rect x="140" y="230" width="40" height="18" rx="6" fill="${SHADE}" stroke="${INK}" stroke-width="5"/>
<rect x="94" y="242" width="132" height="100" rx="42" fill="${BODY}" stroke="${INK}" stroke-width="6"/>
${poitrine(h, c)}
<g${tilt}>
${antenne(h, c)}
<rect x="36" y="124" width="26" height="58" rx="13" fill="${SHADE}" stroke="${INK}" stroke-width="5"/>
<rect x="258" y="124" width="26" height="58" rx="13" fill="${SHADE}" stroke="${INK}" stroke-width="5"/>
<clipPath id="${id}"><rect x="56" y="62" width="208" height="172" rx="58"/></clipPath>
<rect x="56" y="62" width="208" height="172" rx="58" fill="${BODY}"/>
<rect x="40" y="206" width="240" height="40" fill="${SHADE}" clip-path="url(#${id})"/>
<rect x="56" y="62" width="208" height="172" rx="58" fill="none" stroke="${INK}" stroke-width="6"/>
<rect x="80" y="90" width="160" height="112" rx="42" fill="${VISOR}"/>
<path d="M104 106 Q114 99 130 98" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" opacity=".22"/>
${yeux(h, c)}${bouche(h, c)}${extras(h, c)}
</g>
</svg>`;
  }

  window.troop = troop;
  window.TROOP_HUMEURS = HUMEURS;
  // <div data-troop="joie"></div> → le robot ; la scène prend la teinte de l'humeur si data-scene.
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-troop]').forEach(el => {
      const h = el.dataset.troop;
      el.innerHTML = troop(h, { ombre: el.dataset.ombre !== 'non' });
      if (el.hasAttribute('data-scene')) document.documentElement.style.setProperty('--stage', HUMEURS[h].stage);
    });
  });
})();
