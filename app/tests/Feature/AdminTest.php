<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Filament\Pages\Totals;
use App\Filament\Resources\Jobs\Pages\ManageJobs;
use App\Filament\Resources\Shifts\Pages\LogShift;
use App\Filament\Resources\Shifts\Pages\ManageShifts;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Filament\Resources\Shifts\Widgets\WorkOverview;
use App\Models\Job;
use App\Models\Shift;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/** The admin screens, driven the way you use them. */
class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->travelTo(Carbon::parse('2026-12-11 12:00'));
    }

    private function shift(Job $job, string $date, string $start = '17:00', string $end = '03:00'): Shift
    {
        [$startsAt, $endsAt] = Shift::resolveTimes($date, $start, $end);

        return Shift::create(['job_id' => $job->id, 'starts_at' => $startsAt, 'ends_at' => $endsAt]);
    }

    public function test_every_page_loads(): void
    {
        $shift = $this->shift(Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]), '2026-12-10');

        $this->get('/admin')->assertOk();
        Livewire::test(WorkOverview::class)->assertSee('Worked this week')->assertSee('Needs times');
        $this->get(ShiftResource::getUrl())->assertOk()->assertSee('Caprinos');
        $this->get(ShiftResource::getUrl('log', ['record' => $shift]))->assertOk()->assertSee('Log shift');
        $this->get(Totals::getUrl())->assertOk()->assertSee('1 Dec 2026 – 31 Dec 2026');
        $this->get('/admin/jobs')->assertOk();
    }

    public function test_create_a_job_with_monthly_insurance(): void
    {
        Livewire::test(ManageJobs::class)
            ->callAction('create', data: [
                'name' => 'Caprinos',
                'hourly_rate' => 9,
                'default_break_minutes' => 0,
                'reminder_minutes' => 20,
                'deductions' => [['label' => 'Insurance', 'amount' => 25, 'per' => 'month']],
            ])
            ->assertHasNoFormErrors();

        $job = Job::sole();
        $this->assertSame(25.0, $job->deductionRules()->first()['amount']);
    }

    public function test_add_an_overnight_shift_by_hand(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]);

        Livewire::test(ManageShifts::class)
            ->callAction('create', data: [
                'job_id' => $job->id,
                'date' => '2026-12-15',
                'start_time' => '17:00',
                'end_time' => '03:00',
                'break_minutes' => 0,
            ])
            ->assertHasNoFormErrors();

        $shift = Shift::sole();
        $this->assertSame('2026-12-16 03:00:00', $shift->ends_at->toDateTimeString());
        $this->assertSame(ShiftStatus::Scheduled, $shift->status);
    }

    public function test_import_a_csv_then_confirm_the_drafts(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]);
        $file = UploadedFile::fake()->createWithContent('rota.csv', "Day,Date,Start,End,Hours,Rate (GBP),Pay (GBP)\nTue,15/12/2026,17:00,03:00,10,9.00,90.00\nTOTAL,,,,10,,90.00\n");

        Livewire::test(ManageShifts::class)
            ->callAction('import', data: ['file' => $file, 'job_id' => $job->id])
            ->assertHasNoFormErrors()
            ->assertNotified('CSV imported')
            ->assertSet('activeTab', 'drafts');

        $this->assertSame(ShiftStatus::Draft, Shift::sole()->status);

        Livewire::test(ManageShifts::class)->callAction('confirmDrafts');

        $this->assertSame(ShiftStatus::Scheduled, Shift::sole()->status);
    }

    public function test_worked_as_scheduled_from_the_table(): void
    {
        $shift = $this->shift(Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]), '2026-12-10');
        $upcoming = $this->shift($shift->job, '2026-12-15');

        Livewire::test(ManageShifts::class)
            ->assertActionHidden(TestAction::make('worked')->table($upcoming))
            ->callAction(TestAction::make('worked')->table($shift));

        $this->assertSame(600, $shift->fresh()->actual_minutes);
    }

    public function test_mark_shifts_paid_and_unpaid(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]);
        $first = $this->shift($job, '2026-12-08');
        $second = $this->shift($job, '2026-12-09');
        $upcoming = $this->shift($job, '2026-12-15');
        $first->markWorkedAsScheduled();
        $second->markWorkedAsScheduled();

        Livewire::test(ManageShifts::class)
            ->assertActionHidden(TestAction::make('paid')->table($upcoming))
            ->callAction(TestAction::make('paid')->table($first));
        $this->assertNotNull($first->fresh()->paid_at);

        Livewire::test(ManageShifts::class)
            ->set('activeTab', 'unpaid')
            ->assertCanSeeTableRecords([$second])
            ->assertCanNotSeeTableRecords([$first, $upcoming]);

        Livewire::test(ManageShifts::class)
            ->assertSee('paid 11 Dec')
            ->callAction(TestAction::make('unpaid')->table($first));
        $this->assertNull($first->fresh()->paid_at);

        Livewire::test(ManageShifts::class)
            ->selectTableRecords([$first->id, $second->id, $upcoming->id])
            ->callAction(TestAction::make('paid')->table()->bulk());
        $this->assertNotNull($first->fresh()->paid_at);
        $this->assertNotNull($second->fresh()->paid_at);
        $this->assertNull($upcoming->fresh()->paid_at);

        // Changing the times keeps it paid; a shift that is no longer worked isn't paid.
        $first->refresh()->logActual('17:00', '03:30');
        $this->assertNotNull($first->fresh()->paid_at);
        $first->markAs(ShiftStatus::Missed);
        $this->assertNull($first->fresh()->paid_at);
    }

    public function test_log_actual_times(): void
    {
        $shift = $this->shift(Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]), '2026-12-10');

        Livewire::test(LogShift::class, ['record' => $shift->id])
            ->assertSchemaStateSet(['actual_start' => '17:00', 'actual_end' => '03:00', 'actual_break_minutes' => 0])
            ->fillForm(['actual_start' => '17:05', 'actual_end' => '03:35', 'notes' => 'Busy night'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect(ShiftResource::getUrl());

        $shift->refresh();
        $this->assertSame(ShiftStatus::Worked, $shift->status);
        $this->assertSame(630, $shift->actual_minutes);
        $this->assertSame('Busy night', $shift->notes);
    }

    public function test_copy_last_week(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]);
        $this->shift($job, '2026-12-01');
        $this->shift($job, '2026-12-03');
        $this->shift($job, '2026-12-10'); // already in the target week

        Livewire::test(ManageShifts::class)
            ->callAction('copyWeek', data: ['from' => '2026-11-30', 'to' => '2026-12-07']);

        $this->assertEqualsCanonicalizing(
            ['2026-12-01', '2026-12-03', '2026-12-08', '2026-12-10'],
            Shift::query()->get()->map(fn (Shift $shift) => $shift->date->toDateString())->all(),
        );
    }

    public function test_totals_page_filters_by_period(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9, 'deductions' => [['label' => 'Insurance', 'amount' => 25, 'per' => 'month']]]);
        $this->shift($job, '2026-11-26')->markWorkedAsScheduled();
        $this->shift($job, '2026-12-01')->markWorkedAsScheduled();

        Livewire::test(Totals::class)
            ->assertSee('£65.00')
            ->filterTable('period', 'last_month')
            ->assertSee('1 Nov 2026 – 30 Nov 2026')
            ->assertSee('£65.00')
            ->filterTable('dates', ['from' => '2026-11-01', 'until' => '2026-12-31'])
            ->assertSee('£130.00');
    }
}
