# Trooper : les e-mails aux couleurs du client

4 décembre 2026. Étape 4 du design des réglages fins
(`2026-12-03-trooper-reglages-fins-design.md`, §5.6), précisée avec le PDG :
pour les e-mails sortants, **la signature seule** (« signature seule, go »).

## 1. Intention

Le client doit reconnaître sa marque dans ce que Trooper lui écrit, et ce que
ses agents écrivent dehors doit porter la signature de sa marque ou de son
magasin. Aujourd'hui les 11 e-mails de Trooper à l'équipe du client sont du
texte brut signé « L'équipe Trooper », et la signature des e-mails sortants
se tape poste par poste.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :

- **Famille 1, Trooper à l'équipe du client** : chaque e-mail de Trooper part
  en HTML (plus le texte brut) avec le logo principal de la marque, les
  couleurs de sa charte, l'agent concerné et Troop dans son humeur ; le texte
  de chaque type d'e-mail est réglable dans la console, par langue.
- **Famille 2, agents vers l'extérieur** : une signature de marque et une
  signature par magasin, réglées par le client, que les agents utilisent dans
  les e-mails qu'ils préparent ; la signature est visible à la validation.

Non-objectifs :

- logo et couleurs dans les e-mails sortants (dépend de la messagerie du
  client ; plus tard, connecteur par connecteur) ;
- un éditeur visuel d'e-mails ; des images dans le corps choisies par le
  client ;
- les e-mails de la boutique (commandes, factures, newsletter) : inchangés.

Anti-objectifs (échec même si ça marche) :

- un logo privé servi par un lien public permanent ;
- un e-mail qui n'arrive plus parce que le HTML a cassé (le texte brut part
  toujours, et un e-mail sans charte ni logo reste un e-mail Trooper normal) ;
- un modèle modifié dans la console qui casse une variable (lien de connexion
  absent, par exemple) ;
- une signature qui part sans que la personne qui valide l'ait vue.

## 3. Ce qui existe

- `wsm_ai_mail($pdo, $email, $sujet, $corps, $cle)` : file `wsm_messages`
  puis envoi immédiat par `mail.php` ; texte seul. 11 appels : invitation
  d'un membre, lien de connexion, confirmation d'essai, agents prêts, budget
  à 80 % / 100 %, fin d'essai, essai bientôt terminé (dernier appel de
  `agenci.php`), solde bas et reçu de recharge (`agenci_solde.php`),
  invitation de franchisé (`agenci_marques.php`), confirmation d'adresse
  (`agenci_sms.php`).
- `mail.php` sait envoyer texte + HTML (multipart/alternative), pas de pièce
  jointe ni d'image intégrée.
- Charte : `wsm_ai_charte($pdo, $marqueId)` (couleurs, typos, ton).
- Logo : médiathèque privée, type `logo`, rôle `logo_principal` (portée
  marque) ; formats acceptés à l'envoi : voir 5.3.
- Troop : SVG par humeur 1 à 5 (`obrazy/postes/<poste>-h<n>.svg`, design
  system de la boutique), humeur de budget calculée pour chaque poste.
- Champ de poste `signature` (requis) pour l'assistant et le commercial,
  transmis au modèle.

## 4. Approches

- **A. Gabarit HTML maison dans `agenci_emails.php` + modèles dans une table
  Trooper** (retenue). Un seul gabarit en tableaux et styles en ligne (ce que
  lisent Gmail et Outlook), rempli par type ; textes par défaut = textes
  actuels traduits ; la console les surcharge. Contrôle total, aucune
  dépendance.
- **B. Réutiliser les modèles « Poczta » de la boutique (`wsm_mail_templates`).**
  Écran et table déjà là, mais ils sont pensés pour les commandes (variables
  de commande, repli sur le polonais, un seul jeu par boutique) et
  mélangeraient Trooper avec la boutique.
- **C. Service d'e-mails externe (gabarits hébergés).** Hors de l'esprit du
  projet (données privées, pas de dépendance) ; écartée.

## 5. Le design

### 5.1 Gabarit (famille 1)

- En-tête : logo principal de la marque du client (image intégrée `cid:`),
  à défaut le nom de la marque en texte. Bandeau et bouton : première couleur
  de la charte (couleur du bouton : celle de la charte avec un texte
  lisible, blanc ou noir selon le contraste) ; sans charte, couleurs Trooper.
- Bloc agent quand l'e-mail concerne un poste (budget, agents prêts) : nom de
  l'agent et Troop dans l'humeur de budget du moment (PNG intégré).
- Corps : texte du modèle, paragraphes ; un bouton pour le lien principal
  (connexion, invitation, recharge…), le lien répété en clair dessous.
- Pied : « Trooper » et, pour les e-mails liés à une entreprise, son nom.
- Largeur 600 px, tableaux, styles en ligne, pas de CSS externe, pas de
  polices web, pas de SVG. Texte brut toujours joint (le texte actuel).
