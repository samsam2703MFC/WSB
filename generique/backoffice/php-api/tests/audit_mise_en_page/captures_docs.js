#!/usr/bin/env node
// ============================================================================
//  captures_docs.js, les 24 captures de docs/trooper-import-charte/.
//
//  Même base d'exemple que audit.js (seed.php), même serveur (router.php).
//  Pour chaque langue (pl fr en nl) et chaque appareil (bureau : 1280 px ;
//  iphone13 : l'iPhone 13 de Playwright), trois états de la page Marque du
//  propriétaire, chacun rogné à sa section :
//    comparaison-<appareil>-<lang>.png   la proposition de charte (exemple)
//    import-<appareil>-<lang>.png        les trois dépôts et « Lire la charte »
//    envoi-<appareil>-<lang>.png         un PDF de 2 Mo à 50 % (2e morceau retenu)
//  Les PNG sont ensuite réduits en palette de 256 couleurs (Python + Pillow,
//  s'il est là) : des aplats d'interface, sans perte visible.
//
//  Usage : node captures_docs.js [--out docs/trooper-import-charte] [--langs pl,fr,en,nl]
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
const OUT = path.resolve(arg('out', path.join(RACINE, 'docs/trooper-import-charte')));
const LANGS = arg('langs', 'pl,fr,en,nl').split(',');
fs.mkdirSync(OUT, { recursive: true });

const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'captures-docs-'));
fs.mkdirSync(path.join(TMP, 'media'), { recursive: true });
const SEED = JSON.parse(execFileSync('php', [path.join(ICI, 'seed.php'), 'init', TMP], { encoding: 'utf8' }).trim().split('\n').pop());
const jeton = (email) => execFileSync('php', [path.join(ICI, 'seed.php'), 'jeton', TMP, email], { encoding: 'utf8' }).trim();
const PDF = path.join(TMP, 'gros.pdf');
fs.writeFileSync(PDF, Buffer.concat([Buffer.from('%PDF-1.4\n'), Buffer.alloc(2 * 1048576 - 9, 0x20)]));

let serveur = null;
function arreter() { if (serveur) serveur.kill(); try { fs.rmSync(TMP, { recursive: true, force: true }); } catch (e) { /* rien */ } }
process.on('exit', arreter);

async function demarrer() {
    const port = await new Promise((res) => { const s = net.createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); }); });
    const env = { ...process.env, WSM_DB_ENGINE: 'sqlite', WSM_SQLITE_PATH: path.join(TMP, 'base.sqlite'), WSM_DATA_DIR: TMP,
                  WSM_MEDIA_DIR: path.join(TMP, 'media'), WSM_DESIGN_SYSTEM: 'trooper-agents', PHP_CLI_SERVER_WORKERS: '4' };
    serveur = spawn('php', ['-d', 'display_errors=0', '-S', `127.0.0.1:${port}`, '-t', path.join(RACINE, 'generique'), path.join(ICI, 'router.php')], { env, stdio: 'ignore' });
    const base = `http://127.0.0.1:${port}`;
    for (let i = 0; i < 60; i++) {
        try { const r = await fetch(base + '/trooper/?p=connexion'); if (r.status) return base; } catch (e) { /* pas encore */ }
        await new Promise((r) => setTimeout(r, 150));
    }
    throw new Error('le serveur PHP ne démarre pas');
}

// Les envois en cours (dossiers de 24 caractères hexadécimaux avec un envoi.json), effacés.
function effacerEnvois(dossier) {
    for (const n of fs.readdirSync(dossier, { withFileTypes: true })) {
        if (!n.isDirectory()) continue;
        const p = path.join(dossier, n.name);
        if (/^[a-f0-9]{24}$/.test(n.name) && fs.existsSync(path.join(p, 'envoi.json'))) fs.rmSync(p, { recursive: true, force: true });
        else effacerEnvois(p);
    }
}

// Une section, rognée dans une capture pleine page (l'en-tête collant ne la recouvre pas).
async function photo(pg, selecteur, fichier) {
    await pg.evaluate(() => window.scrollTo(0, 0));
    await pg.evaluate(() => document.fonts && document.fonts.ready);
    const b = await pg.$eval(selecteur, (e) => { const r = e.getBoundingClientRect(); return { x: r.left + scrollX, y: r.top + scrollY, width: r.width, height: r.height }; });
    const m = 8;
    await pg.screenshot({ path: fichier, fullPage: true, clip: { x: Math.max(0, b.x - m), y: Math.max(0, b.y - m), width: b.width + 2 * m, height: b.height + 2 * m } });
}

(async () => {
    const base = await demarrer();
    const navigateur = await chromium.launch();
    const appareils = { bureau: { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 1 }, iphone13: devices['iPhone 13'] };
    for (const [nomApp, opts] of Object.entries(appareils)) {
        const ctx = await navigateur.newContext({ ...opts, locale: 'fr-FR' });
        const pg = await ctx.newPage();
        await pg.goto(`${base}/trooper/?p=lien&j=${jeton(SEED.comptes.proprio)}`);
        await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]);
        for (const l of LANGS) {
            const url = `${base}/trooper/?p=marque&lang=${l}`;
            await pg.goto(url);
            // La comparaison : une proposition d'exemple (mode démonstration) ; on la relit si elle a été ignorée.
            if (!(await pg.$('section.comparaison'))) {
                await Promise.all([pg.waitForNavigation(), pg.click('ul.lectures button[name=lire]')]);
                await pg.goto(url);
            }
            await photo(pg, 'section.comparaison', path.join(OUT, `comparaison-${nomApp}-${l}.png`));
            // L'import : la proposition ignorée, les trois dépôts réapparaissent.
            await Promise.all([pg.waitForNavigation(), pg.click('button[name=ignorer]')]);
            await pg.goto(url);
            await photo(pg, 'section.import-charte', path.join(OUT, `import-${nomApp}-${l}.png`));
            // L'envoi : 2 Mo, deux morceaux ; le second est retenu, la barre reste à 50 %.
            let lacher = null;
            const retenu = new Promise((r) => { lacher = r; });
            await pg.route('**/trooper/?p=envoi*', async (route) => {
                const corps = route.request().postData() || '';
                if (/name="action"\r\n\r\nmorceau/.test(corps) && /name="index"\r\n\r\n1\r\n/.test(corps)) { await retenu; return route.abort().catch(() => {}); }   // la page est déjà partie
                return route.continue();
            });
            await pg.setInputFiles('form.depot:has(input[value=document]) input[type=file]', PDF);
            await pg.click('form.depot:has(input[value=document]) button[type=submit]');
            await pg.waitForFunction(() => { const p = document.querySelector('form.depot progress'); return p && p.value >= 50; }, null, { timeout: 15000 });
            await photo(pg, 'section.import-charte', path.join(OUT, `envoi-${nomApp}-${l}.png`));
            lacher();
            await pg.unroute('**/trooper/?p=envoi*');
            effacerEnvois(TMP);   // l'envoi laissé à 50 % compte dans les 3 envois en cours permis par membre
            // Retour à l'état de départ pour la langue suivante : la proposition d'exemple.
            await pg.goto(url);
            await Promise.all([pg.waitForNavigation(), pg.click('ul.lectures button[name=lire]')]);
        }
        await ctx.close();
    }
    await navigateur.close();
    // Réduction sans perte visible : palette de 256 couleurs (Pillow), PNG optimisé.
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
