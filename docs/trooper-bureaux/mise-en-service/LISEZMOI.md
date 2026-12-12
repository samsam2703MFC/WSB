# Mise en service des Bureaux : 4 étapes

Quatre étapes pour brancher Trooper sur le cockpit du réseau.

1. **Créer le jeton sur le serveur du cockpit** (`01-serveur-cockpit.png`) : se connecter en ssh, aller dans `/var/www/consulant_bo`, lancer `php shared/bin/trooper_jeton.php --bureaux`. Le jeton ne s'affiche qu'une fois : le copier tout de suite.
2. **Ouvrir la fiche du cockpit dans Trooper** (`02a-connexions.png`, `02-connexions-vide.png`) : Administration › Connexions, carte « Cockpit du réseau », bouton « Relier le cockpit ».
3. **Remplir la fiche** (`02-connexions-vide.png`) : l'adresse `https://atelierby.be/consulant_bo/api/cockpit`, puis le jeton de l'étape 1, puis « Enregistrer et tester ». La carte passe à « Reliée ».
4. **Relier les magasins** (`03-correspondance.png`) : pour chaque magasin Trooper, choisir son magasin du cockpit, puis « Enregistrer ».

Résultat (`04-bureaux.png`) : les demandes arrivent dans Mes agents › Commercial › Bureaux, lues toutes les 15 minutes.

Remarques
- Les captures viennent d'une base de démonstration (marque « Fournil Mercier »), le cockpit est simulé.
- Seul le siège de la marque, avec le droit d'administrer, voit cette fiche.
- Le jeton n'est jamais réaffiché dans Trooper : seules ses 4 dernières lettres sont visibles.
