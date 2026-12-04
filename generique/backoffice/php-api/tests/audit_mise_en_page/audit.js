#!/usr/bin/env node
// ============================================================================
//  audit.js, l'audit de mise en page de Trooper : collisions et padding.
//
//  Monte une base SQLite d'exemple (seed.php, mêmes gestes que les tests
//  e2e_agenci / e2e_marques / e2e_import_charte), sert generique/ avec
//  `php -S` (router.php : /shop/ par le routeur de la boutique), puis ouvre
//  chaque page (vitrine, espace client, console) dans Chromium, pour chaque
//  langue, largeur et rôle, et mesure :
//
//    overflow-x     documentElement.scrollWidth > clientWidth + 1
//    collision      deux feuilles visibles qui se recouvrent (> 2 px²)
//    texte-coupe    overflow hidden/clip et contenu plus grand (hors ellipsis + title)
//    serre          deux éléments interactifs à moins de 8 px l'un de l'autre
//    padding        une feuille à moins de 12 px (8 px à 390) du bord intérieur de sa boîte
//    cible-tactile  bouton ou lien de navigation < 40×40 px à 390 px
//    hors-ecran     texte qui sort de la fenêtre
//    bouton-2-lignes  libellé de bouton sur deux lignes ou qui déborde
//    cellule-eclatee  cellule de tableau réactif (flex space-between) dont le contenu s'écarte en morceaux
//
//  Le lancer (Node, Playwright et son Chromium, PHP 8.3 avec pdo_sqlite) :
//    cd generique/backoffice/php-api/tests/audit_mise_en_page
//    node audit.js --rapide    fr et nl, 768 et 390 px, toutes les pages (environ 1 min)
//    node audit.js             tout : 4 langues × 4 largeurs × rôles, 1732 combinaisons (environ 4 min)
//  Code de sortie 1 au moindre débordement (overflow-x, hors-ecran), chevauchement,
//  texte coupé, voisin serré ou cellule éclatée ; avec --strict, au moindre constat
//  de n'importe quel type (padding, cible tactile, bouton sur deux lignes compris).
//
//  Options :
//    node audit.js [--rapide] [--strict] [--zones vitrine,client,console] [--langs pl,fr,en,nl]
//                  [--widths 1440,1024,768,390] [--roles proprio,franchise,membre,independant,public]
//                  [--pages regex] [--workers 4] [--out dossier] [--revue] [--tout-capturer] [--textes]
//  Sorties (dans --out, par défaut ce dossier ; jamais versionnées, voir .gitignore) :
//    resultats.json   toutes les constatations, par combinaison
//    captures/        <zone>_<page>_<lang>_<largeur>[_<rôle>].png, éléments fautifs cerclés de rouge
//                     (--tout-capturer : aussi les combinaisons propres, sans cercles : avant / après)
//    revue/           (avec --revue) les captures de relecture : 390 en pl et nl, 1440 en fr
//  captures_docs.js refait les 24 captures de docs/trooper-import-charte/.
// ============================================================================
'use strict';
const { chromium } = require('playwright');
const { execFileSync, spawn } = require('child_process');
const fs = require('fs');
const path = require('path');
const net = require('net');
const os = require('os');

const ICI = __dirname;
const RACINE = path.resolve(ICI, '../../../../..');   // tests/audit_mise_en_page -> racine du dépôt
const GENERIQUE = path.join(RACINE, 'generique');

// ---- arguments ----------------------------------------------------------------
const arg = (n, d) => { const i = process.argv.indexOf('--' + n); return i > 0 ? process.argv[i + 1] : d; };
const drapeau = (n) => process.argv.includes('--' + n);
// --rapide : une paire de langues (fr, la plus longue au menu ; nl, la plus longue
// à la vitrine) et deux largeurs (768 : tablette, le menu ; 390 : téléphone).
const RAPIDE = drapeau('rapide');
const ZONES = arg('zones', 'vitrine,client,console').split(',');
const LANGS = arg('langs', RAPIDE ? 'fr,nl' : 'pl,fr,en,nl').split(',');
const WIDTHS = arg('widths', RAPIDE ? '768,390' : '1440,1024,768,390').split(',').map(Number);
const ROLES = arg('roles', 'public,proprio,franchise,membre,independant,sanstel').split(',');
const FILTRE = arg('pages', '') ? new RegExp(arg('pages')) : null;
const WORKERS = Number(arg('workers', '4'));
const OUT = path.resolve(arg('out', ICI));
const REVUE = drapeau('revue');
const STRICT = drapeau('strict');
const TOUT_CAPTURER = drapeau('tout-capturer');
const TEXTES = drapeau('textes');   // garde le texte visible de chaque page dans resultats.json (relecture des traductions)   // une capture de chaque combinaison, même propre (avant / après)
// Les constats qui font échouer le test (code de sortie 1) ; avec --strict, tous.
const BLOQUANTS = new Set(['overflow-x', 'hors-ecran', 'collision', 'texte-coupe', 'serre', 'cellule-eclatee']);
const HAUTEURS = { 1440: 900, 1024: 768, 768: 1024, 390: 844 };
fs.mkdirSync(path.join(OUT, 'captures'), { recursive: true });
if (REVUE) fs.mkdirSync(path.join(OUT, 'revue'), { recursive: true });

// ---- base et serveur ------------------------------------------------------------
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'audit-mise-en-page-'));
fs.mkdirSync(path.join(TMP, 'media'), { recursive: true });
const SEED = JSON.parse(execFileSync('php', [path.join(ICI, 'seed.php'), 'init', TMP], { encoding: 'utf8' }).trim().split('\n').pop());
execFileSync('php', [path.join(ICI, 'seed.php'), 'tels', TMP]);
const vider = () => execFileSync('php', [path.join(ICI, 'seed.php'), 'vider', TMP]);
const FICHIER_SMS = path.join(TMP, 'sms.txt');
// Le dernier code reçu par SMS pour ce numéro (le SMS va dans un fichier, voir WSM_AI_SMS_FICHIER).
function codeRecu(tel) {
    const recs = fs.readFileSync(FICHIER_SMS, 'utf8').split(/\n(?=\+\d)/).filter((r) => r.startsWith(tel + '\t'));
    const m = recs.length && recs[recs.length - 1].match(/\b(\d{6})\b/);
    if (!m) throw new Error('aucun code SMS pour ' + tel);
    return m[1];
}
const jeton = (email) => execFileSync('php', [path.join(ICI, 'seed.php'), 'jeton', TMP, email], { encoding: 'utf8' }).trim();

