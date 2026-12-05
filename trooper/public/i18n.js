/* Les quatre langues de l'écran (lot 3 du socle, Task 4) : fr (la source), pl, en, nl. Le texte français est la clé :
   window.t('Code reçu au %s', tel) rend sa traduction dans la langue chargée, ou le français s'il n'y en a pas (jamais
   une clé vide) ; %s et %d prennent les valeurs (%% : un %) ; « personne\u0004Nom » : un contexte devant le texte. Le dictionnaire est lang/<langue>.json (produit par
   bin/textes.php depuis trooper/lang/<langue>.php), chargé par I18n.charger(langue) avant le premier rendu ; fr n'en
   demande aucun. Avant la connexion, la langue est celle du cookie trooper_langue (les liens FR PL EN NL), sinon celle
   du navigateur : le serveur la dit (src/langues.php). Troop, lui, parle toujours français. */
(function () {
  'use strict';
  const LANGUES = { fr: 'Français', pl: 'Polski', en: 'English', nl: 'Nederlands' };
  const LOCALES = { fr: 'fr-BE', pl: 'pl-PL', en: 'en-GB', nl: 'nl-BE' };
  const COOKIE = 'trooper_langue';
  const script = document.currentScript;
  const dossier = new URL('lang/', script && script.src ? script.src : location.href);
  let langue = 'fr', dico = {};

  // %s, %d, %2$s ; %% : un %. Une traduction qui demande plus de valeurs qu'il n'y en a retombe sur le français ;
  // le français aussi : il reste tel quel.
  const MOTIF = /%(?:(\d+)\$)?([sd%])/g;
  function besoin(modele) {
    let n = 0, max = 0;
    modele.replace(MOTIF, (m, pos, type) => { if (type !== '%') max = Math.max(max, pos ? +pos : ++n); return m; });
    return max;
  }
  function former(modele, valeurs) {
    let n = 0;
    return modele.replace(MOTIF, (m, pos, type) => {
      if (type === '%') return '%';
      const v = valeurs[pos ? +pos - 1 : n++];
      if (type === 'd') { const x = Math.trunc(Number(v)); return String(isNaN(x) ? 0 : x); }
      return String(v ?? '');
    });
  }

  // Une clé peut porter un contexte devant, séparé par \u0004 (« personne\u0004Nom ») : le français est ce qui suit.
  window.t = function (cle, ...valeurs) {
    const tr = dico[cle], fr = cle.slice(cle.indexOf('\u0004') + 1);
    let texte = typeof tr === 'string' && tr.trim() !== '' ? tr : fr;
    if (!valeurs.length) return texte;
    if (besoin(texte) > valeurs.length) texte = fr;
    return besoin(texte) > valeurs.length ? texte : former(texte, valeurs);   // trop peu de valeurs : tel quel, comme tr_t
  };

  window.I18n = {
    LANGUES,
    langue: () => langue,
    locale: () => LOCALES[langue],
    /** Ce que la voix de Troop dit d'un texte. Elle est française : hors fr, un texte du système traduit (systeme : un
     *  refus du budget ou du plafond, la phrase de secours d'une mission finie) s'affiche sans se dire, rendu ''. Ce
     *  que Troop dit lui-même se dit toujours, et en fr tout se dit comme avant (décision T5-6). */
    dire: (texte, systeme) => (systeme && langue !== 'fr' ? '' : String(texte ?? '')),
    /** Un ou plusieurs, par la règle de la langue (Intl.PluralRules) : « 0 client » en français, « 0 clients » en
     *  anglais et en néerlandais. Les deux textes arrivent déjà traduits (le polonais n'en a qu'un : « Klienci: 5 »). */
    pluriel(n, un, plus) {
      let forme = 'other';
      try { forme = new Intl.PluralRules(LOCALES[langue]).select(Number(n)); } catch (e) { forme = Number(n) === 1 ? 'one' : 'other'; }
      return forme === 'one' ? un : plus;
    },
    /** Charge le dictionnaire d'une langue (une langue inconnue : fr). Sans lui (le réseau, un fichier manquant), le
     *  français : la page reste lisible, et elle le dit par sa langue (fr). */
    async charger(l) {
      l = LANGUES[l] ? l : 'fr';
      if (l === langue && (l === 'fr' || Object.keys(dico).length)) return l;
      let d = {};
      if (l !== 'fr') {
        try {
          const r = await fetch(new URL(l + '.json', dossier), { headers: { Accept: 'application/json' } });
          d = r.ok ? await r.json() : null;
        } catch (e) { d = null; }
        if (!d || typeof d !== 'object') { d = {}; l = 'fr'; }
      }
      langue = l; dico = d;
      document.documentElement.lang = l;
      return l;
    },
    /** La langue choisie avant la connexion (ou par la personne, pour l'écran de connexion suivant) : le cookie, puis
     *  le dictionnaire. */
    async choisir(l) {
      if (!LANGUES[l]) return langue;
      document.cookie = COOKIE + '=' + l + '; path=/; max-age=31536000; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
      return this.charger(l);
    },
    /** Les liens FR PL EN NL (sous la carte de connexion) ; etiquette : le nom de la liste, déjà traduit. */
    liens(etiquette) {
      const esc = (x) => String(x).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
      return `<nav class="langues" aria-label="${esc(etiquette)}">${Object.keys(LANGUES).map(k =>
        `<a href="#" data-langue-lien="${k}" lang="${k}" hreflang="${k}" title="${LANGUES[k]}"${k === langue ? ' aria-current="true"' : ''}>${k.toUpperCase()}</a>`).join('')}</nav>`;
    },
    /** Branche les liens d'un conteneur : un clic choisit la langue, puis apres() redessine l'écran. */
    brancher(conteneur, apres) {
      conteneur.querySelectorAll('[data-langue-lien]').forEach(a => a.onclick = async (e) => {
        e.preventDefault();
        if (a.dataset.langueLien === langue) return;
        await this.choisir(a.dataset.langueLien);
        apres();
      });
    },
  };
})();
