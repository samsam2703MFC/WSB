// Trooper : les parcours dans un navigateur (lot 4 du socle, Task 0, 05/12/2026). Lancé par tests/parcours.php, jamais
// seul : il reçoit en argument (JSON) le site, le journal du faux SMSAPI et ce que le test a semé (le numéro du dirigeant,
// chez les deux clients A et B ; celui de l'exploitant ; les deux questions). Chromium sans options, Playwright résolu
// depuis ce dossier (son node_modules en CI, sinon NODE_PATH). Chaque vérification écrit sa ligne « ✓ » ou « ✗ » (le
// test PHP les compte) ; une étape dont la suite dépend arrête son parcours si elle échoue. Les écrans ne sont pas
// changés pour le test : les sélecteurs sont ceux d'aujourd'hui (public/app.js, public/console/console.js).
import { createRequire } from 'node:module';
import { existsSync, readFileSync } from 'node:fs';

const { chromium, devices } = createRequire(import.meta.url)('playwright');
const D = JSON.parse(process.argv[2] || '{}');
const ATTENTE = 15000;
const REPONSE = 'Salut chef ! Moteurs chauds.';   // la réponse du faux Claude à une question sans mot-clé (tests/faux_claude.php)
const REFUS_SUPPORT = 'accès support en lecture seule';   // TR_SUPPORT_REFUS (src/exploitants.php), en français

class Arret extends Error {}
const ok = (quoi, vrai, detail = '') => {
  console.log(vrai ? `  ✓ ${quoi}` : `  ✗ ${quoi}` + (detail ? ` : ${detail}` : ''));
  return vrai;
};
/** Une étape dont la suite du parcours dépend : son échec l'arrête. */
const exiger = (quoi, vrai, detail = '') => { if (!ok(quoi, vrai, detail)) throw new Arret(quoi); };
/** Attend que f soit vraie dans la page (même à travers un rechargement) ; false au bout de ATTENTE. */
const attendre = (page, f, arg) => page.waitForFunction(f, arg, { timeout: ATTENTE }).then(() => true, () => false);
const texte = (page, s) => page.evaluate((s) => { const e = document.querySelector(s); return e ? e.textContent.trim() : null; }, s);
/** Ce que l'écran montre, pour dire un échec. */
const ecran = (page) => page.evaluate(() => JSON.stringify(Object.fromEntries(['#cx-titre', '#cx-msg', '#etat span', '#bulle', '#toast', '#bandeau-support']
  .map(s => [s, document.querySelector(s) ? document.querySelector(s).textContent.trim().slice(0, 120) : null])))).catch(e => e.message);
/** La page se recharge-t-elle pendant geste ? Un témoin posé avant ne survit qu'à une page qui ne s'est pas rechargée. */
async function rechargee(page, geste) {
  await page.evaluate(() => { window.__parcoursTemoin = 1; });
  const charge = page.waitForEvent('load', { timeout: ATTENTE }).then(() => true, () => false);
  await geste();
  return await charge && await page.evaluate(() => window.__parcoursTemoin === undefined);
}

/** Les SMS partis vers ces chiffres (le journal du faux SMSAPI : une ligne JSON par SMS, to sans « + »). */
function smsVers(chiffres) {
  if (!existsSync(D.sms)) return [];
  return readFileSync(D.sms, 'utf8').split('\n').flatMap(l => { try { return [JSON.parse(l)]; } catch (e) { return []; } })
    .filter(s => s.to === chiffres);
}
/** Le téléphone saisi, le code demandé, puis lu dans le journal (il part après la réponse) et saisi : 6 chiffres, la
 *  page valide d'elle-même. Aucun SMS parti : arrêt. L'appli et la console ont le même écran. */