- Aucun tiret cadratin.

### 5.2 Modèles réglables

- Un type par e-mail existant (11 types), chacun avec sujet et corps par
  langue (fr, pl, en, nl). Défauts : les textes actuels, inchangés.
- Variables entre accolades, propres à chaque type (`{lien}`, `{entreprise}`,
  `{agent}`, `{seuil}`, `{solde}`, `{nom}`…). La console liste les variables
  du type ; un modèle qui retire une variable **obligatoire** (le lien d'une
  connexion ou d'une invitation) est refusé à l'enregistrement.
- Console (polonais) : écran « E-maile Trooper » : liste des types, édition
  sujet + corps par langue, aperçu rendu avec une marque d'exemple, retour au
  texte par défaut. Journal des modifications.

### 5.3 Images intégrées

- `mail.php` apprend les images intégrées : `multipart/related` autour du
  HTML, chaque image avec son `Content-ID`. Les images ne sont pas copiées
  dans `wsm_messages` : la ligne garde la liste (chemin privé, type, cid) et
  l'envoi les lit ; un fichier absent à l'envoi : l'e-mail part sans cette
  image.
- Logo : le logo principal s'il est en PNG, JPEG ou GIF (redimensionné à
  400 px de large au plus s'il dépasse 200 Ko) ; s'il est en SVG, le logo
  clair ou foncé de la marque s'il est en PNG, JPEG ou GIF ; sinon le nom de
  la marque en texte. Aucun rendu de SVG sur le serveur (aucun outil sûr de
  l'être en production) ; la page Médiathèque conseille de déposer aussi un
  logo en PNG.
- Troop : un PNG par dessin et par humeur, généré une fois depuis les SVG du
  design system et rangé à côté d'eux (commité).

### 5.4 Signature (famille 2)

- Espace client : page Marque, champ « Signature des e-mails » (texte,
  1000 caractères au plus) ; page Magasins, une signature par magasin.
  Droits : ceux de la page (propriétaire de la marque, gérant du magasin).
- Choix de la signature pour une tâche : celle du poste si le champ du poste
  est rempli ; sinon celle du magasin quand l'entreprise exploite **un seul**
  magasin (`wsm_ai_magasins.firma_id`) ; sinon celle de la marque. Une tâche
  n'a pas de magasin à elle (pas de colonne), d'où cette règle.
- Le champ de poste `signature` n'est plus requis quand la marque ou le
  magasin en a une. Si elle disparaît ensuite (effacée, magasin détaché), le
  poste reste actif et l'écran de validation le signale (ligne suivante).
- La signature retenue est donnée à l'agent avec la consigne de terminer
  chaque e-mail sortant par elle, telle quelle. Le serveur vérifie la
  proposition : si la signature n'apparaît dans aucun texte de l'appel
  proposé (ou s'il n'y a aucune signature), l'écran de validation affiche
  « La signature manque dans cet e-mail » au-dessus du texte, que la personne
  peut corriger. Rien n'est ajouté en silence, ni avant ni après la
  validation.
- Export et purge : les signatures suivent la marque et le magasin.

### 5.5 Quelle marque pour quel e-mail

- E-mails liés à une entreprise (invitation d'un membre, agents prêts,
  budget, fin et approche de la fin d'essai, solde bas, reçu de recharge) :
  la marque de l'entreprise (`firma.marque_id`), dans la langue de
  l'entreprise ; le pied porte son nom.
- Invitation d'un franchisé : la marque qui invite (c'est elle que le
  franchisé rejoint).
- E-mails sans entreprise connue ou à une personne de plusieurs entreprises
  (lien de connexion, confirmation d'essai, confirmation d'adresse) : aux
  couleurs de Trooper, sans logo de client.
- `wsm_ai_mail` reçoit donc l'entreprise ou la marque en paramètre
  facultatif ; sans elle, gabarit Trooper.

## 6. Contraintes

- Console en polonais ; espace client et e-mails en fr, pl, en, nl ;
  `cles.php` à 0/0.
- MySQL et SQLite tenus ensemble ; création sur base existante.
- Logo et médias privés : jamais d'URL publique dans un e-mail.
- Un échec du gabarit ne bloque jamais l'envoi : texte brut seul.
- Tests e2e dans le style existant ; audit de mise en page pour les pages
  touchées.

## 7. Laissé au constructeur

- Le nom exact des types, de la table des modèles et des colonnes.
- Le stockage des signatures (colonne de marque et de magasin).
- La méthode de rendu des PNG (Chromium sans tête disponible, ou une
  bibliothèque PHP déjà présente) et le seuil de contraste.
- La forme de l'aperçu dans la console.
- Quel e-mail est rattaché à un poste (bloc agent) et lequel ne l'est pas.
