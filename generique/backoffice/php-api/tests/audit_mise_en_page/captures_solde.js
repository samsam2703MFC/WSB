#!/usr/bin/env node
// ============================================================================
//  captures_solde.js, les 16 captures de docs/trooper-solde/.
//
//  Même base d'exemple que audit.js (seed.php : l'indépendant est abonné, avec
//  un solde, des mouvements, la recharge automatique réglée et le cours de
//  l'euro de la boutique), même serveur (router.php), avec en plus des clés
//  Stripe de TEST factices dans l'environnement du serveur : la page Recharger
//  montre alors son formulaire (aucun appel à Stripe tant qu'on ne paie pas).
//  Une clé d'API factice sort aussi l'espace du mode démonstration (un solde n'existe pas en démonstration).
//  Pour chaque langue (pl fr en nl) et chaque appareil (bureau : 1280 px ;
//  iphone13 : l'iPhone 13 de Playwright), à deviceScaleFactor 2 :
//    conso-<appareil>-<lang>.png     Consommation, avec la carte Solde
//    recharge-<appareil>-<lang>.png  la page Recharger
//
//  Usage : node captures_solde.js [--out docs/trooper-solde] [--langs pl,fr,en,nl]
// ============================================================================
'use strict';
const { chromium, devices } = require('playwright');
const { execFileSync, spawn } = require('child_process');
const fs = require('fs');
const path = require('path');
const net = require('net');
const os = require('os');

const ICI = __dirname;
const RACINE = path.resolve(ICI, '../../../../..');
const arg = (n, d) => { const i = process.argv.indexOf('--' + n); return i > 0 ? process.argv[i + 1] : d; };
const OUT = path.resolve(arg('out', path.join(RACINE, 'docs/trooper-solde')));
const LANGS = arg('langs', 'pl,fr,en,nl').split(',');
fs.mkdirSync(OUT, { recursive: true });

const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'captures-solde-'));
fs.mkdirSync(path.join(TMP, 'media'), { recursive: true });
const SEED = JSON.parse(execFileSync('php', [path.join(ICI, 'seed.php'), 'init', TMP], { encoding: 'utf8' }).trim().split('\n').pop());
const jeton = (email) => execFileSync('php', [path.join(ICI, 'seed.php'), 'jeton', TMP, email], { encoding: 'utf8' }).trim();

let serveur = null;
function arreter() { if (serveur) serveur.kill(); try { fs.rmSync(TMP, { recursive: true, force: true }); } catch (e) { /* rien */ } }
process.on('exit', arreter);

async function demarrer() {
    const port = await new Promise((res) => { const s = net.createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); }); });
    const env = { ...process.env, WSM_DB_ENGINE: 'sqlite', WSM_SQLITE_PATH: path.join(TMP, 'base.sqlite'), WSM_DATA_DIR: TMP,
                  WSM_MEDIA_DIR: path.join(TMP, 'media'), WSM_DESIGN_SYSTEM: 'trooper-agents', PHP_CLI_SERVER_WORKERS: '4',
                  WSM_STRIPE_SECRET_KEY: 'sk_test_captures', WSM_STRIPE_PUBLISHABLE_KEY: 'pk_test_captures', WSM_STRIPE_ACCOUNT: 'acct_captures', WSM_ANTHROPIC_API_KEY: 'sk-ant-captures-0000' };
    serveur = spawn('php', ['-d', 'display_errors=0', '-S', `127.0.0.1:${port}`, '-t', path.join(RACINE, 'generique'), path.join(ICI, 'router.php')], { env, stdio: 'ignore' });
    const base = `http://127.0.0.1:${port}`;
    for (let i = 0; i < 60; i++) {
        try { const r = await fetch(base + '/trooper/?p=connexion'); if (r.status) return base; } catch (e) { /* pas encore */ }
        await new Promise((r) => setTimeout(r, 150));
    }
    throw new Error('le serveur PHP ne démarre pas');
}

// Le contenu de la page (sans l'en-tête collant), en pleine page.
async function photo(pg, fichier) {
    await pg.evaluate(() => window.scrollTo(0, 0));
    await pg.evaluate(() => document.fonts && document.fonts.ready);
    const b = await pg.$eval('main', (e) => { const r = e.getBoundingClientRect(); return { x: r.left + scrollX, y: r.top + scrollY, width: r.width, height: r.height }; });
    await pg.screenshot({ path: fichier, fullPage: true, clip: { x: Math.max(0, b.x), y: Math.max(0, b.y - 8), width: b.width, height: b.height + 16 } });
}

(async () => {
    const base = await demarrer();
    const navigateur = await chromium.launch();
    const appareils = { bureau: { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 }, iphone13: { ...devices['iPhone 13'], deviceScaleFactor: 2 } };
    for (const [nomApp, opts] of Object.entries(appareils)) {
        const ctx = await navigateur.newContext({ ...opts, locale: 'fr-FR' });
        const pg = await ctx.newPage();
        await pg.goto(`${base}/trooper/?p=lien&j=${jeton(SEED.comptes.independant)}`);
        await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]);
        for (const l of LANGS) {
            await pg.goto(`${base}/trooper/?p=conso&lang=${l}`);
            if (!(await pg.$('section.solde .montant'))) throw new Error('la carte Solde manque (' + l + ')');
            await photo(pg, path.join(OUT, `conso-${nomApp}-${l}.png`));
            await pg.goto(`${base}/trooper/?p=recharge&lang=${l}`);
            if (!(await pg.$('form button.primaire'))) throw new Error('le formulaire de recharge manque (' + l + ')');
            await photo(pg, path.join(OUT, `recharge-${nomApp}-${l}.png`));
        }
        await ctx.close();
    }
    await navigateur.close();
    try {
        execFileSync('python3', ['-c', `
import sys, glob
from PIL import Image
for f in sorted(glob.glob(sys.argv[1] + '/*.png')):
    im = Image.open(f).convert('RGB')
    im.quantize(colors=256, method=Image.Quantize.MEDIANCUT, dither=Image.Dither.NONE).save(f, optimize=True)
`, OUT], { stdio: 'inherit' });
    } catch (e) { console.log('Pillow absent : captures laissées en PNG plein.'); }
    console.log('captures dans ' + OUT);
    arreter();
    process.exit(0);
})().catch((e) => { console.error(e); arreter(); process.exit(2); });
