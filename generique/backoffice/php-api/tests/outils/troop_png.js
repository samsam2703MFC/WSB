#!/usr/bin/env node
// ============================================================================
//  troop_png.js, les PNG de Troop pour les e-mails.
//
//  Un e-mail n'affiche pas de SVG : chaque dessin du design system Trooper
//  (webshops/trooper-agents/design-system/obrazy/postes/<nom>.svg) est rendu
//  une fois en PNG, 240 px de large (Troop s'affiche à 120 px : net sur un
//  écran 2x), proportions gardées, fond transparent, dans
//  obrazy/postes-png/<nom>.png. Les PNG sont commités.
//
//  Usage : node generique/backoffice/php-api/tests/outils/troop_png.js
//  Relancer après un changement des SVG.
// ============================================================================
'use strict';
const { chromium } = require('playwright');
const fs = require('fs');
const path = require('path');

const RACINE = path.resolve(__dirname, '../../../../..');
const DS = path.join(RACINE, 'webshops/trooper-agents/design-system/obrazy');
const SRC = path.join(DS, 'postes');
const OUT = path.join(DS, 'postes-png');
const LARGEUR = 240;

/** Les proportions du dessin : la viewBox, à défaut width / height. */
function proportions(svg) {
    const vb = svg.match(/viewBox\s*=\s*"\s*[-\d.]+[\s,]+[-\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*"/);
    if (vb) return parseFloat(vb[2]) / parseFloat(vb[1]);
    const w = svg.match(/<svg[^>]*\swidth\s*=\s*"([\d.]+)/), h = svg.match(/<svg[^>]*\sheight\s*=\s*"([\d.]+)/);
    if (w && h) return parseFloat(h[1]) / parseFloat(w[1]);
    throw new Error('proportions introuvables');
}

(async () => {
    const fichiers = fs.readdirSync(SRC).filter(f => f.endsWith('.svg')).sort();
    fs.mkdirSync(OUT, { recursive: true });
    const navigateur = await chromium.launch();
    const page = await navigateur.newPage({ deviceScaleFactor: 1 });
    let total = 0;
    for (const f of fichiers) {
        const svg = fs.readFileSync(path.join(SRC, f), 'utf8');
        const hauteur = Math.round(LARGEUR * proportions(svg));
        await page.setViewportSize({ width: LARGEUR, height: hauteur });
        const src = 'data:image/svg+xml;base64,' + Buffer.from(svg).toString('base64');
        await page.setContent('<!DOCTYPE html><html><body style="margin:0;background:transparent">'
            + `<img id="i" src="${src}" width="${LARGEUR}" height="${hauteur}" style="display:block"></body></html>`);
        await page.waitForFunction(() => { const i = document.getElementById('i'); return i.complete && i.naturalWidth > 0; });
        const sortie = path.join(OUT, f.replace(/\.svg$/, '.png'));
        await page.screenshot({ path: sortie, omitBackground: true, clip: { x: 0, y: 0, width: LARGEUR, height: hauteur } });
        total += fs.statSync(sortie).size;
        console.log(`${path.basename(sortie)}  ${LARGEUR}x${hauteur}`);
    }
    await navigateur.close();
    console.log(`${fichiers.length} PNG, ${Math.round(total / 1024)} Ko au total`);
})().catch(e => { console.error(e); process.exit(1); });
