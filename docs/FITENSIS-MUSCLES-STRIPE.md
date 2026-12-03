# Fitensis — muscles, machines et paiement de test

Le catalogue PostgreSQL existant est conservé. Le fichier `data/catalogues/machines-salle.json` complète le catalogue au moment de la lecture : 34 fiches, réglages, mouvements, muscles et références. Les identifiants des fiches existantes sont conservés. Les modèles disponibles varient par club. Fitensis n'est pas affilié à Basic-Fit. Les images et MP4 déjà disponibles sont réutilisés ; les ressources tierces sont des liens, pas des copies. Les nouvelles machines dépourvues de média local ne disposent pas encore toutes d'une image ou vidéo intégrée. Les modèles et gestes doivent être vérifiés avant publication.

Sources : https://www.basic-fit.com/fr-fr/zones-dentrainement/musculation-assistee ; https://www.basic-fit.com/fr-fr/zones-dentrainement/level-up-your-strength ; https://uvmcampusrec.com/sports/2023/8/2/selectorized-machine-demo-videos ; https://in.matrixfitness.com/eng/learning/post/go-series-movement-videos. Vidéos directes : Bodykev Coaching (chest press, leg curl), Matrix Fitness (shoulder press, leg extension). Les liens externes ne constituent pas une licence de republication.

## Déploiement

Appliquer le patch depuis la racine du dépôt, après avoir sauvegardé les modifications locales. Sur la VM applicative, depuis `~/fitensis` :

```sh
sudo docker compose --env-file .env.server build gym
sudo docker compose --env-file .env.server run --rm --no-deps gym php bin/console app:migrations:migrate
sudo docker compose --env-file .env.server up -d gym
```

Pas de réimport destructif du catalogue nécessaire pour les guides.

## Paiement Stripe de test

Créer un compte Stripe : https://dashboard.stripe.com/register. Sélectionner le mode test et récupérer une clé `sk_test_...`. Ne jamais la committer. Ajouter dans `.env.server` :

```dotenv
FITENSIS_PRIVATE_BILLING=1
FITENSIS_BILLING_SANDBOX=1
FITENSIS_STRIPE_TEST_SECRET=sk_test_...
FITENSIS_STRIPE_RETURN_ORIGIN=https://votre-domaine.example
# Facultatif : compte Connect de test configuré et éligible
FITENSIS_STRIPE_TEST_COACH_ACCOUNT=acct_...
```

Recréer le conteneur (`docker compose --env-file .env.server up -d --force-recreate gym`). Avec un compte administrateur, ouvrir `/administration/facturation-privee`. Tester un abonnement ou une prestation ; carte Stripe de test `4242 4242 4242 4242`, date future, CVC quelconque. Les essais sont visibles dans le tableau de bord Stripe de test. L'API HTTP Stripe est appelée par le client Symfony existant : aucune nouvelle dépendance Composer requise. Les deux interrupteurs sont désactivés par défaut et les clés live sont rejetées.

Avant production : créer les produits/prix officiels côté Stripe, rattacher les comptes clients et coachs à leurs identifiants Stripe, contrôler les montants côté serveur, gérer les webhooks signés et idempotents, droits d'accès, remboursements, litiges, annulations, facturation et obligations légales. Ne jamais activer un abonnement à partir d'une simple URL de retour. Aucun encaissement réel n'est implémenté dans cette livraison.

Tests : `php tests/exercise-muscles.php`, `php tests/coaching.php`, `php bin/console lint:twig templates`. Les tests SQL et le paiement réel nécessitent un environnement séparé.
