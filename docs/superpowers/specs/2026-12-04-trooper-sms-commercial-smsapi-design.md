# Trooper : le commercial envoie des SMS par SMSAPI (envoi seul)

Remplace la livraison 2 (« SMS dans les deux sens », Twilio) de
`2026-12-03-trooper-sms-whatsapp-solde-design.md`. Décisions du PDG du
4 décembre 2026 : SMSAPI (compte déjà configuré) au lieu de Twilio ; envoi seul
d'abord, la réception viendra plus tard ; WhatsApp attend l'accord de Meta ;
expéditeur au nom de chaque marque.

## 1. Intention

Le commercial d'un client prépare des relances et des réponses courtes par SMS
à ses prospects ; une personne habilitée valide ; le SMS part sous le nom de la
marque. Le prospect répond par le téléphone ou l'e-mail indiqués dans le texte.

## 2. Objectifs, non-objectifs, anti-objectifs

Objectifs :
- une liste « Contacts SMS » par entreprise : numéro, nom, magasin, accord
  (source, date, membre), désinscription ;
- une fonction du commercial « Envoyer un SMS » : l'agent prépare le texte pour
  un ou plusieurs contacts, la tâche passe « à valider », valider envoie ;
- un lien de désinscription court dans chaque SMS ;
- le coût débité sur les crédits du mois, puis sur le solde.

Non-objectifs (plus tard) : recevoir des SMS (numéro dédié), WhatsApp,
envoi groupé de masse (la boutique a déjà ses campagnes SMSAPI), pièces
jointes.

Anti-objectifs (échec même si ça marche) :
- un SMS qui part sans validation humaine ;
- un SMS vers un contact sans accord enregistré, ou désinscrit ;
- un SMS débité deux fois, ou envoyé deux fois pour une même validation ;
- une entreprise qui voit ou écrit aux contacts d'une autre (franchisé compris) ;
- le jeton SMSAPI visible dans une page, un journal ou un export.

## 3. Contraintes

- Espace client en pl, fr, en, nl ; console en polonais ; aucune « — ».
- Tables `wsm_ai_*`, MySQL et SQLite tenus ensemble ; export et purge RGPD
  couvrent les contacts et les envois (données personnelles).
- Envoi par la bibliothèque SMSAPI existante (`smsapi.php`, transport
  injectable) ; heures d'envoi 8 h à 21 h, heure de Varsovie (règle existante).

## 4. Approches

- **Envoi seul sous le nom de la marque (choisie).** Simple, sans location de
  numéro ; pas de réponse par SMS.
- Un numéro Trooper partagé qui reçoit les réponses. Écartée pour l'instant.
- Un numéro dédié par entreprise. Écartée pour l'instant (coût, Pologne
  seulement).

## 5. Décisions

### 5.1 Expéditeur

- Chaque entreprise a un champ « expéditeur SMS » (11 caractères, lettres et
  chiffres), réglé dans la console une fois le nom validé chez SMSAPI. Vide :
  l'expéditeur de la boutique (réglage SMS existant) sert.

### 5.2 Contacts et accord

- Ajout à la main dans « Contacts SMS » (administrateurs et membres qui ont
  accès au commercial), avec une case obligatoire « Ce contact a accepté de
  recevoir nos SMS » et la source (formulaire, magasin, autre). L'accord garde
  la date et le membre.
- Numéro au format international, pays de la liste SMS existante.
- Un contact appartient à une entreprise ; un magasin facultatif parmi ceux
  qu'elle exploite.
- Désinscription : lien court dans chaque SMS (« STOP : lien »), page publique
  sans compte qui marque le contact désinscrit, dans la langue du contact ; un
  membre peut aussi le désinscrire à la main. Une désinscription est
  définitive pour ce numéro dans cette entreprise (réinscription seulement par
  un nouvel accord explicite). Effacer un contact désinscrit garde une
  empreinte de son numéro (sans le numéro en clair) pour que l'opposition tienne.

### 5.3 La fonction

- `envoyer-sms`, « Envoyer un SMS », niveau `agir`, type `redaction`. La
  demande nomme les contacts (au plus 20 par tâche) et le but (relance,
  réponse, rendez-vous).
- L'agent rend un texte par contact (au plus 2 parties SMS, variables du
  contact remplies) ; le serveur ajoute la ligne de désinscription.
- Appels proposés `op = 'sms_envoyer'` (un par contact) : validation post par
  post comme pour Facebook (case cochée par défaut, texte modifiable, nombre de
  parties et coût affichés).
- À l'exécution, le serveur revérifie : contact de cette entreprise, accord,
  non désinscrit, numéro valide. Hors des heures, l'envoi attend 8 h.
- Un identifiant d'envoi unique (`idx` SMSAPI, propre à l'installation)
  empêche un double envoi. Le serveur revérifie aussi, avant l'envoi, que
  l'entreprise, le poste et l'agent sont actifs et que le plafond mensuel de
  l'entreprise n'est pas atteint.

### 5.4 Coût

- Prix d'une partie SMS réglé dans la console (zł), avec la marge Trooper
  existante ; converti en crédits. Débit sur les crédits du mois du poste,
  puis sur le solde, au moment de l'envoi réussi.

### 5.5 Démonstration et essai

- En démo : aucun envoi, résultat marqué démonstration. Si SMSAPI est coupé
  pour une entreprise réelle, la ligne attend (au plus 3 jours) au lieu de
  passer en démonstration.
  Pendant l'essai : envoi seulement vers le téléphone vérifié du membre.

## 6. Laissé au constructeur

- Les noms exacts des tables et des fonctions ; la mise en page de
  « Contacts SMS » dans le style existant ; le format du lien court.
