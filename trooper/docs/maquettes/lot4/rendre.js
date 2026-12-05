// Les rendus des maquettes du lot 4 (Playwright, Chromium) : node rendre.js [écran…]
// Sans argument : tous les écrans de maquette.html (-bureau : 1280 px de large, x2, page entière ; -iphone13 : l'iPhone 13
// de Playwright, page entière), puis les avant / après (<écran>-avant-apres-bureau.png) et les planches (planches/*.png).
// Lu en file:// : aucun serveur. Lancer depuis n'importe où ; Playwright doit être installé (require('playwright')).
const { chromium, devices } = require('playwright');
const path = require('path');
const ICI = __dirname;
const url = (f, q) => 'file://' + path.join(ICI, f) + (q ? '?' + q : '');
const BUREAU = { viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 };

(async () => {
  const navigateur = await chromium.launch();
  const page0 = await (await navigateur.newContext(BUREAU)).newPage();
  await page0.goto(url('maquette.html'));
  const tous = await page0.$$eval('.l4-index a[href^="?e="]', l => l.map(a => a.getAttribute('href').slice(3)));
  const demandes = process.argv.slice(2);
  const ecrans = demandes.length ? tous.filter(e => demandes.includes(e)) : tous;
  for (const e of ecrans) {
    for (const [suffixe, opts] of [['bureau', BUREAU], ['iphone13', devices['iPhone 13']]]) {
      const ctx = await navigateur.newContext({ ...opts, locale: 'fr-BE' });
      const p = await ctx.newPage();
      await p.goto(url('maquette.html', 'e=' + e), { waitUntil: 'load' });
      await p.waitForTimeout(250);
      await p.screenshot({ path: path.join(ICI, `${e}-${suffixe}.png`), fullPage: true });
      await ctx.close();
    }
    console.log(e);
  }
  if (!demandes.length) {
    const paires = await page0.goto(url('avant-apres.html')).then(() => page0.$$eval('.aa a[href^="?e="]', l => l.map(a => a.getAttribute('href').slice(3))));
    for (const e of paires) {
      const ctx = await navigateur.newContext({ viewport: { width: 1600, height: 300 }, deviceScaleFactor: 1 });
      const p = await ctx.newPage();
      await p.goto(url('avant-apres.html', 'e=' + e), { waitUntil: 'load' });
      await p.waitForTimeout(300);
      await p.screenshot({ path: path.join(ICI, `${e}-avant-apres-bureau.png`), fullPage: true });
      await ctx.close();
      console.log('avant / après', e);
    }
    const planches = await page0.goto(url('planches.html')).then(() => page0.$$eval('.pl-index a[href^="?p="]', l => l.map(a => a.getAttribute('href').slice(3))));
    for (const p0 of planches) {
      const ctx = await navigateur.newContext({ viewport: { width: 1800, height: 300 }, deviceScaleFactor: 1 });
      const p = await ctx.newPage();
      await p.goto(url('planches.html', 'p=' + p0), { waitUntil: 'load' });
      await p.waitForTimeout(400);
      await p.screenshot({ path: path.join(ICI, 'planches', `${p0}.png`), fullPage: true });
      await ctx.close();
      console.log('planche', p0);
    }
  }
  await navigateur.close();
})();
