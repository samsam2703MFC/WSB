// rendu.js — assemble les maquettes (szablony/ → *.html) puis les photographie (../*.png).
//   node docs/makiety-trooper/zrodla/rendu.js
const fs = require('fs'), path = require('path');
const { chromium } = require('playwright');
const D = __dirname, OUT = path.join(D, '..');
const frag = n => fs.readFileSync(path.join(D, `_${n}.html`), 'utf8');
const inc = s => s.replace(/<!--#(\w+)-->/g, (_, n) => frag(n));
(async () => {
  const pages = fs.readdirSync(path.join(D, 'szablony')).filter(f => f.endsWith('.html')).sort();
  for (const f of pages) fs.writeFileSync(path.join(D, f), inc(fs.readFileSync(path.join(D, 'szablony', f), 'utf8')));
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  const p = await ctx.newPage();
  for (const f of pages) {
    await p.goto('file://' + path.join(D, f));
    await p.evaluate(() => document.fonts.ready);
    const full = f.startsWith('7-');
    if (full) await p.setViewportSize({ width: 1080, height: 800 }); else await p.setViewportSize({ width: 390, height: 844 });
    await p.waitForTimeout(150);
    await p.screenshot({ path: path.join(OUT, f.replace('.html', '.png')), fullPage: full });
    console.log('ok', f);
  }
  // Planche : les six écrans côte à côte.
  const shots = pages.filter(f => !f.startsWith('7-')).map(f => f.replace('.html', '.png'));
  const cap = { '1-accueil': 'Accueil, au repos', '2-ecoute': 'Tu parles, il écoute', '3-repond': 'Il répond, avec ses sources',
    '4-questions': 'Onglet Questions, sous-agents en cours', '5-reglages': 'La roue : tous les réglages', '6-caractere': 'La table du caractère' };
  const html = `<!doctype html><meta charset="utf-8"><link rel="stylesheet" href="zrodla/trooper.css"><body style="width:1240px;height:auto;overflow:visible;background:#F7F8FF;padding:40px">
  <h1 style="margin:0 0 24px;font:700 38px 'Baloo 2'">Trooper, six écrans</h1>
  <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:28px 34px">${shots.map((s, i) => `<figure style="margin:0"><img src="${s}" style="width:100%;border:3px solid #14183A;border-radius:34px;box-shadow:5px 5px 0 #14183A;display:block"><figcaption style="margin-top:12px;font:600 16px 'Work Sans'">${i + 1}. ${cap[s.replace('.png', '')]}</figcaption></figure>`).join('')}</div>`;
  fs.writeFileSync(path.join(OUT, '_planche.html'), html);
  await p.setViewportSize({ width: 1240, height: 900 });
  await p.goto('file://' + path.join(OUT, '_planche.html'));
  await p.evaluate(() => document.fonts.ready);
  await p.waitForTimeout(300);
  await p.screenshot({ path: path.join(OUT, '0-planche.png'), fullPage: true });
  fs.unlinkSync(path.join(OUT, '_planche.html'));
  console.log('ok planche');
  await browser.close();
})();
