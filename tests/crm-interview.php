<?php

declare(strict_types=1);

require __DIR__.'/../src/Service/CoachInitialInterview.php';

use App\Service\CoachInitialInterview;

$data = ['reasons' => '', 'goals' => [], 'motivation' => '3', 'sessions' => '2', 'constraints' => 'Horaires variables'];
foreach (CoachInitialInterview::OUTCOMES as $key => $label) {
    $analysis = CoachInitialInterview::analyse($data, $key);
    if ($analysis['title'] !== $label || count($analysis['recommendations']) !== 5 || !str_contains($analysis['evidence'], 'inconnues')) {
        throw new RuntimeException('Analyse incorrecte : '.$key);
    }
}
$data['reasons'] = 'Horaires incompatibles';
if (CoachInitialInterview::analyse($data, 'negative')['evidence'] !== $data['reasons']) {
    throw new RuntimeException('Motif non conservé.');
}
echo "5 tests d'analyse réussis.\n";
