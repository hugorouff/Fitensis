# Objectifs de coaching

Cette mise à jour s'applique après la correction du parcours de réservation. Elle ajoute les préférences individuelles aux réservations et un thème musculaire collectif facultatif aux disponibilités et aux séances. Les anciennes lignes restent valides grâce aux valeurs par défaut.

La migration `Version20261201000400` doit être appliquée avant le démarrage de la nouvelle image. Les réservations individuelles et collectives utilisent les mêmes contrôles transactionnels qu'avant. Les notes personnelles ne sont pas incluses dans le calendrier public ; elles sont visibles au coach associé à la réservation. L'accès à la préparation d'un programme reste soumis à l'autorisation du sportif.

Le bouton de préparation préremplit le formulaire existant (horaires, durée, muscles, objectif et niveau dans les consignes). Le coach choisit les exercices et valide lui-même l'attribution. Les suggestions du catalogue filtrent selon les groupes cochés ; pour plusieurs groupes la recherche est limitée aux 500 premiers résultats du catalogue. Le thème collectif est fixé lors de la publication d'une disponibilité ; il est repris pour les nouvelles séances collectives de cette disponibilité. Le temps de repos reste géré par les outils existants et n'est pas ajouté comme champ structuré à chaque exercice dans cette mise à jour.

Tests : `php tests/coaching-preferences.php`, `php tests/coaching-availability.php`, `php bin/console lint:twig templates/coaching/`. Une validation PostgreSQL et un test de bout en bout avec deux comptes restent nécessaires.
