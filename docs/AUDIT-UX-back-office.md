# Audit UX — le siège BuddyCorp et les consoles des boutiques

28 novembre 2026. Demande du PDG : « retravailler le back office pour que ce soit
agréable au niveau UX — audit complet, assistants (nouveau shop), vérification de
leur état d'avancement (leur wizard), pouvoir débrancher un shop avec un toggle ;
plus léger, plus style Apple ; pareil pour tous les back offices, qui sont
identiques, seul leur logo change ; dans le super back office on active ou non
leurs fonctions ; fond clair ou sombre au choix ».

Méthode : un siège et trois boutiques montés en local (une base de démonstration,
deux boutiques vierges), chaque écran capturé à 1 440 px et à 390 px (iPhone),
avant et après, puis les gestes joués dans Chromium (débrancher, couper des
fonctions) et vérifiés **côté boutique** — la vitrine répond-elle vraiment 503,
la console ferme-t-elle vraiment l'écran — pas seulement sur le bandeau du siège.

---

## 1. Ce qui n'allait pas

### Le siège (superadmin)

| # | Constat | Gravité |
| --- | --- | --- |
| 1 | **Aucun état par boutique.** On ne voyait ni si une boutique vend, ni si elle est prête, ni ce qui la bloque. La question du lundi — « quelle boutique a besoin de moi ? » — n'avait pas de réponse à l'écran. | Bloquant |
| 2 | **L'assistant « Start sklepu » de chaque boutique était invisible du siège**, alors que son code annonçait « le Siège lira l'avancement ». Il fallait entrer dans chaque console. | Bloquant |
| 3 | **Impossible de débrancher une boutique** (impayé, fermeture, incident) sans passer par le serveur. | Bloquant |
| 4 | **Impossible de choisir les fonctions d'une boutique** : toutes les consoles avaient tout, même ce que la boutique n'a pas acheté. | Majeur |
| 5 | **Aucun parcours « nouvelle boutique ».** La création réelle (`wsm creer`) était invisible ; le formulaire « Dodaj sklep spoza serwera » remplissait un registre sans dire à quoi il servait, et rien ne suivait la boutique ensuite (DNS, HTTPS, comptes, Start). | Majeur |
| 6 | **Deux listes de boutiques** (Przegląd = le serveur, Sklepy = le registre), de sources différentes, sans explication ; une ligne de « Sklepy » menait… aux clés. | Majeur |
| 7 | **Pas de page « boutique »** : les informations d'une boutique étaient éparpillées entre Przegląd, Klucze (onglet), Logowanie (ancre) et Dziennik (non filtré). | Majeur |
| 8 | Les noms affichés étaient des identifiants techniques (`olaflora-sklep`) alors que le registre connaît « Ola flora ». | Mineur |
| 9 | Des signes sans légende : une clé suivie d'un chiffre, une version de code sur chaque ligne, des pastilles « — vs 0 » qui se lisent comme une panne. | Mineur |
| 10 | Téléphone : sept onglets en bas (dont la déconnexion), au-delà des cinq que l'œil sépare. | Mineur |
| 11 | Contraste : le gris secondaire (#8A9086) faisait 3,3:1 sur blanc, sous le minimum AA de 4,5:1 pour du petit texte. | Mineur |
| 12 | Une adresse inconnue (`?p=…`) ouvrait l'écran des clés, le plus sensible. | Mineur |

### Les consoles des boutiques

| # | Constat | Gravité |
| --- | --- | --- |
| 13 | Habillage sombre et lourd (colonne noire, Archivo, filets) alors que le client demande léger et « type Apple ». | Majeur |
| 14 | **Chaque console prenait les couleurs de SA boutique** : à la quatrième boutique, quatre outils qui ne se ressemblent pas — alors que c'est le même. | Majeur |
| 15 | Pas de mode sombre. | Mineur |

---

## 2. Ce qui a changé

### Le siège — `generique/siege/`

- **Przegląd** (le mois) : d'abord « Wymaga uwagi » — boutique débranchée, base
  muette, boutique à créer, Start sklepu inachevé avec son prochain pas — puis les
  chiffres (boutiques en ligne, commandes, chiffre d'affaires, dû à BuddyCorp),
  puis une ligne par boutique avec son état.
- **Sklepy** (le réseau) : une ligne par boutique avec la règle de Start sklepu
  (un segment par étape : vert fait, prune la suivante), « 9 z 13 · następny :
  Płatności », l'état et **l'interrupteur**. Filtres : toutes, vendent, en
  préparation, débranchées.
- **Fiche boutique** (`?p=sklep&b=…`) : l'interrupteur et, s'il est coupé,
  depuis quand, par qui, pourquoi ; les **13 étapes de Start sklepu** avec ce que
  la boutique a constaté ; les **fonctions de la console** (interrupteurs) ; les
  chiffres du mois ; les intégrations groupe par groupe ; les comptes SMS ; les
  dernières entrées du journal ; la version du code.
- **Débrancher** demande une confirmation qui dit ce qui va se passer, et un
  motif (interne). **Rebrancher** est immédiat.
- **Nowy sklep** (`?p=nowy`) : nom, identifiant (proposé depuis le nom),
  domaine, design, e-mail → le siège note le plan, compose **la commande exacte**
  à coller (`sudo wsm creer …`, bouton Copier), puis **vérifie seul** chaque
  étape : dossier sur le serveur, base, **DNS qui pointe vers le serveur**,
  **certificat HTTPS**, comptes SMS, puis le Start sklepu de la boutique.
- Navigation : Przegląd, Sklepy, Klucze, Logowanie, Projekty, Dziennik ; au
  téléphone, quatre onglets et « Więcej ». Dziennik se filtre par boutique.
- Contraste : textes secondaires à 5,1:1 (clair) et 6,9:1 (sombre).

### Toutes les consoles — `generique/backoffice/apple.css`

Un seul habillage, posé après les feuilles existantes (aucun écran réécrit) :
police du système, fond gris très pâle, blocs blancs sans bordure, colonne claire
translucide, contrôles en capsule, onglets en contrôle segmenté, prune TF Buddy
pour l'action **dans toutes les boutiques**. Le design system d'une boutique
habille sa vitrine ; sa console ne se distingue que par **son logo**.

### Clair, sombre, auto — `php-api/motyw.php`

Trois choix comme Réglages › Apparence sur un Mac, dans la colonne du siège et
de chaque console (au téléphone : « Więcej »). Le choix vit dans un cookie et se
pose sur `<html data-motyw>` avant le premier affichage : pas de flash blanc. Les
couleurs sont écrites une fois avec leurs deux valeurs (`light-dark()`).

---

## 3. Comment c'est branché (pour qui reprendra)

| Quoi | Où | Principe |
| --- | --- | --- |
| Débrancher | `php-api/siec.php`, clé centrale `siec.wylaczony` | Le siège l'écrit **chiffrée avec la clé de la boutique**, dans la table centrale que la boutique lit déjà (vue MySQL limitée à ses lignes). La boutique ne peut ni l'écrire, ni la recopier d'une autre (données authentifiées). Vitrine : 503 + `Retry-After` ; console : ouverte, avec un bandeau. Les notifications de paiement passent par l'API : une commande payée se termine. |
| Fonctions | même fichier, clé `siec.funkcje` | Catalogue de 16 fonctions coupables (Allegro, KSeF, SMS, Facebook/Instagram…). Le cœur (commandes, produits, paiements, factures, réglages) ne se coupe pas. Une fonction coupée sort du rail **et** son écran répond 403 (`console_ouvre` + `console_boot`, la même règle aux deux endroits). Ses étapes de Start sklepu sortent du compte. |
| Avancement des boutiques | `php-api/start_cli.php`, `siege_dane.php::wsb_start_sklepow` | Le siège lance, en parallèle, l'assistant de chaque boutique **avec la configuration de la boutique** (comme `wsm` lance `migrate.php`) : la boutique se juge avec ses propres règles. Lecture seule, cache de 2 minutes pour les listes, toujours frais sur la fiche. |
| Nouvelle boutique | `siege/index.php?p=nowy`, clé `siec.plan` | Le siège ne crée pas la boutique (il faudrait root) : il note le plan, compose la commande, et constate. |
| Thème | `php-api/motyw.php`, `backoffice/motyw.js`, `siege/siege.js` | Cookie `wsb_motyw` = `jasny` / `ciemny` / `auto`. |

Test de bout en bout : `php tests/e2e_siec.php` (34 vérifications : débrancher,
recopie refusée, journal, fonctions dans la console et dans Start sklepu, lecture
de l'avancement par processus séparé, base absente non créée, thème).

---

## 4. Ce qui reste à décider ou à faire

1. **Débrancher la console aussi ?** Aujourd'hui seule la vitrine ferme ; l'équipe
   de la boutique garde sa console (pour préparer la réouverture). En cas
   d'impayé, on peut vouloir fermer les deux : c'est une seconde clé à ajouter.
2. **Les fonctions coupées côté vitrine** : couper « Newsletter » retire l'écran
   de la console, pas encore le formulaire d'inscription du pied de page de la
   boutique ; couper « Rabaty » ne désactive pas les codes déjà émis. À traiter
   fonction par fonction si le besoin se confirme.
3. **Adresse du serveur pour la vérification DNS** : le siège la trouve seul
   (`wsb_ip_serwera`) — l'IP notée par `wsm` dans le `boutique.conf` d'une
   boutique servie par l'IP, sinon l'adresse par laquelle on l'ouvre (IP ou nom
   sslip.io). `'siege' => ['ip' => …]` dans sa configuration reste possible et
   passe avant tout.
4. **Logo** : chaque console affiche le logo déposé dans Integracje › Sklep, sinon
   celui du design system ; une boutique sans l'un ni l'autre n'affiche que son nom.