function portLibre() {
    return new Promise((res) => { const s = net.createServer(); s.listen(0, '127.0.0.1', () => { const p = s.address().port; s.close(() => res(p)); }); });
}
let serveur = null;
async function demarrer() {
    const port = await portLibre();
    const env = { ...process.env, WSM_DB_ENGINE: 'sqlite', WSM_SQLITE_PATH: path.join(TMP, 'base.sqlite'), WSM_DATA_DIR: TMP,
                  WSM_MEDIA_DIR: path.join(TMP, 'media'), WSM_DESIGN_SYSTEM: 'trooper-agents', WSM_SMSAPI_TOKEN: 'audit', WSM_SMSAPI_NADAWCA: 'Trooper', WSM_AI_SMS_FICHIER: FICHIER_SMS, PHP_CLI_SERVER_WORKERS: String(Math.max(2, WORKERS)) };
    serveur = spawn('php', ['-d', 'display_errors=0', '-d', 'log_errors=1', '-S', `127.0.0.1:${port}`, '-t', GENERIQUE, path.join(ICI, 'router.php')],
                    { env, stdio: ['ignore', fs.openSync(path.join(TMP, 'serveur.log'), 'a'), fs.openSync(path.join(TMP, 'serveur.log'), 'a')] });
    const base = `http://127.0.0.1:${port}`;
    for (let i = 0; i < 60; i++) {
        try { const r = await fetch(base + '/trooper/?p=connexion'); if (r.status) return base; } catch (e) { /* pas encore */ }
        await new Promise((r) => setTimeout(r, 150));
    }
    throw new Error('le serveur PHP ne démarre pas');
}
function arreter() { if (serveur) serveur.kill(); try { fs.rmSync(TMP, { recursive: true, force: true }); } catch (e) { /* rien */ } }
process.on('exit', arreter);
process.on('SIGINT', () => { arreter(); process.exit(130); });

