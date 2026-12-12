// Les captures des bureaux (lot 2, 12/12/2026), contre l'espace client servi par php -S sur une base semée (semer.php).
// Copie locale de docs/trooper-imprimes-catalogues/rendre.js : le serveur reçoit en plus la doublure du cockpit
// (DOSSIER/doublure.php, par auto_prepend_file), pour le détail lu en direct et Relier ; elle ne vit que dans DOSSIER.
//   node docs/trooper-bureaux/rendre.js [--langues fr,pl,nl,en] [écran…]
// Sans --langues : chaque écran en fr (bureau et iPhone 13), plus bx-bureaux, bx-demande, bx-siege et bx-relier
// en pl et nl sur iPhone 13.
// -bureau : 1280 px de large, x2, page entière ; -iphone13 : l'iPhone 13 de Playwright, page entière.
// Signale tout débordement horizontal, toute erreur de la page et tout texte qui dépasse de sa boîte ; sort en 1 s'il y en a.
const { chromium, devices } = require('playwright');
const { execFileSync, spawn } = require('child_process');
const fs = require('fs');
const os = require('os');
const path = require('path');
const net = require('net');

const ICI = __dirname;
const RACINE = path.resolve(ICI, '../..');
const BUREAU = { viewport: { width: 1280, height: 800 }, deviceScaleFactor: 2 };
const APPAREILS = { bureau: BUREAU, iphone13: devices['iPhone 13'] };

const portLibre = () => new Promise(r => { const s = net.createServer(); s.listen(0, () => { const p = s.address().port; s.close(() => r(p)); }); });

(async () => {
  const args = process.argv.slice(2);
  let langues = null;
  const li = args.indexOf('--langues');
  if (li >= 0) { langues = args[li + 1].split(','); args.splice(li, 2); }
  const dossier = fs.mkdtempSync(path.join(os.tmpdir(), 'bureaux-'));
  const semer = (...a) => execFileSync('php', [path.join(ICI, 'semer.php'), dossier, ...a]).toString();
  const ids = JSON.parse(semer());
  const port = await portLibre();
  const env = { ...process.env, WSM_DB_ENGINE: 'sqlite', WSM_SQLITE_PATH: path.join(dossier, 'base.sqlite'), WSM_DATA_DIR: dossier, WSM_MEDIA_DIR: path.join(dossier, 'media'), WSM_DESIGN_SYSTEM: 'trooper-agents' };
  const srv = spawn('php', ['-d', 'display_errors=0', '-d', 'auto_prepend_file=' + path.join(dossier, 'doublure.php'), '-S', '127.0.0.1:' + port, '-t', path.join(RACINE, 'generique')], { env, stdio: 'ignore' });
  await new Promise(r => setTimeout(r, 600));
  const base = `http://127.0.0.1:${port}/trooper/`;
  const nav = await chromium.launch();
  // [nom, adresse, compte, langues pl/nl sur iPhone 13 ?, action avant la capture]
  const relier = `?p=bureau&source=meta&id=${ids.relier}`;
  const ECRANS = [
    ['bx-bureaux', '?p=bureaux', ids.franchise, true],
    ['bx-demande', `?p=bureau&source=meta&id=${ids.meta}`, ids.franchise, true],
    ['bx-questionnaire', `?p=bureau&source=questionnaire&id=${ids.questionnaire}`, ids.franchise, false],
    ['bx-horszone', `?p=bureau&source=questionnaire&id=${ids.horszone}`, ids.franchise, false],
    ['bx-siege', '?p=bureaux', ids.siege, true],
    ['bx-relier', relier, ids.siege, true],
    // Après Relier : le lead redevient « à relier » (semer.php --remettre), puis le bouton jaune est cliqué.
    ['bx-relie', relier, ids.siege, false, async p => {
      await Promise.all([p.waitForNavigation(), p.click('main form button.primaire')]);
    }],
    ['bx-connexion', '?p=connexions&bureaux=1', ids.siege, false],
  ].filter(([n]) => !args.length || args.includes(n));

  let problemes = 0;
  const sessions = {};
  const session = async email => {
    if (sessions[email]) return sessions[email];
    const ctx = await nav.newContext();
    const p = await ctx.newPage();
    await p.goto(base + '?p=lien&j=' + semer('--jeton', email).trim());
    await Promise.all([p.waitForNavigation(), p.click('main form button[type=submit]')]);
    if (p.url().includes('p=connexion') || p.url().includes('p=lien')) throw new Error('connexion impossible pour ' + email + ' : ' + p.url());
    sessions[email] = await ctx.storageState();
    await ctx.close();
    return sessions[email];
  };
  for (const [nom, q, email, autres, action] of ECRANS) {
    const rendus = (langues || ['fr']).flatMap(l => Object.keys(APPAREILS).map(a => [l, a]));
    if (!langues && autres) rendus.push(['pl', 'iphone13'], ['nl', 'iphone13']);
    for (const [lang, suf] of rendus) {
      if (action) semer('--remettre');
      const ctx = await nav.newContext({ ...APPAREILS[suf], locale: 'fr-FR', storageState: await session(email) });
      const p = await ctx.newPage();
      p.on('pageerror', x => { problemes++; console.error(nom, suf, lang, x.message); });
      const r = await p.goto(base + q + '&lang=' + lang, { waitUntil: 'load' });
      if (action) await action(p);
      if ((!action && r.status() !== 200) || /[?&]p=connexion(&|$)/.test(p.url())) { problemes++; console.error(`  ${nom} ${suf} ${lang} : HTTP ${r.status()} ${p.url()}`); }
      await p.evaluate(() => document.fonts.ready);
      await p.waitForTimeout(150);
      const deb = await p.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      if (deb > 0) { problemes++; console.warn(`  ${nom} ${suf} ${lang} : la page déborde de ${deb} px`); }
      // Un texte qui dépasse de sa carte, ou un bouton plus large que sa carte.
      const hors = await p.evaluate(() => {
        const out = [];
        for (const c of document.querySelectorAll('main .carte, main .kpi')) {
          const rc = c.getBoundingClientRect();
          for (const el of c.querySelectorAll('*')) {
            if (!el.offsetParent || el.closest('select')) continue;
            const r = el.getBoundingClientRect();
            if (r.width && (r.right > rc.right + 0.5 || r.left < rc.left - 0.5)) out.push((el.textContent || el.tagName).trim().slice(0, 40));
          }
        }
        return [...new Set(out)].slice(0, 5);
      });
      if (hors.length) { problemes++; console.warn(`  ${nom} ${suf} ${lang} : hors de la carte : ${hors.join(' | ')}`); }
      await p.screenshot({ path: path.join(ICI, `${nom}-${suf}-${lang}.png`), fullPage: true });
      await ctx.close();
    }
    console.log(nom);
  }
  await nav.close();
  srv.kill();
  fs.rmSync(dossier, { recursive: true, force: true });
  process.exit(problemes ? 1 : 0);
})();
