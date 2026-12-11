<?php

namespace App\Support;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Hours and pay for a period, per job and in total. A shift belongs to the
 * day it starts on.
 *
 * - scheduled: every scheduled, worked or missed shift (not drafts or cancelled ones)
 * - actual: worked shifts only
 * - difference: actual − scheduled, over shifts already logged as worked or missed
 * - gross pay: actual pay; scheduled pay: what the rota would pay
 * - deductions: see Job::deductionsBetween()
 */
final class WorkTotals
{
    /**
     * @return array{from: string, to: string, rows: list<array<string, mixed>>, total: array<string, mixed>}
     */
    public static function between(CarbonInterface $from, CarbonInterface $to, ?int $jobId = null): array
    {
        $shifts = Shift::query()->with('job')->counted()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->when($jobId, fn ($query) => $query->where('job_id', $jobId))
            ->get();

        $rows = $shifts->groupBy('job_id')
            ->map(function (Collection $jobShifts) use ($from, $to): array {
                /** @var Job $job */
                $job = $jobShifts->first()->job;

                return ['job_id' => $job->id, 'job' => $job->name]
                    + self::totals($jobShifts, $job->deductionsBetween($from, $to));
            })
            ->sortBy('job')
            ->values();

        $total = ['job_id' => null, 'job' => 'Total']
            + self::totals($shifts, round($rows->sum('deductions'), 2));

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'rows' => $rows->all(),
            'total' => $total,
        ];
    }

    /** @param  Collection<int, Shift>  $shifts */
    private static function totals(Collection $shifts, float $deductions): array
    {
        $worked = $shifts->filter(fn (Shift $shift) => $shift->status === ShiftStatus::Worked);
        $logged = $shifts->filter(fn (Shift $shift) => $shift->actual_minutes !== null);
        $gross = round($worked->sum(fn (Shift $shift) => $shift->actualPay()), 2);

        return [
            'shifts' => $shifts->count(),
            'days_scheduled' => $shifts->map(fn (Shift $shift) => $shift->date->toDateString())->unique()->count(),
            'days_worked' => $worked->map(fn (Shift $shift) => $shift->date->toDateString())->unique()->count(),
            'scheduled_minutes' => (int) $shifts->sum('scheduled_minutes'),
            'actual_minutes' => (int) $worked->sum('actual_minutes'),
            'difference_minutes' => (int) $logged->sum(fn (Shift $shift) => $shift->differenceMinutes()),
            'needs_times' => $shifts->filter(fn (Shift $shift) => $shift->needsTimes())->count(),
            'scheduled_pay' => round($shifts->sum(fn (Shift $shift) => $shift->scheduledPay()), 2),
            'gross_pay' => $gross,
            'deductions' => $deductions,
            'net_pay' => round($gross - $deductions, 2),
        ];
    }
}
