<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use App\Support\WorkTotals;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkTotalsTest extends TestCase
{
    use RefreshDatabase;

    private function shift(Job $job, string $date, string $start = '17:00', string $end = '03:00', ShiftStatus $status = ShiftStatus::Worked): Shift
    {
        [$startsAt, $endsAt] = Shift::resolveTimes($date, $start, $end);
        $shift = Shift::create(['job_id' => $job->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => ShiftStatus::Scheduled]);

        match ($status) {
            ShiftStatus::Worked => $shift->markWorkedAsScheduled(),
            ShiftStatus::Scheduled => null,
            default => $shift->markAs($status),
        };

        return $shift;
    }

    private function caprinos(string $per = 'month', float $amount = 25): Job
    {
        return Job::create([
            'name' => 'Caprinos',
            'hourly_rate' => 9,
            'deductions' => [['label' => 'Insurance', 'amount' => $amount, 'per' => $per]],
        ]);
    }

    public function test_monthly_insurance_is_taken_once_per_month_worked(): void
    {
        $job = $this->caprinos();
        $this->shift($job, '2026-11-19');
        $this->shift($job, '2026-11-26');
        $this->shift($job, '2026-12-01');
        $this->shift($job, '2026-12-03');

        $november = WorkTotals::between(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))['total'];
        $this->assertSame(180.0, $november['gross_pay']);
        $this->assertSame(25.0, $november['deductions']);
        $this->assertSame(155.0, $november['net_pay']);

        $both = WorkTotals::between(Carbon::parse('2026-11-01'), Carbon::parse('2026-12-31'))['total'];
        $this->assertSame(50.0, $both['deductions']);

        // Counted on the month's first worked shift: the week of 30 Nov holds December's,
        // the week after holds nothing, so weeks add up to the month.
        $this->assertSame(25.0, WorkTotals::between(Carbon::parse('2026-11-30'), Carbon::parse('2026-12-06'))['total']['deductions']);
        $this->assertSame(0.0, WorkTotals::between(Carbon::parse('2026-12-02'), Carbon::parse('2026-12-06'))['total']['deductions']);

        // A month you don't work has no deduction.
        $this->assertSame(0.0, WorkTotals::between(Carbon::parse('2027-01-01'), Carbon::parse('2027-01-31'))['total']['deductions']);
    }

    public function test_weekly_and_per_shift_deductions(): void
    {
        $weekly = $this->caprinos('week', 10);
        $this->shift($weekly, '2026-11-19'); // Thu
        $this->shift($weekly, '2026-11-20'); // Fri, same week
        $this->shift($weekly, '2026-11-24'); // next week

        $this->assertSame(20.0, WorkTotals::between(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'))['total']['deductions']);

        $perShift = Job::create(['name' => 'Other', 'deductions' => [['label' => 'Fee', 'amount' => 2, 'per' => 'shift']]]);
        $this->shift($perShift, '2026-11-19', '09:00', '12:00');
        $this->shift($perShift, '2026-11-20', '09:00', '12:00');

        $this->assertSame(4.0, WorkTotals::between(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-30'), $perShift->id)['total']['deductions']);
    }

    public function test_hours_days_and_difference_per_job(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 12:00'));

        $job = $this->caprinos();
        $this->shift($job, '2026-12-01');                                       // worked 10h
        $this->shift($job, '2026-12-03', status: ShiftStatus::Missed);          // missed 10h
        $this->shift($job, '2026-12-08', status: ShiftStatus::Scheduled);       // ended, needs times
        $this->shift($job, '2026-12-24', status: ShiftStatus::Scheduled);       // upcoming
        $this->shift($job, '2026-12-10', status: ShiftStatus::Cancelled);       // not counted
        $late = $this->shift($job, '2026-12-04', status: ShiftStatus::Scheduled);
        $late->logActual('17:00', '04:00');                                     // +1h

        $poole = Job::create(['name' => 'Poole', 'hourly_rate' => 12]);
        $this->shift($poole, '2026-12-01', '09:00', '13:00');                   // same day, other job

        $totals = WorkTotals::between(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

        $this->assertSame(['Caprinos', 'Poole'], array_column($totals['rows'], 'job'));
        $caprinos = $totals['rows'][0];
        $this->assertSame(5, $caprinos['shifts']);
        $this->assertSame(50 * 60, $caprinos['scheduled_minutes']);
        $this->assertSame(21 * 60, $caprinos['actual_minutes']);
        $this->assertSame(-9 * 60, $caprinos['difference_minutes']);
        $this->assertSame(2, $caprinos['days_worked']);
        $this->assertSame(1, $caprinos['needs_times']);
        $this->assertSame(189.0, $caprinos['gross_pay']);
        $this->assertSame(164.0, $caprinos['net_pay']);

        $this->assertSame(2, $totals['total']['days_worked'], '1 Dec counts once across both jobs');
        $this->assertSame(237.0, $totals['total']['gross_pay']);
        $this->assertSame(212.0, $totals['total']['net_pay']);
    }
}
