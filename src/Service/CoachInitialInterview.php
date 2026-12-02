<?php

declare(strict_types=1);

namespace App\Service;

final class CoachInitialInterview
{
    public const OUTCOMES = [
        'positive' => 'Intéressé',
        'mixed' => 'En réflexion',
        'negative' => 'Non intéressé',
        'pending' => 'En attente de réponse',
    ];

    public const GOALS = ['Prise de masse', 'Perte de poids', 'Renforcement musculaire', 'Force', 'Endurance', 'Remise en forme', 'Mobilité', 'Bien-être'];
    public const MUSCLES = ['Pectoraux', 'Dos', 'Épaules', 'Biceps', 'Triceps', 'Abdominaux', 'Jambes', 'Fessiers', 'Mollets', 'Tout le corps'];
    public const LEVELS = ['Débutant', 'Intermédiaire', 'Confirmé', 'Non renseigné'];
    public const DURATIONS = [30, 45, 60, 90, 120, 150, 180];

    public static function install(GymStore $store): void
    {
        $store->db()->executeStatement('CREATE TABLE IF NOT EXISTS coach_crm_interviews (
            id VARCHAR(32) PRIMARY KEY,
            contact_id VARCHAR(32) NOT NULL REFERENCES coach_crm_contacts(id) ON DELETE CASCADE,
            created_at TEXT NOT NULL,
            interview_date TEXT NOT NULL,
            outcome VARCHAR(12) NOT NULL,
            details TEXT NOT NULL
        )');
        $store->db()->executeStatement('CREATE INDEX IF NOT EXISTS coach_crm_interviews_contact ON coach_crm_interviews(contact_id, created_at)');
    }

    public static function analyse(array $data, string $outcome): array
    {
        $summary = match ($outcome) {
            'positive' => 'Le sportif se déclare intéressé. Confirmer les conditions et les objectifs avant de commencer.',
            'mixed' => 'Le sportif est en réflexion. Clarifier ses interrogations sans pression.',
            'negative' => 'Le sportif ne souhaite pas poursuivre. Respecter sa décision et examiner uniquement les motifs exprimés.',
            default => 'La décision reste inconnue. Une absence de réponse ne constitue pas un refus.',
        };
        $recommendations = [];
        $recommendations[] = match ($outcome) {
            'positive' => 'Préparer un programme progressif et convenir d’un premier rendez-vous.',
            'mixed' => 'Proposer un échange sur les conditions qui restent à clarifier.',
            'negative' => 'Ne pas relancer sans accord ; conserver uniquement les informations nécessaires.',
            default => 'Prévoir une relance raisonnable si le contact l’accepte.',
        };
        if (($data['motivation'] ?? '') !== '' && (int) $data['motivation'] <= 4) {
            $recommendations[] = 'Motivation déclarée faible : discuter des préférences et proposer des objectifs accessibles.';
        }
        if (($data['sessions'] ?? '') !== '' && (int) $data['sessions'] <= 2) {
            $recommendations[] = 'Fréquence souhaitée limitée : adapter le programme aux disponibilités déclarées.';
        }
        if (($data['constraints'] ?? '') !== '') {
            $recommendations[] = 'Examiner les contraintes déclarées avec le sportif avant de définir les exercices.';
        }
        if (($data['goals'] ?? []) === []) {
            $recommendations[] = 'Clarifier les objectifs avant de proposer un programme.';
        }
        return [
            'title' => self::OUTCOMES[$outcome],
            'summary' => $summary,
            'evidence' => $data['reasons'] ?: 'Aucun motif exprimé renseigné : les causes restent inconnues.',
            'recommendations' => $recommendations,
        ];
    }
}
