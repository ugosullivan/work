<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use App\Notifications\ShiftEnded;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RemindShiftsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ntfy' => ['url' => 'https://ntfy.test', 'token' => 'tk_secret', 'topic' => 'work']]);
        Http::fake(['ntfy.test*' => Http::response(['id' => 'abc'])]);
    }

    private function shift(string $date, string $start, string $end, ShiftStatus $status = ShiftStatus::Scheduled): Shift
    {
        $job = Job::firstOrCreate(['name' => 'Caprinos'], ['hourly_rate' => 9, 'reminder_minutes' => 20]);
        [$startsAt, $endsAt] = Shift::resolveTimes($date, $start, $end);

        return Shift::create(['job_id' => $job->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => $status]);
    }

    public function test_it_reminds_once_twenty_minutes_after_the_end(): void
    {
        $shift = $this->shift('2026-11-19', '17:00', '03:00');

        $this->travelTo(Carbon::parse('2026-11-20 03:19'));
        $this->artisan('shifts:remind')->assertSuccessful();
        Http::assertNothingSent();

        $this->travelTo(Carbon::parse('2026-11-20 03:20'));
        $this->artisan('shifts:remind')->assertSuccessful();
        $this->artisan('shifts:remind')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['topic'] === 'work'
            && $request['title'] === 'Log your shift'
            && str_contains($request['message'], 'Caprinos · 17:00–03:00 (10h)')
            && str_contains($request['click'], "/admin/shifts/{$shift->id}/log")
            && $request['actions'][0]['action'] === 'http'
            && $request['actions'][0]['label'] === 'Worked as scheduled'
            && str_contains($request['actions'][0]['url'], 'signature=')
            && $request['actions'][1]['action'] === 'view');
        $this->assertNotNull($shift->fresh()->reminded_at);
    }

    public function test_it_skips_drafts_logged_and_old_shifts(): void
    {
        $this->shift('2026-11-19', '17:00', '03:00', ShiftStatus::Draft);
        $this->shift('2026-11-19', '18:00', '03:00')->markWorkedAsScheduled();
        $this->shift('2026-11-10', '17:00', '03:00');

        $this->travelTo(Carbon::parse('2026-11-20 04:00'));
        $this->artisan('shifts:remind')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_the_signed_button_logs_the_shift_as_worked(): void
    {
        $shift = $this->shift('2026-11-19', '17:00', '03:00');

        $this->postJson("/api/shifts/{$shift->id}/confirm")->assertForbidden();

        $this->postJson(ShiftEnded::confirmUrl($shift))
            ->assertOk()
            ->assertJsonPath('data.status', 'worked');

        $this->assertSame(ShiftStatus::Worked, $shift->fresh()->status);
        $this->assertSame(600, $shift->fresh()->actual_minutes);

        // Pressing it again, after logging different times, changes nothing.
        $shift->fresh()->logActual('17:00', '02:00');
        $this->postJson(ShiftEnded::confirmUrl($shift))->assertJsonPath('data.message', 'Already logged. Nothing changed.');
        $this->assertSame(540, $shift->fresh()->actual_minutes);
    }
}
