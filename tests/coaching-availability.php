<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/Service/CoachCalendar.php';
use App\Service\CoachCalendar;
function verify(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException($label);
    echo 'OK: '.$label.PHP_EOL;
}
$a = CoachCalendar::utc('2026-12-02T08:00');
$b = CoachCalendar::utc('2026-12-02T18:00');
$now = strtotime('2026-12-01 12:00:00 UTC');
$busy = [['starts_at' => CoachCalendar::utc('2026-12-02T09:00'), 'ends_at' => CoachCalendar::utc('2026-12-02T11:00')]];
$options = CoachCalendar::choices($a, $b, [30, 60, 120], $busy, $now);
$values = array_column($options, 'value');
verify(in_array('2026-12-02T08:00|60', $values, true), 'seance avant un rendez-vous');
verify(!in_array('2026-12-02T08:00|120', $values, true), 'chevauchement bloque');
verify(!in_array('2026-12-02T09:30|30', $values, true), 'debut pendant une seance bloque');
verify(in_array('2026-12-02T11:00|120', $values, true), 'seance apres rendez-vous');
verify(!in_array('2026-12-02T17:00|120', $values, true), 'seance hors presence bloquee');
verify(in_array('2026-12-02T17:30|30', $values, true), 'fin exacte de la presence permise');
verify(in_array('2026-12-02T09:30|120', array_column(CoachCalendar::choices($a, $b, [120], [], $now), 'value'), true), 'annulation libere intervalle');
verify(CoachCalendar::choices($a, $b, [120], [], strtotime('2026-12-02 18:00 UTC')) === [], 'presence passee indisponible');
verify(CoachCalendar::choices($a, $b, [45], [], $now) === [], 'duree non autorisee ignoree');

verify(CoachCalendar::frenchTime('2026-12-02 07:30:00') === '08 h 30', 'heure de Paris en hiver');
verify(CoachCalendar::frenchTime('2026-07-02 07:30:00') === '09 h 30', 'heure de Paris en ete');
verify(CoachCalendar::durationLabel(120) === '2 h', 'duree en francais');
verify(CoachCalendar::durationLabel(90) === '1 h 30 min', 'duree mixte en francais');
$firstBooking = [['starts_at' => CoachCalendar::utc('2026-12-02T08:00'), 'ends_at' => CoachCalendar::utc('2026-12-02T10:00')]];
$remaining = array_column(CoachCalendar::choices($a, $b, [120], $firstBooking, $now), 'value');
verify(in_array('2026-12-02T10:00|120', $remaining, true), 'deuxieme seance le meme jour');
verify(!in_array('2026-12-02T09:00|120', $remaining, true), 'seance simultanee interdite');
$firstBooking[] = ['starts_at' => CoachCalendar::utc('2026-12-02T10:00'), 'ends_at' => CoachCalendar::utc('2026-12-02T12:00')];
verify(in_array('2026-12-02T12:00|120', array_column(CoachCalendar::choices($a, $b, [120], $firstBooking, $now), 'value'), true), 'troisieme seance le meme jour');
