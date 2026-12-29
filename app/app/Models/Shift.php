<?php

namespace App\Models;

use App\Enums\ShiftStatus;
use App\Support\Format;
use App\Support\WorkTotals;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One shift. Scheduled times come from the rota; actual times are what you
 * log after the shift. Every time is Europe/London local time, and lengths
 * are real elapsed minutes, so a shift across a clock change is right.
 *
 * date, scheduled_minutes and actual_minutes are worked out on save.
 * Minutes are always after the break; pay adds the break back if the job
 * pays breaks.
 */
#[Fillable([
    'job_id', 'starts_at', 'ends_at', 'break_minutes',
    'actual_starts_at', 'actual_ends_at', 'actual_break_minutes',
    'status', 'rate', 'location', 'notes', 'source',
])]
class Shift extends Model
{
    protected $attributes = [
        'status' => 'scheduled',
        'break_minutes' => 0,
        'source' => 'manual',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'actual_starts_at' => 'datetime',
            'actual_ends_at' => 'datetime',
            'break_minutes' => 'integer',
            'actual_break_minutes' => 'integer',
            'status' => ShiftStatus::class,
            'rate' => 'float',
            'scheduled_minutes' => 'integer',
            'actual_minutes' => 'integer',
            'reminded_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $shift): void {
            // Stored as a plain Y-m-d string so date comparisons behave the same in MySQL and SQLite.
            $shift->attributes['date'] = $shift->starts_at->toDateString();

            $shift->scheduled_minutes = max(0, self::minutesBetween($shift->starts_at, $shift->ends_at) - $shift->break_minutes);

            $shift->actual_minutes = match ($shift->status) {
                ShiftStatus::Worked => $shift->actual_starts_at && $shift->actual_ends_at
                    ? max(0, self::minutesBetween($shift->actual_starts_at, $shift->actual_ends_at) - (int) $shift->actual_break_minutes)
                    : $shift->scheduled_minutes,
                ShiftStatus::Missed => 0,
                default => null,
            };

            // Only worked shifts can be paid.
            if ($shift->status !== ShiftStatus::Worked) {
                $shift->paid_at = null;
            }

            // Moved shift: remind again after its new end.
            if ($shift->exists && $shift->isDirty(['starts_at', 'ends_at'])) {
                $shift->reminded_at = null;
            }
        });
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class);
    }

    /** Shifts that count towards scheduled hours: not drafts or cancelled ones. */
    public function scopeCounted(Builder $query): void
    {
        $query->whereIn('status', ShiftStatus::counted());
    }

    /** Scheduled shifts that have ended and still have no actual times. */
    public function scopeNeedsTimes(Builder $query): void
    {
        $query->where('status', ShiftStatus::Scheduled)->where('ends_at', '<=', now());
    }

    /** Worked shifts you haven't marked as paid. */
    public function scopeUnpaid(Builder $query): void
    {
        $query->where('status', ShiftStatus::Worked)->whereNull('paid_at');
    }

    public function isUnpaid(): bool
    {
        return $this->status === ShiftStatus::Worked && $this->paid_at === null;
    }

    public function needsTimes(): bool
    {
        return $this->status === ShiftStatus::Scheduled && $this->ends_at->lte(now());
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->lte(now());
    }

    public function hourlyRate(): float
    {
        return (float) ($this->rate ?? $this->job?->hourly_rate ?? 0);
    }

    public function scheduledPay(): float
    {
        return $this->pay($this->scheduled_minutes, $this->break_minutes);
    }

    /** Pay for the hours actually worked; 0 until the shift is logged as worked. */
    public function actualPay(): float
    {
        return $this->status === ShiftStatus::Worked
            ? $this->pay((int) $this->actual_minutes, $this->actual_break_minutes ?? $this->break_minutes)
            : 0.0;
    }

    /** Actual minus scheduled, once the shift is logged as worked or missed. */
    public function differenceMinutes(): ?int
    {
        return $this->actual_minutes === null ? null : $this->actual_minutes - $this->scheduled_minutes;
    }

    /** "17:00–03:00" */
    public function scheduledRange(): string
    {
        return self::range($this->starts_at, $this->ends_at);
    }

    public function actualRange(): ?string
    {
        return $this->actual_starts_at && $this->actual_ends_at
            ? self::range($this->actual_starts_at, $this->actual_ends_at)
            : null;
    }

    /** "Caprinos · Fri 11 Dec · 19:00–04:00" */
    public function label(): string
    {
        return "{$this->job->name} · {$this->starts_at->format('D j M')} · {$this->scheduledRange()}";
    }

    public function markWorkedAsScheduled(): void
    {
        $this->forceFill([
            'status' => ShiftStatus::Worked,
            'actual_starts_at' => $this->starts_at,
            'actual_ends_at' => $this->ends_at,
            'actual_break_minutes' => $this->break_minutes,
        ])->save();
    }

    /**
     * Log actual times given as "HH:MM". Each time is placed on whichever day
     * puts it closest to the scheduled time, so 23:50 before a 00:30 start is
     * the previous evening, and 03:10 after a 17:00–03:00 shift is the next day.
     */
    public function logActual(string $start, string $end, int $breakMinutes = 0): void
    {
        $actualStart = self::nearest($this->starts_at, $start);
        $actualEnd = self::nearest($this->ends_at, $end);

        if ($actualEnd->lte($actualStart)) {
            $actualEnd = $actualEnd->addDay();
        }

        $this->forceFill([
            'status' => ShiftStatus::Worked,
            'actual_starts_at' => $actualStart,
            'actual_ends_at' => $actualEnd,
            'actual_break_minutes' => $breakMinutes,
        ])->save();
    }

    public function markPaid(bool $paid = true): void
    {
        $this->forceFill(['paid_at' => $paid ? now() : null])->save();
    }

    public function markAs(ShiftStatus $status): void
    {
        $this->forceFill([
            'status' => $status,
            'actual_starts_at' => null,
            'actual_ends_at' => null,
            'actual_break_minutes' => null,
        ])->save();
    }

    /**
     * Turn a rota line into start and end times. With no end date, an end
     * time at or before the start is taken as the next day (17:00–03:00).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function resolveTimes(CarbonInterface|string $date, string $start, string $end, CarbonInterface|string|null $endDate = null): array
    {
        $day = Carbon::parse($date)->toDateString();
        $startsAt = Carbon::parse("{$day} {$start}");

        if ($endDate !== null) {
            return [$startsAt, Carbon::parse(Carbon::parse($endDate)->toDateString().' '.$end)];
        }

        $endsAt = Carbon::parse("{$day} {$end}");

        return [$startsAt, $endsAt->lte($startsAt) ? $endsAt->addDay() : $endsAt];
    }

    /** "HH:MM" on the day before, of or after $reference, whichever is closest to it. */
    public static function nearest(CarbonInterface $reference, string $time): Carbon
    {
        return collect([-1, 0, 1])
            ->map(fn (int $days): Carbon => Carbon::parse($reference->copy()->addDays($days)->toDateString().' '.$time))
            ->sortBy(fn (Carbon $candidate): float => abs($candidate->diffInSeconds($reference)))
            ->first();
    }

    /**
     * The stat cards shown on this site's dashboard and on the hub's.
     *
     * @return list<array{label: string, value: string|int, description: string, color: string}>
     */
    public static function stats(): array
    {
        $week = WorkTotals::between(now()->startOfWeek(CarbonInterface::MONDAY), now()->endOfWeek(CarbonInterface::SUNDAY))['total'];
        $month = WorkTotals::between(now()->startOfMonth(), now()->endOfMonth())['total'];
        $needsTimes = static::query()->needsTimes()->count();
        $next = static::next();

        return [
            [
                'label' => 'Worked this week',
                'value' => Format::hours($week['actual_minutes']),
                'description' => 'of '.Format::hours($week['scheduled_minutes']).' scheduled · '.$week['days_worked'].' '.str('day')->plural($week['days_worked']),
                'color' => 'gray',
            ],
            [
                'label' => 'Next shift',
                'value' => $next ? $next->starts_at->format('D H:i') : 'None',
                'description' => $next ? "{$next->job->name} · ".Format::hours($next->scheduled_minutes) : 'Nothing on the rota',
                'color' => $next ? 'info' : 'gray',
            ],
            [
                'label' => 'Needs times',
                'value' => $needsTimes,
                'description' => 'Ended shifts without actual times',
                'color' => $needsTimes > 0 ? 'warning' : 'gray',
            ],
            [
                'label' => 'Net pay this month',
                'value' => Format::money($month['net_pay']),
                'description' => Format::money($month['gross_pay']).' gross − '.Format::money($month['deductions']).' deductions',
                'color' => 'success',
            ],
        ];
    }

    /** The next scheduled shift that hasn't ended yet. */
    public static function next(): ?self
    {
        return static::query()->with('job')
            ->where('status', ShiftStatus::Scheduled)
            ->where('ends_at', '>', now())
            ->orderBy('starts_at')
            ->first();
    }

    /**
     * Dated items for the hub's calendar: scheduled shifts in the next $days
     * days, and ended shifts still waiting for times.
     *
     * @return list<array{date: string, title: string, detail: string, badge: string, color: string}>
     */
    public static function agenda(int $days = 14): array
    {
        $upcoming = static::query()->with('job')
            ->where('status', ShiftStatus::Scheduled)
            ->where('ends_at', '>', now())
            ->where('starts_at', '<=', now()->addDays($days)->endOfDay())
            ->get()
            ->map(fn (self $shift): array => $shift->agendaItem('Shift', 'info'));

        $pending = static::query()->with('job')->needsTimes()->get()
            ->map(fn (self $shift): array => $shift->agendaItem('Log times', 'warning'));

        return $pending->concat($upcoming)->sortBy('date')->values()->all();
    }

    /** @return array{date: string, title: string, detail: string, badge: string, color: string} */
    private function agendaItem(string $badge, string $color): array
    {
        return [
            'date' => $this->starts_at->toDateString(),
            'title' => "{$this->job->name} · {$this->scheduledRange()}",
            'detail' => 'Work · '.Format::hours($this->scheduled_minutes),
            'badge' => $badge,
            'color' => $color,
        ];
    }

    private function pay(int $workedMinutes, int $breakMinutes): float
    {
        $paidMinutes = $workedMinutes + ($this->job?->paid_breaks ? $breakMinutes : 0);

        return round($paidMinutes / 60 * $this->hourlyRate(), 2);
    }

    private static function minutesBetween(CarbonInterface $start, CarbonInterface $end): int
    {
        return (int) round(($end->getTimestamp() - $start->getTimestamp()) / 60);
    }

    private static function range(CarbonInterface $start, CarbonInterface $end): string
    {
        return $start->format('H:i').'–'.$end->format('H:i');
    }
}
