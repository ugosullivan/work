<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HubApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['site.hub_token' => 'hub-token', 'site.widget_token' => 'widget-token']);
        $this->travelTo(Carbon::parse('2026-12-09 12:00')); // a Wednesday

        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9, 'deductions' => [['label' => 'Insurance', 'amount' => 25, 'per' => 'month']]]);

        foreach (['2026-12-08' => true, '2026-12-03' => false, '2026-12-10' => false, '2026-12-11' => false] as $date => $worked) {
            [$startsAt, $endsAt] = Shift::resolveTimes($date, '17:00', '03:00');
            $shift = Shift::create(['job_id' => $job->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt]);
            $worked && $shift->markWorkedAsScheduled();
        }
    }

    public function test_it_rejects_requests_without_the_right_token(): void
    {
        $this->getJson('/api/hub/summary')->assertUnauthorized();
        $this->getJson('/api/hub/summary', ['Authorization' => 'Bearer widget-token'])->assertUnauthorized();
        $this->getJson('/api/widget/summary', ['Authorization' => 'Bearer hub-token'])->assertUnauthorized();
    }

    public function test_it_is_switched_off_when_no_token_is_configured(): void
    {
        config(['site.hub_token' => null, 'site.widget_token' => null]);

        $this->getJson('/api/hub/summary', ['Authorization' => 'Bearer '])->assertUnauthorized();
        $this->getJson('/api/widget/summary', ['Authorization' => 'Bearer '])->assertUnauthorized();
    }

    public function test_summary_has_the_standard_shape(): void
    {
        $this->withToken('hub-token')->getJson('/api/hub/summary')
            ->assertOk()
            ->assertJsonPath('data.title', 'Work')
            ->assertJsonPath('data.stats.0.label', 'Worked this week')
            ->assertJsonPath('data.stats.0.value', '10h')
            ->assertJsonPath('data.stats.0.description', 'of 30h scheduled · 1 day')
            ->assertJsonPath('data.stats.1.value', 'Thu 17:00')
            ->assertJsonPath('data.stats.2.value', 1)
            ->assertJsonPath('data.stats.3.value', '£65.00')
            ->assertJsonCount(3, 'data.agenda')
            ->assertJsonPath('data.agenda.0.badge', 'Log times')
            ->assertJsonPath('data.agenda.1.title', 'Caprinos · 17:00–03:00')
            ->assertJsonPath('meta.site', 'work');
    }

    public function test_shifts_are_paginated_and_filterable(): void
    {
        $this->withToken('hub-token')->getJson('/api/hub/shifts?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.date', '2026-12-11')
            ->assertJsonPath('meta.total', 4);

        $this->withToken('hub-token')->getJson('/api/hub/shifts?status[]=worked')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.actual_pay', 90)
            ->assertJsonPath('data.0.difference_minutes', 0);

        $this->withToken('hub-token')->getJson('/api/hub/shifts?needs_times=1')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.date', '2026-12-03')
            ->assertJsonPath('data.0.needs_times', true);

        $this->withToken('hub-token')->getJson('/api/hub/shifts?status[]=nope')->assertUnprocessable();
    }

    public function test_totals_default_to_this_month(): void
    {
        $this->withToken('hub-token')->getJson('/api/hub/totals')
            ->assertOk()
            ->assertJsonPath('meta.from', '2026-12-01')
            ->assertJsonPath('data.rows.0.job', 'Caprinos')
            ->assertJsonPath('data.total.scheduled_minutes', 2400)
            ->assertJsonPath('data.total.gross_pay', 90)
            ->assertJsonPath('data.total.deductions', 25)
            ->assertJsonPath('data.total.net_pay', 65);

        $this->withToken('hub-token')->getJson('/api/hub/totals?from=2026-12-07&to=2026-12-13')
            ->assertJsonPath('data.total.shifts', 3);

        $this->withToken('hub-token')->getJson('/api/hub/jobs')->assertJsonPath('data.0.name', 'Caprinos');
    }

    public function test_widget_summary(): void
    {
        $this->withToken('widget-token')->getJson('/api/widget/summary')
            ->assertOk()
            ->assertJsonPath('data.week.actual', '10h')
            ->assertJsonPath('data.week.scheduled', '30h')
            ->assertJsonPath('data.month.net', '£65.00')
            ->assertJsonPath('data.next_shift.day', 'Tomorrow')
            ->assertJsonPath('data.next_shift.range', '17:00–03:00')
            ->assertJsonPath('data.needs_times', 1);

        Shift::query()->update(['status' => ShiftStatus::Cancelled]);

        $this->withToken('widget-token')->getJson('/api/widget/summary')->assertJsonPath('data.next_shift', null);
    }
}
