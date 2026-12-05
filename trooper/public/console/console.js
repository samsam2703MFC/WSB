/* La console de l'exploitant (lot 3 du socle, Task 2). Une page, des écrans par l'adresse (#accueil, #nouveau, #clients,
   #client/<n>, #reglages), l'API ../api/console.php. L'entrée : le code SMS, comme l'appli (le téléphone, puis le code).
   « Nouveau client » : un assistant, un geste par écran, un résumé avant d'enregistrer. Les maquettes :
   docs/maquettes/lot3/console-1..9. Aucune clé n'arrive ici en clair : le serveur les masque (••••1234). Les textes
   passent par t() (../i18n.js, Task 4) : la langue du cookie trooper_langue (les liens FR PL EN NL sous la carte de
   connexion), sinon celle du navigateur, dite par le serveur et chargée avant le premier écran ; les nombres, les mois
   et les dates suivent la langue (Intl). */
(function () {
  'use strict';
  const $ = (s, el) => (el || document).querySelector(s);
  const $$ = (s, el) => [...(el || document).querySelectorAll(s)];
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const API = '../api/console.php';
  const LANGUES = { fr: 'Français', pl: 'Polski', en: 'English', nl: 'Nederlands' };
  const GENRES = () => ({ reseau: t('Réseau'), erp: 'ERP', autre: t('Autre') });
  const S = { exploitant: null, tel: '', reglages: null, edition: '' };
  const page = () => $('#page');

  function toast(t) { const e = $('#toast'); e.textContent = t; e.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => e.classList.remove('on'), 3200); }

  /* ---------------------------------------------------------------- L'API */
  async function requete(corps, qs) {
    const o = corps ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) } : { headers: { Accept: 'application/json' } };
    try {
      const r = await fetch(API + (qs ? '?' + qs : ''), o);
      return { ok: r.ok, statut: r.status, j: await r.json().catch(() => ({})) };
    } catch (e) { return { ok: false, statut: 0, j: { erreur: t('Le serveur ne répond pas. Réessaie.') } }; }
  }
  async function lire(op, qs) {
    const r = await requete(null, 'op=' + encodeURIComponent(op) + (qs ? '&' + qs : ''));
    if (r.statut === 401) { connexion(); throw new Error('connexion'); }
    if (!r.ok) { const e = new Error(r.j.erreur || t('Le serveur ne répond pas. Réessaie.')); e.statut = r.statut; throw e; }
    return r.j;
  }
  async function poster(corps) {
    const r = await requete(corps);
    if (r.statut === 401 && !['code', 'verifier'].includes(corps.op)) { connexion(); throw new Error('connexion'); }
    return r;
  }

  /* ---------------------------------------------------------------- Les écritures */
  const nombre = (v, dec) => (+v).toLocaleString(I18n.locale(), { minimumFractionDigits: dec, maximumFractionDigits: dec });
  const virgule = () => (1.5).toLocaleString(I18n.locale()).charAt(1);   // le séparateur décimal de la langue
  const eur = (v, dec = 2) => (+v).toLocaleString(I18n.locale(), { style: 'currency', currency: 'EUR', minimumFractionDigits: dec, maximumFractionDigits: dec });
  // Un budget : « aucun » (0, sans plafond), sinon en euros (sans décimales s'il est rond).
  const budgetTxt = (b) => +b === 0 ? t('aucun') : eur(b, Number.isInteger(+b) ? 0 : 2);
  const pct = (conso, budget) => Math.round(+conso / +budget * 100);
  const moisNom = (m) => { const [a, n] = String(m).split('-'), d = new Date(Date.UTC(+a, +n - 1, 15));
    return isNaN(d) ? String(m) : d.toLocaleDateString(I18n.locale(), { month: 'long', year: 'numeric', timeZone: 'UTC' }); };
  const deux = (n) => String(n).padStart(2, '0');
  function quand(d) {
    if (!d) return '';
    const q = new Date(String(d).replace(' ', 'T'));
    if (isNaN(q)) return String(d);
    const h = deux(q.getHours()) + ':' + deux(q.getMinutes()), auj = new Date(), hier = new Date(auj.getTime() - 864e5);
    const meme = (a, b) => a.toDateString() === b.toDateString();
    if (meme(q, auj)) return t("aujourd'hui %s", h);
    if (meme(q, hier)) return t('hier %s', h);
    return q.toLocaleDateString(I18n.locale(), q.getFullYear() !== auj.getFullYear() ? { day: '2-digit', month: '2-digit', year: 'numeric' } : { day: '2-digit', month: '2-digit' });
  }
  const date = (d) => { const q = new Date(String(d).replace(' ', 'T')); return isNaN(q) ? String(d) : q.toLocaleDateString(I18n.locale(), { day: '2-digit', month: '2-digit', year: 'numeric' }); };
  function unites(genre, n) {
    n = +n;
    if (genre === 'claude') return n >= 1e6 ? t('%s M jetons', nombre(n / 1e6, 1)) : t('%s jetons', nombre(n, 0));
    if (genre === 'voix') return t('%s caractères', nombre(n, 0));
    if (genre === 'ecoute') return nombre(n, 0) + ' s';
    return nombre(n, 0);
  }
  // « claude-sonnet-5-5 » : « Sonnet 5.5 ».
  function modeleNom(m) {
    const p = String(m).replace(/^claude-/, '').split('-');
    const nom = p.filter(x => !/^\d+$/.test(x)), ver = p.filter(x => /^\d+$/.test(x));
    return nom.map(x => x.charAt(0).toUpperCase() + x.slice(1)).join(' ') + (ver.length ? ' ' + ver.join('.') : '');
  }
  // Un ou plusieurs, par la règle de la langue (I18n.pluriel) : les deux textes, déjà traduits avec leur nombre.
  const pluriel = (n, un, plus) => I18n.pluriel(n, un, plus);
  const genreTxt = (g) => g === 'erp' ? 'ERP' : (GENRES()[g] || g).toLocaleLowerCase(I18n.locale());
  const statutTxt = (s) => ({ actif: t('actif'), suspendu: t('suspendu') }[s] || s);

  /* ---------------------------------------------------------------- Le téléphone (comme l'appli) */
  // Les chiffres E.164 ; null : sans « + », sans 00 et sans 0 en tête, son pays ne se devine pas (l'indicatif manque).
  function telChiffres(t) {
    const b = String(t || '').trim(); let d = b.replace(/\D+/g, '');
    if (!b.startsWith('+')) { if (d.startsWith('00')) d = d.slice(2); else if (d.startsWith('0')) d = '32' + d.slice(1); else if (d) return null; }
    return /^[1-9]\d{7,14}$/.test(d) ? d : '';
  }
  function telLisible(t) {
    const d = String(t || '').replace(/\D+/g, '');
    if (d.length === 11 && d.startsWith('32')) return `+32 ${d.slice(2, 5)} ${d.slice(5, 7)} ${d.slice(7, 9)} ${d.slice(9)}`;
    if (d.length === 11 && d.startsWith('48')) return `+48 ${d.slice(2, 5)} ${d.slice(5, 8)} ${d.slice(8)}`;
    return d ? '+' + d : '';
  }

  /* ---------------------------------------------------------------- Les enveloppes */
  const haut = (droite) => `<header class="haut"><a class="marque" href="#accueil"><span class="tuile">T</span>Trooper <small>${esc(t('Console'))}</small></a><div class="qui">${droite}</div></header>`;
  const pageConsole = (corps) => {
    page().innerHTML = haut(`<button class="lien" type="button" id="sortir">${esc(t('Se déconnecter'))}</button>`) + `<main>${corps}</main>`;   // les maquettes : sans le nom de l'exploitant
    $('#sortir').onclick = sortir;
    window.scrollTo(0, 0);
  };
  const chargement = () => pageConsole(`<p class="doux">${esc(t('Chargement…'))}</p>`);
  const panne = (x) => { if (x.message !== 'connexion') pageConsole(`<p class="err-txt">${esc(x.message)}</p><p><a href="#accueil">${esc(t('Retour'))}</a></p>`); };

  /* ---------------------------------------------------------------- L'entrée : le téléphone, puis le code */
  // redessiner : l'écran dans la langue qu'un lien FR PL EN NL vient de choisir (ce qui était saisi reste).
  function cxEcran(titre, corps, redessiner) {
    page().innerHTML = `<div class="cx-page"><div class="cx" role="dialog" aria-modal="true" aria-labelledby="cx-titre"><div class="cx-tete"><div class="cx-robot" id="cx-robot"></div>
      <h1 id="cx-titre">${esc(titre)}<small>${esc(t('Console Trooper'))}</small></h1></div><div id="cx-corps">${corps}</div></div><div class="cx-pied" id="cx-pied">${I18n.liens(t('Langue'))}</div></div>`;
    if (window.TrooperRobot) $('#cx-robot').innerHTML = window.TrooperRobot.svg('salut');
    I18n.brancher($('#cx-pied'), () => { document.title = t('Trooper · Console'); redessiner(); });
  }
  const occupe = (oui) => { const b = $('#cx-corps button[type=submit]'); if (b) b.disabled = oui; };
  function connexion() { S.exploitant = null; cxTelephone(''); }
  function cxTelephone(erreur) {
    cxEcran(t('Se connecter'), `<form id="cx-form" novalidate><label>${esc(t('Numéro de portable'))}<input type="tel" id="cx-tel" autocomplete="tel" inputmode="tel" value="${esc(S.tel ? telLisible(S.tel) : '')}"></label>
      <button class="btn primaire" type="submit">${esc(t('Recevoir un code'))}</button>
      <p class="${erreur ? 'err' : 'message'}" id="cx-msg" role="status">${esc(erreur || t('Un code de 6 chiffres arrive par SMS.'))}</p></form>`,
      () => { const v = $('#cx-tel').value; cxTelephone(''); $('#cx-tel').value = v; });
    $('#cx-form').onsubmit = async (e) => {
      e.preventDefault();
      const d = telChiffres($('#cx-tel').value);
      if (!d) { $('#cx-msg').className = 'err'; $('#cx-msg').textContent = d === null ? t("Ajoutez l'indicatif du pays, par exemple +48.") : t('Ce numéro est illisible.'); return; }
      occupe(true);
      const r = await poster({ op: 'code', telephone: '+' + d });
      occupe(false);
      if (!r.ok) { $('#cx-msg').className = 'err'; $('#cx-msg').textContent = r.j.erreur || t('Le serveur ne répond pas. Réessaie.'); return; }
      S.tel = d;
      cxCode(r.j.message || '');
    };
    setTimeout(() => $('#cx-tel') && $('#cx-tel').focus(), 100);
  }
  function cxCode(message, erreur) {
    cxEcran(t('Le code'), `<form id="cx-form" novalidate><p class="message">${esc(message)}</p>
      <label>${esc(t('Code reçu au %s', telLisible(S.tel)))}<input class="code" type="text" id="cx-code" inputmode="numeric" autocomplete="one-time-code" maxlength="8"></label>
      <button class="btn primaire" type="submit">${esc(t('Valider'))}</button>
      <p class="err" id="cx-msg" role="status">${esc(erreur || '')}</p>
      <div class="cx-liens"><button class="lien" type="button" id="cx-renvoyer">${esc(t('Renvoyer le code'))}</button><button class="lien" type="button" id="cx-changer">${esc(t('Changer de numéro'))}</button></div></form>`,
      () => { const v = $('#cx-code').value; cxCode(t('Si ce numéro a accès à Trooper, un code vient de partir.')); $('#cx-code').value = v; });
    const champ = $('#cx-code');
    const valider = async () => {
      const code = champ.value.replace(/\D+/g, '');
      if (code.length !== 6) { $('#cx-msg').textContent = t('Le code a 6 chiffres.'); return; }
      occupe(true);
      const r = await poster({ op: 'verifier', telephone: '+' + S.tel, code });
      occupe(false);
      if (!r.ok || !r.j.connecte) { $('#cx-msg').textContent = r.j.erreur || t('Le serveur ne répond pas. Réessaie.'); champ.value = ''; champ.focus(); return; }
      S.exploitant = r.j.exploitant;
      if (!location.hash || location.hash === '#') location.hash = '#accueil'; else rendre();
    };
    $('#cx-form').onsubmit = (e) => { e.preventDefault(); valider(); };
    champ.oninput = () => { if (champ.value.replace(/\D+/g, '').length === 6) valider(); };
    $('#cx-renvoyer').onclick = async () => {
      const r = await poster({ op: 'code', telephone: '+' + S.tel });
      cxCode(r.ok ? (r.j.message || message) : message, r.ok ? '' : (r.j.erreur || t('Le serveur ne répond pas. Réessaie.')));
    };
    $('#cx-changer').onclick = () => cxTelephone('');
    setTimeout(() => champ.focus(), 100);
  }
  async function sortir() {
    await poster({ op: 'sortir' });
    S.tel = ''; history.replaceState(null, '', location.pathname);
    connexion();
  }

  /* ---------------------------------------------------------------- « Que veux-tu faire ? » */
  async function accueil() {
    chargement();
    let n = null, sans = 0;
    try { const j = await lire('clients'); n = j.clients.length; sans = j.clients.filter(c => +c.budget_mois_eur === 0).length; }
    catch (x) { if (x.message === 'connexion') return; }
    const clients = n === null ? `<small>${esc(t('Le tableau de tous les clients.'))}</small>`
      : sans ? `<small class="att-txt">${esc(pluriel(n, t('%d client, dont %d sans budget.', n, sans), t('%d clients, dont %d sans budget.', n, sans)))}</small>`
      : `<small>${esc(pluriel(n, t('%d client.', n), t('%d clients.', n)))}</small>`;
    pageConsole(`<h1 style="margin-bottom:18px">${esc(t('Que veux-tu faire ?'))}</h1><div class="actions-g">
      <a class="action" href="#nouveau"><b>${esc(t('Nouveau client'))}</b><small>${esc(t('Le client, ses sociétés, son dirigeant, son budget.'))}</small></a>
      <a class="action" href="#clients"><b>${esc(t('Les clients'))}</b>${clients}</a>
      <a class="action" href="#reglages"><b>${esc(t('Réglages de la plateforme'))}</b><small>${esc(t('Clés, prix, sous-agents.'))}</small></a></div>`);
  }

  /* ---------------------------------------------------------------- Nouveau client : cinq écrans */
  const A0 = () => ({ etape: 1, nom: '', slug: '', slugTouche: false, langue: 'fr', societes: [], dirigeant: { nom: '', telephone: '', email: '' }, budget: '', erreur: '' });
  let A = A0();
  const ETAPE_DU_CHAMP = { nom: 1, slug: 1, langue_defaut: 1, societes: 2, 'dirigeant.nom': 3, 'dirigeant.telephone': 3, 'dirigeant.email': 3, budget_mois_eur: 4 };
  const slugDe = (t) => String(t).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 40).replace(/-+$/, '');
  const slugValable = (s) => s.length >= 2 && s.length <= 40 && /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(s);   // tr_slug_valable (src/client.php)
  const budgetValable = (b) => { const v = String(b).trim().replace(',', '.'); return /^\d{1,7}(\.\d{1,2})?$/.test(v) && +v > 0 && +v <= 1e6; };
  const emailValable = (e) => e === '' || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e);

  function assistant(titre, corps, gauche, droite) {
    const nom = t('Nouveau client') + (A.nom && A.etape > 1 ? ' · ' + A.nom : '');
    page().innerHTML = haut(`<a href="#accueil" class="quitter" id="quitter">${esc(t('Quitter'))}</a>`)
      + `<div class="ass-page"><div class="ass-haut"><span>${esc(nom)}</span><span>${esc(t('Étape %d sur %d', A.etape, 5))}</span></div>
        <div class="barre"><span style="width:${A.etape * 20}%"></span></div>
        <h1>${esc(titre)}</h1>${corps}<p class="erreur-champ" id="a-err" role="alert">${esc(A.erreur)}</p>
        <div class="ass-actions"><div>${gauche || ''}</div><div class="droite">${droite}</div></div></div>`;
    $('#quitter').onclick = (e) => { if ((A.nom || A.dirigeant.nom) && !confirm(t('Quitter sans créer le client ?'))) e.preventDefault(); else A = A0(); };
    const ret = $('#a-retour'); if (ret) ret.onclick = () => aller(A.etape - 1);
    window.scrollTo(0, 0);
  }
  function aller(n) { A.etape = n; A.erreur = ''; nouveau(); }
  const dire = (t) => { A.erreur = t; $('#a-err').textContent = t; };
  const boutonRetour = () => `<button class="btn grand" type="button" id="a-retour">${esc(t('Retour'))}</button>`;
  const boutonSuivant = () => `<button class="btn primaire grand" type="button" id="a-suivant">${esc(t('Suivant'))}</button>`;

  function nouveau() {
    if (A.etape === 1) return etapeClient();
    if (A.etape === 2) return etapeSocietes();
    if (A.etape === 3) return etapeDirigeant();
    if (A.etape === 4) return etapeBudget();
    return etapeResume();
  }

  function etapeClient() {
    assistant(t('Le client'), `<div class="pile">
      <label>${esc(t('Nom'))}<input type="text" id="a-nom" maxlength="120" value="${esc(A.nom)}" autocomplete="off"></label>
      <label>${esc(t('Identifiant court'))}<span class="slug"><input type="text" id="a-slug" maxlength="40" value="${esc(A.slug)}" autocomplete="off" autocapitalize="off" spellcheck="false"><span class="etat" id="a-slug-etat"></span></span><small>${esc(t('Minuscules, chiffres et tirets.'))}</small></label>
      <div class="pile" style="gap:4px"><span class="lbl" id="l-langue">${esc(t('Langue par défaut'))}</span><div class="seg4" role="group" aria-labelledby="l-langue">${Object.entries(LANGUES).map(([k, n]) => `<button type="button" data-langue="${k}" aria-pressed="${k === A.langue}">${n}</button>`).join('')}</div></div></div>`,
      '', boutonSuivant());
    const etat = $('#a-slug-etat');
    let verif = 0;
    const verifier = async () => {
      const s = A.slug, n = ++verif;
      if (!s) { etat.textContent = ''; return null; }
      if (!slugValable(s)) { etat.className = 'etat err-txt'; etat.textContent = t('à corriger'); return false; }
      etat.className = 'etat doux'; etat.textContent = '…';
      try {
        const j = await lire('slug_libre', 'slug=' + encodeURIComponent(s));
        if (n === verif) { etat.className = 'etat ' + (j.libre ? 'ok-txt' : 'err-txt'); etat.textContent = j.libre ? t('libre') : t('déjà pris'); }
        return !!j.libre;
      } catch (x) { if (n === verif) etat.textContent = ''; return null; }
    };
    let minuterie;
    const plusTard = () => { clearTimeout(minuterie); minuterie = setTimeout(verifier, 300); };
    $('#a-nom').oninput = (e) => { A.nom = e.target.value; if (!A.slugTouche) { A.slug = slugDe(A.nom); $('#a-slug').value = A.slug; plusTard(); } };
    $('#a-slug').oninput = (e) => { A.slugTouche = true; A.slug = e.target.value.trim(); plusTard(); };
    $$('[data-langue]').forEach(b => b.onclick = () => { A.langue = b.dataset.langue; $$('[data-langue]').forEach(x => x.setAttribute('aria-pressed', String(x === b))); });
    if (A.slug) verifier();
    $('#a-suivant').onclick = async () => {
      if (!A.nom.trim()) return dire(t('Le nom du client.'));
      if (!slugValable(A.slug)) return dire(t('Identifiant court : 2 à 40 minuscules et chiffres, un tiret seulement entre deux.'));
      const libre = await verifier();
      if (libre === false) return dire(t('Cet identifiant court est déjà pris.'));
      if (!A.societes.length) A.societes = [{ nom: A.nom.trim(), genre: 'reseau' }];
      aller(2);
    };
    setTimeout(() => $('#a-nom') && $('#a-nom').focus(), 50);
  }

  function etapeSocietes() {
    const ligne = (s, i) => `<tr><td><input type="text" data-soc="${i}" maxlength="120" value="${esc(s.nom)}" aria-label="${esc(t('Nom de la société'))}"></td>
      <td class="genre"><select data-genre="${i}" aria-label="${esc(t('Genre'))}">${Object.entries(GENRES()).map(([k, n]) => `<option value="${k}" ${k === s.genre ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select></td>
      <td class="x"><button class="retirer" type="button" data-retirer="${i}" aria-label="${esc(t('Retirer'))}">✕</button></td></tr>`;
    assistant(t('Ses sociétés'), `<table class="edit"><thead><tr><th>${esc(t('Nom'))}</th><th>${esc(t('Genre'))}</th><th></th></tr></thead><tbody>${A.societes.map(ligne).join('')}</tbody></table>
      <p style="margin-top:12px"><button class="btn" type="button" id="a-plus">${esc(t('+ une société'))}</button></p>`,
      boutonRetour(), boutonSuivant());
    $$('[data-soc]').forEach(x => x.oninput = () => { A.societes[+x.dataset.soc].nom = x.value; });
    $$('[data-genre]').forEach(x => x.onchange = () => { A.societes[+x.dataset.genre].genre = x.value; });
    $$('[data-retirer]').forEach(b => b.onclick = () => { A.societes.splice(+b.dataset.retirer, 1); etapeSocietes(); });
    $('#a-plus').onclick = () => { A.societes.push({ nom: '', genre: 'autre' }); etapeSocietes(); const l = $$('[data-soc]'); l[l.length - 1].focus(); };
    $('#a-suivant').onclick = () => {
      if (!A.societes.length) return dire(t('Au moins une société.'));
      if (A.societes.some(s => !s.nom.trim())) return dire(t('Chaque société a un nom.'));
      aller(3);
    };
  }

  function etapeDirigeant() {
    const d = A.dirigeant;
    assistant(t('Son dirigeant'), `<div class="pile">
      <label>${esc(t('personne\u0004Nom'))}<input type="text" id="a-dnom" maxlength="120" value="${esc(d.nom)}" autocomplete="off"></label>
      <label>${esc(t('Téléphone'))}<input type="tel" id="a-dtel" inputmode="tel" value="${esc(d.telephone ? telLisible(d.telephone) : '')}" autocomplete="off"><small>${esc(t('Il entre avec ce numéro, par un code SMS.'))}</small></label>
      <label><span>${esc(t('Courriel'))} <span class="champ-aide">${esc(t('facultatif'))}</span></span><input type="email" id="a-dmail" maxlength="190" value="${esc(d.email)}" autocomplete="off"></label></div>`,
      boutonRetour(), boutonSuivant());
    $('#a-suivant').onclick = () => {
      d.nom = $('#a-dnom').value.trim();
      const saisi = $('#a-dtel').value, tel = telChiffres(saisi);
      d.email = $('#a-dmail').value.trim();
      if (!d.nom) return dire(t('Le nom du dirigeant.'));
      if (!saisi.trim()) return dire(t('Le téléphone du dirigeant : il entre par un code SMS.'));
      if (tel === null) return dire(t("Ajoutez l'indicatif du pays, par exemple +48."));
      if (!tel) return dire(t('Ce numéro est illisible.'));
      if (!emailValable(d.email)) return dire(t('Ce courriel est illisible.'));
      d.telephone = tel;
      aller(4);
    };
    setTimeout(() => $('#a-dnom') && $('#a-dnom').focus(), 50);
  }

  function etapeBudget() {
    assistant(t('Son budget du mois'), `<label>${esc(t('Budget'))}<span class="montant"><input type="text" inputmode="decimal" id="a-budget" value="${esc(A.budget)}" autocomplete="off"><span>${esc(t('€ par mois'))}</span></span>
      <small>${esc(t("Atteint, Trooper ne lui répond plus jusqu'au mois suivant."))}</small></label>`,
      boutonRetour(), boutonSuivant());
    $('#a-suivant').onclick = () => {
      A.budget = $('#a-budget').value.trim();
      if (!budgetValable(A.budget)) return dire(t('Un montant en euros, plus de 0.'));
      aller(5);
    };
    setTimeout(() => $('#a-budget') && $('#a-budget').focus(), 50);
  }

  function etapeResume() {
    const m = (n) => `<dd class="m"><button class="lien" type="button" data-aller="${n}">${esc(t('Modifier'))}</button></dd>`;
    const d = A.dirigeant;
    assistant(t('Résumé'), `<dl class="resume">
      <dt>${esc(t('Client'))}</dt><dd><b>${esc(A.nom)}</b><span class="doux code-court slug-resume">${esc(A.slug)}</span></dd>${m(1)}
      <dt>${esc(t('Langue'))}</dt><dd>${esc(LANGUES[A.langue])}</dd>${m(1)}
      <dt>${esc(t('Sociétés'))}</dt><dd>${A.societes.map(s => `<span>${esc(s.nom)} <span class="doux" style="display:inline">(${esc(genreTxt(s.genre))})</span></span>`).join('')}</dd>${m(2)}
      <dt>${esc(t('Dirigeant'))}</dt><dd><span>${esc(d.nom)}</span><span>${esc(telLisible(d.telephone))}</span>${d.email ? `<span>${esc(d.email)}</span>` : ''}</dd>${m(3)}
      <dt>${esc(t('Budget'))}</dt><dd>${esc(t('%s par mois', budgetTxt(A.budget.replace(',', '.'))))}</dd>${m(4)}</dl>`,
      boutonRetour(), `<button class="btn primaire grand" type="button" id="a-creer">${esc(t('Créer le client'))}</button>`);
    $$('[data-aller]').forEach(b => b.onclick = () => aller(+b.dataset.aller));
    $('#a-creer').onclick = async (e) => {
      e.target.disabled = true;
      const r = await poster({ op: 'client_creer', nom: A.nom.trim(), slug: A.slug, langue_defaut: A.langue, budget_mois_eur: A.budget,
        societes: A.societes.map(s => ({ nom: s.nom.trim(), genre: s.genre })), dirigeant: { nom: d.nom, telephone: '+' + d.telephone, email: d.email } }).catch(() => null);
      if (!r) return;
      if (r.ok && r.j.id) { A = A0(); toast(t('Client créé.')); location.hash = '#client/' + r.j.id; return; }
      e.target.disabled = false;
      if (r.statut === 400 && r.j.champ && ETAPE_DU_CHAMP[r.j.champ]) { A.etape = ETAPE_DU_CHAMP[r.j.champ]; A.erreur = r.j.erreur || ''; return nouveau(); }
      dire(r.j.erreur || t('Le serveur ne répond pas. Réessaie.'));
    };
  }

  /* ---------------------------------------------------------------- Les clients */
  async function clients() {
    chargement();
    let j;
    try { j = await lire('clients'); } catch (x) { return panne(x); }
    const conso = (c) => {
      if (+c.budget_mois_eur === 0) return esc(eur(c.conso_mois_eur));
      return `<span class="${c.atteint ? 'err-txt' : 'ok-txt'}">${esc(eur(c.conso_mois_eur))}</span>${+c.conso_mois_eur > 0 ? ` <span class="doux">(${esc(t('%d %%', pct(c.conso_mois_eur, c.budget_mois_eur)))})</span>` : ''}`;
    };
    const [lClient, lStatut, lBudget, lConso, lActivite] = [t('Client'), t('Statut'), t('Budget du mois'), t('Consommé ce mois'), t('Dernière activité')].map(esc);
    const lignes = j.clients.map(c => `<tr><td data-l="${lClient}"><a href="#client/${+c.id}"><b>${esc(c.nom)}</b></a></td>
      <td data-l="${lStatut}" class="${c.statut === 'actif' ? '' : 'err-txt'}">${esc(statutTxt(c.statut))}</td>
      <td data-l="${lBudget}" class="num${+c.budget_mois_eur === 0 ? ' att-txt' : ''}">${esc(budgetTxt(c.budget_mois_eur))}</td>
      <td data-l="${lConso}" class="num">${conso(c)}</td>
      <td data-l="${lActivite}" class="${c.derniere_activite ? '' : 'doux'}">${esc(c.derniere_activite ? quand(c.derniere_activite) : t('jamais'))}</td></tr>`).join('');
    pageConsole(`<div class="titre-ligne" style="justify-content:space-between;margin-bottom:16px"><h1>${esc(t('Les clients'))}</h1><a class="btn sombre" href="#nouveau">${esc(t('Nouveau client'))}</a></div>
      ${j.clients.length ? `<table class="rwd"><thead><tr><th>${lClient}</th><th>${lStatut}</th><th class="num">${lBudget}</th><th class="num">${lConso}</th><th>${lActivite}</th></tr></thead><tbody>${lignes}</tbody></table>
      <p class="doux petit" style="margin-top:10px">${esc(t('Ce mois, tous clients : %s.', eur(j.total_mois_eur)))}</p>` : `<p class="vide">${esc(t("Aucun client pour l'instant."))}</p>`}`);
  }

  /* ---------------------------------------------------------------- La page d'un client */
  async function client(id) {
    chargement();
    let f, c;
    try { [f, c] = await Promise.all([lire('client', 'id=' + id), lire('client_conso', 'id=' + id)]); }
    catch (x) { if (x.statut === 404) return pageConsole(`<div class="fil"><a href="#clients">${esc(t('Les clients'))}</a> ›</div><p>${esc(t('Ce client est inconnu.'))}</p>`); return panne(x); }
    const k = f.client, b = f.budget, d = f.dirigeant, actif = k.statut === 'actif', sansBudget = +b.budget === 0;
    const montant = sansBudget ? `<b>${esc(eur(b.conso_eur))}</b>&nbsp;<span class="doux att-txt" style="font-size:15px">${esc(t('aucun budget'))}</span>`
      : `<b class="${b.atteint ? 'err-txt' : 'ok-txt'}">${esc(eur(b.conso_eur))}</b>&nbsp;<span class="doux" style="font-size:15px">${esc(t('sur %s, %d %%', budgetTxt(b.budget), pct(b.conso_eur, b.budget)))}</span>`;
    const genres = [['claude', 'Claude'], ['voix', t('Voix')], ['ecoute', t('Écoute')], ['sms', 'SMS']]
      .map(([g, n]) => `<tr><td>${esc(n)}</td><td class="num">${esc(unites(g, c.genres[g].unites))}</td><td class="num">${esc(eur(c.genres[g].eur))}</td></tr>`).join('');
    const modeles = c.modeles.length ? `<table><thead><tr><th>${esc(t('Modèle'))}</th><th class="num">${esc(t('Appels'))}</th><th class="num">${esc(t('Coût'))}</th></tr></thead><tbody>${c.modeles.map(m =>
      `<tr><td>${esc(modeleNom(m.modele))}</td><td class="num">${esc(nombre(m.appels, 0))}</td><td class="num">${esc(eur(m.eur))}</td></tr>`).join('')}</tbody></table>`
      : `<p class="doux">${esc(t('Aucun appel ce mois.'))}</p>`;
    const infos = [k.slug, LANGUES[k.langue_defaut] || k.langue_defaut, pluriel(f.personnes, t('%d personne', f.personnes), t('%d personnes', f.personnes)),
      t('dernière activité %s', f.derniere_activite ? quand(f.derniere_activite) : t('jamais'))];
    const sup = f.support;
    pageConsole(`<div class="fil"><a href="#clients">${esc(t('Les clients'))}</a> ›</div>
      <div class="titre-ligne"><h1>${esc(k.nom)}</h1><span class="${actif ? 'doux' : 'err-txt'}">${esc(statutTxt(k.statut))}</span></div>
      <p class="doux petit" style="margin-bottom:18px">${infos.map(esc).join(' · ')}</p>
      <div class="colonnes"><div>
        <div class="carte solde"><div class="entete-carte"><h2>${esc(t('Ce mois'))}</h2><span class="doux petit">${esc(moisNom(c.mois))}</span></div>
          <div class="montant-grand">${montant}</div>
          <table><thead><tr><th>${esc(t('Genre'))}</th><th class="num">${esc(t('Unités'))}</th><th class="num">${esc(t('Coût'))}</th></tr></thead><tbody>${genres}</tbody></table></div>
        <div class="carte"><h2>${esc(t('Claude, par modèle'))}</h2>${modeles}</div>
      </div><div>
        <div class="carte"><h2>${esc(t('Budget du mois'))}</h2><div class="actions"><span class="montant petit-champ"><input type="text" inputmode="decimal" id="c-budget" value="${sansBudget ? '' : esc(String(b.budget).replace('.', virgule()))}" aria-label="${esc(t('Budget du mois en euros'))}"><span>€</span></span><button class="btn" type="button" id="c-budget-ok">${esc(t('Enregistrer'))}</button></div>
          ${sansBudget ? `<p class="petit att-txt" style="margin:8px 0 0">${esc(t('Aucun budget : sans plafond.'))}</p>` : ''}</div>
        <div class="carte"><h2>${esc(t('Le client'))}</h2><dl class="dates"><dt>${esc(t('Sociétés'))}</dt><dd>${f.societes.map(s => `<span>${esc(s.nom)} <span class="doux" style="display:inline">(${esc(genreTxt(s.genre))})</span></span>`).join('') || `<span class="doux">${esc(t('aucune'))}</span>`}</dd>
          <dt>${esc(t('Dirigeant'))}</dt><dd>${d ? `<span>${esc(d.nom)}</span><span class="doux">${esc(telLisible(d.telephone))}</span>${d.email ? `<span class="doux">${esc(d.email)}</span>` : ''}` : `<span class="doux">${esc(t('aucun'))}</span>`}</dd>
          <dt>${esc(t('Langue'))}</dt><dd>${esc(LANGUES[k.langue_defaut] || k.langue_defaut)}</dd></dl></div>
        <div class="carte"><h2>${esc(t('Accès support'))}</h2><p class="doux petit">${esc(t('Lecture seule, 2 heures, journalisé.'))}</p>
          <button class="btn" type="button" id="c-support" ${actif && d ? '' : 'disabled'}>${esc(t("Ouvrir l'appli du client"))}</button>
          ${sup ? `<p class="doux petit" style="margin:8px 0 0">${esc(sup.exploitant ? t('Dernier accès : %s, %s.', date(sup.quand + 'Z'), sup.exploitant) : t('Dernier accès : %s.', date(sup.quand + 'Z')))}</p>` : ''}</div>
        ${actif ? `<button class="btn danger" type="button" id="c-suspendre">${esc(t('Suspendre le client'))}</button>` : `<button class="btn sombre" type="button" id="c-reprendre">${esc(t('Reprendre le client'))}</button>`}
      </div></div>`);
    $('#c-budget-ok').onclick = async () => {
      const v = $('#c-budget').value.trim();
      if (!budgetValable(v)) return toast(t('Un montant en euros, plus de 0.'));
      const r = await poster({ op: 'client_budget', id: +k.id, budget_mois_eur: v }).catch(() => null);
      if (!r) return;
      if (!r.ok) return toast(r.j.erreur || t('Le serveur ne répond pas. Réessaie.'));
      toast(t('Budget enregistré.')); client(id);
    };
    $('#c-support').onclick = async () => {
      const w = window.open('about:blank', '_blank');
      const r = await poster({ op: 'support_ouvrir', id: +k.id }).catch(() => null);
      if (!r || !r.ok) { if (w) w.close(); if (r) toast(r.j.erreur || t('Le serveur ne répond pas. Réessaie.')); return; }
      const adresse = new URL('../', location.href).href;
      if (w) { w.opener = null; w.location.href = adresse; } else location.assign(adresse);
    };
    const susp = $('#c-suspendre');
    if (susp) susp.onclick = async () => {
      if (!confirm(t("Suspendre %s ? Ses sessions et ses missions en cours s'arrêtent.", k.nom))) return;
      const r = await poster({ op: 'client_suspendre', id: +k.id }).catch(() => null);
      if (!r) return;
      if (!r.ok) return toast(r.j.erreur || t('Le serveur ne répond pas. Réessaie.'));
      const n = +r.j.missions_arretees || 0;
      toast(n ? pluriel(n, t('Client suspendu, %d mission arrêtée.', n), t('Client suspendu, %d missions arrêtées.', n)) : t('Client suspendu.')); client(id);
    };
    const rep = $('#c-reprendre');
    if (rep) rep.onclick = async () => {
      const r = await poster({ op: 'client_reprendre', id: +k.id }).catch(() => null);
      if (!r) return;
      if (!r.ok) return toast(r.j.erreur || t('Le serveur ne répond pas. Réessaie.'));
      toast(t('Client repris.')); client(id);
    };
  }

  /* ---------------------------------------------------------------- Les réglages de la plateforme */
  // Les cartes : [id, titre, [[clé, libellé, unité]]] ; les textes à l'écran, dans la langue du moment.
  const CARTES = () => [
    ['cles', t('Clés'), [['anthropic.cle', 'Anthropic (Claude)'], ['anthropic.cle_admin', t('Anthropic, clé admin')], ['anthropic.espace', t('Espace Anthropic')],
      ['voix.elevenlabs_cle', t('ElevenLabs (voix, écoute)')], ['sms.plateforme_cle', t('SMSAPI (codes de connexion)')], ['sms.plateforme_expediteur', t('Expéditeur des SMS')]]],
    ['credit', t('Crédit Anthropic'), [['anthropic.solde', t('Solde')]]],
    ['prix', t('Prix'), [['prix.voix_car', t('Voix'), t('par caractère')], ['prix.ecoute_sec', t('Écoute'), t('par seconde')], ['prix.sms', 'SMS', t('par SMS')]]],
  ];
  function valeurReglage(r) {
    if (!r) return '';
    const doux = (x) => `<span class="doux">${esc(x)}</span>`;
    if (r.secret) return r.val === '' ? doux(t('absente')) : r.val.startsWith('••••') ? `<span class="mono">${esc(r.val)}</span>` : `<span class="err-txt">${esc(r.val)}</span>`;
    if (r.cle === 'anthropic.espace' || r.cle === 'sms.plateforme_expediteur') return r.val === '' ? doux(t('par défaut')) : esc(r.val);
    if (r.cle === 'anthropic.solde') return r.val === '' ? doux(t('pas relevé')) : `${esc(nombre(r.val, 2))} $`;
    if (r.cle.startsWith('prix.')) return r.val === '' || +r.val === 0 ? doux(t('pas posé')) : esc(String(r.val).replace('.', virgule())) + ' €';
    return esc(r.val);
  }
  async function reglages() {
    if (!S.reglages) {
      chargement();
      try { S.reglages = (await lire('plateforme_reglages')).reglages; } catch (x) { return panne(x); }
    }
    const par = Object.fromEntries(S.reglages.map(r => [r.cle, r]));
    const ligne = ([cle, nom, unite]) => {
      const r = par[cle];
      if (S.edition === cle) return `<tr><td>${esc(nom)}</td><td class="edition" colspan="2"><div class="actions">
        <input type="${r && r.secret ? 'password' : 'text'}" id="e-val" autocomplete="off" ${cle.startsWith('prix.') || cle === 'anthropic.solde' ? 'inputmode="decimal"' : ''} ${cle === 'sms.plateforme_expediteur' ? 'maxlength="11"' : ''} style="flex:1;width:auto" aria-label="${esc(nom)}">
        <button class="btn" type="button" id="e-ok">${esc(t('Enregistrer'))}</button><button class="lien" type="button" id="e-annuler">${esc(t('Annuler'))}</button></div></td></tr>`;
      // console-9 : « relevé le » sous le libellé du solde ; l'unité d'un prix sous le prix
      const sous = (t) => t ? `<br><span class="doux petit">${esc(t)}</span>` : '';
      const releve = cle === 'anthropic.solde' && r && r.val !== '' && r.le ? t('relevé le %s', date(r.le)) : '';
      return `<tr><td>${esc(nom)}${sous(releve)}</td><td class="nw">${valeurReglage(r)}${sous(unite)}</td>
        <td class="num"><button class="lien" type="button" data-changer="${esc(cle)}">${esc(t('Changer'))}</button></td></tr>`;
    };
    const plafond = +(par['sousagents.plafond'] || {}).val || 3;
    pageConsole(`<h1 style="margin-bottom:18px">${esc(t('Réglages de la plateforme'))}</h1><div style="max-width:760px">
      ${CARTES().map(([id, titre, l]) => `<div class="carte"><h2>${esc(titre)}</h2><table class="reglages"><tbody>${l.map(ligne).join('')}</tbody></table>
        ${id === 'prix' ? `<p class="doux petit" style="margin-top:8px">${esc(t('Lus sur les factures ElevenLabs et SMSAPI. Claude : au prix de chaque modèle.'))}</p>` : ''}</div>`).join('')}
      <div class="carte"><h2>${esc(t('Sous-agents'))}</h2><table class="reglages"><tbody><tr><td>${esc(t('Plafond par client'))}<br><span class="doux petit">${esc(t('en même temps, de 1 à 12'))}</span></td>
        <td class="num"><select id="r-plafond" style="width:auto" aria-label="${esc(t('Plafond des sous-agents par client'))}">${Array.from({ length: 12 }, (_, i) => i + 1).map(n => `<option ${n === plafond ? 'selected' : ''}>${n}</option>`).join('')}</select></td></tr></tbody></table></div>
      <p class="erreur-champ" id="r-err" role="alert"></p></div>`);
    $$('[data-changer]').forEach(b => b.onclick = () => { S.edition = b.dataset.changer; reglages(); });
    const ecrire = async (cle, val) => {
      const r = await poster({ op: 'plateforme_reglage_ecrire', cle, val }).catch(() => null);
      if (!r) return false;
      if (!r.ok) { $('#r-err').textContent = r.j.erreur || t('Le serveur ne répond pas. Réessaie.'); return false; }
      S.reglages = r.j.reglages; S.edition = ''; toast(t('Enregistré.')); reglages(); return true;
    };
    const ok = $('#e-ok');
    if (ok) {
      const champ = $('#e-val');
      ok.onclick = () => ecrire(S.edition, champ.value);
      champ.onkeydown = (e) => { if (e.key === 'Enter') ecrire(S.edition, champ.value); if (e.key === 'Escape') { S.edition = ''; reglages(); } };
      $('#e-annuler').onclick = () => { S.edition = ''; reglages(); };
      champ.focus();
    }
    $('#r-plafond').onchange = (e) => ecrire('sousagents.plafond', e.target.value);
  }

  /* ---------------------------------------------------------------- L'adresse choisit l'écran */
  function rendre() {
    if (!S.exploitant) return connexion();
    let ecran = '', arg = '';
    try { [ecran, arg] = decodeURIComponent(location.hash.slice(1)).split('/'); } catch (e) { /* « #% » : l'accueil (revue finale du lot 3, B5) */ }
    if (ecran !== 'reglages') { S.reglages = null; S.edition = ''; }
    if (ecran === 'nouveau') return nouveau();
    if (ecran === 'clients') return clients();
    if (ecran === 'client' && /^\d+$/.test(arg || '')) return client(+arg);
    if (ecran === 'reglages') return reglages();
    return accueil();
  }
  window.addEventListener('hashchange', rendre);

  (async function demarrer() {
    const r = await requete(null, '');
    await I18n.charger(r.j.langue);
    document.title = t('Trooper · Console');
    if (r.ok && r.j.connecte) { S.exploitant = r.j.exploitant; rendre(); } else connexion();
  })();
})();
