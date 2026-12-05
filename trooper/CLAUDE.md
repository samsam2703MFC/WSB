# CLAUDE.md — trooper/ (Troop, l'assistant vocal du PDG · L'Atelier By)

Lire aussi le `CLAUDE.md` de la racine et `shared/CLAUDE.md`.

## Ce dossier (socle Trooper, copié de consultant_BO le 04/12/2026)
- Trooper (Troop, l'assistant vocal du PDG) est un socle indépendant et multi-clients. Il vit ici, dans le dépôt WSB,
  dossier `trooper/`, dans son propre conteneur : `docker/`, `bin/deployer.sh` (lancé par `wsm trooper <sha>`),
  `bin/sante.sh`, `.github/workflows/trooper.yml` ; plus de porte Apache depuis le lot 3 : on entre par un code SMS
  (README, « Le socle sur le serveur WSB »). Les scripts de `bin/` tournent en root sur le serveur : variables toujours entre guillemets, aucun
  secret affiché (le journal du déploiement est public).
- `public/` : la page mobile (onglets Trooper · Questions · Mémoire) et son API (`public/api/*.php`), servies à la
  racine du domaine. `public/api/_amorce.php` charge `src/tout.php`.
- `src/` : le code serveur (base, schéma, caractère, Claude, dépôts, outils, boucle, missions). Chaque fichier commence
  par `declare(strict_types=1);` puis `defined('TROOPER') || exit;` (R18).
- `bin/worker.php` : un sous-agent, dans son propre processus (lancé par l'ordonnanceur de `src/missions.php`).
- `tests/` : des scripts PHP autonomes (faux serveurs sur 127.0.0.1, SQLite), à lancer depuis ce dossier :
  `php tests/e2e_trooper.php`, `acces`, `api_manuelle`, `bienvenue`, `budget`, `connexion_sms`, `connexions_ecran`, `console`, `controles_auto`, `cron`, `e2e_connexions`, `garde_client`,
  `isolement`, `jauges`, `langues`,
  `maison_hors_code`, `messages_personne`, `outils_connexion`, `parcours`, `postes_formation`, `postes_v0`, `rapports`, `reparation_historique`,
  `requetes_client`, `sans_cockpit`, `schema_clients`, `secrets`, `theme`. Avant une suite : `pkill -f 'php -S 127.0.0.1:189'`
  (un faux serveur resté d'un test arrêté) ; chaque test a ses ports (de 18900 à 18999), jamais ceux d'un autre.
  - `tests/outils_test.php` (pas un test : chaque test le charge) : `tr_test_config($nom)` (dossier temporaire,
    configuration SQLite, `TROOPER_CONFIG`, sans synchro ni clé de l'environnement, `TROOPER_API_HOTES_TEST=127.0.0.1`
    pour les faux serveurs ; crée le client 1 et le fixe, garde stricte comme en ligne ; `tr_test_config($nom, false)` : sans client), `tr_test_serveur($script, $port,
    $dossier, $racine)` (un faux serveur `php -S` — un dossier servi, un script routeur, ou un routeur devant le dossier
    `$racine` —, arrêté à la fin ; un port déjà pris arrête le test en le disant), `tr_test_arreter_serveurs()` (tous
    les faux serveurs lancés, arrêtés tout de suite : leurs ports libres pour une seconde passe),
    `tr_test_session($client, $personne)` (une session ouverte comme après le bon code SMS : rend le cookie
    « troop_s=… » à envoyer ; le client fixé et la personne qui parle restent ceux d'avant), `tr_test_semer_connexions($port)` (cockpit + `url_formation`, Marketing, Social + `ds_url`, Landing vers un faux
    serveur, jeton `TR_TEST_JETON`), `tr_test_fichiers_maison()` / `tr_test_semer_maison()` (la maison d'essai du client
    courant : DejaVu Sans, police libre du système, et les modèles de `tests/fixtures/modeles`, avec leurs réglages ;
    jamais une police ni une valeur de marque). Le dossier s'efface à la fin (`GARDER=1` le garde).
  - Les faux serveurs EXIGENT le jeton de Trooper (`X-Trooper-Jeton`) comme les vraies applications : absent ou faux,
    401. `faux_cockpit.php` sert aussi `/trooper/routes` et note tout cookie, toute autre identité et le User-Agent ;
    `faux_social.php` est servi à la racine ou sous `/api/v1/social` et `/api/v1/marketing`. `faux_smsapi.php` : SMSAPI
    (`TROOPER_SMSAPI_URL`), chaque SMS au journal `FAUX_SMS_JOURNAL` (les tests y lisent le code de connexion) ;
    `faux_erp.php` ne sert plus qu'au protocole de l'ERP (personne ne s'y connecte depuis le lot 3). Options : `FAUX_COCKPIT_JETON` (un autre jeton exigé par le faux cockpit),
    `FAUX_SOCIAL_DS` (un autre catalogue du design system servi par le faux Social), `FAUX_SOCIAL_JETON` (un autre
    jeton exigé par le faux Social).
  - `isolement.php` : deux clients A et B, chacun son dirigeant, son franchisé, son faux cockpit (18950, 18951, jetons
    distincts) et son faux Social (18957, 18958, jetons distincts, chacun appelé avec le sien) ; faux Claude 18955, le
    site 18956 ; chaque requête à Claude nomme son client (contrôle positif : aucune n'échappe au contrôle de fuite). Les mêmes questions, une mission
    avec sous-agents, une mémoire, une affiche, un réglage secret chez chacun ; puis, depuis A, rien de B (onze pages
    balayées, compteurs, budgets et crédit, fichiers, `--client`, cron à deux clients, chaque cockpit lu par le cron) ;
    B suspendu, A seul actif : sans session rien n'atteint A (401), le script sans `--client` est refusé, le
    cookie de B répond 403 et se déconnecte. Il tourne en garde `journal` (`garde.log` jamais écrit), puis rejoue tout
    en garde stricte dans un processus enfant (`php tests/isolement.php strict` : cette passe seule).
  - `e2e_connexions.php` : les connexions de bout en bout (faux Claude → Troop → faux cockpit, faux Social) : le jeton
    part, jamais de cookie ni d'autre identité, jamais rendu (ni à Claude ni dans une réponse), une redirection n'est
    pas suivie, une adresse trafiquée en base vaut une connexion absente, un jeton mal formé est refusé, sans connexion
    plus d'outil, un refus se dit en clair ; Landing de bout en bout (`landing_lire`) ; un chemin encodé (`%` avant
    « ? ») ou qui remonte (`..`, segment `.`) est refusé par `tr_service` lui-même, sans requête. `sans_cockpit.php` :
    test statique (src/, public/, bin/, commentaires compris) : plus aucune attache au cockpit (cookie du siège, racine,
    clés `erp_cles`, jeton de service) ni aux boutiques WSB (clé Claude cherchée chez elles, `translate.php`) ;
    `127.0.0.1` seulement dans `src/connexions.php`.
  - `parcours.php` (lot 4, Task 0 : un parcours dans un navigateur par application, le filet des écrans) : le site
    (18900), le faux SMSAPI (18901), le faux Claude (18902), deux clients au même dirigeant, un exploitant ; puis
    `node tests/parcours/parcours.mjs` (Playwright, Chromium sans options, les écrans tels quels) : (1) l'appli, le code
    SMS lu dans le journal du faux SMSAPI, le choix du compte, une question et la réponse du faux Claude ; (2) la
    console, l'accès support du client A : le bandeau « Accès support, lecture seule », une question refusée dite par un
    toast, rien d'écrit ; (3) se déconnecter, entrer chez l'autre client : la page se recharge (un témoin posé avant ne
    survit pas), rien du premier client à l'écran. Chaque parcours : aucune erreur JavaScript dans ses pages. Puis, en
    base : chez A la seule question du parcours 1, chez B aucune, le faux Claude n'a reçu qu'elle. Playwright est résolu
    depuis `tests/parcours/` (son `node_modules`, jamais versionné, ou `NODE_PATH`) ; introuvable : « parcours sautés :
    pas de navigateur », sortie 0, sauf avec `TROOPER_PARCOURS_EXIGE=1` (sortie 1). La CI (`.github/workflows/trooper.yml`,
    l'étape après la suite) installe la version de `tests/parcours/package.json` et son Chromium, puis le lance ainsi.
- Provenance : `PROVENANCE.md` donne le commit de consultant_BO d'où ce code est copié. Le Troop de consultant_BO sert
  encore le PDG jusqu'au lot 5 ; un correctif fait là-bas avant la bascule se reporte ici. Les mentions du cockpit
  plus bas sont celles de l'origine : elles sont retirées au fil des tâches du lot 1.

## Règles propres
- **Le client courant (lot 2 du socle, 04/12/2026)** : `src/client.php`. Le client (`ai_tro_clients`) est l'unité
  d'isolement : chaque lecture et chaque écriture passent par lui. Jamais le client 1 en dur, jamais de client par
  défaut (`tr_client()` sans client fixé : `LogicException('aucun client')`).
  - **Le fixer** : `tr_client_fixer($id)` seulement (un client `actif`, sinon `TrClientRefuse`, « client absent ou
    suspendu » ; il pose aussi son fuseau ; `tr_client_fixe()` dit s'il y en a un). **Une page** : `tr_client_de_la_requete`
    (`public/api/_amorce.php`) prend celui de la session (`src/session.php`), sinon 401 « connexion exigée », qu'il y
    ait un client ou dix (lot 3 : plus de porte, plus de repli « client unique » pour une page, L2-R29) ; la session
    d'un client suspendu : 403. La page de connexion seule tourne sans client (`TR_CONNEXION_SANS_CLIENT`) et n'y est
    pas fermée par le cookie d'un client suspendu. **Le repli des scripts**, quand rien ne dit le client :
    `tr_client_seul()`, le SEUL client de `ai_tro_clients`, quels que soient les statuts, s'il est actif ; dès qu'un
    deuxième client existe, suspendu compris, aucun (revue finale du lot 2, C1). Un sous-agent prend celui de sa mission (`worker.php <mission>` ; sans client : mission
    en `erreur` ; client suspendu : `arrete`, avec `TR_CLIENT_SUSPENDU` dans la langue du client) ; une tâche nommée exige le sien (`worker.php mots|diag|visuel <client>`) ; `tr_tache_lancer` part
    toujours avec son client. Un script de l'exploitant : `--client=<slug>`, sinon ce repli, sinon un refus clair
    (« précisez --client=<slug> » ; `tr_client_argument`, `tr_client_cli`) ; `bin/connexion.php` nomme le client dans
    chaque confirmation. La connexion ne passe par aucun repli : le code SMS, puis le compte choisi (voir « La
    connexion par code SMS »).
  - **Chez chaque client : le cron des rapports, un processus par client (lot 3, tâche 7)** : un processus ne sert
    qu'un client (`tr_chez_chaque_client`, la boucle qui passait d'un client à l'autre dans un même processus, est
    retirée). Le PARENT, `worker.php rapports` sans client (la seule ligne de `docker/cron` ; `tr_cron_rapports`,
    `src/missions.php`), prend le verrou `<donnees>/verrous/rapports.lock` (`tr_verrou` : `flock` sans attendre,
    close-on-exec, le numéro du processus dans le fichier ; déjà pris : « rapports : un passage est déjà en cours »,
    sortie 0, rien d'autre), lit les clients actifs, puis lance un ENFANT par client, `worker.php rapports <client>`
    (`proc_open` sans shell, la même configuration, sa sortie et ses erreurs dans des fichiers temporaires),
    `TR_CRON_PARALLELE` (4) à la fois au plus, chacun tué (SIGKILL) au-delà de `TR_CRON_DUREE_MAX` (600 s ;
    `TROOPER_CRON_DUREE_MAX` ne sert qu'à `tests/cron.php`, ne peut que raccourcir). L'enfant prend
    `rapports.<client>.lock` (pris : sortie 0 sans rien faire ni rien écrire), fixe son client (et son fuseau), fait
    `tr_tache('rapports')` ; refusé ou en panne : sa ligne « client N : … » sur sa sortie d'erreur, sortie 1. Les
    JOURNAUX (`tr_cron_fin`) : un enfant qui a fini, ses lignes au journal de la plateforme (la sortie du cron,
    `donnees/plateforme/journaux/rapports.log`), préfixées « client N : », et ses erreurs éventuelles dans SON journal ;
    un enfant en panne (sortie non nulle, signal, non lancé) ou tué : une ligne neutre à la plateforme (« client N : en
    panne », « client N : tué après N s ») et le détail (ce qu'il a écrit, sans secret, 64 Ko au plus) dans
    `donnees/clients/<client>/journaux/rapports.log` seulement (`tr_journal_client` : celui que nomme son numéro, même
    quand `tr_client_fixer` l'a refusé entre la liste et son tour, décision P1 ; jamais celui d'un autre). La panne d'un
    client n'arrête ni le passage (sortie 0) ni les autres ; seule la liste des clients illisible fait sortir à 1
    (« base de données indisponible », jamais « client absent »). Les verrous sont hors de tout dossier de client ;
    `bin/deployer.sh` crée `donnees/verrous/` sous www-data. Une transaction laissée ouverte par une tâche ou un
    sous-agent en panne est annulée (`tr_transaction_annuler($ou)` : « annulée », ou la connexion rouverte quand
    l'annulation échoue, son origine au journal). Test : `tests/cron.php` (le plafond de 4 compté dans `/proc`).
  - **Les tables** : `client_id` sur chaque table d'un client (`TR_TABLES_CLIENT`, `src/schema.php`) ; celles de la
    plateforme, sans client, dans `TR_TABLES_PLATEFORME` (`ai_tro_clients`, et depuis le lot 3 `ai_tro_sms_codes`, `ai_tro_sms_freins`,
    `ai_tro_conso`, `ai_tro_exploitants`, `ai_tro_exploitant_sessions`, `ai_tro_journal_support` ; le lot 4 y ajoute
    les siennes). Une table nouvelle se range d'abord dans l'une des deux.
    `ai_tro_conso` nomme son client sans être à lui (ce que la plateforme paie pour chaque client) : elle est HORS GARDE
    (`TR_TABLES_HORS_GARDE`), voir « La consommation et le budget du mois » plus bas ; de même
    `ai_tro_journal_support` (la trace de l'accès support, `src/exploitants.php`), voir « La console de l'exploitant ». Leurs index uniques comprennent `client_id` (la même clé
    naturelle chez deux clients : deux lignes) ; un index unique qui ne se pose pas (des doublons) arrête le passage
    du schéma, sans écrire sa version, et le dit au journal (M1).
  - **La garde** : `tr_q` (donc `tr_un`, `tr_val`, `tr_tous`) passe par `tr_garde_client` : une requête qui nomme une
    table d'un client sans contenir `client_id` est refusée (`LogicException`), une table `ai_tro_` que la garde ne
    connaît pas aussi, et une table hors garde (`ai_tro_conso`, `ai_tro_journal_support`) toujours, dans les deux modes. Stricte par défaut, en ligne et dans les tests. `TROOPER_GARDE_CLIENT=journal` laisse passer la
    requête et l'écrit dans `<donnees>/plateforme/garde.log` : un diagnostic, posé à la main, jamais en ligne ; chaque
    page servie ainsi le dit au journal du serveur (`tr_garde_annoncer`, une ligne par requête). La garde
    lit le texte de la requête : c'est au code de filtrer pour de vrai (`client_id = ?` avec `tr_client()`).
    `tr_inserer` pose le client, `tr_maj` ajoute `AND client_id = ?`. `tests/requetes_client.php` (statique, revue
    finale du lot 2, M2 et M3) le vérifie : aucun `->prepare(`, `->query(`, `->exec(` hors de `src/base.php` et
    `src/schema.php` (sauf `tr_caractere_graine` et `tr_classes_indexer`, nommés), et chaque table d'un client nommée
    dans une requête y est filtrée (`client_id =`, `client_id IN`, `a.client_id` ou la jointure à un alias filtré, la
    colonne d'un INSERT) ; les exceptions voulues (la famille `*_brut` : session, mission, comptes d'un numéro à la
    connexion, création d'un client ; le passage du schéma) sont dans sa liste blanche, chacune avec sa raison. Ses trous connus, fermés au ménage
    du lot 3 : les deux listes (`TR_TABLES_CLIENT`, `TR_TABLES_PLATEFORME`) disent exactement ce que le schéma crée (une
    table avec `client_id` est dans la première, chacune de la première a la colonne) ; un nom de table calculé
    (`FROM $t`, `INTO ' . $table`, `tr_maj($t, …)`, une table inconnue du schéma) est une faute hors de `src/base.php` ;
    une écriture `*_brut` sur une table d'un client aussi. Les cas voulus (le schéma ; la création d'un client, la
    mission sans client) sont dans deux autres listes blanches motivées, et chaque entrée doit servir encore. Une table
    hors garde (lot 3, Task 3) : l'exception raisonnée de la première règle, dans sa liste blanche (table, son fichier,
    raison) ; elle ne se nomme que dans ce fichier (`src/schema.php` la crée), par la famille `*_brut` seulement, chaque
    requête avec `client_id` ; tout autre accès est une faute, et `TR_TABLES_HORS_GARDE` est cette liste.
  - **Sans garde, la famille `*_brut`** (`tr_q_brut`, `tr_un_brut`, `tr_val_brut`, `tr_tous_brut`, `tr_inserer_brut`,
    `src/base.php`) : la plateforme, le schéma, le client d'une mission ou d'une session, un appelant résolu avant que
    le client soit fixé (la connexion cherche le téléphone chez tous les clients actifs). Jamais pour lire les données
    d'un client à sa place.
  - **Les réglages** : `tr_reglage` / `tr_reglage_ecrire`, ceux du client courant ; `tr_reglage_de($c, …)` n'admet que
    le client courant ou 0 (`LogicException` « réglages d'un autre client » sinon). Les réglages de la PLATEFORME sont
    au client 0 (`TR_REGLAGES_PLATEFORME` : clés Anthropic, clé admin, espace, solde et sa date, clé ElevenLabs, liste
    des modèles, le SMS de la plateforme, et depuis le lot 3 (Task 3) les prix `prix.voix_car`, `prix.ecoute_sec`,
    `prix.sms`, pas des secrets, et (Task 2) `sousagents.plafond`, le plafond des sous-agents d'un client en même
    temps, 1 à 12, 3 par défaut, qui borne son `sousagents.max` (`tr_sousagents_max`, `src/missions.php`) ;
    `tr_plateforme_reglage`) : la roue et `tr_reglage_ecrire` les refusent (403, « elle se pose dans la console de
    l'exploitant »). Ils se posent dans la console de l'exploitant (voir plus bas), les secrets masqués ; ou sur le serveur :
    `php bin/plateforme.php ecrire <cle>` (la valeur sur l'entrée standard, jamais en argument), `liste` (réglée ou
    absente, jamais la valeur), `effacer <cle>` (une clé de la plateforme), `client-reglage <slug> <cle>` (un réglage
    d'UN client nommé, même à plusieurs clients actifs ; la valeur sur l'entrée standard, jamais affichée ; les
    vérifications de la roue, `tr_reglage_client_poser` de `src/client.php`, partagé avec `public/api/reglages.php`,
    plus `erp.url` par `tr_connexion_url` ; une clé de la plateforme refusée ; revue finale du lot 2, item 8 et
    L2-R25), `clients`, et `client-creer <nom> <slug> <telephone>` (`tr_client_creer` ; le slug : 2 à 40 minuscules
    et chiffres, un tiret seulement entre deux, `tr_slug_valable`, la même règle que la console, revue finale du lot 3,
    A5) : un client
    avec son dirigeant (une personne « Dirigeant », profil pdg, au téléphone donné, aussi mis dans `acces.pdg`) et son
    caractère de départ ; le schéma ne sème plus de caractère. Le téléphone est TOUJOURS obligatoire (lot 3) : c'est le
    numéro de portable où le dirigeant reçoit son code de connexion, il n'y a pas d'autre porte (sans lui, ou
    illisible : refusé, sortie 2, rien de créé).
  - **Les fichiers** : `tr_donnees($sous)` = `<donnees>/clients/<client>/<sous>` (photos, affiches, dépôts lus, polices,
    modèles et rendus des visuels, journaux des sous-agents et des tâches) ; `tr_donnees_plateforme($sous)` =
    `<donnees>/plateforme/<sous>` (`garde.log`, le journal du cron) ; les verrous du cron dans `<donnees>/verrous/`
    (`tr_verrou`) ; la clé maîtresse reste dans `tr_dossier_cles()`.
    Aucun chemin de données composé à la main.
  - **Le crédit et les plafonds** (`src/credit.php`) : le solde est celui de la plateforme ; sans clé admin, on en
    soustrait les dépenses de CE client (`tr_depense_troop`), trop haut à plusieurs clients (L2-R15) ; `credit.cache`
    est gardé chez chaque client. Ce n'est plus le crédit qui protège la plateforme : depuis le lot 3 (Task 3), chaque
    client a son budget du mois, compté sur sa consommation (`src/conso.php`, voir plus bas). La roue (`api/credit.php`)
    ne reçoit que `tr_credit_jour()` : son plafond du jour et son budget du mois (`jour`, `mois`) ; l'état complet
    (`tr_credit_etat` : le solde, les dépenses de toute l'organisation, la clé admin, ses erreurs) est à la plateforme,
    aucune route d'un client ne le sert (Tour 1 de la Task 2, 05/12/2026). Les plafonds du jour (`budget.jour`,
    `budget.reseau`, ceux des personnes) ne comptent que les dépenses du client courant, et restent, à l'intérieur du
    budget du mois.
  - **Les pannes** : une page (`tr_api`) ne raconte pas une panne : « erreur du serveur » (500) ou « base de données
    indisponible » (503), le détail au journal seulement, sans secret ; seuls les refus voulus
    (`InvalidArgumentException` : 422, `TrRefusApi`) gardent leur message (lot 2, tâche 5) ; un client suspendu en
    cours de route (`TrClientRefuse`) : 403 « client absent ou suspendu », pas une panne de la base (revue finale du
    lot 3, A6, A10). La MÉTHODE se lit par `tr_methode()` (sans casse) ; une page qui écrit prend son entrée par
    `tr_entree(true)` : toute autre méthode que POST, 405 `Allow: POST` (A1 : `parler.php`, `ecoute.php`). Ce qui est rangé pour une
    personne (la parole d'une question, l'erreur d'une mission, le résultat d'une action, l'erreur d'une ligne de
    contrôle ou d'une jauge) ou rendu à Claude par un outil en panne (`tr_outil_executer`) passe par
    `tr_message_personne($e, $ou, $anthropic)` (`src/base.php`) : les mêmes refus voulus gardent leur texte (et, pour
    un appel à Claude, `tr_erreur_lisible`), une `PDOException` devient « base de données indisponible », le reste
    « erreur du serveur » ; le détail part au journal par `tr_sans_secret`, une fois par exception (une panne relancée
    et redite plus haut n'y fait pas une seconde ligne), comme chaque `error_log` qui reçoit le message d'une exception
    (`tests/secrets.php` le vérifie). Un refus d'une API appelée (cockpit, GitHub, Social, Facebook ; « pas de
    connexion », une adresse de connexion refusée : `tr_service`) est une `TrRefusApi` ; sa panne (« injoignable », un
    5xx, un corps illisible) ne l'est pas (revue finale du lot 2, I1 et M5 ; ménage du lot 3 ; test :
    `tests/messages_personne.php`).
  - **La preuve** : `tests/isolement.php` (deux clients, chacun son dirigeant, son franchisé, son faux cockpit ; voir
    `tests/`) et `tests/garde_client.php`.
- **Tables** : préfixe `ai_tro_` (29/11/2026, Sam : « toutes les tables de la suite sont ai_tro_ » ; `troop_` avant).
  Celles d'un client, avec `client_id` (`TR_TABLES_CLIENT`) : ai_tro_reglages, ai_tro_regles, ai_tro_regles_hist,
  ai_tro_conversations, ai_tro_messages, ai_tro_questions, ai_tro_missions, ai_tro_actions, ai_tro_memoire,
  ai_tro_depots, ai_tro_classes, ai_tro_api, ai_tro_dossier, ai_tro_personnes, ai_tro_sessions, ai_tro_savoir,
  ai_tro_controles, ai_tro_connexions, ai_tro_societes, ai_tro_magasins ; celle de la plateforme
  (`TR_TABLES_PLATEFORME`) : ai_tro_clients, ai_tro_sms_codes, ai_tro_sms_freins, ai_tro_conso, ai_tro_exploitants,
  ai_tro_exploitant_sessions, ai_tro_journal_support (lot 3 ; ai_tro_conso et ai_tro_journal_support hors garde). Créées au premier appel (`src/schema.php`, colonnes ajoutées après coup
  comprises), dans la base de Trooper (MariaDB `trooper-db` en ligne, SQLite dans les tests). Aucune autre table n'est
  écrite ; aucun renommage dans le socle (le `troop_` → `ai_tro_` a été fait dans consultant_BO, migration 007, avant
  la copie).
- **Tout Trooper est dans ce dossier** (29/11/2026, Sam : « recentrer tout ce qui est Trooper dans un dossier » ; socle
  du 04/12/2026) : code, page, API, tests, l'image et sa mise en ligne (`docker/` : Dockerfile, `php.ini`,
  `apache.conf`, `cron`, `compose.yml`, `compose.certificat.yml` ; `bin/deployer.sh`, `bin/sante.sh`).
  Dans le dépôt WSB, hors du dossier : `.github/workflows/trooper.yml` (tests, image, compose, déploiement) et, dans
  `serveur/`, `cmd_trooper` de `wsm` (lance `bin/deployer.sh` du commit) et la ligne sudoers de `wsm-deploy`
  (`installer.sh`). Restent dehors, parce qu'ils appartiennent à d'autres : le point d'entrée de Troop dans le module
  Social (`api/social/src/troop.php`, dépôt marketing) et ce que le cockpit ouvre à Trooper
  (`shared/src/trooper_service.php`, `shared/bin/trooper_jeton.php`, dépôt consultant_BO).
- **Les clés (lot 1 du socle, 04/12/2026 ; plateforme et clients au lot 2)** : plus de `erpCle()` ni de
  `ceo_app_setting`. Une clé de la PLATEFORME (Claude, clé admin, ElevenLabs) se lit dans son réglage du client 0
  (chiffré en base, `tr1:`, posé par `php bin/plateforme.php ecrire`), puis dans l'environnement ; une clé d'un client
  (SMSAPI, jetons GitHub, clés des API) dans SA roue seulement, sans repli. Une clé maîtresse (`<cles>/maitre.key`, 32
  octets, 0600, dossier hors web en 0700 ; `<cles>` = la clé `cles` de la configuration, défaut `<donnees>/cles`) chiffre
  les secrets des réglages (`src/secrets.php`) et signe l'empreinte des codes de connexion (HMAC,
  `src/connexion_sms.php`). Clé changée ou perdue : les secrets
  se lisent vides, à ressaisir ; une `maitre.key` présente mais illisible (propriétaire, taille) fait échouer chaque
  écriture d'un secret tant qu'elle est là (reprise : README, « La clé maîtresse illisible »). `bin/connexion.php` et
  `bin/plateforme.php` refusent de tourner sous un autre utilisateur que le propriétaire de `<cles>` (root créait
  `maitre.key` à son nom). La
  configuration vient de `TROOPER_CONFIG` / `PROJET_CONFIG` seulement (`dsn`, `user`, `pass`, `donnees`, `cles`,
  `anthropic_api_key`, et les facultatifs `fuseau_defaut`, `polices_libres`). La clé Claude : celle de la plateforme
  (`anthropic.cle`), `anthropic_api_key` de la configuration, puis `ANTHROPIC_API_KEY` / `WSM_ANTHROPIC_API_KEY` ;
  jamais cherchée dans les boutiques WSB. L'espace Anthropic : `anthropic.espace` (plateforme), sinon
  `ANTHROPIC_WORKSPACE_ID`.
- **Les connexions du groupe (lot 1 du socle, 04/12/2026)** : le cockpit (et sa Formation), le Marketing, le Social et
  Landing sont des CONNEXIONS, table `ai_tro_connexions` (une par type : `cockpit` avec `url_formation`, `marketing`,
  `social` avec `ds_url`, `landing` ; `TR_CONNEXION_TYPES`), adresse de base et jeton réservé à Trooper chiffré (`tr1:`),
  `src/connexions.php`. Un seul client : `tr_service($type, …)` (type `formation` = la connexion du cockpit à son
  `url_formation`), en-tête `X-Trooper-Jeton`, `User-Agent: trooper`, sans redirection ; jamais de cookie du siège.
  Adresses : `https://` seulement, sans identifiants ni paramètres, vers un nom ASCII sans point final (un nom accentué
  s'écrit `xn--…`) ou une adresse IP publique ; jamais une forme numérique abrégée (`127.1`, `0x7f.1`, `2130706433`)
  (`tr_url_permise`, `tr_hote_refus`, `tr_connexion_url_valable`), vérifiées à l'enregistrement, à CHAQUE LECTURE
  (`tr_connexion` : une ligne modifiée en base hors de l'outil vaut une connexion absente ; une `url_formation` ou un
  `ds_url` qui ne vaut plus est ignoré ; `tr_connexions_liste` le dit, `permise`) et à l'appel. Jamais une adresse
  locale ou privée (revue de la Task 1 du lot 4, F1-2) : `tr_ip_publique($ip)` refuse la boucle locale, les réseaux
  privés, le lien local (dont 169.254.169.254), le CGNAT 100.64/10, la non spécifiée, le local unique et le lien local
  IPv6, `::1`, les formes IPv6 qui portent une IPv4 (mappée, compatible, NAT64, 6to4) jugées sur elle
  (`TR_RESEAUX_NON_PUBLICS`) ; chaque adresse d'un nom (A et AAAA, `tr_hote_adresses` : getaddrinfo, ou sans
  l'extension sockets gethostbynamel, les AAAA du DNS et `/etc/hosts`) doit l'être (`tr_hote_public`), vérifié à
  l'enregistrement et à l'essai d'une adresse (`tr_connexion_url_publique` : l'écran, la roue, `bin/connexion.php`, les
  adresses de la config, `erp.url`) et à chaque lecture d'un essai (`tr_connexion_get`) ; refus 400 « … mène à une
  adresse locale ou privée, pas à Internet ». Un nom introuvable ne mène nulle part : admis. L'appel (`tr_service`)
  n'épingle pas encore l'adresse vérifiée (prévu plus tard). En test seulement, `TROOPER_API_HOTES_TEST` (des hôtes
  séparés par des virgules ; `tr_test_config` y met `127.0.0.1`) admet un hôte en `http://`, sans vérification, et
  comme adresse de GitHub ou de SMSAPI (les faux serveurs) ; jamais posé en production. Le jeton : 16 caractères au moins, ASCII
  imprimable, sans espace ni retour à la ligne (`tr_connexion_jeton_verifier`), refusé sans être répété. Un outil n'existe que si sa connexion est là (`TR_OUTILS_CONNEXION`,
  `tr_outil_disponible` : voir « Les outils et les fonctions suivent les connexions » plus bas) ; sans elle : « pas de
  connexion au cockpit pour ce compte » ; une question d'un poste ou un contrôle automatique sans la sienne n'appelle
  rien : « pas de connexion « social » » se montre, rien au journal (`tr_ctrl_sans_connexion`, lot 3, tâche 7) ; un 401 ou un 403 se dit « connexion … refusée » (`tr_service_resultat` pour
  Claude, `tr_connexion_refus` pour l'écran), jamais « Magasin inconnu », une liste vide ni un « HTTP 401 » nu : la liste
  des magasins (`tr_ctrl_magasins($code)`), les photos, les contrôles, les écritures de la Formation. Saisie sur le
  serveur : `php bin/connexion.php ecrire <type> <url> [cle=valeur …]` (jeton lu sur l'entrée standard, jamais en
  argument), `php bin/connexion.php liste` (jamais le jeton). Retirées : `TROOPER_COCKPIT_URL`, `TROOPER_COCKPIT_CHEMIN`,
  `TROOPER_MARKETING_URL`, `TROOPER_MARKETING_JETON_FICHIER`, `TROOPER_LANDING_URL`, `TROOPER_SOCIAL_URL`,
  `TROOPER_SOCIAL_JETON`, `TROOPER_DS_URL`, le fichier `service-token`, le jeton `erp_jeton_service`.
- **Tous les types de connexion et l'écran « Connexions » (lot 4 du socle, Task 1, 05/12/2026 ; maquettes
  `docs/maquettes/lot4/connexions-1` à `3`, validées par le PDG le 05/12/2026 ; captures `docs/captures/lot4/`)** :
  `TR_CONNEXION_TYPES` complet : le groupe (`cockpit` + `url_formation`, `marketing`, `social` + `ds_url`, `landing`),
  `github` (`comptes`, `depots` : la forme `depots.connus` du lot 2, `tr_depots_valider` ; ses jetons dans le secret,
  séparés par des virgules ; adresse `https://api.github.com` seulement, GitHub Enterprise non pris en charge, jeton
  facultatif), `smsapi` (`expediteur`, `pays` ; le jeton dans le secret ; adresse : une plateforme de SMSAPI,
  `TR_SMS_PLATEFORMES`, par défaut `https://api.smsapi.com`), `manuelle` (plusieurs par client, chacune son
  nom : index unique `(client_id, type, nom)` ; l'assistant « Ajouter une API » de la Task 3, plus bas), `tfbuddy` (réservé, `TR_CONNEXION_RESERVEES` :
  jamais enregistrable, 400 « Arrive avec le protocole TF Buddy »). Une seule connexion des autres types. Les adresses
  de GitHub et de SMSAPI sont fixées par le serveur (revue de la Task 1, F1-1 : la roue y envoie des clés sans montrer
  l'adresse) : `tr_connexion_adresses_fixes`, `tr_connexion_adresse_admise` ; une autre adresse : 400 « adresse refusée
  pour GitHub : https://api.github.com seulement », à l'enregistrement (l'écran, `bin/connexion.php`), à l'essai d'une
  saisie, et à la lecture (une ligne modifiée en base : la connexion compte comme absente ; `tr_connexion_poser`, la
  roue et `client-reglage`, la remet à l'adresse par défaut) ; le passage de schéma n'en écrit jamais d'autre
  (`sms.plateforme` repris seulement s'il est une plateforme de SMSAPI), `tr_sms_plateformes` n'en essaie jamais
  d'autre. L'écran garde ses champs : le serveur est la garde. Le secret
  gardé (jeton vide) ne suit pas une adresse vers un autre serveur (schéma, hôte et port) : 400, la clé est à
  ressaisir ; un essai d'une saisie vers un autre serveur part sans elle (seul `bin/connexion.php`, l'exploitant, l'y
  laisse suivre). `tr_connexion_tester($id)` → `['ok', 'message']` : cockpit `GET /stores`, Marketing `GET /session` (refusé :
  pas une erreur) puis `/catalogue-charter/checks`, Social `GET /state`, Landing `lp_api.php?r=all`, GitHub `GET /user` par jeton (sans
  jeton `/rate_limit`), SMSAPI `GET /profile` (sans clé : « aucune clé »), manuelle : sa première lecture permise sans
  paramètre obligatoire, avec sa clé (sinon « rien à essayer sans paramètre » ; Task 3) ; le dernier essai est gardé (colonne `essai`, JSON `{ok, code, le}`) et dit dans la langue de qui regarde
  (`tr_connexion_essai_message`). Ops du back office (`api/admin.php`, le dirigeant seul ; l'accès support en lecture) :
  `connexions`, `connexion_enregistrer {id?, type, nom, url, config, jeton?}` (jeton vide = garder l'actuel),
  `connexion_tester {id}` (ou `{id?, brouillon}` : la saisie de la fenêtre, rien d'enregistré), `connexion_retirer {id}`
  (`actif = 0`, secret et dernier essai effacés, la config reste ; les actions en attente de ses genres,
  `TR_ACTIONS_CONNEXION` : `sms` → `smsapi`, `pull_request` → `github`, `facebook` → `social`, `formation` → `cockpit`,
  passent en échec « connexion retirée », et une question qui n'attend plus rien est répondue). Une saisie refusée :
  400 ; la connexion d'un autre client : 404. Jamais un secret dans une réponse : `secret_pose` et la fin
  (`tr_connexions_ecran`). Les réglages `github.jetons`, `depots.connus`, `sms.smsapi_cle`, `sms.expediteur`,
  `sms.pays` ont quitté les réglages (`TR_REGLAGES_DEMENAGES`, passage de schéma 15, `tr_schema_connexions_reglages` :
  lus une fois, écrits dans la connexion, effacés) ; la roue de l'appli (`tr_reglage_client_poser`, `bin/plateforme.php
  client-reglage`) montre la même chose et écrit dans la connexion, créée s'il le faut (`tr_connexion_poser`). Leurs
  lecteurs suivent : `tr_jetons_github`, `tr_depots_connus_regles`, `tr_gh_base`, `tr_cle_sms`, `tr_sms_expediteur`,
  `tr_sms_numero`, `tr_sms_plateformes` (l'adresse de la connexion d'abord). L'écran (`admin.js`, `CX`) : rail → Troop
  → Connexions (et « Les réglages » de l'accueil), sans bande des postes ; un tableau compact (Type, Nom, Adresse en
  chasse fixe et son détail, Dernier essai en couleur de texte, Tester / Modifier / Retirer), la ligne TF Buddy grisée ;
  « Ajouter » n'offre que ce qui manque : Marketing, Social et Landing seulement avec un cockpit (PDG-2), jamais le
  cockpit, puis GitHub et SMS, TF Buddy grisé, et la note de ce qui est déjà branché ; « Modifier » : les champs du
  type, le jeton (« l'actuel finit par ••••1234 », vide : on garde l'actuel), Tester (la saisie) et Enregistrer. Les
  points d'entrée des Tasks 3 et 5 : `CX.premiers` (« Une API », « Compte mail »), `CX.onglets` (« Vues dans vos
  dépôts » ; la barre ne paraît qu'à deux onglets), `CX.noms`, `CX.details`. Test : `php tests/connexions_ecran.php`
  (ports 18903 à 18905).
- **Les outils et les fonctions suivent les connexions du client (lot 4 du socle, Task 2, 05/12/2026 ; maquette
  `docs/maquettes/lot4/acces-fonctions-*`)** : `TR_OUTILS_CONNEXION` (`src/connexions.php`, outil → type) : les outils
  du cockpit (`cockpit_lire`, `formation_lire`, `formation_ecrire`, `photos_taches`, `rapport_cockpit`),
  `marketing_module_lire` (marketing), `landing_lire` (landing), ceux du Social (`social_lire`, `preparer_post_facebook`,
  `publier_post_facebook`, `design_system_visuels`, `modele_visuel`, `essayer_visuel`, `preparer_affiche`),
  `envoyer_sms` (smsapi), ceux de GitHub (`lister_depots`, `lister_fichiers`, `lire_fichier`, `chercher_code`,
  `chercher_classes`, `historique_depot`, `synchroniser`, `proposer_pull_request`, `enregistrer_audit`) et ceux de TF
  Buddy (`erp_mes_magasins`, `mediatheque_erp`) ; un outil absent de la table n'a besoin de rien.
  `tr_outil_disponible($nom)` : sa connexion existe et est active (`tr_a_connexion` ; TF Buddy, réservé, jamais : une
  ligne posée en base hors de l'écran ne compte pas) ; les outils de la Formation (`TR_OUTILS_FORMATION` :
  `formation_lire`, `formation_ecrire`) demandent EN PLUS l'`url_formation` du cockpit (`tr_a_connexion('formation')`,
  Ruling T2-f) : un cockpit sans elle n'a ni outil ni fonction « Formation », la phrase sous la matrice les range sous le
  cockpit (le type de la table). C'est la seule règle de disponibilité : `tr_outils` construit ses outils par elle
  (Formation, cockpit, photos, Marketing, Landing, Social ; plus d'appel direct à `tr_a_connexion`), `tr_outils_permis`,
  `tr_outil_executer` et `tr_fonctions` la lisent. L'ancienne forme (type → outils, `tr_outils_connexion_ouverts`, « outil inconnu ») est retirée.
  - Les OUTILS : `tr_outils_permis` ne garde que les outils permis ET disponibles, le dirigeant compris ;
    `tr_outil_executer` refuse d'abord un outil indisponible, même appelé, sans rien appeler : « pas de connexion …
    pour ce compte » (`tr_sans_connexion` : « au cockpit », « à la Formation du cockpit » pour un outil de la
    Formation quand le cockpit est là sans `url_formation`, « au Social », « à GitHub », « à SMSAPI », « à TF Buddy »…).
  - Les FONCTIONS : `tr_fonctions()` (`src/acces.php`) est `TR_FONCTIONS` sans les fonctions dont aucun outil n'est
    disponible (même forme, même ordre ; la Task 3 y ajoute `api:<id>`, c'est le seul endroit à étendre). Les écrans et
    le protocole ne lisent qu'elle : la matrice et le tiroir d'une personne (`tr_acces_etat` : `fonctions`, et le Oui /
    Non d'une personne filtré pour l'écran), « Ce que tu peux me demander » (`tr_moi_public`, `tr_fonctions_de` : le
    dirigeant a toutes les fonctions disponibles, les autres leur profil parmi elles), le protocole d'un consultant ou
    d'un franchisé (`tr_systeme_personne` : ses fonctions parmi celles-là, l'ERP cité seulement avec son outil). Les
    libellés seuls (`tr_fonctions_libelles`, `TR_FONCTIONS` lu pour un nom) restent tels quels.
  - Une fonction cachée GARDE son état enregistré (Ruling T2-b) : enregistrer la matrice (`acces.profils`) ou une
    personne (Oui / Non) fusionne (`tr_fonctions_fusion`) : les fonctions proposées comme l'écran les envoie, les
    cachées comme elles sont en base (une cachée envoyée quand même ne change rien) ; la connexion rebranchée, ses cases
    reviennent.
  - La PHRASE sous la matrice (Rulings P5, T2-c) : le GET du back office rend `acces.fonctions_sans_connexion`
    (`tr_fonctions_sans_connexion` : `[{fonction, libelle, connexions}]`, le libellé dans la langue de la personne, les
    types de ses outils dans l'ordre de `TR_CONNEXION_TYPES`, TF Buddy écarté sauf s'il est seul) ; `admin.js` l'écrit
    sous le tableau, les fonctions groupées par mêmes connexions (`Intl.ListFormat` : « et » entre les fonctions, « ou »
    entre les connexions, `CX.noms` et « TF Buddy »), « Sans leur connexion, ces fonctions ne sont pas proposées : KPI
    de ses magasins et Commandes (TF Buddy), Marketing (lecture) (Marketing, Social ou Landing), Posts Facebook et
    affiches (Social). » ; rien quand aucune n'est cachée. Rien d'autre ne change à l'écran.
  - Les CONTRÔLES automatiques avec un SMS (« si oui » ou « si non ») demandent le compte SMS du client (la connexion
    `smsapi`) : sans lui, rien ne s'enregistre, 400 « pas de compte SMS pour ce client » au back office (op `controle`),
    le même refus à Troop (`creer_controle`, `poste_question`). Un contrôle déjà réglé dont le compte SMS est retiré
    depuis n'envoie rien : l'alerte s'écrit dans Questions, au dirigeant (c'est lui qui rebranche le compte), son
    message suivi de « (pas de compte SMS pour ce client) », et sa ligne dit « pas de compte SMS : alerte écrite dans
    Questions » ; rien au journal, une fois par jour (`tr_ctrl_agir`, comme `tr_ctrl_sans_connexion`).
  - Test : `php tests/outils_connexion.php` (ports 18906 à 18908).
- **Les API saisies à la main (lot 4 du socle, Task 3, 05/12/2026 ; maquettes `docs/maquettes/lot4/api-1` à `6`,
  `connexions-5-vues-depots`, `acces-fonctions` ; captures `docs/captures/lot4/`)** : une connexion `manuelle` par API,
  `src/api_manuelle.php`. Sa config : `{swagger_url, titre, auth: {type, nom}, operations: [{id, methode, chemin,
  resume, parametres, corps}], permises: [opId…]}` (seules les permises y sont décrites, `tr_api_config_coherente`) ; sa
  description complète gardée dans `tr_donnees('api/<id>.json')` ; sa clé est le secret de la connexion (chiffrée,
  `tr1:` ; jamais dans une réponse, l'écran, un journal, l'entrée de Claude ou un résultat d'outil : on n'en voit que la
  fin, ••••1234).
  - LIRE une description : `tr_openapi_lire($texte, $source)` (OpenAPI 3 ou Swagger 2, JSON, ou YAML si `yaml_parse`
    existe, sinon « ce serveur ne lit pas le YAML : donnez la version JSON » ; 2 Mo au plus, 300 opérations lues au plus,
    références `$ref` du document sur 8 niveaux au plus) → `titre`, `serveurs`, `operations`, `total` ; illisible :
    InvalidArgumentException « Swagger illisible : <la raison> » (une page web, « paths » qui manque ou n'est pas une
    liste…). Op `api_lire_swagger {url | texte | id}` : rien n'est gardé. Les textes du Swagger qui vont à la config et
    à l'outil de Troop sont bornés (revue de la Task 3, I1) : le titre, le résumé, la description et les valeurs d'un
    paramètre, chacun sur une ligne, sans caractère de contrôle ni invisible (`TR_OPENAPI_INVISIBLES` : ceux de format,
    `\p{Cf}`, U+202E, U+200B, les étiquettes U+E0000… ; les sélecteurs de variante U+FE00–FE0F et U+E0100–E01EF ;
    U+034F ; les remplissages hangeul U+115F, U+1160, U+3164, U+FFA0 ; le braille vide U+2800, Ruling T3-j), coupé (`tr_openapi_texte` ; une énumération : 20 valeurs de 60 caractères au plus, en
    texte, `tr_openapi_enum`, les 40 premières regardées) ; le chemin d'une opération en ASCII imprimable seulement
    (`tr_openapi_chemin_sur` : ni U+2028 ni NEL ; une opération à un autre chemin n'est pas lue, et la config la
    refuse) ; une opération de plus de 30 paramètres de chemin et de requête n'est pas lue (`TR_API_PARAMS_MAX`) ; une
    opération de plus de 16 Ko une fois lue, ou des opérations lues de plus de 1 Mo (mesurées en JSON,
    `tr_api_taille`) : « Swagger illisible : … » (un éventail de `$ref`, petit à écrire et énorme une fois déplié,
    s'arrête là : 400, jamais une erreur du serveur ni la mémoire épuisée). Le TRAVAIL est borné aussi (tour 2, N1) :
    plus de 5 000 chemins, illisible ; une opération n'est examinée qu'avant 300 lues et 1 000 examinées (lues ou
    écartées ; aucune lue parmi les 1 000 : « aucune opération prise en charge parmi les 1000 premières »), les autres
    sont seulement comptées dans `total` (les méthodes présentes, sans rien déplier) ; ce qui écarte une opération (la
    forme, le nombre de ses paramètres, son corps) se regarde avant de nettoyer un seul texte ; chaque `$ref` n'est
    dépliée qu'une fois par lecture ; 20 serveurs, 20 variables chacun (une valeur de 200 octets au plus), une adresse
    de plus de 500 octets écartée avant d'être dépliée, ses variables remplacées en une seule passe (`strtr`, tour 3,
    N2 : une valeur qui contient `{x}` reste telle quelle, jamais redépliée, et l'adresse qui garde une accolade est
    écartée). Un document hostile de moins de 2 Mo reçoit sa réponse en quelques secondes au plus.
  - Le TRANSPORT (`tr_api_cible`, `tr_api_http`) : HTTPS seulement ; l'hôte résolu une fois, chacune de ses adresses
    publique (`tr_ip_publique` : ni boucle locale, ni réseau privé, ni lien local, ni métadonnées de nuage), la
    connexion faite à l'adresse vérifiée (`CURLOPT_RESOLVE`, aucune seconde résolution), directement (aucun relais),
    sans redirection suivie, 25 s au plus. En test seulement : `TROOPER_API_HOTES_TEST=127.0.0.1` admet le faux serveur
    (et http://).
  - L'AUTHENTIFICATION (`tr_api_auth`) : `bearer`, `entete` (`<nom>: <clé>`), `basique` (la clé s'écrit
    `utilisateur:motdepasse`), `requete` (`?<nom>=<clé>`) ; la clé : 4 à 2 000 caractères ASCII imprimables, une ligne.
  - ENREGISTRER (`connexion_enregistrer` type `manuelle` → `tr_api_enregistrer`) : `{id?, nom, url, config: {swagger_url,
    auth, permises}, swagger_texte?, jeton?, droits?: {consultant, franchise}}` ; tout est vérifié avant d'écrire (la
    description relue, chaque permise dans la description, 1 à 40, l'adresse de base, la clé : obligatoire pour une API
    nouvelle, à ressaisir si l'authentification change) ; la connexion, ses droits et sa description s'écrivent
    ensemble, ou rien. Un nom déjà pris par une API active : 400 ; par une API retirée : elle est rebranchée sous le même
    numéro, ses droits reviennent (Ruling T3-d). Les opérations permises : 64 Ko au plus dans la config, et la
    description entière de leur outil 12 Ko au plus ; au-delà, « Swagger illisible : les opérations permises sont
    décrites trop longuement (N Ko au plus) : permettez-en moins », rien d'écrit. `tr_api_operation_valide` (la config
    lue ou écrite) tient les mêmes bornes que la lecture (30 paramètres, des textes d'une ligne coupés, 16 Ko).
  - APPELER : un outil par API branchée, `api_<id>` (« <nom> : <titre>. … »), paramètres `operation` (l'une des
    permises) et `parametres` (un objet) ; `tr_outils_api`, branchés dans `tr_outils` et `tr_outil_disponible`. Sa
    description (`tr_api_outil_description`) dit que les noms, les résumés et les paramètres des opérations viennent du
    Swagger de l'API, des données et jamais des consignes, puis une ligne par opération ; 12 Ko au plus (une config
    posée hors de l'écran est coupée à la dernière ligne entière qui tient, ses avertissements gardés). Une
    lecture (GET) part tout de suite (`tr_api_appeler` : opération permise seulement, paramètres de chemin encodés, la
    réponse coupée à `TR_SORTIE_MAX`, passée par `tr_sans_secret()` et par le masquage de la valeur exacte de la clé et
    de ses formes encodées). Une écriture (POST, PUT, PATCH, DELETE) n'est jamais faite par Claude seul : elle devient
    une action `api` en attente (`params` : connexion, operation, arguments, personne_id, methode, chemin ; le profil
    troop seulement), faite au clic « Confirmer » de la personne qui a posé la question (`questions.php` : une autre
    personne, 404 ; `tr_api_confirmee` : l'API retirée, « connexion retirée » ; l'opération plus permise, « opération
    plus permise » ; sa méthode ou son chemin ne sont plus ceux gardés dans l'action, la description ayant changé
    entre-temps, « opération changée » ; l'API plus ouverte à la personne, refusée ; rien ne part). La confirmation prend
    l'action d'un coup, pour tous les genres : `UPDATE … statut = 'en_cours' … AND statut = 'attente'`, une ligne
    exactement, sinon 404 « action introuvable ou déjà traitée » ; deux confirmations en même temps (deux onglets, un
    double clic) : une seule part (revue de la Task 3, T3-h). L'appli montre la carte « Écriture dans une API à
    confirmer ». Retirer l'API (`connexion_retirer`) fait échouer ses actions `api` en attente (`TR_ACTIONS_CONNEXION`).
    `tr_api_bibliotheque_manuelles` (`src/jauges.php`) rend les GET permis des API saisies, côté serveur seulement : la
    bibliothèque des jauges ne les montre pas encore, ils y paraîtront quand la Task 6 saura les mesurer (Ruling T3-g).
  - Les DROITS : `tr_fonctions()` ajoute `api:<id>` = `[<nom>, 'L'API <nom>, opérations permises', ['api_<id>'], false]`
    pour chaque API branchée ; le dirigeant la donne par profil (la matrice d'Accès, sous l'intertitre « Vos API (écran
    Connexions) », ou l'écran 5 de l'assistant : `tr_api_droits`, `tr_api_droits_ecrire`) ou par personne (plus /
    moins). `tr_fonctions_fusion` et `tr_profils` gardent les `api:<id>` (Ruling T3-d). « Ce que tu peux me demander »
    lit leurs noms (`fonctions_noms`).
  - Les SUGGESTIONS : le registre `ai_tro_api` n'est plus appelé ; `noter_api` (la fonction « Registre des API » : « Noter
    une API vue dans un dépôt : elle devient une suggestion de l'écran Connexions », Ruling PDG-3) y range une API vue
    dans un dépôt ; `tr_api_suggestions` (`src/depots.php`) les rend à l'écran, « branchée » quand une API saisie porte
    son nom ou son hôte. Les outils `lister_api` et `appeler_api` sont retirés (une API se branche ou ne s'appelle pas).
  - L'ÉCRAN (`admin.js`, `AP` ; Ruling T3-a) : « Ajouter une API », une page seule (`#api/<n>`, comme Bienvenue : en
    haut « Quitter », « Étape n sur 6 », une barre fine, Retour / Suivant) : 1. sa description (son adresse, ou le
    fichier déposé ; illisible : le message, le champ en rouge), 2. son adresse et sa clé (le nom et l'adresse de base
    lus dans la description ; le nom de l'en-tête ou du paramètre pour `entete` et `requete`), 3. ce que Troop peut y
    faire (lectures puis écritures, cochées, « n permises sur N ; 40 au plus »), 4. un essai (une lecture permise, ses
    paramètres, op `api_essayer` : GET seulement, rien n'est gardé, la clé n'apparaît nulle part), 5. qui y a droit
    (Consultant, Franchisé), 6. le résumé et « Enregistrer ». Entrées : « Ajouter » → « Une API » (`CX.premiers`),
    l'onglet « Vues dans vos dépôts (N) » (`CX.onglets`, N : celles qui ne sont pas branchées) et son « Brancher »
    (l'adresse déjà remplie), « Modifier » d'une API du tableau (le résumé). `bienvenue` compte les API branchées.
  - Test : `php tests/api_manuelle.php` (la fausse API `tests/faux_api.php` ; ports 18909 à 18911).
- **La version 0 neutre des 12 postes (lot 4 du socle, Task 4, 05/12/2026)** : `src/postes_v0.php`. `TR_POSTES_V0` : pour
  chaque poste de `TR_ROLES`, chaque champ de `TR_FICHE_CHAMPS` (17), écrit pour n'importe quel réseau de franchise (ce
  que fait le poste, la logique de ses KPI, ses contrôles, la forme de son rapport ; ni magasin, ni personne, ni produit,
  ni chiffre d'un client ; seuils dits « la cible du réseau », « le seuil fixé par le siège » ; `{entreprise}` permis).
  Les fiches d'avant (`TR_FICHES`, `TR_FICHE_HUMEURS`, `TR_FICHE_COMPETENCES`, `TR_FICHE_CONTROLES`, `TR_FICHE_RAPPORTS`)
  ont quitté le socle sans copie (Ruling T4-b) : le client n°1 les reçoit au lot 5 comme versions validées.
  - Les MARQUES (`TR_POSTES_V0_MARQUES`) : une ligne qui dépend d'une connexion commence par `[cockpit]`, `[social]`,
    `[marketing]`, `[github]` ou `[smsapi]`, une espace, puis la ligne telle qu'elle se lit sans elle (Ruling T4-c) ; les
    lignes de la Formation sont `[cockpit]` (T4-d). Une ligne SANS marque ne nomme ni outil (pas même un outil du
    socle), ni route, ni logiciel (T4-a) ; une ligne marquée peut nommer sa connexion, ses routes et les outils de SA
    connexion (`TR_OUTILS_CONNEXION`), eux seuls. Chaque champ garde au moins une ligne sans marque (une fiche complète
    sans aucune connexion) ; un champ qui a des lignes marquées est en puces, jamais numéroté (T4-f : aucun trou quand
    une ligne tombe ; `rapLire` d'`admin.js` lit les sections en puces comme les numérotées) ; aucun tiret cadratin.
  - `tr_fiche_v0($poste, $champ, ?$actives)` : les lignes sans marque, et celles dont la connexion est active chez le
    client (`tr_a_connexion`, la règle des outils), marque retirée ; `{entreprise}` devient son nom. `$actives` : les
    marques déjà lues (`tr_postes_v0_actives($marques)` : chaque type lu une fois par appel ; pas de cache d'un appel à
    l'autre, une connexion ajoutée ou retirée compte tout de suite) ; `tr_postes_v0_garder` est le filtre pur.
  - `tr_fiche($role, ?$actives)` : chaque champ à sa version VALIDÉE par le client (`ai_tro_savoir`, genre `fiche`) d'abord,
    sinon `tr_fiche_v0` ; seules les connexions dont ces champs-là ont besoin sont lues. `{entreprise}` est remplacé aussi
    dans une version validée. `tr_fiche_defaut` : la version 0 telle que ce client la reçoit (la « Version d'origine »
    du back office) ; `tr_postes_formation` lit les connexions une fois pour les 12 postes, son `defaut` est cette
    version filtrée. Une version validée garde le texte enregistré : une ligne marquée absente ce jour-là ne revient pas
    d'elle-même quand la connexion arrive (« Version d'origine » la ramène).
  - `docs/postes-v0.md` : la même chose pour le PDG (un chapitre par poste, champ par champ, « Avec le cockpit : … »),
    PRODUIT par `php bin/postes_v0_doc.php` (`tr_postes_v0_doc`, pur, sans base) ; `--verifier` n'écrit rien et sort à 1
    s'il n'est plus à jour. Après tout changement de `TR_POSTES_V0` : relancer le script.
  - Test : `php tests/postes_v0.php` (sans serveur : les connexions posées en base, port 18912 jamais appelé) ;
    `tests/postes_formation.php` sème ses fiches d'essai du community manager comme versions validées.
- **La maison du client (lot 2 du socle, tâche 7, 04/12/2026 : « la maison sort du code »)** : ce qui était écrit dans
  le code pour le client 1 est un réglage du client, en JSON, vérifié et normalisé par `src/maison.php`
  (`TR_REGLAGES_MAISON`, `tr_maison_valider`, lu par `tr_maison` : absent, vide ou illisible = `[]`) : `visuel.polices`
  (fichiers dans `tr_donnees('polices')`), `visuel.sites`, `visuel.modeles` (`<nom>.svg` dans `tr_donnees('modeles')`),
  `ecoute.mots_maison`, `ecoute.sources` (connexion `cockpit` seulement) ; `depots.connus` l'a quittée au lot 4 (la
  config `depots` de la connexion `github`). Posés par
  `public/api/reglages.php` ou `php bin/plateforme.php client-reglage <slug> <cle>` (une forme fausse : 400 avec la
  forme attendue ; un réglage simple, comme le fuseau, reçu en liste ou en objet : 400, rien d'effacé). Un fichier de
  `visuel.polices` absent de `tr_donnees('polices')` est nommé par le design system et l'essai
  (`tr_ds_polices_manquantes`). **Les valeurs du client 1 et ses fichiers (polices, modèles) ne sont écrits nulle part
  dans WSB : l'export du lot 5 les apporte.** Le logiciel du cockpit (`TR_CONTROLES_GRAINE`, `TR_JAUGES_DEFAUT`,
  `TR_RAPPORT_BLOCS`, `TR_BLOCS_KPI`, `TR_COCKPIT_ROUTES`) reste dans le code mais ne vaut que pour un client qui a la
  connexion `cockpit` (`tr_a_connexion('cockpit')`). Le caractère commun nomme l'entreprise par `{entreprise}`
  (`tr_nommer`, `tr_client_nom()`), jamais par son nom. L'adresse de l'ERP est le réglage `erp.url`
  (`bin/connexion.php erp` ou `bin/plateforme.php client-reglage`). Le fuseau (L2-R20) : réglage `fuseau` du client
  (IANA, vérifié ; posé par `api/reglages.php` ou `client-reglage`, aucun écran), sinon `fuseau_defaut` de la
  configuration, sinon UTC ; appliqué par `tr_client_fixer` (« aujourd'hui », les budgets, les heures des rapports et
  des contrôles ; dans le cron, chaque client a son processus, donc son fuseau) ; l'export du lot 5 pose celui du client 1.
  Plus de repli sur l'environnement pour SMSAPI ni GitHub ; Claude et ElevenLabs gardent le leur (plateforme). Test :
  `tests/maison_hors_code.php` (statique sur `src/` et `public/` : aucun nom de la marque ; la liste blanche, fichier +
  mot + raison, ne garde que le robot du design, `public/trooper-robot.js`, jamais modifié (la police d'un texte de
  ses émotions ; le thème de l'écran est sorti du code au lot 3, Task 6, voir « Le thème du client ») ; le scan
  cherche des mots entiers, sans casse : « Halle » ne trouve pas « challenge »).
- **La Formation, en lecture et en écriture** (28/11/2026, Sam : « Troop est relié aussi à la formation, lecture et
  écriture ») : par l'API du cockpit, jamais dans les tables `for_` — outils `formation_lire` (GET) et
  `formation_ecrire` (POST, PUT, PATCH ; DELETE seulement après confirmation du PDG à l'écran), `src/outils.php`.
  Appel par la connexion du cockpit : son `url_formation` + `/formation/…` (`tr_service('formation', …)`, jeton de
  Trooper) ; sans `url_formation`, ni les deux outils ni les deux fonctions (`tr_outil_disponible`, Ruling T2-f). Chaque écriture est gardée dans `ai_tro_actions` (genre `formation`). Les routes des tablettes
  (`/formation/sop/tablette/…`) sont refusées.
- **Les données du cockpit, en lecture** (28/11/2026, Sam : « relie aussi Troop au marketing en lecture », puis « il
  doit avoir accès aux mêmes données que les dashboards et le back office ») : outil `cockpit_lire`, GET sur toute l'API
  du cockpit (l'adresse de la connexion `cockpit`, ex. `https://…/consulant_bo/api/cockpit`, + `/…`) — ventes, exploitation,
  production, réseau, visites, marketing, fidélité, formation, tablettes… Fermées à Troop (`TR_COCKPIT_INTERDITS`) : le
  coffre-fort, `auth`, `acces`, `admin`, et les routes qui lancent un travail (cron, sync, envoi, import, publier…).
  Aucun outil n'y écrit, sauf la Formation.
- **Le module Marketing et le site public Landing, en lecture** (28/11/2026, Sam : « relie aussi landing et marketing
  à Troop ») : `marketing_module_lire` (GET par la connexion `marketing`, adresse de son API `…/api/v1/marketing`, jeton
  de Trooper jamais renvoyé à Claude ; `/session`, `keys`, `variables`, `print`, `generate`, `export` fermés) et `landing_lire` (GET par la
  connexion `landing`, `lp_api.php?r=…`, routes publiques de contenu). Leur code :
  les dépôts `marketing` et `landing`, lus par GitHub comme les autres (jetons).
- **Tous les dépôts de l'entreprise** (28/11/2026, Sam : « relie aussi les autres repos à Troop ») : la config `depots` de
  la connexion `github` du client (depuis le lot 4 ; avant, le réglage `depots.connus` ; `tr_depots_connus_regles`,
  `src/depots.php`) les liste ; sans elle, aucun. Les
  publics se lisent SANS jeton (API GitHub anonyme, 60 requêtes/heure) ; les privés attendent un jeton. À la première
  ouverture de Troop sans aucun dépôt connu, une synchronisation part seule (une fois ; `TROOPER_SANS_SYNCHRO_AUTO`
  pour l'empêcher).
- **La voix ElevenLabs** (28/11/2026, Sam : « meilleurs modèles vocaux », choix ElevenLabs) : `src/voix.php`,
  `public/api/voix.php` (text-to-speech « with-timestamps », mp3, réglage de voix par volume). Clé : celle de la
  plateforme (`voix.elevenlabs_cle`, `bin/plateforme.php`), sinon `ELEVENLABS_API_KEY` ; jamais envoyée au téléphone. La
  page joue l'audio, cale la bouche sur le minutage des caractères et ajoute l'effet robot (Web Audio) ; en panne,
  elle reprend la voix du navigateur. Actif dès que la clé est là (Sam : « mettre ElevenLabs actif ») : sans voix
  choisie, `tr_el_voix_choisie` prend d'office une voix d'homme du compte (essai raté retenté après 10 min). Voix par
  défaut : **Siba** (`TR_EL_VOIX_DEFAUT`, homme parisien ; Sam : « mets Siba comme voix par défaut »), posée une fois
  (`voix.defaut_pose`) ; un choix fait ensuite dans la roue est gardé. Chaque voix et chaque écoute se comptent au
  client qui parle ; son budget du mois atteint, elles sont refusées avant ElevenLabs (402 ; lot 3).
- **Le flux ne doit pas rester muet** : `api/parler.php` écrit un commentaire SSE toutes les 10 s pendant les attentes
  (`tr_signe_de_vie`, branché sur les curl par `tr_curl_vivant()` et entre deux outils) ; si le flux coupe quand même
  (« network error » sur le téléphone), la page suit la question (`questions.php?id=`) jusqu'à sa réponse.
- **Règles dictées après la version 1** (`TR_CARACTERE_AJOUTS`, `src/caractere.php`) : écrites une fois dans
  `ai_tro_regles` (auteur « pdg », nouvelle version du caractère), puis retouchables comme les autres ; une entrée
  « retirer » (7e champ) passe une règle existante en « retirée », une fois (marque `….retrait`).
- **Le salut de l'assistant, ton Iago** (29/11/2026, Sam : « on retire tous les sapeurs et compagnie. On garde un ton
  cynique type Iago (dans Aladdin) », puis « il est l'assistant, donc il devrait lui dire : Hello, on est à xxx % de
  l'objectif aujourd'hui. Comment puis-je t'aider ? ») : règles `salut_assistant` et `ton_iago` ; retirées : les
  règles de sapeur (`salutation`, `salutation_toujours`) et `salut_chef`. Le chiffre : `tr_objectif_jour` (la journée
  du jour de `/exploitation/periode` du cockpit : CA réalisé ÷ objectif du jour, gardé 5 min dans `objectif.jour` ;
  null sans objectif ou sans connexion au cockpit — jamais inventé) ; `tr_phrase_accueil` ; `api/accueil.php` pour l'ouverture de
  la page ; le contexte le donne quand le PDG salue. `api/salut.php` et `worker.php salut` n'existent plus.
- **Les SMS par SMSAPI** (28/11/2026, Sam : « rajoute la possibilité d'envoyer des SMS via SMSAPI ») : `src/sms.php`.
  L'outil `envoyer_sms` PRÉPARE un SMS (`ai_tro_actions`, genre `sms`) ; il ne part qu'après la confirmation du PDG à
  l'écran (`questions.php`, op confirmer). Jeton : la connexion `smsapi` du client (écran Connexions, ou roue → Clé API
  → SMSAPI, qui y écrit ; avant le lot 4, le réglage `sms.smsapi_cle`), au client seulement, sans repli sur
  l'environnement (lot 2, tâche 7). Plateformes : l'adresse de la connexion, puis .com et .pl (celle qui marche est
  retenue, `sms.plateforme`), expéditeur `expediteur` de la connexion (refusé → reparti sans), indicatif par défaut
  `pays` de la connexion (32). Le
  budget du mois du client atteint : refusé avant SMSAPI (402) ; partis avec son jeton, ils ne se comptent pas dans sa
  consommation (lot 3).
  Test : faux SMSAPI `tests/faux_smsapi.php`.
- **Plus rapide** (28/11/2026, Sam : « comment accélérer les réponses ? », puis « fais les trois ») :
  - effort automatique (`tr_effort_pour`, réglage `effort.auto`, 1 par défaut) : `low` pour un bonjour, `medium` pour
    une phrase courte sans travail, l'effort du travail (Élevé depuis le 29/11/2026, Extra au choix) dès qu'il y a
    chiffres, code, analyse, SMS… ;
  - voix ElevenLabs **Flash** (`eleven_flash_v2_5`) par défaut, mesurée deux fois plus rapide que Multilingual
    (0,3 s contre 0,6 s) ; « Qualité » dans la roue ;
  - dictée **ElevenLabs Scribe v2** (`api/ecoute.php`, `tr_el_transcrire`) : le téléphone enregistre, Scribe
    transcrit en français avec les mots communs (`TR_ECOUTE_COMMUNS` : Troop, Trooper, SMSAPI, ElevenLabs), ceux de la
    maison (réglage `ecoute.mots_maison`) et `ecoute.mots` de la roue. En panne, la page
    repasse sur la dictée du téléphone pour la session. Testé contre le vrai Scribe.
  - les mots de Scribe viennent aussi du cockpit (28/11/2026, Sam : « rajoute tous les termes : noms de magasins,
    produits, catégories, franchisés, consultants, fournisseurs ») : le réglage du client `ecoute.sources` (lot 2,
    tâche 7 : connexion `cockpit`, chemin, champ, priorité, famille, liste, paramètres ; sans lui, rien n'est relu),
    relues chaque jour en tâche de fond (`worker.php mots`, `tr_ecoute_mots_relire`) ou par « Relire le cockpit » dans
    la roue. Budget de Scribe : 5 000 jetons (mesuré : 1 000 mots refusés) → `TR_ECOUTE_BUDGET` caractères, par
    priorité communs et maison > roue > les sources dans l'ordre de leur priorité ; refus « keyword » → réessai avec
    moitié moins.
- **Design v2 du robot** (28/11/2026, second zip du design) : `public/trooper-robot.js` est la v2 (même API que la
  v1, plus la bouche paramétrique : 16 visèmes dont EU, AN, ON, IN, CH ; `buildTimeline`, `sampleMouth`, `MouthSpring`,
  `speakParams`, `headBob`). `voix.js` anime la bouche en continu à chaque image, sur le minutage d'ElevenLabs (mots
  de l'alignement ↔ timeline) ou sur la vitesse de la voix recalée à chaque début de mot ; l'ancien système par
  visèmes reste en repli si le moteur n'a pas la v2.
- **Une vraie PWA** (28/11/2026, Sam : « faire de Trooper une vraie PWA, avec le logo en icône ») : le manifeste
  (`api/manifest.php` depuis le lot 3, Task 6 : celui du thème du client, voir « Le thème du client » ; id, raccourcis
  Questions et Mémoire `?vue=`, icônes « any » et « maskable »), `sw.js` (la coquille : réseau d'abord, cache en
  secours ; l'API `/api/` jamais en cache, sauf la feuille et le manifeste du thème, réseau d'abord ; clic sur une
  notification → Troop), icônes `troop-*.png` de Trooper (la tête du robot du design sur un lilas neutre, `#DCE0FA`,
  depuis le lot 3), bouton « Installer Troop » dans la roue
  (consignes Safari sur iPhone), notifications par le service worker (Chrome Android refuse `new Notification`).
  Le serveur a un certificat Let's Encrypt d'adresse IP : le service worker s'enregistre. Vérifié dans Chromium :
  aucun obstacle à l'installation, page rouverte hors ligne.
- **Le crédit Anthropic dans la roue** (28/11/2026, Sam : « rajoute dans la roue le montant de crédit chez Anthropic
  Console ») : `src/credit.php`, `api/credit.php`. Anthropic n'expose PAS le solde prépayé par API (Admin API et API
  Usage and Cost Analytics vérifiées : coûts « avant crédits ») : le solde relevé dans la Console est celui de la
  PLATEFORME (client 0 : `anthropic.solde`, saisi sur le serveur par `php bin/plateforme.php ecrire anthropic.solde`,
  daté `anthropic.solde_le` à ce moment ; la roue ne le prend plus). Troop soustrait les dépenses depuis — toute
  l'organisation avec la clé admin de la plateforme (`anthropic.cle_admin`, sinon `ANTHROPIC_ADMIN_KEY`, `GET
  /v1/organizations/analytics/cost`, beta `analytics-usage-cost-2026-08-24`, 31 jours par requête, retard 4 à 24 h),
  sinon les dépenses de Troop chez CE client (jetons de `ai_tro_messages.conso` × `TR_PRIX_MODELES` ; à plusieurs
  clients, l'estimation est trop haute, L2-R15 ; le plafond de chaque client est son budget du mois, lot 3). Cache
  15 min, chez chaque client (`credit.cache`) ; le budget du mois (`mois`) n'est jamais en cache. Depuis le lot 3 (Tour 1
  de la Task 2), cet état complet ne sort vers aucun client : `api/credit.php` ne rend que `tr_credit_jour()`.
- **Écrit concis** (28/11/2026, Sam : « faire en sorte que l'output qu'il écrit soit concis ») : règle dictée « À l'écrit »
  (`TR_CARACTERE_AJOUTS`, réponse d'abord, 3 à 8 lignes, pas d'introduction ni de conclusion) et curseur Concision
  posé à 90 une fois (un ajout « force » ; chaque ajout a sa marque `caractere.ajout.<type>.<clé>`, un déplacement
  ultérieur dans la roue est gardé). La conversation en cours l'apprend par un message système.
- **Mode de secours des outils serveur** (28/11/2026, « source tool … not found for tool use block … ») : si l'API refuse
  de relire des blocs d'outils serveur de l'historique, la conversation passe en `conv.<id>.sans_serveur` (réglage) et
  ses anciennes réponses repartent sans ces blocs (`tr_messages_sans_serveur`) ; la question repart une fois.
  `worker.php diag <client>` (à la main : `docker exec -u www-data trooper-web php /srv/trooper/current/bin/worker.php diag 1`)
  détaille ces blocs (type, fin d'identifiant, nom, appelant, champs).
- **Le dialogue en scène** (28/11/2026, Sam choisit la maquette C2 : « ça doit rester rapide à l'utilisation ») : les
  bulles s'empilent à droite (`#pile`), celles de Troop pointent vers le robot fixé en bas à gauche ; l'échange qui se
  termine passe dans le fil (`archiver`, deux échanges gardés, sans leur détail), pâli. Pas d'appel ni d'animation en
  plus. Les maquettes : A messagerie, B robot en haut, C1/C2/C3 bande dessinée.
- **Le repos** (28/11/2026, Sam : « si pas de réponse, retirer les bulles, Troop revient au milieu de l'écran ») : classe
  `repos` sur `#vue-troop` à l'ouverture, après « Nouvelle » et une minute sans geste après la dernière réponse
  (`auRepos`, `repos`) : plus de bulles ni de fil, le robot en grand au centre, sa phrase dessous sans bulle. La
  question suivante remet la scène.
- **Plus d'accent street, plus cynique, il crie** (28/11/2026, Sam : « retirer l'effet street, mais fais-le plus
  cynique, de temps en temps il doit crier si tout ne va pas bien ») : ajouts `accent` standard et `franchise` 95
  (« force »), règles `cynique` et `crier` (`[[voix:crie]]` avec [[fache]]/[[alerte]] quand quelque chose ne va pas,
  pas à chaque réponse ; `hurle` pour le grave) ; le protocole dit « crie quand quelque chose ne va pas ».
- **Économe** (29/11/2026, Sam devant la Console — 24 $ ce mois, 15 $ et 5 millions de jetons d'entrée en un jour, solde
  négatif : « une utilisation pareille est beaucoup de trop ») :
  - Sonnet 5.5 par défaut (4 fois moins cher que Fable 5.2, qui reste au choix dans la roue : « toujours le plus
    puissant ») — **remplacé le 03/12/2026** (Sam : « passe sur Fable ») : Fable 5.2 est le modèle choisi, posé UNE fois
    (`tr_economie_poser`, marque `fable.pose`), un autre choix fait ensuite dans la roue est gardé. Le plafond du jour
    reste celui de la roue (3 € à l'origine ; 10 € sur le serveur le 03/12/2026) : il est atteint environ 4 fois plus vite qu'avec
    Sonnet ; effort du travail Élevé (`high`, Extra au choix) ; 3 sous-agents à la fois ; salutation de sapeur sur
    Haiku 5.5. Posé UNE fois sur l'installation existante (`tr_economie_poser`, marque `economie.posee`) ;
  - conversation neuve à 100 000 jetons de contexte (600 000 avant : chaque question renvoyait tout), après 2 h sans
    question, et quand le modèle change (la réflexion d'un modèle ne se relit pas avec un autre) ;
  - retours d'outils à 15 000 caractères (`TR_SORTIE_MAX`, 40 000 avant) ;
  - **plafond du jour en euros** (29/11/2026, Sam : « ça doit me coûter max 3 euros par jour » ; `budget.jour`, 3 € ;
    roue → Clé API ; 0 = sans limite ; un par client, lot 2), sur les dépenses estimées de Troop depuis minuit, au
    fuseau du client et chez lui seulement (`tr_cout_conso` : jetons et
    recherches web ; comptées 1 € = 1 $ par prudence, `TR_DOLLARS_PAR_EURO`) : à 70 % → effort rapide, pas de mission
    ni d'audit, pas de nouvelle salutation ; au plafond moins une marge (0,50 € pour 3 €) → plus AUCUN appel à Claude
    jusqu'à minuit, vérifié avant chaque appel (`tr_boucle` : tours longs et sous-agents compris). Sortie plafonnée à
    16 000 jetons par appel. Les voix et la dictée ElevenLabs (abonnement à part) n'y sont pas comptées (elles le
    sont dans le budget du mois du client, lot 3) ;
  - autonomie des sous-agents posée à 50 (ajout « force ») : il demande avant de lancer une mission ;
  - `worker.php diag` (à la main, voir plus haut) commence par les dépenses des 7 derniers jours par jour, modèle et
    genre de conversation (`tr_depenses_resume`).
- **Analyse complète et audit, seulement à la demande expresse du PDG** (29/11/2026, Sam : « mets un bouton analyse
  complète et audit, seulement sur demande expresse de ma part » ; il choisit : code ET entreprise, plafond à part) :
  bouton de la roue (`api/analyse.php`, confirmation) et bouton « Analyse complète et audit » de la page Dépôts
  (`depots.php` op `audit`). `tr_analyse_complete_lancer` : synchro des dépôts + 5 analystes du cockpit (`TR_ANALYSES` :
  ventes, exploitation et qualité, réseau, marketing, formation), puis un auditeur par dépôt, puis la synthèse ; une à la
  fois. Troop ne la lance JAMAIS : son outil `lancer_audit` la PROPOSE (action `audit` à confirmer à l'écran). Plafond
  à part, en euros (`budget.audit`, 15 €, pris au lancement, dans les paramètres de la mission) : ses conversations
  sont du type `expres`, hors du plafond du jour (`tr_depense_troop(…, true)`), comptées par `tr_expres_depense`,
  arrêt avant chaque appel à 90 % (`tr_expres_arret`), plus d'auditeurs lancés une fois le plafond atteint.
- **Il annonce la durée** (29/11/2026, Sam : « quand tu cherches, annonce-moi combien de temps et donne-moi quelque chose à
  faire, va boire un café (3 min), va faire un jogging (60 min)… 3 variantes, de 5 s (attends, je suis prêt) à va dormir
  (6 h) ») : règle dictée `duree` (barème de 9 durées × 3 variantes), recalée sur ses durées réelles que le contexte
  lui donne (`tr_durees_reelles` : médiane et plus long des 30 dernières réponses, médiane des 10 dernières missions).
- **Les posts Facebook** (29/11/2026, Sam : « tu dois pouvoir me créer des posts Facebook, me montrer ce que ça donne, et
  quand je te demande de les poster, tu me les postes » ; il choisit : la page de marque par défaut, un magasin quand il
  le nomme ; des photos existantes) : `src/facebook.php`, par le module Social du Marketing (dépôt marketing,
  `api/social/src/troop.php`), par la connexion `social` (jeton de Trooper en `X-Trooper-Jeton`, jamais montré ; sans
  connexion, pas d'outil Social). Jamais Meta en direct.
  `preparer_post_facebook` crée un BROUILLON dans le calendrier Social (rien ne part) et une action `facebook` en
  attente : l'écran montre le post comme la Page le montrera (`carteFacebook`). Il part par le bouton « Publier sur
  Facebook » (`questions.php`, op confirmer) ou par `publier_post_facebook`, que le serveur refuse si la dernière
  question du PDG ne le demande pas en toutes lettres (`tr_fb_demande_explicite` : poste-le, publie-le…). Test : faux
  module `tests/faux_social.php`.
- **Les visuels des posts, au design system SEULEMENT** (29/11/2026, Sam : « tu devrais pouvoir faire avec le design
  system comme dans Claude », puis « attention, n'utiliser que les typos et le reste du design system — voir le
  Marketing et la médiathèque ») : `src/visuel.php`. Le design system vient de SA source, `ds-catalogue.js` du module
  Social (dépôt marketing, `ds_url` de la connexion `social`, sinon son adresse sans `api/v1/social` ; lu une heure en
  cache `ds.cache`) : palette
  (DS_FONDS, DS_TRAITS), étiquettes, logos, illustrations (`ds-…`). Outil `design_system_visuels` ; Troop compose le
  visuel en SVG (`preparer_post_facebook`, paramètre `visuel`), le serveur le VÉRIFIE (`tr_visuel_verifier` : polices
  du client, réglage `visuel.polices` (`tr_ds_polices`), et les familles génériques, couleurs de la palette, images = logos et
  illustrations par leur id, photos de la médiathèque du Marketing et du catalogue R2 ; ni script, ni lien, ni DOCTYPE ;
  formats 1080×1350, 1080×1080, 1080×1920, 1200×630) et le rend en PNG ×2 (`rsvg-convert`, paquet `librsvg2-bin`
  de l'image, `docker/Dockerfile` ; aucune police de marque dans l'image ni dans le dépôt : le rendu a son `fonts.conf`
  par client, `tr_visuel_fontconfig` : `<donnees>/clients/<client>/rendu/fonts.conf`, qui voit
  `<donnees>/clients/<client>/polices`, puis les polices libres de la plateforme (`TR_POLICES_LIBRES`, DejaVu du paquet
  `fonts-dejavu-core`, installé par le Dockerfile et la CI ; `polices_libres` de la configuration pour un autre
  dossier ; les mêmes pour tous les clients), où mènent les familles génériques (`TR_POLICES_LIBRES_FAMILLES`) et, en dernier recours, toute famille sans
  police (DejaVu Sans, jamais une autre police du dossier : DejaVu Math TeX Gyre, Condensed…) ; jamais
  les autres polices du système ni celles d'un autre client. Sans polices libres, ou quand leurs fichiers ne portent
  pas chaque famille de `TR_POLICES_LIBRES_FAMILLES` et le dernier recours (`tr_polices_libres_absentes`, lues dans la
  table « name » de chaque fichier, `tr_police_familles` ; L2-R31 : les familles introuvables sont nommées), le rendu
  est refusé et l'essai le dit : un texte générique sortirait en carrés vides, sans erreur). Le PNG
  part au module Social en `data:` (écrit sous ses uploads/). L'essai, à la main : `worker.php visuel` (comme `diag`).
  **Le logo** (Sam : « le logo de la marque doit être l'officiel, et en fallback s'il n'y a pas le logo du
  franchisé ») : le visuel pose le logo officiel (`logo-clair` / `logo-fonce`, DS_LOGOS) ; sur la Page d'UN magasin qui a
  son logo dans le Marketing (catalogue → boutique, `GET /catalogue-charter/checks`, `logoUrl`, relu chaque jour,
  `tr_logo_franchise`), le serveur met le logo du franchisé dans la même case.
- **L'annonce d'un magasin, de bout en bout** (03/12/2026, Sam : « ça doit être le Trooper », devant la fermeture de Halle du
  30/11 faite à la main dans une autre session : affiche A4 en PDF, visuel Facebook 4:5, post programmé à 19 h sur la Page de
  Halle, en néerlandais) :
  - **la langue de la Page** : le module Social dit les `langues` de chaque Page (`GET /integration/pages`) ; une Page qui ne
    publie pas en français (néerlandais seul) refuse un post sans `texte_nl`, et Troop entend la langue dans la réponse ;
  - **programmer** : `preparer_post_facebook` prend `date` et `heure` (10 minutes à 90 jours) ; le brouillon attend comme
    avant, l'écran dit « Programmer le lundi 30/11 à 19:00 » ; à la confirmation (bouton, ou « programme-le » en toutes
    lettres : `tr_fb_demande_explicite`), `tr_fb_publier` appelle `POST /integration/posts/{id}/programmer` (dépôt marketing) :
    le post passe « Programmé » dans le calendrier du siège, la file le publie à l'heure dite. Les règles de l'espace
    franchisé (délai, quota, validation) ne sont pas en jeu : c'est le calendrier du siège, comme à l'écran ; aucune route
    sans jeton ;
  - **l'affiche A4** : outil `preparer_affiche` (fonction `facebook`, renommée « Posts Facebook et affiches ») — SVG au design
    system, viewBox `0 0 1240 1754` (`TR_DS_A4`), vérifié comme un visuel (`tr_visuel_verifier(…, $formats)`), rendu en PDF A4
    (210 × 297 mm, `rsvg-convert --format=pdf`) et en aperçu PNG, rangé dans `donnees/clients/<client>/affiches/`, action `affiche` (faite) ;
    l'écran montre l'aperçu et « Télécharger le PDF (A4) » (`api/affiche.php?id=&f=pdf|png`, au PDG ou à l'auteur de la
    question). Rien n'est imprimé ni envoyé ;
  - **les images** : celles des sites du client (réglage `visuel.sites` — façades, produits ;
    `landing_lire r=all` pour l'adresse et le téléphone) et la **Médiathèque de l'ERP** (Sam colle la doc « Mediateka » de
    TFBuddy) : `src/mediatheque.php`, outil `mediatheque_erp`, en LECTURE seulement — `GET /media-library` (liste, tags,
    filtres de l'ERP passés tels quels) et `GET /media-library/{id}/preview` (lien signé) ; jamais `/admin/media-library`
    (dépôt, archive, tags, studio). Depuis le lot 3 (connexion par code SMS : plus de jeton de l'ERP), l'outil est
    déclaré pour la connexion TF Buddy (`TR_OUTILS_CONNEXION`, lot 4, réservée jusqu'au protocole) : jamais proposé à
    Claude, « pas de connexion à TF Buddy pour ce compte » s'il est appelé quand même, et `<image href="erp-media:<id>"/>` refusée dans un visuel ou une affiche (« la Médiathèque
    de l'ERP n'est pas encore branchée »). Branchée, l'image sera récupérée par son lien signé, le jeton jamais montré à
    Claude. Tests : `e2e_trooper.php` (faux ERP jamais appelé, faux Social).
- **Des visuels aussi bons qu'à la main** (03/12/2026, Sam : « le résultat via Troop est moins bon que via le prompt », puis « Troop
  doit être meilleur » — son post du croissant : la photo du webshop sur son fond gris posée au milieu ; l'annonce de Halle faite à
  la main : cadre, hiérarchie, façade dessinée, ajustée en regardant chaque rendu). Ce qui manquait à Troop, rendu :
  - **il voit son rendu** : outil `essayer_visuel` (post ou affiche) — vérifié et rendu comme pour de vrai, rien n'est créé, l'IMAGE
    (JPEG réduit, 540×675 / 558×789) revient à Claude dans le résultat de l'outil ; il corrige (3 essais au plus) avant
    `preparer_post_facebook` / `preparer_affiche`. Hors du tour en cours, l'image devient « (rendu regardé plus tôt) »
    (`tr_messages_photos`) ;
  - **il part d'un modèle éprouvé** : les modèles du client (réglage `visuel.modeles`, fichiers `<nom>.svg` dans
    `<donnees>/clients/<client>/modeles`, outil `modele_visuel` ; sans eux, aucun) ; la méthode « directeur artistique »
    est dans `design_system_visuels` et la compétence du community manager ;
  - **#detourer** : une image dont l'adresse finit par `#detourer` perd son fond uni (couleur médiane des coins → transparent, en
    fondu ; `tr_visuel_detourer`, GD) : les photos du webshop (fond gris), les façades du site (`shops[].illus`), la Médiathèque ;
  - les photos des produits et des façades se trouvent dans `landing_lire r=all` (`catalog` → `products[].image`, prix, `hook_fr` /
    `hook_nl` ; `shops[]` : `illus`, adresse, téléphone) ;
  - l'essai à la main (`worker.php visuel`) rend aussi les trois modèles avec leurs vraies images.
  Le modèle reste celui des Réglages (Fable 5.2 depuis le 03/12/2026, plafond du jour).
- **Tout le module Social, en lecture** (29/11/2026, Sam : « Troop doit avoir accès à tout », quand le module Social est
  fermé sans connexion) : outil `social_lire`, GET sur toute l'API du module (`/state`, `/bilan`, `/meta/calendriers`,
  `/commentaires`, `/messages`, `/google`…) par la connexion `social` ; jamais `forcer` (calculs payants),
  ni `/integration/…` (ses écritures ont leurs outils), ni `/media/webshop`, `/google/connexion`.
- **Les rôles de Troop** (29/11/2026, Sam : « en fonction des questions, mets un des profils de Troop, de très content à pas
  content du tout », « quand la question est pour un des rôles, c'est le poste spécifique qui revient », « une matrice de
  quel profil fait quoi et rend quoi comme compte ») : la matrice `TR_ROLES` (`src/caractere.php` : assistant de
  direction, spécialiste marketing, contrôle qualité, recruteur, directeur financier, community manager ; pour chacun
  les questions qu'il prend, ce qu'il lit, ce dont il rend compte, son échelle H1 → H5) est dans le protocole ; Troop
  écrit `[[role:<id>]]` et `[[bilan:hN]]`, `tr_decouper` rend `role`, `bilan`, `portrait`. Le personnage du poste
  (pack M04 « Direction & bureau », second jeu du design, « je refais les visuels pour les utiliser comme Troop » :
  `public/metiers/`, 6 rôles × 5 humeurs, fond beige retiré à la copie, halo de l'humeur gardé) prend la place
  du robot, et son nom va dans la bulle ; une question générale garde le robot.
  Le poste est DEVINÉ dès la question (`tr_role_devine`, mots de `TR_ROLES_MOTS` : post → community manager, CA →
  directeur financier…), envoyé à la page (événement SSE `role`) avant la réponse de Claude, qui le confirme ou le
  change ; une erreur le laisse en « pas content du tout ». Les erreurs de l'API sont dites en français
  (`tr_erreur_lisible` : crédit épuisé, saturation, trop de demandes, clé refusée).
  « Présente tes postes » (`tr_presentation_demandee` : présente/liste/quels sont… postes, rôles, métiers, équipe ;
  « présente-toi ») : aucun poste seul ; la fiche de l'équipe (`tr_equipe` : les six, portrait content, ce qu'ils
  prennent, ce dont ils rendent compte) arrive tout de suite (événement SSE `equipe`, et `equipe` dans la réponse),
  la bulle prend toute la largeur ; Troop les nomme à l'oral. Les packs M01–M03 (métiers d'usine) ne sont
  pas pour Troop.
- **La danse** (29/11/2026, Sam : « si on dépasse les 100 %, un Trooper dansant ») : quand le réseau dépasse 100 % de
  l'objectif du jour (`tr_objectif_jour`), Troop danse à l'ouverture (`accueil.php` renvoie `danse`) et quand le PDG le
  salue (événement SSE `danse`). Les clips sont ceux du design (`danses/`, 10 danses × 6 moments, SVG animés) : le pack
  suit l'heure (D01 5–7 h, D02 7–11 h, D03 11–14 h, D04 14–18 h, D05 18–22 h, D06 22–5 h), la danse est tirée au
  hasard. Elle passe **5 s en plein écran** (Sam : « 5 s en plein écran en fond, puis revenir à Troop ») : le clip
  entier à la largeur de l'écran, son ciel prolongé au-dessus et son sol en dessous (`DANSE_FONDS`), puis il s'efface
  et Troop revient ; un toucher l'arrête. Dans le ciel, le chiffre (Sam : « rajouter 100 % objectif ») : « 112 % »,
  « de l'objectif du jour » dessous (blanc la nuit), dans la police du texte du thème ; sans chiffre, « 100 % objectif »
  (`danser(pct)` / `finDanse()` dans `app.js`, `window.Troop.danser(112)` pour l'essayer). Sans connexion au cockpit, pas d'objectif, pas de danse.
- **L'ouverture : qui a accès à quoi** (29/11/2026, Sam : « je l'ouvre à moi, accès complet, mais aussi aux franchisés
  (commandes, consulter les KPI…) et aux consultants comme moi, mais plus fin » ; il choisit : connexion par les
  identifiants de l'ERP, remplacée au lot 3 par le code SMS, budget réglé au back office, périmètre des consultants
  réglé par personne) :
  - `src/acces.php` : les FONCTIONS (`TR_FONCTIONS`, chacune ouvre des outils ; « sensibles » = affaires du siège), les
    PROFILS (PDG : tout, toujours ; consultant ; franchisé — `TR_PROFILS_DEFAUT`, réglage `acces.profils`), les PERSONNES
    (`ai_tro_personnes` : profil, magasins, fonctions en plus/en moins, budget, actif). `tr_moi()` : qui parle (la personne
    de la session ; sans session, le dirigeant du client, `tr_dirigeant()` : sa première personne active de profil pdg,
    une vraie personne, jamais un numéro 0, lot 2 tâche 5). `tr_outils_permis` filtre les outils envoyés à Claude, et `tr_outil_executer` refuse un
    outil hors droits même appelé. Budget : `budget.jour` reste celui du PDG (ses seules conversations) ; les autres ont
    celui de leur profil ou le leur (0 € = Troop ne leur répond pas, c'est le défaut) ET celui de tout le réseau
    (`budget.reseau`, 0 = fermé) — `tr_budget_refus`, vérifié avant chaque appel. Tous ces budgets sont ceux du client
    courant, sur ses seules dépenses (lot 2). Avant eux, pour tous (le dirigeant compris), le budget du mois du client
    (lot 3, `tr_budget_client_refus`).
  - La connexion : par code SMS (lot 3, voir « La connexion par code SMS » plus bas) ; la session est une personne
    chez un client (`src/session.php`). L'ERP n'y prend aucune part : ni identifiants, ni jeton, ni magasins lus là-bas.
    Les magasins d'un consultant ou d'un franchisé sont ceux du back office. Les PDG : téléphones du réglage
    `acces.pdg` (le dirigeant y est mis à la création du client). La connexion ne crée aucune personne : un numéro qui
    n'est pas au back office d'un client actif n'entre pas (plus de « mise en route » ni de « PDG xxxx »). Le dernier
    dirigeant actif ne perd pas son profil (`tr_personne_ecrire`).
  - Cloisonnement : conversations, questions, actions, missions, mémoire ont `personne_id`, posé à chaque écriture (la
    personne qui parle, ou le dirigeant ; les lignes à 0 d'avant le lot 2 passent au dirigeant de leur client au
    passage du schéma 11, `tr_schema_dirigeants` ; `tests/garde_client.php` vérifie chaque `tr_inserer`). Un consultant ou
    un franchisé : son propre prompt (`tr_systeme_personne` : « tu ne parles PAS au PDG », rien du siège), son contexte
    (ni missions, ni actions, ni budget du siège ; il ne « consomme » pas les nouvelles du PDG), ses questions seulement
    (`questions.php`), un état sans réglages ni bout de clé (`etat.php`), pas de chiffre du réseau ni de danse (accueil).
    Pages au siège seul (`TR_PDG_SEUL`) : mémoire, dépôts, réglages, caractère, crédit, dossier, analyse, back office.
    `erp_mes_magasins` (GET sur les routes de son réalm, `TR_ERP_ROUTES`, avec son jeton de l'ERP ; un magasin qui
    n'est pas dans ses magasins du back office refusé) attend la connexion TF Buddy (`TR_OUTILS_CONNEXION`,
    réservée jusqu'au protocole) : jamais proposé, « pas de connexion à TF Buddy pour ce compte » s'il est appelé ; les
    fonctions « KPI de ses magasins » et « Commandes » sont cachées d'ici là (`tr_fonctions`) ; `TR_ERP_ROUTES`, `tr_erp_base` (le réglage `erp.url`, posé par
    `php bin/connexion.php erp <url>|aucun` ; sans lui, `TrSansErp`) et `tr_erp_http` restent pour ce protocole.
  - Plus d'« ouverture » (lot 3) : `acces.ouvert`, la porte provisoire d'Apache (`REMOTE_USER`) et l'op `ouverture`
    du back office sont retirés. Sans session, la garde (`public/api/_amorce.php`) répond 401
    `{"erreur": "connexion exigée", "connexion": true}`, toujours, jamais le dirigeant (`tr_vraie_connexion` : une
    session, rien d'autre) ; `bin/sante.sh` prend ce 401 pour une réponse saine (avec le cookie d'une session qui
    n'existe pas : la base a répondu ; une base en panne répond 503). Le mot de passe du siège du cockpit est retiré (410).
  - Test : `php trooper/tests/acces.php` (faux SMSAPI : le code lu dans son journal ; faux Claude, faux cockpit et
    connexions semées pour que les outils du cockpit existent, vraies pages ; le faux ERP pour le seul protocole ;
    `bin/sante.sh` contre le site, puis contre un site à la base illisible).
- **La connexion par code SMS** (lot 3 du socle, Task 1, 04/12/2026 ; maquettes validées le 04/12/2026,
  `docs/maquettes/lot3/` ; captures `docs/captures/lot3/`) : `src/connexion_sms.php`, `public/api/connexion.php`.
  - Trois écrans, un geste chacun (`public/index.html`, `app.js`) : le téléphone, le code à 6 chiffres, le choix du
    compte quand le numéro est chez plusieurs clients. Sous la carte, les liens FR PL EN NL (Task 4, voir « Les quatre
    langues »).
  - Le CODE (`tr_sms_code_demander`, op `code`) : la réponse est TOUJOURS la même (« Si ce numéro a accès à Trooper, un
    code vient de partir. »), envoyée AVANT le SMS (`tr_json_puis`) : ni le texte ni la durée ne disent si le numéro
    existe. Il part seulement vers une personne active d'un client actif (`tr_comptes_du_tel`, lecture `*_brut` chez
    tous les clients, la seule hors du client courant), au nom de la PLATEFORME (réglages du client 0
    `sms.plateforme_cle`, secret, et `sms.plateforme_expediteur` ; `php bin/plateforme.php ecrire sms.plateforme_cle`) :
    le client n'est pas connu avant le code. 6 chiffres, 300 s, 5 essais, le dernier code seul vaut, en base son
    empreinte seulement (HMAC par la clé maîtresse ; `ai_tro_sms_codes`). Freins (`ai_tro_sms_freins`, clés en
    empreinte ; T1-7, L2-R28 : les freins d'une adresse ne bloquent qu'elle, adresse par adresse ; contre beaucoup
    d'adresses, seuls les plafonds du numéro tiennent) : 3 envois par numéro ET par adresse en 15 min, 20 demandes par
    adresse en une heure (chaque demande comptée, numéro connu ou non), et 10 SMS partis par numéro en une heure et 20
    en 24 heures (`tel_jour`, revue finale du lot 3, A2), toutes adresses (le coût ; les demandes freinées ne les usent
    pas). Chaque écriture d'un frein purge les lignes dont la fenêtre est finie (`tr_sms_freins_purger`, A8 : la table
    ne grossit pas d'une ligne par couple numéro/adresse). Le COOKIE D'APPAREIL
    (`troop_a`, T1-9, posé à chaque session ouverte et au bon code de la console, un an, httponly, Lax, secure en
    https : un sel et le HMAC du numéro par la clé maîtresse, jamais le numéro en clair, `tr_appareil_reconnu` par
    `hash_equals`) : une demande de code qui présente celui de CE numéro n'est pas comptée dans ces deux plafonds
    (quatre adresses qui les épuisent n'empêchent pas sa personne, ni l'exploitant, d'entrer) ; elle garde les freins de
    l'adresse ; il ne donne aucun accès sans le code. L'adresse est celle
    du relais du serveur (`tr_ip_client` : derrière une adresse privée ou locale, la dernière de `X-Forwarded-For`) ; une IPv6
    compte par son /64 (`tr_ip_frein`, pour tous les freins par adresse). Un numéro sans « + », sans 00 et sans 0 en
    tête (« 600 000 000 ») : 422 « Ajoutez l'indicatif du pays, par exemple +48. » (T1-8, `tr_tel_sans_indicatif` ;
    le back office aussi) ; la page envoie le numéro avec son « + ». Le but `console` (l'exploitant, Task 2) : un
    code part seulement vers un exploitant ACTIF (`ai_tro_exploitants`, P3) ; tout autre numéro, la même réponse et
    les mêmes freins.
  - La VÉRIFICATION (op `verifier`) : faux, échu, 5 essais passés, numéro sans compte ou 20 essais faux de cette
    adresse en une heure (frein `verifier`, même pour le bon code) : le même 401 « Code faux ou expiré. », et toute
    réponse met la même durée (`TR_SMS_VERIFIER_DUREE`, 0,4 s : jusqu'à un instant cible, qu'un code soit en cours ou
    non). Chaque essai se réserve d'un coup (`UPDATE … essais < 5`), et seule la demande dont le `DELETE` efface le
    code passe : en parallèle, ni la limite ni l'usage unique ne cèdent (de même pour le choix). Juste, le code est
    effacé ; un seul compte : la session s'ouvre ; plusieurs : leurs noms se montrent alors
    seulement (L2-R28), et un CHOIX à usage unique est gardé 5 min (cookie `troop_c`, empreinte en base) ; op `choisir`
    ouvre la session chez le client choisi (401 choix échu ou déjà pris, 403 un client hors de la liste).
  - La SESSION (`ai_tro_sessions` : `id`, `client_id`, `personne_id`, `empreinte`, `expire`, `cree`, `vu`, et depuis
    la Task 2 `support`, l'exploitant d'un accès support, 0 sinon ; schéma 12,
    `tr_schema_connexion_sms` : les colonnes de l'ERP retirées, les anciennes sessions closes, les réglages
    `connexion.echecs.*` du mot de passe de l'ERP effacés) : cookie `troop_s`
    (« numéro.secret », empreinte seule en base), 30 jours, `expire` un instant UTC entier (L2-R32). Elle vaut tant que
    sa personne est active chez son client ; jamais lue sous un autre client ; un client suspendu : 403 (la page de
    connexion fait comme sans session). Op `deconnexion` : close, cookie effacé.
  - Le RETOUR : la page revient où on allait (`?retour=`, que le lien « Se connecter » du back office pose à son
    adresse) ; `verifier` et `choisir` le rendent avec la session ouverte s'il est un chemin de ce site
    (`tr_chemin_retour` : « / » en tête, ni « // » ni « /\ », ASCII visible, 200 au plus ; sinon '' et l'appli s'ouvre,
    la page RECHARGÉE : `cxEntre`, revue finale du lot 3, B3, l'écran d'un compte d'avant ne reste pas sous le nouveau).
  - Test : `php tests/connexion_sms.php` (ports 18982 à 18984 ; trois clients, L2-R28 : aucun ne peut bloquer ni
    sonder la connexion d'un autre ; le plafond de 24 heures, la purge des freins).
- **La consommation et le budget du mois** (lot 3 du socle, Task 3, 04/12/2026 ; L2-R15, L2-R29) : `src/conso.php`,
  table de la plateforme `ai_tro_conso` (`client_id`, `genre`, `modele`, `unites`, `cout_eur`, `quand` en UTC ;
  schéma 13). Tous les clients appellent Claude, ElevenLabs et le SMS de connexion avec les clés de la plateforme : le
  budget du mois posé par l'exploitant est le plafond de ce que chacun y dépense.
  - Ce qui se compte, au client courant (`tr_conso_noter`, genres `claude`, `voix`, `ecoute`, `sms`) : chaque appel à
    Claude (`tr_claude_flux` : une ligne par appel, ses jetons, entrée, sortie et cache, au prix public du modèle,
    `tr_cout_conso`, 1 € = 1 $ ; un appel coupé en cours compte ce qu'il a coûté) ; chaque voix (`tr_el_dire` : ses
    caractères × `prix.voix_car`) ; chaque écoute Scribe (`tr_el_transcrire` : ses secondes × `prix.ecoute_sec`, la fin
    du dernier mot rendu, au moins la durée de l'enregistrement à 128 kbit/s, une seconde au moins) ; chaque SMS de
    connexion (`prix.sms`). Les SMS métier partent avec le jeton SMSAPI du client : pas sur la facture de la
    plateforme, ils ne se comptent pas.
  - Les PRIX : trois réglages de la plateforme, en euros, d'après les factures ElevenLabs et SMSAPI de la plateforme :
    `php bin/plateforme.php ecrire prix.voix_car` (puis `prix.ecoute_sec`, `prix.sms`), la valeur sur l'entrée
    standard (point ou virgule, 8 décimales comptent ; illisible ou négative : refusée). 0 tant qu'ils ne sont pas
    posés : ce genre ne coûte rien. La console de l'exploitant les pose aussi (Task 2, « Réglages de la plateforme »).
  - Le SMS de CONNEXION part toujours, budget atteint ou non (sinon le client ne peut plus entrer voir pourquoi), et se
    compte à chaque client actif où ce numéro est une personne active : chacun sa ligne (une unité), le prix divisé
    entre eux, la somme fait un SMS (le reste au premier). Un numéro sans personne active : pas de SMS, rien de compté.
    Il se montre dans la consommation (`conso` de la console et de la roue) mais ne pèse pas sur le plafond du budget
    (revue finale du lot 3, A2, Ruling final-2) : le genre `sms` est dans `TR_CONSO_HORS_BUDGET`, et `atteint` comme
    `tr_budget_client_refus` comparent `tr_conso_budget_unites` (la conso sans lui) au budget ; qui connaît un numéro
    n'épuise donc pas le budget d'un client. Le SMS de la console (l'exploitant, à aucun client) ne se compte nulle part.
  - Le BUDGET : `ai_tro_clients.budget_mois_eur`, posé par l'exploitant. `tr_budget_client_refus()` rend
    `TR_CLIENT_SUSPENDU` (« Votre compte Trooper est suspendu. Votre contact Trooper peut le réactiver. ») quand le
    statut du client, relu à chaque appel payant, n'est plus `actif` (revue finale du lot 3, A4 : une question en vol, une
    tâche ou un sous-agent s'arrêtent à leur prochain appel), sinon `TR_BUDGET_MOIS_ATTEINT` (« Le budget du mois de
    votre compte Trooper est atteint. Votre contact Trooper peut le relever. ») dès que la conso du mois hors SMS de
    connexion atteint le budget (l'égalité compte), '' sous le budget ou sans budget (0 : pas
    de plafond, un client d'avant « Nouveau client » ; la console le signale, « aucun » en ambre, en tête du tableau). Un budget illisible compte
    comme atteint (une ligne au journal, une fois). Vérifié : en tête de `tr_budget_refus` (pour tous, le dirigeant
    compris) ; dans `tr_boucle` avant chaque appel (arrêt `budget`, `budget_mois`) ; dans `tr_claude_flux` lui-même
    (402, tout autre appel : la formation d'un poste) ; avant le rapport d'un poste (`tr_rapport_lancer` : il attend,
    aucune mission créée) ; avant une voix et une écoute (402 : la page reprend la voix du navigateur, la
    reconnaissance du téléphone) ; avant un SMS métier. Les plafonds du jour (`budget.jour`, `budget.reseau`,
    `budget.audit`, ceux des personnes) restent, à l'intérieur.
  - Une MISSION dont le client atteint son budget : chaque sous-agent s'arrête avant son prochain appel à Claude (rien
    n'est compté au-delà du dernier appel commencé) ; la mission et ses enfants passent en `arrete`, et la mission le
    dit (son erreur, la parole de sa question, humeur `quota` ; `tr_mission_arreter($id, $pourquoi)`).
  - L'ARGENT sans flottants : en unités entières de 10⁻⁸ € (`TR_CONSO_UNITE`), `cout_eur` en texte (« 0.07000000 »),
    sommes et comparaison au budget en entiers ; `tr_conso_mois(int $client, ?string $mois = null)` rend des euros.
  - Le MOIS : le mois civil dans le fuseau du client (`tr_client_fuseau`), ses bornes en UTC (`tr_conso_bornes`) ;
    `$mois` au format `AAAA-MM`, sinon `InvalidArgumentException`.
  - HORS GARDE : `ai_tro_conso` ne se lit et ne s'écrit que dans `src/conso.php`, par `tr_q_brut`, chaque requête avec
    `client_id` ; la garde la refuse (`tr_q`, `tr_inserer`…) ; `tests/requetes_client.php` le vérifie ((a) et (e)).
  - La roue reçoit le budget du mois avec son plafond du jour (`tr_credit_jour()['mois']` : mois, budget, conso, atteint ;
    jamais en cache) ; son écran ne change pas sans l'accord du PDG.
  - Test : `php tests/budget.php` (ports 18973 à 18976).
- **La console de l'exploitant** (lot 3 du socle, Task 2, 04/12/2026 ; maquettes `docs/maquettes/lot3/console-1..9`,
  captures `docs/captures/lot3/console-*`) : `/console/` (`public/console/` : `index.html`, `console.js`,
  `console.css`), API `public/api/console.php`, code `src/exploitants.php`.
  - L'EXPLOITANT tient la plateforme. Il s'ajoute et se retire sur le serveur seulement, sous www-data comme
    `bin/plateforme.php` : `php bin/exploitant.php ajouter <telephone> "<nom>"` (avec l'indicatif ; un numéro retiré
    revient), `retirer <telephone>` (ses sessions de la console et ses accès support tombent tout de suite), `liste`.
    Table `ai_tro_exploitants` (nom, téléphone unique en E.164, actif).
  - L'ENTRÉE : le code SMS de l'appli, but `console` (seul un exploitant actif en reçoit un, la même réponse pour tout
    autre numéro), puis une session À PART : table `ai_tro_exploitant_sessions` (empreinte, `expire` un instant UTC),
    cookie `trooper_console` (« numéro.secret », httponly, 12 heures). Elle ne lit ni ne fixe aucun client
    (`TR_CONSOLE` : `_amorce.php` s'arrête avant la session d'un client) ; une session `troop_s` n'ouvre pas la console,
    la session de la console n'ouvre pas l'appli. Op `sortir` : close, cookie effacé.
  - Ce qu'elle fait, sans fixer de client (chaque requête nomme `client_id`, la garde stricte reste) : « Que veux-tu
    faire ? » ; « Nouveau client », un assistant en cinq écrans (le client : nom, identifiant court vérifié sur le champ,
    langue par défaut ; ses sociétés ; son dirigeant : nom, téléphone avec indicatif, courriel facultatif ; son budget du
    mois ; le résumé), puis op `client_creer` (`tr_client_nouveau` vérifie : 400 `{erreur, champ}`, rien d'écrit ;
    `tr_client_inserer` écrit en UNE transaction le client, ses sociétés, son dirigeant de profil pdg sous son nom,
    son numéro dans `acces.pdg`, son caractère de départ) ; le tableau des clients (`tr_console_clients`, T2-4 : sans budget
    d'abord, « aucun » en ambre, puis au-delà du budget, puis les actifs, puis les suspendus ; dans chaque groupe la plus
    forte part du budget consommée d'abord, puis le nom) ; la page d'un client (sa consommation du mois en
    deux tableaux, par genre et par modèle de Claude, `tr_conso_detail` ; le budget ; la suspension, qui arrête ses
    missions, `tr_missions_arreter_client`, AVANT de poser le statut (revue finale du lot 3, A4), la reprise ne relance
    rien ; l'accès support) ; les réglages de la
    plateforme (`tr_console_plateforme_reglages` : les secrets masqués ••••1234, jamais renvoyés ; l'écriture par
    `tr_plateforme_cle_saisir`, les mêmes vérifications que `bin/plateforme.php ecrire`).
  - L'ACCÈS SUPPORT (op `support_ouvrir`) : l'appli du client, ouverte dans le navigateur de l'exploitant, en LECTURE
    SEULE. Une session `troop_s` ordinaire au dirigeant actif du client, marquée `support` = l'exploitant, 2 heures
    (son `expire` en base) ; elle ne touche pas la dernière connexion du dirigeant ; elle tombe si l'exploitant est
    retiré. `_amorce.php` écrit la route de CHAQUE requête au journal `ai_tro_journal_support` (sans journal : 503),
    puis refuse toute méthode autre que GET et HEAD (403 « accès support en lecture seule »), sur toutes les pages, une
    page ouverte avant l'échéance comprise ; `tr_entree` refuse en plus tout POST de la page de connexion sauf
    `deconnexion`. Ni le back office en écriture ni la console. AUCUNE donnée n'est écrite, même par un GET (décision
    T2-1) : les réglages ne s'écrivent pas (`tr_reglage_ecrire_de` rend la main : caches, mesures, marques, la
    découverte des modèles se lisent sans être gardés), l'ordonnanceur ne passe pas (`tr_ordonnancer`), `etat.php` ne
    lance ni rapports ni synchronisation ; en dernier filet, `tr_q` refuse toute écriture gardée hors `ai_tro_sessions`
    (`tr_support_lecture` : `LogicException`, la page répond 500 et le journal dit « accès support : lecture seule » ;
    la tenue de la session, son `vu` et la déconnexion, reste permise). L'appli et le back office (revue finale du lot 3, B2 ; capture `back-office-support-*`) montrent le même bandeau « Accès support, lecture seule » (`moi.support`) ; l'appli dit le refus du serveur (403) par un toast. Le journal est HORS
    GARDE : il ne se lit et ne s'écrit que dans `src/exploitants.php`, par la famille `*_brut`, avec `client_id`.
  - La ROUE de l'appli ne montre plus aucune clé de la plateforme : ni champ, ni fin de clé, ni source (`etat.php`
    rend `cle.fin` et `cle.source` vides, `voix.php?op=etat` sa `source` vide), ni le solde Anthropic ; la clé manquante se dit « Il me manque la clé
    Anthropic. Votre contact Trooper peut la poser. ». Le profil `pdg` se lit « Dirigeant » à l'écran
    (`TR_PROFILS`, la clé `pdg` reste). Les personnes ont un courriel facultatif (`ai_tro_personnes.email`, schéma 14).
  - Test : `php tests/console.php` (ports 18987 à 18989 ; captures sur 18990).
- **Les quatre langues de l'écran** (lot 3 du socle, Task 4, 05/12/2026 ; maquettes `roue-langue-*`, captures
  `docs/captures/lot3/connexion-1-telephone-*`, `roue-langue-*`) : fr (la source), pl, en, nl (`TR_LANGUES`,
  `src/langues.php`, chacune nommée dans sa langue). Troop, lui, parle et écoute TOUJOURS en français : le réglage
  `langue` (fr-FR) est celui de sa voix et de sa dictée, pas celui de l'écran (T4-4).
  - Le TEXTE FRANÇAIS EST LA CLÉ : `tr_t('Code faux ou expiré.')` côté serveur, `t('Se connecter')` côté page
    (`public/i18n.js`, chargé avant `trooper-robot.js` ; la console le charge aussi, `../i18n.js`). Les valeurs par
    `%s`, `%d`, `%2$s` (`%%` pour un « % » quand il y a des valeurs). Une traduction absente ou mal formée : le
    français, jamais une clé vide. Un même mot qui se traduit de deux façons porte son contexte devant, séparé par
    `\x04` comme le msgctxt de gettext (`'personne\x04Nom'` : « Imię i nazwisko », quand `'Nom'` d'une société est
    « Nazwa » ; `TR_CONTEXTE`). Le texte s'écrit en toutes lettres dans l'appel (ou par une constante `const`) : un
    appel calculé n'est pas relevé.
  - Les DICTIONNAIRES : `lang/pl.php`, `lang/en.php`, `lang/nl.php` (`return ['Texte français' => 'traduction'];`).
    `php bin/textes.php` relève chaque `tr_t('…')` de `src/`, `public/`, `bin/` et chaque `t('…')` des `.js` de
    `public/`, écrit `public/lang/<langue>.json` (les seuls textes de l'écran, triés), et sort à 1 en nommant ce qui
    manque : texte sans traduction, `%s` / `%d` qui ne correspondent pas, tiret cadratin, entrée qui ne sert plus
    (les textes des `tests/` la gardent), appel non littéral. `--verifier` n'écrit rien et échoue aussi sur un `.json`
    pas à jour (T4-3 : les `.json` sont produits ET commités). Un texte ajouté à l'écran : sa traduction dans les trois
    dictionnaires, puis `php bin/textes.php`. Des traductions naturelles, au ton sobre (les clients polonais d'abord).
  - LA LANGUE (`tr_langue()`, lecture seule) : une personne connectée, la sienne (`ai_tro_personnes.langue`), sinon
    celle de son client (`ai_tro_clients.langue_defaut`), sinon fr. Sans personne (la page de connexion, la console de
    l'exploitant, qui n'a pas de langue en base) : le cookie `trooper_langue` (posé par les liens FR PL EN NL, un an,
    Lax), sinon Accept-Language parmi les quatre (par ordre de préférence q), sinon fr (T4-2). `tr_dans_langue($l, $f)`
    force une langue le temps d'un appel. À l'ENTRÉE (le bon code, le compte choisi : `tr_session_ouvrir` →
    `tr_langue_retenir_a_l_entree`), une personne SANS langue en base prend celle du cookie, son choix explicite par
    les liens (T4-6) ; une langue déjà en base reste ; Accept-Language n'est jamais enregistré (ce n'est pas un
    choix) ; l'accès support n'ouvre pas sa session par là et n'écrit rien. Ensuite, la session ne relit plus le
    cookie. L'accès support voit l'appli dans la langue du dirigeant. `etat.php`,
    `connexion.php` (GET, avec ou sans session) et `console.php` (l'exploitant) rendent `langue` ; la page attend son
    dictionnaire (`I18n.charger`) avant de dessiner.
  - Le SMS de connexion part dans la langue de l'écran qui l'a demandé (`tr_t` dans `tr_sms_code_demander`), comme les
    messages de la connexion et de la console (422, 401, 400 `{erreur, champ}`, 404).
  - CHOISIR : avant la connexion, les liens sous la carte (T1-1 ; l'écran se redessine, ce qui est saisi reste) ;
    connecté, la section « Langue » des Réglages (T4-1 : on les ouvre par le bouton au nom de la personne, en haut ;
    quatre noms dans leur langue, une case carrée, « Troop parle toujours français. », juste sous la personne) :
    `connexion.php` op `langue` écrit la langue de la personne connectée, elle seule (`tr_langue_personne_ecrire` ;
    hors des quatre : 400 ; sans session : 401 ; en accès support : 403, rien d'écrit). La console pose la langue par
    défaut d'un client (« Nouveau client »).
  - Ce qui est traduit (Task 5, 05/12/2026 ; captures `docs/captures/lot3/appli-*`, `back-office-*`) : tout l'écran,
    la connexion, l'appli (écrans, Réglages, graphiques), le back office (sections, postes, assistant, tiroirs) et la
    console ; les messages du serveur montrés à l'écran (`public/api/*.php`, la garde de `_amorce.php`, l'accès support,
    `tr_erreur_lisible`, les refus du budget, `tr_message_personne`, `tr_api`). Les libellés que le back office reçoit
    du serveur passent par des fonctions à côté de leurs constantes (`tr_profils_noms`, `tr_fonctions_libelles`,
    `tr_rapport_frequences_libelles`, `tr_ctrl_libelles`, `tr_jauge_libelles`, `tr_fiche_champs_ecran`) : les CLÉS des
    réponses ne changent jamais, seuls les textes ; en français, mot pour mot les constantes (test). Les constantes
    elles-mêmes, et tout ce que Troop et les postes lisent (`tr_fiche_champs`, `TR_PROFILS`, les outils, le protocole),
    restent en français. Restent en français aussi, voulu : les réponses de Troop et des postes, les noms des postes et
    des humeurs tels que le PDG les a posés, le contenu des fiches, la mémoire, les données (cockpit, appels), les
    outils `bin/*.php`. Les messages de saisie levés dans `src/` qui peuvent atteindre un écran (InvalidArgumentException
    de `tr_personne_ecrire`, des jauges, des contrôles, des postes et fiches, des rapports, de la personnalisation, des
    réglages du client…) passent par `tr_t` (tour 1 de la Task 5) : le back office les rend en 422 dans la langue de la
    personne (test) ; une fonction partagée avec un outil de Troop les lui rend aussi dans cette langue (il répond en
    français quand même). Restent en français, voulu : les refus que seuls Troop et ses outils voient (`outils.php`,
    `visuel.php`, `mediatheque.php`, `depots.php`, `tr_points_dits`, `tr_competences_*`, `tr_poste_question_ordre`),
    ceux des commandes `bin/` (`tr_client_argument`, `exploitants.php`, `connexions.php`) et les gardes du programmeur
    (`base.php` : une clé de la plateforme passée à `tr_reglage_ecrire` ; `langues.php`, `connexion_sms.php`). La voix
    de Troop est française : hors fr, un refus du système (budget ou plafond : l'humeur `quota` sans un mot du modèle ;
    la phrase de secours d'une mission finie ; « Réécouter » un tel refus) s'affiche traduit sans être dit
    (`I18n.dire(texte, systeme)`, décision T5-6) ; en fr, tout se dit comme avant. Un état s'affiche par son nom, jamais
    son code (`STATUTS_ACTION`, `STATUTS_ANALYSE`, la source et le genre d'un souvenir). Dates, nombres et
    euros par `Intl` (`I18n.locale()` : fr-BE, pl-PL, en-GB, nl-BE), ceux du serveur par `tr_euros` selon `tr_langue()`
    (« 1 234,50 » en fr et en pl, « 1.234,50 » en nl, « 1,234.50 » en en) ; un ou plusieurs par `I18n.pluriel(n, un, plus)`
    (`Intl.PluralRules` : « 0 client » en français, « 0 clients » en anglais et en néerlandais ; les deux textes déjà
    traduits) ; un pourcentage par `t('%d %%')` ou `t('%s %%')` (« 42 % », « 42% »), jamais un « % » écrit en dur.
  - Test : `php tests/langues.php` (ports 18966 et 18967 ; le mécanisme, la langue de chacun, le SMS en polonais, l'op
    `langue`, l'accès support, la console, les messages du serveur et les libellés du back office dans la langue de la
    personne, les refus des modules en 422, `bin/textes.php` sur une copie abîmée exprès, `i18n.js` sous node,
    `I18n.dire` compris).
- **Le thème du client** (lot 3 du socle, Task 6, 05/12/2026 ; maquette `docs/maquettes/lot3/bo-theme-*`, captures
  `docs/captures/lot3/theme-*`, `bo-theme-*`) : `src/theme.php`, `public/api/theme.php`, `public/api/manifest.php`,
  `public/api/fichier.php`. Chaque client a ses couleurs, ses polices, son logo, le nom et l'icône de son appli ; aucune
  police ni couleur d'un client n'est écrite dans le dépôt (celles du client 1 arrivent avec l'export du lot 5).
  - Le RÉGLAGE `theme` du client (JSON) : `couleurs` (`--accent`, `--color-text`, `--color-text-muted`, `--color-bg`,
    `--color-surface`, `--color-border`, `--ok`, `--alerte`, `--chart-1` à `--chart-5`, chacune `#RRGGBB`), `polices`
    (12 au plus : `famille`, `fichier`, `graisse` 100 à 900), `police_titres` et `police_texte` (une famille déposée,
    ou '' : celle du système), `logo` (PNG ou SVG), `nom_app` (1 à 40 signes, « Trooper » par défaut), `nom_court` (20
    au plus), `icone` (PNG), `fond_app`. Seul l'écart au défaut est gardé ; les fichiers sont dans
    `tr_donnees('theme')`, et ceux que le thème enregistré ne nomme plus y sont retirés.
  - `TR_THEME_DEFAUT` : le thème Trooper (les valeurs de `generique/trooper/trooper.css`, `:root` ; les polices du
    système, `TR_THEME_POLICES_SYSTEME` ; le nom « Trooper »). `tr_theme()` lit le réglage (absent, vide ou illisible :
    le défaut ; une valeur fausse en base retombe sur la sienne, `tr_theme_normaliser` indulgent) ; `tr_theme_courant()`
    : celui du client fixé, sinon le défaut. `tr_theme_css` : `:root{…}` (les couleurs, `--sur-accent`, l'encre ou le
    blanc, celui qui se lit le mieux sur la couleur principale, `--font-display`, `--font-ui`) et un `@font-face` par
    police, vers `../api/fichier.php?f=theme/<fichier>`. `tr_theme_manifeste` : le manifeste de l'appli (son nom, son
    icône ou celles de Trooper, `start_url` `../?source=pwa`, un dossier au-dessus de `api/`).
  - VÉRIFIÉ à l'enregistrement (`tr_theme_verifier`, 422 sinon, rien d'écrit) : la forme stricte (une clé inconnue,
    une couleur qui n'est pas `#RRGGBB`, une famille hors `[lettres chiffres espace . _ -]`, un nom de fichier hors
    `[A-Za-z0-9._-]` ou d'une autre extension : refusés), et chaque fichier nommé présent. Le DÉPÔT (op `deposer`,
    `tr_theme_deposer`) : une police `.otf`, `.ttf`, `.woff2` de 2 Mo au plus, à sa signature (sa famille et sa
    graisse lues dans sa table « name » et « OS/2 » ; un `.woff2`, d'après son nom) ; un PNG à sa signature (l'icône :
    carrée, 512 px au moins) ; un SVG REFUSÉ, pas nettoyé (`tr_theme_svg_sain`). C'est la lecture du DOM qui décide
    (tour 1 de la Task 6 : un préfixe, un échappement CSS, un `src` passaient les filtres sur le texte, qui restent
    devant, en plus) : `DOMDocument`, sans réseau ni entité ; refusé s'il ne se lit pas, si sa racine n'est pas `<svg>`
    de l'espace SVG, s'il a un DOCTYPE, une entité, une instruction de traitement (`<?xml-stylesheet …?>`), un élément
    hors de l'espace SVG (les métadonnées d'Inkscape ou d'Illustrator comprises : un « SVG simple » passe) ou de
    `TR_THEME_SVG_INTERDITS` (`script`, `foreignObject`, `iframe`, `embed`, `object`, `style`…, quel que soit son
    préfixe), un attribut dont le nom local commence par `on`, un `href` ou un `src` (tout espace) qui ne commence pas
    par « # », un `attributeName` « on… », `href` ou `src`, une valeur d'attribut avec « \ » (un échappement CSS),
    une `url()` qui ne mène pas à « #… », `image-set()`, `image()` ou `src()`. Nommé d'après le fichier, sans écraser.
  - Les PAGES : `api/theme.php` (GET : la feuille, `text/css`, `private, no-cache` ; `?json` : le thème, le défaut et
    le nom du client, pour le back office ; POST `enregistrer` / `deposer` : le dirigeant seul, `X-Trooper: 1` ; toute
    autre méthode : 405, `Allow: GET, HEAD, POST`, avec ou sans session),
    `api/manifest.php`, `api/fichier.php?f=theme/<nom>` ou `polices/<nom>` (les fichiers du client de la session, son
    type, `nosniff`, `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'`, ETag ; tout autre
    chemin, sans session ou chez un autre client : 404, sans rien créer). Ces trois pages tournent SANS session
    (`TR_THEME_SANS_SESSION`, `_amorce.php`) : sans session, ou d'un client suspendu, le thème Trooper (l'écran de
    connexion). L'accès support les lit et n'écrit rien (ses POST : 403).
  - L'ÉCRAN : `index.html` charge `api/theme.php` après `app.css` et `api/manifest.php` (avec le cookie,
    `crossorigin="use-credentials"`) ; à l'entrée, la page relit la feuille (`theme(true)` d'`app.js`) et prend le nom,
    le logo et l'icône du thème. `app.css` porte le thème Trooper dans son premier `:root` (T6-6) : en secours si
    `api/theme.php` ne répond pas, ou hors ligne sans cache ; la feuille du thème, chargée après, le remplace ; ses
    valeurs sont celles de la feuille par défaut (`tests/theme.php` les compare). Le back office (`admin/index.html`)
    charge la feuille après `admin.css` ; son en-tête (maquette `bo-theme`) : le logo, sinon une tuile à l'initiale, et
    le nom de l'appli ; à droite, le nom de la personne seul et « Se déconnecter » en lien souligné (sur un téléphone, le
    lien seul). Pas de manifeste au back office (T6-5). `app.css` et `admin.css` ne lisent que ces variables
    (et ce qu'elles en dérivent par `color-mix`) ; `graphique.js` lit `--chart-1` à `--chart-5` à chaque dessin. La
    console de l'exploitant garde son propre écran. Le titre de l'appli (en-tête, `<title>`, manifeste) est `nom_app` ;
    Troop garde son nom dans ses phrases.
  - Les FORMES (T6-1) : 8 px aux boutons, champs et onglets, 6 à 8 px aux bascules et aux cases, ni pilule ni disque,
    plus de halo derrière le robot. Rien dans `generique/trooper/trooper.css` (M1).
  - La SECTION « Thème » du back office (groupe Troop du rail ; `TH` d'`admin.js`) : huit couleurs nommées et les
    cinq des graphiques, les polices déposées dans un tableau puis celle des titres et celle du texte, le logo, le nom,
    le nom court, l'icône, le fond de l'appli ; un aperçu en direct, un seul « Enregistrer » (« Pas encore
    enregistré. » tant qu'il ne l'est pas), « Revenir au thème Trooper ».
  - Test : `php tests/theme.php` (port 18968 ; le brief, le défaut, la forme, le réglage abîmé, les pages, les dépôts et
    39 SVG piégés, le DOM seul les refusant tous, l'enregistrement, `fichier.php` et 23 chemins refusés, l'accès
    support, l'écran, le secours d'`app.css`, l'en-tête du back office).
- **« Que veux-tu faire ? » et l'assistant « Bienvenue »** (lot 3 du socle, Task 8, 05/12/2026 ; maquettes
  `docs/maquettes/lot3/bo-1` à `bo-5`, captures `docs/captures/lot3/bo-1-*` à `bo-5-*`) : `src/bienvenue.php`,
  `public/api/admin.php` (GET `?op=bienvenue` ; POST `bienvenue_avancer`, `poste_activer`), `BV` d'`admin.js`.
  - Le back office s'OUVRE sur « Que veux-tu faire ? » (section `accueil`, en tête du rail ; `#accueil`) : la carte
    « Terminer la mise en route » (n étapes sur 4, « Reprendre ») tant que la mise en route n'est pas finie, puis
    « Ajouter une personne » (la modale), « Choisir mes agents » (n actifs sur 12) ; puis les réglages (les sections
    d'aujourd'hui sous leur nom, et « Réglages de Troop »). Finie : la même page sans la carte, rien d'autre (relecture,
    T8-3 : aucun état d'écran hors des maquettes validées) ; `#bienvenue/<étape>` reste servi si on le tape. Ni bande
    des postes ni carte de reprise ailleurs. Une personne qui n'est pas du siège (403 du GET d'`admin.php`) : l'écran
    d'avant, l'alerte « Le back office est réservé au siège (profil Dirigeant). » seule ; un 403 sur un POST (l'accès
    support) se dit en toast, la page reste. Le lot 4 y ajoute « Adapter un agent » et « Brancher une connexion ».
  - Le RÉGLAGE `bienvenue` du client : `{"faites": ["connexions", "equipe", "agents"], "fini": bool}`, écrit par
    `tr_bienvenue_avancer` seul (une étape inconnue : 422 ; `fin` pose `fini`, qu'une étape rouverte ne défait pas) ;
    lu avec indulgence (`tr_bienvenue_lire` : une étape inconnue ou en double écartée, un réglage abîmé vaut « rien de
    fait »). `tr_bienvenue()` : `etapes`, `faites`, `fini`, `reste` (aucune connexion ; seul dans l'équipe ; aucun agent
    actif, par `tr_t` : dans la langue de la personne ; « Aucune connexion » quand rien n'est branché, le Marketing et
    Landing compris), `reste_etapes` (l'étape de chaque reste) et `connexions` (`tr_bienvenue_connexions` : `cockpit`,
    `social`, `marketing`, `landing`, `sms`, oui ou non, et `api`, le nombre des API saisies à la main actives (lot 4,
    Task 3, Ruling T3-e ; T8-5) ; jamais une clé). Le dirigeant seul (`admin.php` est `TR_PDG_SEUL`) ; l'accès support la lit, n'écrit rien.
  - L'ASSISTANT (`#bienvenue/<étape>` ; `#bienvenue` seul : la première étape non faite) : une page seule (ni rail ni
    bande ; en haut, « Plus tard », « Fermer » une fois fini), son nom, « Étape n sur 4 », une barre fine, un écran,
    Retour / Suivant (« Terminer » à la fin). « Suivant » enregistre l'étape (en accès support : l'écran avance, rien ne
    s'écrit). Les écrans : les connexions en lecture seule (Cockpit, Social, SMS, API de votre système : « non
    branché » / « aucune » ; le Marketing et « Site Landing » s'y ajoutent, chacun sous son nom, quand ils sont
    branchés, T8-5 ; « Votre contact Trooper les branche pour vous. » seulement quand rien ne l'est, T8-4 ; le lot 4 y
    met la saisie) ; l'équipe
    (les personnes actives, la personne connectée d'abord : nom, profil, magasins, courriel ; « + une personne » : une
    modale en deux écrans, la saisie puis le résumé, `op personne`, l'erreur du serveur dans la modale) ; les agents
    (un interrupteur par poste, `tr_poste_activer` : seul `actif` change dans le réglage `postes`) ; la fin (le résumé,
    « Voir » vers chaque étape, ce qui reste en ambre).
  - Les styles (préfixe `bv-`) sont dans `admin.css`, rien dans `generique/trooper/trooper.css` (M1).
  - Test : `php tests/bienvenue.php` (port 18979 ; le brief, la forme du réglage, la reprise après une reconnexion, le
    dirigeant seul, `tr_poste_activer`, ce qui reste, les connexions sous leur nom (le Marketing, Landing) et sans
    clé, la langue de la personne, l'accès support, l'écran).
- **Le back office** (29/11/2026, Sam : « un vrai back office complet et super paramétrable, avec les humeurs, les
  danses… ») : `/admin/` (`public/admin/`, API `api/admin.php`), au PDG seul et TOUJOURS avec une session (son code
  SMS). Il s'ouvre sur « Que veux-tu faire ? » (lot 3, Task 8, plus haut). Sections : Accès (téléphones des PDG, matrice fonctions × profils, budget par profil), Personnes (tiroir : profil, magasins, fonctions
  Profil/Oui/Non, budget, actif, courriel facultatif, note), Budget (PDG, audit, réseau, dépenses du jour), Postes (les six métiers : nom, ce
  qu'ils prennent, lisent, rendent compte, échelle, mots-clés en plus, actif — `src/personnalisation.php`, `tr_roles()`,
  réglage `postes`), Humeurs (les noms des cinq bilans, crier ou non, curseurs du caractère), Danses (actif, à
  l'ouverture, au salut, seuil, durée, texte, danses permises — `tr_danse_cfg`, réglage `danse`), Activité (questions
  des consultants et franchisés). Lien depuis la roue du PDG.
- **Les graphiques** (29/11/2026, Sam : « est-ce que Troop est capable de rendre des graphiques ? ») : outil `graphique`
  (barres, barres empilées, courbe, aire, camembert ; `tr_graphique_valider` : une valeur par étiquette, des nombres, 6
  séries et 60 étiquettes au plus, camembert à une série et 6 parts) ; rangé en action `graphique` (faite) avec la
  question, dessiné par `public/graphique.js` en SVG sous la réponse : au design system (voir plus bas), une seule
  échelle (0 inclus pour barres et aires, la courbe suit ses valeurs), bulle au survol, « Voir le tableau ».
- **La fiche des postes, leurs 5 humeurs, leur formation continue** (29/11/2026, Sam : « pour chaque poste, les specs de
  ce poste et comment, en formation continue, améliorer le prompt, sa vision et sa connaissance du sujet », puis « chaque
  poste a ses 5 humeurs ») : `src/formation_postes.php`, table `ai_tro_savoir`.
  - La FICHE (`TR_FICHE_CHAMPS`) : mission, responsabilités, KPI et seuils, sources, méthode, règles, vision, limites, ton,
    et ses 5 HUMEURS (`humeur_1` … `humeur_5` : ce qui le met dans chacune ; son bilan [[bilan:hN]] et son portrait
    suivent). Version 0 : la version neutre du socle (`TR_POSTES_V0`, lot 4, voir plus haut) ; chaque changement validé est une ligne de
    `ai_tro_savoir` (genre `fiche`), l'ancienne passe « remplacée » : historique, retour à une version, version d'origine.
  - HUIT POSTES depuis le 29/11/2026 (Sam : « rajouter 2 métiers : Spécialiste Vente et Planogramme et Assistant Technique
    (possibilité de mettre une photo) : est-ce que c'est poussé, est-ce bien cuit ? ») : `specialiste-vente` (MET-27) et
    `assistant-technique` (MET-28), avec rôle, mots-clés, fiche, 5 humeurs, rapport, points de contrôle, savoir-faire, blocs du
    cockpit et questions chiffrées VÉRIFIÉES sur le cockpit (panier et articles par ticket de la semaine, aux seuils du KPI du
    cockpit ; photos types des rayons ; invendus d'hier en % du CA ; recettes et allergènes de /produits/completude). Portraits :
    le générateur du design (`docs/maquettes/nouveaux-metiers/` : les deux scènes ajoutées à `trooper-metiers.js`, puis le
    format du pack livré : halo, sans décor). La PHOTO : bouton appareil de l'écran (à droite), réduite à 1 600 px en JPEG,
    envoyée avec la question (`parler.php` `photo`, par défaut « Est-ce bien poussé ? Est-ce bien cuit ? ») ;
    `tr_photo_ranger` la vérifie (JPEG, PNG, WebP, 6 Mo) et la range dans `donnees/clients/<client>/photos/` ; le message garde son chemin
    (`{type: image, tr_photo}`), `tr_messages_photos` la remet en base64 pour le tour de sa question seulement (un rappel
    ensuite) ; une photo sans autre indice va à l'assistant technique, avec sa consigne (`TR_PHOTO_CONSIGNE`) ;
    l'ASSISTANT TECHNIQUE, c'est surtout l'ANALYSE DE PHOTOS (29/11/2026, Sam) : outil `photos_taches` (fonction `reseau_kpi`)
    → `/pwa/tasks/photos?shop=&date=` : les photos des tâches d'un magasin un jour (filtres : mot de la checklist, à noter,
    sous conforme ; 8 au plus), rendues en IMAGES à Claude par leur adresse signée (20 min) ; `tr_messages_photos` les
    remplace par un rappel hors du tour en cours. Ses questions : photos conformes (note 4–5 parmi les notées) et photos
    en attente d'avis, sur `/controles/qualite` ; un compte (#) ne double plus un magasin nommé en court (reconnu par son
    numéro). Il propose les avis, le consultant les pose au cockpit ;
  - DOUZE POSTES (29/11/2026, Sam : « que manque-t-il comme postes pour un groupe de franchise de boulangerie ? » → « 1 - 2 -
    3 - 6 ») : `animateur-reseau` (MET-29, âgé, lunettes rondes, une canne : Sam), `acheteur` (MET-30), `responsable-production`
    (MET-31), `formateur` (MET-32), chacun complet (portrait, fiche, savoir-faire, rapport, contrôles, humeurs, blocs) et des
    questions lues sur le cockpit : /visites/synthese (CA 7 jours vs objectif, signaux d'alerte `motifs.#`), /helpdesk/a-traiter,
    /centrale/commandes (PENDING), /centrale/stock (alerte), /exploitation/invendus, /produits/completude, /formation/carte
    (manques). Portraits : `docs/maquettes/nouveaux-metiers/quatre.js`. Les mots : l'acheteur APRÈS le contrôle qualité
    (« réclamations aux fournisseurs » reste au contrôle qualité) ;
  - CE QU'IL SAIT FAIRE (champ `competences`, 29/11/2026, Sam : « un tableau avec ce qu'il doit savoir faire : créer des
    posts suivant le design system (= community manager), vérifier et adapter les posts, proposer des posts Facebook en
    fonction des campagnes commerciales… ») : une ligne par savoir-faire, « - ce qu'il sait faire → avec quoi (outils de
    Troop, routes, règles) → bien fait quand ». Version 0 : celle de `TR_POSTES_V0` ; lu par
    `tr_competences` (`tr_competences_lire` : un texte en lignes, sans base), écrit par `tr_competences_ecrire` (une version de la fiche, validée). Partagé (consultants et
    franchisés aussi), il part dans le prompt du poste — la fiche est coupée à 6 000 caractères (4 000 coupait ses leçons).
    Back office : onglet « Ce qu'il sait faire » de chaque poste (tableau éditable) et, sur « Tous les postes », un tableau
    de tous les postes. Troop : outil `poste_savoir_faire` (fonction `former_postes`) : lire, ajouter, modifier, retirer.
  - Les LEÇONS (genre `lecon`) : une idée chacune ; elles priment sur la fiche. « Partagée » : aussi pour les consultants
    et franchisés (sinon au siège).
  - La FORMATION CONTINUE, tout PROPOSÉ puis validé par le PDG (back office → Postes → « Fiche et formation ») : Troop
    propose une leçon quand le PDG le corrige (outil `proposer_lecon`, fonction `former_postes`, au siège) ; le PDG écrit
    lui-même (validé d'office) ; « Former maintenant » (`tr_poste_reviser`) : Claude relit fiche, leçons et 25 dernières
    réponses du poste (`ai_tro_questions.role`) et propose 3 champs et 5 leçons au plus (conversation `formation`, sur
    le budget du PDG, refusée à 70 % du plafond). Réglage `formation.auto_valider` : les leçons de Troop s'appliquent
    sans attendre.
  - Dans le PROMPT : une question pour un poste (deviné, `tr_role_devine`) emporte sa fiche et ses leçons dans le contexte
    (`tr_fiche_texte`, 4 000 caractères au plus) ; l'outil commun `fiche_poste` la donne sinon (`TR_OUTILS_COMMUNS`).
    Un consultant ou un franchisé n'en reçoit que `TR_FICHE_PARTAGEE` (ni vision, ni sources du siège) et les leçons
    partagées. Test : `php trooper/tests/postes_formation.php`.
- **Les rapports des postes** (29/11/2026, Sam : « un système de reporting : une fois par semaine le community manager,
  etc., l'assistant tous les jours, ou à la demande ») : `src/rapports.php`. Rythme par poste (`TR_RAPPORTS_DEFAUT` :
  l'assistant chaque jour 07:30 ; financier, community manager, marketing, qualité le lundi 07:40–08:10 ; recruteur le
  vendredi 16:00 ; réglage `rapports`, back office → Rapports : jamais, jour, semaine + jour, mois + jour, heure). Un
  rapport = une mission (genre `rapport`) : un sous-agent (rôle `rapport` : outils de lecture + `graphique`) suit la
  fiche du poste et rend rapport, résumé et bilan (`rendre_rapport`, champ `bilan`) ; il arrive dans Questions (genre
  `rapport`, `role`, `bilan` → portrait du poste à son humeur, `tr_question` : `portrait`, `role_nom`) avec ses
  graphiques. `tr_rapport_lancer` construit la consigne (fiche, humeurs lues au cockpit) AVANT toute écriture, puis
  écrit d'un bloc, en une transaction, la question, les missions et la marque `rapports.dernier.<poste>` : un processus
  tué entre les deux ne laisse aucune question « rapport » sans mission (relecture du lot 3, tâche 7, tour 1 ; test :
  `tests/cron.php`). L'horloge : `docker/cron` dans l'image (toutes les 5 min, www-data, `worker.php rapports` : sous verrou,
  un processus par client, voir « Chez chaque client » plus haut ; sortie dans
  `donnees/plateforme/journaux/rapports.log`, le détail de l'échec d'un client dans `donnees/clients/<client>/journaux/`) et l'ouverture de Troop par le PDG ; un créneau en retard de plus de 6 h est sauté,
  au-delà de 70 % du budget du jour il attend ; à la demande : bouton « Faire le rapport maintenant » ou outil
  `lancer_rapport` (« fais le rapport du community manager »). Marque `rapports.dernier.<poste>`. Test :
  `php trooper/tests/rapports.php` (faux cockpit : chaque rapport reçoit son aperçu par la connexion ; l'attente suit
  l'horloge, 300 s au plus, et s'arrête dès que plus aucune mission ne tourne). Deux courses trouvées sous charge
  (04/12/2026, R20) et corrigées : `tr_reglage_ecrire` (deux processus qui créent la même clé : l'INSERT perdu devient
  un UPDATE, les premiers sous-agents posaient l'économie ensemble) et `tr_parent_avancer` (un parent sans enfant depuis
  moins d'une minute n'est pas fini : un autre ordonnanceur le finissait vide entre `tr_mission_parent` et
  `tr_mission_enfant`).
  **Le rapport de chaque poste** (Sam : « faire les rapports pour chaque poste ») : un champ de sa fiche, `rapport`
  (version 0 dans `TR_POSTES_V0` depuis le lot 4, sections en puces ; avant, `TR_FICHE_RAPPORTS` : ses sections dans l'ordre, la route où il lit chaque chiffre, son graphique — assistant : à
  confirmer, missions, noté hier, objectif d'hier, la priorité ; financier : CA réseau S-1 et N-1, clients et panier,
  3 hauts et 3 bas, marge, décisions ; community manager : publié, en souffrance, avis Google, abonnés, idées ;
  marketing : campagnes et ROI, fidélité, newsletter, fonds ; qualité : conformité, magasins sous 85 / 70 %,
  réclamations, contrôle IA, actions, risque sanitaire d'abord ; recruteur : heures / CA, trous de planning,
  formations, absences). Le sous-agent le suit EXACTEMENT ; il ne part que dans un rapport (`tr_fiche_texte(…, true,
  true)`), pas dans chaque question ; il est au siège. Modifiable dans Rapports (« Son rapport ») ou dans la fiche, et
  amélioré par la formation. « Faire tous les rapports maintenant » (`tr_rapports_tous`, op `rapports_tous`) et
  `lancer_rapport` poste « tous ».
  **Ses points de contrôle** (Sam : « structurer aussi : est-ce que leurs tâches et contrôles sont faits, est-ce qu'il y
  a des posts… ») : champ `controles` de la fiche (version 0 dans `TR_POSTES_V0` ; avant le lot 4, `TR_FICHE_CONTROLES`, 5 questions oui / non par poste avec leur
  source : tâches faites et contrôlées, ventes remontées, posts de chaque magasin, réponses aux commentaires et avis,
  autocontrôles, températures, plannings…). Le rapport commence par « ## Les contrôles » : un tableau | Point | Réponse
  | Magasins en défaut |, ✅ / ❌ / ❓. **Tout en tableaux** (Sam : « des tableaux pour toutes ces données, c'est plus
  compréhensible ») : chaque chiffre dans un tableau (une ligne par magasin, S-1 / N-1 / Écart, ligne Réseau) ; la page
  (`md()` d'`app.js`) rend la première ligne en en-tête, les chiffres à droite, ✅ / ❌ / ❓ en couleur, défilement de côté.
  **Les rapports du Cockpit CEO repris** (Sam : « récupérer les rapports de consultant_BO CEO, et les adapter pour
  Troop ») : `src/rapports_cockpit.php`. Chaque poste a ses blocs du reporting du cockpit (`TR_RAPPORT_BLOCS`, réglage
  `rapports.blocs`, back office → Rapports) ; le worker du rapport demande au cockpit un APERÇU (`POST
  /rapports/apercu`, sans `envoyer` ni destinataires : jamais d'e-mail ; la seule écriture permise au cockpit hors
  Formation, `tr_cockpit_rapport_apercu`), lit son HTML (`GET /rapports/run/<id>`), le remet en markdown
  (`tr_html_vers_md`, tableaux gardés) et le donne au sous-agent comme base (« ses chiffres sont sûrs »). L'outil
  `rapport_cockpit` (fonction `reseau_kpi`) le fait à la demande. Test : `e2e_connexions.php` (faux cockpit : l'aperçu
  en POST, sans envoi ni destinataires, avec le jeton, relu en markdown).
- **Les contrôles automatiques** (29/11/2026, Sam : « certaines questions ont une API spécifique, avec un si oui et un
  si non ; la réponse peut être une notification ou un SMS », puis « est-ce que les tâches ont été faites ? GET… est-ce
  qu'elles ont été notées ? GET… ») : `src/controles_auto.php`, table `ai_tro_controles`. Une question oui / non d'un
  poste, sa route GET (cockpit ou Social ; `{shop}` = magasin par magasin ; `{hier}`, `{aujourdhui}`, `{mois}`,
  `{mois_hier}`), ou une LISTE qui rend tous les magasins (liste, filtre `champ=valeur`, groupe = le champ du magasin),
  le chiffre lu (`a.b`, `dernier`, `#` combien, `#etat=a_noter` combien de lignes), la règle (= ≠ > ≥ < ≤ vide non_vide
  contient), et SI OUI / SI NON : rien, notification (une alerte `genre = 'alerte'` dans Questions, au PDG ou au
  franchisé du magasin ; la page la notifie), SMS (PDG, franchisé du magasin, ou un numéro ; sans confirmation à l'écran :
  le PDG les a réglés à l'avance ; avec le compte SMS du client seulement, lot 4, Task 2). Une même alerte une fois par jour et par magasin (`ctrl.fait.…`). Sans Claude, sans
  coût. Vérifiés à leur heure (horloge des rapports, `tr_controles_echus`) et avec le rapport du poste (tableau donné
  au sous-agent, `tr_controles_tableau`). Contrôles de départ (`TR_CONTROLES_GRAINE`, une fois, contrôle qualité,
  notification au PDG) : tâches obligatoires d'hier faites (`/taches/classement?date={hier}`, `obligatoiresManquees`
  = 0), photos d'hier notées et rendues (`/controles/qualite?m={mois_hier}`, `#etat=a_noter` / `#etat=non_rendue` = 0).
  Back office → Rapports (liste, Tester, Modifier, Ajouter) ; Troop : `creer_controle` (créé INACTIF, testé, au siège).
  Test : `php trooper/tests/controles_auto.php`.
- **Le back office au bureau** (Sam : « optimisé pour un ordinateur : toute la largeur, et un rail ») : un rail fixe à
  gauche (Qui, Les postes, Troop, Suivi), le contenu sur toute la largeur, grilles larges ; sur un téléphone, une bande.
- **Une page par poste, des onglets pour chaque partie du poste** (29/11/2026, Sam : « pour les postes, une page par
  fonction et les onglets pour chaque fonction du poste ») : chaque poste a son entrée (portrait, nom, pastille des
  propositions à valider) — depuis le 29/11/2026 (Sam : « mettre les postes en horizontal et dynamique ») dans une BANDE
  horizontale fixée sous l'en-tête (`#bande-postes`, `rendre()` d'`admin.js`), plus dans le rail : « Tous les postes », puis
  chaque poste en tuile HORIZONTALE (Sam : « avatar, poste à la ligne, pastille », puis « horizontal ; ok avec la couleur de la
  pastille en shadow », « à mesurer doit être centré par rapport à l'avatar ») : à gauche le portrait à son humeur mesurée et,
  centrée sous lui, la pastille (`.doux.hN` : le score ou « à mesurer », fond blanc, texte et OMBRE de la couleur de l'humeur ;
  l'humeur Hn dans l'infobulle) ; à droite le nom (3 lignes au plus, coupure des mots longs) ; le poste ouvert surligné ; les tuiles se
  partagent la largeur (12 postes sur une ligne au bureau), la bande défile sur un petit écran ; sa page (`#poste:<id>/<onglet>`, `pagePoste` d'`admin/admin.js`) a les onglets
  Résumé (chiffres, son rôle, ses 5 humeurs, derniers rapports), Fiche, Ses 5 humeurs, Formation (à valider, Former
  maintenant, leçons), Rapport, Contrôles, Historique. « Tous les postes » et « Tous les rapports » restent les vues
  d'ensemble ; le tiroir « Fiche et formation » n'existe plus. Les morceaux communs : `M` d'`admin.js`.
- **Tout en tableaux au back office** (Sam : « points de contrôle et rapport doivent être en tableaux », puis « les rapports
  du cockpit dans un tableau, les KPI qu'il prend et les demandes à l'API qu'il génère, pour tous les postes ») :
  - les points de contrôle (# | le point | où le vérifier) et le modèle du rapport (en-tête, # | section | ce qu'il y
    met et où il le lit, graphique) sont des tableaux qu'on modifie ligne par ligne (+ / ✕) ; ils sont relus et
    réécrits dans le MÊME texte de la fiche (`T` d'`admin.js` : « - question → source », « 1. Section : contenu ») —
    rien ne change pour le serveur ni pour le sous-agent ; l'aller-retour des six fiches d'origine est exact ;
  - le rapport du cockpit d'un poste : un tableau des 22 blocs (pris, levier, les KPI qu'il prend, seuil, source lue
    par le cockpit — `TR_BLOCS_KPI`, `src/rapports_cockpit.php`) ; pour tous les postes, la matrice blocs × postes de
    « Tous les rapports » (cocher, Enregistrer) ;
  - les appels à l'API que génère le rapport d'un poste (`tr_rapport_appels`, dans `tr_rapports_bo` → `appels`) :
    l'aperçu `POST /api/cockpit/rapports/apercu` (son corps : blocs, période, A-1 ; jamais d'e-mail), `GET
    /rapports/run/{id}`, les routes de ses contrôles automatiques, celles que citent ses points de contrôle et son modèle
    (cockpit, ou `/social` pour le community manager) ; un tableau par poste et celui de tous les postes ;
  - les contrôles automatiques et les derniers rapports sont aussi en tableaux.
- **Les 5 humeurs par seuils** (29/11/2026, Sam : « seuil haut, bas, et on divise par 5, pour avoir les 5 shades of humor
  of the agent ») : `src/jauges.php`. Chaque poste peut avoir sa JAUGE (réglage `humeurs.jauges`) : un indicateur — l'objectif
  du jour du réseau (`tr_objectif_jour`), ou un chiffre lu en GET sur le cockpit ou le module Social, comme un contrôle
  automatique (route, liste + groupe + filtre, champ ou `#etat=…`, réseau = somme ou moyenne des magasins ; pas de
  `{shop}`, routes fermées refusées) —, un sens (plus haut = mieux, ou plus bas = mieux), un seuil bas et un seuil haut.
  L'écart se divise en 5 tranches égales (`tr_jauge_humeur`, `tr_jauge_tranches`) : H1 au bon bout, H5 au mauvais,
  au-delà des seuils H1 ou H5 ; la borne commune va à la meilleure tranche (« ≥ 100 », « 95 – 100 »… « < 85 » ; plus
  bas = mieux : « ≤ 4 »… « > 16 »). Mesure gardée 10 min (`humeurs.mesure.<poste>`), sans Claude. Quand elle mesure,
  c'est ELLE qui donne le bilan : dans le prompt du poste (`tr_jauge_texte` : seuils, tranches, « C'EST ton bilan »),
  à la fin d'un rapport (`tr_rapport_finir`) et d'une réponse de poste au PDG (`tr_question`, portrait compris) ; sans
  jauge ou sans mesure, il juge sur sa fiche, comme avant. D'origine (`TR_JAUGES_DEFAUT`) : l'assistant (objectif du
  jour, 80 → 105 %), le financier (85 → 110 %), le contrôle qualité (photos d'hier à noter, plus bas = mieux, 0 → 20) ;
  les autres à régler. Back office : page du poste → Ses 5 humeurs (la jauge, Mesurer maintenant, la tranche sous
  chaque portrait, recalculée en direct, celle de maintenant encadrée), Résumé (l'humeur du moment), Troop → Humeurs
  (les seuils de tous les postes, Mesurer tous les postes). Test : `php trooper/tests/jauges.php` (l'échelle : 87 % →
  H4) ; les 87 % lus par la connexion du cockpit : l'accueil d'`e2e_connexions.php`.
  En tableaux (Sam : « faire des tableaux, c'est plus compréhensible ») : la jauge (indicateur | lu où | sens | seuil bas |
  seuil haut | unité | une tranche, puis la route) et les 5 humeurs (portrait | humeur | sa tranche | ce qui le met dans
  cette humeur | Enregistrer), celle de maintenant marquée.
- **Le tableau des indicateurs de chaque poste** (29/11/2026, Sam : « chaque poste a aussi un tableau, avec chaque fois les
  demandes (API) pour le poste, le type de réponse qu'on veut, seuil haut et bas », « fais un tableau intelligible », « le
  contrôle qualité doit checker les contrôles qualité des magasins et les réclamations aux fournisseurs ») : la jauge unique
  devient une LISTE d'indicateurs par poste (`humeurs.jauges`, poste → liste ; l'ancien format se relit). Chacun : une
  demande GET (objectif du jour, cockpit ou Social ; liste de magasins, champ du magasin, filtre, chiffre), la réponse
  attendue (`TR_JAUGE_TYPES`), le sens, le seuil bas et haut. Une LISTE : les seuils jugent CHAQUE magasin (un compte `#…` :
  un magasin ouvert absent compte zéro). L'humeur d'une ligne = celle de ses magasins, celle du poste = celle de ses lignes,
  combinées par la moyenne arrondie ou la pire (`humeurs.combinaison` ; le contrôle qualité : la pire). D'origine, le
  contrôle qualité a 4 lignes : photos d'hier à noter, jamais rendues (`/controles/qualite`), réclamations aux fournisseurs
  ouvertes et ouvertes depuis plus de 7 jours (`/fournisseurs/reclamations?mois=3`, filtre `ouverte=1&age>7`). Les filtres
  de liste (contrôles automatiques compris) acceptent `= != > >= < <=` (`tr_ctrl_filtres`, `TR_CTRL_FILTRE_RE`) et
  `true`/`false` pour les booléens. Le prompt du poste reçoit les deux tableaux (demandes et seuils ; magasin par magasin).
  Back office, page du poste → **Indicateurs** (le tableau : demande, réponse attendue, seuils, H1 → H5, maintenant,
  humeur ; puis Magasin par magasin, le pire en haut) ; Ses 5 humeurs : une colonne de tranches par indicateur ;
  Troop → Humeurs : les indicateurs de tous les postes.
- **L'assistant d'un indicateur** (Sam : « via un wizard, je dois pouvoir ajouter un rapport : sélectionner dans la
  bibliothèque d'API, + − une seconde API, mettre les variables, faire un test, la donnée basse et haute, si H1 est en haut
  ou en bas ») : `W` d'`admin.js`, 5 étapes — 1. la demande (`TR_JAUGE_BIBLIOTHEQUE`, ou une autre route) ; 2. les
  variables ({hier}, {aujourdhui}, {mois}, {mois_hier}) et le TEST (op `jauge_essai`, `tr_jauge_essai` : rien n'est
  enregistré ; la forme de la réponse, `tr_jauge_structure` : ses listes et leurs champs, ses nombres — on clique
  « magasin », « chiffre », « #= ») ; 3. la seconde API (`TR_JAUGE_OPS` : A + B, A − B, A × B, A ÷ B, A ÷ B en % ;
  magasin par magasin quand les deux sont des listes, le réseau = A du réseau op B du réseau, une division par zéro
  écarte le magasin) ; 4. la donnée basse et haute, H1 en haut ou en bas, l'unité, la réponse attendue (les 5 tranches en
  direct, où tombe le réseau, combien de magasins par tranche) ; 5. le nom, Enregistrer et mesurer. L'indicateur voyage
  dans `jauge` (op `jauge`) : son champ `op` n'est pas l'opération du back office. Test : `php trooper/tests/jauges.php`.
- **Les questions de chaque poste : contrôles et rapport dans un seul tableau, pondérés** (29/11/2026, Sam : « l'humeur de
  chaque poste dépend du % de l'objectif : normal est H3 ; chaque demande est pondérée pour avoir en dessous un chiffre qui
  détermine l'humeur du poste ; chaque rapport doit être créé avec une bibliothèque d'API disponible », « contrôles et
  rapport sont à fusionner dans un tableau, avec un très bien construit wizard pour créer les questions et pondérer les
  réponses », « H1 de 90 à 95 : dans un tableau, c'est 2 variables, avec le ton qui va avec », « les tableaux seront mis à
  jour avec les ordres que je donne à chaque Trooper », « le Trooper doit toujours me demander, à chaque nouveau contrôle,
  quel est le point haut et bas ») — `src/jauges.php` :
  - trois SORTES de questions, un tableau (back office, page du poste → **Questions et contrôles**) : UN CHIFFRE (réglage
    `humeurs.jauges`), OUI / NON magasin par magasin (les contrôles automatiques, `ai_tro_controles`, avec leurs alertes ;
    poids et points dans `humeurs.ctrl`), DANS SON RAPPORT (les points de contrôle de sa fiche, sans poids) ;
  - chaque question chiffrée ou oui / non a un POINT HAUT (H1) et un POINT BAS (H5) ; sa réponse devient un % de l'objectif
    en ligne droite (`tr_jauge_pct` : le milieu des points = le normal = 100 %, le point haut = 115 %, le point bas = 85 % ;
    0 à 150 %) ; le sens se lit dans les points (point haut 0, point bas 4 : moins, c'est mieux). Un oui / non : la part des
    magasins qui répondent oui (points 100 % / 80 % par défaut). Les anciens formats (jauge seule, seuils et sens, objectif)
    se relisent (`tr_jauge_normale`) ;
  - le SCORE du poste = Σ (poids × %) ÷ Σ poids ; magasin par magasin aussi. Le POIDS est une PART du score, en % (29/11/2026,
    Sam : « mettre plutôt en % de la somme totale ») : `tr_poids_part($role, $cle, $part)` fixe la part d'une question
    (0 à 100) et les autres questions pondérées se partagent le reste dans leurs proportions (somme 100) ; admin op `part`
    (et `part` avec `jauge` / `controle`), outil `poste_question` paramètre `part`. Les poids d'avant (1, 2, 3…) se lisent
    toujours en proportion, jusqu'au premier réglage d'une part ; il tombe dans l'ÉCHELLE du poste
    (`humeurs.echelle`, `tr_echelle` : H1 → H5, de … à … % et le TON qui va avec ; d'origine H1 ≥ 115, H3 95–105, H5 < 85 ;
    onglet **Ses 5 humeurs**) : humeur, portrait et ton du poste (prompt `tr_jauge_texte` : « TON TON : … », rapports,
    réponses). Une échelle où 100 % n'est pas en H3 est signalée, pas refusée ;
  - le FOOD COST du mois (directeur financier) lit `/leviers/magasins` (`mois.food.v`, le chiffre des leviers du cockpit),
    points 36 / 44 (normal = 40 %, la cible du réseau). Il lisait `/analyse/pnl/mois` (`cumul.matierePct`) : le P&L
    quotidien du panel y rend un coût matière à 0, donc 0 % partout (29/11/2026, Sam : « ne fonctionne pas »). La question
    déjà rangée est réparée à la lecture (`TR_JAUGES_REPAREES`, `tr_jauge_reparee` : demande remplacée, poids gardé, points
    gardés s'ils ont été changés). Une liste sans aucun magasin lisible est une ERREUR, plus un zéro ;
    la MAIN-D'ŒUVRE du mois (Spécialiste R.H.) aussi : `/leviers/magasins` (`mois.labour.v`), points 14 / 20 (normal =
    17 %, `PERSONNEL_CIBLE` ; 20 % = seuil critique du cockpit), réparée de même ;
  - la BIBLIOTHÈQUE d'API (`tr_api_bibliotheque`) : les lectures du cockpit que son routeur sert à Trooper
    (`GET /trooper/routes` par la connexion `cockpit`, ~350 routes, gardées une heure dans `cockpit.routes`, sans les
    routes fermées ; sans connexion : vide) + `TR_SOCIAL_BIBLIOTHEQUE` ; une
    question (chiffre comme oui / non, `tr_controle_ecrire` compris) hors bibliothèque est refusée ;
  - l'ASSISTANT (`W` d'`admin.js`) suit la sorte : la question et sa sorte ; la demande (recherche dans la bibliothèque,
    les recommandées d'abord) ; variables et test (rien n'est enregistré ; on clique dans la réponse) ; seconde API (chiffre) ou
    règle du oui (oui / non) ; points haut et bas, sa part du score en % (une jauge et un champ synchronisés ; aperçu : la réponse testée en % et son humeur, les réponses qui
    donnent chaque humeur, les magasins par humeur, la part du score) ; alertes (oui / non) ; récapitulatif ;
  - les ORDRES du PDG à Troop (fonction `former_postes`) : `poste_questions` (lire le tableau), `poste_question` (ajouter,
    changer, retirer ; un oui / non avec SMS est créé INACTIF), `poste_echelle` ; `creer_controle` exige aussi ses points.
    Les points d'une question nouvelle (ou changés) doivent être dans la question du PDG (`tr_points_dits`) : sinon refus,
    Troop doit les lui demander. Test : `php trooper/tests/jauges.php`.
- **Les tableaux de tous les postes, remplis** (29/11/2026, Sam : « remplis tous les tableaux de tous les postes ») : chaque
  poste a ses questions d'origine (`TR_JAUGES_DEFAUT`), toutes dans la bibliothèque, sur des champs relevés dans le code des
  routes (pas de champ deviné) — assistant : objectif du jour, tâches d'hier (`/taches/classement`, `taux`) ; financier :
  objectif du jour, CA de la semaine face à N-1 (`/exploitation/reseau?periode=semaine`, `ecart`, +10 / −10), food cost du
  mois (`/analyse/pnl/mois?tous=1`, `cumul.matierePct`, 30 / 38) ; recruteur : main-d'œuvre du mois (`cumul.labourPct`,
  25 / 35), CA par heure planifiée hier (`/exploitation/jour`, `ca` ÷ `planningHeures`, 95 / 60 €/h), et le oui / non
  « chaque magasin ouvert hier avait-il un planning ? » ; marketing : note Google (`/marketing/avis`, 4,7 / 4,2), campagnes en
  cours (`/marketing/hub`) ; community manager (Social, `/bilan?periode=semaine`) : posts ÷ quota, à traiter, en retard,
  note ; contrôle qualité : ses réclamations et ses trois oui / non. Les points sont des propositions, réglables au tableau.
  Les questions d'origine rejoignent un tableau déjà réglé ; une question d'origine retirée par le PDG ne revient pas
  (`humeurs.jauges.retirees`) ; les contrôles de départ sont posés un à un (`controles.graine.faites`), un contrôle supprimé
  n'est pas reposé. Non retenus : `/fidelite/programme` (la fonction n'est pas chargée par le routeur), `/autocontrole/…`
  (hors du bloc des GET du routeur), le CA par ETP (aucune route ne le rend). Test : `jauges.php` ; `e2e_connexions.php`
  cherche dans le journal du faux cockpit la requête qu'il vérifie (l'aperçu du rapport…), sans compter sur l'ordre :
  les lectures des questions s'y intercalent quand la mesure gardée a expiré.
- **Le recruteur devient « Spécialiste R.H. »** (29/11/2026, Sam : « changer le recruteur en Spécialiste R.H. ») : le nom
  d'origine (`TR_ROLES`, et la page `app.js`) ; l'identifiant `recruteur` reste (tableaux, fiche, rapports, portraits
  `MET-24_recruteur_…` — leur titre SVG garde « Recruteur », fichiers signés C2PA, non retouchés). Un nom d'avant enregistré
  tel quel au back office suit le nouveau (`TR_NOMS_ANCIENS`) ; un nom choisi par le PDG est gardé. Mots-clés en plus :
  « ressources humaines », « spécialiste RH ».
- **Les agents à faire défiler sur l'écran principal** (01/12/2026, Sam : « je dois pouvoir swiper sur l'écran principal tous
  les agents un par un, en voyant directement quelle est leur humeur du jour ») : au repos, un glissement à gauche ou à droite
  (ou les flèches) passe de Troop à chaque agent : son portrait à son humeur du jour, son nom, et la VIGNETTE (`vignette` :
  une petite jauge ronde du score sur 150 %, à la couleur de l'humeur, le score au centre ; l'humeur et le ton à côté), l'heure
  de la mesure (`montrerAgent` d'`app.js`). L'ANNEAU (Sam : « retravailler le swipe, avec des mini Troopers de plus en plus
  petits qui vont en cercle ») : Troop et les agents en mini, chacun à son humeur, sur un cercle vu en perspective autour des
  pieds du poste montré (plus petits et pâles derrière) ; il tourne au glissement, un mini touché vient au centre
  (`pointsAgents`, `#anneau`). Les données :
  `accueil.php` → `agents` (au siège seulement), `tr_humeurs_du_jour` (src/jauges.php : la dernière mesure si elle est
  d'aujourd'hui, jamais de calcul à l'ouverture). Elles restent fraîches : l'horloge (worker `rapports`, toutes les 5 min)
  remesure les postes dont la mesure a plus d'une heure, 3 à la fois, les plus anciennes d'abord (`tr_humeurs_rafraichir` ;
  lectures du cockpit, sans Claude). Retour à Troop après 2 min sans geste, et à chaque question.
  **Son humeur et pourquoi** (03/12/2026, Sam : « à chaque fois que je sélectionne un poste, il me donne son humeur et une phrase
  qui explique son humeur et pourquoi : tout va bien, on est à 98 % et il reste 5 h d'ouverture ») : `tr_humeur_phrase`
  (src/jauges.php, `phrase` de `tr_humeurs_du_jour`), sans Claude, depuis la dernière mesure : l'état (H1 « Tout va très bien »
  … H5 « Ça ne va pas du tout »), la question citée (la plus lourde quand ça va, plus une sous 95 % ; la plus basse quand ça
  coince), le magasin le plus en retard (H3 et plus), et pour un poste qui suit l'objectif du jour les heures d'ouverture
  (« il reste 5 h d'ouverture », « ouverture à 7 h », « les magasins sont fermés »). Les heures : `tr_ouverture_jour`, lues une
  fois par jour dans `/exploitation/jour` du cockpit (`ouvertureHabituelle` / `fermetureHabituelle` de chaque magasin ouvert,
  ajoutés ce jour-là : les heures qui font au moins 1 % de ce jour de semaine, profil horaire des six mêmes jours ; la médiane
  des magasins, pas le plus tardif), réglage interne
  `ouverture.jour`. **Une phrase courte, une seule raison** (03/12/2026, Sam : « toujours 1 phrase par topic — ceci est trop trop
  long ») : « 179 références sous le stock minimum. », « On finirait à 98 % de l'objectif, encore 5 h d'ouverture. » — le FAIT
  seul, sans « Ça coince » ni « Tout va bien » (Sam : « arrête avec les ça coince », « je vois à l'humeur de l'agent ») ; ni
  seconde question ni magasin en retard ; « Combien de… » sans verbe ni faute (« campagnes en cours : 0 », « 115 commandes des
  franchisés en attente », « 113 compétences sans procédure ») ; quand ça coince (H4, H5), la VRAIE cause, la question la plus
  basse, même si l'objectif tient (les heures d'ouverture ne viennent qu'avec l'objectif) ; la question dite en quelques mots (`tr_humeur_libelle` : « Combien
  de X » → « 179 X », sinon le sujet de la question sans article, « CA de la semaine : -13 % vs N-1 »).
  `ouverture.jour`. La carte montre « H2 · content », la phrase, l'heure de la mesure ; Troop la DIT si l'agent reste montré
  0,7 s (`direAgent` d'`app.js` ; un autre glissement coupe la voix).
  **Jugé sur la projection de fin de journée** (03/12/2026, Sam : « oui, juge sur la projection de fin de journée » — à 8 h, le
  réalisé face à l'objectif de toute la journée mettait l'assistant et le financier en H5 tous les matins) : la question
  « objectif du jour » (source `objectif`) lit `tr_projection_jour` — `/exploitation/jour`, magasin par magasin : réalisé +
  ce que les heures restantes rapportent d'habitude (`ca` + `projectionReste`), sommé sur les magasins ouverts qui ont un
  objectif et déjà une vente (les autres, objectif compris, laissés de côté), gardé 10 min (`projection.jour`) ; son % est
  celui du réseau (pondéré par les objectifs), ses magasins donnent « le plus en retard ». Sans projection (aucune vente
  encore), la question ne compte pas. La phrase : « la journée finirait à 98 % de l'objectif (13 % fait) », l'objectif cité
  d'abord. L'accueil (« on est à xx % ») et la danse restent sur le RÉALISÉ (`tr_objectif_jour`).
- **Les positions de Troop** (01/12/2026, Sam : « auto-créer de nouvelles positions de Troop — quand il dort, couché, assis,
  au téléphone — de façon régulière ») : au repos, sans geste depuis 30 s, il change de position toutes les 40 à 60 s
  (`CYCLE_JOUR` : assis sur un tabouret avec sa tasse, au téléphone, couché, zen, rêveur, chante, lit, bâille… ; la nuit,
  22 h – 6 h, `CYCLE_NUIT` : couché ou dort) ; après un quart d'heure, il se couche et dort ; un toucher le réveille.
  `POSES` / `poseSVG` d'`app.js` : le robot du design (`trooper-robot.js`, jamais redessiné ni modifié) posé dans une scène
  (tabouret, matelas et coussin, téléphone), tourné pour « couché » (son ombre retirée, « Zzz » droits) ; le bras du téléphone
  (`BRAS_TEL`) s'ajoute aux bras du design au chargement. `window.Troop.pose('assis')` pour l'essayer.
- **La danse, mieux** (Sam : « j'ai 100 % et il ne danse pas » — le serveur disait oui, la page ne regardait qu'à
  l'ouverture et pas quand une question était en cours) : à l'ouverture toujours, et la page revérifie toutes les
  5 minutes : il danse dès que l'objectif est atteint, une fois par jour (`localStorage` `troop.danse`).
- **Les graphiques au design system, fins** (29/11/2026, Sam : « les graphiques gardés via le design system », « le plus
  fin possible », « par exemple le trafic du magasin de Halle sur les 5 dernières semaines ») : les couleurs du thème du
  client (lot 3, Task 6 : `--chart-1` à `--chart-5`, lues à chaque dessin ; le défaut Trooper : #B03048, #1B6FA8,
  #1E8E3E, #6B4FBB, #D6286F, l'ordre validé ; jamais les couleurs d'état) — chaque série peut avoir un rôle
  (`realise` la série 1, `precedent` la série 1 pâlie en barres / l'encre douce en courbe pointillée, `objectif` la
  série 2 pointillée, `reseau` l'encre douce) ; 5 séries au plus ; encres `--color-text` / `--color-text-muted`. Traits de 1,5 px, points de 2,5 px, barres de
  12 px au plus aux bouts de 2 px, texte de 9,5 px ; un nombre par barre seulement pour une série seule. Le trafic d'un
  magasin : `/ventes/semaines?shop=<id>&vue=semaine&n=5` (tickets, et `n1` l'an passé), dit dans `TR_COCKPIT_ROUTES`.
- **La qualité dans les routes connues** : `/autocontrole/controles`, `/autocontrole/grilles`, `/autocontrole/produits/<id>`,
  `/controles/qualite`, `/ia/controles/auto` (lecture, `cockpit_lire`).
- **Paires d'outils serveur entre deux tours** (28/11/2026, diagnostic du serveur) : le code lancé par la recherche web
  filtrée continue d'un tour à l'autre (appel dans une réponse ; recherches avec `caller` et résultat dans la suivante,
  après les outils de Troop). `tr_messages_paires_serveur` lit les paires sur toute la conversation et retire un bloc
  lancé par un code absent. Le faux serveur applique la même règle.

- **GitHub** : les jetons sont le secret de la connexion `github` du client (écran Connexions, ou la roue de Troop :
  Dépôts et API, qui y écrit ; avant le lot 4, le réglage secret `github.jetons`), un par compte, séparés par des
  virgules (`tr_jetons_github`, `src/depots.php`), sans repli sur l'environnement (lot 2, tâche 7).
- **Où tourne Troop** (04/12/2026, lot 1 du socle) : ce socle tourne dans son propre conteneur (`trooper-web`) sur le
  serveur WSB, derrière son Traefik, à la racine de son domaine (`TROOPER_DOMAINE`), mis en ligne par `wsm trooper`.
  Le Troop de consultant_BO (`/trooper/` du serveur du cockpit, 185.180.206.46) sert encore le PDG jusqu'au lot 5 ; il
  n'y a plus de branche cockpit dans le socle : le cockpit est une connexion.
- **Historique réparé à la lecture** (`tr_messages_reparer`, `src/agent.php`) : un tour coupé pendant l'exécution des
  outils laissait des `tool_use` sans `tool_result` et l'API refusait toute la suite. Test :
  `php trooper/tests/reparation_historique.php`.
- **Les outils côté serveur** (recherche web, lecture de page : l'API y fait tourner du code ; 28/11/2026, erreur
  « unexpected tool_use_id found in code_execution_tool_result blocks ») : un tour en pause (`pause_turn`) est renvoyé
  tel quel et la suite COMPLÈTE la même réponse (`tr_message_completer`) ; à la lecture, deux réponses de Troop à la
  suite sont fusionnées et les résultats serveur sans appel retirés (`tr_messages_paires_serveur`) ; après un relais
  (`fallback`), la règle de la documentation (`tr_contenu_rejouable` : paires serveur gardées, réflexion, `tool_use`
  et appels serveur sans résultat retirés avant la frontière).
