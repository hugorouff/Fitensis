<?php

declare(strict_types=1);

namespace App\Service;

final class CoachCalendar
{
    public static function paris(): \DateTimeZone { return new \DateTimeZone('Europe/Paris'); }

    public static function utc(string $raw): string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, self::paris());
        if (!$date || $date->format('Y-m-d\TH:i') !== $raw) {
            throw new \InvalidArgumentException('Date ou heure invalide.');
        }
        // A local time during the autumn change of time can occur twice.
        foreach ([-3600, 3600] as $shift) {
            $other = $date->setTimestamp($date->getTimestamp() + $shift);
            if ($other->format('Y-m-d\TH:i') === $raw) {
                throw new \InvalidArgumentException('Choisis une heure non ambiguë lors du changement d’heure.');
            }
        }
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function week(string $raw): array
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw, self::paris());
        if (!$date || $date->format('Y-m-d') !== $raw) $date = new \DateTimeImmutable('today', self::paris());
        $start = $date->modify('monday this week');
        $end = $start->modify('+7 days');
        $days = [];
        for ($i=0; $i<7; $i++) $days[] = $start->modify('+'.$i.' days');
        $utc = new \DateTimeZone('UTC');
        return ['start'=>$start, 'prev'=>$start->modify('-7 days'), 'next'=>$end, 'days'=>$days,
            'from'=>$start->setTimezone($utc)->format('Y-m-d H:i:s'), 'until'=>$end->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    /** Split a single local-day availability into non-overlapping UTC sessions. */
    public static function split(string $start, string $end, int $minutes, int $pause): array
    {
        $a = strtotime(self::utc($start).' UTC'); $b = strtotime(self::utc($end).' UTC');
        if (substr($start,0,10) !== substr($end,0,10) || $b-$a < 900 || $b-$a > 86400 || $minutes < 15 || $minutes > 480 || $pause < 0 || $pause > 120 || $minutes*60 > $b-$a) throw new \InvalidArgumentException('Vérifie la plage, la durée (15 min à 8 h) et la pause (0 à 120 min).');
        $slots=[];
        for ($t=$a; $t+$minutes*60<=$b; $t+=($minutes+$pause)*60) $slots[]=[gmdate('Y-m-d H:i:s',$t),gmdate('Y-m-d H:i:s',$t+$minutes*60)];
        return $slots;
    }

    public static function overlaps(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
    {
        return $aStart < $bEnd && $aEnd > $bStart;
    }
}
