<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

use App\Controller\CoachingController;
use App\Service\GymStore;
use App\Service\Nutrition;
use Symfony\Component\HttpFoundation\Request;

$store = (new ReflectionClass(GymStore::class))->newInstanceWithoutConstructor();
$controller = new CoachingController($store, new Nutrition(dirname(__DIR__)));
$method = new ReflectionMethod($controller, 'preferences');
$valid = ['requested_muscles' => ['chest', 'triceps', 'chest'], 'goal' => 'muscle', 'sport_level' => 'beginner', 'member_notes' => 'Préférences'];
$result = $method->invoke($controller, new Request([], $valid));
if (json_decode($result['requested_muscles'], true) !== ['chest', 'triceps'] || $result['goal'] !== 'muscle') {
    throw new RuntimeException('Préférences incorrectes.');
}
foreach ([['requested_muscles' => []], ['requested_muscles' => ['invalid']], ['goal' => 'invalid'], ['sport_level' => 'invalid'], ['member_notes' => str_repeat('a', 2001)]] as $invalid) {
    try {
        $method->invoke($controller, new Request([], array_replace($valid, $invalid)));
        throw new RuntimeException('Une valeur invalide a été acceptée.');
    } catch (InvalidArgumentException $expected) {
        // Expected server-side rejection.
    }
}
echo "OK : préférences valides, dédoublonnage et cinq entrées invalides rejetées.\n";
