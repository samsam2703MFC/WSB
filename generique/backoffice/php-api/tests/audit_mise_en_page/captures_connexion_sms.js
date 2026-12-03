#!/usr/bin/env node
// ============================================================================
//  captures_connexion_sms.js, les captures de docs/trooper-connexion-sms/.
//
//  Même base d'exemple que audit.js (seed.php), même serveur (router.php), avec
//  le canal SMS actif (jeton et expéditeur factices) et les SMS envoyés dans un
//  fichier (WSM_AI_SMS_FICHIER) : rien ne part vers SMSAPI.
//  Pour chaque appareil (bureau : 1280 px ; iphone13 : l'iPhone 13 de
//  Playwright), en français, à deviceScaleFactor 2 (bureau seulement : l'iPhone
//  13 a le sien) :
//    connexion-<appareil>-fr.png  la saisie du numéro
//    code-<appareil>-fr.png       la saisie du code
//    portable-<appareil>-fr.png   « Ajoutez votre portable » (membre sans numéro)
//    essai-<appareil>-fr.png      le formulaire d'essai, avec le portable
//
//  Usage : node captures_connexion_sms.js [--out docs/trooper-connexion-sms]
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
const OUT = path.resolve(arg('out', path.join(RACINE, 'docs/trooper-connexion-sms')));
fs.mkdirSync(OUT, { recursive: true });

const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'captures-connexion-sms-'));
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
                  WSM_SMSAPI_TOKEN: 'captures', WSM_SMSAPI_NADAWCA: 'Trooper', WSM_AI_SMS_FICHIER: path.join(TMP, 'sms.txt') };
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
const envoyer = (pg) => Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]);

(async () => {
    const base = await demarrer();
    const navigateur = await chromium.launch();
    const appareils = { bureau: { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 2 }, iphone13: { ...devices['iPhone 13'] } };
    for (const [nomApp, opts] of Object.entries(appareils)) {
        const ctx = await navigateur.newContext({ ...opts, locale: 'fr-FR' });
        const pg = await ctx.newPage();
        // Connexion, puis code (un numéro du jeu d'essai : le SMS va dans le fichier).
        await pg.goto(`${base}/trooper/?p=connexion&lang=fr`);
        if (!(await pg.$('main input[name=tel]'))) throw new Error('le champ du numéro manque (SMS inactif ?)');
        await photo(pg, path.join(OUT, `connexion-${nomApp}-fr.png`));
        await pg.fill('main input[name=tel]', SEED.tels.proprio);
        await envoyer(pg);
        if (!(await pg.$('main input[name=code]'))) throw new Error('la page du code manque');
        await photo(pg, path.join(OUT, `code-${nomApp}-fr.png`));
        // Essai.
        await pg.goto(`${base}/trooper/?p=essai&lang=fr`);
        if (!(await pg.$('main input[name=tel]'))) throw new Error('le champ du portable manque à l\'essai');
        await photo(pg, path.join(OUT, `essai-${nomApp}-fr.png`));
        await ctx.close();
        // « Ajoutez votre portable » : un membre sans numéro, entré par son lien e-mail.
        const ctx2 = await navigateur.newContext({ ...opts, locale: 'fr-FR' });
        const p2 = await ctx2.newPage();
        await p2.goto(`${base}/trooper/?p=lien&j=${jeton(SEED.comptes.sanstel)}`);
        await envoyer(p2);
        await p2.goto(`${base}/trooper/?p=portable&lang=fr`);
        if (!(await p2.$('main input[name=tel]'))) throw new Error('la page « Ajoutez votre portable » manque');
        await photo(p2, path.join(OUT, `portable-${nomApp}-fr.png`));
        await ctx2.close();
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
