# Fitensis — CRM, bilans et facturation privee

Appliquer apres les invitations coach (migration 00500). Cette archive inclut le CRM (00600) et les bilans (00700). Les migrations precedentes sont conservees. Sauvegarder PostgreSQL avant de migrer. Ne pas lancer app:setup contre la base de production.

## CRM
Dans Coaching > CRM, enregistrer une fiche (meme pour un sportif deja accompagne), puis choisir Bilans et documents. Le formulaire couvre objectifs, actions, retour positif/mitige/negatif/absent, facteurs declares et actions de suivi. Un indicateur numerique facultatif permet de comparer cible et resultat. Les analyses sont des regles locales, pas un diagnostic ni une preuve de cause. Le document HTML peut etre telecharge ou imprime en PDF via Ctrl+P. Aucun envoi automatique a un tiers. Les notes CRM et bilans restent accessibles au coach proprietaire. Les bilans contiennent des informations personnelles : limiter la saisie et ne les partager qu'avec autorisation. La suppression d'une fiche contenant des bilans est bloquee pour eviter une perte accidentelle.

## Facturation
La route /administration/facturation-privee est fermee par defaut (404). Ne pas definir FITENSIS_PRIVATE_BILLING=1 en production actuellement. Cette page preparatoire ne peut etre ouverte qu'a un administrateur authentifie si la variable est explicitement transmise au conteneur. Aucune navigation publique, aucun formulaire de carte, aucun paiement reel, aucune activation d'abonnement. Le service Stripe de test est disponible en CLI et, uniquement après activation explicite de la sandbox, dans cette page privée réservée aux administrateurs. Avant activation commerciale : reauthentification forte/MFA, autorisations fines, verification des signatures et de l'idempotence des webhooks, controle des montants cote serveur, tests d'integration, politique de confidentialite et audit de securite. Ne jamais mettre une cle de production dans le depot ou l'image. Le .dockerignore exclut les fichiers d'environnement serveur et locaux ; si une ancienne image a embarque des secrets, les faire tourner et traiter les anciennes images.

## Navigation
Le selecteur Personnel / Coaching est style dans workspace.css, charge par les pages autonomes et le layout commun. La version d'asset est incrémentée. Aide reste avant la deconnexion.

## Tests
php tests/crm-report.php
php bin/console lint:twig templates/ --env=prod
php bin/console lint:container --env=prod

Verifier sur deux comptes coach distincts que les liens de bilans de l'autre compte renvoient 404. Tester les quatre types de retour, l'impression, et la route de facturation desactivee pour tous les roles. Les migrations reelles et le rendu sur la VM restent a tester.
