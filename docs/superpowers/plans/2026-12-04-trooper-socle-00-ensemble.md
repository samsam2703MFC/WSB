# Trooper, le socle multi-clients : l'ensemble des plans

> **For agentic workers:** chaque lot a son plan, à exécuter dans l'ordre ci-dessous avec
> superpowers:subagent-driven-development (recommandé) ou superpowers:executing-plans. Un lot ne commence que quand le
> précédent est livré (tests verts, captures, PR fusionnée, accord du PDG).

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (lire en entier avant tout lot) ;
pour les lots 3 et 4, aussi `docs/superpowers/specs/2026-12-04-trooper-assistants-back-office-design.md`.

## L'ordre

| # | Plan | Livre | Dépôts touchés |
|---|---|---|---|
| 1 | `2026-12-04-trooper-socle-01-sortie.md` | Troop dans `WSB/trooper/`, son conteneur, ses clés chiffrées, ses appels au cockpit, au Marketing et au Social en HTTPS avec un jeton réservé à Trooper | WSB, consultant_BO, marketing |
| 2 | `2026-12-04-trooper-socle-02-multi-clients.md` | Le client partout, la garde des requêtes, les fichiers et les sous-agents par client, les constantes de la maison changées en données | WSB |
| 3 | `2026-12-04-trooper-socle-03-connexion-console-langues-theme.md` | Le ménage du lot 2, la connexion par SMS, la console de l'exploitant et l'assistant « Nouveau client », le budget du mois, le cron sous verrou, les quatre langues, le thème par client, « Que veux-tu faire ? » et « Bienvenue » (équipe, agents) | WSB |
| 4 | `2026-12-04-trooper-socle-04-connexions.md` | L'écran des connexions, les outils filtrés par connexion, les API saisies à la main, la version 0 neutre des postes, la connexion mail, les fonctions d'agent et les données nommées, le tronc commun et la spécialisation, « Adapter un agent », l'étape connexions de « Bienvenue » | WSB, consultant_BO (une route du cockpit) |
| — | **Projet à part : le protocole TF Buddy ↔ Trooper** | Sa propre conception (brainstorming), puis son plan. Il remet `erp_mes_magasins` et `mediatheque_erp` en service par la connexion `tfbuddy` | WSB, TF Buddy |
| 5 | `2026-12-04-trooper-socle-05-passage-client-1.md` | L'export de Troop, la copie à blanc, l'essai du PDG, la bascule, l'ancien Troop en lecture 30 jours | consultant_BO, WSB |

Le lot 5 ne démarre qu'avec le protocole TF Buddy en service (choix du PDG du 04/12/2026).

Les clients suivants (le PDG, 04/12/2026, spec 6.1) : **n°2 Piwarnia Warka** (`piwarnia-warka`), **n°3 Ola Flora**
(`ola-flora`). Ils entrent par l'assistant « Nouveau client » du lot 3 (ou `bin/plateforme.php client-creer` avant
lui) et n'ouvrent à leurs personnes qu'après la connexion du lot 3. Tous deux sont sur un autre système que TF Buddy :
leur API se saisit à la main (lot 4) et ils peuvent ouvrir après les lots 3 et 4, sans attendre le protocole ni le
lot 5. Le lot 3 s'essaie avec ces trois clients : aucun ne bloque ni ne sonde la connexion d'un autre ; le lot 4, avec
l'API de l'un d'eux.

## Ce qui reste à obtenir du PDG

- Le domaine du socle (variable GitHub `TROOPER_DOMAINE`) : avant la première mise en ligne du lot 1. Sans lui, le
  workflow teste mais ne déploie pas.
- La validation, écran par écran, des maquettes « avant / après » (lots 3 et 4, assistants compris) et de la version 0
  neutre des postes (lot 4).
- Son accord pour mettre en ligne la route du cockpit « B2B d'un magasin sur un mois » (lot 4, consultant_BO).
- Son essai de la nouvelle adresse et son accord pour la bascule (lot 5).
- Pour Piwarnia Warka et Ola Flora (autre système que TF Buddy) : le nom du système, l'adresse de son API et sa
  documentation (Swagger), avant le lot 4 ; leurs magasins ; le téléphone de leur dirigeant se saisit sur le serveur,
  à la création ; leurs clés passent de serveur à serveur.

## Les tests, partout

Les tests de Troop sont des scripts PHP autonomes (`ok('quoi', $vrai)`, ✓ / ✗, `exit($ko ? 1 : 0)` à la fin),
SQLite, faux serveurs sur `127.0.0.1` (faux Claude, faux ElevenLabs, faux SMSAPI, faux cockpit, faux Social, faux ERP),
vrais processus pour les sous-agents. Toute la suite du socle :

```bash
for t in /home/user/WSB/trooper/tests/[a-z]*.php; do case "$t" in */faux_*|*/outils_test.php) continue;; esac; php "$t" || exit 1; done
```
