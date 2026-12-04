# Trooper, le socle multi-clients : l'ensemble des plans

> **For agentic workers:** chaque lot a son plan, à exécuter dans l'ordre ci-dessous avec
> superpowers:subagent-driven-development (recommandé) ou superpowers:executing-plans. Un lot ne commence que quand le
> précédent est livré (tests verts, captures, PR fusionnée, accord du PDG).

**Spec :** `docs/superpowers/specs/2026-12-04-trooper-socle-multi-clients-design.md` (lire en entier avant tout lot).

## L'ordre

| # | Plan | Livre | Dépôts touchés |
|---|---|---|---|
| 1 | `2026-12-04-trooper-socle-01-sortie.md` | Troop dans `WSB/trooper/`, son conteneur, ses clés chiffrées, ses appels au cockpit, au Marketing et au Social en HTTPS avec un jeton réservé à Trooper | WSB, consultant_BO, marketing |
| 2 | `2026-12-04-trooper-socle-02-multi-clients.md` | Le client partout, la garde des requêtes, les fichiers et les sous-agents par client, les constantes de la maison changées en données | WSB |
| 3 | `2026-12-04-trooper-socle-03-connexion-console-langues-theme.md` | La connexion par SMS, la console de l'exploitant, le budget du mois, les quatre langues, le thème par client | WSB |
| 4 | `2026-12-04-trooper-socle-04-connexions.md` | L'écran des connexions, les outils filtrés par connexion, les API saisies à la main, la version 0 neutre des postes | WSB |
| — | **Projet à part : le protocole TF Buddy ↔ Trooper** | Sa propre conception (brainstorming), puis son plan. Il remet `erp_mes_magasins` et `mediatheque_erp` en service par la connexion `tfbuddy` | WSB, TF Buddy |
| 5 | `2026-12-04-trooper-socle-05-passage-client-1.md` | L'export de Troop, la copie à blanc, l'essai du PDG, la bascule, l'ancien Troop en lecture 30 jours | consultant_BO, WSB |

Le lot 5 ne démarre qu'avec le protocole TF Buddy en service (choix du PDG du 04/12/2026).

Les clients suivants (le PDG, 04/12/2026, spec 6.1) : **n°2 Piwarnia Warka** (`piwarnia-warka`), **n°3 Ola Flora**
(`ola-flora`). Ils entrent par l'assistant « Nouveau client » du lot 3 (ou `bin/plateforme.php client-creer` avant
lui) et n'ouvrent à leurs personnes qu'après la connexion du lot 3. Ils n'attendent pas le lot 5, sauf s'ils sont sur
TF Buddy. Le lot 3 s'essaie avec ces trois clients : aucun ne bloque ni ne sonde la connexion d'un autre.

## Ce qui reste à obtenir du PDG

- Le domaine du socle (variable GitHub `TROOPER_DOMAINE`) : avant la première mise en ligne du lot 1. Sans lui, le
  workflow teste mais ne déploie pas.
- La validation, écran par écran, des maquettes « avant / après » (lots 3 et 4) et de la version 0 neutre des postes
  (lot 4).
- Son essai de la nouvelle adresse et son accord pour la bascule (lot 5).
- Pour Piwarnia Warka et Ola Flora : TF Buddy ou un autre système, leurs magasins ; le téléphone de leur dirigeant
  se saisit sur le serveur, à la création.

## Les tests, partout

Les tests de Troop sont des scripts PHP autonomes (`ok('quoi', $vrai)`, ✓ / ✗, `exit($ko ? 1 : 0)` à la fin),
SQLite, faux serveurs sur `127.0.0.1` (faux Claude, faux ElevenLabs, faux SMSAPI, faux cockpit, faux Social, faux ERP),
vrais processus pour les sous-agents. Toute la suite du socle :

```bash
for t in /home/user/WSB/trooper/tests/[a-z]*.php; do case "$t" in */faux_*|*/outils_test.php) continue;; esac; php "$t" || exit 1; done
```
