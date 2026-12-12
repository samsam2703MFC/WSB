// Les rendus de la maquette (Playwright, Chromium) : node rendre.js [écran…]
// -bureau : 1280 px de large, x2, page entière ; -iphone13 : l'iPhone 13 de Playwright, page entière. Lu en file://.
const { chromium, devices } = require('playwright');
const path = require('path');
const ICI = __dirname;
const url = q => 'file://' + path.join(ICI, 'maquette.html') + (q ? '?' + q : '');
const BUREAU = { viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 };

(async () => {
  const nav = await chromium.launch();
  const p0 = await (await nav.newContext(BUREAU)).newPage();
  await p0.goto(url());
  const tous = await p0.$$eval('.ix-liste a', l => l.map(a => a.getAttribute('href').slice(3)));
  const dem = process.argv.slice(2);
  const ecrans = dem.length ? tous.filter(e => dem.includes(e)) : tous;
  let erreurs = 0;
  for (const e of ecrans) {
    for (const [suf, opts] of [['bureau', BUREAU], ['iphone13', devices['iPhone 13']]]) {
      const ctx = await nav.newContext({ ...opts, locale: 'fr-FR' });
      const p = await ctx.newPage();
      p.on('pageerror', x => { erreurs++; console.error(e, suf, x.message); });
      await p.goto(url('e=' + e), { waitUntil: 'load' });
      await p.evaluate(() => document.fonts.ready);
      await p.waitForTimeout(200);
      // Le contrôle du PDG : pas de défilement horizontal de la page.
      const deb = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      if (deb > 0) console.warn(`  ${e} ${suf} : la page déborde de ${deb} px`);
      await p.screenshot({ path: path.join(ICI, `${e}-${suf}.png`), fullPage: true });
      await ctx.close();
    }
    console.log(e);
  }
  await nav.close();
  process.exit(erreurs ? 1 : 0);
})();
