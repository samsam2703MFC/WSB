# Trooper, la boutique d'agents IA

Trooper vend des **agents IA en abonnement** à des entreprises : support
client, commercial, assistant de direction, marketing, recruteur… Chaque agent
occupe un « poste » chez le client, apprend de ses documents, peut utiliser
ses API, et **ne fait rien d'important sans l'accord d'un humain**.

Trois surfaces, un seul code (`generique/`) :

| Surface | Adresse | Pour qui |
|---|---|---|
| La vitrine | `/shop/` | les visiteurs : une page par agent, les packs, l'assistant de Troop, l'essai gratuit (pas de panier) |
| L'espace client | `/trooper/` | chaque entreprise cliente : son admin (mise en route, agents, documents, **API**, équipe, consommation, abonnement, confidentialité) et l'application (demandes, tâches, validations, automatisations) |
| La console | `/backoffice/` → « Agenci AI » | l'exploitant : agents et instructions, entreprises clientes, consommation, modèles et limites, accès support |

## Ce dossier

```
trooper-agents/
  boutique.json        la fiche serveur (nom, design system, langue fr), aucun secret
  design-system/       la marque Trooper (navy #1B1F4B, bleu #3D5AFE, Inter, Troop)
                       + obrazy/postes/<poste>-h<1..5>.svg : Troop par poste et par humeur
  agenci/agenci.json   les 13 agents : mission, fonctions, sources, réglages,
                       connexions, validations, test, conservation, gains,
                       exemples de sorties, instructions
  katalog/katalog.json le catalogue de la vitrine (abonnements par agent, packs,
                       textes pl / fr / en / nl, diaporama), il importe agenci.json
```

## La vitrine : choisir, nourrir, tester

Le design system allume `vitrine_agents` (`ds.json`) : la boutique devient une
vitrine aux couleurs de Trooper (`generique/shop/vitrine_agents.php`,
`vitrine-agents.css`, `vitrine-agents.js`), **sans panier** : on vient pour
l'essai, pas pour acheter.

Son habit est le design system **« Trooper Shop »** (03/12/2026), réadapté le
jour même **en style Apple minimaliste** à la demande du PDG : ses couleurs
(marine, jaune, lavande pâle, beige, tons d'humeur) et sa typo (Baloo 2,
Work Sans), mais un filet de 1 px, des ombres floues à peine visibles, des
rectangles aux coins arrondis, un seul bouton jaune par écran, Troop en petit
et les logos officiels. L'espace client (`/trooper/`) porte le même habit :
Troop y dit l'état par son humeur (accueil, pages publiques, pages vides).
Détails dans `design-system/readme.md` ; seule la console garde son style
sobre.

- **Accueil** : la scène de Troop, les trois étapes (choisir l'agent, le
  nourrir de ses documents, le tester sur un vrai cas), les 13 agents (chaque
  carte dit sa fonction, un exemple de demande et la connexion qu'il lui
  faut), les packs, « Sous votre contrôle », l'essai.
- **Une page par agent** : ce qu'il fait (fonctions, et s'il lit, prépare ou
  agit après accord), **ce qu'il fait gagner** (3 ordres de grandeur, pas des
  promesses), **des exemples de ce qu'il produit** (2 sorties sur données
  fictives), son démarrage en trois étapes, ses limites et sa conservation.
  Ces textes viennent de `agenci.json` (`gains`, `sorties`, traduits dans
  `i18n`).
- **Troop dans l'en-tête** ouvre un assistant : trois questions (besoins,
  activité, taille) → les agents conseillés (au plus 3, la limite de l'essai)
  → l'essai, ces agents déjà cochés (`/trooper/?p=essai&agents=a,b,c`).
- **Le panier** n'apparaît que pour payer un abonnement (voir le parcours,
  étape 4) : l'icône ne s'affiche que s'il contient quelque chose.

Les autres boutiques ne sont pas touchées : sans le drapeau, `/shop/` garde son
catalogue et son panier.

## Langues

- **La vitrine** : polonais, français, anglais, néerlandais (textes, catégories,
  fiches, livraison dans `katalog.json` ; prix en euros pour fr / en / nl).
