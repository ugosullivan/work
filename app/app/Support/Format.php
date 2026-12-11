<?php

namespace App\Support;

use Illuminate\Support\Number;

/** Display helpers shared by tables, widgets and the APIs. */
final class Format
{
    /** 600 → "10h", 570 → "9h 30m", 25 → "25m". */
    public static function hours(?int $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }

        $h = intdiv(abs($minutes), 60);
        $m = abs($minutes) % 60;

        return trim(($h > 0 ? "{$h}h " : '').($m > 0 || $h === 0 ? "{$m}m" : ''));
    }

    /** Signed difference: 25 → "+25m", -65 → "−1h 5m", 0 → "±0". */
    public static function difference(?int $minutes): string
    {
        return match (true) {
            $minutes === null => '—',
            $minutes === 0 => '±0',
            $minutes > 0 => '+'.self::hours($minutes),
            default => '−'.self::hours($minutes),
        };
    }

    public static function decimalHours(int $minutes): float
    {
        return round($minutes / 60, 2);
    }

    public static function money(float|int|null $amount): string
    {
        return Number::currency((float) $amount, in: config('site.currency'));
    }
}
