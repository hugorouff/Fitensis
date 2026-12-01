# Fitensis — invitations et espaces coach

Cette archive est une mise a jour de la version contenant les disponibilites flexibles, les preferences de reservation et la migration 00400. Elle inclut aussi les fichiers de migration 00400 corriges. Sauvegarder les sources et PostgreSQL avant de remplacer les fichiers.

## Migration et deploiement

- En local SQLite : `php bin/console app:setup` (ne pas utiliser cette commande sur PostgreSQL de production).
- En production PostgreSQL : construire l'image, executer `php bin/console app:migrations:migrate` dans un conteneur temporaire, puis demarrer la nouvelle image. Verifier `Version20261201000500`. La migration est additive et conserve les accompagnements et les reservations existants.
- Reutiliser la configuration Brevo du compte Datensis Safe : adresse `noreply@datensis.com`, cle API dans `.env.server` sur la VM uniquement.

Ajouter dans `.env.server` :

```dotenv
FITENSIS_BREVO_API_KEY=REMPLACER_PAR_LA_CLE_API_BREVO
FITENSIS_MAIL_FROM=noreply@datensis.com
```

Dans le service `gym` du fichier Compose effectivement utilise sur la VM, ajouter ces deux variables dans le bloc `environment` existant (syntaxe mapping, adapter si liste) :

```yaml
environment:
  FITENSIS_BREVO_API_KEY: "${FITENSIS_BREVO_API_KEY:-}"
  FITENSIS_MAIL_FROM: "${FITENSIS_MAIL_FROM:-noreply@datensis.com}"
```

Conserver toutes les autres variables du service. Ne pas committer `.env.server` ni afficher la cle. L'API HTTPS Brevo est appelee directement via le client HTTP Symfony deja installe, pas via Symfony Mailer. Le domaine de l'invitation est fixe a `https://fitensis.datensis.io`. Autoriser l'IP de sortie de Fitensis dans Brevo si necessaire. Le service Brevo peut accepter un message sans garantir sa livraison finale.

## Parcours

- Coach > Coaching > Invitations : saisir l'adresse, personnaliser le message, envoyer. Un nouvel envoi invalide l'ancienne invitation en attente. Limite de 10 creations par heure et par coach. Invitation valable 7 jours, jeton aleatoire stocke sous forme de hash.
- Le destinataire ouvre le mail, s'inscrit en Sportif avec l'adresse invitee ou se connecte, puis donne explicitement son accord. L'ouverture du lien ne suffit pas a accepter. Un autre compte ne peut pas accepter.
- Seuls les coachs autorises apparaissent dans le calendrier du sportif. Les nouvelles reservations sont verifiees cote serveur. Un ancien rendez-vous confirme a venir reste accessible pour permettre son annulation, meme en l'absence de relation active. Les relations d'accompagnement existantes restent autorisees. Les mesures corporelles sont privees par defaut.
- Le coach dispose de deux espaces : Personnel (fonctionnalites sportives) et Coaching (calendrier, disponibilites, sportifs, invitations). Depuis la fiche du sportif il peut preparer ses seances et consulter son evolution. Chaque partie peut terminer la relation, ce qui retire l'acces de suivi et empeche les nouvelles reservations avec ce coach sans supprimer les reservations passees ou a venir.
- Facturation non activee.

## Verification

Tester avec deux comptes distincts et une adresse de test controlee. Verifier l'acceptation apres inscription et connexion, le refus sur un autre compte, la revocation, l'expiration, le masquage de Coaching chez un sportif sans accompagnement, l'interdiction de reserver un coach non autorise, et les deux espaces du coach. Lancer les tests sur une base de test avant production. Les sessions, la livraison Brevo et les transactions PostgreSQL doivent etre valides sur le serveur.
