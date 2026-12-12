// Les captures des imprimés (lot 1), contre l'espace client servi par php -S sur une base semée (semer.php).
//   node rendre.js [--langues fr,pl] [écran…]
//   node rendre.js --pdf : les PDF des trois modes d'impression (imprimeur et aperçu du catalogue A4, livret du A5).
//   Les écrans des devis (devis, devis-atelier = les 4 étapes, devis-regles, devis-imprimer) vont dans docs/trooper-devis/.
// -bureau : 1280 px de large, x2, page entière ; -iphone13 : l'iPhone 13 de Playwright, page entière.
// Signale tout débordement horizontal et toute erreur de la page ; sort en 1 s'il y en a.
const { chromium, devices } = require('playwright');
const { execFileSync, spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const net = require('net');

const ICI = __dirname;
const RACINE = path.resolve(ICI, '../..');
const BUREAU = { viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 };

// Les photos des produits : les dessins de la maquette validée, rendus en PNG (la médiathèque refuse le SVG).
async function photos(nav, dossier) {
  const src = fs.readFileSync(path.join(RACINE, 'docs/trooper-assistant-commercial/maquette.js'), 'utf8');
  const bloc = src.slice(src.indexOf('const DESSINS = {'), src.indexOf('};', src.indexOf('const DESSINS = {')) + 2);
  const DESSINS = new Function(bloc + '; return DESSINS;')();
  fs.mkdirSync(path.join(dossier, 'photos'), { recursive: true });
  const p = await (await nav.newContext({ viewport: { width: 480, height: 360 } })).newPage();
  for (const [k, d] of Object.entries(DESSINS)) {
    await p.setContent(`<body style="margin:0"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 90" width="480" height="360"><rect width="120" height="90" fill="#ECE4DB"/>${d}</svg></body>`);
    await p.screenshot({ path: path.join(dossier, 'photos', k + '.png') });
  }
  await p.context().close();
}

const portLibre = () => new Promise(r => { const s = net.createServer(); s.listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });

(async () => {
  const args = process.argv.slice(2);
  let langues = ['fr', 'pl'];
  const li = args.indexOf('--langues');
  if (li >= 0) { langues = args[li + 1].split(','); args.splice(li, 2); }
  const pdf = args.includes('--pdf');
  if (pdf) args.splice(args.indexOf('--pdf'), 1);
  const dossier = fs.mkdtempSync(path.join(os.tmpdir(), 'imprimes-'));
  const nav = await chromium.launch();
  await photos(nav, dossier);
  const ids = JSON.parse(execFileSync('php', [path.join(ICI, 'semer.php'), dossier]).toString());
  const jeton = email => execFileSync('php', [path.join(ICI, 'semer.php'), dossier, '--jeton', email]).toString().trim();
  const port = await portLibre();
  const env = { ...process.env, WSM_DB_ENGINE: 'sqlite', WSM_SQLITE_PATH: path.join(dossier, 'base.sqlite'), WSM_DATA_DIR: dossier, WSM_MEDIA_DIR: path.join(dossier, 'media'), WSM_DESIGN_SYSTEM: 'trooper-agents' };
  const srv = spawn('php', ['-d', 'display_errors=0', '-S', '127.0.0.1:' + port, '-t', path.join(RACINE, 'generique')], { env, stdio: 'ignore' });
  await new Promise(r => setTimeout(r, 600));
  const base = `http://127.0.0.1:${port}/trooper/`;
  const c = ids.catalogue;
  const ECRANS = [
    ['catalogues', '?p=catalogues', ids.proprio],
    ['cat-1-catalogue', `?p=catalogue&id=${c}&e=1`, ids.proprio],
    ['cat-2-produits', `?p=catalogue&id=${c}&e=2`, ids.proprio],
    ['cat-3-presentation', `?p=catalogue&id=${c}&e=3`, ids.proprio],
    ['cat-4-questions', `?p=catalogue&id=${c}&e=4`, ids.proprio],
    ['cat-5-validation', `?p=catalogue&id=${c}&e=5`, ids.proprio],
    ['cat-6-imprimer', `?p=catalogue&id=${c}&e=6&d=4`, ids.proprio],
    ['cat-page', `?p=catalogue&id=${c}&page=4`, ids.proprio],
    ['nouveau', '?p=catalogue&e=1', ids.proprio],
    ['imprime', `?p=catalogue&id=${ids.catalogue_a5}&e=6`, ids.proprio],
    ['charte', '?p=catalogue-charte', ids.proprio],
    ['produits', '?p=produits', ids.proprio],
    ['agent', `?p=agent&id=${ids.poste}`, ids.proprio],
    ['franchise-charte', '?p=catalogue-charte', ids.franchise],
    // Les devis (lot 1) : les captures vont dans docs/trooper-devis/ ; « devis-atelier » désigne les 4 étapes.
    ['devis', '?p=devis', ids.proprio, 'devis'],
    ['devis-1-demande', `?p=devis-atelier&id=${ids.devis}&e=1`, ids.proprio, 'devis'],
    ['devis-2-lignes', `?p=devis-atelier&id=${ids.devis}&e=2`, ids.proprio, 'devis'],
    ['devis-3-conditions', `?p=devis-atelier&id=${ids.devis}&e=3`, ids.proprio, 'devis'],
    ['devis-4-validation', `?p=devis-atelier&id=${ids.devis}&e=4`, ids.proprio, 'devis'],
    ['devis-regles', '?p=devis-regles', ids.proprio, 'devis'],
    ['devis-imprimer', `?p=devis-imprimer&id=${ids.devis}`, ids.proprio, 'devis'],
  ].filter(([n]) => !args.length || args.includes(n) || (args.includes('devis-atelier') && /^devis-\d-/.test(n)));

  let problemes = 0;
  // Une session par compte, ouverte une fois par un lien de connexion, puis reprise par chaque capture.
  const sessions = {};
  const session = async email => {
    if (sessions[email]) return sessions[email];
    const ctx = await nav.newContext();
    const p = await ctx.newPage();
    await p.goto(base + '?p=lien&j=' + jeton(email));
    await Promise.all([p.waitForNavigation(), p.click('main form button[type=submit]')]);
    if (p.url().includes('p=connexion') || p.url().includes('p=lien')) throw new Error('connexion impossible pour ' + email + ' : ' + p.url());
    sessions[email] = await ctx.storageState();
    await ctx.close();
    return sessions[email];
  };
  if (pdf) {
    // Le PDF que le navigateur enregistre : la taille de feuille vient de @page (preferCSSPageSize).
    for (const [mode, cid] of [['imprimeur', c], ['apercu', c], ['livret', ids.catalogue_a5]]) {
      const ctx = await nav.newContext({ storageState: await session(ids.proprio) });
      const p = await ctx.newPage();
      p.on('pageerror', x => { problemes++; console.error(mode, x.message); });
      const r = await p.goto(base + `?p=catalogue-imprimer&id=${cid}&mode=${mode}`, { waitUntil: 'networkidle' });
      if (r.status() !== 200) { problemes++; console.error(`  pdf ${mode} : HTTP ${r.status()}`); }
      await p.evaluate(() => document.fonts.ready);
      await p.pdf({ path: path.join(ICI, `impression-${mode}.pdf`), preferCSSPageSize: true, printBackground: true });
      await ctx.close();
      console.log('impression-' + mode + '.pdf');
    }
    ECRANS.length = 0;
  }
  for (const [nom, q, email, sous] of ECRANS) {
    const sortie = sous ? path.join(RACINE, 'docs/trooper-' + sous) : ICI;
    fs.mkdirSync(sortie, { recursive: true });
    for (const lang of langues) {
      for (const [suf, opts] of [['bureau', BUREAU], ['iphone13', devices['iPhone 13']]]) {
        const ctx = await nav.newContext({ ...opts, locale: 'fr-FR', storageState: await session(email) });
        const p = await ctx.newPage();
        p.on('pageerror', x => { problemes++; console.error(nom, suf, lang, x.message); });
        const r = await p.goto(base + q + '&lang=' + lang, { waitUntil: 'load' });
        if (r.status() !== 200 || p.url().includes('p=connexion')) { problemes++; console.error(`  ${nom} ${suf} ${lang} : HTTP ${r.status()} ${p.url()}`); }
        await p.evaluate(() => document.fonts.ready);
        await p.waitForTimeout(150);
        const deb = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        if (deb > 0) { problemes++; console.warn(`  ${nom} ${suf} ${lang} : la page déborde de ${deb} px`); }
        await p.screenshot({ path: path.join(sortie, `${nom}-${suf}-${lang}.png`), fullPage: true });
        await ctx.close();
      }
    }
    console.log(nom);
  }
  await nav.close();
  srv.kill();
  fs.rmSync(dossier, { recursive: true, force: true });
  process.exit(problemes ? 1 : 0);
})();