async function entrerLeCode(page, telSaisi) {
  const chiffres = telSaisi.replace(/\D+/g, '');
  const avant = smsVers(chiffres).length;
  await page.fill('#cx-tel', telSaisi);
  await page.click('#cx-form button[type=submit]');
  await page.waitForSelector('#cx-code', { timeout: ATTENTE });
  let code = '';
  for (let i = 0; i < 100 && !code; i++) {
    const l = smsVers(chiffres);
    const m = l.length > avant ? /\b(\d{6})\b/.exec(String(l[l.length - 1].message || '')) : null;
    if (m) code = m[1]; else await new Promise(r => setTimeout(r, 100));
  }
  exiger('le code SMS lu dans le journal du faux SMSAPI', code !== '', `aucun SMS vers ${chiffres}`);
  await page.fill('#cx-code', code);
}
/** Le dirigeant, de l'écran « Se connecter » de l'appli jusqu'à l'appli ouverte chez client (le choix du compte). */
async function entrerChez(page, client) {
  exiger('sans session : l\'écran « Se connecter »', await attendre(page, () => {
    const c = document.querySelector('#connexion'); return c && !c.hidden && document.querySelector('#cx-titre').textContent === 'Se connecter' && !!document.querySelector('#cx-tel');
  }), await ecran(page));
  await entrerLeCode(page, D.tel);
  exiger('le numéro est chez les deux clients : « Quel compte ? »', await attendre(page, () => document.querySelector('#cx-titre').textContent === 'Quel compte ?'
    && document.querySelectorAll('#cx-corps .choix').length === 2), await ecran(page));
  const comptes = await page.$$eval('#cx-corps .choix b', l => l.map(b => b.textContent));
  ok('… les deux comptes proposés, par leur nom', comptes.join(' | ') === `${D.a.nom} | ${D.b.nom}`, comptes.join(' | '));
  const recharge = await rechargee(page, () => page.click(`#cx-corps .choix[data-client="${client.id}"]`));
  exiger(`le compte ${client.nom} choisi : la page se recharge, l'appli s'ouvre au nom du dirigeant`, recharge && await attendre(page, (nom) =>
    document.querySelector('#connexion').hidden && document.querySelector('#etat span').textContent === nom, D.dirigeant), await ecran(page));
}
/** Écrire une question à Troop (le clavier, puis Envoyer). */
async function demander(page, question) {
  await page.click('#clavier');
  await page.fill('#saisie-txt', question);
  await page.press('#saisie-txt', 'Enter');
}
/** Les réglages ouverts par le bouton au nom de la personne : leur texte. */
async function reglages(page) {
  await page.click('#etat');
  await page.waitForSelector('#feuille-reglages.on #r-sortir', { timeout: ATTENTE });
  return texte(page, '#reglages');
}
/** Un parcours : ses vérifications ; un arrêt (une étape dont la suite dépend) ou une exception l'arrête, en le disant ;
 *  à la fin, aucune erreur JavaScript sur ses pages. */
async function parcours(titre, pages, f) {
  console.log(titre);
  const erreurs = [];
  const suivre = (p) => p.on('pageerror', e => erreurs.push(e.message));
  pages.forEach(suivre);
  let fini = false;
  try { await f(suivre); fini = true; }
  catch (e) { if (!(e instanceof Arret)) ok('arrêt', false, e.message.split('\n')[0]); }
  ok('… aucune erreur JavaScript dans la page', erreurs.length === 0, erreurs.join(' | '));
  return fini;
}

