# Disponibilites et seances de coaching

Mise a jour pour la version contenant le coaching collectif et le calendrier corrige (commit de reference 3db9954). Sauvegarder la base avant migration.

- Une presence a la salle (coach_availabilities) couvre une journee locale, sans decoupage automatique. Le coach choisit les durees permises (30 a 180 minutes), les types et la capacite collective.
- Un sportif selectionne un horaire libre parmi les choix proposes par pas de 15 minutes depuis le debut de la presence. Le serveur controle a nouveau le role, le consentement, les horaires, la duree, le chevauchement et le type. Une seance reelle (coach_slots) est creee a la reservation.
- Pour rejoindre une seance collective deja creee, utiliser la section Seances existantes a rejoindre. Tous les participants ont les memes heures pour cette seance. Le verrou PostgreSQL existant serialise les ecritures; le dernier participant qui annule libere la plage. Une seance individuelle ne peut pas accueillir un second participant.
- Les anciens creneaux restent des seances fixes, avec reservations et identifiants conserves. Les anciens creneaux inutilises peuvent etre retires par le coach pour publier une presence flexible. Pas de conversion destructive.
- Le coach conserve les fonctions sportives personnelles, ne peut pas reserver un autre coach. Paiements inchanges et masques.
- Migration PostgreSQL Version20261201000300: nouvelle table coach_availabilities et colonne nullable coach_slots.availability_id. En SQLite, app:setup applique le schema local.
- Tests effectues: syntaxe PHP, lint Twig, conteneur Symfony, routes, calcul des choix, rendu Twig strict avec donnees fictives. PDO SQLite et PostgreSQL indisponibles dans l'environnement de test: valider les reservations reelles et concurrentes sur une base de test avant usage.
