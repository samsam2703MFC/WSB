# Trooper : SMS et WhatsApp pour le commercial, numéros fournis, solde rechargé par Stripe

Demandé par le PDG le 3 décembre 2026, en plusieurs messages :
« rajouter intégration SMS et WhatsApp pour le commercial » ; « envoyer et
recevoir » ; « Trooper fournit les numéros » ; « avec une recharge Stripe pour
tous les médias et tokens utilisés » ; « on met un montant en crédit mensuel ;
s'il dépasse, il rajoute, et on marge aussi dessus » ; approche en trois
livraisons acceptée (« go, vas-y »).

## 1. Intention

Les prospects d'une franchise écrivent par SMS et surtout par WhatsApp, pas
par e-mail. L'agent **Commercial** doit lire ces messages, préparer la réponse
(conditions, devis, relance) et l'envoyer une fois validée, sur le même canal.
Le client n'a rien à brancher : Trooper lui fournit le numéro. Tout ce qui est
consommé (tokens de l'IA, SMS, WhatsApp, numéros) est d'abord pris sur les
crédits inclus dans l'abonnement ; au-delà, sur un solde que le client
recharge par Stripe, avec une marge Trooper.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :
- un numéro par entreprise cliente, fourni et géré par Trooper, qui reçoit et
  envoie des SMS et des messages WhatsApp ;
- un écran « Conversations » : un fil par contact, le canal, l'historique, la
  réponse préparée par l'agent, à valider, modifier ou écarter ;
- le Commercial répond aux messages reçus et prépare des relances ;
- un solde prépayé par entreprise, rechargé par Stripe (montant libre ou
  proposé, recharge automatique en option), qui paie le dépassement des
  crédits du mois, avec une marge réglée dans la console ;
- le client voit à tout moment : crédits du mois restants, solde, prix d'un
  message par canal, et le coût estimé avant un envoi groupé.

Non-objectifs (plus tard) :
- appels vocaux, MMS ;
- envoyer des pièces jointes (devis en PDF, photos) ; une pièce jointe
  **reçue** est signalée dans le fil, pas conservée ;
- d'autres agents que le Commercial sur ces canaux (le service client viendra
  ensuite, sur la même base) ;
- un éditeur de modèles WhatsApp riche (les modèles sont du texte à
  variables) ;
- campagnes de masse marketing (la boutique a déjà SMSAPI pour ça).

Anti-objectifs (échec même si ça marche) :
- un message qui part sans validation humaine ;
- un premier message envoyé à quelqu'un qui n'a pas donné son accord, ou un
  message après « STOP » ;
- un solde débité deux fois pour la même chose, ou une recharge payée mais
  non créditée ;
- un message de prospect perdu parce que le solde est vide ;
- une entreprise qui voit les conversations d'une autre (franchisé compris) ;
- un secret Twilio ou Stripe visible par le navigateur.

## 3. Contraintes

- Espace client en pl, fr, en, nl ; console en polonais ; aucune « — » ; un
  seul bouton jaune par écran ; style Apple minimal de Trooper.
- Tables `wsm_ai_*`, MySQL et SQLite tenus ensemble ; export et purge RGPD
  couvrent les nouvelles tables (numéros de téléphone et messages sont des
  données personnelles).
- Règle commune des agents : aucune action extérieure sans validation.
- **WhatsApp** : écrire librement seulement dans les 24 h qui suivent le
  dernier message du contact ; au-delà, uniquement un **modèle approuvé par
  Meta**. Chaque entreprise cliente doit faire valider son entreprise par Meta
  (inscription intégrée, depuis Trooper) pour afficher son nom.
- **Numéros** : acheter un numéro en Pologne, France, Belgique ou Pays-Bas
  demande un dossier réglementaire par pays (raison sociale, adresse,
  justificatif). Trooper le collecte auprès du client à la mise en route.
- **Stripe** : la boutique trooper-agents encaisse déjà par Stripe
  (`stripe.php`, Connect, Checkout intégré). Un paiement ne fait foi que sur
  webhook signé ou session relue chez Stripe ; idempotence en base.
- Le crédit (`credit_usd`) reste l'unité de mesure de l'IA ; les crédits du
  mois sont comptés par poste (`wsm_ai_budget`).
- Heures d'envoi : relances et premiers contacts seulement entre 8 h et 21 h,
  heure locale de l'entreprise.

## 4. Approches

Fournisseur des messages :
- **Twilio** (choisie, choix du constructeur accepté par le PDG) : SMS et
  WhatsApp par la même API, numéros dans les quatre pays, un sous-compte par
  client (coûts et données séparés), programme fournisseur WhatsApp
  (inscription intégrée Meta pour chaque client).
- SMSAPI + Meta en direct : SMSAPI ne fait pas WhatsApp, et devenir
  fournisseur Meta en direct est plus lourd. Refusé.

Qui fournit les numéros (choix du PDG) :
- A. chaque client branche ses comptes : refusé ;
- **B. Trooper fournit les numéros** (choisie) : rien à brancher pour le
  client ; Trooper porte le consentement, les désinscriptions et les coûts.

