<?php

declare(strict_types=1);

namespace App\Service;

final class CoachCalendar
{
    public static function paris(): \DateTimeZone
    {
        return new \DateTimeZone('Europe/Paris');
    }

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
        for ($i = 0; $i < 7; $i++) $days[] = $start->modify('+'.$i.' days');
        $utc = new \DateTimeZone('UTC');
        return ['start' => $start, 'prev' => $start->modify('-7 days'), 'next' => $end, 'days' => $days,
            'from' => $start->setTimezone($utc)->format('Y-m-d H:i:s'), 'until' => $end->setTimezone($utc)->format('Y-m-d H:i:s')];
    }

    /** Split a single local-day availability into non-overlapping UTC sessions. */
    public static function split(string $start, string $end, int $minutes, int $pause): array
    {
        $a = strtotime(self::utc($start).' UTC');
        $b = strtotime(self::utc($end).' UTC');
        if (substr($start, 0, 10) !== substr($end, 0, 10) || $b-$a < 900 || $b-$a > 86400 || $minutes < 15 || $minutes > 480 || $pause < 0 || $pause > 120 || $minutes*60 > $b-$a) throw new \InvalidArgumentException('Vérifie la plage, la durée (15 min à 8 h) et la pause (0 à 120 min).');
        $slots = [];
        for ($t = $a; $t+$minutes*60 <= $b; $t += ($minutes+$pause)*60) $slots[] = [gmdate('Y-m-d H:i:s', $t), gmdate('Y-m-d H:i:s', $t+$minutes*60)];
        return $slots;
    }

    /** Generate free choices for a presence. Existing collective sessions are joined separately. */
    public static function choices(string $starts, string $ends, array $durations, array $busy, int $now): array
    {
        $options = [];
        $start = strtotime($starts.' UTC');
        $end = strtotime($ends.' UTC');
        for ($t = $start;$t < $end;$t += 900) {
            if ($t <= $now) continue;
            $from = gmdate('Y-m-d H:i:s', $t);
            foreach ($durations as $duration) {
                if (!in_array($duration, [30, 60, 90, 120, 150, 180], true) || $t+$duration*60 > $end) continue;
                $to = gmdate('Y-m-d H:i:s', $t+$duration*60);
                $free = true;
                foreach ($busy as $b) if (self::overlaps($from, $to, $b['starts_at'], $b['ends_at'])) {
                    $free = false;
                    break;
                }
                if (!$free) continue;
                $local = (new \DateTimeImmutable($from, new \DateTimeZone('UTC')))->setTimezone(self::paris())->format('Y-m-d\TH:i');
                try {
                    if (self::utc($local) !== $from) continue;
                } catch (\InvalidArgumentException) {
                    continue;
                }
                $options[] = ['value' => $local.'|'.$duration, 'label' => self::frenchTime($from).' – '.self::frenchTime($to).' ('.self::durationLabel($duration).')'];
            }
        }
        return $options;
    }

    public static function frenchTime(string $utc): string
    {
        return (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))
            ->setTimezone(self::paris())
            ->format('H \h i');
    }

    public static function durationLabel(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;
        if ($hours === 0) {
            return $remaining.' min';
        }
        return $hours.' h'.($remaining ? ' '.$remaining.' min' : '');
    }

    public static function overlaps(string $aStart, string $aEnd, string $bStart, string $bEnd): bool
    {
        return $aStart < $bEnd && $aEnd > $bStart;
    }
}
