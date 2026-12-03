# Fitensis : coach, suivi corporel et facturation en préparation

## Rôles
- Les comptes existants restent inchangés. Le rôle `coach` existait dans la base.
- Un administrateur crée ou modifie un compte avec le rôle Coach dans `/adherents` (le formulaire public d'inscription reste réservé aux sportifs).
- La connexion redirige les coachs vers `/coach`. Les anciennes fonctions d'administration globale sont réservées à l'administrateur : un coach n'a plus accès au répertoire complet des adhérents.
- Les sportifs ouvrent `/coaching` pour choisir un coach et réserver un créneau entier publié par ce coach. Les horaires sont affichés en Europe/Paris et stockés en UTC. Les créneaux durent entre 15 minutes et 8 heures et sont sur une seule journée.
- La réservation autorise le coach à consulter séances et performances. La permission est révocable, indépendamment de l'annulation d'une réservation. Les mesures corporelles nécessitent un accord séparé, désactivé par défaut.
- Le coach peut attribuer plusieurs exercices à une séance, la modifier ou la retirer tant qu'elle est planifiée et sans performances enregistrées. Les séances du sportif non attribuées par ce coach sont en lecture seule.
- Une réservation confirmée bloque tout le créneau. Le verrou transactionnel et l'index unique partiel protègent les créations simultanées. Les créneaux contigus sont autorisés.

## Migration
Faire une sauvegarde PostgreSQL avant déploiement. La migration `Version20261201000100` ajoute uniquement les tables de coaching et de facturation et une colonne facultative `measurements.muscle_mass`. Elle ne supprime pas les anciennes données. Les anciens poids alimentent également les nouvelles courbes. En développement SQLite, `php bin/console app:setup` met le schéma à jour sans réinitialiser les comptes existants.

VM PostgreSQL (service Compose `gym`, selon la configuration existante) :
```sh
cd ~/fitensis
git pull --ff-only origin main
sudo docker compose --env-file .env.server build gym
sudo docker compose --env-file .env.server run --rm --no-deps gym php bin/console app:migrations:migrate
sudo docker compose --env-file .env.server up -d gym
```
Ne pas exécuter la commande `up` si la migration a échoué. Ne pas utiliser `--force-recreate` systématiquement.

## Facturation (désactivée)
Aucune route publique de paiement, aucun tarif public visible, aucun abonnement obligatoire. Les essais facultatifs sont réservés aux administrateurs et aux commandes CLI. Les anciens écrans de registre des encaissements sont masqués et leurs routes bloquées temporairement. Les historiques existants restent en base. Les tables `fitensis_billing_settings`, `fitensis_subscriptions`, `coach_billing_profiles` et `coach_billing_orders` préparent les données nécessaires aux futurs abonnements et paiements de coaching.

La commande `app:billing:sandbox` prépare un abonnement mensuel Stripe Checkout ou un paiement Stripe Connect avec commission. Elle ne contacte pas Stripe par défaut. Exemple fictif :
```sh
php bin/console app:billing:sandbox --type=coaching --amount-cents=3000 --commission-bps=300
```
Ce test n'enregistre aucun prix commercial. 300 points de base représentent 3 %. Aucun taux ni prix n'est défini par défaut. Le net indiqué est avant les frais du prestataire, taxes et éventuels remboursements.

L'option `--create` exige `FITENSIS_BILLING_SANDBOX=1`, une clé `FITENSIS_STRIPE_TEST_SECRET` commençant par `sk_test_`, et `--return-url` (origine HTTPS). Pour un coaching, `--coach-account=acct_...` doit désigner un compte connecté de test. Ne pas renseigner ces variables en production. Une clé réelle est systématiquement refusée. Aucune session de test n'est reliée à un abonnement ou une réservation effective.

Avant activation commerciale : finaliser l'onboarding des coachs (Stripe Connect et vérifications), les prix et taux, les webhooks signés/idempotents, la réservation temporaire durant le paiement, l'annulation/remboursement, les factures, la gestion des abonnements et impayés, la fiscalité et les tests bout en bout. Le module actuel n'est pas un système de collecte prêt pour la production.

## Validation
```sh
php tests/coaching.php
php bin/console lint:twig templates/coaching
php bin/console lint:container
```
Le test utilise des données fictives et un client Stripe simulé, sans appel externe. Si PDO SQLite est installé, il crée une base temporaire indépendante pour vérifier la migration et l'unicité de la réservation. Tester ensuite sur une instance de préproduction PostgreSQL avec un coach, deux sportifs, un créneau de 08:00 à 10:00, et des demandes simultanées. Vérifier également l'isolement des données, la révocation des autorisations, les séances attribuées et la conservation des anciennes mesures.

Les coachs conservent tous les outils personnels des sportifs, mais ne peuvent pas réserver un nouveau coaching. Le menu Espace coach ouvre leurs fonctions professionnelles. Une réservation personnelle et une disponibilité professionnelle ne peuvent pas se chevaucher ; un coach ne peut pas se réserver lui-même. Les accès administrateur et les autorisations de suivi restent distincts.

Migration Version20261201000200 : capacité par séance (1 pour les anciennes), titre, lieu et description. Les réservations sont sérialisées par le verrou existant, avec index unique par sportif et séance. Une plage peut être découpée en séances de 15 à 480 minutes, avec pause. Les places sont libérées individuellement. Les tarifs restent masqués.

Voir [la configuration détaillée des muscles, des alternatives et de Stripe](FITENSIS-MUSCLES-STRIPE.md).
