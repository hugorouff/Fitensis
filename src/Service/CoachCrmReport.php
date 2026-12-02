<?php

declare(strict_types=1);

namespace App\Service;

final class CoachCrmReport
{
    public static function install(GymStore $store): void
    {
        $store->db()->executeStatement("CREATE TABLE IF NOT EXISTS coach_crm_reports (
            id VARCHAR(32) PRIMARY KEY,
            contact_id VARCHAR(32) NOT NULL REFERENCES coach_crm_contacts(id) ON DELETE CASCADE,
            created_at TEXT NOT NULL,
            objective TEXT NOT NULL,
            actions TEXT NOT NULL,
            feedback TEXT NOT NULL,
            outcome VARCHAR(12) NOT NULL CHECK(outcome IN ('positive','mixed','negative','pending')),
            factors TEXT NOT NULL,
            next_steps TEXT NOT NULL,
            metric_name TEXT NOT NULL DEFAULT '',
            target_value TEXT NOT NULL DEFAULT '',
            actual_value TEXT NOT NULL DEFAULT '',
            metric_direction VARCHAR(10) NOT NULL DEFAULT 'at_least' CHECK(metric_direction IN ('at_least','at_most'))
        )");
        $store->db()->executeStatement('CREATE INDEX IF NOT EXISTS coach_crm_reports_contact ON coach_crm_reports(contact_id, created_at)');
    }

    public static function analyse(array $report): array
    {
        $result = match ($report['outcome']) {
            'positive' => ['Retour favorable', 'Le retour déclaré est favorable. Identifier les actions qui ont été utiles selon le sportif et vérifier si le résultat se maintient.', 'Conserver les actions utiles, fixer un prochain objectif mesurable et programmer un suivi.'],
            'mixed' => ['Retour mitigé', 'Le retour déclaré est partiel. Comparer les résultats attendus et observés, puis distinguer ce qui a fonctionné de ce qui reste à améliorer.', 'Demander un retour précis, adapter un élément du programme ou du suivi et mesurer à nouveau.'],
            'negative' => ['Retour défavorable', 'Le retour déclaré ne correspond pas aux attentes. Vérifier les objectifs, les actions réalisées et les obstacles signalés avant d’attribuer une cause.', 'Échanger avec le sportif, convenir d’une adaptation réaliste et fixer une date de réévaluation.'],
            default => ['Retour non reçu', 'Aucun résultat ne peut être conclu sans retour. Une absence de réponse ne prouve pas un échec.', 'Relancer le contact et recueillir des faits observables avant de conclure.'],
        };
        $measurement = 'Aucun indicateur chiffré complet renseigné.';
        if (($report['metric_name'] ?? '') !== '' && is_numeric($report['target_value'] ?? null) && is_numeric($report['actual_value'] ?? null)) {
            $target = (float) $report['target_value'];
            $actual = (float) $report['actual_value'];
            $difference = $actual - $target;
            $reached = ($report['metric_direction'] ?? 'at_least') === 'at_most' ? $actual <= $target : $actual >= $target;
            $measurement = sprintf('%s : cible %s, résultat %s, écart %s. %s', $report['metric_name'], $report['target_value'], $report['actual_value'], number_format($difference, 2, ',', ' '), $reached ? 'Objectif chiffré atteint.' : 'Objectif chiffré non atteint.');
            if (($report['outcome'] === 'positive' && !$reached) || ($report['outcome'] === 'negative' && $reached)) {
                $measurement .= ' Le retour déclaré et le résultat chiffré divergent : clarifier les attentes et les critères de réussite.';
            }
        }
        return [
            'measurement' => $measurement,
            'title' => $result[0],
            'summary' => $result[1],
            'evidence' => trim($report['feedback']) !== '' ? $report['feedback'] : 'Aucun retour détaillé renseigné.',
            'factors' => trim($report['factors']) !== '' ? $report['factors'] : 'Aucun facteur documenté. Les causes restent indéterminées.',
            'recommendation' => $result[2],
        ];
    }
}
