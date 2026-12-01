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

    public static function overlaps(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
    {
        return $aStart < $bEnd && $aEnd > $bStart;
    }
}