const navigateur = await chromium.launch();
let echec = false;
try {
  const pageAppli = await (await navigateur.newContext({ ...devices['iPhone 13'], locale: 'fr-BE' })).newPage();
  const pageConsole = await (await navigateur.newContext({ viewport: { width: 1280, height: 800 }, locale: 'fr-BE' })).newPage();

  const p1 = await parcours('Parcours 1 : l\'appli, la connexion par code SMS, une question', [pageAppli], async () => {
    await pageAppli.goto(D.site + '/');
    await entrerChez(pageAppli, D.a);
    await demander(pageAppli, D.question);
    const repondu = await attendre(pageAppli, (r) => document.querySelector('#bulle').textContent === r, REPONSE);
    ok('une question : la réponse du faux Claude dans la bulle, sous la question', repondu && await texte(pageAppli, '#dit-pdg') === D.question, await ecran(pageAppli));
  });

  await parcours('Parcours 2 : la console, l\'accès support (lecture seule)', [pageConsole], async (suivre) => {
    await pageConsole.goto(D.site + '/console/');
    exiger('la console sans session : l\'écran « Se connecter »', await attendre(pageConsole, () => !!document.querySelector('#cx-tel')), await ecran(pageConsole));
    await entrerLeCode(pageConsole, D.exploitant);
    exiger('le bon code : « Que veux-tu faire ? »', await attendre(pageConsole, () => [...document.querySelectorAll('h1')].some(h => h.textContent === 'Que veux-tu faire ?')), await ecran(pageConsole));
    await pageConsole.click('a.action[href="#clients"]');
    await pageConsole.click(`a[href="#client/${D.a.id}"]`);
    exiger(`la page du client ${D.a.nom} : « Ouvrir l'appli du client »`, await attendre(pageConsole, () => { const b = document.querySelector('#c-support'); return b && !b.disabled; }), await ecran(pageConsole));
    const [support] = await Promise.all([pageConsole.context().waitForEvent('page', { timeout: ATTENTE }), pageConsole.click('#c-support')]);
    suivre(support);
    exiger('l\'appli du client s\'ouvre dans un nouvel onglet, le bandeau « Accès support, lecture seule »', await attendre(support, () => {
      const b = document.querySelector('#bandeau-support'); return b && !b.hidden && b.offsetHeight > 0 && b.textContent === 'Accès support, lecture seule';
    }), await ecran(support));
    ok('… l\'appli de ce client, au nom de son dirigeant', await attendre(support, (nom) => document.querySelector('#etat span').textContent === nom, D.dirigeant), await ecran(support));
    await demander(support, D.question_support);
    ok('une question en accès support : refusée, dite par un toast', await attendre(support, (m) => {
      const t = document.querySelector('#toast'); return t.classList.contains('on') && t.textContent === m;
    }, REFUS_SUPPORT), await ecran(support));
    await support.click('#tab-questions');
    const lue = await attendre(support, () => !!document.querySelector('#questions .ligne, #questions .vide'));
    const questions = await support.$$eval('#questions .ligne .t b', l => l.map(b => b.textContent));
    ok('… rien n\'est écrit : Questions ne montre que la question du dirigeant', lue && questions.join(' | ') === D.question, questions.join(' | '));
  });

  if (!p1) { console.log('Parcours 3 : se déconnecter, entrer chez l\'autre client'); ok('sauté : il suit le parcours 1, qui s\'est arrêté', false); }
  else await parcours('Parcours 3 : se déconnecter, entrer chez l\'autre client', [pageAppli], async () => {
    ok(`les réglages disent le client ${D.a.nom}`, (await reglages(pageAppli) || '').includes(D.a.nom), await texte(pageAppli, '#reglages'));
    const sortie = await rechargee(pageAppli, () => pageAppli.click('#r-sortir'));
    exiger('« Se déconnecter » : la page se recharge', sortie, await ecran(pageAppli));
    await entrerChez(pageAppli, D.b);
    const vu = await pageAppli.evaluate(() => document.body.innerText);
    ok(`rien de ${D.a.nom} à l'écran : ni son nom, ni la question posée chez lui`, !vu.includes(D.a.nom) && !vu.includes(D.question)
      && await pageAppli.evaluate(() => document.querySelector('#dit-pdg').hidden), vu.replace(/\s+/g, ' ').slice(0, 300));
    await pageAppli.click('#tab-questions');
    ok('… Questions est vide', await attendre(pageAppli, () => [...document.querySelectorAll('#questions .vide')].some(e => e.textContent === 'Pas encore de question. Parle à Troop.')
      && !document.querySelector('#questions .ligne')), await texte(pageAppli, '#questions'));
    await pageAppli.click('#tab-troop');
    const r = await reglages(pageAppli) || '';
    ok(`… les réglages disent le client ${D.b.nom}, plus ${D.a.nom}`, r.includes(D.b.nom) && !r.includes(D.a.nom), r.slice(0, 300));
  });
} catch (e) {
  ok('arrêt', false, e.message.split('\n')[0]);
  echec = true;
} finally {
  await navigateur.close();
}
process.exit(echec ? 1 : 0);