- **L'espace client** : les mêmes quatre langues, au choix du visiteur
  (FR · PL · EN · NL en haut de page) ; le lien « Essayer » de la vitrine
  l'ouvre dans la langue de la vitrine.
- **Les agents** : nom, accroche, mission, fonctions, exemples, réglages,
  validations, test et conservation dans `agenci.json` (`i18n.pl/en/nl`), de
  même pour les connecteurs. Les instructions restent en français ; l'agent
  répond dans la langue choisie par l'entreprise (Administration → Entreprise),
  qui est aussi celle des e-mails automatiques.

## Mise en route, clé en main

1. **Créer la boutique** sur le serveur (voir `serveur/README.md`) :
   `sudo wsm version` puis `sudo wsm creer trooper-agents <domaine>`.
   Le catalogue et les agents sont importés ; `wsm katalog trooper-agents`
   les réimporte après une retouche.
2. **Console → Funkcje** : « Agenci AI (Trooper) » est actif d'office (le
   design system de Trooper l'allume). Le couper rend `/trooper/`
   « indisponible » (503) et cache les écrans de la console.
3. **Console → Klucze i integracje** : la clé Claude (`anthropic_api_key`).
   Sans clé, les tâches tournent en **démonstration**, clairement marquée
   comme telle dans l'espace client ; rien de réel n'est envoyé.
4. **Console → Agenci AI → Modele i limity** : relire les réglages de départ
   (essai 14 jours, 3 agents, 60 crédits par agent, conservation 30 jours,
   valeur du crédit) et les profils de modèle. Les prix et crédits du
   catalogue sont des **exemples à valider** avant l'ouverture.
5. **Clé de chiffrement des jetons d'API** (recommandé) : poser
   `trooper_cle` (32 octets en base64, `php -r 'echo base64_encode(random_bytes(32));'`)
   dans la configuration de la boutique. Sans elle, une clé est générée une
   fois dans le dossier de données (droits 600). **Perdre la clé, c'est faire
   ressaisir leurs jetons à tous les clients.**
6. L'horloge (`wsm zegar --toutes`, chaque minute par `/etc/cron.d/wsm-zegar`)
   fait le reste : fins d'essai, validations expirées, purges, automatisations.

## Le parcours d'un client

1. **Essai** (`/trooper/?p=essai`, le bouton du diaporama) : entreprise, nom,
   e-mail, jusqu'à 3 agents, conditions acceptées. Il reçoit un lien de
   confirmation ; l'essai de 14 jours ne commence qu'au clic « Démarrer mon
   essai ». Pas de carte, aucun prélèvement automatique.
2. **Mise en route** (admin) : présenter l'entreprise → découvrir les agents →
   ajouter des documents (données sensibles détectées et masquées) → connecter
   ses API → configurer chaque agent → le tester → l'activer. Un agent testé
   s'active sans attendre les autres.
3. **Travail** : chaque membre ouvre ses agents, fait une demande, suit la
   tâche, valide les actions proposées. Les automatisations reprennent une
   demande à heure fixe.
4. **Abonnement** : depuis l'espace client (Administration → Abonnement →
   « Commander »), le client arrive sur la page de l'agent ou du pack avec
   `?abonnement=1`, seule page qui montre le bouton d'achat, et commande **avec
   l'e-mail du propriétaire de l'espace**. Le paiement confirmé par le prestataire ouvre ou
   prolonge les agents achetés (idempotent : une commande ne s'applique qu'une
   fois) et annule une purge prévue.
5. **Fin** : sans abonnement, les nouvelles tâches s'arrêtent, les données
   restent 30 jours (export possible), puis sont supprimées.

## Les API du client (Connexions)

Dans **Administration → Connexions**, le client branche ses propres outils :

- le **Swagger / OpenAPI** (une adresse, ou le JSON collé), Trooper en lit les
  opérations ;
- l'**URL de base** ;
- l'**authentification** : jeton Bearer, clé dans un en-tête, clé dans
  l'adresse, Basic (identifiant:mot de passe) ou aucune ;
- le **jeton**, chiffré sur le serveur, jamais réaffiché (seulement ses 4
  derniers caractères) ;
