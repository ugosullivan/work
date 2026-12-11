<?php

namespace Tests\Feature;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use App\Support\ShiftCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ShiftCsvTest extends TestCase
{
    use RefreshDatabase;

    private const CAPRINOS = <<<'CSV'
        Day,Date,Start,End,Hours,Rate (GBP),Pay (GBP)
        Thu,19/11/2026,17:00,03:00,10,9.00,90.00
        Fri,20/11/2026,17:00,03:00,10,9.00,90.00
        Fri,11/12/2026,19:00,04:00,9,9.00,81.00
        TOTAL,,,,29,,261.00
        CSV;

    private const POOLE = <<<'CSV'
        Day,Start Date,Start Time,End Date,End Time,Hours,Location,Pay (GBP)
        Wed,16/12/2026,22:00,17/12/2026,06:00,8,0968 - Poole - Wessex Gate Retail Pk,103.01
        Fri,18/12/2026,22:00,19/12/2026,06:00,8,0968 - Poole - Wessex Gate Retail Pk,103.01
        CSV;

    public function test_the_caprinos_export_imports_as_drafts(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]);

        $result = ShiftCsv::import(self::CAPRINOS, $job);

        $this->assertSame(['created' => 3, 'duplicates' => 0, 'skipped' => [], 'flagged' => 0], $result);

        $shift = Shift::query()->orderBy('starts_at')->first();
        $this->assertSame(ShiftStatus::Draft, $shift->status);
        $this->assertSame('2026-11-20 03:00:00', $shift->ends_at->toDateTimeString());
        $this->assertNull($shift->rate, 'Same rate as the job, so the job rate is used');
        $this->assertSame(600, $shift->scheduled_minutes);
        $this->assertSame('import', $shift->source);
    }

    public function test_the_poole_export_works_out_the_rate_from_pay(): void
    {
        $job = Job::create(['name' => 'Poole']);

        $result = ShiftCsv::import(self::POOLE, $job);

        $this->assertSame(2, $result['created']);

        $shift = Shift::query()->orderBy('starts_at')->first();
        $this->assertSame('0968 - Poole - Wessex Gate Retail Pk', $shift->location);
        $this->assertSame('2026-12-17 06:00:00', $shift->ends_at->toDateTimeString());
        $this->assertSame(12.8763, $shift->rate);
        $this->assertSame(103.01, $shift->scheduledPay());
    }

    public function test_the_standard_format_with_a_job_column(): void
    {
        Job::create(['name' => 'Caprinos', 'hourly_rate' => 9, 'default_break_minutes' => 15]);
        Job::create(['name' => 'Poole', 'hourly_rate' => 12]);

        $csv = <<<'CSV'
            Job,Start Date,Start Time,End Date,End Time,Break (mins),Rate (GBP),Location,Notes
            caprinos,11/12/2026,19:00,12/12/2026,04:00,0,9.50,,Covering for Sam
            Poole,16/12/2026,22:00,,06:00,,,Wessex Gate,
            Caprinos,12/12/2026,17:00,,03:00,,,,
            CSV;

        $result = ShiftCsv::import($csv);

        $this->assertSame(3, $result['created']);

        [$first, $second, $third] = Shift::query()->with('job')->orderBy('starts_at')->get();
        $this->assertSame('Caprinos', $first->job->name);
        $this->assertSame(9.5, $first->rate);
        $this->assertSame('Covering for Sam', $first->notes);
        $this->assertSame(15, $second->break_minutes, 'Empty break uses the job default');
        $this->assertSame('2026-12-17 06:00:00', $third->ends_at->toDateTimeString());
    }

    public function test_reimporting_skips_shifts_that_already_exist(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]);
        ShiftCsv::import(self::CAPRINOS, $job);

        $result = ShiftCsv::import(self::CAPRINOS, $job);

        $this->assertSame(0, $result['created']);
        $this->assertSame(3, $result['duplicates']);
        $this->assertSame(3, Shift::count());
    }

    public function test_hours_that_dont_match_the_times_are_flagged(): void
    {
        $job = Job::create(['name' => 'Caprinos', 'hourly_rate' => 9]);

        $result = ShiftCsv::import("Date,Start,End,Hours\n19/11/2026,17:00,03:00,9", $job);

        $this->assertSame(1, $result['flagged']);
        $this->assertStringContainsString('CSV says 9h, the times give 10h', Shift::first()->notes);
    }

    public function test_bad_rows_are_skipped_with_a_reason(): void
    {
        Job::create(['name' => 'Caprinos']);

        $csv = <<<'CSV'
            Job,Start Date,Start Time,End Time
            Caprinos,31/02/2026,17:00,03:00
            Caprinos,19/11/2026,25:00,03:00
            Nobody,19/11/2026,17:00,03:00
            Caprinos,19/11/2026,17:00,03:00
            CSV;

        $result = ShiftCsv::import($csv);

        $this->assertSame(1, $result['created']);
        $this->assertCount(3, $result['skipped']);
        $this->assertStringStartsWith('Line 2: "31/02/2026" isn\'t a date', $result['skipped'][0]);
        $this->assertStringStartsWith('Line 3: "25:00" isn\'t a time', $result['skipped'][1]);
        $this->assertStringStartsWith('Line 4: no job called "Nobody"', $result['skipped'][2]);
    }

    public function test_a_file_without_the_required_columns_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Missing column(s): Start Time, End Time');

        ShiftCsv::import("Date,Hours\n19/11/2026,10");
    }
}
