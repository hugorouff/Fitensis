<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use App\Service\CoachCrmReport;

function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo "OK: $label\n";
}

$base = ['feedback' => 'Retour observé', 'factors' => '', 'metric_name' => 'Séances', 'target_value' => '10', 'actual_value' => '8', 'metric_direction' => 'at_least'];
foreach (['positive', 'mixed', 'negative', 'pending'] as $outcome) {
    $result = CoachCrmReport::analyse($base + ['outcome' => $outcome]);
    check($result['title'] !== '' && $result['recommendation'] !== '', $outcome);
    check(str_contains($result['factors'], 'indéterminées'), 'Pas de cause inventée : '.$outcome);
    check(str_contains($result['measurement'], 'non atteint'), 'Comparaison de cible : '.$outcome);
}
check(str_contains(CoachCrmReport::analyse($base + ['outcome' => 'positive'])['measurement'], 'divergent'), 'Retour favorable et objectif non atteint');
$lower = array_replace($base, ['metric_direction' => 'at_most', 'outcome' => 'negative']);
check(str_contains(CoachCrmReport::analyse($lower)['measurement'], 'Objectif chiffré atteint'), 'Objectif à la baisse');
check(str_contains(CoachCrmReport::analyse($lower)['measurement'], 'divergent'), 'Retour négatif et objectif atteint');