- les **opérations permises** et les **agents** qui y ont droit ;
- un **test** (une lecture sans paramètre obligatoire), lancé à
  l'enregistrement.

Règle de sécurité, sans exception : les **lectures** (GET, HEAD) sont faites
par l'agent tout seul, réponses masquées avant d'être montrées au modèle ; les
**écritures** (POST, PUT, PATCH, DELETE) ne partent **qu'après validation**
par une personne habilitée, qui peut corriger les arguments avant d'approuver.
HTTPS seulement, pas de redirection, adresses internes refusées.

Une fonction d'agent qui demande une connexion (CRM, messagerie, agenda…) ne
devient disponible que si une API de cette catégorie est connectée, testée et
ouverte à l'agent. Sinon, l'agent prépare un brouillon que le client envoie
lui-même.

## Marques, magasins, franchisés, médiathèque

Chaque client appartient à une **marque** (créée d'office à son nom, la sienne
tant qu'il est seul). Une marque porte une **charte** (ton, couleurs, logos)
que les prompts des agents reprennent (les e-mails la reprendront dans
une livraison ultérieure), et un **réseau de franchisés**.

- **Marque** (Administration → Marque) : la charte, les logos, et le réseau.
  Le propriétaire de la marque invite un franchisé par e-mail ; le lien
  (`?p=rejoindre`) rattache l'espace du franchisé à la marque (GET ne
  consomme rien, POST rattache).
- **Magasins** (Administration → Magasins) : les points de vente d'un client,
  chacun avec ses infos et ses médias.
- **Médiathèque** (Administration → Médiathèque) : photos, vidéos, documents
  et logos, envoyés, filtrés, modifiés, de portée *entreprise*, *magasin* ou
  *marque*. Les fichiers sont privés (`trooper-medias` dans le dossier de
  données, fermé au web) et ne sortent que par la page `media`, après
  contrôle des droits.
- **Droits** : un franchisé ne voit jamais les données d'un autre client ;
  seul le propriétaire de la marque lit, en lecture seule, les données de
  portée magasin de ses franchisés.
- **Importer la charte depuis un PDF** (Administration → Marque, propriétaire
  de la marque ; la console le fait pour une marque sans propriétaire).
  Fichiers : le PDF de la charte (50 Mo, 100 pages au plus), les polices
  (TTF, OTF, WOFF2, 10 Mo) et les illustrations (JPEG, PNG, WebP, GIF, SVG
  si le serveur sait le convertir ; 8 Mo). Les envois partent en morceaux de
  1 Mo ; un envoi inachevé est effacé après 24 h. Le coût de la lecture est
  estimé et affiché avant le clic, puis compté dans la consommation de
  l'entreprise (agent « import-charte »), sauf plafond global atteint. La
  lecture range une proposition comparée à la charte actuelle : rien n'est
  écrit sans le clic « Appliquer la proposition », champ par champ. Le
  fichier confié au fournisseur du modèle est supprimé juste après la lecture,
  réussie ou non. Sans clé, une proposition d'exemple, marquée, est montrée.
- **Dans les agents** : le bloc « La marque » du prompt cite les
  typographies (nom et usage), les polices dont le fichier est disponible et
  les illustrations (titre et usage), jamais un chemin ni un identifiant.
- **Un franchisé qui quitte la marque** devient propriétaire d'une marque
  provisoire : son ton propre passe dans la charte de cette marque (puis est
  effacé de sa fiche), l'agent le garde donc une seule fois.
- **Console** : l'écran « Marki i sklepy » liste les marques, leurs magasins et
  leurs clients rattachés.

## Support

Console → Agenci AI → Firmy → une entreprise → « Accès support » (avec un
motif) : un lien de 30 minutes, **en lecture seule**, aucune modification,
aucun export. L'accès est inscrit, avec son motif, dans le journal de
l'entreprise, que ses admins lisent dans Administration → Confidentialité.

## Tests

```bash
php generique/backoffice/php-api/tests/e2e_agenci.php
php generique/backoffice/php-api/tests/e2e_vitrine_agents.php
php generique/backoffice/php-api/tests/e2e_marques.php
```
