// Troop — le back office (29/11/2026, Sam : « un vrai back office avec qui a accès à quoi, tous les postes et fonctions,
// complet et super paramétrable, avec les humeurs, les danses… »). Une page, ses sections, l'API api/admin.php (le PDG,
// connecté pour de vrai). Chaque changement s'enregistre tout de suite. Chaque poste a sa page et ses onglets
// (#poste:<id>/<onglet>, une entrée par poste dans le rail).
(function () {
  'use strict';
  const $ = s => document.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  // Un texte traduit qui porte du HTML (du gras, un lien) : son %s reçoit ici(0), ici(1)… ; avec(texte, html0, html1…)
  // échappe le texte et pose chaque HTML à sa place dans la langue (%2$s compris).
  const ici = k => '\u0001' + k + '\u0002';
  const avec = (texte, ...html) => esc(texte).replace(/\u0001(\d+)\u0002/g, (m, k) => html[+k] ?? '');
  // Les textes passent par t() (public/i18n.js, chargé avant ce fichier) ; la langue est chargée avant le premier écran
  // (charger()). Un texte traduit va dans le HTML échappé par esc. Les nombres et les dates suivent I18n.locale().
  const euros = v => (v === null || v === undefined || v === '') ? '–' : new Intl.NumberFormat(I18n.locale(), { style: 'currency', currency: 'EUR' }).format(+v);
  const quand = d => d ? new Date(String(d).replace(' ', 'T')).toLocaleString(I18n.locale(), { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : t('jamais');
  const PACKS = () => [['D01-tres-tot', t('Très tôt')], ['D02-tot', t('Tôt')], ['D03-midi', t('Midi')], ['D04-apres-midi', t('Après-midi')], ['D05-soir', t('Soir')], ['D06-nuit', t('Nuit')]];
  // l'adresse (#section/onglet) ; illisible (« #% ») : l'accueil (revue finale du lot 3, B5)
  const lireAdresse = () => { try { return decodeURIComponent((location.hash || '#accueil').slice(1) || 'accueil').split('/'); } catch (e) { return ['accueil']; } };
  let S = null, [section, onglet = 'resume'] = lireAdresse();

  function toast(t) { const e = $('#toast'); e.textContent = t; e.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => e.classList.remove('on'), 2600); }

  async function api(corps) {
    const o = corps ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) } : { headers: { Accept: 'application/json' } };
    const r = await fetch('../api/admin.php', o);
    const j = await r.json().catch(() => ({}));
    if (r.status === 401) { connexion(); throw new Error('connexion'); }
    // 403 : en lecture, l'alerte seule : « réservé au siège » quand c'est le refus du profil (siege), sinon le refus du
    // serveur (un client suspendu, B5) ; en écriture, le refus du serveur, dit par l'appelant (l'accès support, en
    // lecture seule) sans vider la page
    if (r.status === 403 && !corps) { $('#corps').innerHTML = `<div class="alerte">${esc(j.siege ? t('Le back office est réservé au siège (profil Dirigeant).') : j.erreur || 'HTTP 403')}</div>`; throw new Error('refusé'); }
    if (!r.ok) throw new Error(j.erreur || 'HTTP ' + r.status);
    return j;
  }
  async function enregistrer(corps, msg) {
    try { S = await api(corps); toast(msg || t('Enregistré.')); rendre(); return true; }
    catch (e) { if (e.message !== 'connexion') toast(e.message); return false; }
  }

  // --- la connexion : celle de l'appli (lot 3 : un code SMS au numéro, puis le choix du compte), une seule page pour
  // tout le monde. Le back office y renvoie (un lien, avec ?retour= : la session ouverte, la page revient ici).
  function connexion() {
    $('#menu').hidden = true;
    $('#corps').innerHTML = `<div class="carte connexion"><h1>${esc(t('Back office de Troop'))}</h1><p class="aide">${esc(t("Connecte-toi d'abord dans l'appli : un code par SMS à ton numéro."))}</p>
      <div class="ligne"><a class="btn fonce" href="../?retour=${encodeURIComponent(location.pathname + location.search + location.hash)}">${esc(t('Se connecter'))}</a></div></div>`;
  }
  // Les textes de la page elle-même (admin/index.html, écrite en français), posés dans la langue chargée (Task 5).
  function textesPage() {
    entete();
    $('#menu').setAttribute('aria-label', t('Sections'));
    $('#bande-postes').setAttribute('aria-label', t('Les postes'));
    const g = document.querySelectorAll('#menu .groupe');
    [t('Qui'), t('Les postes'), 'Troop', t('Suivi')].forEach((x, i) => { if (g[i]) g[i].textContent = x; });
    const b = { accueil: t('Que veux-tu faire ?'), acces: t('Accès'), personnes: t('Personnes'), budget: t('Budget'), postes: t('Tous les postes'), rapports: t('Tous les rapports'),
      connexions: t('Connexions'), humeurs: t('Humeurs'), danses: t('Danses'), theme: t('Thème'), activite: t('Activité') };
    Object.entries(b).forEach(([k, x]) => { const e = $(`#menu [data-s="${k}"]`); if (e) e.textContent = x; });
    $('#menu .rail-lien').textContent = t('Réglages de Troop ›');
    $('#menu .retour-troop').textContent = t('‹ Retour à Troop');
    if (!S) $('#corps').innerHTML = `<p class="vide">${esc(t('Chargement…'))}</p>`;
  }

  // --- les sections
  const SECTIONS = {
    acces() {
      const a = S.acces, f = a.fonctions, pr = a.profils;
      // les API saisies à la main (lot 4, Task 3 : api:<id>) : sous leur intertitre, après les fonctions de Troop
      const apis = f.filter(x => String(x.id).startsWith('api:'));
      // les fonctions cachées faute de connexion (lot 4, Task 2) : une phrase sous la matrice, par groupes de connexions
      const liste = (l, o) => { try { return new Intl.ListFormat(I18n.locale(), o).format(l); } catch (e) { return l.join(', '); } };
      const cx = { ...CX.noms(), tfbuddy: 'TF Buddy' }, groupes = [];
      (a.fonctions_sans_connexion || []).forEach(x => {
        const k = x.connexions.join(), g = groupes.find(y => y.k === k);
        if (g) g.f.push(x.libelle); else groupes.push({ k, f: [x.libelle], c: x.connexions.map(c => cx[c] || c) });
      });
      const sans = groupes.length ? `<p class="aide" style="margin:12px 0 0">${esc(t('Sans leur connexion, ces fonctions ne sont pas proposées : %s.',
        groupes.map(g => `${liste(g.f, { type: 'conjunction' })} (${liste(g.c, { type: 'disjunction' })})`).join(', ')))}</p>` : '';
      const ligne = x => `<tr><td><b>${esc(x.nom)}</b>${x.sensible ? ` <span class="etiq rouge">${esc(t('sensible'))}</span>` : ''}<small>${esc(x.description)}</small></td>
        <td class="c"><input type="checkbox" checked disabled title="${esc(t('Le dirigeant a tout'))}"></td>
        ${['consultant', 'franchise'].map(p => `<td class="c"><input type="checkbox" data-pf="${p}" data-f="${x.id}" ${pr[p].fonctions.includes(x.id) ? 'checked' : ''}></td>`).join('')}</tr>`;
      return `<h1>${esc(t('Accès'))}</h1><p class="aide">${esc(t("Qui peut faire quoi avec Troop. Le dirigeant a toujours tout. Chaque personne a un profil ; au profil s'ajoutent ou se retirent des fonctions, personne par personne (section Personnes)."))}</p>
        <div class="carte"><p class="aide" style="margin:0">${esc(t('Chacun se connecte avec un code reçu par SMS à son numéro (celui de sa fiche, section Personnes). Sans connexion, Troop ne répond à personne.'))}</p></div>
        <div class="carte"><h2>${esc(t('Les téléphones des dirigeants'))}</h2><p class="aide">${esc(t("Les alertes des contrôles « au dirigeant » partent à ces numéros. L'accès complet, c'est le profil Dirigeant d'une personne (section Personnes). Ton téléphone doit y rester."))}</p>
        <div class="ligne"><input type="text" id="pdg-tel" style="flex:1" value="${esc(a.pdg_telephones.join(', '))}" placeholder="+32470…, +32…"><button class="btn" id="pdg-ok">${esc(t('Enregistrer'))}</button></div></div>
        <div class="carte defile"><h2>${esc(t('Fonctions par profil'))}</h2><p class="aide">${esc(t('Cocher ouvre la fonction à tout le profil. Les fonctions « sensibles » touchent aux affaires du siège.'))}</p>
        <table class="grille"><thead><tr><th>${esc(t('Fonction'))}</th><th class="c">${esc(t('Dirigeant'))}</th><th class="c">${esc(t('Consultant'))}</th><th class="c">${esc(t('Franchisé'))}</th></tr></thead><tbody>${f.filter(x => !apis.includes(x)).map(ligne).join('')}
        ${apis.length ? `<tr class="l4-titre"><td colspan="4">${esc(t('Vos API (écran Connexions)'))}</td></tr>${apis.map(ligne).join('')}` : ''}</tbody>
        <tfoot><tr><td><b>${esc(t('Budget par jour et par personne'))}</b><small>${esc(t('0 € : Troop ne lui répond pas (pas encore ouvert)'))}</small></td><td class="c"><small>${esc(t('section Budget'))}</small></td>
        ${['consultant', 'franchise'].map(p => `<td class="c"><input type="number" min="0" max="1000" step="0.1" data-budget="${p}" value="${esc(pr[p].budget)}"> €</td>`).join('')}</tr></tfoot></table>${sans}</div>`;
    },
    personnes() {
      const l = S.acces.personnes;
      const ligne = p => `<tr><td><b>${esc(p.nom)}</b><small>${esc(p.telephone)}${p.note ? ' · ' + esc(p.note) : ''}</small></td>
        <td><span class="etiq ${p.profil === 'pdg' ? 'pdg' : ''}">${esc(S.acces.noms_profils[p.profil] || p.profil)}</span></td>
        <td>${p.magasins.length ? esc(p.magasins.slice(0, 3).map(m => m.nom).join(', ')) + (p.magasins.length > 3 ? ` +${p.magasins.length - 3}` : '') : '<small>–</small>'}</td>
        <td><small>${esc(I18n.pluriel(p.fonctions.length, t('%d fonction', p.fonctions.length), t('%d fonctions', p.fonctions.length)))}${p.plus.length ? ' · +' + p.plus.length : ''}${p.moins.length ? ' · −' + p.moins.length : ''}</small></td>
        <td>${p.profil === 'pdg' ? `<small>${esc(t('budget du PDG'))}</small>` : euros(p.depense) + ` <small>${esc(p.budget === null ? t('sur %s (profil)', euros(p.budget_effectif)) : t('sur %s', euros(p.budget_effectif)))}</small>`}</td>
        <td>${p.actif ? `<span class="etiq vert">${esc(t('actif'))}</span>` : `<span class="etiq rouge">${esc(t('suspendu'))}</span>`}<small>${quand(p.derniere)}</small></td>
        <td><button class="btn petit" data-edit="${p.id}">${esc(t('Modifier'))}</button></td></tr>`;
      return `<h1>${esc(t('Personnes'))}</h1><p class="aide">${esc(t('Ajoute ici chaque personne qui peut se connecter : elle entre avec un code reçu par SMS à son numéro. Ses magasins : ceux que tu coches.'))}</p>
        <div class="ligne" style="margin-bottom:12px"><button class="btn fonce" data-edit="0">${esc(t('Ajouter une personne'))}</button></div>
        <div class="carte defile">${l.length ? `<table class="grille"><thead><tr><th>${esc(t('personne\u0004Nom'))}</th><th>${esc(t('Profil'))}</th><th>${esc(t('Magasins'))}</th><th>${esc(t('Fonctions'))}</th><th>${esc(t("Dépensé aujourd'hui"))}</th><th>${esc(t('État · dernière connexion'))}</th><th></th></tr></thead><tbody>${l.map(ligne).join('')}</tbody></table>`
          : `<p class="vide">${esc(t('Personne pour le moment.'))}</p>`}</div>`;
    },
    budget() {
      const b = S.acces.budget;
      return `<h1>${esc(t('Budget'))}</h1><p class="aide">${esc(t("En euros par jour (comptés 1 € = 1 $ par prudence). Au plafond, Troop se tait jusqu'à minuit pour la personne concernée."))}</p>
        <div class="tuiles" style="margin-bottom:14px">
          <div class="tuile"><small class="aide">${esc(t("Le PDG aujourd'hui"))}</small><div class="chiffre">${euros(b.depense_pdg)} <small>${esc(t('sur %s', euros(b.pdg)))}</small></div></div>
          <div class="tuile"><small class="aide">${esc(t('Consultants et franchisés'))}</small><div class="chiffre">${euros(b.depense_reseau)} <small>${esc(t('sur %s', euros(b.reseau)))}</small></div></div></div>
        <div class="carte"><div class="ligne">
          <label class="champ">${esc(t('Plafond du PDG (€/jour, 0 = sans limite)'))}<input type="number" min="0" step="0.5" id="b-pdg" value="${esc(b.pdg)}"></label>
          <label class="champ">${esc(t('Analyse complète et audit (€ par analyse)'))}<input type="number" min="0" step="1" id="b-audit" value="${esc(b.audit)}"></label>
          <label class="champ">${esc(t('Tout le réseau ensemble (€/jour, 0 = fermé)'))}<input type="number" min="0" step="0.5" id="b-reseau" value="${esc(b.reseau)}"></label>
          <button class="btn fonce" id="b-ok">${esc(t('Enregistrer'))}</button></div>
          <p class="aide" style="margin:10px 0 0">${esc(t('Par personne : le budget de son profil (section Accès), ou le sien (section Personnes). Il faut les deux : le sien et celui du réseau.'))}</p></div>`;
    },
    postes() {
      const attente = Object.values(S.formation || {}).reduce((n, f) => n + f.propositions.length, 0);
      return `<h1>${esc(t('Postes'))}</h1><p class="aide">${esc(t("Les six métiers de Troop : quand une question est pour l'un d'eux, c'est lui qui répond et rend compte. Vide = le texte d'origine. Les mots-clés font deviner le poste dès la question."))}</p>
        <div class="carte"><div class="ligne"><b>${esc(t('Formation continue'))}</b><span class="aide" style="margin:0">${esc(t("Chaque poste a sa fiche (mission, KPI, méthode, règles, vision…) et ce qu'il a appris. Troop propose une leçon quand tu le corriges ; « Former le poste » relit ses réponses et propose des améliorations. Rien ne change sans toi."))}</span></div>
          <div class="ligne"><label class="interrupteur"><input type="checkbox" id="f-auto" ${S.formation_auto ? 'checked' : ''}>${esc(t('Valider seules les leçons que Troop tire de tes corrections'))}</label>
          <span class="esp"></span>${attente ? `<span class="etiq rouge">${esc(t('%d proposition(s) à valider', attente))}</span>` : `<span class="etiq vert">${esc(t('rien à valider'))}</span>`}</div></div>
        <div class="postes">${S.postes.map(p => { const f = (S.formation || {})[p.id] || { propositions: [], lecons: [], version: 0, questions: 0 }; return `<div class="carte poste" data-poste="${p.id}"><img src="../${esc(p.portrait)}" alt="">
          <div class="champs"><div class="cinq" title="${esc(t('Ses 5 humeurs'))}">${[1, 2, 3, 4, 5].map(n => `<img src="../metiers/trooper_M04-direction_${esc(p.code)}_${esc(p.id)}_H${n}-${esc(S.humeurs.slugs[n])}.svg" alt="H${n} ${esc(S.humeurs.bilans[n])}" title="H${n} · ${esc(S.humeurs.bilans[n])} : ${esc((f.fiche || {})['humeur_' + n] || '')}" loading="lazy">`).join('')}</div>
          <div class="ligne"><input type="text" data-k="nom" value="${esc(p.nom)}" placeholder="${esc(p.defaut.nom)}" style="flex:1;font-weight:600">
            <label class="interrupteur"><input type="checkbox" data-k="actif" ${p.actif ? 'checked' : ''}></label></div>
          <label>${esc(t('Prend les questions sur'))}<textarea data-k="prend" placeholder="${esc(p.defaut.prend)}">${esc(p.prend === p.defaut.prend ? '' : p.prend)}</textarea></label>
          <label>${esc(t('Lit'))}<textarea data-k="lit" placeholder="${esc(p.defaut.lit)}">${esc(p.lit === p.defaut.lit ? '' : p.lit)}</textarea></label>
          <label>${esc(t('Rend compte de'))}<textarea data-k="compte" placeholder="${esc(p.defaut.compte)}">${esc(p.compte === p.defaut.compte ? '' : p.compte)}</textarea></label>
          <label>${esc(t('Son échelle (très content → pas content du tout)'))}<textarea data-k="echelle" placeholder="${esc(p.defaut.echelle)}">${esc(p.echelle === p.defaut.echelle ? '' : p.echelle)}</textarea></label>
          <label>${esc(t('Mots-clés en plus (séparés par des virgules)'))}<input type="text" data-k="mots" value="${esc(p.mots)}" placeholder="${esc(t('ex. inventaire, stock'))}"></label>
          <div class="ligne"><small class="aide" style="margin:0">${esc(t('v%s · %d leçon(s) · %d réponse(s)', f.version, f.lecons.length, f.questions))}</small><span class="esp"></span>
            <button class="btn petit" data-aller="poste:${p.id}/savoir" title="${esc(t("Ce qu'il sait faire"))}">${esc(t('%d savoir-faire ›', T.compLire((f.fiche || {}).competences).length))}</button>
            <button class="btn petit ${f.propositions.length ? 'fonce' : ''}" data-aller="poste:${p.id}/${f.propositions.length ? 'formation' : 'resume'}">${esc(f.propositions.length ? t('Sa page (%d à valider) ›', f.propositions.length) : t('Sa page ›'))}</button>
            <button class="btn petit" data-poste-ok="${p.id}">${esc(t('Enregistrer'))}</button></div></div></div>`; }).join('')}</div>
        ${M.savoirTous()}`;
    },
    humeurs() {
      const h = S.humeurs, p = S.parametres;
      const curseur = (k, nom) => `<div class="curseur"><span>${esc(nom)}</span><input type="range" min="0" max="100" data-par="${k}" value="${esc(p[k] ?? 50)}"><b data-val="${k}">${esc(p[k] ?? 50)}</b></div>`;
      return `<h1>${esc(t('Humeurs'))}</h1><p class="aide">${esc(t("Le bilan d'un poste, de très content (H1) à pas content du tout (H5) : leurs noms à l'écran, et le caractère de Troop."))}</p>
        <div class="carte"><h2>${esc(t('Les cinq bilans'))}</h2><div class="humeurs">${[1, 2, 3, 4, 5].map(n => `<div class="humeur"><img src="../metiers/trooper_M04-direction_MET-21_assistant-direction_H${n}-${h.slugs[n]}.svg" alt="">
          <small class="aide">H${n}</small><input type="text" data-bilan="${n}" value="${esc(h.bilans[n])}"></div>`).join('')}</div>
          <div class="ligne" style="margin-top:12px"><label class="interrupteur"><input type="checkbox" id="crier" ${h.crier ? 'checked' : ''}>${esc(t('Troop crie quand quelque chose ne va pas'))}</label><span class="esp"></span><button class="btn" id="h-ok">${esc(t('Enregistrer'))}</button></div></div>
        <div class="carte"><h2>${esc(t('Caractère'))}</h2><p class="aide">${esc(t("Les curseurs de sa table (une nouvelle version à chaque changement ; les conversations en cours l'apprennent)."))}</p>
          ${curseur('humour', t('Humour'))}${curseur('franchise', t('Franchise'))}${curseur('concision', t('Concision'))}${curseur('autonomie', t('Autonomie'))}</div>
        <div class="carte"><div class="ligne"><h2 style="margin:0">${esc(t('Le score de chaque poste'))}</h2><span class="esp"></span><button class="btn petit fonce" id="jauges-mesurer">${esc(t('Mesurer tous les postes'))}</button></div>
          <p class="aide" style="margin:4px 0 8px">${esc(t("Ses questions pondérées, leur score en % de l'objectif (100 % = le normal = H3), son humeur et son ton. Chaque poste se règle sur sa page (onglets Questions et contrôles, Ses 5 humeurs)."))}</p>
          <div class="defile"><table class="grille indic-tab"><thead><tr><th>${esc(t('Poste'))}</th><th class="c">${esc(t('Chiffres'))}</th><th class="c">${esc(t('Oui / non'))}</th><th class="c">${esc(t('Dans le rapport'))}</th><th class="c">${esc(t('Score'))}</th><th class="c">${esc(t('Humeur'))}</th><th>${esc(t('Son ton'))}</th></tr></thead><tbody>
          ${S.postes.map(p => { const qs = J.questions(p), m = J.g(p.id).mesure, n = so => qs.filter(x => x.sorte === so).length;
            return `<tr><td><button class="btn petit" data-aller="poste:${p.id}/questions">${esc(p.nom)} ›</button></td><td class="c">${n('chiffre')}</td><td class="c">${n('ouinon')}</td><td class="c">${n('rapport')}</td>
              <td class="c"><b>${m ? J.pct(m.score) : '–'}</b></td><td class="c">${J.hb(m && m.humeur)}</td><td><small>${m && m.ton ? esc(m.ton) : ''}</small></td></tr>`; }).join('')}</tbody></table></div></div>`;
    },
    danses() {
      const d = S.danse, h = new Date().getHours();
      const P = PACKS(), p = (h >= 5 && h < 7 ? P[0] : h < 11 && h >= 7 ? P[1] : h >= 11 && h < 14 ? P[2] : h >= 14 && h < 18 ? P[3] : h >= 18 && h < 22 ? P[4] : P[5]);
      S.pack = S.pack || p[0];
      return `<h1>${esc(t('Danses'))}</h1><p class="aide">${esc(t("Au-delà du seuil de l'objectif du jour du réseau, Troop danse en plein écran, puis revient."))}</p>
        <div class="carte"><div class="ligne"><label class="interrupteur"><input type="checkbox" id="d-actif" ${d.actif ? 'checked' : ''}><b>${esc(t('Troop danse'))}</b></label>
          <label class="interrupteur"><input type="checkbox" id="d-ouv" ${d.ouverture ? 'checked' : ''}>${esc(t("à l'ouverture"))}</label>
          <label class="interrupteur"><input type="checkbox" id="d-salut" ${d.salut ? 'checked' : ''}>${esc(t('quand on le salue'))}</label></div>
          <div class="ligne"><label class="champ">${esc(t("Seuil (% de l'objectif)"))}<input type="number" id="d-seuil" min="50" max="300" value="${d.seuil}"></label>
          <label class="champ">${esc(t('Durée (secondes)'))}<input type="number" id="d-duree" min="2" max="30" value="${d.duree}"></label>
          <label class="champ large">${esc(t('Texte sous le chiffre'))}<input type="text" id="d-texte" value="${esc(d.texte)}" maxlength="60"></label>
          <button class="btn fonce" id="d-ok">${esc(t('Enregistrer'))}</button></div></div>
        <div class="carte"><div class="ligne" style="margin-bottom:10px"><h2 style="margin:0">${esc(t('Les danses permises'))}</h2><span class="esp"></span>
          <select id="d-pack">${P.map(([k, n]) => `<option value="${k}" ${k === S.pack ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select></div>
          <p class="aide">${esc(t('Clique une danse pour la permettre ou non. Le moment de la journée choisit le décor ; ici, un aperçu.'))}</p>
          <div class="danses">${S.danses.map(x => { const [n, nom] = x.split('_'); return `<div class="danse ${d.danses.includes(x) ? '' : 'off'}" data-danse="${x}">
            <img src="../danses/trooper_${S.pack}_DNS-${n}_${nom}.svg" alt="" loading="lazy"><span><input type="checkbox" ${d.danses.includes(x) ? 'checked' : ''} tabindex="-1">${esc(nom)}</span></div>`; }).join('')}</div></div>`;
    },
    rapports() {
      return `<div class="ligne" style="margin-bottom:4px"><h1 style="margin:0">${esc(t('Rapports'))}</h1><span class="esp"></span><button class="btn fonce" id="rap-tous">${esc(t('Faire tous les rapports maintenant'))}</button></div><p class="aide">${esc(t("Chaque poste rend compte à son rythme : il lit les vraies données, suit sa fiche (KPI, méthode, ses 5 humeurs) et joint un graphique si c'est utile. Le rapport arrive dans l'onglet Questions de Troop, avec le portrait du poste à son humeur. Au-delà de 70 % de ton budget du jour, le rapport attend le créneau suivant."))}</p>
        ${M.matrice()}
        <div class="rapports-grille">${S.postes.filter(p => p.actif).map(p => { const n = M.ctrlsDe(p.id).length; return `<div class="carte" data-rap="${p.id}"><div class="ligne" style="align-items:flex-start"><img src="../${esc(p.portrait)}" alt="" style="width:56px">
          <div style="flex:1;min-width:240px"><div class="ligne"><b>${esc(p.nom)}</b><span class="esp"></span><button class="btn petit" data-aller="poste:${p.id}/rapport">${esc(t('Sa page ›'))}</button></div>${M.rythme(p)}
            <details class="zone" style="margin-top:10px" ${n ? 'open' : ''}><summary class="aide">${esc(t('Contrôles automatiques (%d) : une API, un oui / non, une notification ou un SMS', n))}</summary>${M.ctrls(p)}</details>
            <details class="zone"><summary class="aide">${esc(t("Le rapport du cockpit qu'il reprend : ses KPI (%d bloc(s))", S.rapports[p.id].blocs.length))}</summary>${M.blocs(p)}</details>
            <details><summary class="aide">${esc(t("Les appels à l'API que génère son rapport (%d)", (S.rapports[p.id].appels || []).length))}</summary>${M.appels(p)}</details>
            <details class="zone"><summary class="aide">${esc(t('Ses points de contrôle (oui / non, magasin par magasin)'))}${M.modifie(p.id, 'controles') ? ` <span class="etiq vert">${esc(t('modifié'))}</span>` : ''}</summary>${M.points(p)}</details>
            <details class="zone"><summary class="aide">${esc(t("Son rapport : ce qu'il contient"))}${M.modifie(p.id, 'rapport') ? ` <span class="etiq vert">${esc(t('modifié'))}</span>` : ''}</summary>${M.modele(p)}</details>
            ${M.derniers(p, 3)}</div></div></div>`; }).join('')}</div>`;
    },
    activite() {
      const a = S.activite || [];
      return `<h1>${esc(t('Activité'))}</h1><p class="aide">${esc(t('Les dernières questions des consultants et des franchisés.'))}</p>
        <div class="carte defile">${a.length ? `<table class="grille"><thead><tr><th>${esc(t('Quand'))}</th><th>${esc(t('Qui'))}</th><th>${esc(t('Question'))}</th><th>${esc(t('État'))}</th></tr></thead><tbody>${a.map(q => `<tr><td>${quand(q.cree)}</td>
          <td>${esc(q.nom)} <small>${esc(S.acces.noms_profils[q.profil] || q.profil)}</small></td><td>${esc(String(q.texte).slice(0, 160))}</td><td><small>${esc(q.statut)}</small></td></tr>`).join('')}</tbody></table>`
          : `<p class="vide">${esc(t('Aucune question pour le moment.'))}</p>`}</div>`;
    },
  };

  SECTIONS.theme = () => TH.page();
  SECTIONS.accueil = () => BV.accueil();
  SECTIONS.bienvenue = () => BV.page();
  SECTIONS.connexions = () => CX.page();
  SECTIONS.api = () => AP.page();

  // --- « Que veux-tu faire ? » et l'assistant « Bienvenue » (lot 3, Task 8 : src/bienvenue.php ; maquettes bo-1 à bo-5
  // validées le 04/12/2026). Le back office s'ouvre sur l'accueil : une entrée par action, puis les réglages ; tant que
  // la mise en route n'est pas finie, une carte la reprend à la première étape non faite. L'assistant : une page seule
  // (ni rail ni bande des postes), une étape par écran (#bienvenue/<étape>), chacune s'enregistre en avançant ; « Plus
  // tard » ramène à l'accueil. Fini, il ne revient plus ; ses deux tuiles restent (T8-3), #bienvenue/<étape> reste
  // servi. Le lot 4 y ajoute « Adapter un agent », « Brancher une connexion » et la saisie des connexions.
  const BV = {
    ETAPES: ['connexions', 'equipe', 'agents', 'fin'],
    b: () => S.bienvenue || { etapes: BV.ETAPES, faites: [], fini: true, reste: [], reste_etapes: [], connexions: {} },
    reprise() { const b = BV.b(); return BV.ETAPES.find(e => e === 'fin' || !b.faites.includes(e)); },
    // les personnes actives : la personne connectée d'abord, puis par profil (dirigeant, consultant, franchisé) et par nom
    equipe() {
      const rang = Object.keys(S.acces.noms_profils), moi = S.moi ? S.moi.id : 0;
      return S.acces.personnes.filter(p => p.actif).sort((a, b) => (b.id === moi) - (a.id === moi) || rang.indexOf(a.profil) - rang.indexOf(b.profil) || String(a.nom).localeCompare(b.nom));
    },
    agents() { const n = S.postes.filter(p => p.actif).length, m = S.postes.length; return I18n.pluriel(n, t('%d actif sur %d', n, m), t('%d actifs sur %d', n, m)); },
    barre: (n, sur) => `<div class="bv-barre"><span style="width:${Math.round(n / sur * 100)}%"></span></div>`,
    doux: x => `<span class="bv-doux">${esc(x)}</span>`,
    // les réglages : les sections d'aujourd'hui sous leur nom, puis ceux de l'appli
    reglages: l => `<h2 class="bv-petit-titre">${esc(t('Les réglages'))}</h2><ul class="bv-sections">${l.map(([k, n]) => `<li><a href="#${k}">${esc(n)}</a></li>`).join('')}
      <li><a href="../#reglages">${esc(t('Réglages de Troop'))}</a></li></ul>`,
    accueil() {
      const b = BV.b(), n = b.faites.length, sur = BV.ETAPES.length;
      let h = `<h1 class="bv-titre">${esc(t('Que veux-tu faire ?'))}</h1>`;
      if (!b.fini) h += `<div class="bv-reprise"><div class="bv-t"><b>${esc(t('Terminer la mise en route'))}</b><div class="bv-doux">${esc(I18n.pluriel(n, t('%d étape sur %d', n, sur), t('%d étapes sur %d', n, sur)))}</div>${BV.barre(n, sur)}</div><button class="btn primaire grand" data-aller="bienvenue/${BV.reprise()}">${esc(n ? t('Reprendre') : t('Commencer'))}</button></div>`;
      h += `<div class="bv-actions-g"><button class="bv-action" data-bv-personne><b>${esc(t('Ajouter une personne'))}</b><small>${esc(t('Nom, téléphone, profil, magasins.'))}</small></button>
        <button class="bv-action" data-aller="bienvenue/agents"><b>${esc(t('Choisir mes agents'))}</b><small>${esc(BV.agents() + '.')}</small></button></div>`;
      return h + BV.reglages([['acces', t('Accès')], ['personnes', t('Personnes')], ['budget', t('Budget')], ['postes', t('Tous les postes')], ['rapports', t('Tous les rapports')], ['connexions', t('Connexions')],
        ['humeurs', t('Humeurs')], ['danses', t('Danses')], ['theme', t('Thème')], ['activite', t('Activité')]]);
    },
    // une étape : son nom, « Étape n sur 4 », la barre, le titre, l'écran, puis Retour / Suivant (Terminer à la fin)
    page() {
      const e = onglet, i = BV.ETAPES.indexOf(e), sur = BV.ETAPES.length;
      const titre = { connexions: t('Vos connexions'), equipe: t('Votre équipe'), agents: t('Vos agents'), fin: t('Fin de la mise en route') }[e];
      return `<div class="bv-page ${e === 'equipe' || e === 'agents' ? 'large' : ''}"><div class="bv-haut"><span>${esc(t('Bienvenue'))}</span><span>${esc(t('Étape %d sur %d', i + 1, sur))}</span></div>
        ${BV.barre(i + 1, sur)}<h1>${esc(titre)}</h1>${BV.E[e](BV.b())}
        <div class="bv-actions"><div>${i ? `<button class="btn grand" data-aller="bienvenue/${BV.ETAPES[i - 1]}">${esc(t('Retour'))}</button>` : ''}</div>
          <div class="droite"><button class="btn primaire grand" data-bv-avancer="${e}">${esc(e === 'fin' ? t('Terminer') : t('Suivant'))}</button></div></div></div>`;
    },
    E: {
      // ce qui est branché, en lecture seule (rien que oui ou non, jamais une clé) : les quatre lignes de la maquette bo-2
      // (Cockpit, Social, SMS, API de votre système, qui ne compte que les API saisies à la main : aucune au lot 3), plus
      // le Marketing et Landing, chacun sous son nom, quand ils sont branchés (T8-5) ; la note seulement quand rien ne
      // l'est (T8-4). Le lot 4 y met la saisie.
      connexions(b) {
        const c = b.connexions || {}, etat = on => on ? `<span class="bv-ok">${esc(t('branché'))}</span>` : BV.doux(t('non branché'));
        const ligne = (nom, quoi, x) => `<tr><td><b>${esc(nom)}</b><small class="bv-doux">${esc(quoi)}</small></td><td>${x}</td></tr>`;
        const rien = !(c.cockpit || c.social || c.marketing || c.landing || c.sms || c.api);
        return `<table class="bv-table"><thead><tr><th>${esc(t('Connexion'))}</th><th>${esc(t('État'))}</th></tr></thead><tbody>
          ${ligne('Cockpit', t('ventes, magasins, formation'), etat(c.cockpit))}${ligne('Social', t('posts, avis'), etat(c.social))}
          ${c.marketing ? ligne('Marketing', t('campagnes, médiathèque'), etat(true)) : ''}${c.landing ? ligne(t('Site Landing'), t('produits, magasins'), etat(true)) : ''}
          ${ligne(t('SMS'), t('les SMS envoyés par Troop'), etat(c.sms))}
          ${ligne(t('API de votre système'), t('les routes saisies'), c.api ? `<span class="bv-ok">${esc(I18n.pluriel(c.api, t('%d branchée', c.api), t('%d branchées', c.api)))}</span>` : BV.doux(t('aucune')))}</tbody></table>
          ${rien ? `<p class="bv-doux bv-note">${esc(t('Votre contact Trooper les branche pour vous.'))}</p>` : ''}`;
      },
      // les personnes actives en tableau compact (une carte par personne sur un téléphone), « + une personne »
      equipe() {
        const noms = S.acces.noms_profils, mags = p => p.magasins.slice(0, 3).map(m => m.nom).join(', ') + (p.magasins.length > 3 ? ` +${p.magasins.length - 3}` : '');
        const ligne = p => `<tr><td data-l="${esc(t('personne\u0004Nom'))}"><b>${esc(p.nom)}</b>${S.moi && p.id === S.moi.id ? ' ' + BV.doux(t('(vous)')) : ''}</td>
          <td data-l="${esc(t('Profil'))}">${esc(noms[p.profil] || p.profil)}</td>
          <td data-l="${esc(t('Magasins'))}">${p.profil === 'pdg' ? esc(t('magasins\u0004tous')) : p.magasins.length ? esc(mags(p)) : BV.doux(t('aucun'))}</td>
          <td data-l="${esc(t('Courriel'))}">${p.email ? esc(p.email) : BV.doux(t('aucun'))}</td></tr>`;
        return `<table class="bv-table bv-rwd"><thead><tr><th>${esc(t('personne\u0004Nom'))}</th><th>${esc(t('Profil'))}</th><th>${esc(t('Magasins'))}</th><th>${esc(t('Courriel'))}</th></tr></thead>
          <tbody>${BV.equipe().map(ligne).join('')}</tbody></table><p class="bv-plus"><button class="btn" data-bv-personne>${esc(t('+ une personne'))}</button></p>`;
      },
      // les postes, un interrupteur chacun (seul `actif` change : op poste_activer) ; chaque poste garde ses réglages
      agents() {
        return `<table class="bv-agents"><tbody>${S.postes.map(p => `<tr><td class="bv-p"><img src="../${esc(p.portrait)}" alt=""></td>
          <td><b>${esc(p.nom)}</b><small>${esc(String(p.prend).split(',').slice(0, 3).map(x => x.trim()).join(', '))}</small></td>
          <td class="bv-num"><button class="bv-bascule ${p.actif ? 'on' : ''}" role="switch" aria-checked="${p.actif ? 'true' : 'false'}" aria-label="${esc(p.nom)}" data-bv-poste="${esc(p.id)}"></button></td></tr>`).join('')}</tbody></table>`;
      },
      // le résumé, chaque ligne avec « Voir », puis ce qui reste (une liste courte, dans la langue de la personne)
      fin(b) {
        const c = b.connexions || {}, nc = ['cockpit', 'social', 'marketing', 'landing', 'sms'].filter(k => c[k]).length + (c.api || 0), np = BV.equipe().length;
        const voir = e => `<dd class="m"><a href="#bienvenue/${e}">${esc(t('Voir'))}</a></dd>`;
        const comment = { connexions: BV.doux(t('votre contact Trooper')), equipe: `<button class="lien" data-bv-personne>${esc(t('+ une personne'))}</button>`,
          agents: `<a href="#bienvenue/agents">${esc(t('Choisir mes agents'))}</a>` };
        return `<dl class="bv-resume"><dt>${esc(t('Connexions'))}</dt><dd>${nc ? esc(I18n.pluriel(nc, t('%d branchée', nc), t('%d branchées', nc))) : BV.doux(t('aucune'))}</dd>${voir('connexions')}
          <dt>${esc(t('Équipe'))}</dt><dd>${esc(I18n.pluriel(np, t('%d personne', np), t('%d personnes', np)))}</dd>${voir('equipe')}
          <dt>${esc(t('Agents'))}</dt><dd>${esc(BV.agents())}</dd>${voir('agents')}</dl>
          <h2 class="bv-petit-titre bv-reste-titre">${esc(t('Ce qui reste'))}</h2>
          ${b.reste.length ? `<ul class="bv-reste">${b.reste.map((x, i) => `<li><span class="bv-att">${esc(x)}</span>${comment[b.reste_etapes[i]] || ''}</li>`).join('')}</ul>` : `<p class="bv-doux">${esc(t('Rien : tout est prêt.'))}</p>`}`;
      },
    },
    brancher() {
      const c = $('#corps');
      c.querySelectorAll('[data-bv-personne]').forEach(x => { x.onclick = () => BV.personne(); });
      c.querySelectorAll('[data-bv-avancer]').forEach(x => { x.onclick = () => BV.avancer(x); });
      c.querySelectorAll('[data-bv-poste]').forEach(x => { x.onclick = () => BV.activer(x); });
    },
    // « Suivant » : l'étape faite (rien ne s'écrit en accès support : il regarde, l'écran avance), puis la suivante ;
    // « Terminer » : fini, retour à l'accueil
    async avancer(x) {
      const e = x.dataset.bvAvancer, avant = BV.b().fini;
      x.disabled = true;
      if (!S.moi.support) {
        try { S = await api({ op: 'bienvenue_avancer', etape: e }); } catch (err) { if (err.message !== 'connexion') toast(err.message); x.disabled = false; return; }
      }
      if (e !== 'fin') { aller('bienvenue/' + BV.ETAPES[BV.ETAPES.indexOf(e) + 1]); return; }
      if (!avant && BV.b().fini) toast(t('Mise en route terminée.'));
      aller('accueil');
    },
    async activer(x) {
      const id = x.dataset.bvPoste, on = x.getAttribute('aria-checked') !== 'true';
      x.disabled = true;
      try { S = await api({ op: 'poste_activer', id, actif: on }); rendre(); } catch (err) { if (err.message !== 'connexion') toast(err.message); x.disabled = false; return; }
      const y = $(`[data-bv-poste="${id}"]`); if (y) y.focus();
    },
    // « + une personne » : une modale en deux écrans, la saisie puis le résumé ; « Enregistrer » passe par l'op personne
    // (tr_personne_ecrire) ; une erreur du serveur s'y dit, la saisie reste
    personne() {
      const p = { nom: '', telephone: '', profil: 'franchise', magasins: [], email: '' }, mags = S.magasins || [], noms = S.acces.noms_profils;
      const d = document.createElement('div'); d.className = 'bv-voile';
      let ecran = 1;
      const lire = () => { if (ecran !== 1) return; p.nom = d.querySelector('#bv-nom').value.trim(); p.telephone = d.querySelector('#bv-tel').value.trim(); p.email = d.querySelector('#bv-email').value.trim(); };
      const erreur = m => { d.querySelector('.bv-err').textContent = m; };
      const fermer = () => { d.remove(); const x = $('[data-bv-personne]'); if (x) x.focus(); };
      const dessiner = () => {
        const magasins = p.profil === 'pdg' ? t('magasins\u0004tous') : p.magasins.map(m => m.nom).join(', ');
        const saisie = `<h2 id="bv-m-titre">${esc(t('Une personne'))}</h2><div class="bv-pile">
          <label>${esc(t('personne\u0004Nom'))}<input type="text" id="bv-nom" value="${esc(p.nom)}" maxlength="120" autocomplete="off"></label>
          <label>${esc(t('Téléphone'))}<input type="tel" id="bv-tel" value="${esc(p.telephone)}" placeholder="+32470…" autocomplete="off"></label>
          <div><span class="bv-lbl" id="bv-l-profil">${esc(t('Profil'))}</span><div class="bv-seg" role="group" aria-labelledby="bv-l-profil">${Object.entries(noms).map(([k, n]) => `<button type="button" data-profil="${esc(k)}" aria-pressed="${k === p.profil}">${esc(n)}</button>`).join('')}</div></div>
          <div id="bv-mags" ${p.profil === 'pdg' ? 'hidden' : ''}><span class="bv-lbl">${esc(t('Magasins'))}</span>${mags.length ? `<div class="bv-puces">${mags.map(m => `<button type="button" class="bv-puce" data-mag="${m.id}" data-nom="${esc(m.nom)}" aria-pressed="${p.magasins.some(x => x.id === m.id)}">${esc(m.nom || '#' + m.id)}</button>`).join('')}</div>` : BV.doux(t('Liste des magasins indisponible.'))}</div>
          <label><span>${esc(t('Courriel'))} <span class="bv-aide">${esc(t('facultatif'))}</span></span><input type="email" id="bv-email" value="${esc(p.email)}" maxlength="190" autocomplete="off"></label></div>`;
        const resume = `<h2 id="bv-m-titre">${esc(t('Résumé'))}</h2><dl class="bv-resume deux"><dt>${esc(t('personne\u0004Nom'))}</dt><dd>${esc(p.nom)}</dd>
          <dt>${esc(t('Téléphone'))}</dt><dd>${esc(p.telephone)}</dd><dt>${esc(t('Profil'))}</dt><dd>${esc(noms[p.profil])}</dd>
          <dt>${esc(t('Magasins'))}</dt><dd>${magasins ? esc(magasins) : BV.doux(t('aucun'))}</dd><dt>${esc(t('Courriel'))}</dt><dd>${p.email ? esc(p.email) : BV.doux(t('aucun'))}</dd></dl>
          <p class="bv-doux bv-note">${esc(t('Il entre avec son téléphone, par un code SMS.'))}</p>`;
        d.innerHTML = `<div class="bv-modale" role="dialog" aria-modal="true" aria-labelledby="bv-m-titre"><div class="bv-haut"><span>${esc(t('Une personne'))}</span><span>${esc(t('%d sur %d', ecran, 2))}</span></div>
          ${ecran === 1 ? saisie : resume}<p class="bv-err" role="alert"></p>
          <div class="bv-actions"><button type="button" class="btn grand" data-m="${ecran === 1 ? 'annuler' : 'modifier'}">${esc(ecran === 1 ? t('Annuler') : t('Modifier'))}</button>
            <button type="button" class="btn primaire grand" data-m="${ecran === 1 ? 'suivant' : 'enregistrer'}">${esc(ecran === 1 ? t('Suivant') : t('Enregistrer'))}</button></div></div>`;
        d.querySelector(ecran === 1 ? '#bv-nom' : '[data-m="enregistrer"]').focus();
      };
      d.addEventListener('keydown', e => { if (e.key === 'Escape') fermer(); });
      d.addEventListener('click', async e => {
        const b = e.target.closest('button'); if (!b) return;
        if (b.dataset.profil) {
          p.profil = b.dataset.profil; d.querySelectorAll('[data-profil]').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
          d.querySelector('#bv-mags').hidden = p.profil === 'pdg'; return;
        }
        if (b.dataset.mag) {
          const id = +b.dataset.mag, i = p.magasins.findIndex(m => m.id === id);
          if (i < 0) p.magasins.push({ id, nom: b.dataset.nom }); else p.magasins.splice(i, 1);
          b.setAttribute('aria-pressed', String(i < 0)); return;
        }
        const m = b.dataset.m;
        if (m === 'annuler') fermer();
        else if (m === 'modifier') { ecran = 1; dessiner(); }
        else if (m === 'suivant') { lire(); if (!p.nom || !p.telephone) { erreur(t('Il faut un nom et un téléphone.')); return; } ecran = 2; dessiner(); }
        else if (m === 'enregistrer') {
          b.disabled = true;
          try { S = await api({ op: 'personne', id: 0, nom: p.nom, telephone: p.telephone, profil: p.profil, email: p.email, magasins: p.profil === 'pdg' ? [] : p.magasins, actif: true }); }
          catch (err) { if (err.message === 'connexion') { d.remove(); return; } b.disabled = false; erreur(err.message); return; }
          d.remove(); toast(t('Personne ajoutée.')); rendre();
        }
      });
      document.body.appendChild(d);
      dessiner();
    },
  };

  // --- « Connexions » (lot 4, Task 1 : src/connexions.php ; maquettes connexions-1 à 3 validées le 05/12/2026) : une
  // ligne par connexion active (son type, son nom, son adresse et un détail, le dernier essai dit par la couleur du texte),
  // Tester, Modifier, Retirer ; la ligne TF Buddy grisée ; « Ajouter » ouvre le choix du type. Une clé ne se voit jamais :
  // ses 4 derniers caractères ; un jeton laissé vide garde l'actuel. Les ops connexions, connexion_enregistrer,
  // connexion_tester (une saisie : brouillon, rien d'enregistré) et connexion_retirer d'api/admin.php.
  const CX = {
    onglet: 'liste',
    // le nom d'un type dans le tableau (la Task 5 y ajoute le compte mail)
    noms: () => ({ cockpit: 'Cockpit', marketing: 'Marketing', social: 'Social', landing: 'Landing', github: 'GitHub', smsapi: t('SMS'), manuelle: 'API' }),
    // les onglets [clé, nom, rendu] : « Vues dans vos dépôts (N) » quand Troop a vu des API dans les dépôts (Task 3 ; N :
    // celles qui ne sont pas branchées) ; la barre ne paraît qu'à deux
    onglets: () => {
      const l = S.suggestions || [], n = l.filter(x => !x.branchee).length;
      return [['liste', t('Vos connexions'), () => CX.tableau()], ...(l.length ? [['depots', t('Vues dans vos dépôts (%d)', n), () => CX.suggestions()]] : [])];
    },
    // « Ajouter » : d'abord ce qui se saisit à part, [{ cle, nom, quoi, ouvrir() }] (la Task 3 : « Une API » ; la Task 5 :
    // « Compte mail ») ; puis les types simples qui manquent, ceux du groupe seulement avec un cockpit (PDG-2)
    premiers: () => [{ nom: t('Une API'), quoi: t('Votre système, ou un service qui publie sa description (Swagger ou OpenAPI).'), ouvrir: () => AP.ouvrir() }],
    offres: () => [
      { type: 'marketing', groupe: true, nom: 'Marketing', quoi: t('campagnes, médiathèque') },
      { type: 'social', groupe: true, nom: 'Social', quoi: t('posts, avis') },
      { type: 'landing', groupe: true, nom: t('Site Landing'), quoi: t('produits, magasins') },
      { type: 'github', nom: 'GitHub', quoi: t('dépôts, pull requests') },
      { type: 'smsapi', nom: t('SMS'), quoi: t('les SMS envoyés par Troop') }],
    // l'adresse d'un nouveau compte GitHub ou SMSAPI (celle du serveur, TR_CONNEXION_DEFAUTS)
    defauts: { github: 'https://api.github.com', smsapi: 'https://api.smsapi.com' },
    // les réglages d'un type lus dans ses champs (les dépôts de GitHub : ses deux listes, lues à part)
    reglages: { cockpit: ['url_formation'], social: ['ds_url'], github: ['comptes'], smsapi: ['expediteur', 'pays'] },
    // le détail sous l'adresse (la Task 3 y ajoute les opérations permises d'une API)
    details: {
      github: c => { const n = (c.config.comptes || []).length, d = (c.config.depots || []).length;
        return [n ? I18n.pluriel(n, t('%d compte', n), t('%d comptes', n)) : '', d ? I18n.pluriel(d, t('%d dépôt', d), t('%d dépôts', d)) : ''].filter(Boolean).join(', '); },
      smsapi: c => c.config.expediteur ? t('expéditeur %s', c.config.expediteur) : '',
      manuelle: c => { const n = (c.config.permises || []).length; return I18n.pluriel(n, t('%d opération permise', n), t('%d opérations permises', n)); },
    },
    a: k => (S.connexions || []).some(c => c.type === k),
    page() {
      const o = CX.onglets(), on = o.find(x => x[0] === CX.onglet) || o[0];
      return `<div class="l4-page"><div class="l4-tete"><h1>${esc(t('Connexions'))}</h1><button class="btn primaire grand" data-cx-ajouter>${esc(t('Ajouter'))}</button></div>
        <p class="aide">${esc(t("Ce que Troop lit et fait chez vous. Les clés restent chiffrées : on n'en voit que les 4 derniers caractères."))}</p>
        ${o.length > 1 ? `<div class="onglets">${o.map(([k, n]) => `<button data-cx-onglet="${esc(k)}" class="${k === on[0] ? 'on' : ''}">${esc(n)}</button>`).join('')}</div>` : ''}${on[2]()}</div>`;
    },
    essai(e) {
      if (!e) return `<span class="att-txt">${esc(t('jamais essayé'))}</span>`;
      return `<span class="${e.ok ? 'ok-txt' : 'err-txt'}">${esc(e.ok ? e.message : t('refusé : %s', e.message))}</span>${e.le ? `<small>${esc(quand(e.le))}</small>` : ''}`;
    },
    tableau() {
      const noms = CX.noms(), l = S.connexions || [];
      const ligne = c => { const d = CX.details[c.type] ? CX.details[c.type](c) : '';
        return `<tr><td data-l="${esc(t('Type'))}">${esc(noms[c.type] || c.type)}</td><td data-l="${esc(t('Nom'))}"><b>${esc(c.nom)}</b></td>
          <td data-l="${esc(t('Adresse'))}"><span class="adresse">${esc(c.url)}</span>${d ? `<small>${esc(d)}</small>` : ''}</td><td data-l="${esc(t('Dernier essai'))}">${CX.essai(c.essai)}</td>
          <td class="l4-act"><button class="btn petit" data-cx-tester="${c.id}">${esc(t('Tester'))}</button><button class="btn petit" data-cx-modifier="${c.id}">${esc(t('Modifier'))}</button><button class="btn petit l4-retirer" data-cx-retirer="${c.id}">${esc(t('Retirer'))}</button></td></tr>`; };
      return `<table class="l4-tab rwd"><thead><tr><th>${esc(t('Type'))}</th><th>${esc(t('Nom'))}</th><th>${esc(t('Adresse'))}</th><th>${esc(t('Dernier essai'))}</th><th></th></tr></thead><tbody>
        ${l.map(ligne).join('')}<tr class="l4-gris"><td data-l="${esc(t('Type'))}">TF Buddy</td><td data-l="${esc(t('Nom'))}"><b>TF Buddy</b></td><td colspan="3">${esc(t('Arrive avec le protocole TF Buddy'))}</td></tr></tbody></table>`;
    },
    // « Vues dans vos dépôts » (maquette connexions-5) : les API que Troop a vues en lisant les dépôts ; « Brancher » ouvre
    // « Ajouter une API », l'adresse déjà remplie ; une API déjà branchée le dit en vert. Rien n'y est appelé.
    suggestions() {
      const jour = d => { try { return new Date(d + 'T12:00:00').toLocaleDateString(I18n.locale(), { day: '2-digit', month: '2-digit' }); } catch (e) { return d; } };
      const ligne = x => `<tr><td data-l="${esc(t('API'))}"><b>${esc(x.nom)}</b></td>
        <td data-l="${esc(t('Vue dans'))}">${x.depot ? `<span class="mono">${esc(x.depot)}</span>` : ''}<small>${esc(x.le ? (x.fichier ? t('%s, le %s', x.fichier, jour(x.le)) : t('le %s', jour(x.le))) : x.fichier)}</small></td>
        <td data-l="${esc(t('Adresse'))}"><span class="adresse">${esc(x.adresse)}</span></td>
        <td class="l4-act">${x.branchee ? `<span class="ok-txt">${esc(t('branchée'))}</span>` : `<button class="btn petit" data-cx-brancher="${x.id}">${esc(t('Brancher'))}</button>`}</td></tr>`;
      return `<p class="aide">${esc(t('Des API que Troop a vues en lisant vos dépôts GitHub. « Brancher » ouvre « Ajouter une API », l\'adresse déjà remplie.'))}</p>
        <table class="l4-tab rwd"><thead><tr><th>${esc(t('API'))}</th><th>${esc(t('Vue dans'))}</th><th>${esc(t('Adresse'))}</th><th></th></tr></thead><tbody>${(S.suggestions || []).map(ligne).join('')}</tbody></table>`;
    },
    brancher() {
      const c = $('#corps');
      c.querySelectorAll('[data-cx-onglet]').forEach(x => { x.onclick = () => { CX.onglet = x.dataset.cxOnglet; rendre(); }; });
      c.querySelectorAll('[data-cx-ajouter]').forEach(x => { x.onclick = () => CX.ajouter(); });
      c.querySelectorAll('[data-cx-tester]').forEach(x => { x.onclick = () => CX.tester(x); });
      c.querySelectorAll('[data-cx-modifier]').forEach(x => { x.onclick = () => { const k = S.connexions.find(y => y.id === +x.dataset.cxModifier); if (k && k.type === 'manuelle') AP.modifier(k); else CX.forme(k); }; });
      c.querySelectorAll('[data-cx-brancher]').forEach(x => { x.onclick = () => { const g = (S.suggestions || []).find(y => y.id === +x.dataset.cxBrancher); AP.ouvrir(g ? g.adresse : ''); }; });
      c.querySelectorAll('[data-cx-retirer]').forEach(x => { x.onclick = () => CX.retirer(x); });
    },
    // la page après un enregistrement ou un retrait : tout relu (la mise en route compte les connexions)
    async relire() { try { S = await api(); } catch (e) { /* la liste rendue par l'op suffit */ } rendre(); },
    async tester(x) {
      x.disabled = true;
      try { const r = await api({ op: 'connexion_tester', id: +x.dataset.cxTester }); S.connexions = r.connexions; rendre(); toast(r.ok ? t('Essai réussi.') : t('refusé : %s', r.message)); }
      catch (e) { x.disabled = false; if (e.message !== 'connexion') toast(e.message); }
    },
    async retirer(x) {
      const c = S.connexions.find(k => k.id === +x.dataset.cxRetirer);
      if (!c || !confirm(t('Retirer « %s » ? Sa clé est effacée et ses actions en attente passent en échec.', c.nom))) return;
      x.disabled = true;
      try { const r = await api({ op: 'connexion_retirer', id: c.id }); S.connexions = r.connexions; S.suggestions = r.suggestions; toast(r.actions ? t('Connexion retirée ; %d action(s) en attente mise(s) en échec.', r.actions) : t('Connexion retirée.')); }
      catch (e) { x.disabled = false; if (e.message !== 'connexion') toast(e.message); return; }
      CX.relire();
    },
    // une fenêtre (comme « Une personne ») : Échap ou « Annuler » la ferme, le focus revient où il était
    modale(html, clic) {
      const d = document.createElement('div'), avant = document.activeElement;
      d.className = 'bv-voile';
      d.innerHTML = `<div class="bv-modale" role="dialog" aria-modal="true" aria-labelledby="cx-m-titre">${html}</div>`;
      d.fermer = () => { d.remove(); if (avant && avant.isConnected) avant.focus(); };
      d.addEventListener('keydown', e => { if (e.key === 'Escape') d.fermer(); });
      d.addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; if (b.dataset.m === 'annuler') d.fermer(); else clic(b, d); });
      document.body.appendChild(d);
      (d.querySelector('input, .l4-type:not(:disabled), [data-m]') || d).focus();
      return d;
    },
    // « Ajouter » : ce qui manque (PDG-2 : Marketing, Social et Landing seulement avec un cockpit ; le cockpit jamais) ;
    // TF Buddy grisé ; la note dit ce qui est déjà branché (cela se modifie dans le tableau)
    ajouter() {
      const a = CX.a, noms = CX.noms(), premiers = CX.premiers();
      const offres = CX.offres().filter(o => !a(o.type) && (!o.groupe || a('cockpit')));
      const deja = Object.keys(noms).filter(k => k !== 'manuelle' && a(k)).map(k => noms[k]);
      let liste = deja.join(', ');
      try { liste = new Intl.ListFormat(I18n.locale(), { style: 'long', type: 'conjunction' }).format(deja); } catch (e) { /* la virgule suffit */ }
      const type = (o, i) => `<button type="button" class="l4-type" data-cx-offre="${i}"><b>${esc(o.nom)}</b><small>${esc(o.quoi)}</small></button>`;
      const tout = [...premiers, ...offres];
      CX.modale(`<div class="bv-haut"><span>${esc(t('Ajouter une connexion'))}</span><span></span></div><h2 id="cx-m-titre">${esc(t('Que voulez-vous brancher ?'))}</h2>
        <div class="l4-types">${tout.map(type).join('')}<button type="button" class="l4-type" disabled><b>TF Buddy</b><small>${esc(t('Arrive avec le protocole TF Buddy'))}</small></button></div>
        ${deja.length ? `<p class="bv-doux bv-note">${esc(I18n.pluriel(deja.length, t('%s est déjà branché : il se modifie dans le tableau.', liste), t('%s sont déjà branchés : ils se modifient dans le tableau.', liste)))}</p>` : ''}
        <div class="bv-actions"><div><button type="button" class="btn grand" data-m="annuler">${esc(t('Annuler'))}</button></div><div class="droite"></div></div>`, (b, d) => {
        const o = tout[+b.dataset.cxOffre]; if (!o) return;
        d.remove();
        if (o.ouvrir) o.ouvrir(); else CX.forme(null, o.type);
      });
    },
    // « Modifier » (c, une connexion de S.connexions) ou un nouveau type simple (c null) : l'adresse, les réglages du type,
    // le jeton ; « Tester » essaie la saisie sans l'enregistrer ; « Enregistrer » l'écrit
    forme(c, type) {
      type = c ? c.type : type;
      const cfg = c ? c.config : {}, noms = CX.noms(), nom = c ? c.nom : (CX.offres().find(o => o.type === type) || {}).nom || noms[type] || type;
      const champ = (k, label, v, o = {}) => `<label>${o.aide ? `<span>${esc(label)} <span class="bv-aide">${esc(o.aide)}</span></span>` : esc(label)}<input type="${o.type || 'url'}" ${o.mono === false ? '' : 'class="mono-champ"'} data-cx="${k}" value="${esc(v ?? '')}" ${o.max ? `maxlength="${o.max}"` : ''} ${o.num ? 'inputmode="numeric"' : ''} autocomplete="off" spellcheck="false"></label>`;
      const zone = (k, label, v, aide) => `<label><span>${esc(label)} <span class="bv-aide">${esc(aide)}</span></span><textarea class="mono-champ" data-cx="${k}" rows="3" spellcheck="false">${esc(v)}</textarea></label>`;
      const depots = p => (cfg.depots || []).filter(x => !!x.prive === p).map(x => x.nom).join('\n');
      const url = champ('url', t("Adresse de l'API"), c ? c.url : CX.defauts[type] || '');
      const f = {
        cockpit: () => url + champ('url_formation', t('Adresse de la Formation'), cfg.url_formation),
        social: () => url + champ('ds_url', t('Adresse du design system'), cfg.ds_url, { aide: t('facultatif') }),
        github: () => url + champ('comptes', t('Comptes'), (cfg.comptes || []).join(', '), { type: 'text', aide: t('séparés par des virgules') })
          + zone('publics', t('Dépôts publics'), depots(false), t('un par ligne : compte/dépôt')) + zone('prives', t('Dépôts privés'), depots(true), t('un par ligne : compte/dépôt')),
        smsapi: () => url + champ('expediteur', t('Expéditeur'), cfg.expediteur, { type: 'text', mono: false, max: 11, aide: t('11 caractères au plus, le nom validé chez SMSAPI') })
          + champ('pays', t('Indicatif du pays'), cfg.pays, { type: 'text', num: true, max: 4, aide: t('sans le +, par exemple 32') }),
        manuelle: () => champ('nom', t('Nom'), c ? c.nom : '', { type: 'text', mono: false, max: 80 }) + url,
      }[type] || (() => url);
      const fin = c && c.secret_pose ? (String(c.fin).startsWith('•') ? t("l'actuel finit par %s", c.fin) : t('clé à ressaisir')) : '';
      const jeton = `<label><span>${esc(type === 'github' ? t('Jetons') : t('Jeton'))} <span class="bv-aide">${esc(fin || (type === 'github' ? t('facultatifs, séparés par des virgules') : ''))}</span></span>
        <input type="password" data-cx="jeton" value="" ${fin ? `placeholder="${esc(t('vide : on garde l\'actuel'))}"` : ''} autocomplete="new-password">
        <span class="bv-aide">${esc(t('Jamais montré, ni ici ni ailleurs.'))}</span></label>`;
      const titre = c ? (type === 'cockpit' ? t('Modifier le cockpit') : t('Modifier %s', nom)) : nom;
      const lire = d => {
        const v = k => { const x = d.querySelector(`[data-cx="${k}"]`); return x ? x.value.trim() : ''; }, config = {};
        (CX.reglages[type] || []).forEach(k => { config[k] = v(k); });
        if (type === 'github') {
          const l = (k, p) => v(k).split(/[\s,]+/).filter(Boolean).map(n => ({ nom: n, prive: p }));
          config.depots = [...l('publics', false), ...l('prives', true)];
        }
        return { type, nom: type === 'manuelle' ? v('nom') : c ? c.nom : '', url: v('url'), config, jeton: v('jeton') };
      };
      CX.modale(`<div class="bv-haut"><span>${esc(c ? noms[type] || type : t('Ajouter une connexion'))}</span><span></span></div><h2 id="cx-m-titre">${esc(titre)}</h2>
        <div class="bv-pile">${f()}${jeton}</div><p class="l4-essai" hidden></p><p class="bv-err" role="alert"></p>
        <div class="bv-actions"><div><button type="button" class="btn grand" data-m="annuler">${esc(t('Annuler'))}</button></div>
          <div class="droite"><button type="button" class="btn grand" data-m="tester">${esc(t('Tester'))}</button><button type="button" class="btn primaire grand" data-m="enregistrer">${esc(t('Enregistrer'))}</button></div></div>`, async (b, d) => {
        const err = d.querySelector('.bv-err'), essai = d.querySelector('.l4-essai'), s = lire(d);
        err.textContent = '';
        if (b.dataset.m === 'tester') {
          b.disabled = true; essai.hidden = true;
          try { const r = await api({ op: 'connexion_tester', id: c ? c.id : null, brouillon: s });
            essai.className = 'l4-essai ' + (r.ok ? 'ok-txt' : 'err-txt'); essai.textContent = r.ok ? t('Connexion réussie.') : t('refusé : %s', r.message); essai.hidden = false; }
          catch (e) { if (e.message === 'connexion') { d.remove(); return; } err.textContent = e.message; }
          b.disabled = false;
        }
        if (b.dataset.m === 'enregistrer') {
          b.disabled = true;
          try { S.connexions = (await api({ op: 'connexion_enregistrer', id: c ? c.id : null, ...s })).connexions; }
          catch (e) { if (e.message === 'connexion') { d.remove(); return; } b.disabled = false; err.textContent = e.message; return; }
          d.remove(); toast(t('Connexion enregistrée.')); CX.relire();
        }
      });
    },
  };

  // --- « Ajouter une API » (lot 4, Task 3 : src/api_manuelle.php ; maquettes api-1 à api-6 validées le 05/12/2026) : un
  // assistant en page seule (comme Bienvenue), six écrans, un geste chacun : sa description (son adresse, ou le fichier
  // déposé), son adresse de base et sa clé, ce que Troop peut y faire (les opérations permises, 40 au plus), un essai (une
  // lecture, rien n'est gardé), qui y a droit (les profils), le résumé et « Enregistrer ». Le brouillon ne vit que dans
  // la page, la clé saisie aussi (jamais gardée ailleurs ; on n'en montre que la fin) ; « Quitter » l'oublie. « Modifier »
  // une API du tableau ouvre le résumé. Les ops api_lire_swagger (rien n'est gardé), api_essayer (une lecture) et
  // connexion_enregistrer (type manuelle, ses droits avec) d'api/admin.php.
  const AP = {
    b: null,
    SUR: 6,
    AUTHS: () => [['bearer', 'Bearer'], ['entete', t('En-tête')], ['basique', t('Basique')], ['requete', t('Paramètre')]],
    neuf: adresse => ({ id: null, nom: '', swagger_url: adresse || '', swagger_texte: '', fichier: '', lu: null, url: '', auth: { type: 'bearer', nom: '' }, jeton: '', fin: '',
      permises: [], essai: null, essaiOp: '', essaiParams: {}, droits: { consultant: false, franchise: false }, erreur: '' }),
    ouvrir(adresse) { AP.b = AP.neuf(typeof adresse === 'string' ? adresse : ''); aller('api/1'); },
    async modifier(c) {
      let lu; try { lu = await api({ op: 'api_lire_swagger', id: c.id }); } catch (e) { if (e.message !== 'connexion') toast(e.message); return; }
      const cfg = c.config || {};
      AP.b = { ...AP.neuf(cfg.swagger_url || ''), id: c.id, nom: c.nom, lu: { titre: lu.titre, serveurs: lu.serveurs || [], operations: lu.operations || [], total: lu.total },
        url: c.url, auth: { type: 'bearer', nom: '', ...(cfg.auth || {}) }, fin: c.secret_pose ? c.fin : '', permises: (cfg.permises || []).slice(),
        droits: { consultant: false, franchise: false, ...(c.droits || {}) } };
      aller('api/6');
    },
    quitter() { AP.b = null; aller('connexions'); },
    aideCle: j => t("Gardée chiffrée. Ensuite, on n'en voit que la fin : %s.", j ? '••••' + j.slice(-4) : AP.b.fin || '••••'),
    compte: () => t('%d permises sur %d ; 40 au plus.', AP.b.permises.length, AP.b.lu.operations.length),
    page() {
      if (!AP.b) AP.b = AP.neuf('');
      let n = +onglet;
      if (!(n >= 1 && n <= AP.SUR) || !AP.b.lu) n = Math.min(Math.max(n || 1, 1), AP.b.lu ? AP.SUR : 1);
      if (String(n) !== onglet) { onglet = String(n); adresse(); }
      const b = AP.b, titres = [t('Sa description'), t('Son adresse et sa clé'), t('Ce que Troop peut y faire'), t('Un essai'), t('Qui y a droit'), t('Résumé')];
      const droite = n === AP.SUR ? `<button class="btn primaire grand" data-ap="enregistrer">${esc(t('Enregistrer'))}</button>` : `<button class="btn primaire grand" data-ap="suivant">${esc(t('Suivant'))}</button>`;
      return `<div class="bv-page ${n === 3 ? 'large' : ''}"><div class="bv-haut"><span>${esc(b.id ? t('Modifier %s', b.nom) : t('Ajouter une API'))}</span><span>${esc(t('Étape %d sur %d', n, AP.SUR))}</span></div>
        ${BV.barre(n, AP.SUR)}<h1>${esc(titres[n - 1])}</h1>${AP.E[n](b)}<p class="bv-err" role="alert">${esc(b.erreur)}</p>
        <div class="bv-actions"><div>${n > 1 ? `<button class="btn grand" data-ap="retour">${esc(t('Retour'))}</button>` : ''}</div><div class="droite">${droite}</div></div></div>`;
    },
    E: {
      // sa description : son adresse, ou le fichier déposé (2 Mo au plus) ; illisible, le message du serveur
      1: b => `<div class="bv-pile">
          <label>${esc(t('Adresse de sa description (Swagger ou OpenAPI)'))}<input type="url" class="mono-champ" id="ap-swagger" value="${esc(b.swagger_url)}" ${b.erreur ? 'aria-invalid="true"' : ''} autocomplete="off" spellcheck="false">
            <span class="bv-aide">${esc(t('JSON ou YAML, OpenAPI 3 ou Swagger 2, en HTTPS.'))}</span></label>
          <div class="l4-ou">${esc(t('ou'))}</div>
          <div class="l4-fichier"><button type="button" class="btn" data-ap="fichier">${esc(t('Déposer le fichier'))}</button><input type="file" id="ap-fichier" accept=".json,.yaml,.yml,application/json,application/yaml" hidden>
            <span>${esc(b.fichier || t('2 Mo au plus'))}</span></div></div>`,
      // son nom (lu dans sa description), son adresse de base (un de ses serveurs), l'authentification, la clé
      2: b => {
        const serveurs = [...new Set([...(b.url ? [b.url] : []), ...(b.lu.serveurs || [])])];
        const adr = serveurs.length ? `<select class="mono-champ" id="ap-url">${serveurs.map(u => `<option ${u === b.url ? 'selected' : ''}>${esc(u)}</option>`).join('')}</select>`
          : `<input type="url" class="mono-champ" id="ap-url" value="${esc(b.url)}" autocomplete="off" spellcheck="false">`;
        const nomAuth = { entete: t("Nom de l'en-tête"), requete: t('Nom du paramètre') }[b.auth.type];
        return `<div class="bv-pile">
          <label><span>${esc(t('Nom'))} <span class="bv-aide">${esc(t('lu dans sa description'))}</span></span><input type="text" id="ap-nom" value="${esc(b.nom)}" maxlength="120" autocomplete="off"></label>
          <label>${esc(t('Adresse de base'))}${adr}<span class="bv-aide">${esc(t('HTTPS seulement ; une adresse privée est refusée.'))}</span></label>
          <div><span class="bv-lbl" id="ap-l-auth">${esc(t('Authentification'))}</span><div class="bv-seg quatre" role="group" aria-labelledby="ap-l-auth">${AP.AUTHS().map(([k, n]) => `<button type="button" data-ap-auth="${k}" aria-pressed="${k === b.auth.type}">${esc(n)}</button>`).join('')}</div></div>
          ${nomAuth ? `<label>${esc(nomAuth)}<input type="text" class="mono-champ" id="ap-auth-nom" value="${esc(b.auth.nom)}" maxlength="64" autocomplete="off" spellcheck="false"></label>` : ''}
          <label><span>${esc(t('Clé'))}${b.fin ? ` <span class="bv-aide">${esc(t("l'actuel finit par %s", b.fin))}</span>` : ''}</span><input type="password" id="ap-jeton" value="${esc(b.jeton)}"
            ${b.fin ? `placeholder="${esc(t('vide : on garde l\'actuel'))}"` : b.auth.type === 'basique' ? `placeholder="${esc(t('utilisateur:motdepasse'))}"` : ''} autocomplete="new-password">
            <span class="bv-aide" id="ap-fin">${esc(AP.aideCle(b.jeton))}</span></label></div>`;
      },
      // ce que Troop peut y faire : les lectures, puis les écritures (à confirmer à l'écran) ; 40 au plus
      3: b => {
        const ops = b.lu.operations, lect = ops.filter(o => o.methode === 'GET'), ecr = ops.filter(o => o.methode !== 'GET');
        const ligne = o => `<tr><td class="l4-case"><input type="checkbox" data-ap-op="${esc(o.id)}" ${b.permises.includes(o.id) ? 'checked' : ''} aria-label="${esc(o.resume || o.id)}"></td>
          <td><span class="mono">${esc(o.methode)} ${esc(o.chemin)}</span>${o.resume ? ` <span class="doux">· ${esc(o.resume)}</span>` : ''}</td></tr>`;
        return `<p class="aide">${esc(I18n.pluriel(ops.length, t('%d opération lue. Cochez celles que Troop peut faire.', ops.length), t('%d opérations lues. Cochez celles que Troop peut faire.', ops.length)))}
          ${b.lu.total > ops.length ? esc(t('Sa description en a %d : les 300 premières sont lues.', b.lu.total)) : ''}</p>
          <table class="l4-tab l4-serre"><tbody>${lect.length ? `<tr class="l4-titre"><td colspan="2">${esc(t('Lectures'))}</td></tr>${lect.map(ligne).join('')}` : ''}
          ${ecr.length ? `<tr class="l4-titre"><td colspan="2">${esc(t("Écritures, à confirmer à l'écran"))}</td></tr>${ecr.map(ligne).join('')}` : ''}</tbody></table>
          <p class="bv-doux bv-note">${esc(t("Une écriture ne part jamais seule : Troop la prépare, la personne qui l'a demandée la confirme à l'écran."))}</p>
          <p class="bv-doux bv-note" id="ap-compte">${esc(AP.compte())}</p>`;
      },
      // un essai : une lecture permise, ses paramètres ; la réponse (son début, sans la clé), rien n'est gardé
      4: b => {
        const note = `<p class="bv-doux bv-note">${esc(t("Seules les lectures s'essaient. Rien n'est gardé ; la clé n'apparaît nulle part."))}</p>`;
        const lect = b.lu.operations.filter(o => o.methode === 'GET' && b.permises.includes(o.id));
        if (!lect.length) return `<p class="aide">${esc(t('Aucune lecture permise : rien à essayer.'))}</p>${note}`;
        if (!lect.some(o => o.id === b.essaiOp)) { b.essaiOp = lect[0].id; b.essaiParams = {}; }
        const o = lect.find(x => x.id === b.essaiOp), e = b.essai && b.essai.op === o.id ? b.essai : null;
        const champ = p => `<label>${p.requis ? esc(p.nom) : `<span>${esc(p.nom)} <span class="bv-aide">${esc(t('facultatif'))}</span></span>`}<input type="text" class="mono-champ" data-ap-param="${esc(p.nom)}" value="${esc(b.essaiParams[p.nom] ?? '')}" autocomplete="off" spellcheck="false"></label>`;
        return `<div class="bv-pile">
          <label>${esc(t('Opération'))}<select class="mono-champ" id="ap-essai-op">${lect.map(x => `<option value="${esc(x.id)}" ${x.id === o.id ? 'selected' : ''}>${esc(x.methode + ' ' + x.chemin + (x.resume ? ' · ' + x.resume : ''))}</option>`).join('')}</select></label>
          ${o.parametres.length ? `<div class="l4-deux egal">${o.parametres.map(champ).join('')}</div>` : ''}
          <div><button type="button" class="btn" data-ap="essayer">${esc(t('Essayer'))}</button></div></div>${e ? AP.resultat(e) : ''}${note}`;
      },
      // qui y a droit : le dirigeant toujours ; le consultant, le franchisé (leurs profils)
      5: b => `<ul class="l4-liste">
          <li><div><b>${esc(S.acces.noms_profils.pdg)}</b><small>${esc(t('Le dirigeant a toujours tout.'))}</small></div><div class="l4-droite"><span class="bv-doux">${esc(t('toujours'))}</span></div></li>
          ${['consultant', 'franchise'].map(p => `<li><div><b>${esc(S.acces.noms_profils[p])}</b></div><div class="l4-droite"><button type="button" class="bv-bascule ${b.droits[p] ? 'on' : ''}" role="switch" aria-checked="${b.droits[p] ? 'true' : 'false'}" aria-label="${esc(S.acces.noms_profils[p])}" data-ap-droit="${p}"></button></div></li>`).join('')}</ul>
        <p class="bv-doux bv-note">${esc(t("Ce que l'API répond, tout le profil le voit : Troop ne le trie pas par magasin."))}</p>
        <p class="bv-doux bv-note">${esc(t('Pour une personne seulement : section Personnes.'))}</p>`,
      // le résumé : chaque ligne avec « Modifier » (son écran) ; « Enregistrer »
      6: b => {
        const ops = b.lu.operations.filter(o => b.permises.includes(o.id)), nl = ops.filter(o => o.methode === 'GET').length, ne = ops.length - nl;
        const m = n => `<dd class="m"><a href="#api/${n}" data-ap-aller="${n}">${esc(t('Modifier'))}</a></dd>`;
        const auth = (AP.AUTHS().find(x => x[0] === b.auth.type) || ['', b.auth.type])[1] + (b.auth.nom ? ' (' + b.auth.nom + ')' : '');
        const fin = b.jeton ? '••••' + b.jeton.slice(-4) : b.fin;
        const qui = [S.acces.noms_profils.pdg, ...['consultant', 'franchise'].filter(p => b.droits[p]).map(p => S.acces.noms_profils[p])];
        const e = b.essai;
        const essai = !e ? BV.doux(t('pas essayé')) : e.erreur ? `<span class="err-txt">${esc(e.erreur)}</span>`
          : `<span class="${e.ok ? 'bv-ok' : 'err-txt'}">${esc(e.ok ? t('réussi') : t('refusé : %s', e.message))}</span> ${BV.doux('(' + e.code + ', ' + ((b.lu.operations.find(o => o.id === e.op) || {}).methode || 'GET') + ' ' + ((b.lu.operations.find(o => o.id === e.op) || {}).chemin || '') + ')')}`;
        return `<dl class="bv-resume">
          <dt>${esc(t('Nom'))}</dt><dd>${esc(b.nom)}</dd>${m(2)}
          <dt>${esc(t('Description'))}</dt><dd>${b.fichier ? esc(t('le fichier %s', b.fichier)) : b.swagger_url ? `<span class="mono">${esc(b.swagger_url)}</span>` : BV.doux(t('le fichier déposé'))}</dd>${m(1)}
          <dt>${esc(t('Adresse de base'))}</dt><dd><span class="mono">${esc(b.url)}</span></dd>${m(2)}
          <dt>${esc(t('Authentification'))}</dt><dd>${esc(fin ? t('%s, clé %s', auth, fin) : auth)}</dd>${m(2)}
          <dt>${esc(t('Opérations'))}</dt><dd>${esc(((l, e) => e ? t('%s ; %s', l, e) : l)(I18n.pluriel(nl, t('%d lecture', nl), t('%d lectures', nl)), ne ? I18n.pluriel(ne, t("%d écriture, à confirmer à l'écran", ne), t("%d écritures, à confirmer à l'écran", ne)) : ''))}</dd>${m(3)}
          <dt>${esc(t('Essai'))}</dt><dd>${essai}</dd>${m(4)}
          <dt>${esc(t('Qui y a droit'))}</dt><dd>${esc(qui.join(', '))}</dd>${m(5)}</dl>`;
      },
    },
    resultat(e) {
      if (e.erreur) return `<p class="l4-essai err-txt">${esc(e.erreur)}</p>`;
      const nb = new Intl.NumberFormat(I18n.locale()).format(e.taille), s = new Intl.NumberFormat(I18n.locale(), { minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(e.duree);
      return `<p class="l4-essai"><span class="${e.ok ? 'ok-txt' : 'err-txt'}">${esc(e.ok ? t('Réponse %d en %s s', e.code, s) : t('refusé : %s', e.message))}</span> <span class="bv-doux">· ${esc(t('%s caractères', nb))}</span></p>
        ${e.texte ? `<pre class="l4-pre">${esc(e.texte)}${e.taille > e.texte.length ? '\n…' : ''}</pre>` : ''}`;
    },
    // ce que l'écran affiché a de saisi, dans le brouillon
    lire() {
      const b = AP.b, c = $('#corps'), v = id => { const x = $('#' + id); return x ? x.value.trim() : null; };
      if (!b) return;
      if (onglet === '1') { const u = v('ap-swagger'); if (u !== null && u !== '' && u !== b.swagger_url) Object.assign(b, { swagger_url: u, swagger_texte: '', fichier: '' }); else if (u === '' && !b.fichier) b.swagger_url = ''; }
      if (onglet === '2') { b.nom = v('ap-nom') ?? b.nom; b.url = v('ap-url') ?? b.url; b.auth.nom = v('ap-auth-nom') ?? ''; b.jeton = v('ap-jeton') ?? b.jeton; }
      if (onglet === '3') b.permises = [...c.querySelectorAll('[data-ap-op]:checked')].map(x => x.dataset.apOp);
      if (onglet === '4') { b.essaiOp = v('ap-essai-op') ?? b.essaiOp; c.querySelectorAll('[data-ap-param]').forEach(x => { b.essaiParams[x.dataset.apParam] = x.value.trim(); }); }
    },
    // « Suivant » : l'écran vérifié (le premier : la description lue par le serveur, rien n'est gardé), puis le suivant
    async suivant(x) {
      AP.lire();
      const b = AP.b, n = +onglet, faux = m => { b.erreur = m; rendre(); };
      b.erreur = '';
      if (n === 1) {
        if (!b.swagger_texte && !b.swagger_url) return faux(t("Donnez l'adresse de sa description, ou déposez le fichier."));
        x.disabled = true;
        try {
          const r = await api(b.swagger_texte ? { op: 'api_lire_swagger', texte: b.swagger_texte } : { op: 'api_lire_swagger', url: b.swagger_url });
          b.lu = { titre: r.titre || '', serveurs: r.serveurs || [], operations: r.operations || [], total: r.total || 0 };
        } catch (e) { if (e.message === 'connexion') return; b.lu = null; return faux(e.message.replace(/[.\s]+$/, '') + '. ' + t("Vérifiez l'adresse, ou déposez le fichier.")); }
        const ids = b.lu.operations.map(o => o.id);
        b.permises = b.permises.filter(p => ids.includes(p));
        if (!b.nom) b.nom = b.lu.titre;
        if (!b.url) b.url = b.lu.serveurs[0] || '';
      }
      if (n === 2) {
        if (!b.nom) return faux(t('Il faut un nom.'));
        if (!b.url) return faux(t("Il faut l'adresse de base."));
        if (['entete', 'requete'].includes(b.auth.type) && !b.auth.nom) return faux(t("Il faut le nom de l'en-tête ou du paramètre."));
        if (!b.jeton && !b.fin) return faux(t('Il faut la clé.'));
      }
      if (n === 3) {
        if (!b.permises.length) return faux(t('cochez au moins une opération'));
        if (b.permises.length > 40) return faux(t('%d opérations permises au plus', 40));
      }
      aller('api/' + (n + 1));
    },
    retour() { AP.lire(); AP.b.erreur = ''; aller('api/' + (+onglet - 1)); },
    deposer(f) {
      if (!f) return;
      const b = AP.b;
      if (f.size > 2 * 1024 * 1024) { b.erreur = t('Swagger illisible : %s', t('plus de 2 Mo')) + '. ' + t("Vérifiez l'adresse, ou déposez le fichier."); rendre(); return; }
      const r = new FileReader();
      r.onload = () => { Object.assign(b, { swagger_texte: String(r.result || ''), fichier: f.name, swagger_url: '', erreur: '' }); rendre(); };
      r.readAsText(f);
    },
    // « Essayer » : la saisie en cours (la clé saisie, ou celle de l'API modifiée), une lecture ; rien n'est gardé
    async essayer(x) {
      AP.lire();
      const b = AP.b;
      x.disabled = true;
      const brouillon = { url: b.url, auth: b.auth, jeton: b.jeton, swagger_url: b.swagger_texte ? '' : b.swagger_url, ...(b.swagger_texte ? { swagger_texte: b.swagger_texte } : {}) };
      try { b.essai = { op: b.essaiOp, ...(await api({ op: 'api_essayer', id: b.id, brouillon, operation: b.essaiOp, parametres: b.essaiParams })) }; }
      catch (e) { if (e.message === 'connexion') return; b.essai = { op: b.essaiOp, erreur: e.message }; }
      rendre();
    },
    async enregistrer(x) {
      const b = AP.b;
      x.disabled = true; b.erreur = '';
      const corps = { op: 'connexion_enregistrer', type: 'manuelle', id: b.id, nom: b.nom, url: b.url, config: { swagger_url: b.swagger_texte ? '' : b.swagger_url, auth: b.auth, permises: b.permises }, droits: b.droits };
      if (b.jeton) corps.jeton = b.jeton;
      if (b.swagger_texte) corps.swagger_texte = b.swagger_texte;
      try { const r = await api(corps); S.connexions = r.connexions; S.suggestions = r.suggestions; }
      catch (e) { if (e.message === 'connexion') return; b.erreur = e.message; rendre(); return; }
      AP.b = null; CX.onglet = 'liste'; toast(t('API enregistrée.')); aller('connexions'); CX.relire();
    },
    brancher() {
      const c = $('#corps'), gestes = { suivant: AP.suivant, retour: AP.retour, essayer: AP.essayer, enregistrer: AP.enregistrer, fichier: () => $('#ap-fichier').click() };
      c.querySelectorAll('[data-ap]').forEach(x => { x.onclick = () => gestes[x.dataset.ap](x); });
      c.querySelectorAll('[data-ap-auth]').forEach(x => { x.onclick = () => { AP.lire(); if (AP.b.auth.type !== x.dataset.apAuth) AP.b.auth = { type: x.dataset.apAuth, nom: '' }; rendre(); const y = $(`[data-ap-auth="${x.dataset.apAuth}"]`); if (y) y.focus(); }; });
      c.querySelectorAll('[data-ap-droit]').forEach(x => { x.onclick = () => { const p = x.dataset.apDroit; AP.b.droits[p] = !AP.b.droits[p]; rendre(); const y = $(`[data-ap-droit="${p}"]`); if (y) y.focus(); }; });
      c.querySelectorAll('[data-ap-op]').forEach(x => { x.onchange = () => { AP.lire(); const k = $('#ap-compte'); if (k) k.textContent = AP.compte(); }; });
      c.querySelectorAll('[data-ap-aller]').forEach(x => { x.onclick = e => { e.preventDefault(); AP.lire(); AP.b.erreur = ''; aller('api/' + x.dataset.apAller); }; });
      const op = $('#ap-essai-op'); if (op) op.onchange = () => { AP.lire(); AP.b.essaiParams = {}; rendre(); };
      const j = $('#ap-jeton'); if (j) j.oninput = () => { const f = $('#ap-fin'); if (f) f.textContent = AP.aideCle(j.value.trim()); };
      const f = $('#ap-fichier'); if (f) f.onchange = () => AP.deposer(f.files[0]);
    },
  };

  // --- le thème du client (lot 3, Task 6 : ../api/theme.php, src/theme.php ; maquette bo-theme validée le 04/12/2026) :
  // ses couleurs, ses polices déposées, son logo, le nom et l'icône de son appli. Un brouillon, un aperçu en direct, un
  // seul « Enregistrer » ; enregistré, la feuille de la page et l'en-tête suivent. Les fichiers déposés sont vérifiés
  // par le serveur (police, PNG, SVG sans script) ; ceux que le thème enregistré ne nomme plus y sont retirés.
  const TH = {
    lu: null, defaut: null, client: '', brouillon: null, chargees: new Set(),
    copie: o => JSON.parse(JSON.stringify(o)),
    url: f => '../api/fichier.php?f=theme/' + encodeURIComponent(f),
    couleurs: () => [['--accent', t('Principale'), t('boutons principaux')], ['--color-text', t('Encre'), t('textes et titres')],
      ['--color-text-muted', t('Encre douce'), t('textes secondaires')], ['--color-bg', t('Fond'), t('fond des pages')],
      ['--color-surface', t('Cartes'), t('cartes et feuilles')], ['--color-border', t('Filets'), t('traits et bordures')],
      ['--ok', t('Réussite'), t('ce qui va bien')], ['--alerte', t('Alerte'), t('ce qui ne va pas')]],
    val: k => k === 'fond_app' ? TH.brouillon.fond_app : TH.brouillon.couleurs[k],
    poser: (k, v) => { if (k === 'fond_app') TH.brouillon.fond_app = v; else TH.brouillon.couleurs[k] = v; },
    modifie: () => JSON.stringify(TH.brouillon) !== JSON.stringify(TH.lu),
    // le texte sur la couleur principale : l'encre ou le blanc, celui qui se lit le mieux (comme src/theme.php)
    lum: c => [1, 3, 5].map(i => parseInt(c.slice(i, i + 2), 16) / 255).map(v => v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)
      .reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0),
    contraste: (a, b) => { const x = TH.lum(a), y = TH.lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); },
    vars(b) {
      const c = b.couleurs, sur = TH.contraste(c['--accent'], c['--color-text']) >= TH.contraste(c['--accent'], '#FFFFFF') ? c['--color-text'] : '#FFFFFF';
      const pile = f => (f ? `'${f}',` : '') + 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif';
      return Object.entries(c).map(([k, v]) => `${k}:${v}`).concat([`--sur-accent:${sur}`, `--font-display:${pile(b.police_titres)}`, `--font-ui:${pile(b.police_texte)}`]).join(';');
    },
    // les polices déposées, pour l'aperçu (celles du thème enregistré sont aussi dans la feuille de la page)
    polices(b) {
      b.polices.forEach(p => {
        const k = p.famille + '|' + p.fichier; if (TH.chargees.has(k) || !window.FontFace) return;
        TH.chargees.add(k);
        try { const f = new FontFace(p.famille, `url("${TH.url(p.fichier)}")`, { weight: p.graisse }); document.fonts.add(f); f.load().catch(() => {}); } catch (e) { /* l'aperçu garde la police du système */ }
      });
    },
    page() {
      const b = TH.brouillon;
      if (!b) return `<div class="alerte">${esc(t('Le thème ne se lit pas pour le moment.'))}</div>`;
      const familles = [...new Set(b.polices.map(p => p.famille))];
      const nuance = (k, nom) => `<input type="color" class="th-nuance" data-nuance="${k}" value="${esc(TH.val(k).toLowerCase())}" aria-label="${esc(nom)}">`;
      const ligne = (k, nom, aide) => `<div class="th-couleur">${nuance(k, nom)}<span>${esc(nom)} <span class="doux">${esc(aide)}</span></span>`
        + `<input type="text" class="th-hex" data-hex="${k}" value="${esc(TH.val(k))}" maxlength="7" spellcheck="false" autocomplete="off" aria-label="${esc(nom)}"></div>`;
      const choix = (k, nom) => `<label class="champ">${esc(nom)}<select data-role="${k}"><option value="">${esc(t('Police du système'))}</option>`
        + familles.map(f => `<option value="${esc(f)}" ${f === b[k] ? 'selected' : ''}>${esc(f)}</option>`).join('') + '</select></label>';
      const deposer = (genre, accept, nom) => `<label class="btn th-deposer">${esc(nom)}<input type="file" data-deposer="${genre}" accept="${accept}" hidden></label>`;
      const retirer = k => `<button class="retirer" data-retirer="${k}" aria-label="${esc(t('Retirer'))}">✕</button>`;
      const robot = window.TrooperRobot ? TrooperRobot.svg('content') : '<img src="../troop-192.png" alt="">';
      return `<div class="th"><div class="th-tete"><h1>${esc(t('Thème'))}</h1><button class="lien" id="th-defaut">${esc(t('Revenir au thème Trooper'))}</button></div>
        <p class="doux">${esc(t("L'appli et le back office de %s.", TH.client))}</p>
        <div class="th-colonnes"><div>
          <div class="carte"><h2>${esc(t('Couleurs'))}</h2>${TH.couleurs().map(([k, n, a]) => ligne(k, n, a)).join('')}
            <div class="th-couleur"><span></span><span>${esc(t('Graphiques'))} <span class="doux">${esc(t('séries 1 à 5'))}</span></span>
              <span class="th-series">${[1, 2, 3, 4, 5].map(i => nuance('--chart-' + i, t('Graphiques, série %d', i))).join('')}</span></div></div>
          <div class="carte"><h2>${esc(t('Polices'))}</h2>
            ${b.polices.length ? `<table class="grille th-polices"><thead><tr><th>${esc(t('Famille'))}</th><th>${esc(t('Fichier'))}</th><th>${esc(t('Graisse'))}</th><th></th></tr></thead><tbody>`
              + b.polices.map((p, i) => `<tr><td>${esc(p.famille)}</td><td class="mono">${esc(p.fichier)}</td><td>${esc(p.graisse)}</td><td class="c"><button class="retirer" data-police-x="${i}" aria-label="${esc(t('Retirer'))}">✕</button></td></tr>`).join('')
              + '</tbody></table>' : `<p class="doux">${esc(t('Aucune : celles du système.'))}</p>`}
            <div class="th-deux">${choix('police_titres', t('Titres'))}${choix('police_texte', t('Texte'))}</div>
            <div class="th-fichier">${deposer('police', '.otf,.ttf,.woff2', t('Déposer une police'))}<span class="doux">${esc(t('.otf, .ttf ou .woff2, 2 Mo au plus'))}</span></div></div>
          <div class="carte"><h2>${esc(t('Logo'))}</h2><div class="th-fichier"><span class="th-vignette">${b.logo ? `<img src="${TH.url(b.logo)}" alt="">` : robot}</span>
            <span class="doux th-plein">${esc(b.logo || t('Aucun : celui de Trooper.'))}</span>${b.logo ? retirer('logo') : ''}${deposer('logo', '.png,.svg', t('Déposer'))}<span class="doux">${esc(t('PNG ou SVG'))}</span></div></div>
          <div class="carte"><h2>${esc(t("L'appli"))}</h2>
            <div class="th-deux"><label class="champ">${esc(t('Nom'))}<input type="text" data-nom="nom_app" maxlength="40" value="${esc(b.nom_app)}"></label>
              <label class="champ"><span>${esc(t('Nom court'))} <span class="doux">${esc(t("sous l'icône"))}</span></span><input type="text" data-nom="nom_court" maxlength="20" value="${esc(b.nom_court)}" placeholder="${esc(b.nom_app)}"></label></div>
            <div class="th-fichier th-icone"><span class="th-vignette"><img src="${b.icone ? TH.url(b.icone) : '../troop-192.png'}" alt=""></span>
              <span class="th-plein"><b>${esc(t('Icône'))}</b><br><span class="doux">${esc(b.icone || t('PNG carré, 512 px'))}</span></span>${b.icone ? retirer('icone') : ''}${deposer('icone', '.png', t('Déposer'))}</div>
            ${ligne('fond_app', t("Fond de l'appli"), t('écran de démarrage'))}</div>
          <div class="th-pied"><span class="doux" id="th-etat">${TH.modifie() ? esc(t('Pas encore enregistré.')) : ''}</span>
            <button class="btn primaire grand" id="th-ok" ${TH.modifie() ? '' : 'disabled'}>${esc(t('Enregistrer'))}</button></div>
        </div><aside class="th-apercu"><div class="carte"><h2>${esc(t('Aperçu'))}</h2>${TH.apercu()}</div></aside></div></div>`;
    },
    apercu() {
      const b = TH.brouillon, nom = b.nom_app || 'Trooper', robot = window.TrooperRobot ? TrooperRobot.svg('content') : '';
      return `<div id="th-apercu" style="${esc(TH.vars(b))}"><div class="mini-appli">
          <div class="top"><span class="logo">${b.logo ? `<img src="${TH.url(b.logo)}" alt="">` : ''}<span>${esc(nom)}</span></span><span class="etat">${esc(S && S.moi ? S.moi.nom : '')}</span></div>
          <div class="tabs"><span class="on">Trooper</span><span>${esc(t('Questions'))}</span></div>
          <div class="mini-corps">${robot}<span class="btn primaire">${esc(t('Recevoir un code'))}</span></div></div>
        <div class="icone-ecran"><span class="ic"><img src="${b.icone ? TH.url(b.icone) : '../troop-192.png'}" alt=""></span><span>${esc(b.nom_court || nom)}</span></div></div>`;
    },
    rafraichir() {
      const a = $('#th-apercu'); if (a) a.outerHTML = TH.apercu();
      const m = TH.modifie(), e = $('#th-etat'), ok = $('#th-ok');
      if (e) e.textContent = m ? t('Pas encore enregistré.') : '';
      if (ok) ok.disabled = !m;
    },
    brancher() {
      const c = $('#corps'), b = TH.brouillon; if (!b) return;
      TH.polices(b);
      c.querySelectorAll('[data-nuance]').forEach(x => { x.oninput = () => {
        const v = x.value.toUpperCase(), h = c.querySelector(`[data-hex="${x.dataset.nuance}"]`);
        TH.poser(x.dataset.nuance, v); if (h) { h.value = v; h.classList.remove('faux'); } TH.rafraichir();
      }; });
      c.querySelectorAll('[data-hex]').forEach(x => {
        x.oninput = () => {
          const v = x.value.trim(), bon = /^#[0-9A-Fa-f]{6}$/.test(v);
          x.classList.toggle('faux', !bon); if (!bon) return;
          TH.poser(x.dataset.hex, v.toUpperCase()); c.querySelector(`[data-nuance="${x.dataset.hex}"]`).value = v.toLowerCase(); TH.rafraichir();
        };
        x.onblur = () => { x.value = TH.val(x.dataset.hex); x.classList.remove('faux'); };
      });
      c.querySelectorAll('[data-role]').forEach(x => { x.onchange = () => { b[x.dataset.role] = x.value; TH.rafraichir(); }; });
      c.querySelectorAll('[data-nom]').forEach(x => { x.oninput = () => { b[x.dataset.nom] = x.value.trim(); TH.rafraichir(); }; });
      c.querySelectorAll('[data-police-x]').forEach(x => { x.onclick = () => {
        b.polices.splice(+x.dataset.policeX, 1);
        const f = b.polices.map(p => p.famille); ['police_titres', 'police_texte'].forEach(k => { if (!f.includes(b[k])) b[k] = ''; });
        rendre();
      }; });
      c.querySelectorAll('[data-retirer]').forEach(x => { x.onclick = () => { b[x.dataset.retirer] = ''; rendre(); }; });
      c.querySelectorAll('[data-deposer]').forEach(x => { x.onchange = () => TH.deposer(x); });
      $('#th-defaut').onclick = () => { TH.brouillon = TH.copie(TH.defaut); rendre(); };
      $('#th-ok').onclick = () => TH.enregistrer();
    },
    async deposer(x) {
      const f = x.files && x.files[0], genre = x.dataset.deposer; x.value = '';
      if (!f) return;
      if (f.size > 2 * 1024 * 1024) { toast(t('fichier trop lourd : 2 Mo au plus')); return; }
      try {
        const donnees = await new Promise((ok, ko) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = () => ko(new Error(t('fichier illisible'))); r.readAsDataURL(f); });
        const j = await TH.api({ op: 'deposer', genre, nom: f.name, donnees });
        if (genre === 'police') TH.brouillon.polices.push({ famille: j.famille, fichier: j.fichier, graisse: j.graisse });
        else TH.brouillon[genre] = j.fichier;
        rendre();
      } catch (e) { if (e.message !== 'connexion') toast(e.message); }
    },
    async enregistrer() {
      const ok = $('#th-ok'); ok.disabled = true;
      try {
        const j = await TH.api({ op: 'enregistrer', theme: TH.brouillon });
        TH.lu = j.theme; TH.brouillon = TH.copie(j.theme);
        TH.feuille(); entete(); toast(t('Thème enregistré.')); rendre();
      } catch (e) { ok.disabled = false; if (e.message !== 'connexion') toast(e.message); }
    },
    // la feuille du thème de la page, relue (le thème enregistré) ; l'ancienne part quand la nouvelle est là
    feuille() {
      const ancienne = $('#feuille-theme'), neuve = ancienne.cloneNode();
      neuve.href = '../api/theme.php?relu=' + Date.now();
      neuve.onload = () => ancienne.parentNode && ancienne.parentNode.removeChild(ancienne);
      ancienne.after(neuve);
    },
    async charger() {
      try { const j = await TH.api(); TH.lu = j.theme; TH.defaut = j.defaut; TH.client = j.client || ''; TH.brouillon = TH.copie(j.theme); }
      catch (e) { /* l'en-tête garde le nom de Trooper ; la section le dit */ }
    },
    async api(corps) {
      const o = corps ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) } : { headers: { Accept: 'application/json' } };
      const r = await fetch('../api/theme.php' + (corps ? '' : '?json'), o);
      const j = await r.json().catch(() => ({}));
      if (r.status === 401) { connexion(); throw new Error('connexion'); }
      if (!r.ok) throw new Error(j.erreur || 'HTTP ' + r.status);
      return j;
    },
  };
  // L'en-tête et le titre de la page : le logo du thème (sinon une tuile à l'initiale du nom), le nom de l'appli.
  function entete() {
    const th = TH.lu || {}, nom = th.nom_app || 'Trooper';
    $('.marque').innerHTML = (th.logo ? `<img src="${TH.url(th.logo)}" alt="">` : `<span class="tuile-t" aria-hidden="true">${esc([...nom][0].toUpperCase())}</span>`)
      + `<b>${esc(nom)}</b><span>${esc(t('Back office'))}</span>`;
    document.title = t('%s · Back office', nom);
    document.querySelectorAll('link[rel="icon"]').forEach(l => { l.href = th.icone ? TH.url(th.icone) : '../troop-32.png'; });
  }

  // --- les morceaux d'un poste, partagés par sa page et les vues d'ensemble (Postes, Rapports)
  const JOURS = () => ['', t('lundi'), t('mardi'), t('mercredi'), t('jeudi'), t('vendredi'), t('samedi'), t('dimanche')];
  const SOURCES = () => ({ pdg: t('toi'), troop: t('Troop (ta correction)'), revision: t('formation du poste') });
  const T = {
    ctrlLire: t => String(t || '').split('\n').map(l => l.trim()).filter(Boolean).map(l => { l = l.replace(/^[-•*]\s*/, ''); const i = l.lastIndexOf('→'); return i < 0 ? [l, ''] : [l.slice(0, i).trim(), l.slice(i + 1).trim()]; }),
    ctrlEcrire: rows => rows.filter(([q]) => q.trim()).map(([q, src]) => '- ' + q.trim() + (src.trim() ? ' → ' + src.trim() : '')).join('\n'),
    rapLire(t) {
      const o = { tete: [], lignes: [], graphique: [], notes: [] };
      String(t || '').split('\n').map(l => l.trim()).filter(Boolean).forEach(l => {
        const m = l.match(/^(?:\d+[.)]\s*|[-•*]\s+)(.*)$/);   // une section : numérotée, ou en puce (la version 0 neutre, lot 4)
        if (m) { const i = m[1].indexOf(' : '); o.lignes.push(i > 0 && i < 60 ? [m[1].slice(0, i), m[1].slice(i + 3)] : ['', m[1]]); }
        else if (/^(pas de )?graphique/i.test(l)) o.graphique.push(l);
        else (o.lignes.length ? o.notes : o.tete).push(l);
      });
      return o;
    },
    rapEcrire: (tete, rows, graph, notes) => [tete.trim(), ...rows.filter(([a, b]) => (a + b).trim()).map(([a, b], i) => `${i + 1}. ${a.trim() ? a.trim() + ' : ' : ''}${b.trim()}`), graph.trim(), notes.trim()].filter(Boolean).join('\n'),
    lire: z => [...z.querySelectorAll('tbody tr')].map(tr => [...tr.querySelectorAll('[data-c]')].map(e => e.value)),
    compLire: t => String(t || '').split('\n').map(l => l.trim()).filter(Boolean).map(l => { const p = l.replace(/^[-•*]\s*/, '').split('→').map(x => x.trim()); return [p[0] || '', p[1] || '', p.slice(2).join(' → ')]; }),
    compEcrire: rows => rows.map(r => r.map(x => String(x).replace(/→/g, '->').replace(/\s*\n\s*/g, ' ').trim())).filter(([a]) => a).map(([a, b, c]) => '- ' + a + (b || c ? ' → ' + b : '') + (c ? ' → ' + c : '')).join('\n'),
    ligneComp: (n, a, b, c) => `<tr><td class="n">${n}</td>${[[a, t('ex. Créer un post suivant le design system'), 46], [b, t('ex. design_system_visuels, preparer_post_facebook'), 40], [c, t('ex. couleurs et gabarit du design system, photo réelle'), 46]].map(([v, ph, w]) => `<td><textarea data-c rows="${Math.max(2, Math.ceil(String(v).length / w))}" placeholder="${esc(ph)}">${esc(v)}</textarea></td>`).join('')}<td class="n"><button class="btn petit" data-ligne-moins title="${esc(t('Retirer'))}">✕</button></td></tr>`,
    ligneCtrl: (n, q, src) => `<tr><td class="n">${n}</td><td><textarea data-c rows="${Math.max(1, Math.ceil(String(q).length / 60))}" placeholder="${esc(t('La question, oui / non'))}">${esc(q)}</textarea></td><td><textarea data-c rows="${Math.max(1, Math.ceil(String(src).length / 30))}" placeholder="${esc(t('/route ou onglet'))}">${esc(src)}</textarea></td><td class="n"><button class="btn petit" data-ligne-moins title="${esc(t('Retirer'))}">✕</button></td></tr>`,
    ligneSection: (n, titre, c) => `<tr><td class="n">${n}</td><td><input type="text" data-c value="${esc(titre)}" placeholder="${esc(t('(sans titre)'))}"></td><td><textarea data-c rows="${Math.max(2, Math.ceil(String(c).length / 62))}">${esc(c)}</textarea></td><td class="n"><button class="btn petit" data-ligne-moins title="${esc(t('Retirer'))}">✕</button></td></tr>`,
  };
  // --- les QUESTIONS de chaque poste (29/11/2026, Sam : « l'humeur dépend du % de l'objectif : normal est H3 ; chaque demande
  // est pondérée pour avoir en dessous un chiffre qui détermine l'humeur du poste », « contrôles et rapport à fusionner dans
  // un tableau, avec un très bien construit wizard pour créer les questions et pondérer les réponses », « H1 de 90 à 95 : deux
  // variables, avec le ton qui va avec »). Trois sortes : un chiffre (comparé à un objectif), oui / non (un contrôle
  // automatique, avec ses alertes), dans son rapport (le poste répond). Mêmes calculs que src/jauges.php.
  const J = {
    nb: v => v === null || v === undefined || v === '' ? '–' : new Intl.NumberFormat(I18n.locale(), { maximumFractionDigits: 2 }).format(+v),
    pct: v => v === null || v === undefined ? '–' : t('%s %%', J.nb(v)),
    g: id => (S.jauges || {})[id] || { lignes: [], defaut: [], echelle: {}, ctrl: {}, mesure: null },
    hb: n => n ? `<span class="hb h${n}" title="${esc(S.humeurs.bilans[n])}">H${n}</span>` : '<span class="hb">–</span>',
    u: j => j && j.unite ? ' ' + j.unite : '',
    // un getter : les noms se traduisent à la lecture, une fois le dictionnaire chargé
    get SORTES() { return { chiffre: [t('Un chiffre'), t('une API comparée à un objectif')], ouinon: [t('Oui / non'), t('magasin par magasin, avec alerte')], rapport: [t('Dans son rapport'), t('le poste répond ✅ / ❌ / ❓')] }; },
    borne: x => x.de === null && x.a === null ? t('tout') : x.de === null ? '< ' + J.pct(x.a) : x.a === null ? '≥ ' + J.pct(x.de) : `${J.nb(x.de)} – ${J.pct(x.a)}`,
    humeurDe(e, s) {
      for (let n = 1; n <= 5; n++) { const x = e[n]; if (x && (x.de === null || s >= x.de) && (x.a === null || s < x.a)) return n; }
      let mieux = 3, d = Infinity;
      for (let n = 1; n <= 5; n++) ['de', 'a'].forEach(k => { const v = e[n] && e[n][k]; if (v !== null && v !== undefined && Math.abs(s - v) < d) { d = Math.abs(s - v); mieux = n; } });
      return mieux;
    },
    // en ligne droite entre les points (comme tr_jauge_pct) : le milieu = 100 %, le point haut = 115 %, le point bas = 85 %
    pctDe: (v, j) => { const h = +j.haut, b = +j.bas; if (h === b) return 100; const p = 100 + 30 * (v - (h + b) / 2) / (h - b); return Math.round(Math.max(0, Math.min(150, p)) * 10) / 10; },
    valeurDe: (p, j) => (+j.haut + +j.bas) / 2 + (p - 100) / 30 * (+j.haut - +j.bas),
    demande(c) {
      if (!c) return '';
      if (c.source === 'objectif') return `<b>${esc(t('Objectif du jour'))}</b><small>${esc(t("Projection de fin de journée ÷ objectif du jour du réseau (cockpit : réalisé + ce que les heures restantes rapportent d'habitude)"))}</small>`;
      const lit = esc(c.champ === '#' ? t('lit combien de lignes') : t('lit %s', c.champ || t('(la réponse)')));
      return `<code>GET ${esc(c.source === 'social' ? '/social' : '/api/cockpit')}${esc(c.chemin)}</code><small>${c.liste ? `${esc(t('liste « %s » par magasin (%s)', c.liste, c.groupe))}${c.filtre ? ', ' + esc(t('filtre %s', c.filtre)) : ''} · ${lit}` : lit}</small>`;
    },
    mesure: (id, cle) => ((J.g(id).mesure || {}).questions || []).find(x => x.cle === cle) || null,
    // toutes les questions du poste, dans un ordre : les chiffres, les oui / non, celles du rapport
    questions(p) {
      const g = J.g(p.id), out = [];
      g.lignes.forEach(j => out.push({ sorte: 'chiffre', cle: 'j:' + j.id, q: j.indicateur, item: j, poids: j.poids }));
      (S.controles || []).filter(c => c.poste === p.id).forEach(c => { const pd = g.ctrl[c.id] || { poids: 1, haut: 100, bas: 80 }; out.push({ sorte: 'ouinon', cle: 'c:' + c.id, q: c.question, item: c, pd, poids: c.actif ? pd.poids : 0 }); });
      T.ctrlLire(M.fo(p.id).fiche.controles).forEach(([q, src], i) => out.push({ sorte: 'rapport', cle: 'r:' + i, q, item: { q, src, i }, poids: null }));
      return out;
    },
    resume(id) {
      const g = J.g(id), m = g.mesure;
      if (!m) return `<span class="aide" style="margin:0">${esc(t('pas encore mesuré'))}</span>`;
      return m.humeur ? `${J.hb(m.humeur)} <b>${J.pct(m.score)}</b> ${esc(t("de l'objectif"))} · ${esc(S.humeurs.bilans[m.humeur])} <small class="aide" style="display:inline">(${quand(m.le)})</small>` : `<span class="etiq rouge">${esc(t('aucune réponse lisible'))}</span>`;
    },
    // le tableau : une ligne par question, le score pondéré en bas
    tableau(p) {
      const g = J.g(p.id), m = g.mesure, qs = J.questions(p), total = qs.reduce((a, x) => a + (x.poids || 0), 0);
      const ligne = (x, i) => {
        const me = J.mesure(p.id, x.cle); let dem = '', obj = '', rep = '', alerte = '<small>–</small>';
        const pasMesure = `<small class="aide">${esc(t('pas mesuré'))}</small>`, desMagasins = `<small>${esc(t('des magasins oui'))}</small>`;
        if (x.sorte === 'chiffre') { const j = x.item; dem = J.demande(j) + (j.op ? `<div class="op-b"><b>${esc(S.jauge_ops[j.op])}</b>${esc(t(', où B ='))}</div>${J.demande(j.b)}` : '');
          obj = `${J.nb(j.haut)}${esc(J.u(j))}</td><td class="c">${J.nb(j.bas)}${esc(J.u(j))}`; rep = !me ? pasMesure : me.erreur ? `<span class="etiq rouge" title="${esc(me.erreur)}">❓ ${esc(t('illisible'))}</span>` : `<b>${J.nb(me.valeur)}</b>${esc(J.u(j))}`; }
        else if (x.sorte === 'ouinon') { const c = x.item; dem = `<code>GET ${esc(c.source === 'social' ? '/social' : '/api/cockpit')}${esc(c.chemin)}</code><small>${esc(t('oui si %s %s %s', c.champ || t('(la réponse)'), c.operateur, c.valeur))}${c.liste ? ' · ' + esc(t('liste « %s »', c.liste)) : ''}</small>`;
          obj = `${J.pct(x.pd.haut)}${desMagasins}</td><td class="c">${J.pct(x.pd.bas)}${desMagasins}`; rep = !c.actif ? `<span class="etiq">${esc(t('inactif'))}</span>` : !me ? pasMesure : me.erreur && me.pct === null ? `<span class="etiq rouge" title="${esc(me.erreur)}">❓</span>` : `✅ ${me.oui} · ❌ ${me.non}${me.nsp ? ' · ❓ ' + me.nsp : ''}`;
          alerte = `<small>${esc(t('%s si non', S.ctrl.actions[c.si_non_action] || ''))}${c.si_oui_action !== 'rien' ? ', ' + esc(t('%s si oui', S.ctrl.actions[c.si_oui_action])) : ''} · ${esc(c.heure ? c.heure : t('avec le rapport'))}</small>`; }
        else { dem = `<small>${esc(x.item.src || '–')}</small>`; obj = `<small>${esc(t('✅ attendu'))}</small></td><td class="c"><small>–</small>`; rep = `<small class="aide">${esc(t('le poste répond dans son rapport'))}</small>`; }
        const pc = me && me.pct !== null && me.pct !== undefined ? `<b>${J.pct(me.pct)}</b> ${J.hb(J.humeurDe(g.echelle, me.pct))}` : '–';
        return `<tr><td class="n">${i + 1}</td><td><b>${esc(x.q)}</b></td><td><span class="sorte s-${x.sorte}">${esc(J.SORTES[x.sorte][0])}</span></td><td>${dem}</td><td class="c">${obj}</td>
          <td class="c">${x.poids === null ? '<small>–</small>' : `<b>${J.pct(total ? Math.round(x.poids / total * 1000) / 10 : 0)}</b><small>${esc(t('du score'))}</small>`}</td><td class="c">${rep}</td><td class="c">${pc}</td><td>${alerte}</td>
          <td class="actions">${x.sorte !== 'rapport' ? `<button class="btn petit" data-q-test="${esc(x.cle)}">${esc(t('Tester la réponse'))}</button>` : ''}<button class="btn petit" data-q-edit="${esc(x.cle)}">${esc(t('Modifier'))}</button></td></tr>`;
      };
      const differe = JSON.stringify(g.lignes.map(({ valeurs, ...x }) => x)) !== JSON.stringify(g.defaut);
      return `<div class="carte"><div class="ligne"><h2 style="margin:0">${esc(t('Ses questions : ses contrôles et son rapport'))}</h2><span class="esp"></span><span>${esc(t('Score :'))} ${J.resume(p.id)}</span></div>
        <p class="aide" style="margin:6px 0 10px">${esc(t("Chaque question, sa demande à la bibliothèque d'API, son point haut (H1) et son point bas (H5), et sa part du score (en %, le total fait 100 %). Le normal (H3, 100 %) est le milieu des points ; chaque réponse devient un % de l'objectif (point haut = 115 %, point bas = 85 %) ; la moyenne pondérée, en bas, donne l'humeur du poste par son échelle (onglet Ses 5 humeurs) : 100 % = le normal = H3. Les questions « dans son rapport », le poste y répond sans poids."))}</p>
        ${qs.length ? `<div class="defile"><table class="grille indic-tab q-tab"><thead><tr><th class="n">#</th><th>${esc(t('La question'))}</th><th>${esc(t('Sorte'))}</th><th>${esc(t("Demande à l'API"))}</th><th class="c">${esc(t('Point haut'))}<small>${esc(t('H1, très content'))}</small></th><th class="c">${esc(t('Point bas'))}<small>${esc(t('H5, pas content du tout'))}</small></th><th class="c">${esc(t('Part du score'))}</th><th class="c">${esc(t('Réponse'))}</th><th class="c">${esc(t("% de l'objectif"))}</th><th>${esc(t('Alerte'))}</th><th></th></tr></thead>
          <tbody>${qs.map(ligne).join('')}</tbody>
          <tfoot><tr><td></td><td colspan="5"><b>${esc(t('Score pondéré du poste'))}</b><small>${esc(t("Σ (part × % de l'objectif) ÷ Σ parts"))}</small></td><td class="c"><b>${total ? J.pct(100) : '–'}</b></td><td></td>
            <td class="c">${m && m.score !== null ? `<b class="score">${J.pct(m.score)}</b> ${J.hb(m.humeur)}` : '–'}</td><td colspan="2"><small>${m && m.ton ? esc(m.ton) : ''}</small></td></tr></tfoot></table></div>`
          : `<p class="vide">${esc(t("Aucune question : crée la première avec l'assistant."))}</p>`}
        <div class="ligne" style="margin-top:10px"><button class="btn fonce" data-q-new>${esc(t('+ Nouvelle question (assistant)'))}</button><span class="esp"></span>
          ${differe ? `<button class="btn petit" data-jauge-origine>${esc(t("Chiffres d'origine"))}</button>` : ''}<button class="btn petit" data-jauge-mesurer>${esc(t('Mesurer maintenant'))}</button></div></div>`;
    },
    // magasin par magasin : le % de l'objectif de chaque question en liste, et le score du magasin ; le plus bas en haut
    magasins(p) {
      const g = J.g(p.id), m = g.mesure; if (!m || !m.magasins || !m.magasins.length) return '';
      const qs = J.questions(p).filter(x => { const me = J.mesure(p.id, x.cle); return me && me.magasins && me.magasins.length && x.poids; });
      const cell = (x, nom) => { const g2 = (J.mesure(p.id, x.cle).magasins || []).find(y => y.magasin === nom); return g2 ? `<td class="c cell-h h${J.humeurDe(g.echelle, g2.pct)}">${J.pct(g2.pct)}<small>${x.sorte === 'ouinon' ? esc(g2.valeur ? t('✅ oui') : t('❌ non')) : J.nb(g2.valeur) + esc(J.u(x.item))}</small></td>` : '<td class="c">–</td>'; };
      return `<div class="carte"><h2>${esc(t('Magasin par magasin'))}</h2><p class="aide" style="margin:2px 0 8px">${esc(t("Chaque case : le % de l'objectif du magasin (et sa réponse) ; à droite, son score pondéré et son humeur. Le magasin le plus bas en haut."))}</p>
        <div class="defile"><table class="grille mag-tab"><thead><tr><th>${esc(t('Magasin'))}</th>${qs.map(x => `<th class="c">${esc(x.q)}<small>${esc(t('poids %s', x.poids))}</small></th>`).join('')}<th class="c">${esc(t('Score'))}</th><th class="c">${esc(t('Humeur'))}</th></tr></thead>
        <tbody>${m.magasins.map(s => `<tr><td><b>${esc(s.magasin)}</b></td>${qs.map(x => cell(x, s.magasin)).join('')}<td class="c"><b>${J.pct(s.score)}</b></td><td class="c">${J.hb(s.humeur)}</td></tr>`).join('')}</tbody>
        <tfoot><tr><td><b>${esc(t('Réseau'))}</b></td>${qs.map(x => `<td class="c">${J.pct(J.mesure(p.id, x.cle).pct)}</td>`).join('')}<td class="c"><b>${J.pct(m.score)}</b></td><td class="c">${J.hb(m.humeur)}</td></tr></tfoot></table></div></div>`;
    },
    tiroir(p, cle) { W.ouvrir(p, cle); },
    // la vue côte à côte (29/11/2026, Sam : « fais un mock-up », puis, la maquette B : « un à côté de l'autre ») :
    // 1. ses questions → 2. le scoring (et la jauge de son échelle) → 3. son humeur, son ton et ses magasins
    coteACote(p) {
      const g = J.g(p.id), m = g.mesure, e = g.echelle, qs = J.questions(p), h = m && m.humeur, sc = m ? m.score : null;
      const carte = x => { const me = J.mesure(p.id, x.cle), pc = me && me.pct !== null && me.pct !== undefined ? me.pct : null;
        let det = '';
        if (x.sorte === 'chiffre') det = t('réponse %s · points %s → %s · poids %s', me && me.valeur !== null ? J.nb(me.valeur) + J.u(x.item) : '–', J.nb(x.item.haut), J.nb(x.item.bas), x.poids);
        else if (x.sorte === 'ouinon') det = t('%s · points %s → %s · poids %s', me ? t('%d oui sur %d', me.oui, me.oui + me.non) : (x.item.actif ? t('pas mesuré') : t('inactif')), J.nb(x.pd.haut), J.pct(x.pd.bas), x.poids);
        else det = t('hors du score');
        return `<div class="q-carte ${x.sorte === 'rapport' ? 'pale' : ''}"><b>${esc(x.q)}</b><span class="pc">${x.sorte === 'rapport' ? `<small>${esc(t('rapport'))}</small>` : pc !== null ? `${J.pct(pc)} ${J.hb(J.humeurDe(e, pc))}` : '–'}</span>
          <small><span class="sorte s-${x.sorte}">${esc(J.SORTES[x.sorte][0])}</span> ${esc(det)}</small></div>`; };
      const ps = qs.map(x => ({ x, me: J.mesure(p.id, x.cle) })).filter(({ x, me }) => x.poids > 0 && me && me.pct !== null && me.pct !== undefined);
      const sp = ps.reduce((a, { x }) => a + x.poids, 0), sc2 = ps.reduce((a, { x, me }) => a + x.poids * me.pct, 0);
      // la jauge : l'échelle du poste, de 0 à 150 %
      const pos = v => Math.max(0, Math.min(100, v / 150 * 100));
      const zones = [5, 4, 3, 2, 1].map(n => { const de = e[n].de === null ? 0 : e[n].de, a = e[n].a === null ? 150 : e[n].a; return { n, l: pos(de), w: Math.max(0, pos(a) - pos(de)) }; });
      const reperes = [...new Set([0, ...[1, 2, 3, 4, 5].flatMap(n => [e[n].de, e[n].a]).filter(v => v !== null && v > 0 && v < 150), 150])].sort((a, b) => a - b);
      return `<div class="cote">
        <div class="b-col"><h2 class="b-h"><span class="num">1</span>${esc(t('Ses questions'))}<button class="btn petit" data-onglet="questions" style="margin-left:auto">${esc(t('Le tableau ›'))}</button></h2>
          ${qs.length ? qs.map(carte).join('') : `<p class="vide">${esc(t('Aucune question.'))}</p>`}<button class="btn petit fonce" data-q-new style="margin-top:4px">${esc(t('+ Nouvelle question (assistant)'))}</button></div>
        <div class="b-fleche">→</div>
        <div class="b-col"><h2 class="b-h"><span class="num">2</span>${esc(t('Le scoring'))}<button class="btn petit" data-jauge-mesurer style="margin-left:auto">${esc(t('Mesurer'))}</button></h2>
          ${ps.length ? `<table class="grille"><tbody>${ps.map(({ x, me }) => `<tr><td><small style="display:inline">${esc(x.q.length > 42 ? x.q.slice(0, 40) + '…' : x.q)}</small></td><td class="c" style="white-space:nowrap">${J.pct(me.pct)} × ${x.poids}</td><td class="c"><b>${J.nb(Math.round(x.poids * me.pct * 10) / 10)}</b></td></tr>`).join('')}</tbody></table>
            <div class="somme"><span>${esc(t('Σ %s ÷ Σ poids %s', J.nb(Math.round(sc2 * 10) / 10), sp))}</span><span class="score-g h${h || 3}">${J.pct(sc)}</span></div>` : `<p class="vide">${esc(m ? t('Aucune réponse lisible.') : t('Pas encore mesuré : « Mesurer ».'))}</p>`}
          <div class="jauge">${zones.map(z => `<div class="z${z.n}" style="left:${z.l}%;width:${z.w}%">${z.w > 9 ? 'H' + z.n : ''}</div>`).join('')}${sc !== null && sc !== undefined ? `<div class="curseur-j" style="left:${pos(sc)}%">${J.pct(sc)}</div>` : ''}</div>
          <div class="echelle-l">${reperes.map(v => `<span style="left:${pos(v)}%">${v === 0 || v === 150 ? J.pct(v) : J.nb(v)}</span>`).join('')}</div>
          <p class="aide" style="margin:8px 0 0">${esc(t('Le normal = 100 % = H3. Une réponse au point haut vaut 115 %, au point bas 85 %.'))}</p></div>
        <div class="b-fleche">→</div>
        <div class="b-col" style="text-align:center"><h2 class="b-h"><span class="num">3</span>${esc(t('Son humeur, son ton'))}<button class="btn petit" data-onglet="humeurs" style="margin-left:auto">${esc(t("L'échelle ›"))}</button></h2>
          <img src="${M.humeur(p, h || 3)}" alt="" class="portrait-g h${h || 3}">
          <div style="margin:10px 0">${h ? `${J.hb(h)} <b style="font-size:17px">${esc(S.humeurs.bilans[h])}</b>` : `<span class="aide" style="margin:0">${esc(t('pas encore de score'))}</span>`}</div>
          ${h ? `<div class="ton h${h}">${esc(e[h].ton)}</div>` : ''}
          ${m && m.magasins && m.magasins.length ? `<div class="mags">${m.magasins.map(x => `<div class="mag">${J.hb(x.humeur)}<b>${esc(x.magasin)}</b><span class="p">${J.pct(x.score)}</span></div>`).join('')}</div>` : ''}</div>
      </div>`;
    },
    // l'ordre des choses, en tête des trois onglets : 1. les questions → 2. le scoring → 3. l'humeur et le ton
    chaine(p, ici) {
      const g = J.g(p.id), m = g.mesure, qs = J.questions(p), n = so => qs.filter(x => x.sorte === so).length;
      const et = (k, titre, sous, o) => `<button class="maillon ${ici === k ? 'on' : ''}" data-onglet="${o}"><span>${k}</span><b>${esc(titre)}</b><small>${sous}</small></button>`;
      return `<div class="chaine">${et(1, t('Questions et contrôles'), esc(t('%d chiffre(s) · %d oui / non · %d dans le rapport', n('chiffre'), n('ouinon'), n('rapport'))), 'questions')}<span class="fleche">→</span>
        ${et(2, t('Scoring'), m && m.score !== null ? esc(t("%s de l'objectif", J.pct(m.score))) : esc(t('pas encore mesuré')), 'scoring')}<span class="fleche">→</span>
        ${et(3, t('Humeur et ton'), m && m.humeur ? `H${m.humeur} · ${esc(S.humeurs.bilans[m.humeur])}` : '–', 'humeurs')}</div>`;
    },
  };

  // --- « Tester la réponse » (29/11/2026, Sam : « rajouter un bouton : tester la réponse ») : la question du tableau est
  // posée tout de suite à l'API, rien n'est enregistré ; la réponse s'affiche sous sa ligne (% de l'objectif, humeur, magasins)
  async function testerQuestion(p, cle, b) {
    const [sorte, id] = cle.split(':'), g = J.g(p.id), e = g.echelle, tr = b.closest('tr');
    document.querySelectorAll('.q-essai').forEach(x => x.remove());
    b.disabled = true; const avant = b.textContent; b.textContent = t('Test…');
    let html = '';
    const objectif = (pc) => `<b>${J.pct(pc)}</b> ${esc(t("de l'objectif"))} → ${J.hb(J.humeurDe(e, pc))} ${esc(S.humeurs.bilans[J.humeurDe(e, pc)])}`;
    try {
      if (sorte === 'j') {
        const j = g.lignes.find(x => x.id === id), r = await api({ op: 'jauge_essai', poste: p.id, jauge: { ...j, valeurs: undefined } }); S = r;
        const m = r.jauge_essai.mesure, u = J.u(j);
        html = m.erreur && m.valeur === null ? `<span class="etiq rouge">❓ ${esc(m.erreur)}</span>`
          : `${esc(t('Réponse :'))} <b>${J.nb(m.valeur)}${esc(u)}</b> → ${objectif(m.pct)}`
            + (m.magasins.length ? `<table class="grille"><thead><tr><th>${esc(t('Magasin'))}</th><th class="c">${esc(t('Réponse'))}</th><th class="c">${esc(t("% de l'objectif"))}</th><th class="c">${esc(t('Humeur'))}</th></tr></thead><tbody>${m.magasins.map(x => `<tr><td>${esc(x.magasin)}</td><td class="c">${J.nb(x.valeur)}${esc(u)}</td><td class="c">${J.pct(x.pct)}</td><td class="c">${J.hb(J.humeurDe(e, x.pct))}</td></tr>`).join('')}</tbody></table>` : '');
      } else {
        const pd = g.ctrl[+id] || { haut: 100, bas: 80 }, r = await api({ op: 'controle_tester', id: +id }); S = r;
        const l = (r.controle_test || {}).lignes || [], rep = l.filter(x => x.oui === true || x.oui === false), part = rep.length ? Math.round(rep.filter(x => x.oui).length / rep.length * 1000) / 10 : null;
        const pc = part === null ? null : J.pctDe(part, pd);
        html = (part === null ? `<span class="etiq rouge">❓ ${esc(t('aucune réponse lisible'))}</span>` : `${esc(t('Réponse :'))} <b>${esc(t('%d oui sur %d', rep.filter(x => x.oui).length, rep.length))}</b> (${J.pct(part)}) → ${objectif(pc)}`)
          + (l.length ? `<table class="grille"><thead><tr><th>${esc(t('Magasin'))}</th><th class="c">${esc(t('Chiffre lu'))}</th><th class="c">${esc(t('Oui ?'))}</th><th class="c">${esc(t("% de l'objectif"))}</th></tr></thead><tbody>${l.map(x => `<tr><td>${esc(x.magasin)}</td><td class="c">${esc(x.erreur || (x.valeur === null ? '–' : String(x.valeur)))}</td>
              <td class="c">${x.oui === null ? '❓' : esc(x.oui ? t('✅ oui') : t('❌ non'))}</td><td class="c">${x.oui === null ? '–' : J.pct(J.pctDe(x.oui ? 100 : 0, pd))}</td></tr>`).join('')}</tbody></table>` : '');
      }
    } catch (err) { if (err.message !== 'connexion') html = `<span class="etiq rouge">${esc(err.message)}</span>`; }
    b.disabled = false; b.textContent = avant;
    tr.insertAdjacentHTML('afterend', `<tr class="q-essai"><td></td><td colspan="11"><div class="ligne"><b>${esc(t('Testé maintenant'))}</b><small class="aide" style="display:inline;margin:0">${esc(t("rien n'est enregistré, aucune alerte ne part"))}</small><span class="esp"></span><button class="btn petit" data-q-essai-fermer>${esc(t('Fermer'))}</button></div>${html}</td></tr>`);
  }

  // --- l'assistant d'une question : ses étapes suivent sa sorte ; l'essai (op jauge_essai) n'enregistre rien
  const W = {
    VARS: ['{hier}', '{aujourdhui}', '{mois}', '{mois_hier}'],
    get NOMS() { return { question: t('La question'), biblio: t('La demande (bibliothèque)'), test: t('Variables et test'), b: t('Seconde API'), regle: t('La règle du oui'), objectif: t('Points haut et bas, part du score'), alertes: t('Les alertes'), ou: t('Où le vérifier'), recap: t('Récapitulatif') }; },
    vide: () => ({ source: 'cockpit', chemin: '', liste: '', groupe: '', filtre: '', champ: '', agregat: 'somme' }),
    etapes: () => W.s === 'chiffre' ? ['question', 'biblio', 'test', 'b', 'objectif', 'recap'] : W.s === 'ouinon' ? ['question', 'biblio', 'test', 'regle', 'objectif', 'alertes', 'recap'] : ['question', 'ou', 'recap'],
    ouvrir(p, cle) {
      W.p = p; W.cle = cle || ''; W.essai = null; W.k = 0; W.filtre = ''; W.dom = '';
      const [sorte, id] = (cle || ':').split(':');
      const base = { indicateur: '', type: 'nombre', haut: '', bas: '', poids: 1, unite: '', op: '', b: null, ...W.vide(), operateur: '=', valeur: '0', heure: '', actif: true,
        si_oui_action: 'rien', si_oui_dest: 'pdg', si_oui_numero: '', si_oui_message: '', si_non_action: 'notification', si_non_dest: 'pdg', si_non_numero: '', si_non_message: t('{question} Non pour {magasin} ({valeur}).'), src: '' };
      if (sorte === 'j') { const j = J.g(p.id).lignes.find(x => x.id === id); W.s = 'chiffre'; W.j = { ...base, ...JSON.parse(JSON.stringify(j)), valeurs: undefined }; W.k = 2; }
      else if (sorte === 'c') { const c = S.controles.find(x => x.id === +id), pd = J.g(p.id).ctrl[c.id] || { poids: 1, haut: 100, bas: 80 }; W.s = 'ouinon';
        W.j = { ...base, indicateur: c.question, source: c.source, chemin: c.chemin, liste: c.liste || '', groupe: c.groupe || '', filtre: c.filtre || '', champ: c.champ, operateur: c.operateur, valeur: c.valeur, heure: c.heure, actif: !!c.actif,
          si_oui_action: c.si_oui_action, si_oui_dest: c.si_oui_dest, si_oui_numero: c.si_oui_numero || '', si_oui_message: c.si_oui_message || '', si_non_action: c.si_non_action, si_non_dest: c.si_non_dest, si_non_numero: c.si_non_numero || '', si_non_message: c.si_non_message || '',
          poids: pd.poids, haut: pd.haut, bas: pd.bas }; W.k = 2; }
      else if (sorte === 'r') { const l = T.ctrlLire(M.fo(p.id).fiche.controles)[+id] || ['', '']; W.s = 'rapport'; W.j = { ...base, indicateur: l[0], src: l[1], index: +id }; W.k = 1; }
      else { W.s = 'chiffre'; W.j = base; }
      if (!W.j.b) W.j.b = W.vide();
      W.j.part = W.partDe();
      const ancien = document.querySelector('.tiroir'); if (ancien) ancien.remove();
      W.d = document.createElement('div'); W.d.className = 'tiroir assistant'; document.body.appendChild(W.d);
      W.d.addEventListener('click', W.clic); W.d.addEventListener('input', W.saisie); W.d.addEventListener('change', W.saisie);
      W.dessiner();
    },
    // sa part du score, en % : celle qu'elle a (modifiée), sinon une part égale à celle des autres (nouvelle)
    partDe() {
      const qs = J.questions(W.p).filter(x => x.poids), tot = qs.reduce((a, x) => a + x.poids, 0), moi = qs.find(x => x.cle === W.cle);
      if (W.cle) return moi && tot ? Math.round(moi.poids / tot * 100) : 0;
      return Math.round(100 / (qs.length + 1));
    },
    lire() { W.d.querySelectorAll('[data-w]').forEach(e => { const [a, b] = e.dataset.w.split('.'), v = e.type === 'checkbox' ? e.checked : e.value; if (b) W.j.b[b] = v; else W.j[a] = v; }); },
    saisie(e) {
      // la recherche : à la frappe seulement (un « change » en quittant le champ redessinerait la liste sous le clic)
      if (e.target.dataset.filtre !== undefined) { if (e.type !== 'input') return; W.filtre = e.target.value; const z = W.d.querySelector('.biblio-liste'); if (z) z.innerHTML = W.biblioListe(e.target.dataset.filtre === 'b'); return; }
      if (e.target.dataset.dom !== undefined) { if (e.type !== 'change') return; W.dom = e.target.value; const z = W.d.querySelector('.biblio-liste'); if (z) z.innerHTML = W.biblioListe(e.target.dataset.dom === 'b'); return; }
      // la jauge de la part : elle règle le champ chiffré, qui seul est lu
      if (e.target.dataset.sync) { const n = W.d.querySelector(`[data-w="${e.target.dataset.sync}"]`); if (n) n.value = e.target.value; }
      else if (e.target.dataset.w === 'part') { const r = W.d.querySelector('[data-sync="part"]'); if (r) r.value = e.target.value; }
      if (!e.target.dataset.w && !e.target.dataset.sync) return;
      W.lire(); if (W.etapes()[W.k] === 'objectif') W.apercu();
      if (e.type === 'change' && /(^|\.)source$|^op$/.test(e.target.dataset.w)) W.dessiner();
    },
    // la bibliothèque : les recommandées (avec leur liste et leur chiffre), puis toutes les lectures du cockpit et du Social
    biblio(pre) {
      const c = pre ? W.j.b : W.j, doms = [...new Set(Object.keys(S.api_bibliotheque.cockpit).map(x => x.split('/')[1]))].sort();
      return `<div class="ligne" style="margin-bottom:8px"><span>${esc(t('Choisie :'))} ${c.source === 'objectif' ? `<b>${esc(t("l'objectif du jour"))}</b>` : c.chemin ? `<code>${esc(c.source === 'social' ? '/social' : '/api/cockpit')}${esc(c.chemin)}</code>` : `<span class="aide" style="margin:0">${esc(t('aucune'))}</span>`}</span><span class="esp"></span>
          <input type="search" data-filtre="${pre ? 'b' : 'a'}" value="${esc(W.filtre)}" placeholder="${esc(t('Chercher : réclamations, ventes, tâches…'))}" style="width:320px">
          <select data-dom="${pre ? 'b' : 'a'}" style="width:auto"><option value="">${esc(t('tous les domaines'))}</option><option value="social" ${W.dom === 'social' ? 'selected' : ''}>Social</option>${doms.map(d => `<option value="${esc(d)}" ${W.dom === d ? 'selected' : ''}>${esc(d)}</option>`).join('')}</select></div>
        <div class="biblio-liste">${W.biblioListe(pre)}</div>`;
    },
    biblioListe(pre) {
      const c = pre ? W.j.b : W.j, f = W.filtre.toLowerCase(), ok = x => (!f || (x.chemin + ' ' + (x.nom || '') + ' ' + x.aide).toLowerCase().includes(f)) && (!W.dom || x.dom === W.dom);
      const reco = S.jauge_bibliotheque.map(x => ({ ...x, dom: x.source === 'social' ? 'social' : (x.chemin.split('/')[1] || '') })).filter(x => (pre ? x.source !== 'objectif' || true : true) && ok(x));
      const tout = [...Object.entries(S.api_bibliotheque.cockpit).map(([ch, aide]) => ({ source: 'cockpit', chemin: ch, aide, dom: ch.split('/')[1] })),
        ...Object.entries(S.api_bibliotheque.social).map(([ch, aide]) => ({ source: 'social', chemin: ch, aide, dom: 'social' }))].filter(ok);
      const choisie = x => x.source === c.source && (x.source === 'objectif' || String(c.chemin).split('?')[0] === x.chemin.split('?')[0]);
      return `${reco.length ? `<h3 class="bib-h">${esc(t('Recommandées (liste et chiffre déjà réglés)'))}</h3><table class="grille biblio"><tbody>${reco.map(x => `<tr class="${choisie(x) ? 'on' : ''}" data-bib="${esc(x.id)}" data-pre="${pre ? 1 : ''}">
          <td style="width:30px" class="c">${choisie(x) ? '●' : '○'}</td><td style="width:110px"><small style="display:inline">${esc(x.groupe_bib)}</small></td><td><b>${esc(x.nom)}</b><small>${esc(x.aide)}</small></td><td>${x.source === 'objectif' ? '–' : `<code>${esc(x.chemin)}</code>`}</td></tr>`).join('')}</tbody></table>` : ''}
        <h3 class="bib-h">${esc(t('Toute la bibliothèque : %d lecture(s)', tout.length))}${tout.length > 120 ? ' · ' + esc(t('les 120 premières, cherche pour affiner')) : ''}</h3>
        <table class="grille biblio"><tbody>${tout.slice(0, 120).map(x => `<tr class="${choisie(x) ? 'on' : ''}" data-pick="${x.source}|${esc(x.chemin)}" data-pre="${pre ? 1 : ''}"><td style="width:30px" class="c">${choisie(x) ? '●' : '○'}</td>
          <td style="width:110px"><small style="display:inline">${esc(x.dom)}</small></td><td><code>${esc(x.source === 'social' ? '/social' : '')}${esc(x.chemin)}</code></td><td><small style="display:inline">${esc(x.aide)}</small></td></tr>`).join('') || `<tr><td class="vide">${esc(t('Rien ne correspond.'))}</td></tr>`}</tbody></table>`;
    },
    champs(pre) {
      const c = pre ? W.j.b : W.j, w = k => (pre ? 'b.' : '') + k;
      const inp = (k, ph) => `<input type="text" data-w="${w(k)}" value="${esc(c[k] ?? '')}" placeholder="${esc(ph)}">`;
      if (c.source === 'objectif') return `<p class="aide">${esc(t("L'objectif du jour : rien à régler (CA réalisé ÷ objectif du jour du réseau, en %)."))}</p>`;
      return `<table class="grille edit-tab reglages"><tbody>
        <tr><th>${esc(t('La demande (GET)'))}</th><td>${inp('chemin', t('choisie dans la bibliothèque'))}<div class="puces">${W.VARS.map(v => `<button class="puce" data-var="${v}" data-pour="${w('chemin')}">${v}</button>`).join('')}<small class="aide" style="display:inline">${esc(t('les variables, remplacées à chaque lecture ; ajoute les paramètres après « ? » (ex. ?mois=3, ?date={hier})'))}</small></div></td></tr>
        <tr><th>${esc(t('Liste des magasins'))}</th><td>${inp('liste', t('ex. lignes, magasins (vide : un seul chiffre pour le réseau)'))}</td></tr>
        <tr><th>${esc(t('Champ du magasin'))}</th><td>${inp('groupe', t('ex. magasin, shop, nom'))}</td></tr>
        <tr><th>${esc(t('Filtre'))}</th><td>${inp('filtre', t('ex. ouverte=1&age>7'))}<div class="puces"><button class="puce" data-var="date={hier}" data-pour="${w('filtre')}">date={hier}</button><small class="aide" style="display:inline">${esc(t('champ=valeur, et aussi != > >= < <=, reliés par &'))}</small></div></td></tr>
        <tr><th>${esc(t('Le chiffre lu'))}</th><td>${inp('champ', t('# (combien de lignes), #etat=a_noter, ou un champ (a.b)'))}</td></tr>
        ${W.s === 'chiffre' ? `<tr><th>${esc(t('Le réseau'))}</th><td><select data-w="${w('agregat')}">${Object.entries(S.jauge_agregats).map(([k, n]) => `<option value="${k}" ${k === c.agregat ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select></td></tr>` : ''}</tbody></table>`;
    },
    // l'essai : la valeur, la forme de la réponse (on clique pour choisir), magasin par magasin
    resultat(cote) {
      const e = W.essai; if (!e || !e[cote]) return `<p class="aide">${esc(t('Pas encore testé.'))}</p>`;
      const x = e[cote], m = e.mesure, pre = cote === 'b' ? 'b.' : '';
      const listes = x.structure.filter(s => s.genre === 'liste'), nombres = x.structure.filter(s => s.genre === 'nombre');
      return `<div class="essai"><div class="ligne"><b>${esc(cote === 'b' ? t('Réponse B') : t('Réponse'))}</b>${x.code ? `<span class="etiq ${x.code === 200 ? 'vert' : 'rouge'}">HTTP ${x.code}</span>` : ''}${x.erreur ? `<span class="etiq rouge">${esc(x.erreur)}</span>` : ''}
          ${x.valeur !== null ? `<span>${esc(t('chiffre lu :'))} <b>${J.nb(x.valeur)}</b>${x.magasins ? ` (${esc(I18n.pluriel(x.magasins, t('%d magasin', x.magasins), t('%d magasins', x.magasins)))})` : ''}</span>` : ''}</div>
        ${listes.length ? `<table class="grille"><thead><tr><th>${esc(t('Liste'))}</th><th class="c">${esc(t('Lignes'))}</th><th>${avec(t('Ses champs (exemple). Clique : %s, %s ou %s (combien valent ça)', ici(0), ici(1), ici(2)), `<i>${esc(t('magasin'))}</i>`, `<i>${esc(t('chiffre'))}</i>`, '<i>#=</i>')}</th></tr></thead><tbody>
          ${listes.map(l => `<tr><td><button class="puce fort" data-met="${pre}liste" data-val="${esc(l.chemin)}">${esc(l.chemin || t('(la réponse)'))}</button></td><td class="c">${l.n}</td>
            <td>${Object.entries(l.cles).map(([k, v]) => `<span class="cle"><code>${esc(k)}</code> <small style="display:inline">${esc(v)}</small><button class="puce" data-met="${pre}groupe" data-val="${esc(k)}" data-liste="${esc(l.chemin)}">${esc(t('magasin'))}</button><button class="puce" data-met="${pre}champ" data-val="${esc(k)}" data-liste="${esc(l.chemin)}">${esc(t('chiffre'))}</button><button class="puce" data-met="${pre}champ" data-val="#${esc(k)}=${esc(v)}" data-liste="${esc(l.chemin)}">#=</button></span>`).join('')}</td></tr>`).join('')}</tbody></table>` : ''}
        ${nombres.length ? `<details ${listes.length ? '' : 'open'}><summary class="aide">${esc(t('Les nombres de la réponse (%d) : clique pour le lire', nombres.length))}</summary><div class="puces">${nombres.map(n => `<button class="puce" data-met="${pre}champ" data-val="${esc(n.chemin)}" data-liste="">${esc(n.chemin)} = ${esc(n.exemple)}</button>`).join('')}</div></details>` : ''}
        <div class="ligne" style="margin-top:8px"><b>${esc(t('Résultat'))}${W.j.op && W.s === 'chiffre' ? ' (' + esc(S.jauge_ops[W.j.op]) + ')' : ''}</b> ${esc(t('réseau :'))} <b>${J.nb(m.valeur)}</b>${m.erreur ? ` <span class="etiq rouge">${esc(m.erreur)}</span>` : ''}</div>
        ${m.magasins.length ? `<div class="defile" style="max-height:220px"><table class="grille"><thead><tr><th>${esc(t('Magasin'))}</th><th class="c">${esc(t('Chiffre'))}</th>${W.s === 'ouinon' ? `<th class="c">${esc(t('Oui ?'))}</th>` : ''}</tr></thead><tbody>${m.magasins.map(g => `<tr><td>${esc(g.magasin)}</td><td class="c">${J.nb(g.valeur)}</td>${W.s === 'ouinon' ? `<td class="c">${g.oui === true ? '✅ ' + esc(t('oui')) : g.oui === false ? '❌ ' + esc(t('non')) : '❓'}</td>` : ''}</tr>`).join('')}</tbody></table></div>` : ''}</div>`;
    },
    // l'aperçu de l'objectif : la réponse testée en % de l'objectif, son humeur, et les valeurs qui donnent chaque humeur
    apercu() {
      const v = W.j, e = J.g(W.p.id).echelle, m = W.essai && W.essai.mesure, zone = W.d.querySelector('.apercu'); if (!zone) return;
      const qs = J.questions(W.p).filter(x => x.poids && x.cle !== W.cle), autres = qs.reduce((a, x) => a + x.poids, 0), part = Math.max(0, Math.min(100, +v.part || 0));
      let corps = '';
      const okP = v.haut !== '' && v.bas !== '' && !isNaN(+v.haut) && !isNaN(+v.bas) && +v.haut !== +v.bas, u = W.s === 'chiffre' ? (v.unite ? ' ' + v.unite : '') : ' ' + t('% oui');
      const val = n => { const x = e[n], a = x.de === null ? null : J.valeurDe(x.de, v), b = x.a === null ? null : J.valeurDe(x.a, v), [lo, hi] = +v.haut > +v.bas ? [a, b] : [b, a];
        return lo === null && hi === null ? t('tout') : lo === null ? `< ${J.nb(Math.round(hi * 100) / 100)}${u}` : hi === null ? `≥ ${J.nb(Math.round(lo * 100) / 100)}${u}` : `${J.nb(Math.round(lo * 100) / 100)} – ${J.nb(Math.round(hi * 100) / 100)}${u}`; };
      let rep = null, mags = [];
      if (m && W.s === 'chiffre') { rep = m.valeur; mags = m.magasins.map(g => g.valeur); }
      if (m && W.s === 'ouinon') { const t2 = m.magasins.filter(g => g.oui === true || g.oui === false); rep = t2.length ? Math.round(t2.filter(g => g.oui).length / t2.length * 1000) / 10 : null; mags = t2.map(g => g.oui ? 100 : 0); }
      const pr = okP && rep !== null ? J.pctDe(rep, v) : null, hum = pr !== null ? J.humeurDe(e, pr) : null;
      const parH = n => { if (!okP || !mags.length) return ''; const k = mags.filter(x => J.humeurDe(e, J.pctDe(x, v)) === n).length; return I18n.pluriel(k, t('%d magasin', k), t('%d magasins', k)); };
      corps = `<p>${avec(t('La réponse testée : %s', ici(0)), `<b>${rep !== null ? esc(J.nb(rep) + u) : '–'}</b>`)}${pr !== null ? ` → ${avec(t("%s de l'objectif", ici(0)), `<b>${esc(J.pct(pr))}</b>`)} → ${J.hb(hum)} ${esc(S.humeurs.bilans[hum])}` : okP ? '' : ` <span class="etiq rouge">${esc(t('donne le point haut et le point bas (deux nombres différents)'))}</span>`}</p>
        <table class="grille"><thead><tr><th></th>${[1, 2, 3, 4, 5].map(n => `<th class="c">${J.hb(n)} ${esc(S.humeurs.bilans[n])}</th>`).join('')}</tr></thead><tbody>
        <tr><th>${esc(t("% de l'objectif (son échelle)"))}</th>${[1, 2, 3, 4, 5].map(n => `<td class="c tr-cell ${hum === n ? 'on h' + n : ''}">${esc(J.borne(e[n]))}</td>`).join('')}</tr>
        <tr><th>${esc(t('La réponse'))}</th>${[1, 2, 3, 4, 5].map(n => `<td class="c">${okP ? esc(val(n)) : '–'}</td>`).join('')}</tr>
        ${mags.length ? `<tr><th>${esc(t('Les magasins'))}</th>${[1, 2, 3, 4, 5].map(n => `<td class="c"><small style="display:inline">${esc(parH(n))}</small></td>`).join('')}</tr>` : ''}</tbody></table>
        ${okP ? `<p class="aide" style="margin:6px 0 0">${esc(t('Le normal (H3, 100 %%) : %s.', J.nb((+v.haut + +v.bas) / 2) + u))} ${esc(+v.haut < +v.bas ? t("Point haut plus petit que le point bas : moins, c'est mieux.") : t("Plus, c'est mieux."))}</p>` : ''}`;
      const reste = qs.map(x => esc(t('%s : %s %%', x.q.length > 38 ? x.q.slice(0, 36) + '…' : x.q, J.nb(Math.round(x.poids / autres * (100 - part) * 10) / 10)))).join(' · ');
      zone.innerHTML = corps + `<p class="aide" style="margin:8px 0 0">${avec(t('Sa part : %s du score du poste.', ici(0)), `<b>${esc(t('%s %%', J.nb(part)))}</b>`)} ${part === 0 ? esc(t('Affichée, hors du score.')) + ' ' : ''}${qs.length && autres ? avec(t('Ses %s autre(s) question(s) se partagent les %s %% restants, dans leurs proportions : %s.', ici(0), ici(1), ici(2)), esc(String(qs.length)), esc(J.nb(100 - part)), reste) : esc(t('Aucune autre question pondérée : elle fait tout le score.'))}</p>`;
    },
    corps() {
      const v = W.j, et = W.etapes()[W.k], opt = (o, x) => Object.entries(o).map(([k, n]) => `<option value="${k}" ${k === String(x) ? 'selected' : ''}>${esc(n)}</option>`).join('');
      if (et === 'question') return `<table class="grille edit-tab reglages"><tbody><tr><th>${esc(t('La question'))}</th><td><input type="text" data-w="indicateur" value="${esc(v.indicateur)}" maxlength="160" placeholder="${esc(t('ex. Les réclamations aux fournisseurs ont-elles une réponse en moins de 7 jours ?'))}"></td></tr></tbody></table>
        <h3 class="bib-h">${esc(t('Sa sorte de réponse'))}</h3><div class="sortes">${Object.entries(J.SORTES).map(([k, [n, a]]) => `<button class="sorte-carte ${W.s === k ? 'on' : ''}" data-sorte="${k}" ${W.cle && W.s !== k ? 'disabled' : ''}><b>${esc(n)}</b><small>${esc(a)}</small><small class="ex">${esc({ chiffre: t('ex. combien de réclamations ouvertes par magasin ? (objectif : 2 au plus)'), ouinon: t("ex. chaque magasin a-t-il noté ses photos d'hier ? sinon, une alerte"), rapport: t('ex. les relevés de température sont-ils faits ? (le poste le dit)') }[k])}</small></button>`).join('')}</div>`;
      if (et === 'biblio') return `<p class="aide">${esc(t("Choisis la demande dans la bibliothèque d'API : les lectures du cockpit (lues dans son routeur) et du Social. Seule une demande de la bibliothèque est acceptée."))}</p>${W.biblio(false)}`;
      if (et === 'test') return `${W.champs(false)}<div class="ligne" style="margin:10px 0"><button class="btn fonce" data-tester>${esc(t('Tester la demande'))}</button><span class="aide" style="margin:0">${esc(t("Rien n'est enregistré. La réponse s'affiche : clique sur la liste, le champ du magasin et le chiffre."))}</span></div>${W.resultat('a')}`;
      if (et === 'b') return `<p class="aide">${esc(t('En option : combiner avec une seconde demande (B), magasin par magasin quand les deux sont des listes ; le réseau = A du réseau op B du réseau.'))}</p>
        <div class="ligne"><label class="champ">${esc(t('Opération'))}<select data-w="op">${opt(S.jauge_ops, v.op)}</select></label></div>
        ${v.op ? `<h3 class="bib-h">${esc(t('La seconde demande (B)'))}</h3>${W.biblio(true)}${W.champs(true)}<div class="ligne" style="margin:10px 0"><button class="btn fonce" data-tester>${esc(t('Tester %s', S.jauge_ops[v.op]))}</button></div>${W.resultat('b')}` : ''}`;
      if (et === 'regle') return `<p class="aide">${esc(t('Quand un magasin répond-il OUI ? Sa réponse (le chiffre lu) comparée à une valeur.'))}</p>
        <table class="grille edit-tab reglages"><tbody><tr><th>${esc(t('Oui si le chiffre est'))}</th><td><div class="ligne"><select data-w="operateur" style="width:auto">${opt(S.ctrl.operateurs, v.operateur)}</select><input type="text" data-w="valeur" value="${esc(v.valeur)}" style="width:160px"></div></td></tr></tbody></table>
        <div class="ligne" style="margin:10px 0"><button class="btn fonce" data-tester>${esc(t('Tester la règle'))}</button></div>${W.resultat('a')}`;
      if (et === 'objectif') return `<div class="ligne" style="margin-bottom:8px"><b>${esc(v.indicateur)}</b><span class="esp"></span><button class="btn petit" data-tester>${esc(t('Retester'))}</button></div>
        <table class="grille edit-tab reglages"><tbody>
        <tr><th>${esc(t('Le point haut'))}<small>${esc(t('H1 : très content'))}</small></th><td><div class="ligne"><input type="number" step="any" data-w="haut" value="${esc(v.haut)}" style="width:140px"><small class="aide" style="display:inline">${esc(W.s === 'chiffre' ? t('la réponse qui le rend très content') : t('% des magasins qui répondent oui, pour H1 (ex. 100)'))}</small></div></td></tr>
        <tr><th>${esc(t('Le point bas'))}<small>${esc(t('H5 : pas content du tout'))}</small></th><td><div class="ligne"><input type="number" step="any" data-w="bas" value="${esc(v.bas)}" style="width:140px"><small class="aide" style="display:inline">${esc(W.s === 'chiffre' ? t("la réponse qui le rend pas content du tout (moins, c'est mieux : le point bas est le plus grand, ex. 0 en haut, 4 en bas)") : t('% des magasins oui, pour H5 (ex. 80)'))}</small></div></td></tr>
        ${W.s === 'chiffre' ? `<tr><th>${esc(t('Unité · réponse attendue'))}</th><td><div class="ligne"><input type="text" data-w="unite" value="${esc(v.unite)}" placeholder="${esc(t('%, €, réclamations…'))}" style="width:220px"><select data-w="type" style="width:auto">${opt(S.jauge_types, v.type)}</select></div></td></tr>` : ''}
        <tr><th>${esc(t('Sa part du score'))}<small>${esc(t('en % du total (100 %)'))}</small></th><td><div class="ligne"><input type="range" min="0" max="100" step="1" data-sync="part" value="${esc(v.part)}" style="flex:1"><input type="number" min="0" max="100" step="any" data-w="part" value="${esc(v.part)}" style="width:80px"><b>%</b><small class="aide" style="display:inline">${esc(t('0 : affichée, hors du score'))}</small></div></td></tr>
        </tbody></table><div class="apercu" style="margin-top:10px"></div>`;
      if (et === 'alertes') {
        const cas = c => `<tr><th>${esc(c === 'oui' ? t('Si oui') : t('Si non'))}</th><td><div class="ligne"><select data-w="si_${c}_action" style="width:auto">${opt(S.ctrl.actions, v['si_' + c + '_action'])}</select><select data-w="si_${c}_dest" style="width:auto">${opt(S.ctrl.destinataires, v['si_' + c + '_dest'])}</select>
          <input type="tel" data-w="si_${c}_numero" value="${esc(v['si_' + c + '_numero'])}" placeholder="${esc(t('+32… (si « un numéro »)'))}" style="width:170px"></div><input type="text" data-w="si_${c}_message" value="${esc(v['si_' + c + '_message'])}" maxlength="300" placeholder="{magasin}, {valeur}, {question}" style="margin-top:6px"></td></tr>`;
        return `<table class="grille edit-tab reglages"><tbody><tr><th>${esc(t('Vérifiée'))}</th><td><div class="ligne"><input type="text" data-w="heure" value="${esc(v.heure)}" placeholder="18:00" maxlength="5" style="width:90px"><small class="aide" style="display:inline">${esc(t('chaque jour à cette heure (vide : avec le rapport du poste)'))}</small>
          <label class="interrupteur"><input type="checkbox" data-w="actif" ${v.actif ? 'checked' : ''}>${esc(t('active'))}</label></div></td></tr>${cas('oui')}${cas('non')}</tbody></table>
          <p class="aide" style="margin:8px 0 0">${esc(t("Une même alerte part une fois par jour et par magasin. Les SMS partent sans confirmation à l'écran : c'est toi qui les règles ici."))}</p>`;
      }
      if (et === 'ou') return `<table class="grille edit-tab reglages"><tbody><tr><th>${esc(t('Où le poste le vérifie'))}</th><td><input type="text" data-w="src" value="${esc(v.src)}" placeholder="${esc(t('ex. /autocontrole/controles, ou « onglet Questions »'))}"><small class="aide">${esc(t('une route de la bibliothèque (clique ci-dessous) ou un endroit ; le poste y répond ✅ / ❌ / ❓ dans son rapport, magasin par magasin.'))}</small></td></tr></tbody></table>
        <input type="search" data-filtre="r" value="${esc(W.filtre)}" placeholder="${esc(t('Chercher dans la bibliothèque…'))}" style="width:320px;margin:10px 0 6px"><div class="biblio-liste">${W.biblioListe(false)}</div>`;
      // le récapitulatif (r : des lignes [titre, HTML déjà sûr])
      const r = [[t('La question'), esc(v.indicateur)], [t('Sorte'), esc(J.SORTES[W.s][0] + ' : ' + J.SORTES[W.s][1])]];
      if (W.s === 'rapport') r.push([t('Où le vérifier'), esc(v.src || '–')]);
      else {
        r.push([t('La demande'), J.demande(v)]);
        if (W.s === 'chiffre' && v.op) r.push([t('Opération'), esc(S.jauge_ops[v.op])], [t('La demande B'), J.demande(v.b)]);
        if (W.s === 'ouinon') r.push([t('Oui si'), `${esc(v.champ)} ${esc(v.operateur)} ${esc(v.valeur)}`], [t('Alertes'), esc([t('si non : %s', S.ctrl.actions[v.si_non_action]), t('si oui : %s', S.ctrl.actions[v.si_oui_action]), v.heure ? t('chaque jour à %s', v.heure) : t('avec le rapport'), v.actif ? t('active') : t('inactive')].join(' · '))]);
        const u2 = W.s === 'chiffre' ? ' ' + v.unite : ' ' + t('% des magasins oui');
        r.push([t('Point haut (H1)'), esc(J.nb(v.haut) + u2)], [t('Point bas (H5)'), esc(J.nb(v.bas) + u2)], [t('Le normal (H3)'), esc(J.nb((+v.haut + +v.bas) / 2) + u2)], [t('Part du score'), esc(t('%s %% (les autres questions se partagent le reste)', J.nb(+v.part || 0)))]);
      }
      return `<table class="grille edit-tab reglages"><tbody>${r.map(([a, b]) => `<tr><th>${esc(a)}</th><td>${b}</td></tr>`).join('')}</tbody></table>`;
    },
    dessiner() {
      const es = W.etapes(); W.k = Math.min(W.k, es.length - 1);
      W.d.innerHTML = `<div><div class="ligne" style="margin-bottom:10px"><h1 style="margin:0">${esc(W.cle ? t('Modifier la question') : t('Nouvelle question'))} <small class="aide" style="display:inline">${esc(W.p.nom)}</small></h1><span class="esp"></span><button class="btn" data-fermer>${esc(t('Fermer'))}</button></div>
        <nav class="etapes">${es.map((x, i) => `<button data-etape="${i}" class="${i === W.k ? 'on' : i < W.k ? 'fait' : ''}"><span>${i + 1}</span>${esc(W.NOMS[x])}</button>`).join('')}</nav>
        <div class="carte">${W.corps()}</div>
        <div class="ligne">${W.cle ? `<button class="btn" data-q-suppr>${esc(t('Supprimer'))}</button>` : ''}<span class="esp"></span>${W.k > 0 ? `<button class="btn" data-prec>${esc(t('‹ Précédent'))}</button>` : ''}
          ${W.k < es.length - 1 ? `<button class="btn fonce" data-suiv>${esc(t('Suivant ›'))}</button>` : `<button class="btn fonce" data-q-ok>${esc(t('Enregistrer la question'))}</button>`}</div></div>`;
      if (es[W.k] === 'objectif') W.apercu();
    },
    async tester() {
      W.lire();
      try { const r = await api({ op: 'jauge_essai', poste: W.p.id, jauge: { ...W.j, sorte: W.s, op: W.s === 'chiffre' ? W.j.op : '', b: W.s === 'chiffre' && W.j.op ? W.j.b : null } }); S = r; W.essai = r.jauge_essai; toast(t("Testé (rien n'est enregistré).")); }
      catch (e) { if (e.message !== 'connexion') toast(e.message); }
      W.dessiner();
    },
    async enregistrer() {
      W.lire(); const v = W.j, id = W.cle.split(':')[1] || '';
      if (W.s === 'rapport') {
        const l = T.ctrlLire(M.fo(W.p.id).fiche.controles); if (v.index !== undefined) l[v.index] = [v.indicateur, v.src]; else l.push([v.indicateur, v.src]);
        if (await enregistrer({ op: 'fiche', poste: W.p.id, champ: 'controles', texte: T.ctrlEcrire(l) }, t('Question du rapport enregistrée.'))) W.d.remove();
        return;
      }
      if (W.s === 'chiffre') {
        if (!await enregistrer({ op: 'jauge', poste: W.p.id, id, part: v.part, jauge: { ...v, id, poids: v.part, b: v.op ? v.b : null } }, t('Question enregistrée.'))) return;
      } else {
        const c = { op: 'controle', id: +id || 0, poste: W.p.id, question: v.indicateur, source: v.source, chemin: v.chemin, liste: v.liste, groupe: v.groupe, filtre: v.filtre, champ: v.champ, operateur: v.operateur, valeur: v.valeur,
          heure: v.heure, actif: v.actif, poids: v.part, part: v.part, haut: v.haut, bas: v.bas };
        ['oui', 'non'].forEach(k => ['action', 'dest', 'numero', 'message'].forEach(x => { c[`si_${k}_${x}`] = v[`si_${k}_${x}`]; }));
        if (!await enregistrer(c, t('Question oui / non enregistrée.'))) return;
      }
      W.d.remove(); await enregistrer({ op: 'jauge_mesurer', poste: W.p.id }, t('Question enregistrée et mesurée.'));
    },
    async supprimer() {
      const [sorte, id] = W.cle.split(':');
      if (!confirm(t('Supprimer cette question ?'))) return;
      let ok = false;
      if (sorte === 'j') ok = await enregistrer({ op: 'jauge_supprimer', poste: W.p.id, id }, t('Question supprimée.'));
      else if (sorte === 'c') ok = await enregistrer({ op: 'controle_supprimer', id: +id }, t('Question supprimée.'));
      else { const l = T.ctrlLire(M.fo(W.p.id).fiche.controles); l.splice(+id, 1); ok = await enregistrer({ op: 'fiche', poste: W.p.id, champ: 'controles', texte: T.ctrlEcrire(l) }, t('Question supprimée.')); }
      if (ok) W.d.remove();
    },
    async clic(ev) {
      const cible = ev.target, d = W.d;
      if (cible === d || cible.closest('[data-fermer]')) { d.remove(); return; }
      const so = cible.closest('[data-sorte]'); if (so && !so.disabled) { W.lire(); W.s = so.dataset.sorte; W.essai = null; W.dessiner(); return; }
      const bib = cible.closest('[data-bib]');
      if (bib) { const x = S.jauge_bibliotheque.find(y => y.id === bib.dataset.bib), c = bib.dataset.pre ? W.j.b : W.j;
        Object.assign(c, { source: x.source, chemin: x.chemin, liste: x.liste, groupe: x.groupe, filtre: x.filtre, champ: x.champ }); W.essai = null; W.dessiner(); return; }
      const pick = cible.closest('[data-pick]');
      if (pick) { const [src, ch] = pick.dataset.pick.split('|');
        if (W.etapes()[W.k] === 'ou') { W.lire(); W.j.src = ch; W.dessiner(); return; }
        const c = pick.dataset.pre ? W.j.b : W.j; Object.assign(c, { source: src, chemin: ch, liste: '', groupe: '', filtre: '', champ: '' }); W.essai = null; W.dessiner(); return; }
      if (cible.dataset.var) { const e = d.querySelector(`[data-w="${cible.dataset.pour}"]`); e.value += (e.value && cible.dataset.pour.endsWith('filtre') ? '&' : '') + cible.dataset.var; W.lire(); return; }
      if (cible.dataset.met) { const [a, b] = cible.dataset.met.split('.'), c = b ? W.j.b : W.j, k = b || a;
        W.lire(); c[k] = cible.dataset.val; if (cible.dataset.liste !== undefined && k !== 'liste') c.liste = cible.dataset.liste;
        W.dessiner(); return; }
      const et = cible.closest('[data-etape]'); if (et) { W.lire(); W.k = +et.dataset.etape; W.dessiner(); return; }
      if (cible.closest('[data-tester]')) { await W.tester(); return; }
      if (cible.closest('[data-prec]')) { W.lire(); W.k--; W.dessiner(); return; }
      if (cible.closest('[data-suiv]')) {
        W.lire(); const et2 = W.etapes()[W.k];
        if (et2 === 'question' && !String(W.j.indicateur).trim()) { toast(t("Écris d'abord la question.")); return; }
        if (et2 === 'biblio' && W.j.source !== 'objectif' && !W.j.chemin) { toast(t('Choisis une demande dans la bibliothèque.')); return; }
        if (et2 === 'test' && !W.essai && W.j.source !== 'objectif') await W.tester();
        if (et2 === 'objectif' && (W.j.haut === '' || W.j.bas === '' || isNaN(+W.j.haut) || isNaN(+W.j.bas) || +W.j.haut === +W.j.bas)) { toast(t('Le point haut et le point bas : deux nombres différents.')); return; }
        if (et2 === 'objectif' && (W.j.part === '' || isNaN(+W.j.part) || +W.j.part < 0 || +W.j.part > 100)) { toast(t('Sa part du score : de 0 à 100 %.')); return; }
        W.k++; W.dessiner(); return;
      }
      if (cible.closest('[data-q-ok]')) { await W.enregistrer(); return; }
      if (cible.closest('[data-q-suppr]')) { await W.supprimer(); }
    },
  };
  const M = {
    // tous les postes d'un coup : les blocs du cockpit (lignes, avec leurs KPI) × les postes (colonnes)
    matrice() {
      const ps = S.postes.filter(p => p.actif), K = S.blocs_kpi || {};
      return `<div class="carte"><div class="ligne"><h2 style="margin:0">${esc(t('Les rapports du cockpit, poste par poste'))}</h2><span class="esp"></span><button class="btn petit fonce" id="mx-ok">${esc(t('Enregistrer'))}</button></div>
        <p class="aide" style="margin:4px 0 8px">${esc(t("Chaque ligne, un bloc du reporting du Cockpit CEO et les KPI qu'il donne ; chaque colonne, un poste. Coché : le poste le reprend dans son rapport."))}</p>
        <div class="defile"><table class="grille matrice"><thead><tr><th>${esc(t('Bloc du cockpit'))}</th><th>${esc(t("Les KPI qu'il prend"))}</th>${ps.map(p => `<th class="c"><button class="lien-poste" data-aller="poste:${p.id}/rapport" title="${esc(p.nom)}"><img src="../${esc(p.portrait)}" alt=""><span>${esc(p.nom)}</span></button></th>`).join('')}</tr></thead><tbody>
        ${Object.entries(S.blocs_cockpit).map(([k, n]) => `<tr><td><b>${esc(n)}</b><small>${esc((K[k] || [])[0] || '')}</small></td><td><small>${esc((K[k] || [])[1] || '')}</small></td>
          ${ps.map(p => `<td class="c"><input type="checkbox" data-mx="${p.id}" data-bloc="${k}" ${S.rapports[p.id].blocs.includes(k) ? 'checked' : ''}></td>`).join('')}</tr>`).join('')}</tbody>
        <tfoot><tr><td><b>${esc(t("Appels à l'API"))}</b><small>${esc(t('par rapport (aperçu, lecture, contrôles, routes des sections)'))}</small></td><td></td>${ps.map(p => `<td class="c"><b>${(S.rapports[p.id].appels || []).length}</b></td>`).join('')}</tr></tfoot></table></div></div>
        <div class="carte"><h2>${esc(t("Les appels à l'API de tous les postes"))}</h2><div class="defile"><table class="grille"><thead><tr><th>${esc(t('Poste'))}</th><th style="width:60px">${esc(t('Méthode'))}</th><th>${esc(t('Route'))}</th><th>${esc(t('Quand'))}</th><th>${esc(t('Pourquoi'))}</th></tr></thead><tbody>
        ${ps.map(p => (S.rapports[p.id].appels || []).map((x, i) => `<tr>${i ? '<td></td>' : `<td><b>${esc(p.nom)}</b></td>`}<td><span class="etiq ${x.methode === 'POST' ? 'rouge' : ''}">${esc(x.methode)}</span></td>
          <td><code>${esc(x.route)}</code>${x.corps ? `<br><code class="corps-api">${esc(x.corps)}</code>` : ''}</td><td><small>${esc(x.quand)}</small></td><td><small>${esc(x.pourquoi)}</small></td></tr>`).join('')).join('')}</tbody></table></div></div>`;
    },
    fo: id => (S.formation || {})[id] || { propositions: [], lecons: [], version: 0, questions: 0, fiche: {}, defaut: {}, historique: [] },
    ctrlsDe: id => (S.controles || []).filter(x => x.poste === id),
    modifie: (id, k) => { const f = M.fo(id); return (f.fiche[k] || '') !== ((f.defaut || {})[k] || ''); },
    humeur: (p, n) => `../metiers/trooper_M04-direction_${esc(p.code)}_${esc(p.id)}_H${n}-${esc(S.humeurs.slugs[n])}.svg`,
    // ce qu'il prend, lit, rend ; son échelle ; ses mots-clés (data-poste + data-poste-ok)
    champs(p) {
      const champ = (k, nom) => `<label>${esc(nom)}<textarea data-k="${k}" placeholder="${esc(p.defaut[k])}">${esc(p[k] === p.defaut[k] ? '' : p[k])}</textarea></label>`;
      return `<div class="ligne"><input type="text" data-k="nom" value="${esc(p.nom)}" placeholder="${esc(p.defaut.nom)}" style="flex:1;font-weight:600">
          <label class="interrupteur"><input type="checkbox" data-k="actif" ${p.actif ? 'checked' : ''}>${esc(t('actif'))}</label></div>
        ${champ('prend', t('Prend les questions sur'))}${champ('lit', t('Lit'))}${champ('compte', t('Rend compte de'))}${champ('echelle', t('Son échelle (très content → pas content du tout)'))}
        <label>${esc(t('Mots-clés en plus (séparés par des virgules)'))}<input type="text" data-k="mots" value="${esc(p.mots)}" placeholder="${esc(t('ex. inventaire, stock'))}"></label>`;
    },
    rythme(p, sansBouton) {
      const r = S.rapports[p.id];
      const jour = r.frequence === 'semaine' ? `<select data-r="jour">${JOURS().slice(1).map((j, i) => `<option value="${i + 1}" ${r.jour === i + 1 ? 'selected' : ''}>${esc(j)}</option>`).join('')}</select>`
        : r.frequence === 'mois' ? `<select data-r="jour">${Array.from({ length: 28 }, (_, i) => `<option value="${i + 1}" ${r.jour === i + 1 ? 'selected' : ''}>${esc(t('le %d', i + 1))}</option>`).join('')}</select>` : '';
      return `<small class="aide" style="display:block;margin:2px 0 8px">${esc((r.prochain ? t('Prochain : %s', quand(r.prochain)) : t('Seulement à la demande')) + (r.dernier ? ' · ' + t('dernier lancé %s', quand(r.dernier)) : ''))}</small>
        <div class="ligne"><select data-r="frequence">${Object.entries(S.frequences).map(([k, n]) => `<option value="${k}" ${k === r.frequence ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select>
          ${jour}${r.frequence !== 'jamais' ? `<span class="aide" style="margin:0">${esc(t('à'))}</span><input type="text" data-r="heure" value="${esc(r.heure)}" style="width:70px" maxlength="5">` : ''}
          <button class="btn petit" data-rap-ok="${p.id}">${esc(t('Enregistrer'))}</button>${sansBouton ? '' : `<span class="esp"></span><button class="btn petit fonce" data-rap-go="${p.id}">${esc(t('Faire le rapport maintenant'))}</button>`}</div>`;
    },
    ctrls(p) {
      const cs = M.ctrlsDe(p.id), act = (a, d) => esc(S.ctrl.actions[a]) + (a !== 'rien' ? ' (' + esc(S.ctrl.destinataires[d]) + ')' : '');
      const der = x => { if (!x.dernier) return `<small>${esc(t('jamais'))}</small>`; const l = x.dernier.lignes, n = v => l.filter(k => k.oui === v).length;
        return `<small>${quand(x.dernier.le)}</small><br>✅ ${n(true)} · ❌ ${n(false)} · ❓ ${n(null)}`; };
      return `${cs.length ? `<div class="defile"><table class="grille"><thead><tr><th>${esc(t('Le point (oui / non)'))}</th><th>${esc(t('Lu où'))}</th><th>${esc(t('Règle'))}</th><th>${esc(t('Quand'))}</th><th>${esc(t('Si oui'))}</th><th>${esc(t('Si non'))}</th><th>${esc(t('Dernière vérification'))}</th><th>${esc(t('État'))}</th><th></th></tr></thead><tbody>
        ${cs.map(x => `<tr><td><b>${esc(x.question)}</b></td><td><small>${esc(x.source)} ${esc(x.chemin)}${x.liste ? ' · ' + esc(t('liste %s', x.liste)) : ''}${x.filtre ? ' · ' + esc(x.filtre) : ''}</small></td>
          <td><small>${esc(x.champ || t('(la réponse)'))} ${esc(x.operateur)} ${esc(x.valeur)}</small></td><td><small>${esc(x.heure ? t('chaque jour à %s', x.heure) : t('avec le rapport'))}</small></td>
          <td><small>${act(x.si_oui_action, x.si_oui_dest)}</small></td><td><small>${act(x.si_non_action, x.si_non_dest)}</small></td><td>${der(x)}</td>
          <td>${x.actif ? `<span class="etiq vert">${esc(t('actif'))}</span>` : `<span class="etiq">${esc(t('inactif'))}</span>`}</td>
          <td class="actions"><button class="btn petit" data-ctrl-test="${x.id}">${esc(t('Tester'))}</button><button class="btn petit" data-ctrl-edit="${x.id}">${esc(t('Modifier'))}</button></td></tr>`).join('')}</tbody></table></div>`
        : `<p class="vide" style="padding:6px 0">${esc(t('Aucun contrôle automatique pour ce poste.'))}</p>`}
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">${esc(t('Sans Claude, sans coût. Tu peux aussi demander à Troop : « vérifie chaque jour à 18 h que… sinon SMS au franchisé » (il le crée inactif).'))}</span><span class="esp"></span><button class="btn petit fonce" data-ctrl-new="${p.id}">${esc(t('Ajouter un contrôle'))}</button></div>`;
    },
    // le rapport du cockpit qu'il reprend, en tableau : chaque bloc, ses KPI, son seuil, sa source (29/11/2026, Sam : « les
    // rapports du cockpit dans un tableau, les KPI qu'il prend et les demandes à l'API qu'il génère, pour tous les postes »)
    blocs(p) {
      const r = S.rapports[p.id], K = S.blocs_kpi || {};
      const ordre = [...r.blocs, ...Object.keys(S.blocs_cockpit).filter(k => !r.blocs.includes(k))];
      return `<div class="defile"><table class="grille edit-tab"><thead><tr><th class="n">${esc(t('Pris'))}</th><th>${esc(t('Bloc du cockpit'))}</th><th>${esc(t('Levier'))}</th><th>${esc(t("Les KPI qu'il prend"))}</th><th>${esc(t('Seuil'))}</th><th>${esc(t('Source (lue par le cockpit)'))}</th></tr></thead><tbody>
        ${ordre.map(k => { const pris = r.blocs.includes(k), d = K[k] || []; return `<tr class="${pris ? 'pris' : 'hors'}"><td class="n"><input type="checkbox" data-bloc="${k}" ${pris ? 'checked' : ''}></td>
          <td><b>${esc(S.blocs_cockpit[k])}</b></td><td><small>${esc(d[0] || '')}</small></td><td>${esc(d[1] || '')}</td><td><small>${esc(d[2] || '')}</small></td><td><small>${esc(d[3] || '')}</small></td></tr>`; }).join('')}</tbody></table></div>
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">${esc(t('%d bloc(s) pris. Calculés par le cockpit (un aperçu, jamais envoyé par e-mail) ; le poste les reprend en tableaux. Les seuils se règlent dans le cockpit (Paramètres → Catalogue des KPI).', r.blocs.length))}</span><span class="esp"></span><button class="btn petit fonce" data-blocs-ok="${p.id}">${esc(t('Enregistrer les blocs'))}</button></div>`;
    },
    appels(p) {
      const a = S.rapports[p.id].appels || [];
      return a.length ? `<div class="defile"><table class="grille"><thead><tr><th style="width:60px">${esc(t('Méthode'))}</th><th>${esc(t('Route'))}</th><th>${esc(t('Quand'))}</th><th>${esc(t('Pourquoi'))}</th></tr></thead><tbody>
        ${a.map(x => `<tr><td><span class="etiq ${x.methode === 'POST' ? 'rouge' : ''}">${esc(x.methode)}</span></td><td><code>${esc(x.route)}</code>${x.corps ? `<br><code class="corps-api">${esc(x.corps)}</code>` : ''}</td>
          <td><small>${esc(x.quand)}</small></td><td><small>${esc(x.pourquoi)}</small></td></tr>`).join('')}</tbody></table></div>
        <p class="aide" style="margin:6px 0 0">${esc(t("Lecture seule (GET), sauf l'aperçu du rapport du cockpit. Les routes des sections sont lues par le sous-agent (%s).", p.id === 'community-manager' ? 'social_lire' : 'cockpit_lire'))}</p>` : `<p class="vide">${esc(t('Aucun appel.'))}</p>`;
    },
    // les points de contrôle et le modèle du rapport, en tableaux (29/11/2026, Sam : « points de contrôle et rapport doivent
    // être en tableaux ») : lus depuis le texte de la fiche, réécrits dans le même format (« - question → source » ;
    // en-tête, « 1. Section : contenu », « Graphique : … ») — le serveur et le sous-agent ne changent pas.
    // ce qu'il sait faire (29/11/2026, Sam : « un tableau avec ce qu'il doit savoir faire : créer des posts suivant le design
    // system, vérifier et adapter les posts, proposer des posts Facebook en fonction des campagnes commerciales… »)
    // tous les postes : un seul tableau, poste par poste (on le change sur la page du poste)
    savoirTous() {
      const ps = S.postes.filter(p => p.actif);
      return `<div class="carte"><div class="ligne"><h2 style="margin:0">${esc(t('Ce que chaque poste sait faire'))}</h2><span class="esp"></span><span class="aide" style="margin:0">${esc(t('Pour le changer : « Modifier » (la page du poste), ou dis-le à Troop.'))}</span></div>
        <div class="defile"><table class="grille savoir-tab" style="margin-top:8px"><thead><tr><th style="width:170px">${esc(t('Poste'))}</th><th class="n">#</th><th style="width:28%">${esc(t("Ce qu'il sait faire"))}</th><th style="width:28%">${esc(t('Avec quoi'))}</th><th>${esc(t('Bien fait quand…'))}</th></tr></thead><tbody>
        ${ps.map(p => { const l = T.compLire(M.fo(p.id).fiche.competences); return (l.length ? l : [['–', '', '']]).map(([a, b, c], i) => `<tr class="${i ? '' : 'debut'}">${i ? '<td></td>' : `<td><b>${esc(p.nom)}</b><br><button class="btn petit" data-aller="poste:${p.id}/savoir">${esc(t('Modifier ›'))}</button></td>`}<td class="n">${l.length ? i + 1 : ''}</td><td>${esc(a)}</td><td><small style="display:inline">${esc(b)}</small></td><td><small style="display:inline">${esc(c)}</small></td></tr>`).join(''); }).join('')}</tbody></table></div></div>`;
    },
    savoir(p) {
      const lignes = T.compLire(M.fo(p.id).fiche.competences), mod = M.modifie(p.id, 'competences');
      return `<div class="zone"><table class="grille edit-tab savoir-tab" data-tab="competences"><thead><tr><th class="n">#</th><th style="width:30%">${esc(t("Ce qu'il sait faire"))}</th><th style="width:30%">${esc(t('Avec quoi'))}<small>${esc(t('ses outils dans Troop, les routes, les règles'))}</small></th><th>${esc(t('Bien fait quand…'))}<small>${esc(t("le résultat attendu, qu'on peut vérifier"))}</small></th><th class="n"></th></tr></thead>
        <tbody>${(lignes.length ? lignes : [['', '', '']]).map(([a, b, c], i) => T.ligneComp(i + 1, a, b, c)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="competences">${esc(t('+ Un savoir-faire'))}</button><span class="aide" style="margin:0">${esc(t("Il part dans son prompt dès qu'une question est pour ce poste. Troop le met à jour sur ton ordre (« le community manager doit savoir… »)."))}</span><span class="esp"></span>
          ${mod ? `<button class="btn petit" data-origine="competences">${esc(t("Version d'origine"))}</button>` : ''}<button class="btn petit fonce" data-competences-ok="${p.id}">${esc(t('Enregistrer'))}</button></div></div>`;
    },
    points(p) {
      const lignes = T.ctrlLire(M.fo(p.id).fiche.controles);
      return `<table class="grille edit-tab" data-tab="controles"><thead><tr><th class="n">#</th><th>${esc(t('Le point (oui / non)'))}</th><th style="width:34%">${esc(t('Où le vérifier'))}</th><th class="n"></th></tr></thead>
        <tbody>${(lignes.length ? lignes : [['', '']]).map(([q, src], i) => T.ligneCtrl(i + 1, q, src)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="controles">${esc(t('+ Un point'))}</button><span class="aide" style="margin:0">${esc(t('Le rapport commence par eux : ✅ / ❌ / ❓ et les magasins en défaut.'))}</span><span class="esp"></span><button class="btn petit fonce" data-controles-ok="${p.id}">${esc(t('Enregistrer les contrôles'))}</button></div>`;
    },
    modele(p) {
      const o = T.rapLire(M.fo(p.id).fiche.rapport);
      return `<label class="champ large">${esc(t('En-tête'))}<input type="text" data-rap-tete value="${esc(o.tete.join(' '))}" placeholder="${esc(t('Rapport de la semaine :'))}"></label>
        <table class="grille edit-tab" data-tab="sections" style="margin-top:8px"><thead><tr><th class="n">#</th><th style="width:30%">${esc(t('Section'))}</th><th>${esc(t("Ce qu'il y met, et où il le lit"))}</th><th class="n"></th></tr></thead>
        <tbody>${(o.lignes.length ? o.lignes : [['', '']]).map(([s, c], i) => T.ligneSection(i + 1, s, c)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="sections">${esc(t('+ Une section'))}</button></div>
        <label class="champ large" style="margin-top:8px">${esc(t('Son graphique'))}<input type="text" data-rap-graph value="${esc(o.graphique.join(' '))}" placeholder="Graphique : barres du CA par magasin (realise) face à l'an passé (precedent)."></label>
        ${o.notes.length ? `<label class="champ large" style="margin-top:8px">${esc(t('Notes'))}<textarea data-rap-notes style="min-height:50px">${esc(o.notes.join('\n'))}</textarea></label>` : ''}
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">${esc(t("Le sous-agent suit ces sections dans l'ordre, chaque chiffre en tableau. La formation du poste peut aussi l'améliorer."))}</span><span class="esp"></span><button class="btn petit fonce" data-modele-ok="${p.id}">${esc(t('Enregistrer le modèle'))}</button></div>`;
    },
    derniers(p, max) {
      const d = S.rapports[p.id].derniers.slice(0, max);
      return d.length ? `<table class="grille"><thead><tr><th style="width:110px">${esc(t('Quand'))}</th><th style="width:80px">${esc(t('État'))}</th><th>${esc(t("Ce qu'il dit"))}</th></tr></thead><tbody>${d.map(q => `<tr><td>${quand(q.cree)}</td>
          <td>${q.statut === 'repondu' ? `<span class="etiq vert">${esc(t('prêt'))}</span>` : q.statut === 'erreur' ? `<span class="etiq rouge">${esc(t('échec'))}</span>` : `<span class="etiq">${esc(t('en cours'))}</span>`}</td><td>${esc(String(q.parole || q.texte).slice(0, 260))}</td></tr>`).join('')}</tbody></table>
        <a class="aide" href="../?vue=questions" style="font-size:12.5px">${esc(t('Les lire dans Troop (onglet Questions) →'))}</a>` : `<p class="vide" style="padding:6px 0">${esc(t('Aucun rapport encore.'))}</p>`;
    },
  };

  // --- la page d'un poste et ses onglets (29/11/2026, Sam : « pour les postes, une page par fonction, et les onglets pour
  // chaque fonction du poste »). Adresse : #poste:<id>/<onglet>.
  // l'ordre (29/11/2026, Sam : « les humeurs dépendent d'un scoring, ce scoring vient d'un tableau (questions, contrôles et rapport) ») :
  // les questions → le scoring → les humeurs ; puis la fiche, la formation, le rapport
  const ONGLETS = () => [['resume', t('Résumé')], ['savoir', t("Ce qu'il sait faire")], ['questions', t('1. Questions et contrôles')], ['scoring', t('2. Scoring')], ['humeurs', t('3. Ses 5 humeurs')], ['fiche', t('Fiche')], ['formation', t('Formation')], ['rapport', t('Rapport')], ['historique', t('Historique')]];
  const ONGLET = {
    resume(p, f, r, cs) {
      const tuile = (titre, v, s) => `<div class="tuile"><small class="aide">${esc(titre)}</small><div class="chiffre">${esc(v)}${s ? ` <small>${esc(s)}</small>` : ''}</div></div>`;
      return `${J.coteACote(p)}<div class="tuiles">${tuile(t('Fiche'), 'v' + f.version, f.revise_le ? t('formé le %s', quand(f.revise_le)) : '')}${tuile(t('Leçons'), f.lecons.length, f.propositions.length ? t('%d à valider', f.propositions.length) : '')}
          ${tuile(t('Réponses de ce poste'), f.questions)}${tuile(t('Prochain rapport'), r.prochain ? quand(r.prochain) : t('à la demande'), S.frequences[r.frequence] || '')}
          ${tuile(t('Contrôles automatiques'), cs.filter(x => x.actif).length, t('%d en tout', cs.length))}
          <div class="tuile"><small class="aide">${esc(t('Humeur, par ses indicateurs'))}</small><div class="chiffre" style="font-size:15px">${J.resume(p.id)}</div></div></div>
        <div class="page-deux"><div class="carte poste role" data-poste="${p.id}"><h2>${esc(t('Son rôle'))}</h2><div class="champs">${M.champs(p)}
          <div class="ligne"><span class="aide" style="margin:0">${esc(t("Vide = le texte d'origine. Les mots-clés font deviner le poste dès la question."))}</span><span class="esp"></span><button class="btn fonce" data-poste-ok="${p.id}">${esc(t('Enregistrer'))}</button></div></div></div>
          <div class="carte"><h2>${esc(t('Ses 5 humeurs'))}</h2><div class="cinq grand">${[1, 2, 3, 4, 5].map(n => `<button class="humeur-mini" data-onglet="humeurs" title="${esc(f.fiche['humeur_' + n] || '')}"><img src="${M.humeur(p, n)}" alt=""><small>H${n} · ${esc(S.humeurs.bilans[n])}</small></button>`).join('')}</div>
            <h2 style="margin-top:16px">${esc(t('Ses derniers rapports'))}</h2>${M.derniers(p, 3)}</div></div>`;
    },
    savoir(p) {
      return `<div class="carte"><h2>${esc(t("Ce qu'il sait faire"))}</h2><p class="aide" style="margin:2px 0 8px">${esc(t("Une ligne par savoir-faire : ce qu'il sait faire, avec quoi (ses outils dans Troop, les routes du cockpit et du Social, les règles), et à quoi on voit que c'est bien fait. C'est une partie de sa fiche (versions dans l'Historique)."))}</p>${M.savoir(p)}</div>`;
    },
    // la fiche en tableau (29/11/2026, Sam : « faire un tableau ») : une ligne par champ — le champ, son texte, qui le voit,
    // son état, ses gestes. Le rapport, ses questions et ses humeurs ont leurs onglets.
    fiche(p, f) {
      const C = S.fiche_champs, lignes = txt => Math.max(2, String(txt).split('\n').reduce((n, l) => n + Math.max(1, Math.ceil(l.length / 110)), 0));
      return `<div class="carte"><h2>${esc(t('Sa fiche'))}</h2><p class="aide" style="margin:2px 0 8px">${esc(t("Elle part dans le prompt dès qu'une question est pour ce poste. « Siège » : jamais donnée aux consultants ni aux franchisés. Son rapport est dans l'onglet Rapport, ses points de contrôle dans Questions et contrôles, ses humeurs dans Ses 5 humeurs."))}</p>
        <div class="defile"><table class="grille edit-tab fiche-tab"><thead><tr><th style="width:210px">${esc(t('Champ'))}</th><th>${esc(t('Ce que dit la fiche'))}</th><th style="width:100px" class="c">${esc(t('Qui le voit'))}</th><th style="width:90px" class="c">${esc(t('État'))}</th><th style="width:190px"></th></tr></thead><tbody>
        ${Object.entries(C).filter(([k]) => !k.startsWith('humeur_') && !['rapport', 'controles', 'competences'].includes(k)).map(([k, nom]) => { const mod = M.modifie(p.id, k), txt = f.fiche[k] || ''; return `<tr data-champ="${k}">
          <td><b>${esc(nom)}</b></td>
          <td><textarea data-fiche-t rows="${lignes(txt)}">${esc(txt)}</textarea></td>
          <td class="c">${S.fiche_partagee.includes(k) ? `<small style="display:inline">${esc(t('tous'))}</small>` : `<span class="etiq">${esc(t('siège'))}</span>`}</td>
          <td class="c">${mod ? `<span class="etiq vert">${esc(t('modifié'))}</span>` : `<small style="display:inline">${esc(t("d'origine"))}</small>`}</td>
          <td class="actions">${mod ? `<button class="btn petit" data-origine="${k}">${esc(t("Version d'origine"))}</button>` : ''}<button class="btn petit fonce" data-ficheok="${k}">${esc(t('Enregistrer'))}</button></td></tr>`; }).join('')}</tbody></table></div></div>`;
    },
    // ses 5 humeurs (29/11/2026, Sam : « H1 de 90 à 95 : dans un tableau, c'est deux variables, avec le ton qui va avec ») :
    // l'échelle du poste en % de l'objectif — de, à, le ton — et ce qui le met dans chaque humeur ; celle de maintenant marquée
    humeurs(p, f) {
      const g = J.g(p.id), e = g.echelle, m = g.mesure, now = m && m.humeur, normal = J.humeurDe(e, 100);
      const num = (n, k) => `<input type="number" step="any" data-e="${n}.${k}" value="${e[n][k] === null ? '' : esc(e[n][k])}" placeholder="${esc(k === 'de' ? t('sans bas') : t('sans haut'))}" style="width:96px">`;
      return `${J.chaine(p, 3)}<div class="carte" data-echelle="${p.id}"><div class="ligne"><h2 style="margin:0">${esc(t("Son échelle : chaque humeur, de … à … % de l'objectif, et le ton qui va avec"))}</h2><span class="esp"></span><span>${esc(t('Maintenant :'))} ${J.resume(p.id)}</span></div>
        <p class="aide" style="margin:6px 0 8px">${avec(t("Le score pondéré de ses questions (onglet Questions et contrôles) tombe dans une ligne : c'est son humeur, son portrait et son ton (ses réponses, ses rapports). De ≤ score < à ; vide = sans borne. Le point haut d'une question vaut 115 %, son point bas 85 % ; le normal, 100 %, %s", ici(0)), normal === 3 ? esc(t('tombe en H3.')) : `<span class="etiq rouge">${esc(t('tombe en H%d, pas en H3', normal))}</span>.`)}</p>
        <div class="defile"><table class="grille edit-tab humeurs-tab"><thead><tr><th style="width:84px"></th><th style="width:150px">${esc(t('Humeur'))}</th><th style="width:110px">${esc(t('De (%)'))}</th><th style="width:110px">${esc(t('À (%)'))}</th><th>${esc(t('Le ton qui va avec'))}</th><th>${esc(t('Ce qui le met dans cette humeur'))}</th><th style="width:120px"></th></tr></thead><tbody>
        ${[1, 2, 3, 4, 5].map(n => { const k = 'humeur_' + n, mod = M.modifie(p.id, k), txt = f.fiche[k] || ''; return `<tr class="${now === n ? 'maintenant' : ''}" data-champ="${k}">
          <td><img src="${M.humeur(p, n)}" alt="" class="portrait-h"></td>
          <td>${J.hb(n)} <b>${esc(S.humeurs.bilans[n])}</b>${now === n ? `<br><span class="etiq vert">${esc(t('maintenant · %s', J.pct(m.score)))}</span>` : ''}${n === 3 ? `<br><small class="aide" style="display:inline">${esc(t('le normal'))}</small>` : ''}</td>
          <td>${num(n, 'de')}</td><td>${num(n, 'a')}</td>
          <td><textarea data-e="${n}.ton" rows="3">${esc(e[n].ton)}</textarea></td>
          <td><textarea data-fiche-t rows="${Math.max(3, Math.ceil(txt.length / 60))}">${esc(txt)}</textarea>${mod ? `<span class="etiq">${esc(t('modifié'))}</span>` : ''}</td>
          <td class="actions">${mod ? `<button class="btn petit" data-origine="${k}" title="${esc(t("Version d'origine"))}">↺</button>` : ''}<button class="btn petit" data-ficheok="${k}" title="${esc(t('Enregistrer « ce qui le met dans cette humeur »'))}">${esc(t('Enregistrer'))}</button></td></tr>`; }).join('')}</tbody></table></div>
        <div class="ligne" style="margin-top:10px"><span class="aide" style="margin:0">${esc(t("« Enregistrer l'échelle » garde les « de », « à » et les tons ; chaque « Enregistrer » de ligne garde « ce qui le met dans cette humeur » (sa fiche)."))}</span><span class="esp"></span><button class="btn fonce" data-echelle-ok>${esc(t("Enregistrer l'échelle"))}</button></div></div>`;
    },
    questions(p) { return J.chaine(p, 1) + J.tableau(p) + J.magasins(p); },
    // le scoring, en tableau : de chaque question à la contribution, au score, puis à l'humeur et au ton
    scoring(p) {
      const g = J.g(p.id), m = g.mesure, e = g.echelle, qs = J.questions(p).filter(x => x.poids !== null);
      const ps = qs.map(x => ({ x, me: J.mesure(p.id, x.cle) })), compte = ps.filter(({ x, me }) => x.poids > 0 && me && me.pct !== null && me.pct !== undefined);
      const sp = compte.reduce((a, { x }) => a + x.poids, 0), sc = compte.reduce((a, { x, me }) => a + x.poids * me.pct, 0), score = sp ? Math.round(sc / sp * 10) / 10 : null, h = score !== null ? J.humeurDe(e, score) : null;
      const rep = (x, me) => !me ? `<small class="aide">${esc(t('pas mesuré'))}</small>` : x.sorte === 'ouinon' ? `✅ ${me.oui} · ❌ ${me.non}` : me.erreur && me.valeur === null ? '<span class="etiq rouge">❓</span>' : J.nb(me.valeur) + esc(J.u(x.item));
      const ligne = ({ x, me }, i) => { const ok = x.poids > 0 && me && me.pct !== null && me.pct !== undefined;
        return `<tr class="${ok ? '' : 'hors'}"><td class="n">${i + 1}</td><td><b>${esc(x.q)}</b></td><td><span class="sorte s-${x.sorte}">${esc(J.SORTES[x.sorte][0])}</span></td><td class="c">${rep(x, me)}</td>
          <td class="c">${me && me.pct !== null && me.pct !== undefined ? `<b>${J.pct(me.pct)}</b> ${J.hb(J.humeurDe(e, me.pct))}` : '–'}</td><td class="c"><b>${x.poids}</b></td><td class="c">${ok && sp ? esc(t('%d %%', Math.round(x.poids / sp * 100))) : '–'}</td>
          <td class="c">${ok ? `${x.poids} × ${J.nb(me.pct)} = <b>${J.nb(Math.round(x.poids * me.pct * 10) / 10)}</b>` : `<small>${esc(x.poids ? t('pas de réponse : hors du score') : t('poids 0 : hors du score'))}</small>`}</td></tr>`; };
      const nr = J.questions(p).length - qs.length;
      return `${J.chaine(p, 2)}<div class="carte"><div class="ligne"><h2 style="margin:0">${esc(t('Le scoring : de chaque question au score du poste'))}</h2><span class="esp"></span><button class="btn petit" data-jauge-mesurer>${esc(t('Mesurer maintenant'))}</button></div>
        <p class="aide" style="margin:4px 0 8px">${esc(t("Chaque réponse en % de l'objectif (son point haut = 115 %, son point bas = 85 %), multipliée par son poids ; la somme, divisée par la somme des poids, donne le score."))}${nr ? ' ' + esc(t("Les %d question(s) « dans son rapport » n'y entrent pas : le poste y répond dans son rapport.", nr)) : ''}${m ? ' ' + esc(t('Mesuré %s.', quand(m.le))) : ''}</p>
        ${ps.length ? `<div class="defile"><table class="grille q-tab scoring-tab"><thead><tr><th class="n">#</th><th>${esc(t('La question'))}</th><th>${esc(t('Sorte'))}</th><th class="c">${esc(t('Réponse'))}</th><th class="c">${esc(t("% de l'objectif"))}</th><th class="c">${esc(t('Poids'))}</th><th class="c">${esc(t('Part du score'))}</th><th class="c">${esc(t('Contribution (poids × %)'))}</th></tr></thead>
          <tbody>${ps.map(ligne).join('')}</tbody>
          <tfoot><tr><td></td><td colspan="4"><b>${esc(t('Le score du poste'))}</b><small>${esc(t('Σ contributions ÷ Σ poids = %s ÷ %s', J.nb(Math.round(sc * 10) / 10), sp))}</small></td><td class="c"><b>${sp}</b></td><td class="c">${esc(t('%d %%', 100))}</td>
            <td class="c"><b class="score">${score !== null ? J.pct(score) : '–'}</b> ${J.hb(h)}</td></tr></tfoot></table></div>` : `<p class="vide">${esc(t('Aucune question pondérée : ajoute-les dans « 1. Questions et contrôles ».'))}</p>`}</div>
        <div class="carte"><h2>${esc(t('Où tombe le score : son humeur et son ton'))}</h2><p class="aide" style="margin:2px 0 8px">${esc(t('Son échelle (réglée dans « 3. Ses 5 humeurs ») : la ligne où tombe le score donne son humeur, son portrait et le ton de ses réponses et de ses rapports.'))}</p>
          <div class="defile"><table class="grille humeurs-tab"><thead><tr><th style="width:70px"></th><th style="width:170px">${esc(t('Humeur'))}</th><th class="c" style="width:150px">${esc(t('Son score'))}</th><th>${esc(t('Le ton qui va avec'))}</th></tr></thead><tbody>
          ${[1, 2, 3, 4, 5].map(n => `<tr class="${h === n ? 'maintenant' : ''}"><td><img src="${M.humeur(p, n)}" alt="" class="portrait-h" style="width:56px"></td><td>${J.hb(n)} <b>${esc(S.humeurs.bilans[n])}</b>${h === n ? `<br><span class="etiq vert">${esc(t('maintenant · %s', J.pct(score)))}</span>` : ''}</td>
            <td class="c tr-cell ${h === n ? 'on h' + n : ''}">${esc(J.borne(e[n]))}</td><td>${esc(e[n].ton)}</td></tr>`).join('')}</tbody></table></div></div>
        ${m && m.magasins && m.magasins.length ? `<div class="carte"><h2>${esc(t('Le scoring magasin par magasin'))}</h2><div class="defile"><table class="grille" style="max-width:720px"><thead><tr><th>${esc(t('Magasin'))}</th><th class="c">${esc(t('Score'))}</th><th class="c">${esc(t('Humeur'))}</th></tr></thead><tbody>
          ${m.magasins.map(x => `<tr><td><b>${esc(x.magasin)}</b></td><td class="c">${J.pct(x.score)}</td><td class="c">${J.hb(x.humeur)} ${esc(S.humeurs.bilans[x.humeur])}</td></tr>`).join('')}</tbody></table></div></div>` : ''}`;
    },
    formation(p, f) {
      const C = S.fiche_champs;
      return `${f.propositions.length ? `<div class="carte" style="box-shadow:0 0 0 2px var(--marque)"><h2>${esc(t('À valider (%d)', f.propositions.length))}</h2>${f.propositions.map(x => `<div class="prop" data-prop="${x.id}">
          <small class="aide">${esc([x.genre === 'fiche' ? t('Fiche · %s', C[x.champ] || x.champ) : t('Leçon'), t('proposée par %s', SOURCES()[x.source] || x.source), quand(x.cree)].concat(x.raison ? [x.raison] : []).join(' · '))}</small>
          <textarea data-t style="min-height:${x.genre === 'fiche' ? 120 : 52}px;margin-top:4px">${esc(x.texte)}</textarea>
          <div class="ligne" style="margin-top:6px"><span class="esp"></span><button class="btn petit" data-refuser="${x.id}">${esc(t('Refuser'))}</button><button class="btn petit fonce" data-valider="${x.id}">${esc(t('Valider'))}</button></div></div>`).join('')}</div>` : ''}
        <div class="page-deux"><div class="carte"><div class="ligne"><h2 style="margin:0">${esc(t('Former le poste'))}</h2><span class="esp"></span><button class="btn fonce" data-reviser>${esc(t('Former maintenant'))}</button></div>
            <p class="aide" style="margin:6px 0 0">${esc(t('Troop relit la fiche, les leçons et les dernières réponses de ce poste, et propose des améliorations (un appel à Claude, sur ton budget du jour). Tu valides ce qui te va.'))}${f.revise_le ? ' ' + esc(t('Dernière formation : %s.', quand(f.revise_le))) : ''}</p>
            <h2 style="margin-top:18px">${esc(t('Nouvelle leçon'))}</h2><textarea id="l-txt" maxlength="600" style="min-height:70px" placeholder="${esc(t("ex. « Le CA se compare toujours au même jour de la semaine l'an passé. »"))}"></textarea>
            <div class="ligne" style="margin-top:6px"><label class="interrupteur"><input type="checkbox" id="l-part"><small>${esc(t('partagée avec consultants et franchisés'))}</small></label><span class="esp"></span><button class="btn" id="l-ok">${esc(t('Ajouter'))}</button></div></div>
          <div class="carte"><h2>${esc(t("Ce qu'il a appris (%d)", f.lecons.length))}</h2><p class="aide">${esc(t('Une idée par leçon. Elles priment sur la fiche. « Partagée » : aussi quand il répond à un consultant ou un franchisé.'))}</p>
            ${f.lecons.length ? f.lecons.map(x => `<div class="ligne lecon"><div style="flex:1">${esc(x.texte)}<small class="aide" style="display:block;margin:2px 0 0">${esc(SOURCES()[x.source] || x.source)} · ${quand(x.maj)}</small></div>
              <label class="interrupteur" title="${esc(t('Partagée avec consultants et franchisés'))}"><input type="checkbox" data-partage="${x.id}" ${+x.partage ? 'checked' : ''}><small>${esc(t('partagée'))}</small></label><button class="btn petit" data-retirer="${x.id}">${esc(t('Retirer'))}</button></div>`).join('') : `<p class="vide" style="padding:4px 0">${esc(t('Rien encore.'))}</p>`}</div></div>`;
    },
    rapport(p) {
      return `<div class="carte" data-rap="${p.id}"><h2>${esc(t('Son rythme'))}</h2>${M.rythme(p, true)}</div>
        <div class="carte zone"><h2>${esc(t("Le rapport du cockpit qu'il reprend : ses KPI"))}</h2>${M.blocs(p)}</div>
        <div class="carte"><h2>${esc(t("Les appels à l'API que génère son rapport"))}</h2>${M.appels(p)}</div>
        <div class="carte zone"><h2>${esc(t("Son rapport : ce qu'il contient"))}${M.modifie(p.id, 'rapport') ? ` <span class="etiq vert">${esc(t('modifié'))}</span>` : ''}</h2><p class="aide" style="margin:2px 0 6px">${esc(t("Ses questions et contrôles (le tableau de l'onglet Questions et contrôles) ouvrent le rapport ; puis ces sections."))}</p>${M.modele(p)}</div>
        <div class="carte"><h2>${esc(t('Ses derniers rapports'))}</h2>${M.derniers(p, 5)}</div>`;
    },
    historique(p, f) {
      const C = S.fiche_champs;
      const statut = { valide: t('statut\u0004valide'), remplace: t('statut\u0004remplace'), retire: t('statut\u0004retire'), refuse: t('statut\u0004refuse') };
      return `<div class="carte">${f.historique.map(x => `<div class="rap-dernier"><small class="aide">#${x.id} · ${esc(x.genre === 'fiche' ? C[x.champ] || x.champ : t('leçon'))} · ${esc(statut[x.statut] || x.statut)} · ${esc(SOURCES()[x.source] || x.source)} · ${quand(x.maj)}</small>
        <div style="white-space:pre-wrap">${esc(String(x.texte).slice(0, 600))}</div>${x.genre === 'fiche' && x.statut === 'remplace' ? `<button class="btn petit" data-revenir="${x.id}">${esc(t('Revenir à cette version'))}</button>` : ''}</div>`).join('') || `<p class="vide">${esc(t('Rien encore.'))}</p>`}</div>`;
    },
  };
  function pagePoste(id) {
    const p = S.postes.find(x => x.id === id); if (!p) { section = 'postes'; return SECTIONS.postes(); }
    const f = M.fo(id), r = S.rapports[id], cs = M.ctrlsDe(id);
    if (!ONGLET[onglet]) onglet = 'resume';
    const pastille = { formation: f.propositions.length, questions: J.questions(p).length, savoir: T.compLire(f.fiche.competences).length };
    return `<div class="poste-tete"><img src="../${esc(p.portrait)}" alt=""><div><h1 style="margin:0">${esc(p.nom)}</h1>
        <small class="aide">${esc(p.prend)}</small></div><span class="esp"></span>${p.actif ? `<span class="etiq vert">${esc(t('actif'))}</span>` : `<span class="etiq">${esc(t('inactif'))}</span>`}
        <button class="btn petit fonce" data-rap-go="${p.id}">${esc(t('Faire le rapport maintenant'))}</button></div>
      <nav class="onglets" role="tablist">${ONGLETS().map(([k, n]) => `<button role="tab" data-onglet="${k}" aria-selected="${k === onglet}" class="${k === onglet ? 'on' : ''}">${esc(n)}${pastille[k] ? ` <span class="pastille">${pastille[k]}</span>` : ''}</button>`).join('')}</nav>
      <div class="onglet-corps">${ONGLET[onglet](p, f, r, cs)}</div>`;
  }
  const posteId = () => section.startsWith('poste:') ? section.slice(6) : '';
  function adresse() { history.replaceState(null, '', '#' + section + (posteId() || section === 'bienvenue' || section === 'api' ? '/' + onglet : '')); }
  function aller(s) { [section, onglet] = String(s).split('/'); onglet = onglet || 'resume'; adresse(); rendre(); window.scrollTo(0, 0); }

  // --- un contrôle automatique (29/11/2026, Sam : « certaines questions ont une API spécifique, avec un si oui et un si
  // non ; la réponse peut être une notification ou un SMS »)
  function ctrlTiroir(poste, id) {
    const x = id ? S.controles.find(c => c.id === id) : { poste, question: '', source: 'cockpit', chemin: '', champ: '', operateur: '>=', valeur: '', heure: '', actif: 0,
      si_oui_action: 'rien', si_oui_dest: 'pdg', si_oui_numero: '', si_oui_message: '', si_non_action: 'notification', si_non_dest: 'pdg', si_non_numero: '', si_non_message: t('{question} Non pour {magasin} ({valeur}).') };
    const C = S.ctrl, opt = (o, v) => Object.entries(o).map(([k, n]) => `<option value="${k}" ${k === v ? 'selected' : ''}>${esc(n)}</option>`).join('');
    const cas = c => `<div class="carte"><h2>${esc(c === 'oui' ? t('Si oui') : t('Si non'))}</h2><div class="ligne"><label class="champ">${esc(t('Action'))}<select data-c="si_${c}_action">${opt(C.actions, x['si_' + c + '_action'])}</select></label>
      <label class="champ">${esc(t('À qui'))}<select data-c="si_${c}_dest">${opt(C.destinataires, x['si_' + c + '_dest'])}</select></label>
      <label class="champ">${esc(t('Numéro (si « un numéro »)'))}<input type="tel" data-c="si_${c}_numero" value="${esc(x['si_' + c + '_numero'])}" placeholder="+32…"></label></div>
      <label class="champ large" style="margin-top:8px">${esc(t('Message'))}<input type="text" data-c="si_${c}_message" value="${esc(x['si_' + c + '_message'])}" maxlength="300" placeholder="{magasin}, {valeur}, {question}"></label></div>`;
    const d = document.createElement('div'); d.className = 'tiroir';
    d.innerHTML = `<div><div class="ligne" style="margin-bottom:12px"><h1 style="margin:0">${esc(id ? t('Contrôle #%d', id) : t('Nouveau contrôle'))}</h1><span class="esp"></span><button class="btn" data-fermer>${esc(t('Fermer'))}</button></div>
      <div class="carte"><label class="champ large">${esc(t('La question (oui / non)'))}<input type="text" data-c="question" value="${esc(x.question)}" maxlength="200" placeholder="${esc(t('Les tâches du jour de chaque magasin sont-elles faites ?'))}"></label>
        <div class="ligne" style="margin-top:8px"><label class="champ">${esc(t('Source'))}<select data-c="source">${opt(C.sources, x.source)}</select></label>
        <label class="champ large">${esc(t('Route (GET ; {shop} = chaque magasin ; {hier}, {mois}…)'))}<input type="text" data-c="chemin" value="${esc(x.chemin)}" placeholder="/ventes/semaines?shop={shop}&vue=semaine&n=2"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ">${esc(t("Liste (tous les magasins d'un coup)"))}<input type="text" data-c="liste" value="${esc(x.liste || '')}" placeholder="magasins"></label>
          <label class="champ">${esc(t('Champ du magasin'))}<input type="text" data-c="groupe" value="${esc(x.groupe || '')}" placeholder="nom"></label>
          <label class="champ large">${esc(t('Filtre'))}<input type="text" data-c="filtre" value="${esc(x.filtre || '')}" placeholder="date={hier}"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ large">${esc(t('Le chiffre à lire (a.b, dernier, # = combien ; liste : taux, ou #etat=a_noter)'))}<input type="text" data-c="champ" value="${esc(x.champ)}" placeholder="semaines.dernier.tickets"></label>
        <label class="champ">${esc(t('Règle'))}<select data-c="operateur">${opt(C.operateurs, x.operateur)}</select></label><label class="champ">${esc(t('Valeur'))}<input type="text" data-c="valeur" value="${esc(x.valeur)}"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ">${esc(t('Chaque jour à (vide = avec le rapport du poste)'))}<input type="text" data-c="heure" value="${esc(x.heure)}" placeholder="18:00" maxlength="5"></label>
        <label class="interrupteur" style="margin-top:16px"><input type="checkbox" data-c="actif" ${x.actif ? 'checked' : ''}>${esc(t('actif'))}</label></div></div>
      ${cas('oui')}${cas('non')}
      <div id="ctrl-test"></div>
      <div class="ligne">${id ? `<button class="btn" id="ctrl-suppr">${esc(t('Supprimer'))}</button>` : ''}<span class="esp"></span>${id ? `<button class="btn" id="ctrl-essai">${esc(t("Tester (rien n'est envoyé)"))}</button>` : ''}<button class="btn fonce" id="ctrl-ok">${esc(t('Enregistrer'))}</button></div>
      <p class="aide" style="margin-top:10px">${esc(t("Une même alerte part une fois par jour et par magasin. Les SMS partent sans confirmation à l'écran : c'est toi qui les règles ici."))}</p></div>`;
    document.body.appendChild(d);
    const lire = () => { const o = { op: 'controle', id: id || 0, poste }; d.querySelectorAll('[data-c]').forEach(e => { o[e.dataset.c] = e.type === 'checkbox' ? e.checked : e.value; }); return o; };
    d.addEventListener('click', async e => {
      if (e.target === d || e.target.closest('[data-fermer]')) { d.remove(); return; }
      if (e.target.id === 'ctrl-ok') { if (await enregistrer(lire(), t('Contrôle enregistré.'))) { d.remove(); if (!id && S.controle_id) ctrlTiroir(poste, S.controle_id); } }
      if (e.target.id === 'ctrl-suppr' && confirm(t('Supprimer ce contrôle ?'))) { if (await enregistrer({ op: 'controle_supprimer', id }, t('Contrôle supprimé.'))) d.remove(); }
      if (e.target.id === 'ctrl-essai') { if (await enregistrer({ op: 'controle_tester', id }, t("Essai fait (rien n'est envoyé)."))) ctrlEssai(d.querySelector('#ctrl-test')); }
    });
  }
  function ctrlEssai(el) {
    const essai = S.controle_test; if (!essai || !el) return;
    el.innerHTML = `<div class="carte"><h2>${esc(t('Essai'))}</h2><table class="grille"><tr><th>${esc(t('Magasin'))}</th><th>${esc(t('Valeur lue'))}</th><th>${esc(t('Réponse'))}</th></tr>${essai.lignes.map(l => `<tr><td>${esc(l.magasin)}</td><td>${esc(l.erreur || (l.valeur === null ? '–' : String(l.valeur)))}</td>
      <td>${l.oui === null ? '❓' : l.oui ? '✅ ' + esc(t('oui')) : '❌ ' + esc(t('non'))}</td></tr>`).join('')}</table></div>`;
  }

  // --- le tiroir d'une personne
  function tiroir(id) {
    const p = id ? S.acces.personnes.find(x => x.id === id) : { id: 0, nom: '', telephone: '', email: '', profil: 'franchise', magasins: [], plus: [], moins: [], budget: null, actif: 1, note: '' };
    const mags = new Map((S.magasins || []).map(m => [m.id, m.nom]));
    p.magasins.forEach(m => { if (!mags.has(m.id)) mags.set(m.id, m.nom); });
    const choisi = new Set(p.magasins.map(m => m.id));
    const etat = f => p.plus.includes(f) ? 'plus' : p.moins.includes(f) ? 'moins' : 'profil';
    const d = document.createElement('div'); d.className = 'tiroir';
    d.innerHTML = `<div><div class="ligne" style="margin-bottom:12px"><h1 style="margin:0">${id ? esc(p.nom) : esc(t('Nouvelle personne'))}</h1><span class="esp"></span><button class="btn" data-fermer>${esc(t('Fermer'))}</button></div>
      <div class="carte"><div class="ligne"><label class="champ large">${esc(t('personne\u0004Nom'))}<input type="text" id="t-nom" value="${esc(p.nom)}" maxlength="120"></label>
        <label class="champ">${esc(t('Téléphone (le code de connexion arrive par SMS)'))}<input type="tel" id="t-tel" value="${esc(p.telephone)}" placeholder="+32470…"></label></div>
        <div class="ligne"><label class="champ">${esc(t('Profil'))}<select id="t-profil">${Object.entries(S.acces.noms_profils).map(([k, n]) => `<option value="${k}" ${k === p.profil ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select></label>
        <label class="champ">${esc(t('Budget €/jour (vide = celui du profil)'))}<input type="number" min="0" step="0.1" id="t-budget" value="${p.budget ?? ''}"></label>
        <label class="interrupteur" style="margin-top:16px"><input type="checkbox" id="t-actif" ${p.actif ? 'checked' : ''}>${esc(t('actif'))}</label></div>
        <div class="ligne" style="margin-top:10px"><label class="champ">${esc(t('Courriel (facultatif)'))}<input type="email" id="t-email" value="${esc(p.email || '')}" maxlength="190" autocomplete="off"></label>
        <label class="champ large">${esc(t('Note'))}<input type="text" id="t-note" value="${esc(p.note || '')}" maxlength="500"></label></div></div>
      <div class="carte"><h2>${esc(t('Magasins'))}</h2><p class="aide">${esc(t("Ceux qu'il peut demander à Troop."))}</p>
        <div class="magasins">${[...mags].sort((a, b) => String(a[1]).localeCompare(b[1])).map(([i, n]) => `<label><input type="checkbox" data-mag="${i}" data-nom="${esc(n)}" ${choisi.has(i) ? 'checked' : ''}>${esc(n || '#' + i)}</label>`).join('') || `<small class="aide">${esc(t('Liste des magasins indisponible.'))}</small>`}</div></div>
      <div class="carte"><h2>${esc(t('Fonctions'))}</h2><p class="aide">${esc(t("« Profil » suit le profil ; « Oui » l'ouvre à lui seul ; « Non » la lui ferme."))}</p>
        <div class="fonctions">${S.acces.fonctions.map(f => `<div>${esc(f.nom)}${f.sensible ? ` <span class="etiq rouge">${esc(t('sensible'))}</span>` : ''}<small>${esc(f.description)}</small></div>
          <div class="tri" data-fn="${f.id}">${['profil', 'plus', 'moins'].map(v => `<button type="button" data-v="${v}" class="${etat(f.id) === v ? 'on' : ''}">${esc({ profil: t('Profil'), plus: t('Oui'), moins: t('Non') }[v])}</button>`).join('')}</div>`).join('')}</div></div>
      <div class="ligne"><span class="esp"></span><button class="btn fonce" id="t-ok">${esc(t('Enregistrer'))}</button></div></div>`;
    document.body.appendChild(d);
    d.addEventListener('click', e => {
      if (e.target === d || e.target.closest('[data-fermer]')) { d.remove(); return; }
      const b = e.target.closest('.tri button'); if (b) { b.parentNode.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); }
    });
    d.querySelector('#t-ok').onclick = async () => {
      const fn = v => [...d.querySelectorAll('.tri')].filter(x => x.querySelector('.on')?.dataset.v === v).map(x => x.dataset.fn);
      const ok = await enregistrer({ op: 'personne', id: p.id, nom: d.querySelector('#t-nom').value, telephone: d.querySelector('#t-tel').value,
        profil: d.querySelector('#t-profil').value, budget: d.querySelector('#t-budget').value, actif: d.querySelector('#t-actif').checked, note: d.querySelector('#t-note').value, email: d.querySelector('#t-email').value,
        magasins: [...d.querySelectorAll('[data-mag]:checked')].map(x => ({ id: +x.dataset.mag, nom: x.dataset.nom })), plus: fn('plus'), moins: fn('moins') });
      if (ok) d.remove();
    };
  }

  // --- les gestes de chaque section
  function brancher() {
    const c = $('#corps'), pid = posteId();
    if (section === 'theme') TH.brancher();
    if (section === 'accueil' || section === 'bienvenue') BV.brancher();
    if (section === 'connexions') CX.brancher();
    if (section === 'api') AP.brancher();
    if (section === 'acces') {
      $('#pdg-ok').onclick = () => enregistrer({ op: 'pdg', telephones: $('#pdg-tel').value });
      const profils = () => { const o = {}; ['consultant', 'franchise'].forEach(p => { o[p] = { fonctions: [...c.querySelectorAll(`[data-pf="${p}"]:checked`)].map(x => x.dataset.f), budget: c.querySelector(`[data-budget="${p}"]`).value || '0' }; }); return o; };
      c.querySelectorAll('[data-pf], [data-budget]').forEach(x => { x.onchange = () => enregistrer({ op: 'profils', profils: profils() }); });
    }
    if (section === 'personnes') c.querySelectorAll('[data-edit]').forEach(b => { b.onclick = () => tiroir(+b.dataset.edit); });
    if (section === 'budget') $('#b-ok').onclick = () => enregistrer({ op: 'budget', pdg: $('#b-pdg').value, audit: $('#b-audit').value, reseau: $('#b-reseau').value });
    if (section === 'postes') $('#f-auto').onchange = e => enregistrer({ op: 'formation_auto', auto: e.target.checked }, e.target.checked ? t("Les leçons de tes corrections s'appliquent tout de suite.") : t('Les leçons attendent ta validation.'));
    if (section === 'postes' || pid) c.querySelectorAll('[data-poste-ok]').forEach(b => { b.onclick = () => {
      const el = c.querySelector(`[data-poste="${b.dataset.posteOk}"]`), o = { op: 'poste', id: b.dataset.posteOk };
      el.querySelectorAll('[data-k]').forEach(x => { o[x.dataset.k] = x.type === 'checkbox' ? x.checked : x.value; });
      enregistrer(o, t('Poste enregistré.'));
    }; });
    if (section === 'humeurs') {
      $('#jauges-mesurer').onclick = e => { e.target.disabled = true; enregistrer({ op: 'jauge_mesurer', poste: 'tous' }, t('Tous les postes mesurés.')); };
      $('#h-ok').onclick = () => { const b = {}; c.querySelectorAll('[data-bilan]').forEach(x => { b[x.dataset.bilan] = x.value; }); enregistrer({ op: 'humeurs', bilans: b, crier: $('#crier').checked }); };
      c.querySelectorAll('[data-par]').forEach(x => {
        x.oninput = () => { c.querySelector(`[data-val="${x.dataset.par}"]`).textContent = x.value; };
        x.onchange = () => enregistrer({ op: 'parametre', cle: x.dataset.par, valeur: +x.value }, t('Caractère mis à jour.'));
      });
    }
    if (section === 'rapports' || pid) {
      const lire = id => { const el = c.querySelector(`[data-rap="${id}"]`), o = { op: 'rapport_cfg', poste: id }; el.querySelectorAll('[data-r]').forEach(x => { o[x.dataset.r] = x.value; }); return o; };
      c.querySelectorAll('[data-r="frequence"]').forEach(x => { x.onchange = () => { const id = x.closest('[data-rap]').dataset.rap, o = lire(id); if (o.frequence === 'semaine' || o.frequence === 'mois') o.jour = 1; if (!o.heure) o.heure = '08:00'; enregistrer(o, t('Rythme enregistré.')); }; });
      c.querySelectorAll('[data-rap-ok]').forEach(b => { b.onclick = () => enregistrer(lire(b.dataset.rapOk), t('Rythme enregistré.')); });
      c.querySelectorAll('[data-ctrl-new]').forEach(b => { b.onclick = () => ctrlTiroir(b.dataset.ctrlNew, 0); });
      c.querySelectorAll('[data-ctrl-edit]').forEach(b => { b.onclick = () => { const x = S.controles.find(k => k.id === +b.dataset.ctrlEdit); ctrlTiroir(x.poste, x.id); }; });
      c.querySelectorAll('[data-ctrl-test]').forEach(b => { b.onclick = async () => { const x = S.controles.find(k => k.id === +b.dataset.ctrlTest);
        if (await enregistrer({ op: 'controle_tester', id: x.id }, t("Essai fait (rien n'est envoyé)."))) { ctrlTiroir(x.poste, x.id); ctrlEssai(document.querySelector('#ctrl-test')); } }; });
      c.querySelectorAll('[data-blocs-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'rapport_blocs', poste: b.dataset.blocsOk, blocs: [...b.closest('.zone').querySelectorAll('[data-bloc]:checked')].map(x => x.dataset.bloc) }, t('Blocs du cockpit enregistrés.')); });
      c.querySelectorAll('[data-controles-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'fiche', poste: b.dataset.controlesOk, champ: 'controles', texte: T.ctrlEcrire(T.lire(b.closest('.zone').querySelector('[data-tab="controles"]'))) }, t('Points de contrôle enregistrés (nouvelle version de la fiche).')); });
      c.querySelectorAll('[data-modele-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'fiche', poste: b.dataset.modeleOk, champ: 'rapport', texte: (z => T.rapEcrire(z.querySelector('[data-rap-tete]').value, T.lire(z.querySelector('[data-tab="sections"]')), z.querySelector('[data-rap-graph]').value, z.querySelector('[data-rap-notes]')?.value || ''))(b.closest('.zone')) }, t('Modèle de rapport enregistré (nouvelle version de la fiche).')); });
      const mx = $('#mx-ok');
      if (mx) mx.onclick = async () => {
        const par = {}; c.querySelectorAll('[data-mx]').forEach(x => { (par[x.dataset.mx] ||= []); if (x.checked) par[x.dataset.mx].push(x.dataset.bloc); });
        const meme = (a, b) => [...a].sort().join() === [...b].sort().join(), changes = Object.entries(par).filter(([id, b]) => !meme(b, S.rapports[id].blocs));
        if (!changes.length) { toast(t("Rien n'a changé.")); return; }
        mx.disabled = true;
        for (const [id, b] of changes) { try { S = await api({ op: 'rapport_blocs', poste: id, blocs: b }); } catch (e) { toast(e.message); break; } }
        toast(t('%d poste(s) enregistré(s).', changes.length)); rendre();
      };
      const tous = $('#rap-tous');
      if (tous) tous.onclick = async e => { if (!confirm(t('Lancer maintenant un rapport pour chaque poste ? (un appel à Claude par poste, sur ton budget du jour)'))) return; e.target.disabled = true;
        if (await enregistrer({ op: 'rapports_tous' }, t('Rapports lancés.'))) { const r = S.rapports_tous || {}, ok = Object.values(r).filter(v => typeof v === 'number').length;
          const rates = Object.entries(r).filter(([, v]) => typeof v !== 'number').map(([k, v]) => k + ' : ' + v).join(' ; ');
          toast(rates ? t('%d rapport(s) lancé(s) ; %s. Ils arrivent dans Troop, onglet Questions.', ok, rates) : t('%d rapport(s) lancé(s). Ils arrivent dans Troop, onglet Questions.', ok)); } else e.target.disabled = false; };
      c.querySelectorAll('[data-rap-go]').forEach(b => { b.onclick = async () => { b.disabled = true; if (await enregistrer({ op: 'rapport_lancer', poste: b.dataset.rapGo }, t("Rapport lancé : il arrive dans Troop d'ici quelques minutes."))) return; b.disabled = false; }; });
    }
    if (section === 'danses') {
      const lire = () => ({ op: 'danse', actif: $('#d-actif').checked, ouverture: $('#d-ouv').checked, salut: $('#d-salut').checked, seuil: +$('#d-seuil').value,
        duree: +$('#d-duree').value, texte: $('#d-texte').value, danses: [...c.querySelectorAll('.danse:not(.off)')].map(x => x.dataset.danse) });
      $('#d-ok').onclick = () => enregistrer(lire());
      ['#d-actif', '#d-ouv', '#d-salut'].forEach(s => { $(s).onchange = () => enregistrer(lire()); });
      $('#d-pack').onchange = e => { S.pack = e.target.value; rendre(); };
      c.querySelectorAll('.danse').forEach(x => { x.onclick = () => { x.classList.toggle('off'); x.querySelector('input').checked = !x.classList.contains('off'); enregistrer(lire()); }; });
    }
  }

  // la fiche et la formation, sur la page du poste : un seul écouteur sur #corps (la page est redessinée à chaque changement)
  $('#corps').addEventListener('click', async e => {
    const a = e.target.closest('[data-aller]'); if (a) { aller(a.dataset.aller); return; }
    const plus = e.target.closest('[data-ligne-plus]'), moins = e.target.closest('[data-ligne-moins]');
    if (plus || moins) {
      const tb = plus ? plus.closest('.zone').querySelector(`[data-tab="${plus.dataset.lignePlus}"] tbody`) : moins.closest('tbody');
      if (plus) tb.insertAdjacentHTML('beforeend', plus.dataset.lignePlus === 'controles' ? T.ligneCtrl(0, '', '') : plus.dataset.lignePlus === 'competences' ? T.ligneComp(0, '', '', '') : T.ligneSection(0, '', ''));
      else if (tb.rows.length > 1) moins.closest('tr').remove(); else tb.querySelectorAll('[data-c]').forEach(x => { x.value = ''; });
      [...tb.rows].forEach((tr, i) => { tr.cells[0].textContent = i + 1; });
      if (plus) tb.rows[tb.rows.length - 1].querySelector('[data-c]').focus();
      return;
    }
    const o = e.target.closest('[data-onglet]'); if (o && posteId()) { onglet = o.dataset.onglet; adresse(); rendre(); return; }
    const id = posteId(), b = e.target.closest('button'); if (!id || !b) return;
    const pp = S.postes.find(x => x.id === id), c0 = x => x.closest('[data-echelle]');
    if ('qNew' in b.dataset) { J.tiroir(pp, ''); return; }
    if (b.dataset.qEdit) { J.tiroir(pp, b.dataset.qEdit); return; }
    if (b.dataset.qTest) { testerQuestion(pp, b.dataset.qTest, b); return; }
    if ('qEssaiFermer' in b.dataset) { b.closest('.q-essai').remove(); return; }
    if ('echelleOk' in b.dataset) { const e = {}; c0(b).querySelectorAll('[data-e]').forEach(x => { const [n, k] = x.dataset.e.split('.'); (e[n] ||= {})[k] = x.value; }); enregistrer({ op: 'echelle', poste: id, echelle: e }, t('Échelle enregistrée : son humeur et son ton la suivent.')); return; }
    if ('jaugeMesurer' in b.dataset) { b.disabled = true; enregistrer({ op: 'jauge_mesurer', poste: id }, t('Mesuré.')); return; }
    if ('jaugeOrigine' in b.dataset) { if (confirm(t("Revenir aux questions « chiffre » d'origine de ce poste ?"))) enregistrer({ op: 'jauge_origine', poste: id }, t("Questions d'origine reprises.")); return; }
    if (b.dataset.valider) enregistrer({ op: 'savoir_valider', id: +b.dataset.valider, texte: b.closest('[data-prop]').querySelector('[data-t]').value }, t("Validé : le poste l'applique dès la prochaine question."));
    else if (b.dataset.refuser) enregistrer({ op: 'savoir_refuser', id: +b.dataset.refuser }, t('Refusé.'));
    else if (b.dataset.retirer) enregistrer({ op: 'savoir_retirer', id: +b.dataset.retirer }, t('Leçon retirée.'));
    else if (b.dataset.revenir) enregistrer({ op: 'savoir_revenir', id: +b.dataset.revenir }, t('Version reprise.'));
    else if (b.dataset.origine) enregistrer({ op: 'fiche_origine', poste: id, champ: b.dataset.origine }, t("Version d'origine reprise."));
    else if (b.dataset.competencesOk) enregistrer({ op: 'fiche', poste: id, champ: 'competences', texte: T.compEcrire(T.lire(b.closest('.zone').querySelector('[data-tab="competences"]'))) }, t("Ce qu'il sait faire : enregistré (nouvelle version de sa fiche)."));
    else if (b.dataset.ficheok) enregistrer({ op: 'fiche', poste: id, champ: b.dataset.ficheok, texte: (b.closest('[data-champ]').querySelector('[data-fiche-t]') || b.closest('[data-champ]').querySelector('textarea')).value }, t('Fiche enregistrée (nouvelle version).'));
    else if (b.id === 'l-ok') enregistrer({ op: 'lecon', poste: id, texte: $('#l-txt').value, partage: $('#l-part').checked }, t('Leçon apprise.'));
    else if ('reviser' in b.dataset) {
      b.disabled = true; b.textContent = t('Troop relit le poste… (30 s à 1 min)');
      if (await enregistrer({ op: 'reviser', poste: id }, t('Formation faite.'))) toast(S.revision ? t('%d proposition(s) à valider.', S.revision) : t('Rien à améliorer pour le moment.'));
      else { b.disabled = false; b.textContent = t('Former maintenant'); }
    }
  });
  $('#corps').addEventListener('change', e => { const x = e.target.closest('[data-partage]'); if (x && posteId()) enregistrer({ op: 'savoir_partage', id: +x.dataset.partage, partage: x.checked }, x.checked ? t('Partagée.') : t('Gardée au siège.')); });

  function rendre() {
    const att = id => M.fo(id).propositions.length, tout = S.postes.reduce((n, p) => n + att(p.id), 0);
    // la bande des postes (en haut, horizontale) : chacun à son humeur mesurée, son score et ses propositions à valider
    $('#bande-postes').innerHTML = `<button data-s="postes" class="bp tous ${section === 'postes' ? 'on' : ''}">${avec(t('Tous les%spostes', ici(0)), '<br>')}${tout ? ` <span class="pastille">${tout}</span>` : ''}</button>`
      + S.postes.map(p => { const m = J.g(p.id).mesure, h = m && m.humeur;
        return `<button data-s="poste:${esc(p.id)}" class="bp ${p.actif ? '' : 'off'} ${posteId() === p.id ? 'on' : ''}" title="${esc(p.nom)}${h ? ' · ' + esc(S.humeurs.bilans[h]) : ''}">
          <span class="av"><img src="${h ? M.humeur(p, h) : '../' + esc(p.portrait)}" alt=""><span class="doux ${h ? 'h' + h : ''}">${esc(h ? J.pct(m.score) : p.actif ? t('à mesurer') : t('inactif'))}</span></span><b>${esc(p.nom)}</b>
          ${att(p.id) ? `<span class="pastille">${att(p.id)}</span>` : ''}</button>`; }).join('');
    { const on = $('#bande-postes .bp.on'); if (on) on.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
    $('#bande-postes').hidden = ['theme', 'accueil', 'bienvenue', 'connexions', 'api'].includes(section);
    // l'assistant reprend à la première étape non faite quand l'adresse n'en nomme pas une ; il est seul sur sa page
    if (section === 'bienvenue' && !BV.ETAPES.includes(onglet)) { onglet = BV.reprise(); adresse(); }
    document.body.classList.toggle('bv-mode', section === 'bienvenue' || section === 'api');   // un assistant, seul sur sa page
    $('#menu [data-s="postes"]').textContent = t('Tous les postes') + (tout ? ` (${tout})` : '');
    $('#menu').hidden = false;
    // l'accès support (revue finale du lot 3, B2) : le même bandeau que l'appli, « Accès support, lecture seule »
    let bandeau = $('#bandeau-support');
    if (S.moi && S.moi.support && !bandeau) {
      bandeau = document.createElement('div'); bandeau.id = 'bandeau-support'; bandeau.className = 'bandeau-support'; bandeau.setAttribute('role', 'status');
      bandeau.textContent = t('Accès support, lecture seule'); document.body.prepend(bandeau);
    }
    if (bandeau) bandeau.hidden = !(S.moi && S.moi.support);
    document.body.classList.toggle('en-support', !!(S.moi && S.moi.support));
    const html = posteId() ? pagePoste(posteId()) : (SECTIONS[section] || SECTIONS.accueil)();
    document.querySelectorAll('#menu button').forEach(b => b.classList.toggle('on', b.dataset.s === section));
    $('#corps').innerHTML = html;
    // l'en-tête de la maquette bo-theme : le nom de la personne, puis « Se déconnecter » en lien souligné (le nom caché sur un téléphone)
    $('#qui').innerHTML = S.moi ? `<span class="qui-nom">${esc(S.moi.nom)}</span>${S.moi.session ? `<button class="lien" id="sortir">${esc(t('Se déconnecter'))}</button>` : ''}` : '';
    // dans l'assistant, l'en-tête n'a que « Plus tard » (« Fermer » une fois la mise en route finie) : retour à l'accueil
    if (section === 'bienvenue') $('#qui').innerHTML = `<button class="lien" id="bv-quitter">${esc(BV.b().fini ? t('Fermer') : t('Plus tard'))}</button>`;
    // « Ajouter une API » : « Quitter » oublie le brouillon (la clé saisie avec), retour aux connexions
    if (section === 'api') $('#qui').innerHTML = `<button class="lien" id="ap-quitter">${esc(t('Quitter'))}</button>`;
    sortie();
    brancher();
  }
  function sortie() {
    const s = $('#sortir'); if (s) s.onclick = async () => { await fetch('../api/connexion.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: '{"op":"deconnexion"}' }); location.reload(); };
    const q = $('#bv-quitter'); if (q) q.onclick = () => aller('accueil');
    const qa = $('#ap-quitter'); if (qa) qa.onclick = () => AP.quitter();
  }

  // la langue de la personne (celle de l'appli : GET ../api/connexion.php la dit, connectée ou non) avant le premier écran
  async function charger() {
    try { const r = await fetch('../api/connexion.php', { headers: { Accept: 'application/json' } }); await I18n.charger((await r.json()).langue); } catch (e) { /* le français */ }
    await TH.charger();
    textesPage();
    try { S = await api(); rendre(); } catch (e) { if (!['connexion', 'refusé'].includes(e.message)) $('#corps').innerHTML = `<div class="alerte">${esc(e.message)}</div>`; }
  }

  $('#menu').addEventListener('click', e => { const b = e.target.closest('[data-s]'); if (!b || !S) return; aller(b.dataset.s + (b.dataset.s.startsWith('poste:') ? '/' + onglet : '')); });
  $('#bande-postes').addEventListener('click', e => { const b = e.target.closest('[data-s]'); if (!b || !S) return; aller(b.dataset.s + (b.dataset.s.startsWith('poste:') ? '/' + onglet : '')); });
  window.addEventListener('hashchange', () => { const [s, o] = lireAdresse(); section = s; onglet = o || 'resume'; if (S) { rendre(); window.scrollTo(0, 0); } });
  charger();
})();
