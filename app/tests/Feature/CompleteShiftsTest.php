<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompleteShiftsTest extends TestCase
{
    use RefreshDatabase;

    private function shift(string $date, string $start, string $end, ShiftStatus $status = ShiftStatus::Scheduled): Shift
    {
        $job = Job::firstOrCreate(['name' => 'Caprinos'], ['hourly_rate' => 9]);
        [$startsAt, $endsAt] = Shift::resolveTimes($date, $start, $end);

        return Shift::create(['job_id' => $job->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => $status]);
    }

    public function test_it_logs_shifts_a_day_after_they_end(): void
    {
        $shift = $this->shift('2026-11-19', '17:00', '03:00');

        $this->travelTo(Carbon::parse('2026-11-21 02:59'));
        $this->artisan('shifts:complete')->assertSuccessful();
        $this->assertSame(ShiftStatus::Scheduled, $shift->fresh()->status);

        $this->travelTo(Carbon::parse('2026-11-21 03:00'));
        $this->artisan('shifts:complete')->assertSuccessful();

        $shift->refresh();
        $this->assertSame(ShiftStatus::Worked, $shift->status);
        $this->assertSame(600, $shift->actual_minutes);
        $this->assertTrue($shift->actual_starts_at->eq($shift->starts_at));
        $this->assertSame(90.0, $shift->actualPay());
    }

    public function test_it_leaves_drafts_and_logged_shifts_alone(): void
    {
        $draft = $this->shift('2026-11-19', '17:00', '03:00', ShiftStatus::Draft);
        $missed = $this->shift('2026-11-20', '17:00', '03:00', ShiftStatus::Missed);
        $cancelled = $this->shift('2026-11-24', '17:00', '03:00', ShiftStatus::Cancelled);

        $this->travelTo(Carbon::parse('2026-12-11 12:00'));
        $this->artisan('shifts:complete')->assertSuccessful();

        $this->assertSame(ShiftStatus::Draft, $draft->fresh()->status);
        $this->assertSame(ShiftStatus::Missed, $missed->fresh()->status);
        $this->assertSame(ShiftStatus::Cancelled, $cancelled->fresh()->status);
    }
}