Facturation (choix du PDG) : les crédits mensuels de l'abonnement **restent** ;
le solde rechargé paie le **dépassement**, avec une marge ; le solde inutilisé
est **gardé** (PDG, « le garder »).

Découpage (choix du PDG, « A ») : **trois livraisons dans l'ordre**, chacune
utilisable seule (section 6). L'inscription de Trooper comme fournisseur
WhatsApp chez Twilio et Meta est lancée tout de suite, en parallèle.

## 5. Décisions

### 5.1 Le solde et la marge

- **Ordre de paiement** d'une consommation (IA, message, numéro) : crédits du
  mois du poste, puis solde de l'entreprise. Quand les deux sont épuisés :
  l'agent s'arrête comme aujourd'hui (humeur 5), les envois sont refusés avec
  un lien « Recharger ».
- **Prix au-delà** = coût réel du fournisseur × (1 + marge). Marge par défaut
  30 %, réglée dans la console (« Modele i limity ») ; taux de change USD vers
  la devise de la boutique réglé au même endroit. Le prix affiché au client est
  ce prix-là, jamais le coût fournisseur.
- **Grand livre** : chaque mouvement du solde est une ligne (recharge, débit,
  ajustement de la console, remboursement), avec sa référence unique (événement
  Stripe, consommation, numéro). Le solde = somme des lignes. Une référence ne
  passe qu'une fois (contrainte d'unicité en base).
- **Messages reçus** : toujours enregistrés et toujours montrés, même solde
  vide. Leur coût est compté ; il peut rendre le solde légèrement négatif
  (plafond réglable, par défaut −20 zł), jamais au point de perdre un message.
- **Devise** : le solde est tenu en **złotys**, comme tout paiement de la
  boutique (`stripe.php` encaisse en PLN ; l'euro n'est qu'affiché). Le taux
  de change réglé dans la console est USD vers PLN ; l'équivalent en euros est
  affiché au même titre que dans la boutique.
- **Recharge** : depuis l'espace client (page « Consommation »), montants
  proposés 100, 200, 500 zł ou libre (minimum 50 zł), par Checkout Stripe
  intégré de la boutique trooper-agents. Créditée seulement sur webhook signé
  ou session relue.
- **TVA et facture** : une recharge est traitée comme une commande de la
  boutique : payée TTC, facturée tout de suite (acompte), avec la TVA et le
  KSeF de la boutique, autoliquidation comprise pour un client professionnel
  de l'UE quand la boutique l'applique déjà. Le solde est tenu en TTC et les
  prix affichés sont TTC. La commission Stripe de la plateforme est absorbée
  par la marge. (Validé par le PDG.)
- **Plafonds du client** : le plafond par agent (`budget_client`) et le plafond
  global de l'entreprise (`budget_global`) s'appliquent toujours ; le solde
  paie le dépassement des crédits du mois de **tous** les agents, dans la
  limite de ces plafonds.
- **Fin d'abonnement** : le solde restant est **conservé** sans limite de
  durée, pour un retour du client ; il n'est ni remboursé ni perdu. Le grand
  livre survit à la purge des données (comme `wsm_ai_conso`), débarrassé des
  numéros de téléphone et des références personnelles.
- **Recharge automatique** (option) : la carte est enregistrée à la première
  recharge ; sous un seuil choisi, Trooper débite le montant choisi, au plus
  une fois par 24 h ; un échec désactive l'option et prévient par e-mail.
- **Alertes** : e-mail et bandeau quand le solde passe sous le seuil, et quand
  les crédits du mois du Commercial atteignent 80 %.
- **Console** : solde et grand livre par entreprise, ajustement manuel (geste
  commercial, journalisé avec motif), marge et taux.

### 5.2 Les numéros

- Un numéro par entreprise cliente, **inclus** dans l'abonnement du
  Commercial (Trooper absorbe la location), dans le pays de l'entreprise.
- En option, un numéro propre à un **magasin**, loué chaque mois sur le solde
  (prix fournisseur × marge). Le numéro appartient à l'entreprise qui
  **exploite** le magasin (`wsm_ai_magasins.firma_id`) : pour un magasin
  franchisé, c'est le franchisé qui le commande, le paie, et son propre
  Commercial répond ; le propriétaire de la marque ne voit pas ces
  conversations. Les conversations de ce numéro sont rangées sous ce magasin.
- **Loyer impayé** (solde insuffisant) : envois suspendus sur ce numéro, les
  messages reçus restent enregistrés ; le numéro est gardé 30 jours avec des
  e-mails de relance, puis libéré.
- **Essai** : pas de numéro réel pendant l'essai (dossier réglementaire et
  coût) ; conversations de démonstration et envoi d'un SMS de test vers le
  téléphone du client. Le numéro est attribué à l'abonnement. Pas de recharge
  pendant l'essai.
- **Pays sans numéro SMS dans les deux sens** chez Twilio : WhatsApp pour les
  réponses, SMS sortants sous le nom de la marque (expéditeur alphanumérique,
  sans réponse possible) ; la console le signale à la commande du numéro.
- Achat, dossier réglementaire, libération : depuis la console ; le client
  remplit son dossier dans « Entreprise » (raison sociale, adresse, justificatif
  déposé dans la médiathèque).