// ---- les pages ------------------------------------------------------------------
// Une « page » : zone, nom, rôles, chemin (fonction de la langue), et une action
// facultative avant la mesure (ouvrir un menu, un conseiller, poster un formulaire).
const PRODUITS = [];   // rempli au démarrage depuis l'accueil de la vitrine
function pagesVitrine() {
    const p = [
        { zone: 'vitrine', nom: 'accueil', url: (l) => `/shop/?lang=${l}` },
        { zone: 'vitrine', nom: 'accueil-menu', url: (l) => `/shop/?lang=${l}`, largeurs: [390, 768], avant: async (pg) => { await pg.click('.va-menu'); await pg.waitForTimeout(250); } },
        { zone: 'vitrine', nom: 'conseiller', url: (l) => `/shop/?lang=${l}`, avant: async (pg) => { await pg.click('[data-va-conseil]'); await pg.waitForTimeout(350); } },
        { zone: 'vitrine', nom: 'conseiller-reco', url: (l) => `/shop/?lang=${l}`, avant: async (pg) => {
            await pg.click('[data-va-conseil]'); await pg.waitForTimeout(300);
            // Étape 1 : deux besoins puis « Suivant » ; étapes 2 et 3 : un choix (avance seul) ; étape 4 : la recommandation.
            const choix = (n, i) => pg.click(`#va-conseil .va-etape[data-etape="${n}"] .va-choix >> nth=${i}`);
            await choix(1, 0); await choix(1, 1); await pg.click('#va-conseil [data-va-suivant]'); await pg.waitForTimeout(250);
            await choix(2, 0); await pg.waitForTimeout(400);
            await choix(3, 1); await pg.waitForTimeout(500);
        } },
        { zone: 'vitrine', nom: 'contact', url: (l) => `/shop/kontakt?lang=${l}` },
        { zone: 'vitrine', nom: 'regulamin', url: (l) => `/shop/regulamin?lang=${l}` },
        { zone: 'vitrine', nom: 'prywatnosc', url: (l) => `/shop/prywatnosc?lang=${l}` },
        { zone: 'vitrine', nom: '404', url: (l) => `/shop/nexiste-pas?lang=${l}` },
    ];
    for (const s of PRODUITS) p.push({ zone: 'vitrine', nom: 'p-' + s, url: (l) => `/shop/p/${s}?lang=${l}` });
    if (PRODUITS[0]) p.push({ zone: 'vitrine', nom: 'p-abonnement', url: (l) => `/shop/p/${PRODUITS.find((x) => x.startsWith('handlowiec')) || PRODUITS[0]}?abonnement=1&lang=${l}` });
    return p.map((x) => ({ ...x, roles: ['public'] }));
}
function pagesClient() {
    const T = (p, q = '') => (l) => `/trooper/?p=${p}${q}&lang=${l}`;
    const tous = ['proprio', 'franchise', 'membre'];
    const pub = [
        { nom: 'connexion', url: T('connexion') },
        { nom: 'connexion-flash', url: T('accueil'), note: 'redirection vers la connexion avec un message' },
        { nom: 'connexion-email', url: T('connexion', '&par=email') },
        { nom: 'code', url: T('connexion'), avant: async (pg, base, l) => {
            vider(); await pg.fill('main input[name=tel]', SEED.tels.proprio);
            await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]); } },
        { nom: 'code-faux', url: T('connexion'), avant: async (pg, base, l) => {
            vider(); await pg.fill('main input[name=tel]', SEED.tels.proprio);
            await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]);
            await pg.fill('main input[name=code]', '000000');
            await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]); } },
        { nom: 'essai', url: T('essai') },
        { nom: 'essai-agents', url: T('essai', '&agents=commercial,support-client,acheteur') },
        { nom: 'lien', url: T('lien', '&j=0000') },
        { nom: 'lien-invalide', url: T('connexion'), avant: async (pg, base, l) => {
            const r = await pg.goto(`${base}/trooper/?p=lien&j=${'0'.repeat(48)}&lang=${l}`); await pg.click('main form button[type=submit]').catch(() => {}); await pg.waitForLoadState('load'); } },
        { nom: 'rejoindre', url: (l) => `/trooper/?p=rejoindre&i=${SEED.invitation}&lang=${l}` },
        { nom: 'rejoindre-invalide', url: T('rejoindre', '&i=abc') },
    ].map((x) => ({ ...x, zone: 'client', roles: ['public'] }));
    const conn = [
        { nom: 'portable', url: T('portable'), roles: ['sanstel'] },
        { nom: 'portable-changer', url: T('portable'), roles: ['proprio', 'franchise', 'membre', 'independant'] },
        { nom: 'accueil', url: T('accueil'), roles: tous },
        { nom: 'choisir', url: T('choisir'), roles: tous },
        { nom: 'mes-agents', url: T('mes-agents'), roles: tous },
        { nom: 'agent', url: (l, r) => `/trooper/?p=agent&id=${r === 'franchise' ? 4 : SEED.poste}&lang=${l}`, roles: tous },
        { nom: 'taches', url: T('taches'), roles: tous },
        { nom: 'tache', url: (l) => `/trooper/?p=tache&id=${SEED.a_valider[0]}&lang=${l}`, roles: ['proprio'] },
        { nom: 'tache-demo', url: (l) => `/trooper/?p=tache&id=${SEED.tache}&lang=${l}`, roles: ['proprio', 'membre'] },
        { nom: 'tache-sms', url: (l) => `/trooper/?p=tache&id=${SEED.sms[0]}&lang=${l}`, roles: ['proprio'] },
        { nom: 'tache-sms-validee', url: (l) => `/trooper/?p=tache&id=${SEED.sms[1]}&lang=${l}`, roles: ['proprio'] },
        { nom: 'validations', url: T('validations'), roles: tous },
        { nom: 'automatisations', url: T('automatisations'), roles: tous },
        { nom: 'admin', url: T('admin'), roles: tous },
        { nom: 'entreprise', url: T('entreprise'), roles: tous },
        { nom: 'marque', url: T('marque'), roles: ['proprio', 'franchise', 'membre', 'independant'] },
        { nom: 'marque-reseau', url: T('marque', '&reseau=1'), roles: ['proprio'] },
        { nom: 'mediatheque', url: T('mediatheque'), roles: ['proprio', 'franchise', 'membre', 'independant'] },
        { nom: 'magasins', url: T('magasins'), roles: ['proprio', 'franchise', 'membre', 'independant'] },
        { nom: 'magasins-edition', url: (l) => `/trooper/?p=magasins&m=${SEED.magasin}&lang=${l}`, roles: ['proprio'] },
        { nom: 'magasins-erreur', url: T('magasins'), roles: ['proprio'], avant: async (pg) => {
            const f = await pg.$('form:has(input[name="nom"])'); if (!f) return;
            await f.$eval('input[name="nom"]', (i) => { i.value = 'X'; i.removeAttribute('minlength'); i.removeAttribute('required'); });
            await Promise.all([pg.waitForLoadState('load'), f.$eval('button[type=submit], input[type=submit]', (b) => b.click())]); await pg.waitForTimeout(200); } },
        { nom: 'agents', url: T('agents'), roles: tous },
        { nom: 'poste', url: (l, r) => `/trooper/?p=poste&id=${r === 'franchise' ? 4 : 2}&lang=${l}`, roles: tous },
        { nom: 'poste-actif', url: (l) => `/trooper/?p=poste&id=${SEED.poste}&lang=${l}`, roles: ['proprio'] },
        { nom: 'connaissances', url: T('connaissances'), roles: tous },
        { nom: 'connexions', url: T('connexions'), roles: tous },
        { nom: 'connexions-nouvelle', url: T('connexions', '&nouvelle=1'), roles: ['proprio'] },
        { nom: 'equipe', url: T('equipe'), roles: tous },
        { nom: 'equipe-erreur', url: T('equipe'), roles: ['proprio'], avant: async (pg) => {
            const f = await pg.$('form:has(input[name="email"])'); if (!f) return;
            await f.$eval('input[name="email"]', (i) => { i.type = 'text'; i.value = 'pas-une-adresse'; i.removeAttribute('required'); });
            await Promise.all([pg.waitForLoadState('load'), f.$eval('button[type=submit]', (b) => b.click())]); await pg.waitForTimeout(200); } },
        { nom: 'conso', url: T('conso'), roles: tous },
        { nom: 'abonnement', url: T('abonnement'), roles: tous },
        { nom: 'recharge', url: T('recharge'), roles: tous },
        { nom: 'confidentialite', url: T('confidentialite'), roles: tous },
        { nom: 'page-inconnue', url: T('nexiste-pas'), roles: ['proprio'] },
    ].map((x) => ({ ...x, zone: 'client' }));
    return [...pub, ...conn];
}
function pagesConsole() {
    const C = (q) => () => `/backoffice/${q}`;
    return [
        { nom: 'agenci', url: C('agenci.php') },
        { nom: 'agenci-commercial', url: C('agenci.php?kod=commercial') },
        { nom: 'firmy', url: C('firmy.php') },
        { nom: 'firmy-fiche', url: C('firmy.php?id=1') },
        { nom: 'firmy-solde', url: () => `/backoffice/firmy.php?id=${SEED.firma_solde}` },
        { nom: 'marki', url: C('marki.php') },
        { nom: 'marki-fiche', url: () => `/backoffice/marki.php?id=${SEED.marque}` },
        { nom: 'marki-sklep', url: () => `/backoffice/marki.php?id=${SEED.marque}&sklep=${SEED.magasin}#sklep` },
    ].map((x) => ({ ...x, zone: 'console', roles: ['console'], langs: ['pl'] }));
}

