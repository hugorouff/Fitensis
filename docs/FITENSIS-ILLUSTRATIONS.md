# Illustrations Fitensis

Le catalogue standard affiche exclusivement les couples JPG/MP4 illustres deja references dans data/demonstrations/index.json. Les exercices personnalises conservent leurs medias. Aucun lien YouTube ni photo externe n'est utilise pour remplacer un dessin manquant. Les fiches sans couple complet conservent leurs consignes et affichent un message explicite.

Etat de livraison : 85 associations existantes, dont 11 des 34 fiches machines. Les 23 autres ne sont pas livrees avec de nouveaux medias. Le telechargement externe etait indisponible pendant la preparation. Aucun mouvement de substitution n'a ete invente.

## Import complementaire (sur un poste avec Git, Python 3 et FFmpeg)

    git clone https://github.com/everkinetic/data.git everkinetic-data
    python scripts/import-everkinetic.py everkinetic-data

Le script traite quatre correspondances ciblees, et ignore les entrees sans deux PNG publies. Il produit une image JPG et une video MP4 de six secondes alternant deux poses, pas une animation continue. Verifier visuellement les dessins et les modeles de machine avant publication. Les illustrations adaptees Everkinetic restent sous CC BY-SA 4.0, avec attribution dans la fiche. Les autres mouvements necessitent des dessins originaux ou une source reutilisable et verifiee.

## Serveur PostgreSQL

Apres versionnement des nouveaux fichiers et reconstruction de l'image Docker :

    sudo docker compose --env-file .env.server run --rm --no-deps gym php bin/console app:migrations:migrate
    sudo docker compose --env-file .env.server run --rm --no-deps gym php bin/console app:exercices:importer-illustrations
    sudo docker compose --env-file .env.server up -d gym

La nouvelle commande est relancable et ne supprime pas les anciens medias. Aucun changement de paiement.
