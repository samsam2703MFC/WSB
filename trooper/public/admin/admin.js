// Troop — le back office (29/11/2026, Sam : « un vrai back office avec qui a accès à quoi, tous les postes et fonctions,
// complet et super paramétrable, avec les humeurs, les danses… »). Une page, ses sections, l'API api/admin.php (le PDG,
// connecté pour de vrai). Chaque changement s'enregistre tout de suite. Chaque poste a sa page et ses onglets
// (#poste:<id>/<onglet>, une entrée par poste dans le rail).
(function () {
  'use strict';
  const $ = s => document.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const euros = v => (v === null || v === undefined || v === '') ? '—' : new Intl.NumberFormat('fr-BE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(+v) + ' €';
  const quand = d => d ? new Date(String(d).replace(' ', 'T')).toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : 'jamais';
  const PACKS = [['D01-tres-tot', 'Très tôt'], ['D02-tot', 'Tôt'], ['D03-midi', 'Midi'], ['D04-apres-midi', 'Après-midi'], ['D05-soir', 'Soir'], ['D06-nuit', 'Nuit']];
  let S = null, [section, onglet = 'resume'] = decodeURIComponent((location.hash || '#acces').slice(1)).split('/');

  function toast(t) { const e = $('#toast'); e.textContent = t; e.classList.add('on'); clearTimeout(toast.t); toast.t = setTimeout(() => e.classList.remove('on'), 2600); }

  async function api(corps) {
    const o = corps ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: JSON.stringify(corps) } : { headers: { Accept: 'application/json' } };
    const r = await fetch('../api/admin.php', o);
    const j = await r.json().catch(() => ({}));
    if (r.status === 401) { connexion(); throw new Error('connexion'); }
    if (r.status === 403) { $('#corps').innerHTML = '<div class="alerte">Le back office est réservé au siège (profil PDG).</div>'; throw new Error('refusé'); }
    if (!r.ok) throw new Error(j.erreur || 'HTTP ' + r.status);
    return j;
  }
  async function enregistrer(corps, msg) {
    try { S = await api(corps); toast(msg || 'Enregistré.'); rendre(); return true; }
    catch (e) { if (e.message !== 'connexion') toast(e.message); return false; }
  }

  // --- la connexion : compte du siège dans l'ERP (ou le mot de passe du siège du cockpit)
  function connexion() {
    $('#menu').hidden = true;
    $('#corps').innerHTML = `<div class="carte connexion"><h1>Back office de Troop</h1><p class="aide">Connecte-toi avec ton compte du siège dans l'ERP (téléphone et mot de passe de l'ERP).</p>
      <form id="cx"><div class="ligne"><label class="champ">Téléphone<input type="tel" id="cx-tel" autocomplete="username" placeholder="+32 470 00 00 00" required></label>
      <label class="champ">Mot de passe<input type="password" id="cx-mdp" autocomplete="current-password" required></label>
      <button class="btn fonce" type="submit">Se connecter</button><span id="cx-err" style="color:var(--alerte);font-size:13px"></span></div></form></div>`;
    $('#cx').onsubmit = async e => {
      e.preventDefault();
      const r = await fetch('../api/connexion.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' },
        body: JSON.stringify({ realm: 'admin', telephone: $('#cx-tel').value, mot_de_passe: $('#cx-mdp').value }) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) { $('#cx-err').textContent = j.erreur || 'Connexion refusée.'; return; }
      $('#menu').hidden = false; charger();
    };
  }

  // --- les sections
  const SECTIONS = {
    acces() {
      const a = S.acces, f = a.fonctions, pr = a.profils;
      const ligne = x => `<tr><td><b>${esc(x.nom)}</b>${x.sensible ? ' <span class="etiq rouge">sensible</span>' : ''}<small>${esc(x.description)}</small></td>
        <td class="c"><input type="checkbox" checked disabled title="Le PDG a tout"></td>
        ${['consultant', 'franchise'].map(p => `<td class="c"><input type="checkbox" data-pf="${p}" data-f="${x.id}" ${pr[p].fonctions.includes(x.id) ? 'checked' : ''}></td>`).join('')}</tr>`;
      return `<h1>Accès</h1><p class="aide">Qui peut faire quoi avec Troop. Le PDG a toujours tout. Chaque personne a un profil ; au profil s'ajoutent ou se retirent des fonctions, personne par personne (section Personnes).</p>
        <div class="carte"><div class="ligne"><label class="interrupteur"><input type="checkbox" id="ouvert" ${a.ouvert ? 'checked' : ''}><b>Ouvrir Troop aux consultants et aux franchisés</b></label></div>
        <p class="aide" style="margin:8px 0 0">${a.ouvert ? 'Ouvert : chacun se connecte avec ses identifiants de l\'ERP (consultant, franchisé, siège). Sans connexion, Troop ne répond à personne.'
          : 'Fermé : Troop ne répond qu\'au siège, comme avant. Ouvrir exige la connexion de tous, toi compris (compte du siège dans l\'ERP).'}</p></div>
        <div class="carte"><h2>Les PDG (accès complet)</h2><p class="aide">Les téléphones des comptes du siège qui ont tout. Ton téléphone doit y rester.</p>
        <div class="ligne"><input type="text" id="pdg-tel" style="flex:1" value="${esc(a.pdg_telephones.join(', '))}" placeholder="+32470…, +32…"><button class="btn" id="pdg-ok">Enregistrer</button></div></div>
        <div class="carte defile"><h2>Fonctions par profil</h2><p class="aide">Cocher ouvre la fonction à tout le profil. Les fonctions « sensibles » touchent aux affaires du siège.</p>
        <table class="grille"><thead><tr><th>Fonction</th><th class="c">PDG</th><th class="c">Consultant</th><th class="c">Franchisé</th></tr></thead><tbody>${f.map(ligne).join('')}</tbody>
        <tfoot><tr><td><b>Budget par jour et par personne</b><small>0 € : Troop ne lui répond pas (pas encore ouvert)</small></td><td class="c"><small>section Budget</small></td>
        ${['consultant', 'franchise'].map(p => `<td class="c"><input type="number" min="0" max="1000" step="0.1" data-budget="${p}" value="${esc(pr[p].budget)}"> €</td>`).join('')}</tr></tfoot></table></div>`;
    },
    personnes() {
      const l = S.acces.personnes;
      const ligne = p => `<tr><td><b>${esc(p.nom)}</b><small>${esc(p.telephone)}${p.note ? ' · ' + esc(p.note) : ''}</small></td>
        <td><span class="etiq ${p.profil === 'pdg' ? 'pdg' : ''}">${esc(S.acces.noms_profils[p.profil] || p.profil)}</span></td>
        <td>${p.magasins.length ? esc(p.magasins.slice(0, 3).map(m => m.nom).join(', ')) + (p.magasins.length > 3 ? ` +${p.magasins.length - 3}` : '') : '<small>—</small>'}</td>
        <td><small>${p.fonctions.length} fonction(s)${p.plus.length ? ' · +' + p.plus.length : ''}${p.moins.length ? ' · −' + p.moins.length : ''}</small></td>
        <td>${p.profil === 'pdg' ? '<small>budget du PDG</small>' : euros(p.depense) + ' <small>sur ' + euros(p.budget_effectif) + (p.budget === null ? ' (profil)' : '') + '</small>'}</td>
        <td>${p.actif ? '<span class="etiq vert">actif</span>' : '<span class="etiq rouge">suspendu</span>'}<small>${quand(p.derniere)}</small></td>
        <td><button class="btn petit" data-edit="${p.id}">Modifier</button></td></tr>`;
      return `<h1>Personnes</h1><p class="aide">Elles apparaissent ici à leur première connexion (identifiants de l'ERP) ; tu peux aussi les ajouter d'avance. Leurs magasins viennent de l'ERP ; tu peux les restreindre.</p>
        <div class="ligne" style="margin-bottom:12px"><button class="btn fonce" data-edit="0">Ajouter une personne</button></div>
        <div class="carte defile">${l.length ? `<table class="grille"><thead><tr><th>Nom</th><th>Profil</th><th>Magasins</th><th>Fonctions</th><th>Dépensé aujourd'hui</th><th>État · dernière connexion</th><th></th></tr></thead><tbody>${l.map(ligne).join('')}</tbody></table>`
          : '<p class="vide">Personne pour le moment.</p>'}</div>`;
    },
    budget() {
      const b = S.acces.budget;
      return `<h1>Budget</h1><p class="aide">En euros par jour (comptés 1 € = 1 $ par prudence). Au plafond, Troop se tait jusqu'à minuit pour la personne concernée.</p>
        <div class="tuiles" style="margin-bottom:14px">
          <div class="tuile"><small class="aide">Le PDG aujourd'hui</small><div class="chiffre">${euros(b.depense_pdg)} <small>sur ${euros(b.pdg)}</small></div></div>
          <div class="tuile"><small class="aide">Consultants et franchisés</small><div class="chiffre">${euros(b.depense_reseau)} <small>sur ${euros(b.reseau)}</small></div></div></div>
        <div class="carte"><div class="ligne">
          <label class="champ">Plafond du PDG (€/jour, 0 = sans limite)<input type="number" min="0" step="0.5" id="b-pdg" value="${esc(b.pdg)}"></label>
          <label class="champ">Analyse complète et audit (€ par analyse)<input type="number" min="0" step="1" id="b-audit" value="${esc(b.audit)}"></label>
          <label class="champ">Tout le réseau ensemble (€/jour, 0 = fermé)<input type="number" min="0" step="0.5" id="b-reseau" value="${esc(b.reseau)}"></label>
          <button class="btn fonce" id="b-ok">Enregistrer</button></div>
          <p class="aide" style="margin:10px 0 0">Par personne : le budget de son profil (section Accès), ou le sien (section Personnes). Il faut les deux : le sien et celui du réseau.</p></div>`;
    },
    postes() {
      const attente = Object.values(S.formation || {}).reduce((n, f) => n + f.propositions.length, 0);
      return `<h1>Postes</h1><p class="aide">Les six métiers de Troop : quand une question est pour l'un d'eux, c'est lui qui répond et rend compte. Vide = le texte d'origine. Les mots-clés font deviner le poste dès la question.</p>
        <div class="carte"><div class="ligne"><b>Formation continue</b><span class="aide" style="margin:0">Chaque poste a sa fiche (mission, KPI, méthode, règles, vision…) et ce qu'il a appris. Troop propose une leçon quand tu le corriges ; « Former le poste » relit ses réponses et propose des améliorations. Rien ne change sans toi.</span></div>
          <div class="ligne"><label class="interrupteur"><input type="checkbox" id="f-auto" ${S.formation_auto ? 'checked' : ''}>Valider seules les leçons que Troop tire de tes corrections</label>
          <span class="esp"></span>${attente ? `<span class="etiq rouge">${attente} proposition(s) à valider</span>` : '<span class="etiq vert">rien à valider</span>'}</div></div>
        <div class="postes">${S.postes.map(p => { const f = (S.formation || {})[p.id] || { propositions: [], lecons: [], version: 0, questions: 0 }; return `<div class="carte poste" data-poste="${p.id}"><img src="../${esc(p.portrait)}" alt="">
          <div class="champs"><div class="cinq" title="Ses 5 humeurs">${[1, 2, 3, 4, 5].map(n => `<img src="../metiers/trooper_M04-direction_${esc(p.code)}_${esc(p.id)}_H${n}-${esc(S.humeurs.slugs[n])}.svg" alt="H${n} ${esc(S.humeurs.bilans[n])}" title="H${n} · ${esc(S.humeurs.bilans[n])} : ${esc((f.fiche || {})['humeur_' + n] || '')}" loading="lazy">`).join('')}</div>
          <div class="ligne"><input type="text" data-k="nom" value="${esc(p.nom)}" placeholder="${esc(p.defaut.nom)}" style="flex:1;font-weight:600">
            <label class="interrupteur"><input type="checkbox" data-k="actif" ${p.actif ? 'checked' : ''}></label></div>
          <label>Prend les questions sur<textarea data-k="prend" placeholder="${esc(p.defaut.prend)}">${esc(p.prend === p.defaut.prend ? '' : p.prend)}</textarea></label>
          <label>Lit<textarea data-k="lit" placeholder="${esc(p.defaut.lit)}">${esc(p.lit === p.defaut.lit ? '' : p.lit)}</textarea></label>
          <label>Rend compte de<textarea data-k="compte" placeholder="${esc(p.defaut.compte)}">${esc(p.compte === p.defaut.compte ? '' : p.compte)}</textarea></label>
          <label>Son échelle (très content → pas content du tout)<textarea data-k="echelle" placeholder="${esc(p.defaut.echelle)}">${esc(p.echelle === p.defaut.echelle ? '' : p.echelle)}</textarea></label>
          <label>Mots-clés en plus (séparés par des virgules)<input type="text" data-k="mots" value="${esc(p.mots)}" placeholder="ex. inventaire, stock"></label>
          <div class="ligne"><small class="aide" style="margin:0">v${f.version} · ${f.lecons.length} leçon(s) · ${f.questions} réponse(s)</small><span class="esp"></span>
            <button class="btn petit" data-aller="poste:${p.id}/savoir" title="Ce qu'il sait faire">${T.compLire((f.fiche || {}).competences).length} savoir-faire ›</button>
            <button class="btn petit ${f.propositions.length ? 'fonce' : ''}" data-aller="poste:${p.id}/${f.propositions.length ? 'formation' : 'resume'}">Sa page${f.propositions.length ? ` (${f.propositions.length} à valider)` : ''} ›</button>
            <button class="btn petit" data-poste-ok="${p.id}">Enregistrer</button></div></div></div>`; }).join('')}</div>
        ${M.savoirTous()}`;
    },
    humeurs() {
      const h = S.humeurs, p = S.parametres;
      const curseur = (k, nom) => `<div class="curseur"><span>${nom}</span><input type="range" min="0" max="100" data-par="${k}" value="${esc(p[k] ?? 50)}"><b data-val="${k}">${esc(p[k] ?? 50)}</b></div>`;
      return `<h1>Humeurs</h1><p class="aide">Le bilan d'un poste, de très content (H1) à pas content du tout (H5) : leurs noms à l'écran, et le caractère de Troop.</p>
        <div class="carte"><h2>Les cinq bilans</h2><div class="humeurs">${[1, 2, 3, 4, 5].map(n => `<div class="humeur"><img src="../metiers/trooper_M04-direction_MET-21_assistant-direction_H${n}-${h.slugs[n]}.svg" alt="">
          <small class="aide">H${n}</small><input type="text" data-bilan="${n}" value="${esc(h.bilans[n])}"></div>`).join('')}</div>
          <div class="ligne" style="margin-top:12px"><label class="interrupteur"><input type="checkbox" id="crier" ${h.crier ? 'checked' : ''}>Troop crie quand quelque chose ne va pas</label><span class="esp"></span><button class="btn" id="h-ok">Enregistrer</button></div></div>
        <div class="carte"><h2>Caractère</h2><p class="aide">Les curseurs de sa table (une nouvelle version à chaque changement ; les conversations en cours l'apprennent).</p>
          ${curseur('humour', 'Humour')}${curseur('franchise', 'Franchise')}${curseur('concision', 'Concision')}${curseur('autonomie', 'Autonomie')}</div>
        <div class="carte"><div class="ligne"><h2 style="margin:0">Le score de chaque poste</h2><span class="esp"></span><button class="btn petit fonce" id="jauges-mesurer">Mesurer tous les postes</button></div>
          <p class="aide" style="margin:4px 0 8px">Ses questions pondérées, leur score en % de l'objectif (100 % = le normal = H3), son humeur et son ton. Chaque poste se règle sur sa page (onglets Questions et contrôles, Ses 5 humeurs).</p>
          <div class="defile"><table class="grille indic-tab"><thead><tr><th>Poste</th><th class="c">Chiffres</th><th class="c">Oui / non</th><th class="c">Dans le rapport</th><th class="c">Score</th><th class="c">Humeur</th><th>Son ton</th></tr></thead><tbody>
          ${S.postes.map(p => { const qs = J.questions(p), m = J.g(p.id).mesure, n = so => qs.filter(x => x.sorte === so).length;
            return `<tr><td><button class="btn petit" data-aller="poste:${p.id}/questions">${esc(p.nom)} ›</button></td><td class="c">${n('chiffre')}</td><td class="c">${n('ouinon')}</td><td class="c">${n('rapport')}</td>
              <td class="c"><b>${m ? J.pct(m.score) : '—'}</b></td><td class="c">${J.hb(m && m.humeur)}</td><td><small>${m && m.ton ? esc(m.ton) : ''}</small></td></tr>`; }).join('')}</tbody></table></div></div>`;
    },
    danses() {
      const d = S.danse, h = new Date().getHours();
      const p = (h >= 5 && h < 7 ? PACKS[0] : h < 11 && h >= 7 ? PACKS[1] : h >= 11 && h < 14 ? PACKS[2] : h >= 14 && h < 18 ? PACKS[3] : h >= 18 && h < 22 ? PACKS[4] : PACKS[5]);
      S.pack = S.pack || p[0];
      return `<h1>Danses</h1><p class="aide">Au-delà du seuil de l'objectif du jour du réseau, Troop danse en plein écran, puis revient.</p>
        <div class="carte"><div class="ligne"><label class="interrupteur"><input type="checkbox" id="d-actif" ${d.actif ? 'checked' : ''}><b>Troop danse</b></label>
          <label class="interrupteur"><input type="checkbox" id="d-ouv" ${d.ouverture ? 'checked' : ''}>à l'ouverture</label>
          <label class="interrupteur"><input type="checkbox" id="d-salut" ${d.salut ? 'checked' : ''}>quand on le salue</label></div>
          <div class="ligne"><label class="champ">Seuil (% de l'objectif)<input type="number" id="d-seuil" min="50" max="300" value="${d.seuil}"></label>
          <label class="champ">Durée (secondes)<input type="number" id="d-duree" min="2" max="30" value="${d.duree}"></label>
          <label class="champ large">Texte sous le chiffre<input type="text" id="d-texte" value="${esc(d.texte)}" maxlength="60"></label>
          <button class="btn fonce" id="d-ok">Enregistrer</button></div></div>
        <div class="carte"><div class="ligne" style="margin-bottom:10px"><h2 style="margin:0">Les danses permises</h2><span class="esp"></span>
          <select id="d-pack">${PACKS.map(([k, n]) => `<option value="${k}" ${k === S.pack ? 'selected' : ''}>${n}</option>`).join('')}</select></div>
          <p class="aide">Clique une danse pour la permettre ou non. Le moment de la journée choisit le décor ; ici, un aperçu.</p>
          <div class="danses">${S.danses.map(x => { const [n, nom] = x.split('_'); return `<div class="danse ${d.danses.includes(x) ? '' : 'off'}" data-danse="${x}">
            <img src="../danses/trooper_${S.pack}_DNS-${n}_${nom}.svg" alt="" loading="lazy"><span><input type="checkbox" ${d.danses.includes(x) ? 'checked' : ''} tabindex="-1">${esc(nom)}</span></div>`; }).join('')}</div></div>`;
    },
    rapports() {
      return `<div class="ligne" style="margin-bottom:4px"><h1 style="margin:0">Rapports</h1><span class="esp"></span><button class="btn fonce" id="rap-tous">Faire tous les rapports maintenant</button></div><p class="aide">Chaque poste rend compte à son rythme : il lit les vraies données, suit sa fiche (KPI, méthode, ses 5 humeurs) et joint un graphique si c'est utile. Le rapport arrive dans l'onglet Questions de Troop, avec le portrait du poste à son humeur. Au-delà de 70 % de ton budget du jour, le rapport attend le créneau suivant.</p>
        ${M.matrice()}
        <div class="rapports-grille">${S.postes.filter(p => p.actif).map(p => { const n = M.ctrlsDe(p.id).length; return `<div class="carte" data-rap="${p.id}"><div class="ligne" style="align-items:flex-start"><img src="../${esc(p.portrait)}" alt="" style="width:56px">
          <div style="flex:1;min-width:240px"><div class="ligne"><b>${esc(p.nom)}</b><span class="esp"></span><button class="btn petit" data-aller="poste:${p.id}/rapport">Sa page ›</button></div>${M.rythme(p)}
            <details class="zone" style="margin-top:10px" ${n ? 'open' : ''}><summary class="aide">Contrôles automatiques (${n}) : une API, un oui / non, une notification ou un SMS</summary>${M.ctrls(p)}</details>
            <details class="zone"><summary class="aide">Le rapport du cockpit qu'il reprend : ses KPI (${S.rapports[p.id].blocs.length} bloc(s))</summary>${M.blocs(p)}</details>
            <details><summary class="aide">Les appels à l'API que génère son rapport (${(S.rapports[p.id].appels || []).length})</summary>${M.appels(p)}</details>
            <details class="zone"><summary class="aide">Ses points de contrôle (oui / non, magasin par magasin)${M.modifie(p.id, 'controles') ? ' <span class="etiq vert">modifié</span>' : ''}</summary>${M.points(p)}</details>
            <details class="zone"><summary class="aide">Son rapport : ce qu'il contient${M.modifie(p.id, 'rapport') ? ' <span class="etiq vert">modifié</span>' : ''}</summary>${M.modele(p)}</details>
            ${M.derniers(p, 3)}</div></div></div>`; }).join('')}</div>`;
    },
    activite() {
      const a = S.activite || [];
      return `<h1>Activité</h1><p class="aide">Les dernières questions des consultants et des franchisés.</p>
        <div class="carte defile">${a.length ? `<table class="grille"><thead><tr><th>Quand</th><th>Qui</th><th>Question</th><th>État</th></tr></thead><tbody>${a.map(q => `<tr><td>${quand(q.cree)}</td>
          <td>${esc(q.nom)} <small>${esc(S.acces.noms_profils[q.profil] || q.profil)}</small></td><td>${esc(String(q.texte).slice(0, 160))}</td><td><small>${esc(q.statut)}</small></td></tr>`).join('')}</tbody></table>`
          : '<p class="vide">Aucune question pour le moment.</p>'}</div>`;
    },
  };


  // --- les morceaux d'un poste, partagés par sa page et les vues d'ensemble (Postes, Rapports)
  const JOURS = ['', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
  const SOURCES = { pdg: 'toi', troop: 'Troop (ta correction)', revision: 'formation du poste' };
  const T = {
    ctrlLire: t => String(t || '').split('\n').map(l => l.trim()).filter(Boolean).map(l => { l = l.replace(/^[-•*]\s*/, ''); const i = l.lastIndexOf('→'); return i < 0 ? [l, ''] : [l.slice(0, i).trim(), l.slice(i + 1).trim()]; }),
    ctrlEcrire: rows => rows.filter(([q]) => q.trim()).map(([q, src]) => '- ' + q.trim() + (src.trim() ? ' → ' + src.trim() : '')).join('\n'),
    rapLire(t) {
      const o = { tete: [], lignes: [], graphique: [], notes: [] };
      String(t || '').split('\n').map(l => l.trim()).filter(Boolean).forEach(l => {
        const m = l.match(/^\d+[.)]\s*(.*)$/);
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
    ligneComp: (n, a, b, c) => `<tr><td class="n">${n}</td>${[[a, 'ex. Créer un post suivant le design system', 46], [b, 'ex. design_system_visuels, preparer_post_facebook', 40], [c, 'ex. couleurs et gabarit du design system, photo réelle', 46]].map(([v, ph, w]) => `<td><textarea data-c rows="${Math.max(2, Math.ceil(String(v).length / w))}" placeholder="${esc(ph)}">${esc(v)}</textarea></td>`).join('')}<td class="n"><button class="btn petit" data-ligne-moins title="Retirer">✕</button></td></tr>`,
    ligneCtrl: (n, q, src) => `<tr><td class="n">${n}</td><td><textarea data-c rows="${Math.max(1, Math.ceil(String(q).length / 60))}" placeholder="La question, oui / non">${esc(q)}</textarea></td><td><textarea data-c rows="${Math.max(1, Math.ceil(String(src).length / 30))}" placeholder="/route ou onglet">${esc(src)}</textarea></td><td class="n"><button class="btn petit" data-ligne-moins title="Retirer">✕</button></td></tr>`,
    ligneSection: (n, t, c) => `<tr><td class="n">${n}</td><td><input type="text" data-c value="${esc(t)}" placeholder="(sans titre)"></td><td><textarea data-c rows="${Math.max(2, Math.ceil(String(c).length / 62))}">${esc(c)}</textarea></td><td class="n"><button class="btn petit" data-ligne-moins title="Retirer">✕</button></td></tr>`,
  };
  // --- les QUESTIONS de chaque poste (29/11/2026, Sam : « l'humeur dépend du % de l'objectif : normal est H3 ; chaque demande
  // est pondérée pour avoir en dessous un chiffre qui détermine l'humeur du poste », « contrôles et rapport à fusionner dans
  // un tableau, avec un très bien construit wizard pour créer les questions et pondérer les réponses », « H1 de 90 à 95 : deux
  // variables, avec le ton qui va avec »). Trois sortes : un chiffre (comparé à un objectif), oui / non (un contrôle
  // automatique, avec ses alertes), dans son rapport (le poste répond). Mêmes calculs que src/jauges.php.
  const J = {
    nb: v => v === null || v === undefined || v === '' ? '—' : new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 2 }).format(+v),
    pct: v => v === null || v === undefined ? '—' : J.nb(v) + ' %',
    g: id => (S.jauges || {})[id] || { lignes: [], defaut: [], echelle: {}, ctrl: {}, mesure: null },
    hb: n => n ? `<span class="hb h${n}" title="${esc(S.humeurs.bilans[n])}">H${n}</span>` : '<span class="hb">—</span>',
    u: j => j && j.unite ? ' ' + j.unite : '',
    SORTES: { chiffre: ['Un chiffre', 'une API comparée à un objectif'], ouinon: ['Oui / non', 'magasin par magasin, avec alerte'], rapport: ['Dans son rapport', 'le poste répond ✅ / ❌ / ❓'] },
    borne: x => x.de === null && x.a === null ? 'tout' : x.de === null ? `< ${J.nb(x.a)} %` : x.a === null ? `≥ ${J.nb(x.de)} %` : `${J.nb(x.de)} – ${J.nb(x.a)} %`,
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
      if (c.source === 'objectif') return '<b>Objectif du jour</b><small>Projection de fin de journée ÷ objectif du jour du réseau (cockpit : réalisé + ce que les heures restantes rapportent d\'habitude)</small>';
      return `<code>GET ${esc(c.source === 'social' ? '/social' : '/api/cockpit')}${esc(c.chemin)}</code><small>${c.liste ? `liste « ${esc(c.liste)} » par magasin (${esc(c.groupe)})${c.filtre ? ', filtre ' + esc(c.filtre) : ''} · lit ${esc(c.champ === '#' ? 'combien de lignes' : c.champ)}` : 'lit ' + esc(c.champ || '(la réponse)')}</small>`;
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
      if (!m) return '<span class="aide" style="margin:0">pas encore mesuré</span>';
      return m.humeur ? `${J.hb(m.humeur)} <b>${J.pct(m.score)}</b> de l'objectif · ${esc(S.humeurs.bilans[m.humeur])} <small class="aide" style="display:inline">(${quand(m.le)})</small>` : '<span class="etiq rouge">aucune réponse lisible</span>';
    },
    // le tableau : une ligne par question, le score pondéré en bas
    tableau(p) {
      const g = J.g(p.id), m = g.mesure, qs = J.questions(p), total = qs.reduce((a, x) => a + (x.poids || 0), 0);
      const ligne = (x, i) => {
        const me = J.mesure(p.id, x.cle); let dem = '', obj = '', rep = '', alerte = '<small>—</small>';
        if (x.sorte === 'chiffre') { const j = x.item; dem = J.demande(j) + (j.op ? `<div class="op-b"><b>${esc(S.jauge_ops[j.op])}</b>, où B =</div>${J.demande(j.b)}` : '');
          obj = `${J.nb(j.haut)}${esc(J.u(j))}</td><td class="c">${J.nb(j.bas)}${esc(J.u(j))}`; rep = !me ? '<small class="aide">pas mesuré</small>' : me.erreur ? `<span class="etiq rouge" title="${esc(me.erreur)}">❓ illisible</span>` : `<b>${J.nb(me.valeur)}</b>${esc(J.u(j))}`; }
        else if (x.sorte === 'ouinon') { const c = x.item; dem = `<code>GET ${esc(c.source === 'social' ? '/social' : '/api/cockpit')}${esc(c.chemin)}</code><small>oui si ${esc(c.champ || '(la réponse)')} ${esc(c.operateur)} ${esc(c.valeur)}${c.liste ? ' · liste « ' + esc(c.liste) + ' »' : ''}</small>`;
          obj = `${J.nb(x.pd.haut)} %<small>des magasins oui</small></td><td class="c">${J.nb(x.pd.bas)} %<small>des magasins oui</small>`; rep = !c.actif ? '<span class="etiq">inactif</span>' : !me ? '<small class="aide">pas mesuré</small>' : me.erreur && me.pct === null ? `<span class="etiq rouge" title="${esc(me.erreur)}">❓</span>` : `✅ ${me.oui} · ❌ ${me.non}${me.nsp ? ' · ❓ ' + me.nsp : ''}`;
          alerte = `<small>${esc(S.ctrl.actions[c.si_non_action] || '')} si non${c.si_oui_action !== 'rien' ? ', ' + esc(S.ctrl.actions[c.si_oui_action]) + ' si oui' : ''}${c.heure ? ' · ' + esc(c.heure) : ' · avec le rapport'}</small>`; }
        else { dem = `<small>${esc(x.item.src || '—')}</small>`; obj = '<small>✅ attendu</small></td><td class="c"><small>—</small>'; rep = '<small class="aide">le poste répond dans son rapport</small>'; }
        const pc = me && me.pct !== null && me.pct !== undefined ? `<b>${J.pct(me.pct)}</b> ${J.hb(J.humeurDe(g.echelle, me.pct))}` : '—';
        return `<tr><td class="n">${i + 1}</td><td><b>${esc(x.q)}</b></td><td><span class="sorte s-${x.sorte}">${J.SORTES[x.sorte][0]}</span></td><td>${dem}</td><td class="c">${obj}</td>
          <td class="c">${x.poids === null ? '<small>—</small>' : `<b>${total ? J.nb(Math.round(x.poids / total * 1000) / 10) : 0} %</b><small>du score</small>`}</td><td class="c">${rep}</td><td class="c">${pc}</td><td>${alerte}</td>
          <td class="actions">${x.sorte !== 'rapport' ? `<button class="btn petit" data-q-test="${esc(x.cle)}">Tester la réponse</button>` : ''}<button class="btn petit" data-q-edit="${esc(x.cle)}">Modifier</button></td></tr>`;
      };
      const differe = JSON.stringify(g.lignes.map(({ valeurs, ...x }) => x)) !== JSON.stringify(g.defaut);
      return `<div class="carte"><div class="ligne"><h2 style="margin:0">Ses questions : ses contrôles et son rapport</h2><span class="esp"></span><span>Score : ${J.resume(p.id)}</span></div>
        <p class="aide" style="margin:6px 0 10px">Chaque question, sa demande à la bibliothèque d'API, son point haut (H1) et son point bas (H5), et sa part du score (en %, le total fait 100 %). Le normal (H3, 100 %) est le milieu des points ; chaque réponse devient un % de l'objectif (point haut = 115 %, point bas = 85 %) ; la moyenne pondérée, en bas, donne l'humeur du poste par son échelle (onglet Ses 5 humeurs) : 100 % = le normal = H3. Les questions « dans son rapport », le poste y répond sans poids.</p>
        ${qs.length ? `<div class="defile"><table class="grille indic-tab q-tab"><thead><tr><th class="n">#</th><th>La question</th><th>Sorte</th><th>Demande à l'API</th><th class="c">Point haut<small>H1, très content</small></th><th class="c">Point bas<small>H5, pas content du tout</small></th><th class="c">Part du score</th><th class="c">Réponse</th><th class="c">% de l'objectif</th><th>Alerte</th><th></th></tr></thead>
          <tbody>${qs.map(ligne).join('')}</tbody>
          <tfoot><tr><td></td><td colspan="5"><b>Score pondéré du poste</b><small>Σ (part × % de l'objectif) ÷ Σ parts</small></td><td class="c"><b>${total ? '100 %' : '—'}</b></td><td></td>
            <td class="c">${m && m.score !== null ? `<b class="score">${J.pct(m.score)}</b> ${J.hb(m.humeur)}` : '—'}</td><td colspan="2"><small>${m && m.ton ? esc(m.ton) : ''}</small></td></tr></tfoot></table></div>`
          : '<p class="vide">Aucune question : crée la première avec l\'assistant.</p>'}
        <div class="ligne" style="margin-top:10px"><button class="btn fonce" data-q-new>+ Nouvelle question (assistant)</button><span class="esp"></span>
          ${differe ? '<button class="btn petit" data-jauge-origine>Chiffres d\'origine</button>' : ''}<button class="btn petit" data-jauge-mesurer>Mesurer maintenant</button></div></div>`;
    },
    // magasin par magasin : le % de l'objectif de chaque question en liste, et le score du magasin ; le plus bas en haut
    magasins(p) {
      const g = J.g(p.id), m = g.mesure; if (!m || !m.magasins || !m.magasins.length) return '';
      const qs = J.questions(p).filter(x => { const me = J.mesure(p.id, x.cle); return me && me.magasins && me.magasins.length && x.poids; });
      const cell = (x, nom) => { const g2 = (J.mesure(p.id, x.cle).magasins || []).find(y => y.magasin === nom); return g2 ? `<td class="c cell-h h${J.humeurDe(g.echelle, g2.pct)}">${J.pct(g2.pct)}<small>${x.sorte === 'ouinon' ? (g2.valeur ? '✅ oui' : '❌ non') : J.nb(g2.valeur) + esc(J.u(x.item))}</small></td>` : '<td class="c">—</td>'; };
      return `<div class="carte"><h2>Magasin par magasin</h2><p class="aide" style="margin:2px 0 8px">Chaque case : le % de l'objectif du magasin (et sa réponse) ; à droite, son score pondéré et son humeur. Le magasin le plus bas en haut.</p>
        <div class="defile"><table class="grille mag-tab"><thead><tr><th>Magasin</th>${qs.map(x => `<th class="c">${esc(x.q)}<small>poids ${x.poids}</small></th>`).join('')}<th class="c">Score</th><th class="c">Humeur</th></tr></thead>
        <tbody>${m.magasins.map(s => `<tr><td><b>${esc(s.magasin)}</b></td>${qs.map(x => cell(x, s.magasin)).join('')}<td class="c"><b>${J.pct(s.score)}</b></td><td class="c">${J.hb(s.humeur)}</td></tr>`).join('')}</tbody>
        <tfoot><tr><td><b>Réseau</b></td>${qs.map(x => `<td class="c">${J.pct(J.mesure(p.id, x.cle).pct)}</td>`).join('')}<td class="c"><b>${J.pct(m.score)}</b></td><td class="c">${J.hb(m.humeur)}</td></tr></tfoot></table></div></div>`;
    },
    tiroir(p, cle) { W.ouvrir(p, cle); },
    // la vue côte à côte (29/11/2026, Sam : « fais un mock-up », puis, la maquette B : « un à côté de l'autre ») :
    // 1. ses questions → 2. le scoring (et la jauge de son échelle) → 3. son humeur, son ton et ses magasins
    coteACote(p) {
      const g = J.g(p.id), m = g.mesure, e = g.echelle, qs = J.questions(p), h = m && m.humeur, sc = m ? m.score : null;
      const carte = x => { const me = J.mesure(p.id, x.cle), pc = me && me.pct !== null && me.pct !== undefined ? me.pct : null;
        let det = '';
        if (x.sorte === 'chiffre') det = `réponse ${me && me.valeur !== null ? J.nb(me.valeur) + esc(J.u(x.item)) : '—'} · points ${J.nb(x.item.haut)} → ${J.nb(x.item.bas)} · poids ${x.poids}`;
        else if (x.sorte === 'ouinon') det = `${me ? `${me.oui} oui sur ${me.oui + me.non}` : (x.item.actif ? 'pas mesuré' : 'inactif')} · points ${J.nb(x.pd.haut)} → ${J.nb(x.pd.bas)} % · poids ${x.poids}`;
        else det = 'hors du score';
        return `<div class="q-carte ${x.sorte === 'rapport' ? 'pale' : ''}"><b>${esc(x.q)}</b><span class="pc">${x.sorte === 'rapport' ? '<small>rapport</small>' : pc !== null ? `${J.pct(pc)} ${J.hb(J.humeurDe(e, pc))}` : '—'}</span>
          <small><span class="sorte s-${x.sorte}">${J.SORTES[x.sorte][0]}</span> ${det}</small></div>`; };
      const ps = qs.map(x => ({ x, me: J.mesure(p.id, x.cle) })).filter(({ x, me }) => x.poids > 0 && me && me.pct !== null && me.pct !== undefined);
      const sp = ps.reduce((a, { x }) => a + x.poids, 0), sc2 = ps.reduce((a, { x, me }) => a + x.poids * me.pct, 0);
      // la jauge : l'échelle du poste, de 0 à 150 %
      const pos = v => Math.max(0, Math.min(100, v / 150 * 100));
      const zones = [5, 4, 3, 2, 1].map(n => { const de = e[n].de === null ? 0 : e[n].de, a = e[n].a === null ? 150 : e[n].a; return { n, l: pos(de), w: Math.max(0, pos(a) - pos(de)) }; });
      const reperes = [...new Set([0, ...[1, 2, 3, 4, 5].flatMap(n => [e[n].de, e[n].a]).filter(v => v !== null && v > 0 && v < 150), 150])].sort((a, b) => a - b);
      return `<div class="cote">
        <div class="b-col"><h2 class="b-h"><span class="num">1</span>Ses questions<button class="btn petit" data-onglet="questions" style="margin-left:auto">Le tableau ›</button></h2>
          ${qs.length ? qs.map(carte).join('') : '<p class="vide">Aucune question.</p>'}<button class="btn petit fonce" data-q-new style="margin-top:4px">+ Nouvelle question (assistant)</button></div>
        <div class="b-fleche">→</div>
        <div class="b-col"><h2 class="b-h"><span class="num">2</span>Le scoring<button class="btn petit" data-jauge-mesurer style="margin-left:auto">Mesurer</button></h2>
          ${ps.length ? `<table class="grille"><tbody>${ps.map(({ x, me }) => `<tr><td><small style="display:inline">${esc(x.q.length > 42 ? x.q.slice(0, 40) + '…' : x.q)}</small></td><td class="c" style="white-space:nowrap">${J.pct(me.pct)} × ${x.poids}</td><td class="c"><b>${J.nb(Math.round(x.poids * me.pct * 10) / 10)}</b></td></tr>`).join('')}</tbody></table>
            <div class="somme"><span>Σ ${J.nb(Math.round(sc2 * 10) / 10)} ÷ Σ poids ${sp}</span><span class="score-g h${h || 3}">${J.pct(sc)}</span></div>` : `<p class="vide">${m ? 'Aucune réponse lisible.' : 'Pas encore mesuré : « Mesurer ».'}</p>`}
          <div class="jauge">${zones.map(z => `<div class="z${z.n}" style="left:${z.l}%;width:${z.w}%">${z.w > 9 ? 'H' + z.n : ''}</div>`).join('')}${sc !== null && sc !== undefined ? `<div class="curseur-j" style="left:${pos(sc)}%">${J.pct(sc)}</div>` : ''}</div>
          <div class="echelle-l">${reperes.map(v => `<span style="left:${pos(v)}%">${J.nb(v)}${v === 0 || v === 150 ? ' %' : ''}</span>`).join('')}</div>
          <p class="aide" style="margin:8px 0 0">Le normal = 100 % = H3. Une réponse au point haut vaut 115 %, au point bas 85 %.</p></div>
        <div class="b-fleche">→</div>
        <div class="b-col" style="text-align:center"><h2 class="b-h"><span class="num">3</span>Son humeur, son ton<button class="btn petit" data-onglet="humeurs" style="margin-left:auto">L'échelle ›</button></h2>
          <img src="${M.humeur(p, h || 3)}" alt="" class="portrait-g h${h || 3}">
          <div style="margin:10px 0">${h ? `${J.hb(h)} <b style="font-size:17px">${esc(S.humeurs.bilans[h])}</b>` : '<span class="aide" style="margin:0">pas encore de score</span>'}</div>
          ${h ? `<div class="ton h${h}">${esc(e[h].ton)}</div>` : ''}
          ${m && m.magasins && m.magasins.length ? `<div class="mags">${m.magasins.map(x => `<div class="mag">${J.hb(x.humeur)}<b>${esc(x.magasin)}</b><span class="p">${J.pct(x.score)}</span></div>`).join('')}</div>` : ''}</div>
      </div>`;
    },
    // l'ordre des choses, en tête des trois onglets : 1. les questions → 2. le scoring → 3. l'humeur et le ton
    chaine(p, ici) {
      const g = J.g(p.id), m = g.mesure, qs = J.questions(p), n = so => qs.filter(x => x.sorte === so).length;
      const et = (k, t, sous, o) => `<button class="maillon ${ici === k ? 'on' : ''}" data-onglet="${o}"><span>${k}</span><b>${t}</b><small>${sous}</small></button>`;
      return `<div class="chaine">${et(1, 'Questions et contrôles', `${n('chiffre')} chiffre(s) · ${n('ouinon')} oui / non · ${n('rapport')} dans le rapport`, 'questions')}<span class="fleche">→</span>
        ${et(2, 'Scoring', m && m.score !== null ? `${J.pct(m.score)} de l'objectif` : 'pas encore mesuré', 'scoring')}<span class="fleche">→</span>
        ${et(3, 'Humeur et ton', m && m.humeur ? `H${m.humeur} · ${esc(S.humeurs.bilans[m.humeur])}` : '—', 'humeurs')}</div>`;
    },
  };

  // --- « Tester la réponse » (29/11/2026, Sam : « rajouter un bouton : tester la réponse ») : la question du tableau est
  // posée tout de suite à l'API, rien n'est enregistré ; la réponse s'affiche sous sa ligne (% de l'objectif, humeur, magasins)
  async function testerQuestion(p, cle, b) {
    const [t, id] = cle.split(':'), g = J.g(p.id), e = g.echelle, tr = b.closest('tr');
    document.querySelectorAll('.q-essai').forEach(x => x.remove());
    b.disabled = true; const avant = b.textContent; b.textContent = 'Test…';
    let html = '';
    try {
      if (t === 'j') {
        const j = g.lignes.find(x => x.id === id), r = await api({ op: 'jauge_essai', poste: p.id, jauge: { ...j, valeurs: undefined } }); S = r;
        const m = r.jauge_essai.mesure, u = J.u(j);
        html = m.erreur && m.valeur === null ? `<span class="etiq rouge">❓ ${esc(m.erreur)}</span>`
          : `Réponse : <b>${J.nb(m.valeur)}${esc(u)}</b> → <b>${J.pct(m.pct)}</b> de l'objectif → ${J.hb(J.humeurDe(e, m.pct))} ${esc(S.humeurs.bilans[J.humeurDe(e, m.pct)])}`
            + (m.magasins.length ? `<table class="grille"><thead><tr><th>Magasin</th><th class="c">Réponse</th><th class="c">% de l'objectif</th><th class="c">Humeur</th></tr></thead><tbody>${m.magasins.map(x => `<tr><td>${esc(x.magasin)}</td><td class="c">${J.nb(x.valeur)}${esc(u)}</td><td class="c">${J.pct(x.pct)}</td><td class="c">${J.hb(J.humeurDe(e, x.pct))}</td></tr>`).join('')}</tbody></table>` : '');
      } else {
        const pd = g.ctrl[+id] || { haut: 100, bas: 80 }, r = await api({ op: 'controle_tester', id: +id }); S = r;
        const l = (r.controle_test || {}).lignes || [], rep = l.filter(x => x.oui === true || x.oui === false), part = rep.length ? Math.round(rep.filter(x => x.oui).length / rep.length * 1000) / 10 : null;
        const pc = part === null ? null : J.pctDe(part, pd);
        html = (part === null ? '<span class="etiq rouge">❓ aucune réponse lisible</span>' : `Réponse : <b>${rep.filter(x => x.oui).length} oui sur ${rep.length}</b> (${J.pct(part)}) → <b>${J.pct(pc)}</b> de l'objectif → ${J.hb(J.humeurDe(e, pc))} ${esc(S.humeurs.bilans[J.humeurDe(e, pc)])}`)
          + (l.length ? `<table class="grille"><thead><tr><th>Magasin</th><th class="c">Chiffre lu</th><th class="c">Oui ?</th><th class="c">% de l'objectif</th></tr></thead><tbody>${l.map(x => `<tr><td>${esc(x.magasin)}</td><td class="c">${esc(x.erreur || (x.valeur === null ? '—' : String(x.valeur)))}</td>
              <td class="c">${x.oui === null ? '❓' : x.oui ? '✅ oui' : '❌ non'}</td><td class="c">${x.oui === null ? '—' : J.pct(J.pctDe(x.oui ? 100 : 0, pd))}</td></tr>`).join('')}</tbody></table>` : '');
      }
    } catch (err) { if (err.message !== 'connexion') html = `<span class="etiq rouge">${esc(err.message)}</span>`; }
    b.disabled = false; b.textContent = avant;
    tr.insertAdjacentHTML('afterend', `<tr class="q-essai"><td></td><td colspan="11"><div class="ligne"><b>Testé maintenant</b><small class="aide" style="display:inline;margin:0">rien n'est enregistré, aucune alerte ne part</small><span class="esp"></span><button class="btn petit" data-q-essai-fermer>Fermer</button></div>${html}</td></tr>`);
  }

  // --- l'assistant d'une question : ses étapes suivent sa sorte ; l'essai (op jauge_essai) n'enregistre rien
  const W = {
    VARS: ['{hier}', '{aujourdhui}', '{mois}', '{mois_hier}'],
    NOMS: { question: 'La question', biblio: 'La demande (bibliothèque)', test: 'Variables et test', b: 'Seconde API', regle: 'La règle du oui', objectif: 'Points haut et bas, part du score', alertes: 'Les alertes', ou: 'Où le vérifier', recap: 'Récapitulatif' },
    vide: () => ({ source: 'cockpit', chemin: '', liste: '', groupe: '', filtre: '', champ: '', agregat: 'somme' }),
    etapes: () => W.s === 'chiffre' ? ['question', 'biblio', 'test', 'b', 'objectif', 'recap'] : W.s === 'ouinon' ? ['question', 'biblio', 'test', 'regle', 'objectif', 'alertes', 'recap'] : ['question', 'ou', 'recap'],
    ouvrir(p, cle) {
      W.p = p; W.cle = cle || ''; W.essai = null; W.k = 0; W.filtre = ''; W.dom = '';
      const [t, id] = (cle || ':').split(':');
      const base = { indicateur: '', type: 'nombre', haut: '', bas: '', poids: 1, unite: '', op: '', b: null, ...W.vide(), operateur: '=', valeur: '0', heure: '', actif: true,
        si_oui_action: 'rien', si_oui_dest: 'pdg', si_oui_numero: '', si_oui_message: '', si_non_action: 'notification', si_non_dest: 'pdg', si_non_numero: '', si_non_message: '{question} Non pour {magasin} ({valeur}).', src: '' };
      if (t === 'j') { const j = J.g(p.id).lignes.find(x => x.id === id); W.s = 'chiffre'; W.j = { ...base, ...JSON.parse(JSON.stringify(j)), valeurs: undefined }; W.k = 2; }
      else if (t === 'c') { const c = S.controles.find(x => x.id === +id), pd = J.g(p.id).ctrl[c.id] || { poids: 1, haut: 100, bas: 80 }; W.s = 'ouinon';
        W.j = { ...base, indicateur: c.question, source: c.source, chemin: c.chemin, liste: c.liste || '', groupe: c.groupe || '', filtre: c.filtre || '', champ: c.champ, operateur: c.operateur, valeur: c.valeur, heure: c.heure, actif: !!c.actif,
          si_oui_action: c.si_oui_action, si_oui_dest: c.si_oui_dest, si_oui_numero: c.si_oui_numero || '', si_oui_message: c.si_oui_message || '', si_non_action: c.si_non_action, si_non_dest: c.si_non_dest, si_non_numero: c.si_non_numero || '', si_non_message: c.si_non_message || '',
          poids: pd.poids, haut: pd.haut, bas: pd.bas }; W.k = 2; }
      else if (t === 'r') { const l = T.ctrlLire(M.fo(p.id).fiche.controles)[+id] || ['', '']; W.s = 'rapport'; W.j = { ...base, indicateur: l[0], src: l[1], index: +id }; W.k = 1; }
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
      return `<div class="ligne" style="margin-bottom:8px"><span>Choisie : ${c.source === 'objectif' ? '<b>l\'objectif du jour</b>' : c.chemin ? `<code>${esc(c.source === 'social' ? '/social' : '/api/cockpit')}${esc(c.chemin)}</code>` : '<span class="aide" style="margin:0">aucune</span>'}</span><span class="esp"></span>
          <input type="search" data-filtre="${pre ? 'b' : 'a'}" value="${esc(W.filtre)}" placeholder="Chercher : réclamations, ventes, tâches…" style="width:320px">
          <select data-dom="${pre ? 'b' : 'a'}" style="width:auto"><option value="">tous les domaines</option><option value="social" ${W.dom === 'social' ? 'selected' : ''}>Social</option>${doms.map(d => `<option value="${esc(d)}" ${W.dom === d ? 'selected' : ''}>${esc(d)}</option>`).join('')}</select></div>
        <div class="biblio-liste">${W.biblioListe(pre)}</div>`;
    },
    biblioListe(pre) {
      const c = pre ? W.j.b : W.j, f = W.filtre.toLowerCase(), ok = x => (!f || (x.chemin + ' ' + (x.nom || '') + ' ' + x.aide).toLowerCase().includes(f)) && (!W.dom || x.dom === W.dom);
      const reco = S.jauge_bibliotheque.map(x => ({ ...x, dom: x.source === 'social' ? 'social' : (x.chemin.split('/')[1] || '') })).filter(x => (pre ? x.source !== 'objectif' || true : true) && ok(x));
      const tout = [...Object.entries(S.api_bibliotheque.cockpit).map(([ch, aide]) => ({ source: 'cockpit', chemin: ch, aide, dom: ch.split('/')[1] })),
        ...Object.entries(S.api_bibliotheque.social).map(([ch, aide]) => ({ source: 'social', chemin: ch, aide, dom: 'social' }))].filter(ok);
      const choisie = x => x.source === c.source && (x.source === 'objectif' || String(c.chemin).split('?')[0] === x.chemin.split('?')[0]);
      return `${reco.length ? `<h3 class="bib-h">Recommandées (liste et chiffre déjà réglés)</h3><table class="grille biblio"><tbody>${reco.map(x => `<tr class="${choisie(x) ? 'on' : ''}" data-bib="${esc(x.id)}" data-pre="${pre ? 1 : ''}">
          <td style="width:30px" class="c">${choisie(x) ? '●' : '○'}</td><td style="width:110px"><small style="display:inline">${esc(x.groupe_bib)}</small></td><td><b>${esc(x.nom)}</b><small>${esc(x.aide)}</small></td><td>${x.source === 'objectif' ? '—' : `<code>${esc(x.chemin)}</code>`}</td></tr>`).join('')}</tbody></table>` : ''}
        <h3 class="bib-h">Toute la bibliothèque : ${tout.length} lecture(s)${tout.length > 120 ? ' — les 120 premières, cherche pour affiner' : ''}</h3>
        <table class="grille biblio"><tbody>${tout.slice(0, 120).map(x => `<tr class="${choisie(x) ? 'on' : ''}" data-pick="${x.source}|${esc(x.chemin)}" data-pre="${pre ? 1 : ''}"><td style="width:30px" class="c">${choisie(x) ? '●' : '○'}</td>
          <td style="width:110px"><small style="display:inline">${esc(x.dom)}</small></td><td><code>${esc(x.source === 'social' ? '/social' : '')}${esc(x.chemin)}</code></td><td><small style="display:inline">${esc(x.aide)}</small></td></tr>`).join('') || '<tr><td class="vide">Rien ne correspond.</td></tr>'}</tbody></table>`;
    },
    champs(pre) {
      const c = pre ? W.j.b : W.j, w = k => (pre ? 'b.' : '') + k;
      const inp = (k, ph) => `<input type="text" data-w="${w(k)}" value="${esc(c[k] ?? '')}" placeholder="${esc(ph)}">`;
      if (c.source === 'objectif') return '<p class="aide">L\'objectif du jour : rien à régler (CA réalisé ÷ objectif du jour du réseau, en %).</p>';
      return `<table class="grille edit-tab reglages"><tbody>
        <tr><th>La demande (GET)</th><td>${inp('chemin', 'choisie dans la bibliothèque')}<div class="puces">${W.VARS.map(v => `<button class="puce" data-var="${v}" data-pour="${w('chemin')}">${v}</button>`).join('')}<small class="aide" style="display:inline">les variables, remplacées à chaque lecture ; ajoute les paramètres après « ? » (ex. ?mois=3, ?date={hier})</small></div></td></tr>
        <tr><th>Liste des magasins</th><td>${inp('liste', 'ex. lignes, magasins (vide : un seul chiffre pour le réseau)')}</td></tr>
        <tr><th>Champ du magasin</th><td>${inp('groupe', 'ex. magasin, shop, nom')}</td></tr>
        <tr><th>Filtre</th><td>${inp('filtre', 'ex. ouverte=1&age>7')}<div class="puces"><button class="puce" data-var="date={hier}" data-pour="${w('filtre')}">date={hier}</button><small class="aide" style="display:inline">champ=valeur, et aussi != > >= < <=, reliés par &amp;</small></div></td></tr>
        <tr><th>Le chiffre lu</th><td>${inp('champ', '# (combien de lignes), #etat=a_noter, ou un champ (a.b)')}</td></tr>
        ${W.s === 'chiffre' ? `<tr><th>Le réseau</th><td><select data-w="${w('agregat')}">${Object.entries(S.jauge_agregats).map(([k, n]) => `<option value="${k}" ${k === c.agregat ? 'selected' : ''}>${esc(n)}</option>`).join('')}</select></td></tr>` : ''}</tbody></table>`;
    },
    // l'essai : la valeur, la forme de la réponse (on clique pour choisir), magasin par magasin
    resultat(cote) {
      const e = W.essai; if (!e || !e[cote]) return '<p class="aide">Pas encore testé.</p>';
      const x = e[cote], m = e.mesure, pre = cote === 'b' ? 'b.' : '';
      const listes = x.structure.filter(s => s.genre === 'liste'), nombres = x.structure.filter(s => s.genre === 'nombre');
      return `<div class="essai"><div class="ligne"><b>Réponse ${cote === 'b' ? 'B' : ''}</b>${x.code ? `<span class="etiq ${x.code === 200 ? 'vert' : 'rouge'}">HTTP ${x.code}</span>` : ''}${x.erreur ? `<span class="etiq rouge">${esc(x.erreur)}</span>` : ''}
          ${x.valeur !== null ? `<span>chiffre lu : <b>${J.nb(x.valeur)}</b>${x.magasins ? ` (${x.magasins} magasins)` : ''}</span>` : ''}</div>
        ${listes.length ? `<table class="grille"><thead><tr><th>Liste</th><th class="c">Lignes</th><th>Ses champs (exemple) — clique : <i>magasin</i>, <i>chiffre</i>, ou <i>#=</i> (combien valent ça)</th></tr></thead><tbody>
          ${listes.map(l => `<tr><td><button class="puce fort" data-met="${pre}liste" data-val="${esc(l.chemin)}">${esc(l.chemin || '(la réponse)')}</button></td><td class="c">${l.n}</td>
            <td>${Object.entries(l.cles).map(([k, v]) => `<span class="cle"><code>${esc(k)}</code> <small style="display:inline">${esc(v)}</small><button class="puce" data-met="${pre}groupe" data-val="${esc(k)}" data-liste="${esc(l.chemin)}">magasin</button><button class="puce" data-met="${pre}champ" data-val="${esc(k)}" data-liste="${esc(l.chemin)}">chiffre</button><button class="puce" data-met="${pre}champ" data-val="#${esc(k)}=${esc(v)}" data-liste="${esc(l.chemin)}">#=</button></span>`).join('')}</td></tr>`).join('')}</tbody></table>` : ''}
        ${nombres.length ? `<details ${listes.length ? '' : 'open'}><summary class="aide">Les nombres de la réponse (${nombres.length}) — clique pour le lire</summary><div class="puces">${nombres.map(n => `<button class="puce" data-met="${pre}champ" data-val="${esc(n.chemin)}" data-liste="">${esc(n.chemin)} = ${esc(n.exemple)}</button>`).join('')}</div></details>` : ''}
        <div class="ligne" style="margin-top:8px"><b>Résultat${W.j.op && W.s === 'chiffre' ? ' (' + esc(S.jauge_ops[W.j.op]) + ')' : ''}</b> réseau : <b>${J.nb(m.valeur)}</b>${m.erreur ? ` <span class="etiq rouge">${esc(m.erreur)}</span>` : ''}</div>
        ${m.magasins.length ? `<div class="defile" style="max-height:220px"><table class="grille"><thead><tr><th>Magasin</th><th class="c">Chiffre</th>${W.s === 'ouinon' ? '<th class="c">Oui ?</th>' : ''}</tr></thead><tbody>${m.magasins.map(g => `<tr><td>${esc(g.magasin)}</td><td class="c">${J.nb(g.valeur)}</td>${W.s === 'ouinon' ? `<td class="c">${g.oui === true ? '✅ oui' : g.oui === false ? '❌ non' : '❓'}</td>` : ''}</tr>`).join('')}</tbody></table></div>` : ''}</div>`;
    },
    // l'aperçu de l'objectif : la réponse testée en % de l'objectif, son humeur, et les valeurs qui donnent chaque humeur
    apercu() {
      const v = W.j, e = J.g(W.p.id).echelle, m = W.essai && W.essai.mesure, zone = W.d.querySelector('.apercu'); if (!zone) return;
      const qs = J.questions(W.p).filter(x => x.poids && x.cle !== W.cle), autres = qs.reduce((a, x) => a + x.poids, 0), part = Math.max(0, Math.min(100, +v.part || 0));
      let corps = '';
      const okP = v.haut !== '' && v.bas !== '' && !isNaN(+v.haut) && !isNaN(+v.bas) && +v.haut !== +v.bas, u = W.s === 'chiffre' ? (v.unite ? ' ' + v.unite : '') : ' % oui';
      const val = n => { const x = e[n], a = x.de === null ? null : J.valeurDe(x.de, v), b = x.a === null ? null : J.valeurDe(x.a, v), [lo, hi] = +v.haut > +v.bas ? [a, b] : [b, a];
        return lo === null && hi === null ? 'tout' : lo === null ? `< ${J.nb(Math.round(hi * 100) / 100)}${u}` : hi === null ? `≥ ${J.nb(Math.round(lo * 100) / 100)}${u}` : `${J.nb(Math.round(lo * 100) / 100)} – ${J.nb(Math.round(hi * 100) / 100)}${u}`; };
      let rep = null, mags = [];
      if (m && W.s === 'chiffre') { rep = m.valeur; mags = m.magasins.map(g => g.valeur); }
      if (m && W.s === 'ouinon') { const t2 = m.magasins.filter(g => g.oui === true || g.oui === false); rep = t2.length ? Math.round(t2.filter(g => g.oui).length / t2.length * 1000) / 10 : null; mags = t2.map(g => g.oui ? 100 : 0); }
      const pr = okP && rep !== null ? J.pctDe(rep, v) : null, hum = pr !== null ? J.humeurDe(e, pr) : null;
      const parH = n => okP && mags.length ? mags.filter(x => J.humeurDe(e, J.pctDe(x, v)) === n).length + ' magasin(s)' : '';
      corps = `<p>La réponse testée : <b>${rep !== null ? J.nb(rep) + u : '—'}</b>${pr !== null ? ` → <b>${J.pct(pr)}</b> de l'objectif → ${J.hb(hum)} ${esc(S.humeurs.bilans[hum])}` : okP ? '' : ' — <span class="etiq rouge">donne le point haut et le point bas (deux nombres différents)</span>'}</p>
        <table class="grille"><thead><tr><th></th>${[1, 2, 3, 4, 5].map(n => `<th class="c">${J.hb(n)} ${esc(S.humeurs.bilans[n])}</th>`).join('')}</tr></thead><tbody>
        <tr><th>% de l'objectif (son échelle)</th>${[1, 2, 3, 4, 5].map(n => `<td class="c tr-cell ${hum === n ? 'on h' + n : ''}">${J.borne(e[n])}</td>`).join('')}</tr>
        <tr><th>La réponse</th>${[1, 2, 3, 4, 5].map(n => `<td class="c">${okP ? val(n) : '—'}</td>`).join('')}</tr>
        ${mags.length ? `<tr><th>Les magasins</th>${[1, 2, 3, 4, 5].map(n => `<td class="c"><small style="display:inline">${parH(n)}</small></td>`).join('')}</tr>` : ''}</tbody></table>
        ${okP ? `<p class="aide" style="margin:6px 0 0">Le normal (H3, 100 %) : ${J.nb((+v.haut + +v.bas) / 2)}${u}. ${+v.haut < +v.bas ? 'Point haut plus petit que le point bas : moins, c\'est mieux.' : 'Plus, c\'est mieux.'}</p>` : ''}`;
      const reste = qs.map(x => `${esc(x.q.length > 38 ? x.q.slice(0, 36) + '…' : x.q)} : ${J.nb(Math.round(x.poids / autres * (100 - part) * 10) / 10)} %`).join(' · ');
      zone.innerHTML = corps + `<p class="aide" style="margin:8px 0 0">Sa part : <b>${J.nb(part)} %</b> du score du poste. ${part === 0 ? 'Affichée, hors du score. ' : ''}${qs.length && autres ? `Ses ${qs.length} autre(s) question(s) se partagent les ${J.nb(100 - part)} % restants, dans leurs proportions : ${reste}.` : 'Aucune autre question pondérée : elle fait tout le score.'}</p>`;
    },
    corps() {
      const v = W.j, et = W.etapes()[W.k], opt = (o, x) => Object.entries(o).map(([k, n]) => `<option value="${k}" ${k === String(x) ? 'selected' : ''}>${esc(n)}</option>`).join('');
      if (et === 'question') return `<table class="grille edit-tab reglages"><tbody><tr><th>La question</th><td><input type="text" data-w="indicateur" value="${esc(v.indicateur)}" maxlength="160" placeholder="ex. Les réclamations aux fournisseurs ont-elles une réponse en moins de 7 jours ?"></td></tr></tbody></table>
        <h3 class="bib-h">Sa sorte de réponse</h3><div class="sortes">${Object.entries(J.SORTES).map(([k, [n, a]]) => `<button class="sorte-carte ${W.s === k ? 'on' : ''}" data-sorte="${k}" ${W.cle && W.s !== k ? 'disabled' : ''}><b>${n}</b><small>${a}</small><small class="ex">${{ chiffre: 'ex. combien de réclamations ouvertes par magasin ? (objectif : 2 au plus)', ouinon: 'ex. chaque magasin a-t-il noté ses photos d\'hier ? sinon, une alerte', rapport: 'ex. les relevés de température sont-ils faits ? (le poste le dit)' }[k]}</small></button>`).join('')}</div>`;
      if (et === 'biblio') return `<p class="aide">Choisis la demande dans la bibliothèque d'API : les lectures du cockpit (lues dans son routeur) et du Social. Seule une demande de la bibliothèque est acceptée.</p>${W.biblio(false)}`;
      if (et === 'test') return `${W.champs(false)}<div class="ligne" style="margin:10px 0"><button class="btn fonce" data-tester>Tester la demande</button><span class="aide" style="margin:0">Rien n'est enregistré. La réponse s'affiche : clique sur la liste, le champ du magasin et le chiffre.</span></div>${W.resultat('a')}`;
      if (et === 'b') return `<p class="aide">En option : combiner avec une seconde demande (B), magasin par magasin quand les deux sont des listes ; le réseau = A du réseau op B du réseau.</p>
        <div class="ligne"><label class="champ">Opération<select data-w="op">${opt(S.jauge_ops, v.op)}</select></label></div>
        ${v.op ? `<h3 class="bib-h">La seconde demande (B)</h3>${W.biblio(true)}${W.champs(true)}<div class="ligne" style="margin:10px 0"><button class="btn fonce" data-tester>Tester ${esc(S.jauge_ops[v.op])}</button></div>${W.resultat('b')}` : ''}`;
      if (et === 'regle') return `<p class="aide">Quand un magasin répond-il OUI ? Sa réponse (le chiffre lu) comparée à une valeur.</p>
        <table class="grille edit-tab reglages"><tbody><tr><th>Oui si le chiffre est</th><td><div class="ligne"><select data-w="operateur" style="width:auto">${opt(S.ctrl.operateurs, v.operateur)}</select><input type="text" data-w="valeur" value="${esc(v.valeur)}" style="width:160px"></div></td></tr></tbody></table>
        <div class="ligne" style="margin:10px 0"><button class="btn fonce" data-tester>Tester la règle</button></div>${W.resultat('a')}`;
      if (et === 'objectif') return `<div class="ligne" style="margin-bottom:8px"><b>${esc(v.indicateur)}</b><span class="esp"></span><button class="btn petit" data-tester>Retester</button></div>
        <table class="grille edit-tab reglages"><tbody>
        <tr><th>Le point haut<small>H1 : très content</small></th><td><div class="ligne"><input type="number" step="any" data-w="haut" value="${esc(v.haut)}" style="width:140px"><small class="aide" style="display:inline">${W.s === 'chiffre' ? 'la réponse qui le rend très content' : '% des magasins qui répondent oui, pour H1 (ex. 100)'}</small></div></td></tr>
        <tr><th>Le point bas<small>H5 : pas content du tout</small></th><td><div class="ligne"><input type="number" step="any" data-w="bas" value="${esc(v.bas)}" style="width:140px"><small class="aide" style="display:inline">${W.s === 'chiffre' ? 'la réponse qui le rend pas content du tout (moins, c\'est mieux : le point bas est le plus grand, ex. 0 en haut, 4 en bas)' : '% des magasins oui, pour H5 (ex. 80)'}</small></div></td></tr>
        ${W.s === 'chiffre' ? `<tr><th>Unité · réponse attendue</th><td><div class="ligne"><input type="text" data-w="unite" value="${esc(v.unite)}" placeholder="%, €, réclamations…" style="width:220px"><select data-w="type" style="width:auto">${opt(S.jauge_types, v.type)}</select></div></td></tr>` : ''}
        <tr><th>Sa part du score<small>en % du total (100 %)</small></th><td><div class="ligne"><input type="range" min="0" max="100" step="1" data-sync="part" value="${esc(v.part)}" style="flex:1"><input type="number" min="0" max="100" step="any" data-w="part" value="${esc(v.part)}" style="width:80px"><b>%</b><small class="aide" style="display:inline">0 : affichée, hors du score</small></div></td></tr>
        </tbody></table><div class="apercu" style="margin-top:10px"></div>`;
      if (et === 'alertes') {
        const cas = c => `<tr><th>Si ${c}</th><td><div class="ligne"><select data-w="si_${c}_action" style="width:auto">${opt(S.ctrl.actions, v['si_' + c + '_action'])}</select><select data-w="si_${c}_dest" style="width:auto">${opt(S.ctrl.destinataires, v['si_' + c + '_dest'])}</select>
          <input type="tel" data-w="si_${c}_numero" value="${esc(v['si_' + c + '_numero'])}" placeholder="+32… (si « un numéro »)" style="width:170px"></div><input type="text" data-w="si_${c}_message" value="${esc(v['si_' + c + '_message'])}" maxlength="300" placeholder="{magasin}, {valeur}, {question}" style="margin-top:6px"></td></tr>`;
        return `<table class="grille edit-tab reglages"><tbody><tr><th>Vérifiée</th><td><div class="ligne"><input type="text" data-w="heure" value="${esc(v.heure)}" placeholder="18:00" maxlength="5" style="width:90px"><small class="aide" style="display:inline">chaque jour à cette heure (vide : avec le rapport du poste)</small>
          <label class="interrupteur"><input type="checkbox" data-w="actif" ${v.actif ? 'checked' : ''}>active</label></div></td></tr>${cas('oui')}${cas('non')}</tbody></table>
          <p class="aide" style="margin:8px 0 0">Une même alerte part une fois par jour et par magasin. Les SMS partent sans confirmation à l'écran : c'est toi qui les règles ici.</p>`;
      }
      if (et === 'ou') return `<table class="grille edit-tab reglages"><tbody><tr><th>Où le poste le vérifie</th><td><input type="text" data-w="src" value="${esc(v.src)}" placeholder="ex. /autocontrole/controles, ou « onglet Questions »"><small class="aide">une route de la bibliothèque (clique ci-dessous) ou un endroit ; le poste y répond ✅ / ❌ / ❓ dans son rapport, magasin par magasin.</small></td></tr></tbody></table>
        <input type="search" data-filtre="r" value="${esc(W.filtre)}" placeholder="Chercher dans la bibliothèque…" style="width:320px;margin:10px 0 6px"><div class="biblio-liste">${W.biblioListe(false)}</div>`;
      // le récapitulatif
      const r = [['La question', esc(v.indicateur)], ['Sorte', J.SORTES[W.s][0] + ' — ' + J.SORTES[W.s][1]]];
      if (W.s === 'rapport') r.push(['Où le vérifier', esc(v.src || '—')]);
      else {
        r.push(['La demande', J.demande(v)]);
        if (W.s === 'chiffre' && v.op) r.push(['Opération', esc(S.jauge_ops[v.op])], ['La demande B', J.demande(v.b)]);
        if (W.s === 'ouinon') r.push(['Oui si', `${esc(v.champ)} ${esc(v.operateur)} ${esc(v.valeur)}`], ['Alertes', `si non : ${esc(S.ctrl.actions[v.si_non_action])} · si oui : ${esc(S.ctrl.actions[v.si_oui_action])} · ${v.heure ? 'chaque jour à ' + esc(v.heure) : 'avec le rapport'} · ${v.actif ? 'active' : 'inactive'}`]);
        const u2 = W.s === 'chiffre' ? ' ' + esc(v.unite) : ' % des magasins oui';
        r.push(['Point haut (H1)', J.nb(v.haut) + u2], ['Point bas (H5)', J.nb(v.bas) + u2], ['Le normal (H3)', J.nb((+v.haut + +v.bas) / 2) + u2], ['Part du score', J.nb(+v.part || 0) + ' % (les autres questions se partagent le reste)']);
      }
      return `<table class="grille edit-tab reglages"><tbody>${r.map(([a, b]) => `<tr><th>${a}</th><td>${b}</td></tr>`).join('')}</tbody></table>`;
    },
    dessiner() {
      const es = W.etapes(); W.k = Math.min(W.k, es.length - 1);
      W.d.innerHTML = `<div><div class="ligne" style="margin-bottom:10px"><h1 style="margin:0">${W.cle ? 'Modifier la question' : 'Nouvelle question'} <small class="aide" style="display:inline">${esc(W.p.nom)}</small></h1><span class="esp"></span><button class="btn" data-fermer>Fermer</button></div>
        <nav class="etapes">${es.map((x, i) => `<button data-etape="${i}" class="${i === W.k ? 'on' : i < W.k ? 'fait' : ''}"><span>${i + 1}</span>${W.NOMS[x]}</button>`).join('')}</nav>
        <div class="carte">${W.corps()}</div>
        <div class="ligne">${W.cle ? '<button class="btn" data-q-suppr>Supprimer</button>' : ''}<span class="esp"></span>${W.k > 0 ? '<button class="btn" data-prec>‹ Précédent</button>' : ''}
          ${W.k < es.length - 1 ? '<button class="btn fonce" data-suiv>Suivant ›</button>' : '<button class="btn fonce" data-q-ok>Enregistrer la question</button>'}</div></div>`;
      if (es[W.k] === 'objectif') W.apercu();
    },
    async tester() {
      W.lire();
      try { const r = await api({ op: 'jauge_essai', poste: W.p.id, jauge: { ...W.j, sorte: W.s, op: W.s === 'chiffre' ? W.j.op : '', b: W.s === 'chiffre' && W.j.op ? W.j.b : null } }); S = r; W.essai = r.jauge_essai; toast('Testé (rien n\'est enregistré).'); }
      catch (e) { if (e.message !== 'connexion') toast(e.message); }
      W.dessiner();
    },
    async enregistrer() {
      W.lire(); const v = W.j, id = W.cle.split(':')[1] || '';
      if (W.s === 'rapport') {
        const l = T.ctrlLire(M.fo(W.p.id).fiche.controles); if (v.index !== undefined) l[v.index] = [v.indicateur, v.src]; else l.push([v.indicateur, v.src]);
        if (await enregistrer({ op: 'fiche', poste: W.p.id, champ: 'controles', texte: T.ctrlEcrire(l) }, 'Question du rapport enregistrée.')) W.d.remove();
        return;
      }
      if (W.s === 'chiffre') {
        if (!await enregistrer({ op: 'jauge', poste: W.p.id, id, part: v.part, jauge: { ...v, id, poids: v.part, b: v.op ? v.b : null } }, 'Question enregistrée.')) return;
      } else {
        const c = { op: 'controle', id: +id || 0, poste: W.p.id, question: v.indicateur, source: v.source, chemin: v.chemin, liste: v.liste, groupe: v.groupe, filtre: v.filtre, champ: v.champ, operateur: v.operateur, valeur: v.valeur,
          heure: v.heure, actif: v.actif, poids: v.part, part: v.part, haut: v.haut, bas: v.bas };
        ['oui', 'non'].forEach(k => ['action', 'dest', 'numero', 'message'].forEach(x => { c[`si_${k}_${x}`] = v[`si_${k}_${x}`]; }));
        if (!await enregistrer(c, 'Question oui / non enregistrée.')) return;
      }
      W.d.remove(); await enregistrer({ op: 'jauge_mesurer', poste: W.p.id }, 'Question enregistrée et mesurée.');
    },
    async supprimer() {
      const [t, id] = W.cle.split(':');
      if (!confirm('Supprimer cette question ?')) return;
      let ok = false;
      if (t === 'j') ok = await enregistrer({ op: 'jauge_supprimer', poste: W.p.id, id }, 'Question supprimée.');
      else if (t === 'c') ok = await enregistrer({ op: 'controle_supprimer', id: +id }, 'Question supprimée.');
      else { const l = T.ctrlLire(M.fo(W.p.id).fiche.controles); l.splice(+id, 1); ok = await enregistrer({ op: 'fiche', poste: W.p.id, champ: 'controles', texte: T.ctrlEcrire(l) }, 'Question supprimée.'); }
      if (ok) W.d.remove();
    },
    async clic(ev) {
      const t = ev.target, d = W.d;
      if (t === d || t.closest('[data-fermer]')) { d.remove(); return; }
      const so = t.closest('[data-sorte]'); if (so && !so.disabled) { W.lire(); W.s = so.dataset.sorte; W.essai = null; W.dessiner(); return; }
      const bib = t.closest('[data-bib]');
      if (bib) { const x = S.jauge_bibliotheque.find(y => y.id === bib.dataset.bib), c = bib.dataset.pre ? W.j.b : W.j;
        Object.assign(c, { source: x.source, chemin: x.chemin, liste: x.liste, groupe: x.groupe, filtre: x.filtre, champ: x.champ }); W.essai = null; W.dessiner(); return; }
      const pick = t.closest('[data-pick]');
      if (pick) { const [src, ch] = pick.dataset.pick.split('|');
        if (W.etapes()[W.k] === 'ou') { W.lire(); W.j.src = ch; W.dessiner(); return; }
        const c = pick.dataset.pre ? W.j.b : W.j; Object.assign(c, { source: src, chemin: ch, liste: '', groupe: '', filtre: '', champ: '' }); W.essai = null; W.dessiner(); return; }
      if (t.dataset.var) { const e = d.querySelector(`[data-w="${t.dataset.pour}"]`); e.value += (e.value && t.dataset.pour.endsWith('filtre') ? '&' : '') + t.dataset.var; W.lire(); return; }
      if (t.dataset.met) { const [a, b] = t.dataset.met.split('.'), c = b ? W.j.b : W.j, k = b || a;
        W.lire(); c[k] = t.dataset.val; if (t.dataset.liste !== undefined && k !== 'liste') c.liste = t.dataset.liste;
        W.dessiner(); return; }
      const et = t.closest('[data-etape]'); if (et) { W.lire(); W.k = +et.dataset.etape; W.dessiner(); return; }
      if (t.closest('[data-tester]')) { await W.tester(); return; }
      if (t.closest('[data-prec]')) { W.lire(); W.k--; W.dessiner(); return; }
      if (t.closest('[data-suiv]')) {
        W.lire(); const et2 = W.etapes()[W.k];
        if (et2 === 'question' && !String(W.j.indicateur).trim()) { toast('Écris d\'abord la question.'); return; }
        if (et2 === 'biblio' && W.j.source !== 'objectif' && !W.j.chemin) { toast('Choisis une demande dans la bibliothèque.'); return; }
        if (et2 === 'test' && !W.essai && W.j.source !== 'objectif') await W.tester();
        if (et2 === 'objectif' && (W.j.haut === '' || W.j.bas === '' || isNaN(+W.j.haut) || isNaN(+W.j.bas) || +W.j.haut === +W.j.bas)) { toast('Le point haut et le point bas : deux nombres différents.'); return; }
        if (et2 === 'objectif' && (W.j.part === '' || isNaN(+W.j.part) || +W.j.part < 0 || +W.j.part > 100)) { toast('Sa part du score : de 0 à 100 %.'); return; }
        W.k++; W.dessiner(); return;
      }
      if (t.closest('[data-q-ok]')) { await W.enregistrer(); return; }
      if (t.closest('[data-q-suppr]')) { await W.supprimer(); }
    },
  };
  const M = {
    // tous les postes d'un coup : les blocs du cockpit (lignes, avec leurs KPI) × les postes (colonnes)
    matrice() {
      const ps = S.postes.filter(p => p.actif), K = S.blocs_kpi || {};
      return `<div class="carte"><div class="ligne"><h2 style="margin:0">Les rapports du cockpit, poste par poste</h2><span class="esp"></span><button class="btn petit fonce" id="mx-ok">Enregistrer</button></div>
        <p class="aide" style="margin:4px 0 8px">Chaque ligne, un bloc du reporting du Cockpit CEO et les KPI qu'il donne ; chaque colonne, un poste. Coché : le poste le reprend dans son rapport.</p>
        <div class="defile"><table class="grille matrice"><thead><tr><th>Bloc du cockpit</th><th>Les KPI qu'il prend</th>${ps.map(p => `<th class="c"><button class="lien-poste" data-aller="poste:${p.id}/rapport" title="${esc(p.nom)}"><img src="../${esc(p.portrait)}" alt=""><span>${esc(p.nom)}</span></button></th>`).join('')}</tr></thead><tbody>
        ${Object.entries(S.blocs_cockpit).map(([k, n]) => `<tr><td><b>${esc(n)}</b><small>${esc((K[k] || [])[0] || '')}</small></td><td><small>${esc((K[k] || [])[1] || '')}</small></td>
          ${ps.map(p => `<td class="c"><input type="checkbox" data-mx="${p.id}" data-bloc="${k}" ${S.rapports[p.id].blocs.includes(k) ? 'checked' : ''}></td>`).join('')}</tr>`).join('')}</tbody>
        <tfoot><tr><td><b>Appels à l'API</b><small>par rapport (aperçu, lecture, contrôles, routes des sections)</small></td><td></td>${ps.map(p => `<td class="c"><b>${(S.rapports[p.id].appels || []).length}</b></td>`).join('')}</tr></tfoot></table></div></div>
        <div class="carte"><h2>Les appels à l'API de tous les postes</h2><div class="defile"><table class="grille"><thead><tr><th>Poste</th><th style="width:60px">Méthode</th><th>Route</th><th>Quand</th><th>Pourquoi</th></tr></thead><tbody>
        ${ps.map(p => (S.rapports[p.id].appels || []).map((x, i) => `<tr>${i ? '<td></td>' : `<td><b>${esc(p.nom)}</b></td>`}<td><span class="etiq ${x.methode === 'POST' ? 'rouge' : ''}">${esc(x.methode)}</span></td>
          <td><code>${esc(x.route)}</code>${x.corps ? `<br><code class="corps-api">${esc(x.corps)}</code>` : ''}</td><td><small>${esc(x.quand)}</small></td><td><small>${esc(x.pourquoi)}</small></td></tr>`).join('')).join('')}</tbody></table></div></div>`;
    },
    fo: id => (S.formation || {})[id] || { propositions: [], lecons: [], version: 0, questions: 0, fiche: {}, defaut: {}, historique: [] },
    ctrlsDe: id => (S.controles || []).filter(x => x.poste === id),
    modifie: (id, k) => { const f = M.fo(id); return (f.fiche[k] || '') !== ((f.defaut || {})[k] || ''); },
    humeur: (p, n) => `../metiers/trooper_M04-direction_${esc(p.code)}_${esc(p.id)}_H${n}-${esc(S.humeurs.slugs[n])}.svg`,
    // ce qu'il prend, lit, rend ; son échelle ; ses mots-clés (data-poste + data-poste-ok)
    champs(p) {
      const t = (k, nom) => `<label>${nom}<textarea data-k="${k}" placeholder="${esc(p.defaut[k])}">${esc(p[k] === p.defaut[k] ? '' : p[k])}</textarea></label>`;
      return `<div class="ligne"><input type="text" data-k="nom" value="${esc(p.nom)}" placeholder="${esc(p.defaut.nom)}" style="flex:1;font-weight:600">
          <label class="interrupteur"><input type="checkbox" data-k="actif" ${p.actif ? 'checked' : ''}>actif</label></div>
        ${t('prend', 'Prend les questions sur')}${t('lit', 'Lit')}${t('compte', 'Rend compte de')}${t('echelle', 'Son échelle (très content → pas content du tout)')}
        <label>Mots-clés en plus (séparés par des virgules)<input type="text" data-k="mots" value="${esc(p.mots)}" placeholder="ex. inventaire, stock"></label>`;
    },
    rythme(p, sansBouton) {
      const r = S.rapports[p.id];
      const jour = r.frequence === 'semaine' ? `<select data-r="jour">${JOURS.slice(1).map((j, i) => `<option value="${i + 1}" ${r.jour === i + 1 ? 'selected' : ''}>${j}</option>`).join('')}</select>`
        : r.frequence === 'mois' ? `<select data-r="jour">${Array.from({ length: 28 }, (_, i) => `<option value="${i + 1}" ${r.jour === i + 1 ? 'selected' : ''}>le ${i + 1}</option>`).join('')}</select>` : '';
      return `<small class="aide" style="display:block;margin:2px 0 8px">${r.prochain ? 'Prochain : ' + quand(r.prochain) : 'Seulement à la demande'}${r.dernier ? ' · dernier lancé ' + quand(r.dernier) : ''}</small>
        <div class="ligne"><select data-r="frequence">${Object.entries(S.frequences).map(([k, n]) => `<option value="${k}" ${k === r.frequence ? 'selected' : ''}>${n}</option>`).join('')}</select>
          ${jour}${r.frequence !== 'jamais' ? `<span class="aide" style="margin:0">à</span><input type="text" data-r="heure" value="${esc(r.heure)}" style="width:70px" maxlength="5">` : ''}
          <button class="btn petit" data-rap-ok="${p.id}">Enregistrer</button>${sansBouton ? '' : `<span class="esp"></span><button class="btn petit fonce" data-rap-go="${p.id}">Faire le rapport maintenant</button>`}</div>`;
    },
    ctrls(p) {
      const cs = M.ctrlsDe(p.id), act = (a, d) => esc(S.ctrl.actions[a]) + (a !== 'rien' ? ' (' + esc(S.ctrl.destinataires[d]) + ')' : '');
      const der = x => { if (!x.dernier) return '<small>jamais</small>'; const l = x.dernier.lignes, n = v => l.filter(k => k.oui === v).length;
        return `<small>${quand(x.dernier.le)}</small><br>✅ ${n(true)} · ❌ ${n(false)} · ❓ ${n(null)}`; };
      return `${cs.length ? `<div class="defile"><table class="grille"><thead><tr><th>Le point (oui / non)</th><th>Lu où</th><th>Règle</th><th>Quand</th><th>Si oui</th><th>Si non</th><th>Dernière vérification</th><th>État</th><th></th></tr></thead><tbody>
        ${cs.map(x => `<tr><td><b>${esc(x.question)}</b></td><td><small>${esc(x.source)} ${esc(x.chemin)}${x.liste ? ' · liste ' + esc(x.liste) : ''}${x.filtre ? ' · ' + esc(x.filtre) : ''}</small></td>
          <td><small>${esc(x.champ || '(la réponse)')} ${esc(x.operateur)} ${esc(x.valeur)}</small></td><td><small>${x.heure ? 'chaque jour à ' + esc(x.heure) : 'avec le rapport'}</small></td>
          <td><small>${act(x.si_oui_action, x.si_oui_dest)}</small></td><td><small>${act(x.si_non_action, x.si_non_dest)}</small></td><td>${der(x)}</td>
          <td>${x.actif ? '<span class="etiq vert">actif</span>' : '<span class="etiq">inactif</span>'}</td>
          <td class="actions"><button class="btn petit" data-ctrl-test="${x.id}">Tester</button><button class="btn petit" data-ctrl-edit="${x.id}">Modifier</button></td></tr>`).join('')}</tbody></table></div>`
        : '<p class="vide" style="padding:6px 0">Aucun contrôle automatique pour ce poste.</p>'}
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">Sans Claude, sans coût. Tu peux aussi demander à Troop : « vérifie chaque jour à 18 h que… sinon SMS au franchisé » (il le crée inactif).</span><span class="esp"></span><button class="btn petit fonce" data-ctrl-new="${p.id}">Ajouter un contrôle</button></div>`;
    },
    // le rapport du cockpit qu'il reprend, en tableau : chaque bloc, ses KPI, son seuil, sa source (29/11/2026, Sam : « les
    // rapports du cockpit dans un tableau, les KPI qu'il prend et les demandes à l'API qu'il génère, pour tous les postes »)
    blocs(p) {
      const r = S.rapports[p.id], K = S.blocs_kpi || {};
      const ordre = [...r.blocs, ...Object.keys(S.blocs_cockpit).filter(k => !r.blocs.includes(k))];
      return `<div class="defile"><table class="grille edit-tab"><thead><tr><th class="n">Pris</th><th>Bloc du cockpit</th><th>Levier</th><th>Les KPI qu'il prend</th><th>Seuil</th><th>Source (lue par le cockpit)</th></tr></thead><tbody>
        ${ordre.map(k => { const pris = r.blocs.includes(k), d = K[k] || []; return `<tr class="${pris ? 'pris' : 'hors'}"><td class="n"><input type="checkbox" data-bloc="${k}" ${pris ? 'checked' : ''}></td>
          <td><b>${esc(S.blocs_cockpit[k])}</b></td><td><small>${esc(d[0] || '')}</small></td><td>${esc(d[1] || '')}</td><td><small>${esc(d[2] || '')}</small></td><td><small>${esc(d[3] || '')}</small></td></tr>`; }).join('')}</tbody></table></div>
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">${r.blocs.length} bloc(s) pris. Calculés par le cockpit (un aperçu, jamais envoyé par e-mail) ; le poste les reprend en tableaux. Les seuils se règlent dans le cockpit (Paramètres → Catalogue des KPI).</span><span class="esp"></span><button class="btn petit fonce" data-blocs-ok="${p.id}">Enregistrer les blocs</button></div>`;
    },
    appels(p) {
      const a = S.rapports[p.id].appels || [];
      return a.length ? `<div class="defile"><table class="grille"><thead><tr><th style="width:60px">Méthode</th><th>Route</th><th>Quand</th><th>Pourquoi</th></tr></thead><tbody>
        ${a.map(x => `<tr><td><span class="etiq ${x.methode === 'POST' ? 'rouge' : ''}">${esc(x.methode)}</span></td><td><code>${esc(x.route)}</code>${x.corps ? `<br><code class="corps-api">${esc(x.corps)}</code>` : ''}</td>
          <td><small>${esc(x.quand)}</small></td><td><small>${esc(x.pourquoi)}</small></td></tr>`).join('')}</tbody></table></div>
        <p class="aide" style="margin:6px 0 0">Lecture seule (GET), sauf l'aperçu du rapport du cockpit. Les routes des sections sont lues par le sous-agent (${p.id === 'community-manager' ? 'social_lire' : 'cockpit_lire'}).</p>` : '<p class="vide">Aucun appel.</p>';
    },
    // les points de contrôle et le modèle du rapport, en tableaux (29/11/2026, Sam : « points de contrôle et rapport doivent
    // être en tableaux ») : lus depuis le texte de la fiche, réécrits dans le même format (« - question → source » ;
    // en-tête, « 1. Section : contenu », « Graphique : … ») — le serveur et le sous-agent ne changent pas.
    // ce qu'il sait faire (29/11/2026, Sam : « un tableau avec ce qu'il doit savoir faire : créer des posts suivant le design
    // system, vérifier et adapter les posts, proposer des posts Facebook en fonction des campagnes commerciales… »)
    // tous les postes : un seul tableau, poste par poste (on le change sur la page du poste)
    savoirTous() {
      const ps = S.postes.filter(p => p.actif);
      return `<div class="carte"><div class="ligne"><h2 style="margin:0">Ce que chaque poste sait faire</h2><span class="esp"></span><span class="aide" style="margin:0">Pour le changer : « Modifier » (la page du poste), ou dis-le à Troop.</span></div>
        <div class="defile"><table class="grille savoir-tab" style="margin-top:8px"><thead><tr><th style="width:170px">Poste</th><th class="n">#</th><th style="width:28%">Ce qu'il sait faire</th><th style="width:28%">Avec quoi</th><th>Bien fait quand…</th></tr></thead><tbody>
        ${ps.map(p => { const l = T.compLire(M.fo(p.id).fiche.competences); return (l.length ? l : [['—', '', '']]).map(([a, b, c], i) => `<tr class="${i ? '' : 'debut'}">${i ? '<td></td>' : `<td><b>${esc(p.nom)}</b><br><button class="btn petit" data-aller="poste:${p.id}/savoir">Modifier ›</button></td>`}<td class="n">${l.length ? i + 1 : ''}</td><td>${esc(a)}</td><td><small style="display:inline">${esc(b)}</small></td><td><small style="display:inline">${esc(c)}</small></td></tr>`).join(''); }).join('')}</tbody></table></div></div>`;
    },
    savoir(p) {
      const lignes = T.compLire(M.fo(p.id).fiche.competences), mod = M.modifie(p.id, 'competences');
      return `<div class="zone"><table class="grille edit-tab savoir-tab" data-tab="competences"><thead><tr><th class="n">#</th><th style="width:30%">Ce qu'il sait faire</th><th style="width:30%">Avec quoi<small>ses outils dans Troop, les routes, les règles</small></th><th>Bien fait quand…<small>le résultat attendu, qu'on peut vérifier</small></th><th class="n"></th></tr></thead>
        <tbody>${(lignes.length ? lignes : [['', '', '']]).map(([a, b, c], i) => T.ligneComp(i + 1, a, b, c)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="competences">+ Un savoir-faire</button><span class="aide" style="margin:0">Il part dans son prompt dès qu'une question est pour ce poste. Troop le met à jour sur ton ordre (« le community manager doit savoir… »).</span><span class="esp"></span>
          ${mod ? `<button class="btn petit" data-origine="competences">Version d'origine</button>` : ''}<button class="btn petit fonce" data-competences-ok="${p.id}">Enregistrer</button></div></div>`;
    },
    points(p) {
      const lignes = T.ctrlLire(M.fo(p.id).fiche.controles);
      return `<table class="grille edit-tab" data-tab="controles"><thead><tr><th class="n">#</th><th>Le point (oui / non)</th><th style="width:34%">Où le vérifier</th><th class="n"></th></tr></thead>
        <tbody>${(lignes.length ? lignes : [['', '']]).map(([q, src], i) => T.ligneCtrl(i + 1, q, src)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="controles">+ Un point</button><span class="aide" style="margin:0">Le rapport commence par eux : ✅ / ❌ / ❓ et les magasins en défaut.</span><span class="esp"></span><button class="btn petit fonce" data-controles-ok="${p.id}">Enregistrer les contrôles</button></div>`;
    },
    modele(p) {
      const o = T.rapLire(M.fo(p.id).fiche.rapport);
      return `<label class="champ large">En-tête<input type="text" data-rap-tete value="${esc(o.tete.join(' '))}" placeholder="Rapport de la semaine :"></label>
        <table class="grille edit-tab" data-tab="sections" style="margin-top:8px"><thead><tr><th class="n">#</th><th style="width:30%">Section</th><th>Ce qu'il y met, et où il le lit</th><th class="n"></th></tr></thead>
        <tbody>${(o.lignes.length ? o.lignes : [['', '']]).map(([t, c], i) => T.ligneSection(i + 1, t, c)).join('')}</tbody></table>
        <div class="ligne" style="margin-top:6px"><button class="btn petit" data-ligne-plus="sections">+ Une section</button></div>
        <label class="champ large" style="margin-top:8px">Son graphique<input type="text" data-rap-graph value="${esc(o.graphique.join(' '))}" placeholder="Graphique : barres du CA par magasin (realise) face à l'an passé (precedent)."></label>
        ${o.notes.length ? `<label class="champ large" style="margin-top:8px">Notes<textarea data-rap-notes style="min-height:50px">${esc(o.notes.join('\n'))}</textarea></label>` : ''}
        <div class="ligne" style="margin-top:6px"><span class="aide" style="margin:0">Le sous-agent suit ces sections dans l'ordre, chaque chiffre en tableau. La formation du poste peut aussi l'améliorer.</span><span class="esp"></span><button class="btn petit fonce" data-modele-ok="${p.id}">Enregistrer le modèle</button></div>`;
    },
    derniers(p, max) {
      const d = S.rapports[p.id].derniers.slice(0, max);
      return d.length ? `<table class="grille"><thead><tr><th style="width:110px">Quand</th><th style="width:80px">État</th><th>Ce qu'il dit</th></tr></thead><tbody>${d.map(q => `<tr><td>${quand(q.cree)}</td>
          <td>${q.statut === 'repondu' ? '<span class="etiq vert">prêt</span>' : q.statut === 'erreur' ? '<span class="etiq rouge">échec</span>' : '<span class="etiq">en cours</span>'}</td><td>${esc(String(q.parole || q.texte).slice(0, 260))}</td></tr>`).join('')}</tbody></table>
        <a class="aide" href="../?vue=questions" style="font-size:12.5px">Les lire dans Troop (onglet Questions) →</a>` : '<p class="vide" style="padding:6px 0">Aucun rapport encore.</p>';
    },
  };

  // --- la page d'un poste et ses onglets (29/11/2026, Sam : « pour les postes, une page par fonction, et les onglets pour
  // chaque fonction du poste »). Adresse : #poste:<id>/<onglet>.
  // l'ordre (29/11/2026, Sam : « les humeurs dépendent d'un scoring, ce scoring vient d'un tableau (questions, contrôles et rapport) ») :
  // les questions → le scoring → les humeurs ; puis la fiche, la formation, le rapport
  const ONGLETS = [['resume', 'Résumé'], ['savoir', 'Ce qu\'il sait faire'], ['questions', '1. Questions et contrôles'], ['scoring', '2. Scoring'], ['humeurs', '3. Ses 5 humeurs'], ['fiche', 'Fiche'], ['formation', 'Formation'], ['rapport', 'Rapport'], ['historique', 'Historique']];
  const ONGLET = {
    resume(p, f, r, cs) {
      const tuile = (t, v, s) => `<div class="tuile"><small class="aide">${t}</small><div class="chiffre">${v}${s ? ` <small>${s}</small>` : ''}</div></div>`;
      return `${J.coteACote(p)}<div class="tuiles">${tuile('Fiche', 'v' + f.version, f.revise_le ? 'formé le ' + quand(f.revise_le) : '')}${tuile('Leçons', f.lecons.length, f.propositions.length ? f.propositions.length + ' à valider' : '')}
          ${tuile('Réponses de ce poste', f.questions)}${tuile('Prochain rapport', r.prochain ? quand(r.prochain) : 'à la demande', esc(S.frequences[r.frequence] || ''))}
          ${tuile('Contrôles automatiques', cs.filter(x => x.actif).length, cs.length + ' en tout')}
          <div class="tuile"><small class="aide">Humeur, par ses indicateurs</small><div class="chiffre" style="font-size:15px">${J.resume(p.id)}</div></div></div>
        <div class="page-deux"><div class="carte poste role" data-poste="${p.id}"><h2>Son rôle</h2><div class="champs">${M.champs(p)}
          <div class="ligne"><span class="aide" style="margin:0">Vide = le texte d'origine. Les mots-clés font deviner le poste dès la question.</span><span class="esp"></span><button class="btn fonce" data-poste-ok="${p.id}">Enregistrer</button></div></div></div>
          <div class="carte"><h2>Ses 5 humeurs</h2><div class="cinq grand">${[1, 2, 3, 4, 5].map(n => `<button class="humeur-mini" data-onglet="humeurs" title="${esc(f.fiche['humeur_' + n] || '')}"><img src="${M.humeur(p, n)}" alt=""><small>H${n} · ${esc(S.humeurs.bilans[n])}</small></button>`).join('')}</div>
            <h2 style="margin-top:16px">Ses derniers rapports</h2>${M.derniers(p, 3)}</div></div>`;
    },
    savoir(p) {
      return `<div class="carte"><h2>Ce qu'il sait faire</h2><p class="aide" style="margin:2px 0 8px">Une ligne par savoir-faire : ce qu'il sait faire, avec quoi (ses outils dans Troop, les routes du cockpit et du Social, les règles), et à quoi on voit que c'est bien fait. C'est une partie de sa fiche (versions dans l'Historique).</p>${M.savoir(p)}</div>`;
    },
    // la fiche en tableau (29/11/2026, Sam : « faire un tableau ») : une ligne par champ — le champ, son texte, qui le voit,
    // son état, ses gestes. Le rapport, ses questions et ses humeurs ont leurs onglets.
    fiche(p, f) {
      const C = S.fiche_champs, lignes = txt => Math.max(2, String(txt).split('\n').reduce((n, l) => n + Math.max(1, Math.ceil(l.length / 110)), 0));
      return `<div class="carte"><h2>Sa fiche</h2><p class="aide" style="margin:2px 0 8px">Elle part dans le prompt dès qu'une question est pour ce poste. « Siège » : jamais donnée aux consultants ni aux franchisés. Son rapport est dans l'onglet Rapport, ses points de contrôle dans Questions et contrôles, ses humeurs dans Ses 5 humeurs.</p>
        <div class="defile"><table class="grille edit-tab fiche-tab"><thead><tr><th style="width:210px">Champ</th><th>Ce que dit la fiche</th><th style="width:100px" class="c">Qui le voit</th><th style="width:90px" class="c">État</th><th style="width:190px"></th></tr></thead><tbody>
        ${Object.entries(C).filter(([k]) => !k.startsWith('humeur_') && !['rapport', 'controles', 'competences'].includes(k)).map(([k, nom]) => { const mod = M.modifie(p.id, k), txt = f.fiche[k] || ''; return `<tr data-champ="${k}">
          <td><b>${esc(nom)}</b></td>
          <td><textarea data-fiche-t rows="${lignes(txt)}">${esc(txt)}</textarea></td>
          <td class="c">${S.fiche_partagee.includes(k) ? '<small style="display:inline">tous</small>' : '<span class="etiq">siège</span>'}</td>
          <td class="c">${mod ? '<span class="etiq vert">modifié</span>' : '<small style="display:inline">d\'origine</small>'}</td>
          <td class="actions">${mod ? `<button class="btn petit" data-origine="${k}">Version d'origine</button>` : ''}<button class="btn petit fonce" data-ficheok="${k}">Enregistrer</button></td></tr>`; }).join('')}</tbody></table></div></div>`;
    },
    // ses 5 humeurs (29/11/2026, Sam : « H1 de 90 à 95 : dans un tableau, c'est deux variables, avec le ton qui va avec ») :
    // l'échelle du poste en % de l'objectif — de, à, le ton — et ce qui le met dans chaque humeur ; celle de maintenant marquée
    humeurs(p, f) {
      const g = J.g(p.id), e = g.echelle, m = g.mesure, now = m && m.humeur, normal = J.humeurDe(e, 100);
      const num = (n, k) => `<input type="number" step="any" data-e="${n}.${k}" value="${e[n][k] === null ? '' : esc(e[n][k])}" placeholder="${k === 'de' ? 'sans bas' : 'sans haut'}" style="width:96px">`;
      return `${J.chaine(p, 3)}<div class="carte" data-echelle="${p.id}"><div class="ligne"><h2 style="margin:0">Son échelle : chaque humeur, de … à … % de l'objectif, et le ton qui va avec</h2><span class="esp"></span><span>Maintenant : ${J.resume(p.id)}</span></div>
        <p class="aide" style="margin:6px 0 8px">Le score pondéré de ses questions (onglet Questions et contrôles) tombe dans une ligne : c'est son humeur, son portrait et son ton (ses réponses, ses rapports). De ≤ score < à ; vide = sans borne. Le point haut d'une question vaut 115 %, son point bas 85 % ; le normal, 100 %, ${normal === 3 ? 'tombe en H3.' : `<span class="etiq rouge">tombe en H${normal}, pas en H3</span>.`}</p>
        <div class="defile"><table class="grille edit-tab humeurs-tab"><thead><tr><th style="width:84px"></th><th style="width:150px">Humeur</th><th style="width:110px">De (%)</th><th style="width:110px">À (%)</th><th>Le ton qui va avec</th><th>Ce qui le met dans cette humeur</th><th style="width:120px"></th></tr></thead><tbody>
        ${[1, 2, 3, 4, 5].map(n => { const k = 'humeur_' + n, mod = M.modifie(p.id, k), txt = f.fiche[k] || ''; return `<tr class="${now === n ? 'maintenant' : ''}" data-champ="${k}">
          <td><img src="${M.humeur(p, n)}" alt="" class="portrait-h"></td>
          <td>${J.hb(n)} <b>${esc(S.humeurs.bilans[n])}</b>${now === n ? `<br><span class="etiq vert">maintenant · ${J.pct(m.score)}</span>` : ''}${n === 3 ? '<br><small class="aide" style="display:inline">le normal</small>' : ''}</td>
          <td>${num(n, 'de')}</td><td>${num(n, 'a')}</td>
          <td><textarea data-e="${n}.ton" rows="3">${esc(e[n].ton)}</textarea></td>
          <td><textarea data-fiche-t rows="${Math.max(3, Math.ceil(txt.length / 60))}">${esc(txt)}</textarea>${mod ? '<span class="etiq">modifié</span>' : ''}</td>
          <td class="actions">${mod ? `<button class="btn petit" data-origine="${k}" title="Version d'origine">↺</button>` : ''}<button class="btn petit" data-ficheok="${k}" title="Enregistrer « ce qui le met dans cette humeur »">Enregistrer</button></td></tr>`; }).join('')}</tbody></table></div>
        <div class="ligne" style="margin-top:10px"><span class="aide" style="margin:0">« Enregistrer l'échelle » garde les « de », « à » et les tons ; chaque « Enregistrer » de ligne garde « ce qui le met dans cette humeur » (sa fiche).</span><span class="esp"></span><button class="btn fonce" data-echelle-ok>Enregistrer l'échelle</button></div></div>`;
    },
    questions(p) { return J.chaine(p, 1) + J.tableau(p) + J.magasins(p); },
    // le scoring, en tableau : de chaque question à la contribution, au score, puis à l'humeur et au ton
    scoring(p) {
      const g = J.g(p.id), m = g.mesure, e = g.echelle, qs = J.questions(p).filter(x => x.poids !== null);
      const ps = qs.map(x => ({ x, me: J.mesure(p.id, x.cle) })), compte = ps.filter(({ x, me }) => x.poids > 0 && me && me.pct !== null && me.pct !== undefined);
      const sp = compte.reduce((a, { x }) => a + x.poids, 0), sc = compte.reduce((a, { x, me }) => a + x.poids * me.pct, 0), score = sp ? Math.round(sc / sp * 10) / 10 : null, h = score !== null ? J.humeurDe(e, score) : null;
      const rep = (x, me) => !me ? '<small class="aide">pas mesuré</small>' : x.sorte === 'ouinon' ? `✅ ${me.oui} · ❌ ${me.non}` : me.erreur && me.valeur === null ? '<span class="etiq rouge">❓</span>' : J.nb(me.valeur) + esc(J.u(x.item));
      const ligne = ({ x, me }, i) => { const ok = x.poids > 0 && me && me.pct !== null && me.pct !== undefined;
        return `<tr class="${ok ? '' : 'hors'}"><td class="n">${i + 1}</td><td><b>${esc(x.q)}</b></td><td><span class="sorte s-${x.sorte}">${J.SORTES[x.sorte][0]}</span></td><td class="c">${rep(x, me)}</td>
          <td class="c">${me && me.pct !== null && me.pct !== undefined ? `<b>${J.pct(me.pct)}</b> ${J.hb(J.humeurDe(e, me.pct))}` : '—'}</td><td class="c"><b>${x.poids}</b></td><td class="c">${ok && sp ? Math.round(x.poids / sp * 100) + ' %' : '—'}</td>
          <td class="c">${ok ? `${x.poids} × ${J.nb(me.pct)} = <b>${J.nb(Math.round(x.poids * me.pct * 10) / 10)}</b>` : `<small>${x.poids ? 'pas de réponse : hors du score' : 'poids 0 : hors du score'}</small>`}</td></tr>`; };
      const nr = J.questions(p).length - qs.length;
      return `${J.chaine(p, 2)}<div class="carte"><div class="ligne"><h2 style="margin:0">Le scoring : de chaque question au score du poste</h2><span class="esp"></span><button class="btn petit" data-jauge-mesurer>Mesurer maintenant</button></div>
        <p class="aide" style="margin:4px 0 8px">Chaque réponse en % de l'objectif (son point haut = 115 %, son point bas = 85 %), multipliée par son poids ; la somme, divisée par la somme des poids, donne le score.${nr ? ` Les ${nr} question(s) « dans son rapport » n'y entrent pas : le poste y répond dans son rapport.` : ''}${m ? ` Mesuré ${quand(m.le)}.` : ''}</p>
        ${ps.length ? `<div class="defile"><table class="grille q-tab scoring-tab"><thead><tr><th class="n">#</th><th>La question</th><th>Sorte</th><th class="c">Réponse</th><th class="c">% de l'objectif</th><th class="c">Poids</th><th class="c">Part du score</th><th class="c">Contribution (poids × %)</th></tr></thead>
          <tbody>${ps.map(ligne).join('')}</tbody>
          <tfoot><tr><td></td><td colspan="4"><b>Le score du poste</b><small>Σ contributions ÷ Σ poids = ${J.nb(Math.round(sc * 10) / 10)} ÷ ${sp}</small></td><td class="c"><b>${sp}</b></td><td class="c">100 %</td>
            <td class="c"><b class="score">${score !== null ? J.pct(score) : '—'}</b> ${J.hb(h)}</td></tr></tfoot></table></div>` : '<p class="vide">Aucune question pondérée : ajoute-les dans « 1. Questions et contrôles ».</p>'}</div>
        <div class="carte"><h2>Où tombe le score : son humeur et son ton</h2><p class="aide" style="margin:2px 0 8px">Son échelle (réglée dans « 3. Ses 5 humeurs ») : la ligne où tombe le score donne son humeur, son portrait et le ton de ses réponses et de ses rapports.</p>
          <div class="defile"><table class="grille humeurs-tab"><thead><tr><th style="width:70px"></th><th style="width:170px">Humeur</th><th class="c" style="width:150px">Son score</th><th>Le ton qui va avec</th></tr></thead><tbody>
          ${[1, 2, 3, 4, 5].map(n => `<tr class="${h === n ? 'maintenant' : ''}"><td><img src="${M.humeur(p, n)}" alt="" class="portrait-h" style="width:56px"></td><td>${J.hb(n)} <b>${esc(S.humeurs.bilans[n])}</b>${h === n ? `<br><span class="etiq vert">maintenant · ${J.pct(score)}</span>` : ''}</td>
            <td class="c tr-cell ${h === n ? 'on h' + n : ''}">${J.borne(e[n])}</td><td>${esc(e[n].ton)}</td></tr>`).join('')}</tbody></table></div></div>
        ${m && m.magasins && m.magasins.length ? `<div class="carte"><h2>Le scoring magasin par magasin</h2><div class="defile"><table class="grille" style="max-width:720px"><thead><tr><th>Magasin</th><th class="c">Score</th><th class="c">Humeur</th></tr></thead><tbody>
          ${m.magasins.map(x => `<tr><td><b>${esc(x.magasin)}</b></td><td class="c">${J.pct(x.score)}</td><td class="c">${J.hb(x.humeur)} ${esc(S.humeurs.bilans[x.humeur])}</td></tr>`).join('')}</tbody></table></div></div>` : ''}`;
    },
    formation(p, f) {
      const C = S.fiche_champs;
      return `${f.propositions.length ? `<div class="carte" style="box-shadow:0 0 0 2px var(--rubis)"><h2>À valider (${f.propositions.length})</h2>${f.propositions.map(x => `<div class="prop" data-prop="${x.id}">
          <small class="aide">${x.genre === 'fiche' ? 'Fiche · ' + esc(C[x.champ] || x.champ) : 'Leçon'} · proposée par ${esc(SOURCES[x.source] || x.source)} · ${quand(x.cree)}${x.raison ? ' · ' + esc(x.raison) : ''}</small>
          <textarea data-t style="min-height:${x.genre === 'fiche' ? 120 : 52}px;margin-top:4px">${esc(x.texte)}</textarea>
          <div class="ligne" style="margin-top:6px"><span class="esp"></span><button class="btn petit" data-refuser="${x.id}">Refuser</button><button class="btn petit fonce" data-valider="${x.id}">Valider</button></div></div>`).join('')}</div>` : ''}
        <div class="page-deux"><div class="carte"><div class="ligne"><h2 style="margin:0">Former le poste</h2><span class="esp"></span><button class="btn fonce" data-reviser>Former maintenant</button></div>
            <p class="aide" style="margin:6px 0 0">Troop relit la fiche, les leçons et les dernières réponses de ce poste, et propose des améliorations (un appel à Claude, sur ton budget du jour). Tu valides ce qui te va.${f.revise_le ? ' Dernière formation : ' + quand(f.revise_le) + '.' : ''}</p>
            <h2 style="margin-top:18px">Nouvelle leçon</h2><textarea id="l-txt" maxlength="600" style="min-height:70px" placeholder="ex. « Le CA se compare toujours au même jour de la semaine l'an passé. »"></textarea>
            <div class="ligne" style="margin-top:6px"><label class="interrupteur"><input type="checkbox" id="l-part"><small>partagée avec consultants et franchisés</small></label><span class="esp"></span><button class="btn" id="l-ok">Ajouter</button></div></div>
          <div class="carte"><h2>Ce qu'il a appris (${f.lecons.length})</h2><p class="aide">Une idée par leçon. Elles priment sur la fiche. « Partagée » : aussi quand il répond à un consultant ou un franchisé.</p>
            ${f.lecons.length ? f.lecons.map(x => `<div class="ligne lecon"><div style="flex:1">${esc(x.texte)}<small class="aide" style="display:block;margin:2px 0 0">${esc(SOURCES[x.source] || x.source)} · ${quand(x.maj)}</small></div>
              <label class="interrupteur" title="Partagée avec consultants et franchisés"><input type="checkbox" data-partage="${x.id}" ${+x.partage ? 'checked' : ''}><small>partagée</small></label><button class="btn petit" data-retirer="${x.id}">Retirer</button></div>`).join('') : '<p class="vide" style="padding:4px 0">Rien encore.</p>'}</div></div>`;
    },
    rapport(p) {
      return `<div class="carte" data-rap="${p.id}"><h2>Son rythme</h2>${M.rythme(p, true)}</div>
        <div class="carte zone"><h2>Le rapport du cockpit qu'il reprend : ses KPI</h2>${M.blocs(p)}</div>
        <div class="carte"><h2>Les appels à l'API que génère son rapport</h2>${M.appels(p)}</div>
        <div class="carte zone"><h2>Son rapport : ce qu'il contient${M.modifie(p.id, 'rapport') ? ' <span class="etiq vert">modifié</span>' : ''}</h2><p class="aide" style="margin:2px 0 6px">Ses questions et contrôles (le tableau de l'onglet Questions et contrôles) ouvrent le rapport ; puis ces sections.</p>${M.modele(p)}</div>
        <div class="carte"><h2>Ses derniers rapports</h2>${M.derniers(p, 5)}</div>`;
    },
    historique(p, f) {
      const C = S.fiche_champs;
      return `<div class="carte">${f.historique.map(x => `<div class="rap-dernier"><small class="aide">#${x.id} · ${x.genre === 'fiche' ? esc(C[x.champ] || x.champ) : 'leçon'} · ${esc(x.statut)} · ${esc(SOURCES[x.source] || x.source)} · ${quand(x.maj)}</small>
        <div style="white-space:pre-wrap">${esc(String(x.texte).slice(0, 600))}</div>${x.genre === 'fiche' && x.statut === 'remplace' ? `<button class="btn petit" data-revenir="${x.id}">Revenir à cette version</button>` : ''}</div>`).join('') || '<p class="vide">Rien encore.</p>'}</div>`;
    },
  };
  function pagePoste(id) {
    const p = S.postes.find(x => x.id === id); if (!p) { section = 'postes'; return SECTIONS.postes(); }
    const f = M.fo(id), r = S.rapports[id], cs = M.ctrlsDe(id);
    if (!ONGLET[onglet]) onglet = 'resume';
    const pastille = { formation: f.propositions.length, questions: J.questions(p).length, savoir: T.compLire(f.fiche.competences).length };
    return `<div class="poste-tete"><img src="../${esc(p.portrait)}" alt=""><div><h1 style="margin:0">${esc(p.nom)}</h1>
        <small class="aide">${esc(p.prend)}</small></div><span class="esp"></span>${p.actif ? '<span class="etiq vert">actif</span>' : '<span class="etiq">inactif</span>'}
        <button class="btn petit fonce" data-rap-go="${p.id}">Faire le rapport maintenant</button></div>
      <nav class="onglets" role="tablist">${ONGLETS.map(([k, n]) => `<button role="tab" data-onglet="${k}" aria-selected="${k === onglet}" class="${k === onglet ? 'on' : ''}">${n}${pastille[k] ? ` <span class="pastille">${pastille[k]}</span>` : ''}</button>`).join('')}</nav>
      <div class="onglet-corps">${ONGLET[onglet](p, f, r, cs)}</div>`;
  }
  const posteId = () => section.startsWith('poste:') ? section.slice(6) : '';
  function adresse() { history.replaceState(null, '', '#' + section + (posteId() ? '/' + onglet : '')); }
  function aller(s) { [section, onglet] = String(s).split('/'); onglet = onglet || 'resume'; adresse(); rendre(); window.scrollTo(0, 0); }

  // --- un contrôle automatique (29/11/2026, Sam : « certaines questions ont une API spécifique, avec un si oui et un si
  // non ; la réponse peut être une notification ou un SMS »)
  function ctrlTiroir(poste, id) {
    const x = id ? S.controles.find(c => c.id === id) : { poste, question: '', source: 'cockpit', chemin: '', champ: '', operateur: '>=', valeur: '', heure: '', actif: 0,
      si_oui_action: 'rien', si_oui_dest: 'pdg', si_oui_numero: '', si_oui_message: '', si_non_action: 'notification', si_non_dest: 'pdg', si_non_numero: '', si_non_message: '{question} Non pour {magasin} ({valeur}).' };
    const C = S.ctrl, opt = (o, v) => Object.entries(o).map(([k, n]) => `<option value="${k}" ${k === v ? 'selected' : ''}>${esc(n)}</option>`).join('');
    const cas = c => `<div class="carte"><h2>Si ${c}</h2><div class="ligne"><label class="champ">Action<select data-c="si_${c}_action">${opt(C.actions, x['si_' + c + '_action'])}</select></label>
      <label class="champ">À qui<select data-c="si_${c}_dest">${opt(C.destinataires, x['si_' + c + '_dest'])}</select></label>
      <label class="champ">Numéro (si « un numéro »)<input type="tel" data-c="si_${c}_numero" value="${esc(x['si_' + c + '_numero'])}" placeholder="+32…"></label></div>
      <label class="champ large" style="margin-top:8px">Message<input type="text" data-c="si_${c}_message" value="${esc(x['si_' + c + '_message'])}" maxlength="300" placeholder="{magasin}, {valeur}, {question}"></label></div>`;
    const d = document.createElement('div'); d.className = 'tiroir';
    d.innerHTML = `<div><div class="ligne" style="margin-bottom:12px"><h1 style="margin:0">${id ? 'Contrôle #' + id : 'Nouveau contrôle'}</h1><span class="esp"></span><button class="btn" data-fermer>Fermer</button></div>
      <div class="carte"><label class="champ large">La question (oui / non)<input type="text" data-c="question" value="${esc(x.question)}" maxlength="200" placeholder="Les tâches du jour de chaque magasin sont-elles faites ?"></label>
        <div class="ligne" style="margin-top:8px"><label class="champ">Source<select data-c="source">${opt(C.sources, x.source)}</select></label>
        <label class="champ large">Route (GET ; {shop} = chaque magasin ; {hier}, {mois}…)<input type="text" data-c="chemin" value="${esc(x.chemin)}" placeholder="/ventes/semaines?shop={shop}&vue=semaine&n=2"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ">Liste (tous les magasins d'un coup)<input type="text" data-c="liste" value="${esc(x.liste || '')}" placeholder="magasins"></label>
          <label class="champ">Champ du magasin<input type="text" data-c="groupe" value="${esc(x.groupe || '')}" placeholder="nom"></label>
          <label class="champ large">Filtre<input type="text" data-c="filtre" value="${esc(x.filtre || '')}" placeholder="date={hier}"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ large">Le chiffre à lire (a.b, dernier, # = combien ; liste : taux, ou #etat=a_noter)<input type="text" data-c="champ" value="${esc(x.champ)}" placeholder="semaines.dernier.tickets"></label>
        <label class="champ">Règle<select data-c="operateur">${opt(C.operateurs, x.operateur)}</select></label><label class="champ">Valeur<input type="text" data-c="valeur" value="${esc(x.valeur)}"></label></div>
        <div class="ligne" style="margin-top:8px"><label class="champ">Chaque jour à (vide = avec le rapport du poste)<input type="text" data-c="heure" value="${esc(x.heure)}" placeholder="18:00" maxlength="5"></label>
        <label class="interrupteur" style="margin-top:16px"><input type="checkbox" data-c="actif" ${x.actif ? 'checked' : ''}>actif</label></div></div>
      ${cas('oui')}${cas('non')}
      <div id="ctrl-test"></div>
      <div class="ligne">${id ? '<button class="btn" id="ctrl-suppr">Supprimer</button>' : ''}<span class="esp"></span>${id ? '<button class="btn" id="ctrl-essai">Tester (rien n\'est envoyé)</button>' : ''}<button class="btn fonce" id="ctrl-ok">Enregistrer</button></div>
      <p class="aide" style="margin-top:10px">Une même alerte part une fois par jour et par magasin. Les SMS partent sans confirmation à l'écran : c'est toi qui les règles ici.</p></div>`;
    document.body.appendChild(d);
    const lire = () => { const o = { op: 'controle', id: id || 0, poste }; d.querySelectorAll('[data-c]').forEach(e => { o[e.dataset.c] = e.type === 'checkbox' ? e.checked : e.value; }); return o; };
    d.addEventListener('click', async e => {
      if (e.target === d || e.target.closest('[data-fermer]')) { d.remove(); return; }
      if (e.target.id === 'ctrl-ok') { if (await enregistrer(lire(), 'Contrôle enregistré.')) { d.remove(); if (!id && S.controle_id) ctrlTiroir(poste, S.controle_id); } }
      if (e.target.id === 'ctrl-suppr' && confirm('Supprimer ce contrôle ?')) { if (await enregistrer({ op: 'controle_supprimer', id }, 'Contrôle supprimé.')) d.remove(); }
      if (e.target.id === 'ctrl-essai') { if (await enregistrer({ op: 'controle_tester', id }, 'Essai fait (rien n\'est envoyé).')) ctrlEssai(d.querySelector('#ctrl-test')); }
    });
  }
  function ctrlEssai(el) {
    const t = S.controle_test; if (!t || !el) return;
    el.innerHTML = `<div class="carte"><h2>Essai</h2><table class="grille"><tr><th>Magasin</th><th>Valeur lue</th><th>Réponse</th></tr>${t.lignes.map(l => `<tr><td>${esc(l.magasin)}</td><td>${esc(l.erreur || (l.valeur === null ? '—' : String(l.valeur)))}</td>
      <td>${l.oui === null ? '❓' : l.oui ? '✅ oui' : '❌ non'}</td></tr>`).join('')}</table></div>`;
  }

  // --- le tiroir d'une personne
  function tiroir(id) {
    const p = id ? S.acces.personnes.find(x => x.id === id) : { id: 0, nom: '', telephone: '', profil: 'franchise', magasins: [], plus: [], moins: [], budget: null, actif: 1, note: '' };
    const mags = new Map((S.magasins || []).map(m => [m.id, m.nom]));
    p.magasins.forEach(m => { if (!mags.has(m.id)) mags.set(m.id, m.nom); });
    const choisi = new Set(p.magasins.map(m => m.id));
    const etat = f => p.plus.includes(f) ? 'plus' : p.moins.includes(f) ? 'moins' : 'profil';
    const d = document.createElement('div'); d.className = 'tiroir';
    d.innerHTML = `<div><div class="ligne" style="margin-bottom:12px"><h1 style="margin:0">${id ? esc(p.nom) : 'Nouvelle personne'}</h1><span class="esp"></span><button class="btn" data-fermer>Fermer</button></div>
      <div class="carte"><div class="ligne"><label class="champ large">Nom<input type="text" id="t-nom" value="${esc(p.nom)}" maxlength="120"></label>
        <label class="champ">Téléphone (connexion à l'ERP)<input type="tel" id="t-tel" value="${esc(p.telephone)}" placeholder="+32470…"></label></div>
        <div class="ligne"><label class="champ">Profil<select id="t-profil">${Object.entries(S.acces.noms_profils).map(([k, n]) => `<option value="${k}" ${k === p.profil ? 'selected' : ''}>${n}</option>`).join('')}</select></label>
        <label class="champ">Budget €/jour (vide = celui du profil)<input type="number" min="0" step="0.1" id="t-budget" value="${p.budget ?? ''}"></label>
        <label class="interrupteur" style="margin-top:16px"><input type="checkbox" id="t-actif" ${p.actif ? 'checked' : ''}>actif</label></div>
        <label class="champ large" style="margin-top:10px">Note<input type="text" id="t-note" value="${esc(p.note || '')}" maxlength="500"></label></div>
      <div class="carte"><h2>Magasins</h2><p class="aide">Ceux qu'il peut demander à Troop. L'ERP limite déjà à ses droits ; ici, tu peux restreindre.</p>
        <div class="magasins">${[...mags].sort((a, b) => String(a[1]).localeCompare(b[1])).map(([i, n]) => `<label><input type="checkbox" data-mag="${i}" data-nom="${esc(n)}" ${choisi.has(i) ? 'checked' : ''}>${esc(n || '#' + i)}</label>`).join('') || '<small class="aide">Liste des magasins indisponible.</small>'}</div></div>
      <div class="carte"><h2>Fonctions</h2><p class="aide">« Profil » suit le profil ; « Oui » l'ouvre à lui seul ; « Non » la lui ferme.</p>
        <div class="fonctions">${S.acces.fonctions.map(f => `<div>${esc(f.nom)}${f.sensible ? ' <span class="etiq rouge">sensible</span>' : ''}<small>${esc(f.description)}</small></div>
          <div class="tri" data-fn="${f.id}">${['profil', 'plus', 'moins'].map(v => `<button type="button" data-v="${v}" class="${etat(f.id) === v ? 'on' : ''}">${{ profil: 'Profil', plus: 'Oui', moins: 'Non' }[v]}</button>`).join('')}</div>`).join('')}</div></div>
      <div class="ligne"><span class="esp"></span><button class="btn fonce" id="t-ok">Enregistrer</button></div></div>`;
    document.body.appendChild(d);
    d.addEventListener('click', e => {
      if (e.target === d || e.target.closest('[data-fermer]')) { d.remove(); return; }
      const b = e.target.closest('.tri button'); if (b) { b.parentNode.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); }
    });
    d.querySelector('#t-ok').onclick = async () => {
      const fn = v => [...d.querySelectorAll('.tri')].filter(t => t.querySelector('.on')?.dataset.v === v).map(t => t.dataset.fn);
      const ok = await enregistrer({ op: 'personne', id: p.id, nom: d.querySelector('#t-nom').value, telephone: d.querySelector('#t-tel').value,
        profil: d.querySelector('#t-profil').value, budget: d.querySelector('#t-budget').value, actif: d.querySelector('#t-actif').checked, note: d.querySelector('#t-note').value,
        magasins: [...d.querySelectorAll('[data-mag]:checked')].map(x => ({ id: +x.dataset.mag, nom: x.dataset.nom })), plus: fn('plus'), moins: fn('moins') });
      if (ok) d.remove();
    };
  }

  // --- les gestes de chaque section
  function brancher() {
    const c = $('#corps'), pid = posteId();
    if (section === 'acces') {
      $('#ouvert').onchange = e => enregistrer({ op: 'ouverture', ouvert: e.target.checked }, e.target.checked ? 'Troop est ouvert : chacun se connecte avec l\'ERP.' : 'Troop est fermé : le siège seulement.');
      $('#pdg-ok').onclick = () => enregistrer({ op: 'pdg', telephones: $('#pdg-tel').value });
      const profils = () => { const o = {}; ['consultant', 'franchise'].forEach(p => { o[p] = { fonctions: [...c.querySelectorAll(`[data-pf="${p}"]:checked`)].map(x => x.dataset.f), budget: c.querySelector(`[data-budget="${p}"]`).value || '0' }; }); return o; };
      c.querySelectorAll('[data-pf], [data-budget]').forEach(x => { x.onchange = () => enregistrer({ op: 'profils', profils: profils() }); });
    }
    if (section === 'personnes') c.querySelectorAll('[data-edit]').forEach(b => { b.onclick = () => tiroir(+b.dataset.edit); });
    if (section === 'budget') $('#b-ok').onclick = () => enregistrer({ op: 'budget', pdg: $('#b-pdg').value, audit: $('#b-audit').value, reseau: $('#b-reseau').value });
    if (section === 'postes') $('#f-auto').onchange = e => enregistrer({ op: 'formation_auto', auto: e.target.checked }, e.target.checked ? 'Les leçons de tes corrections s\'appliquent tout de suite.' : 'Les leçons attendent ta validation.');
    if (section === 'postes' || pid) c.querySelectorAll('[data-poste-ok]').forEach(b => { b.onclick = () => {
      const el = c.querySelector(`[data-poste="${b.dataset.posteOk}"]`), o = { op: 'poste', id: b.dataset.posteOk };
      el.querySelectorAll('[data-k]').forEach(x => { o[x.dataset.k] = x.type === 'checkbox' ? x.checked : x.value; });
      enregistrer(o, 'Poste enregistré.');
    }; });
    if (section === 'humeurs') {
      $('#jauges-mesurer').onclick = e => { e.target.disabled = true; enregistrer({ op: 'jauge_mesurer', poste: 'tous' }, 'Tous les postes mesurés.'); };
      $('#h-ok').onclick = () => { const b = {}; c.querySelectorAll('[data-bilan]').forEach(x => { b[x.dataset.bilan] = x.value; }); enregistrer({ op: 'humeurs', bilans: b, crier: $('#crier').checked }); };
      c.querySelectorAll('[data-par]').forEach(x => {
        x.oninput = () => { c.querySelector(`[data-val="${x.dataset.par}"]`).textContent = x.value; };
        x.onchange = () => enregistrer({ op: 'parametre', cle: x.dataset.par, valeur: +x.value }, 'Caractère mis à jour.');
      });
    }
    if (section === 'rapports' || pid) {
      const lire = id => { const el = c.querySelector(`[data-rap="${id}"]`), o = { op: 'rapport_cfg', poste: id }; el.querySelectorAll('[data-r]').forEach(x => { o[x.dataset.r] = x.value; }); return o; };
      c.querySelectorAll('[data-r="frequence"]').forEach(x => { x.onchange = () => { const id = x.closest('[data-rap]').dataset.rap, o = lire(id); if (o.frequence === 'semaine' || o.frequence === 'mois') o.jour = 1; if (!o.heure) o.heure = '08:00'; enregistrer(o, 'Rythme enregistré.'); }; });
      c.querySelectorAll('[data-rap-ok]').forEach(b => { b.onclick = () => enregistrer(lire(b.dataset.rapOk), 'Rythme enregistré.'); });
      c.querySelectorAll('[data-ctrl-new]').forEach(b => { b.onclick = () => ctrlTiroir(b.dataset.ctrlNew, 0); });
      c.querySelectorAll('[data-ctrl-edit]').forEach(b => { b.onclick = () => { const x = S.controles.find(k => k.id === +b.dataset.ctrlEdit); ctrlTiroir(x.poste, x.id); }; });
      c.querySelectorAll('[data-ctrl-test]').forEach(b => { b.onclick = async () => { const x = S.controles.find(k => k.id === +b.dataset.ctrlTest);
        if (await enregistrer({ op: 'controle_tester', id: x.id }, 'Essai fait (rien n\'est envoyé).')) { ctrlTiroir(x.poste, x.id); ctrlEssai(document.querySelector('#ctrl-test')); } }; });
      c.querySelectorAll('[data-blocs-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'rapport_blocs', poste: b.dataset.blocsOk, blocs: [...b.closest('.zone').querySelectorAll('[data-bloc]:checked')].map(x => x.dataset.bloc) }, 'Blocs du cockpit enregistrés.'); });
      c.querySelectorAll('[data-controles-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'fiche', poste: b.dataset.controlesOk, champ: 'controles', texte: T.ctrlEcrire(T.lire(b.closest('.zone').querySelector('[data-tab="controles"]'))) }, 'Points de contrôle enregistrés (nouvelle version de la fiche).'); });
      c.querySelectorAll('[data-modele-ok]').forEach(b => { b.onclick = () => enregistrer({ op: 'fiche', poste: b.dataset.modeleOk, champ: 'rapport', texte: (z => T.rapEcrire(z.querySelector('[data-rap-tete]').value, T.lire(z.querySelector('[data-tab="sections"]')), z.querySelector('[data-rap-graph]').value, z.querySelector('[data-rap-notes]')?.value || ''))(b.closest('.zone')) }, 'Modèle de rapport enregistré (nouvelle version de la fiche).'); });
      const mx = $('#mx-ok');
      if (mx) mx.onclick = async () => {
        const par = {}; c.querySelectorAll('[data-mx]').forEach(x => { (par[x.dataset.mx] ||= []); if (x.checked) par[x.dataset.mx].push(x.dataset.bloc); });
        const meme = (a, b) => [...a].sort().join() === [...b].sort().join(), changes = Object.entries(par).filter(([id, b]) => !meme(b, S.rapports[id].blocs));
        if (!changes.length) { toast('Rien n\'a changé.'); return; }
        mx.disabled = true;
        for (const [id, b] of changes) { try { S = await api({ op: 'rapport_blocs', poste: id, blocs: b }); } catch (e) { toast(e.message); break; } }
        toast(changes.length + ' poste(s) enregistré(s).'); rendre();
      };
      const tous = $('#rap-tous');
      if (tous) tous.onclick = async e => { if (!confirm('Lancer maintenant un rapport pour chaque poste ? (un appel à Claude par poste, sur ton budget du jour)')) return; e.target.disabled = true;
        if (await enregistrer({ op: 'rapports_tous' }, 'Rapports lancés.')) { const r = S.rapports_tous || {}, ok = Object.values(r).filter(v => typeof v === 'number').length;
          toast(ok + ' rapport(s) lancé(s)' + (ok < Object.keys(r).length ? ' ; ' + Object.entries(r).filter(([, v]) => typeof v !== 'number').map(([k, v]) => k + ' : ' + v).join(' ; ') : '') + '. Ils arrivent dans Troop, onglet Questions.'); } else e.target.disabled = false; };
      c.querySelectorAll('[data-rap-go]').forEach(b => { b.onclick = async () => { b.disabled = true; if (await enregistrer({ op: 'rapport_lancer', poste: b.dataset.rapGo }, 'Rapport lancé : il arrive dans Troop d\'ici quelques minutes.')) return; b.disabled = false; }; });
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
    if ('echelleOk' in b.dataset) { const e = {}; c0(b).querySelectorAll('[data-e]').forEach(x => { const [n, k] = x.dataset.e.split('.'); (e[n] ||= {})[k] = x.value; }); enregistrer({ op: 'echelle', poste: id, echelle: e }, 'Échelle enregistrée : son humeur et son ton la suivent.'); return; }
    if ('jaugeMesurer' in b.dataset) { b.disabled = true; enregistrer({ op: 'jauge_mesurer', poste: id }, 'Mesuré.'); return; }
    if ('jaugeOrigine' in b.dataset) { if (confirm('Revenir aux questions « chiffre » d\'origine de ce poste ?')) enregistrer({ op: 'jauge_origine', poste: id }, 'Questions d\'origine reprises.'); return; }
    if (b.dataset.valider) enregistrer({ op: 'savoir_valider', id: +b.dataset.valider, texte: b.closest('[data-prop]').querySelector('[data-t]').value }, 'Validé : le poste l\'applique dès la prochaine question.');
    else if (b.dataset.refuser) enregistrer({ op: 'savoir_refuser', id: +b.dataset.refuser }, 'Refusé.');
    else if (b.dataset.retirer) enregistrer({ op: 'savoir_retirer', id: +b.dataset.retirer }, 'Leçon retirée.');
    else if (b.dataset.revenir) enregistrer({ op: 'savoir_revenir', id: +b.dataset.revenir }, 'Version reprise.');
    else if (b.dataset.origine) enregistrer({ op: 'fiche_origine', poste: id, champ: b.dataset.origine }, 'Version d\'origine reprise.');
    else if (b.dataset.competencesOk) enregistrer({ op: 'fiche', poste: id, champ: 'competences', texte: T.compEcrire(T.lire(b.closest('.zone').querySelector('[data-tab="competences"]'))) }, 'Ce qu\'il sait faire : enregistré (nouvelle version de sa fiche).');
    else if (b.dataset.ficheok) enregistrer({ op: 'fiche', poste: id, champ: b.dataset.ficheok, texte: (b.closest('[data-champ]').querySelector('[data-fiche-t]') || b.closest('[data-champ]').querySelector('textarea')).value }, 'Fiche enregistrée (nouvelle version).');
    else if (b.id === 'l-ok') enregistrer({ op: 'lecon', poste: id, texte: $('#l-txt').value, partage: $('#l-part').checked }, 'Leçon apprise.');
    else if ('reviser' in b.dataset) {
      b.disabled = true; b.textContent = 'Troop relit le poste… (30 s à 1 min)';
      if (await enregistrer({ op: 'reviser', poste: id }, 'Formation faite.')) toast(S.revision ? S.revision + ' proposition(s) à valider.' : 'Rien à améliorer pour le moment.');
      else { b.disabled = false; b.textContent = 'Former maintenant'; }
    }
  });
  $('#corps').addEventListener('change', e => { const x = e.target.closest('[data-partage]'); if (x && posteId()) enregistrer({ op: 'savoir_partage', id: +x.dataset.partage, partage: x.checked }, x.checked ? 'Partagée.' : 'Gardée au siège.'); });

  function rendre() {
    const att = id => M.fo(id).propositions.length, tout = S.postes.reduce((n, p) => n + att(p.id), 0);
    // la bande des postes (en haut, horizontale) : chacun à son humeur mesurée, son score et ses propositions à valider
    $('#bande-postes').innerHTML = `<button data-s="postes" class="bp tous ${section === 'postes' ? 'on' : ''}">Tous les<br>postes${tout ? ` <span class="pastille">${tout}</span>` : ''}</button>`
      + S.postes.map(p => { const m = J.g(p.id).mesure, h = m && m.humeur;
        return `<button data-s="poste:${esc(p.id)}" class="bp ${p.actif ? '' : 'off'} ${posteId() === p.id ? 'on' : ''}" title="${esc(p.nom)}${h ? ' · ' + esc(S.humeurs.bilans[h]) : ''}">
          <span class="av"><img src="${h ? M.humeur(p, h) : '../' + esc(p.portrait)}" alt=""><span class="doux ${h ? 'h' + h : ''}">${h ? J.pct(m.score) : p.actif ? 'à mesurer' : 'inactif'}</span></span><b>${esc(p.nom)}</b>
          ${att(p.id) ? `<span class="pastille">${att(p.id)}</span>` : ''}</button>`; }).join('');
    { const on = $('#bande-postes .bp.on'); if (on) on.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
    $('#menu [data-s="postes"]').textContent = 'Tous les postes' + (tout ? ` (${tout})` : '');
    $('#menu').hidden = false;
    const html = posteId() ? pagePoste(posteId()) : (SECTIONS[section] || SECTIONS.acces)();
    document.querySelectorAll('#menu button').forEach(b => b.classList.toggle('on', b.dataset.s === section));
    $('#corps').innerHTML = html;
    $('#qui').innerHTML = S.moi ? `${esc(S.moi.nom)} · ${esc(S.moi.profil_nom)}${S.moi.session ? ' <button class="btn petit" id="sortir">Se déconnecter</button>' : ''}` : '';
    const s = $('#sortir'); if (s) s.onclick = async () => { await fetch('../api/connexion.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Trooper': '1' }, body: '{"op":"deconnexion"}' }); location.reload(); };
    brancher();
  }

  async function charger() { try { S = await api(); rendre(); } catch (e) { if (!['connexion', 'refusé'].includes(e.message)) $('#corps').innerHTML = `<div class="alerte">${esc(e.message)}</div>`; } }

  $('#menu').addEventListener('click', e => { const b = e.target.closest('[data-s]'); if (!b || !S) return; aller(b.dataset.s + (b.dataset.s.startsWith('poste:') ? '/' + onglet : '')); });
  $('#bande-postes').addEventListener('click', e => { const b = e.target.closest('[data-s]'); if (!b || !S) return; aller(b.dataset.s + (b.dataset.s.startsWith('poste:') ? '/' + onglet : '')); });
  window.addEventListener('hashchange', () => { const [s, o] = decodeURIComponent(location.hash.slice(1) || 'acces').split('/'); section = s; onglet = o || 'resume'; if (S) { rendre(); window.scrollTo(0, 0); } });
  charger();
})();