- Le numéro sert aux deux canaux : SMS, et WhatsApp une fois l'entreprise
  validée par Meta.
- Un numéro rendu (fin d'abonnement) est libéré après 30 jours ; ses
  conversations suivent la purge habituelle.

### 5.3 Les conversations

- Un fil par couple (numéro de l'entreprise, numéro du contact), tous canaux
  confondus, avec le canal de chaque message.
- Visible par les administrateurs de l'entreprise propriétaire du numéro et
  par ses membres qui ont accès à l'agent Commercial. Jamais par une autre
  entreprise, franchisé ou propriétaire de marque compris.
- Un message reçu crée une tâche du Commercial, fonction « Répondre à un
  message » : l'agent lit le fil (les 20 derniers messages) et les sources du
  poste (offres, tarifs, charte), prépare la réponse ; elle arrive « à
  valider » dans le fil et dans « Validations ». Valider = envoyer tout de
  suite sur le canal du dernier message reçu.
- WhatsApp hors des 24 h : la réponse libre est impossible ; l'écran propose
  le modèle approuvé le plus proche, avec ses variables remplies par l'agent.
- **Relances** : fonction « Relancer un prospect » ; même validation ; un
  modèle WhatsApp si hors fenêtre ; respect des heures 8 h à 21 h (un envoi
  validé hors des heures part à 8 h).
- **Accord du contact** : un premier message vers un contact qui n'a jamais
  écrit exige un accord enregistré (source et date : formulaire, magasin,
  déclaré par le client avec une case). Un contact qui écrit le premier vaut
  accord pour lui répondre.
- **STOP** (et ses équivalents dans les quatre langues, et le bouton de blocage
  WhatsApp) : le contact passe « désinscrit », plus aucun envoi vers lui, le
  fil le montre.
- Fiche contact minimale : numéro, nom si connu, magasin, accord, désinscrit,
  lien éventuel vers le CRM connecté.

### 5.4 WhatsApp

- Trooper est fournisseur WhatsApp chez Twilio ; chaque entreprise fait sa
  validation Meta par l'inscription intégrée, lancée depuis « Connexions »
  dans Trooper ; l'état (à faire, en cours, validée, refusée) s'y affiche.
- Modèles : Trooper fournit des modèles de base par langue (relance, devis
  prêt, rendez-vous, rappel), soumis au nom de chaque entreprise à la
  validation ; l'entreprise peut en proposer d'autres (texte et variables),
  soumis de même.
- Le nom affiché et le logo sont ceux de la marque (médiathèque, logo
  principal).

### 5.5 Sécurité

- Les appels entrants de Twilio (messages, statuts) sont acceptés seulement
  avec une signature valide ; ils sont idempotents (identifiant du message
  unique en base).
- Les clés Twilio et Stripe restent sur le serveur (réglages console, comme
  SMSAPI et Stripe aujourd'hui).
- Le texte d'un message reçu est une donnée, jamais une instruction pour
  l'agent (consigne explicite dans le prompt, comme pour les documents).

## 6. Étapes de livraison

1. **Solde et Stripe** : grand livre, marge et taux, ordre de paiement des
   consommations de l'IA, recharge (manuelle et automatique), affichage et
   alertes dans « Consommation », écran console. Utilisable seul : le
   dépassement de l'IA est payable.
2. **SMS dans les deux sens** : Twilio (sous-compte, numéro, dossier),
   réception signée, écran « Conversations », fonctions du Commercial
   (répondre, relancer), accord et STOP, heures, débits sur crédits puis solde,
   numéro de magasin en option.
3. **WhatsApp** : inscription Meta intégrée, fenêtre de 24 h, modèles, même
   écran.

Démarche administrative à lancer dès maintenant, hors code : compte Twilio de
Trooper, inscription au programme fournisseur WhatsApp, validation de
l'entreprise Trooper chez Meta.

## 7. Laissé au constructeur

- La forme exacte des tables (grand livre, numéros, contacts, conversations,
  messages, modèles).
- Recharge par une commande de la boutique (produit « Recharge ») ou par une
  session Checkout dédiée sur le compte connecté de la boutique : ce qui
  réutilise le mieux la facture et le webhook existants.
- La mise en page des écrans, dans le style existant.
- Le mode démonstration (sans clés) : conversations et recharges simulées,
  clairement marquées, comme les tâches aujourd'hui.

## 8. Choix faits par le constructeur, à vérifier

- Numéro d'entreprise inclus, numéro de magasin payant (proposé, non
  contredit).
- Recharge automatique en option, au plus une fois par 24 h.
- Recharges proposées 100, 200, 500 zł, minimum 50 zł ; solde négatif toléré
  jusqu'à −20 zł pour les seuls messages reçus.
- Numéro de magasin rattaché à l'entreprise qui exploite le magasin ; pas de
  numéro pendant l'essai ; loyer impayé : 30 jours puis libération.
- Marge par défaut 30 %.
- Pièces jointes reçues signalées mais non conservées.
- Les messages reçus d'un fil sont limités aux 20 derniers dans le contexte de
  l'agent.