// ---- la mesure, dans la page ----------------------------------------------------
// Tout le calcul se fait dans le navigateur : il voit les boîtes réelles.
function mesurer(opts) {
    const W = opts.largeur;
    const PAD = W <= 390 ? 8 : 12;
    const de = document.documentElement;
    const res = [];
    // Un dialogue modal ouvert (le conseiller) : on ne mesure que lui, la page derrière est voilée.
    const RACINE = document.querySelector('dialog[open]') || document.body;
    const cs = (e, p) => getComputedStyle(e, p);
    const sel = (e) => {
        if (!e || e.nodeType !== 1) return '';
        const part = (x) => {
            let s = x.tagName.toLowerCase();
            const cl = [...x.classList].filter((c) => !/^(is-|js-)/.test(c)).slice(0, 3);
            if (cl.length) s += '.' + cl.join('.');
            else if (x.getAttribute('name')) s += `[name="${x.getAttribute('name')}"]`;
            return s;
        };
        const ch = [];
        let x = e;
        for (let i = 0; x && x.nodeType === 1 && x !== document.body && i < 4; i++, x = x.parentElement) ch.unshift(part(x));
        return ch.join(' > ');
    };
    const cle = (e) => {   // la clé de regroupement : la feuille et son parent, sans indices
        const p = (x) => x.tagName.toLowerCase() + [...x.classList].filter((c) => !/^(is-|js-)/.test(c)).slice(0, 3).map((c) => '.' + c).join('');
        return (e.parentElement && e.parentElement !== document.body ? p(e.parentElement) + ' > ' : '') + p(e);
    };
    const txt = (e) => (e.innerText || e.value || e.getAttribute('alt') || e.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim().slice(0, 60);
    const R = (r) => ({ x: Math.round(r.left + scrollX), y: Math.round(r.top + scrollY), w: Math.round(r.width), h: Math.round(r.height) });

    // Visible ? (display, visibility, opacité, sr-only, <details> fermé, dialogue fermé)
    const visCache = new Map();
    function visible(e) {
        if (visCache.has(e)) return visCache.get(e);
        let v = true;
        const s = cs(e);
        if (s.display === 'none' || s.visibility === 'hidden' || s.visibility === 'collapse' || Number(s.opacity) < 0.05) v = false;
        else if (s.clip === 'rect(0px, 0px, 0px, 0px)' || s.clipPath === 'inset(50%)') v = false;
        else if (e.parentElement && e.parentElement.tagName === 'DETAILS' && !e.parentElement.open && e.tagName !== 'SUMMARY') v = false;
        else if (e.tagName === 'DIALOG' && !e.open) v = false;
        else if (e.parentElement && e.parentElement !== document.documentElement) v = visible(e.parentElement);
        visCache.set(e, v);
        return v;
    }
    // Le rectangle de découpe des ancêtres (overflow ≠ visible).
    function clipDe(e, soi) {
        let c = { l: -1e9, t: -1e9, r: 1e9, b: 1e9 };
        for (let x = soi ? e : e.parentElement; x && x !== document.body; x = x.parentElement) {
            const s = cs(x);
            if (s.overflowX !== 'visible' || s.overflowY !== 'visible') {
                const r = x.getBoundingClientRect();
                if (s.overflowX !== 'visible') { c.l = Math.max(c.l, r.left); c.r = Math.min(c.r, r.right); }
                if (s.overflowY !== 'visible') { c.t = Math.max(c.t, r.top); c.b = Math.min(c.b, r.bottom); }
            }
        }
        return c;
    }
    const inter = (a, b) => Math.max(0, Math.min(a.r, b.r) - Math.max(a.l, b.l)) * Math.max(0, Math.min(a.b, b.b) - Math.max(a.t, b.t));
    const toBox = (r) => ({ l: r.left, t: r.top, r: r.right, b: r.bottom });
    const clipBox = (b, c) => ({ l: Math.max(b.l, c.l), t: Math.max(b.t, c.t), r: Math.min(b.r, c.r), b: Math.min(b.b, c.b) });
    const vide = (b) => b.r - b.l < 1 || b.b - b.t < 1;
    function fixe(e) { for (let x = e; x && x !== document.body && x !== RACINE; x = x.parentElement) { const p = cs(x).position; if (p === 'fixed' || p === 'sticky') return true; } return false; }
    function decoratif(e) {
        for (let x = e; x && x !== document.body && x !== RACINE; x = x.parentElement) {
            const s = cs(x);
            if ((s.position === 'absolute' || s.position === 'fixed') && s.pointerEvents === 'none') return true;
            if (x.getAttribute('aria-hidden') === 'true' && (s.position === 'absolute')) return true;
        }
        return false;
    }
    const bgDe = (e) => { const c = cs(e).backgroundColor; return c && c !== 'transparent' && !/rgba\([^)]*,\s*0\)$/.test(c) ? c : null; };
    const fondEffectif = (e) => { for (let x = e; x; x = x.parentElement) { const b = bgDe(x); if (b) return b; } return 'rgb(255, 255, 255)'; };
    const bordure = (e) => { const s = cs(e); return ['Top', 'Right', 'Bottom', 'Left'].some((k) => parseFloat(s['border' + k + 'Width']) > 0 && s['border' + k + 'Style'] !== 'none' && !/rgba\([^)]*,\s*0\)$|transparent/.test(s['border' + k + 'Color'])); };
    // Un cadre : les quatre côtés tracés (un filet de séparation d'un seul côté n'en fait pas une boîte).
    const cadre = (e) => { const s = cs(e); return ['Top', 'Right', 'Bottom', 'Left'].every((k) => parseFloat(s['border' + k + 'Width']) > 0 && s['border' + k + 'Style'] !== 'none' && !/rgba\([^)]*,\s*0\)$|transparent/.test(s['border' + k + 'Color'])); };
    const ombre = (e) => cs(e).boxShadow !== 'none';
    const habille = (e) => { const b = bgDe(e); return bordure(e) || ombre(e) || (b && b !== fondEffectif(e.parentElement || document.body)); };

    // ---- les feuilles ----
    const CTRL = new Set(['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'IMG', 'VIDEO', 'svg', 'CANVAS', 'IFRAME', 'PROGRESS', 'METER']);
    const tous = [...RACINE.querySelectorAll('*')].filter((e) => !['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'BR', 'OPTION', 'DATALIST', 'TITLE'].includes(e.tagName) && !e.closest('svg:not(:scope)') && visible(e));
    const feuilles = [];
    // Un lien « bouton » : sa classe le dit, ou il est habillé, bas (≤ 56 px) et sans bloc dedans (une carte-lien n'est pas un bouton).
    const commeBouton = (e) => e.tagName === 'A' && (/\b(btn|va-btn|bouton|button)\b/.test(e.className)
        || (habille(e) && e.getBoundingClientRect().height <= 56 && ![...e.querySelectorAll('*')].some((x) => !cs(x).display.startsWith('inline') && cs(x).display !== 'none')));
    for (const e of tous) {
        if (e.tagName === 'INPUT' && e.type === 'hidden') continue;
        const directTxt = [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim() !== '');
        const ctrl = CTRL.has(e.tagName) || commeBouton(e);
        const s = cs(e);
        const pastille = directTxt && habille(e) && s.display !== 'block' && e.getBoundingClientRect().width < 260;   // badge, étiquette
        if (!ctrl && !directTxt) continue;
        if (fixe(e) || decoratif(e)) continue;
        const clip = clipDe(e, !(ctrl || pastille));   // le texte est aussi rogné par sa propre boîte (ellipsis, line-clamp)
        let boites = [];
        if (ctrl || pastille) {
            const b = clipBox(toBox(e.getBoundingClientRect()), clip);
            if (!vide(b)) boites.push(b);
        } else {
            // Le texte propre de l'élément (nœuds texte directs), ramené à la hauteur de ligne :
            // la zone de contenu d'une police (Baloo 2 : grande) dépasse la ligne et chevaucherait sa voisine.
            const lh = parseFloat(s.lineHeight) || parseFloat(s.fontSize) * 1.2;
            for (const n of e.childNodes) {
                if (n.nodeType !== 3 || n.textContent.trim() === '') continue;
                const rg = document.createRange(); rg.selectNodeContents(n);
                for (const r of rg.getClientRects()) {
                    if (r.width < 1) continue;
                    const trop = Math.max(0, (r.height - lh) / 2);
                    const b = clipBox({ l: r.left, t: r.top + trop, r: r.right, b: r.bottom - trop }, clip);
                    if (!vide(b)) boites.push(b);
                }
            }
        }
        if (!boites.length) continue;
        const blocParent = (() => { for (let x = e; x; x = x.parentElement) { const d = cs(x).display; if (!d.startsWith('inline')) return x; } return null; })();
        feuilles.push({ e, boites, ctrl: ctrl || pastille, inline: s.display.startsWith('inline') && !ctrl, bloc: blocParent });
    }

    // ---- overflow-x ----
    if (de.scrollWidth > de.clientWidth + 1) {
        // le coupable : la feuille ou la boîte la plus large qui dépasse
        let pire = null, max = de.clientWidth;
        for (const e of tous) { const r = e.getBoundingClientRect(); if (r.right > max + 1 && !fixe(e)) { const s = cs(e); if (s.position !== 'absolute' || true) { max = r.right; pire = e; } } }
        res.push({ type: 'overflow-x', cle: pire ? cle(pire) : 'html', sel: pire ? sel(pire) : 'html', txt: pire ? txt(pire) : '', val: de.scrollWidth - de.clientWidth, rects: pire ? [R(pire.getBoundingClientRect())] : [] });
    }

    // ---- collisions ----
    const ord = feuilles.map((f) => ({ ...f, t: Math.min(...f.boites.map((b) => b.t)), b: Math.max(...f.boites.map((b) => b.b)) })).sort((a, b) => a.t - b.t);
    for (let i = 0; i < ord.length; i++) {
        const A = ord[i];
        for (let j = i + 1; j < ord.length && ord[j].t < A.b; j++) {
            const B = ord[j];
            if (A.e.contains(B.e) || B.e.contains(A.e)) continue;
            if (A.inline && B.inline && A.bloc === B.bloc) continue;           // même ligne de texte
            if ((A.inline && B.e === A.bloc) || (B.inline && A.e === B.bloc)) continue;
            // un libellé et son contrôle imbriqué (label > input) : ancêtre commun direct « label »
            let aire = 0;
            for (const a of A.boites) for (const b of B.boites) aire += inter(a, b);
            if (aire > 2) {
                const ra = A.e.getBoundingClientRect(), rb = B.e.getBoundingClientRect();
                res.push({ type: 'collision', cle: cle(A.e) + '  ×  ' + cle(B.e), sel: sel(A.e) + '  ×  ' + sel(B.e), txt: txt(A.e) + '  ×  ' + txt(B.e), val: Math.round(aire), rects: [R(ra), R(rb)] });
            }
        }
    }

    // ---- texte coupé ----
    for (const e of tous) {
        const s = cs(e);
        const hx = ['hidden', 'clip'].includes(s.overflowX), hy = ['hidden', 'clip'].includes(s.overflowY);
        if (!hx && !hy) continue;
        if (!e.innerText || !e.innerText.trim()) continue;
        if (e.getBoundingClientRect().width <= 2) continue;
        // Une coupe voulue (ellipse ou nombre de lignes limité) qui porte le texte entier en « title » : lisible au survol.
        const coupeVoulue = s.textOverflow === 'ellipsis' || (s.webkitLineClamp && s.webkitLineClamp !== 'none');
        if (coupeVoulue && e.hasAttribute('title')) continue;
        if (fixe(e) && s.position === 'fixed') continue;
        const dx = hx && e.scrollWidth > e.clientWidth + 1, dy = hy && e.scrollHeight > e.clientHeight + 1;
        if (dx || dy) res.push({ type: 'texte-coupe', cle: cle(e), sel: sel(e), txt: txt(e), val: dx ? e.scrollWidth - e.clientWidth : e.scrollHeight - e.clientHeight, axe: dx ? 'x' : 'y', ellipsis: s.textOverflow === 'ellipsis' || (s.webkitLineClamp && s.webkitLineClamp !== 'none'), rects: [R(e.getBoundingClientRect())] });
    }

    // ---- boutons : deux lignes, débordement ----
    const boutons = tous.filter((e) => (e.tagName === 'BUTTON' || (e.tagName === 'INPUT' && ['submit', 'button'].includes(e.type)) || commeBouton(e) || e.getAttribute('role') === 'button') && !fixe(e));
    for (const e of boutons) {
        const r = e.getBoundingClientRect();
        if (r.width < 2) continue;
        // Un bouton qui porte des blocs (nom + rôle l'un sous l'autre) est sur deux lignes par construction.
        if ([...e.querySelectorAll('*')].some((x) => ['block', 'flex', 'grid', 'list-item'].includes(cs(x).display))) continue;
        // Les lignes du TEXTE seul (une icône plus haute que le texte n'est pas une deuxième ligne).
        const tops = [];
        const marche = document.createTreeWalker(e, NodeFilter.SHOW_TEXT);
        for (let n = marche.nextNode(); n; n = marche.nextNode()) {
            if (!n.textContent.trim()) continue;
            const rg = document.createRange(); rg.selectNodeContents(n);
            for (const x of rg.getClientRects()) if (x.width > 1) tops.push(x.top + x.height / 2);
        }
        tops.sort((a, b) => a - b);
        const lignes = new Set(); let der = -1e9;
        for (const t of tops) { if (t - der > 6) lignes.add(t); der = t; }
        // Les puces d'exemple (page agent) et les choix du conseiller (vitrine) sont des phrases : deux lignes voulues.
        if (e.matches('.exemple, .va-choix') && !(e.scrollWidth > e.clientWidth + 1)) continue;
        if (lignes.size > 1 && (e.innerText || '').trim().length > 0) res.push({ type: 'bouton-2-lignes', cle: cle(e), sel: sel(e), txt: txt(e), val: lignes.size, rects: [R(r)] });
        // Débordement du libellé : la largeur de son contenu (pas scrollWidth, qui compte aussi le
        // pseudo-élément transparent qui agrandit la zone de toucher).
        else if (e.tagName !== 'INPUT' && (() => { const rg = document.createRange(); rg.selectNodeContents(e); return rg.getBoundingClientRect().width > e.clientWidth + 1; })()) res.push({ type: 'bouton-2-lignes', cle: cle(e), sel: sel(e), txt: txt(e), val: e.scrollWidth - e.clientWidth, deborde: true, rects: [R(r)] });
    }

    // ---- voisins serrés ----
    const inter2 = tous.filter((e) => !fixe(e) && (['BUTTON', 'SELECT', 'TEXTAREA'].includes(e.tagName) || (e.tagName === 'INPUT' && !['hidden', 'checkbox', 'radio'].includes(e.type)) || commeBouton(e)))
        .map((e) => ({ e, r: e.getBoundingClientRect() })).filter((x) => x.r.width > 1 && x.r.height > 1);
    for (let i = 0; i < inter2.length; i++) for (let j = i + 1; j < inter2.length; j++) {
        const a = inter2[i], b = inter2[j];
        if (a.e.contains(b.e) || b.e.contains(a.e)) continue;
        const ov = (p1, p2, q1, q2) => Math.min(p2, q2) - Math.max(p1, q1);
        const vy = ov(a.r.top, a.r.bottom, b.r.top, b.r.bottom), vx = ov(a.r.left, a.r.right, b.r.left, b.r.right);
        let gap = null, sens = '';
        if (vy > 4 && vx <= 0) { gap = -vx; sens = 'horizontal'; }
        else if (vx > 4 && vy <= 0) { gap = -vy; sens = 'vertical'; }
        if (gap !== null && gap < 8) res.push({ type: 'serre', cle: cle(a.e) + '  |  ' + cle(b.e), sel: sel(a.e) + '  |  ' + sel(b.e), txt: txt(a.e) + '  |  ' + txt(b.e), val: Math.round(gap * 10) / 10, sens, rects: [R(a.r), R(b.r)] });
    }

    // ---- padding : feuille trop près du bord intérieur de sa boîte ----
    const estBoite = (x) => {
        if (['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA', 'A', 'LABEL', 'IMG', 'svg', 'HTML', 'BODY', 'MAIN', 'TD', 'TH', 'TR', 'TBODY', 'THEAD', 'TABLE', 'OPTION'].includes(x.tagName)) return false;
        const r = x.getBoundingClientRect();
        if (r.width < 60 || r.height < 36) return false;
        const s = cs(x);
        if (s.display.startsWith('inline') && s.display !== 'inline-block' && s.display !== 'inline-flex' && s.display !== 'inline-grid') return false;
        const b = bgDe(x);
        return cadre(x) || ombre(x) || (b && b !== fondEffectif(x.parentElement || document.body));
    };
    const boiteCache = new Map();
    const boiteDe = (e) => { for (let x = e.parentElement; x && x !== document.body; x = x.parentElement) { if (!boiteCache.has(x)) boiteCache.set(x, estBoite(x)); if (boiteCache.get(x)) return x; } return null; };
    const vus = new Set();
    for (const f of feuilles) {
        const bx = boiteDe(f.e);
        if (!bx || fixe(bx)) continue;
        const s = cs(bx), r = bx.getBoundingClientRect();
        const inn = { l: r.left + parseFloat(s.borderLeftWidth), r: r.right - parseFloat(s.borderRightWidth), t: r.top + parseFloat(s.borderTopWidth), b: r.bottom - parseFloat(s.borderBottomWidth) };
        // Média pleine largeur (bord à bord voulu) : exclu.
        if (['IMG', 'svg', 'VIDEO', 'CANVAS', 'IFRAME'].includes(f.e.tagName) && f.e.getBoundingClientRect().width >= (inn.r - inn.l) * 0.9) continue;
        // Une boîte qui ne fait qu'habiller une seule ligne de texte (pastille, bandeau d'une ligne) se mesure aussi.
        const u = { l: Math.min(...f.boites.map((b) => b.l)), t: Math.min(...f.boites.map((b) => b.t)), r: Math.max(...f.boites.map((b) => b.r)), b: Math.max(...f.boites.map((b) => b.b)) };
        const d = { gauche: u.l - inn.l, droite: inn.r - u.r, haut: u.t - inn.t, bas: inn.b - u.b };
        // La découpe de la boîte (overflow hidden) : un enfant qui en sort sur un côté rogné n'est pas un défaut de padding.
        if (f.e.tagName === 'LEGEND') delete d.haut;   // la légende est posée sur le cadre, par nature
        // Une boîte qui défile (bande de chiffres, dialogue plus haut que l'écran) coupe son contenu sur
        // l'axe du défilement par construction : ce bord-là n'est pas un padding.
        if (['auto', 'scroll'].includes(s.overflowX) && bx.scrollWidth > bx.clientWidth + 1) { delete d.gauche; delete d.droite; }
        if (['auto', 'scroll'].includes(s.overflowY) && bx.scrollHeight > bx.clientHeight + 1) { delete d.haut; delete d.bas; }
        const cotes = Object.entries(d).filter(([k, v]) => v < PAD - 0.5 && v > -40);
        if (!cotes.length) continue;
        const [cote, v] = cotes.sort((a, b) => a[1] - b[1])[0];
        const k = cle(bx) + ' ⟶ ' + cle(f.e) + ' (' + cote + ')';
        if (vus.has(k)) continue;
        vus.add(k);
        res.push({ type: 'padding', cle: k, sel: sel(bx) + '  ⟶  ' + sel(f.e), txt: txt(f.e), val: Math.round(v * 10) / 10, cote, rects: [R(r), R(f.e.getBoundingClientRect())] });
    }

    // ---- cellule éclatée : une cellule de tableau en flex « space-between » (tableau réactif) dont le
    //      contenu a plusieurs morceaux : ils s'écartent sur toute la largeur, un morceau flotte au milieu.
    for (const e of tous) {
        if (e.tagName !== 'TD' && e.tagName !== 'TH') continue;
        const s = cs(e);
        if (!s.display.includes('flex') || s.justifyContent !== 'space-between' || s.flexDirection.startsWith('column')) continue;
        const morceaux = [...e.childNodes].filter((n) => (n.nodeType === 3 && n.textContent.trim() !== '') || (n.nodeType === 1 && visible(n) && cs(n).position !== 'absolute'));
        const avant = cs(e, '::before').content;
        const n = morceaux.length + (avant && avant !== 'none' && avant !== 'normal' ? 1 : 0);
        if (n >= 3) {
            const rs = morceaux.filter((m) => m.nodeType === 1).map((m) => m.getBoundingClientRect());
            const ligne = rs.length >= 2 && rs.every((r) => Math.abs(r.top - rs[0].top) < 6);
            if (ligne || morceaux.length >= 2) res.push({ type: 'cellule-eclatee', cle: cle(e), sel: sel(e), txt: txt(e), val: n, rects: [R(e.getBoundingClientRect())] });
        }
    }

    // ---- cibles tactiles (390) ----
    if (W <= 390) {
        const nav = tous.filter((e) => !fixe(e) || true).filter((e) => (e.tagName === 'BUTTON' || (e.tagName === 'INPUT' && ['submit', 'button'].includes(e.type)) || commeBouton(e) || e.getAttribute('role') === 'button'
            || (e.tagName === 'A' && e.closest('nav, header, .menu, .va-nav, .va-langues, .langues'))));
        for (const e of nav) {
            const r = e.getBoundingClientRect();
            if (r.width < 1 || r.height < 1) continue;
            // La zone de toucher : la boîte, ou un pseudo-élément transparent posé dessus pour l'agrandir
            // (::before / ::after en position absolue) ; on garde la plus grande des deux.
            let w = r.width, h = r.height;
            for (const ps of ['::before', '::after']) {
                const p = cs(e, ps);
                if (!p.content || p.content === 'none' || p.content === 'normal' || p.position !== 'absolute' || p.display === 'none') continue;
                w = Math.max(w, parseFloat(p.width) || 0); h = Math.max(h, parseFloat(p.height) || 0);
            }
            if (w < 40 || h < 40) res.push({ type: 'cible-tactile', cle: cle(e), sel: sel(e), txt: txt(e), val: `${Math.round(w)}×${Math.round(h)}`, rects: [R(r)] });
        }
    }

    // ---- texte hors de la fenêtre ----
    for (const f of feuilles) {
        for (const b of f.boites) {
            if (b.r > de.clientWidth + 1 || b.l < -1) {
                // dans un conteneur qui défile horizontalement : voulu
                let defile = false;
                for (let x = f.e.parentElement; x && x !== document.body; x = x.parentElement) { const s = cs(x); if (['auto', 'scroll'].includes(s.overflowX)) { defile = true; break; } }
                if (!defile) { res.push({ type: 'hors-ecran', cle: cle(f.e), sel: sel(f.e), txt: txt(f.e), val: Math.round(b.r - de.clientWidth), rects: [R(f.e.getBoundingClientRect())] }); }
                break;
            }
        }
    }
    return { res, feuilles: feuilles.length, titre: document.title, h: de.scrollHeight };
}

// ---- entourer en rouge ----------------------------------------------------------
async function entourer(pg, constats) {
    await pg.evaluate((cs) => {
        document.querySelectorAll('.__audit').forEach((x) => x.remove());
        let n = 0;
        for (const c of cs) for (const r of c.rects || []) {
            if (n++ > 80) return;
            const d = document.createElement('div');
            d.className = '__audit';
            const col = c.type === 'padding' ? '#ff00aa' : c.type === 'cible-tactile' ? '#ff8800' : '#ff0000';
            d.style.cssText = `position:absolute;left:${r.x - 2}px;top:${r.y - 2}px;width:${r.w + 4}px;height:${r.h + 4}px;border:2px solid ${col};pointer-events:none;z-index:2147483647;box-sizing:border-box`;
            document.body.appendChild(d);
        }
        if (getComputedStyle(document.body).position === 'static') document.body.style.position = 'relative';
    }, constats);
}

// ---- connexion ------------------------------------------------------------------
const EMAILS = () => ({ proprio: SEED.comptes.proprio, franchise: SEED.comptes.franchise, membre: SEED.comptes.membre, independant: SEED.comptes.independant, sanstel: SEED.comptes.sanstel });
async function connecter(ctx, base, role, largeur) {
    const pg = await ctx.newPage();
    if (role === 'console') {
        await pg.goto(base + '/backoffice/login.php');
        await pg.fill('input[name=email]', SEED.console.email.replace('%d', String(largeur)));
        await pg.fill('input[name=password]', SEED.console.mdp);
        await Promise.all([pg.waitForNavigation(), pg.click('form button[type=submit]')]);
        if (pg.url().includes('login.php')) throw new Error('connexion à la console refusée : ' + SEED.console.email.replace('%d', String(largeur)) + ' ' + (await pg.textContent('main, body')).replace(/\s+/g, ' ').slice(0, 200));
    } else if (SEED.tels[role]) {
        // Le SMS est actif : on entre comme un membre, par son numéro et le code reçu.
        vider();
        await pg.goto(`${base}/trooper/?p=connexion&lang=fr`);
        await pg.fill('main input[name=tel]', SEED.tels[role]);
        await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]);
        await pg.fill('main input[name=code]', codeRecu(SEED.tels[role]));
        await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]);
        if (/p=(connexion|code)/.test(pg.url())) throw new Error('connexion à l\'espace client refusée : ' + role);
    } else if (role !== 'public') {
        await pg.goto(`${base}/trooper/?p=lien&j=${jeton(EMAILS()[role])}`);
        await Promise.all([pg.waitForNavigation(), pg.click('main form button[type=submit]')]);
        if (pg.url().includes('p=connexion')) throw new Error('connexion à l\'espace client refusée : ' + role);
    }
    await pg.close();
}

