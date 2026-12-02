# Fitensis — CRM premier entretien

Archive cumulative de la mise à jour CRM, bilans et facturation privée du 1er décembre. Prérequis : mise à jour invitations/espaces coach installée. Sauvegarder la base et vérifier les différences Git avant de publier.

## Parcours
Coaching > CRM — Premiers entretiens > ajouter un prospect ou enregistrer une fiche existante > Premier entretien. Le formulaire accepte les prospects sans compte. Un résultat favorable ne crée pas automatiquement une relation de coaching : l'invitation et son acceptation restent nécessaires. Le document est privé, téléchargeable en HTML et imprimable en PDF avec Ctrl+P. Les anciens bilans restent accessibles séparément.

## Migration
Version20261202000100 crée coach_crm_interviews sans écraser les bilans existants. La commande app:setup utilise également CoachingSchema::install. Exécuter app:migrations:migrate avant de démarrer la nouvelle image en production. Vérifier la présence de la version 008 du CRM par son identifiant exact Version20261202000100.

## Confidentialité
Le contrôleur exige le rôle coach, vérifie la propriété du contact à chaque accès, et contrôle le CSRF à la création et à la suppression. Les mesures corporelles sont facultatives et ignorées sans attestation d'accord explicite. L'attestation du coach ne remplace pas un dispositif de recueil et de gestion du consentement par le sportif. Ne pas saisir de données médicales ; définir une durée de conservation et une procédure de retrait. Les documents ne sont pas envoyés automatiquement par mail. Les fichiers téléchargés sont sous la responsabilité du coach.

## Tests
php tests/crm-interview.php : cinq tests de règles d'analyse. Syntaxe PHP et parsing Twig vérifiés, rendu du document et échappement HTML testés avec données fictives. Migration PostgreSQL, parcours complet authentifié et accès entre deux coachs à valider sur la VM. L'analyse est locale, indicative et n'établit pas de causalité. Aucun paiement activé.
