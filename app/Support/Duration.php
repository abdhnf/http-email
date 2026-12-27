<?php

namespace App\Support;

/** A length of time in at most two units: "40 s", "12 min", "3 h 5 min", "2 d 4 h". */
final class Duration
{
    public static function short(int|float|null $seconds): string
    {
        if ($seconds === null) {
            return 'n/a';
        }
        $seconds = max(0, (int) round($seconds));

        return match (true) {
            $seconds < 60 => "{$seconds} s",
            $seconds < 3600 => intdiv($seconds, 60).' min',
            $seconds < 86400 => self::two(intdiv($seconds, 3600), 'h', intdiv($seconds % 3600, 60), 'min'),
            default => self::two(intdiv($seconds, 86400), 'd', intdiv($seconds % 86400, 3600), 'h'),
        };
    }

    private static function two(int $a, string $unitA, int $b, string $unitB): string
    {
        return "{$a} {$unitA}".($b > 0 ? " {$b} {$unitB}" : '');
    }
}