// ---- le travail -------------------------------------------------------------------
(async () => {
    const base = await demarrer();
    // Les fiches produits de la vitrine, telles que l'accueil les nomme.
    const html = await (await fetch(base + '/shop/')).text();
    for (const m of html.matchAll(/href="\/shop\/p\/([^"?#]+)"/g)) if (!PRODUITS.includes(m[1])) PRODUITS.push(m[1]);

    const pages = [
        ...(ZONES.includes('vitrine') ? pagesVitrine() : []),
        ...(ZONES.includes('client') ? pagesClient() : []),
        ...(ZONES.includes('console') ? pagesConsole() : []),
    ].filter((p) => !FILTRE || FILTRE.test(p.zone + '_' + p.nom));

    // Groupes (rôle, largeur) : un contexte de navigateur, une session.
    const groupes = new Map();
    for (const p of pages) for (const role of p.roles) {
        if (role !== 'console' && !ROLES.includes(role)) continue;
        for (const w of (p.largeurs || WIDTHS).filter((x) => WIDTHS.includes(x))) {
            const k = role + '@' + w;
            if (!groupes.has(k)) groupes.set(k, []);
            for (const l of (p.langs || LANGS)) groupes.get(k).push({ p, role, w, l });
        }
    }
    const navigateur = await chromium.launch();
    const resultats = [];
    const file = [...groupes.entries()];
    let fait = 0; const total = [...groupes.values()].reduce((a, b) => a + b.length, 0);
    let verrou = Promise.resolve();
    async function ouvrier() {
        while (file.length) {
            const [k, jobs] = file.shift();
            const [role, w] = [k.split('@')[0], Number(k.split('@')[1])];
            const ctx = await navigateur.newContext({ viewport: { width: w, height: HAUTEURS[w] || 900 }, deviceScaleFactor: 1, locale: 'fr-FR' });
            // Une connexion à la fois : SQLite n'aime pas quatre écritures de session simultanées.
            const essai = async () => { for (let i = 1; ; i++) { try { return await connecter(ctx, base, role, w); } catch (e) { if (i >= 3) throw e; await new Promise((r) => setTimeout(r, 500 * i)); } } };
            const tour = verrou.then(essai);
            verrou = tour.catch(() => {});
            await tour;
            const pg = await ctx.newPage();
            for (const j of jobs) {
                const nom = `${j.p.zone}_${j.p.nom}_${j.l}_${j.w}${['public', 'console', 'proprio'].includes(j.role) ? '' : '_' + j.role}`;
                const r = { zone: j.p.zone, page: j.p.nom, lang: j.l, largeur: j.w, role: j.role, nom, constats: [], erreur: null };
                try {
                    const url = base + j.p.url(j.l, j.role);
                    const rep = await pg.goto(url, { waitUntil: 'load' });
                    r.code = rep ? rep.status() : 0;
                    if (j.p.avant) await j.p.avant(pg, base, j.l);
                    await pg.evaluate(() => document.fonts && document.fonts.ready);
                    // Les images paresseuses (loading="lazy") : on fait défiler la page pour les charger, puis on remonte.
                    await pg.evaluate(async () => {
                        document.querySelectorAll('img[loading="lazy"]').forEach((i) => { i.loading = 'eager'; });
                        for (let y = 0; y < document.documentElement.scrollHeight; y += innerHeight) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 30)); }
                        scrollTo(0, 0);
                        await Promise.all([...document.images].filter((i) => !i.complete).map((i) => new Promise((r) => { i.onload = i.onerror = r; setTimeout(r, 3000); })));
                        await Promise.all([...document.images].map((i) => i.decode ? i.decode().catch(() => {}) : null));
                    });
                    await pg.waitForTimeout(80);
                    r.url = pg.url().replace(base, '');
                    if (j.role === 'console' && r.url.includes('login.php')) throw new Error('session de console perdue');
                    const m = await pg.evaluate(mesurer, { largeur: j.w });
                    r.constats = m.res; r.feuilles = m.feuilles; r.titre = m.titre;
                    if (TEXTES) r.texte = await pg.evaluate(() => document.body.innerText);
                    const revue = REVUE && ((j.w === 390 && (j.l === 'pl' || j.l === 'nl')) || (j.w === 1440 && (j.l === 'fr' || j.p.zone === 'console')));
                    if (revue) await pg.screenshot({ path: path.join(OUT, 'revue', nom + '.png'), fullPage: true });
                    if (TOUT_CAPTURER && !r.constats.length) {
                        r.capture = path.join('captures', nom + '.png');
                        await pg.screenshot({ path: path.join(OUT, r.capture), fullPage: true });
                    }
                    if (r.constats.length) {
                        if (!TOUT_CAPTURER) await entourer(pg, r.constats);
                        r.capture = path.join('captures', nom + '.png');
                        await pg.screenshot({ path: path.join(OUT, r.capture), fullPage: true });
                    }
                } catch (e) { r.erreur = String(e && e.message || e).slice(0, 300); }
                resultats.push(r);
                fait++;
                if (fait % 50 === 0) process.stderr.write(`  ${fait}/${total}\n`);
            }
            await ctx.close();
        }
    }
    await Promise.all(Array.from({ length: WORKERS }, ouvrier));
    await navigateur.close();

    // Erreurs PHP du journal du serveur.
    const journal = fs.existsSync(path.join(TMP, 'serveur.log')) ? fs.readFileSync(path.join(TMP, 'serveur.log'), 'utf8') : '';
    const graves = journal.split('\n').filter((l) => /(Fatal error|Parse error|Warning|Deprecated|Notice)/.test(l)).slice(0, 50);

    resultats.sort((a, b) => a.nom.localeCompare(b.nom));
    const propres = resultats.filter((r) => !r.erreur && r.constats.length === 0).length;
    const parType = {};
    for (const r of resultats) for (const c of r.constats) parType[c.type] = (parType[c.type] || 0) + 1;
    fs.writeFileSync(path.join(OUT, 'resultats.json'), JSON.stringify({ date: new Date().toISOString(), combinaisons: resultats.length, propres, parType, erreursPhp: graves, resultats }, null, 1));
    console.log(`combinaisons : ${resultats.length}, propres : ${propres}, erreurs : ${resultats.filter((r) => r.erreur).length}`);
    console.log('constats par type :', JSON.stringify(parType));
    if (graves.length) console.log('journal PHP :', graves.slice(0, 5).join('\n'));
    arreter();
    const echecs = resultats.filter((r) => r.erreur || r.constats.some((c) => STRICT || BLOQUANTS.has(c.type)));
    for (const r of echecs.slice(0, 40)) console.log(`  ÉCHEC ${r.nom} : ${r.erreur || r.constats.filter((c) => STRICT || BLOQUANTS.has(c.type)).map((c) => c.type + ' ' + c.sel + ' (' + c.val + ')').slice(0, 3).join(' ; ')}`);
    console.log(echecs.length ? `ÉCHEC : ${echecs.length} combinaison(s) en défaut` : 'OK : aucun débordement, chevauchement, texte coupé ni voisin serré');
    process.exit(echecs.length ? 1 : 0);
})().catch((e) => { console.error(e); arreter(); process.exit(2); });
