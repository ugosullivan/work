<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Named periods for the Totals page. Weeks run Monday to Sunday. */
final class WorkPeriod
{
    /** @return array<string, string> */
    public static function options(): array
    {
        return [
            'this_week' => 'This week',
            'last_week' => 'Last week',
            'this_month' => 'This month',
            'last_month' => 'Last month',
            'this_year' => 'This year',
            'custom' => 'Custom dates',
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function resolve(?string $period, ?string $from = null, ?string $until = null): array
    {
        $now = now();

        return match ($period) {
            'this_week' => [$now->copy()->startOfWeek(CarbonInterface::MONDAY), $now->copy()->endOfWeek(CarbonInterface::SUNDAY)],
            'last_week' => [$now->copy()->subWeek()->startOfWeek(CarbonInterface::MONDAY), $now->copy()->subWeek()->endOfWeek(CarbonInterface::SUNDAY)],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'custom' => [
                $from ? Carbon::parse($from)->startOfDay() : $now->copy()->startOfMonth(),
                $until ? Carbon::parse($until)->endOfDay() : $now->copy()->endOfMonth(),
            ],
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };
    }
}
