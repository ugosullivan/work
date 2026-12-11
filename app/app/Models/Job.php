<?php

namespace App\Models;

use App\Enums\DeductionBasis;
use App\Enums\ShiftStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * An employer or role you work shifts for, such as "Caprinos".
 * Stored in work_jobs because "jobs" is Laravel's queue table.
 *
 * deductions: list of {label, amount, per} where per is a DeductionBasis value,
 * for example [{"label": "Insurance", "amount": 25, "per": "month"}].
 */
#[Fillable(['name', 'hourly_rate', 'default_break_minutes', 'paid_breaks', 'reminder_minutes', 'deductions', 'is_active', 'notes'])]
class Job extends Model
{
    protected $table = 'work_jobs';

    protected $attributes = [
        'default_break_minutes' => 0,
        'paid_breaks' => false,
        'reminder_minutes' => 20,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'hourly_rate' => 'float',
            'default_break_minutes' => 'integer',
            'paid_breaks' => 'boolean',
            'reminder_minutes' => 'integer',
            'deductions' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Case-insensitive match on the name, as used by the CSV import. */
    public static function named(string $name): ?self
    {
        return static::query()->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])->first();
    }

    /**
     * Valid deductions only.
     *
     * @return Collection<int, array{label: string, amount: float, per: DeductionBasis}>
     */
    public function deductionRules(): Collection
    {
        return collect($this->deductions ?? [])
            ->map(fn ($rule): ?array => is_array($rule) && ($per = DeductionBasis::tryFrom((string) ($rule['per'] ?? ''))) && (float) ($rule['amount'] ?? 0) > 0
                ? ['label' => (string) ($rule['label'] ?? 'Deduction'), 'amount' => (float) $rule['amount'], 'per' => $per]
                : null)
            ->filter()
            ->values();
    }

    /**
     * Deductions taken between two dates, inclusive. A weekly or monthly
     * deduction is taken once per week or month with a worked shift, and
     * counted on the date of that week's or month's first worked shift. So
     * any period you pick adds up the same way, and nothing is counted twice.
     */
    public function deductionsBetween(CarbonInterface $from, CarbonInterface $to): float
    {
        $rules = $this->deductionRules();

        if ($rules->isEmpty()) {
            return 0.0;
        }

        $from = CarbonImmutable::parse($from->toDateString());
        $to = CarbonImmutable::parse($to->toDateString());

        // Look back far enough to find the first worked shift of the week and month $from falls in.
        $lookback = $from->startOfMonth()->min($from->startOfWeek(CarbonInterface::MONDAY));

        $dates = $this->shifts()
            ->where('status', ShiftStatus::Worked)
            ->whereBetween('date', [$lookback->toDateString(), $to->toDateString()])
            ->orderBy('starts_at')
            ->pluck('date')
            ->map(fn ($date): CarbonImmutable => CarbonImmutable::parse(substr((string) $date, 0, 10)));

        $inPeriod = fn (CarbonImmutable $date): bool => $date->betweenIncluded($from, $to);

        return round($rules->sum(function (array $rule) use ($dates, $inPeriod): float {
            $charged = match ($rule['per']) {
                DeductionBasis::PerShift => $dates->filter($inPeriod)->count(),
                DeductionBasis::PerWeek => $dates->groupBy(fn (CarbonImmutable $d) => $d->startOfWeek(CarbonInterface::MONDAY)->toDateString())
                    ->map->first()->filter($inPeriod)->count(),
                DeductionBasis::PerMonth => $dates->groupBy(fn (CarbonImmutable $d) => $d->format('Y-m'))
                    ->map->first()->filter($inPeriod)->count(),
            };

            return $charged * $rule['amount'];
        }), 2);
    }
}
