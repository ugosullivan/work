<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    use RefreshDatabase;

    private function shift(Job $job, string $date, string $start, string $end, int $break = 0): Shift
    {
        [$startsAt, $endsAt] = Shift::resolveTimes($date, $start, $end);

        return Shift::create(['job_id' => $job->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'break_minutes' => $break]);
    }

    public function test_an_end_before_the_start_is_the_next_day(): void
    {
        $shift = $this->shift(Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]), '2026-11-19', '17:00', '03:00');

        $this->assertSame('2026-11-20 03:00:00', $shift->ends_at->toDateTimeString());
        $this->assertSame('2026-11-19', $shift->date->toDateString());
        $this->assertSame(600, $shift->scheduled_minutes);
        $this->assertSame(90.0, $shift->scheduledPay());
    }

    public function test_unpaid_breaks_come_off_hours_and_pay_and_paid_breaks_only_off_hours(): void
    {
        $unpaid = $this->shift(Job::create(['name' => 'A', 'hourly_rate' => 10]), '2026-12-01', '09:00', '17:00', 30);
        $paid = $this->shift(Job::create(['name' => 'B', 'hourly_rate' => 10, 'paid_breaks' => true]), '2026-12-01', '09:00', '17:00', 30);

        $this->assertSame(450, $unpaid->scheduled_minutes);
        $this->assertSame(75.0, $unpaid->scheduledPay());
        $this->assertSame(450, $paid->scheduled_minutes);
        $this->assertSame(80.0, $paid->scheduledPay());
    }

    public function test_a_night_shift_across_the_clocks_going_forward_is_an_hour_shorter(): void
    {
        // Clocks go forward at 01:00 on 28 March 2027.
        $shift = $this->shift(Job::create(['name' => 'Poole']), '2027-03-27', '22:00', '06:00');

        $this->assertSame(420, $shift->scheduled_minutes);
    }

    public function test_logging_actual_times_places_them_on_the_nearest_day(): void
    {
        $shift = $this->shift(Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]), '2026-11-19', '17:00', '03:00');

        $shift->logActual('17:10', '03:40', 0);

        $this->assertSame(ShiftStatus::Worked, $shift->status);
        $this->assertSame('2026-11-19 17:10:00', $shift->actual_starts_at->toDateTimeString());
        $this->assertSame('2026-11-20 03:40:00', $shift->actual_ends_at->toDateTimeString());
        $this->assertSame(630, $shift->actual_minutes);
        $this->assertSame(30, $shift->differenceMinutes());
        $this->assertSame(94.5, $shift->actualPay());

        // Started early, the evening before a just-after-midnight start.
        $early = $this->shift(Job::create(['name' => 'Night']), '2026-12-02', '00:30', '06:00');
        $early->logActual('23:50', '05:00');

        $this->assertSame('2026-12-01 23:50:00', $early->actual_starts_at->toDateTimeString());
        $this->assertSame(310, $early->actual_minutes);
    }

    public function test_worked_as_scheduled_missed_and_moving_a_shift(): void
    {
        $shift = $this->shift(Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]), '2026-11-19', '17:00', '03:00');

        $shift->markWorkedAsScheduled();
        $this->assertSame(600, $shift->actual_minutes);
        $this->assertSame(0, $shift->differenceMinutes());

        $shift->markAs(ShiftStatus::Missed);
        $this->assertSame(0, $shift->actual_minutes);
        $this->assertSame(-600, $shift->differenceMinutes());
        $this->assertSame(0.0, $shift->actualPay());

        $shift->markAs(ShiftStatus::Scheduled);
        $shift->forceFill(['reminded_at' => now()])->saveQuietly();
        $shift->update(['ends_at' => $shift->ends_at->copy()->addHour()]);
        $this->assertNull($shift->reminded_at);
        $this->assertNull($shift->actual_minutes);
    }
}
