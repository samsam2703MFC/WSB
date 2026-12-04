// Produit les portraits des métiers ajoutés, au format du pack livré (M04) : halo de la couleur de l'humeur, sans décor.
const fs = require('fs'), path = require('path');
const D = __dirname;
let src = fs.readFileSync(path.join(D, 'trooper-metiers.js'), 'utf8');
const ajout = require('./nouveaux.js') + (fs.existsSync(path.join(D, 'quatre.js')) ? require('./quatre.js') : '');
// insérer les deux métiers à la fin de JOBS (juste avant « ];\n  function sec(id) »)
const fin = src.indexOf('\n  ];\n  function sec(id)');
if (fin < 0) throw new Error('fin de JOBS introuvable');
src = src.slice(0, fin) + ',' + ajout.replace(/,\s*$/, '') + src.slice(fin);
fs.writeFileSync(path.join(D, 'trooper-metiers-plus.js'), src);
const M = require('./trooper-metiers-plus.js');
const out = process.argv[2];
const ids = process.argv.slice(3);
for (const id of ids) {
  const j = M.byId[id];
  for (const m of M.MOODS) {
    let s = M.svg(id, { mood: m.code, width: 1280 });
    // sans décor : tout ce qui est entre le titre et le robot part ; un halo à la place (comme les portraits livrés)
    const t = s.indexOf('</title>') + 8, g = s.indexOf('<g transform="translate(60 26)">');
    const uid = j.code + m.code;
    const halo = `<defs><radialGradient id="glow-${uid}" cx="50%" cy="50%" r="50%"><stop offset="0%" stop-color="${m.accent}" stop-opacity=".55"></stop><stop offset="55%" stop-color="${m.accent}" stop-opacity=".18"></stop><stop offset="100%" stop-color="${m.accent}" stop-opacity="0"></stop></radialGradient></defs><circle cx="160" cy="112" r="108" fill="url(#glow-${uid})"></circle>`;
    s = s.slice(0, t) + halo + s.slice(g);
    const f = j.files.find(x => x.code === m.code).file;
    fs.writeFileSync(path.join(out, f), s);
    console.log(f, s.length);
  }
}
