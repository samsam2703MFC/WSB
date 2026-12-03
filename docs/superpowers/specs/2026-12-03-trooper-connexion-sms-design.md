# Trooper : toutes les connexions par code SMS

Demande du PDG (03/12/2026) : « tout les accès se font par SMS ». La console
Trooper entre déjà par un code SMS (entrée générale WSB). L'espace client
(`/trooper/`) entre aujourd'hui par un lien envoyé par e-mail ; il passe au code
par SMS, pour tous ses membres.

## Intention

Une seule façon d'entrer, la même partout : son numéro de portable, puis un
code de 6 chiffres reçu par SMS. Plus de lien de connexion par e-mail.

## Approches envisagées

1. **Code SMS par le compte SMSAPI de la boutique trooper-agents** (celui des
   campagnes, réglé dans la console, Ustawienia). L'espace client garde ses
   membres et envoie lui-même le code. Retenu : simple, les membres restent
   dans la base de la boutique, et le siège ne devient pas un relais capable
   d'envoyer des SMS à n'importe quel numéro.
2. Passer par l'entrée générale WSB du siège (les listes de comptes par
   sklep) : écarté, la liste est tenue à la main, alors que les membres d'un
   espace client se créent tout seuls (essai, invitations).
3. Attendre Twilio (livraison 2 du commercial) : écarté, la demande est
   immédiate ; le code pourra passer par Twilio plus tard sans changer les
   écrans.

## Ce qui change

- **Le numéro de portable** devient l'identifiant de connexion de chaque
  membre (`wsm_ai_membres.telephone`, au format +48…, vérifié par un code
  avant d'être enregistré). L'e-mail reste : factures, alertes, invitations.
- **Connexion** : numéro → code de 6 chiffres par SMS, valable 5 minutes,
  5 essais ; au plus 3 codes par numéro par quart d'heure, 10 par adresse IP
  par heure, 20 essais par IP par quart d'heure (les mêmes limites que la
  console). Même réponse que le numéro soit connu ou non. Un numéro membre de
  plusieurs entreprises choisit ensuite son espace.
- **Essai** : le formulaire demande aussi le portable ; l'espace s'ouvre avec
  le code reçu par SMS (au lieu du lien de vérification par e-mail).
- **Invitation** (équipe, franchisé) : toujours envoyée par e-mail ; en
  l'acceptant, la personne saisit son portable et le code, puis entre.
- **Membres existants** (sans numéro) : le lien par e-mail marche encore, mais
  il mène seulement à l'écran « Ajoutez votre portable » (numéro + code), sans
  rien ouvrir d'autre. Une fois le numéro vérifié, le lien par e-mail ne
  connecte plus ce membre.
- **Changer de numéro** : le membre le change lui-même (code sur le nouveau
  numéro) ; un admin peut effacer le numéro d'un membre de son entreprise (le
  membre repasse par « Ajoutez votre portable ») ; le propriétaire qui a perdu
  son téléphone passe par l'équipe Trooper (console, fiche de l'entreprise).
- **SMS** : dans la langue du membre, sans accents (« Trooper : votre code
  123456, valable 5 min »), payés par Trooper, jamais sur le solde du client.
- **Sécurité de repli** : si le compte SMSAPI de trooper-agents n'est pas
  réglé, l'espace client garde le lien par e-mail et la console affiche une
  alerte ; personne n'est enfermé dehors.

## Non-objectifs

- Pas de mot de passe, pas d'application d'authentification.
- La console Trooper ne change pas (déjà par SMS).
- Pas de Twilio dans cette livraison.

## Contraintes

4 langues (fr, pl, en, nl), pas de « — », un seul bouton jaune par page,
console en polonais, audit de mise en page propre, CSRF sur chaque formulaire.

## Laissé au constructeur

La durée de la session reste celle d'aujourd'hui ; le stockage des codes
(haché, comme la console) ; l'écran de choix d'entreprise.
