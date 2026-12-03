// envoi.js : l'envoi en morceaux de l'espace client Trooper.
// Le serveur refuse tout envoi de plus de 2 Mo : le fichier part en morceaux de
// 1 Mo (Blob.slice), un à un, vers ?p=envoi (ouvrir, morceau, finir). Un morceau
// est retenté 3 fois en cas de coupure réseau ; un refus du serveur s'affiche tel quel.
// Sans dépendance. Sans JavaScript (ou sur un vieux navigateur), le formulaire
// classique part comme avant.
//
// Un formulaire en bénéficie s'il porte :
//   data-envoi="<adresse de la route>"   data-retour="<page où revenir après l'envoi>"
//   data-t-progres="Envoi en cours : {n} %"   data-t-fin="…"   data-t-erreur="…"
//   (textes déjà traduits par le serveur) et un champ « _csrf », un champ fichier
//   (input type=file), un champ « type » (ou data-type). Les autres champs
//   (portée, titre, dates…) partent avec la demande « finir ».
(function () {
  'use strict';
  var MORCEAU = 1048576, ESSAIS = 3;
  if (!window.fetch || !window.FormData || !window.Blob || !Blob.prototype.slice) return;

  function pause(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  // Une requête vers la route ; {ok:false, message} pour un refus du serveur, une exception pour une coupure.
  function appeler(url, champs, morceau) {
    var d = new FormData();
    Object.keys(champs).forEach(function (k) { d.append(k, champs[k]); });
    if (morceau) d.append('morceau', morceau, 'morceau');
    return fetch(url, { method: 'POST', body: d, credentials: 'same-origin', headers: { 'Accept': 'application/json' } }).then(function (r) {
      return r.json().then(function (j) { j.statut = r.status; return j; }, function () { throw new Error('reponse'); });
    });
  }

  // 3 essais : une coupure réseau ou une erreur serveur (5xx) se retente, un refus (4xx avec message) non.
  function avecEssais(faire) {
    var n = 0;
    function essai() {
      n++;
      return faire().then(function (j) {
        if (j.ok || j.statut < 500) return j;
        throw new Error('serveur');
      }).catch(function (e) {
        if (n >= ESSAIS) throw e;
        return pause(400 * n).then(essai);
      });
    }
    return essai();
  }

  function brancher(form) {
    var champFichier = form.querySelector('input[type=file]');
    var bouton = form.querySelector('button[type=submit]');
    var barre = document.createElement('progress');
    barre.max = 100; barre.value = 0; barre.hidden = true;
    var etat = document.createElement('p');
    etat.className = 'doux petit'; etat.setAttribute('role', 'status'); etat.setAttribute('aria-live', 'polite');
    var bloc = document.createElement('div');
    bloc.className = 'envoi-suivi'; bloc.hidden = true; bloc.appendChild(barre); bloc.appendChild(etat);
    // Au-dessus du bouton quand il a sa propre rangée dans le formulaire : le bouton reste en bas
    // de sa carte (les « Déposer » de la page Marque restent alignés pendant un envoi).
    var hote = bouton ? bouton.parentNode : form;
    if (hote !== form && hote.parentNode === form) form.insertBefore(bloc, hote); else hote.appendChild(bloc);
    var enCours = false;

    function dire(texte, erreur) {
      etat.textContent = texte;
      etat.className = erreur ? 'petit envoi-erreur' : 'doux petit';
      if (erreur) etat.setAttribute('role', 'alert'); else etat.setAttribute('role', 'status');
    }
    function fini(erreur) {
      enCours = false;
      if (bouton) bouton.disabled = false;
      if (erreur) { bloc.hidden = false; barre.hidden = true; dire(erreur, true); }
    }

    form.addEventListener('submit', function (ev) {
      var fichier = champFichier && champFichier.files && champFichier.files[0];
      if (!fichier || !form.getAttribute('data-envoi')) return;   // rien à découper : envoi classique
      ev.preventDefault();
      if (enCours) return;
      enCours = true;
      if (bouton) bouton.disabled = true;
      var url = form.getAttribute('data-envoi');
      var texteErreur = form.getAttribute('data-t-erreur') || '';
      var csrf = form.elements._csrf ? form.elements._csrf.value : '';
      var type = form.elements.type ? form.elements.type.value : (form.getAttribute('data-type') || '');
      var nb = Math.max(1, Math.ceil(fichier.size / MORCEAU));
      var progres = form.getAttribute('data-t-progres') || '{n} %';
      bloc.hidden = false; barre.hidden = false; barre.value = 0;
      dire(progres.replace('{n}', '0'), false);

      appeler(url, { _csrf: csrf, action: 'ouvrir', nom: fichier.name, taille: String(fichier.size), type: type }).then(function (j) {
        if (!j.ok) throw { refus: j.message };
        var id = j.id, i = 0;
        function suivant() {
          if (i >= nb) return Promise.resolve();
          var index = i;
          var piece = fichier.slice(index * MORCEAU, Math.min(fichier.size, (index + 1) * MORCEAU));
          return avecEssais(function () { return appeler(url, { _csrf: csrf, action: 'morceau', id: id, index: String(index) }, piece); }).then(function (r) {
            if (!r.ok) throw { refus: r.message };
            i++;
            var pct = Math.floor(100 * i / nb);
            barre.value = pct;
            dire(progres.replace('{n}', String(pct)), false);
            return suivant();
          });
        }
        return suivant().then(function () {
          dire(form.getAttribute('data-t-fin') || '', false);
          var champs = { _csrf: csrf, action: 'finir', id: id };
          new FormData(form).forEach(function (v, k) {
            if (typeof v === 'string' && k !== 'action' && k !== 'id' && k !== '_csrf') champs[k] = v;
          });
          return avecEssais(function () { return appeler(url, champs); });
        });
      }).then(function (r) {
        if (!r.ok) throw { refus: r.message };
        barre.value = 100;
        window.location.href = form.getAttribute('data-retour') || window.location.href;
      }).catch(function (e) {
        fini(e && e.refus ? e.refus : texteErreur);
      });
    });
  }

  function demarrer() { Array.prototype.forEach.call(document.querySelectorAll('form[data-envoi]'), brancher); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', demarrer); else demarrer();
})();
