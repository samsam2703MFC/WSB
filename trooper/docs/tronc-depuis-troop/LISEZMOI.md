# Du Troop de consultant_BO au tronc commun de Trooper

Chaque matin, une routine lit ce que les agents de Troop ont appris de nouveau dans le dépôt consultant_BO (dossier
`trooper/`, branche `claude/new-session-deedox`) et le prépare pour le tronc commun des métiers de Trooper (spec des
assistants, 5.5 et 5.7). Demande du PDG du 05/12/2026 : « récupérer les nouvelles fonctions attachées aux agents de
consultant et les mettre dans le tronc commun des agents de Trooper, tous les matins, analyse et push automatique ».

Ce dossier est le carnet de la routine. Elle travaille sur la branche `claude/tronc-depuis-troop`.

## Le cycle

1. **Lire** : les commits de `trooper/` de consultant_BO depuis `ETAT.json › dernierCommitLu` (au départ, le commit de
   `PROVENANCE.md`, celui de la copie du socle).
2. **Trier** : ce qui est nouveau pour un agent devient une unité, numérotée (les numéros ne se réutilisent pas) ; le
   reste est écarté avec sa raison (`ecartes`), ou noté comme correctif à reporter (`correctifs`, hors routine).
3. **Rédiger** : chaque unité est réécrite pour n'importe quel réseau, dans `unites/<n>-<cle>.json`.
4. **Inscrire** : quand le tronc est codé (`trooper/src/tronc.php`), l'unité y entre par le mécanisme du socle, avec
   son test. Une fonction nouvelle du tronc arrive coupée chez les clients : rien ne part sans eux.
5. **Fusionner** : quand le lot 4 est dans le socle et que toute la suite est verte, la branche de la routine est
   fusionnée seule dans la branche du socle. Le jour où le socle est sur `main`, où une fusion met Trooper en ligne,
   la routine prépare la fusion et attend le PDG.

## Les états d'une unité

| État | Sens |
|---|---|
| `a_rediger` | repérée, pas encore réécrite (la passe était pleine) |
| `preparee` | réécrite pour tout client, en attente du tronc |
| `inscrite` | dans le tronc, sur la branche de la routine |
| `fusionnee` | dans le socle |
| `attend` | il lui manque quelque chose que la routine ne fait pas seule : `attend` dit quoi (un écran à maquetter, un type de connexion, le protocole TF Buddy, une décision) |
| `echec` | l'inscription a fait tomber un test : retirée, le message exact dans `note` |

## Une unité (`unites/<n>-<cle>.json`)

```json
{
  "n": 1,
  "cle": "offres-suivies",
  "metier": "specialiste-vente",
  "unite": "fonction:offres-en-attente",
  "titre": "Aucune offre n'attend un magasin depuis plus d'un jour",
  "contenu": {},
  "connexions": ["cockpit"],
  "donnees": [{"nom": "offres en attente par magasin", "par_connexion": {"cockpit": "la route qui la rend"}}],
  "outils": [{"nom": "…", "dans_le_socle": true}],
  "envoie": false,
  "ecran": false,
  "sources": ["a0f63fd6"],
  "etat": "preparee",
  "attend": "",
  "note": ""
}
```

- `metier` : un des postes du socle (`TR_ROLES`), ou un métier nouveau, dit comme tel.
- `unite` : `fiche` (avec le champ et la ligne dans `contenu`), `echelle`, `rapport:<section>`, `fonction:<cle>`, ou
  `outil:<nom>` pour un outil que la fonction demande.
- `contenu` : le texte et les réglages par défaut, écrits pour un réseau de franchise quelconque.

## Ce dépôt est public

Rien de la maison d'un client n'entre ici : ni nom de magasin, de personne ou de produit, ni chiffre réel, ni adresse
de serveur, ni clé. Une unité cite ses commits d'origine par leur numéro court, sans en recopier les lignes.
