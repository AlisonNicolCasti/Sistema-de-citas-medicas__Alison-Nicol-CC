<?php

namespace App\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;

class BookingRules
{
    public static function overlaps(DateTimeInterface $start, DateTimeInterface $end, DateTimeInterface $otherStart, DateTimeInterface $otherEnd): bool
    {
        return $start < $otherEnd && $end > $otherStart;
    }

    public static function mergeWindows(iterable $windows): array
    {
        $merged = [];
        foreach ($windows as [$start, $end]) {
            $key = array_key_last($merged);
            if ($key !== null && $start <= $merged[$key][1]) {
                $merged[$key][1] = max($merged[$key][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }
        return $merged;
    }

    public static function starts(
        DateTimeImmutable $day,
        DateTimeInterface $reference,
        array $windows,
        array $busy,
        int $duration,
    ): array {
        $result = [];
        $step = new DateInterval('PT15M');
        $length = new DateInterval('PT'.$duration.'M');
        $tomorrow = $day->modify('+1 day');
        for ($start = $day; $start < $tomorrow; $start = $start->add($step)) {
            if ($start <= $reference) {
                continue;
            }
            $end = $start->add($length);
            if (!self::covered($start, $end, $windows)) {
                continue;
            }
            foreach ($busy as [$busyStart, $busyEnd]) {
                if (self::overlaps($start, $end, $busyStart, $busyEnd)) {
                    continue 2;
                }
            }
            $result[] = [$start, $end];
        }
        return $result;
    }

    public static function covered(DateTimeInterface $start, DateTimeInterface $end, array $windows): bool
    {
        foreach ($windows as [$open, $close]) {
            if ($start >= $open && $end <= $close) {
                return true;
            }
        }
        return false;
    }
}
