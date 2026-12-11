<?php

namespace App\Support;

use App\Enums\ShiftStatus;
use App\Models\Job;
use App\Models\Shift;
use Carbon\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Reads a rota CSV into draft shifts. The format is in docs/CSV.md:
 *
 *   Job,Start Date,Start Time,End Date,End Time,Break (mins),Rate (GBP),Location,Notes
 *
 * Headers are matched loosely (case, spaces and "(…)" are ignored, and common
 * names such as "Date", "Start", "End" work too), so employer exports import
 * as they are. Hours and Pay columns are not stored: they are checked against
 * the times, and a mismatch is noted on the shift. Lines without a date, such
 * as a TOTAL line, are skipped.
 */
final class ShiftCsv
{
    /** Our column => header names that mean it, after normalising. */
    private const COLUMNS = [
        'job' => ['job', 'employer', 'company'],
        'start_date' => ['start date', 'date', 'shift date'],
        'start_time' => ['start time', 'start', 'from'],
        'end_date' => ['end date'],
        'end_time' => ['end time', 'end', 'to', 'finish'],
        'break' => ['break', 'break mins', 'break minutes', 'unpaid break'],
        'rate' => ['rate', 'hourly rate'],
        'location' => ['location', 'site', 'store'],
        'notes' => ['notes', 'note', 'comments'],
        'hours' => ['hours', 'total hours'],
        'pay' => ['pay', 'total pay'],
    ];

    private const REQUIRED = ['start_date' => 'Start Date', 'start_time' => 'Start Time', 'end_time' => 'End Time'];

    /**
     * Create a draft shift for every new row.
     *
     * @return array{created: int, duplicates: int, skipped: list<string>, flagged: int}
     *
     * @throws InvalidArgumentException when the file has no usable header.
     */
    public static function import(string $contents, ?Job $job = null): array
    {
        $result = ['created' => 0, 'duplicates' => 0, 'skipped' => [], 'flagged' => 0];
        $seen = [];

        foreach (self::rows($contents) as $line => $row) {
            try {
                $attributes = self::toShift($row, $job);
            } catch (InvalidArgumentException $e) {
                $result['skipped'][] = "Line {$line}: {$e->getMessage()}";

                continue;
            }

            $key = $attributes['job_id'].'|'.$attributes['starts_at']->toDateTimeString();

            $exists = isset($seen[$key]) || Shift::query()
                ->where('job_id', $attributes['job_id'])
                ->where('starts_at', $attributes['starts_at'])
                ->where('status', '!=', ShiftStatus::Cancelled)
                ->exists();

            if ($exists) {
                $result['duplicates']++;

                continue;
            }

            $seen[$key] = true;
            Shift::create($attributes);
            $result['created']++;
            $result['flagged'] += filled($attributes['notes']) && str_contains($attributes['notes'], 'Check:') ? 1 : 0;
        }

        return $result;
    }

    /**
     * Data lines keyed by their line number in the file, each mapped to our column names.
     *
     * @return array<int, array<string, string>>
     */
    public static function rows(string $contents): array
    {
        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
        $lines = preg_split('/\r\n|\r|\n/', trim($contents));
        $headerLine = $lines[0] ?? '';
        $delimiter = substr_count($headerLine, ';') > substr_count($headerLine, ',') ? ';' : ',';

        $map = self::mapHeader(str_getcsv($headerLine, $delimiter, '"', ''));
        $missing = array_diff_key(self::REQUIRED, $map);

        if ($missing !== []) {
            throw new InvalidArgumentException('Missing column(s): '.implode(', ', $missing).'. See the CSV format in docs/CSV.md.');
        }

        $rows = [];

        foreach (array_slice($lines, 1, preserve_keys: true) as $index => $line) {
            $cells = str_getcsv($line, $delimiter, '"', '');
            $row = array_map(fn (int $position): string => trim($cells[$position] ?? ''), $map);

            // Blank lines and lines without a date (a TOTAL line, for example) aren't shifts.
            if ($row['start_date'] === '') {
                continue;
            }

            $rows[$index + 1] = $row;
        }

        return $rows;
    }

    /** @return array<string, mixed> Attributes for Shift::create(). */
    private static function toShift(array $row, ?Job $defaultJob): array
    {
        $job = filled($row['job'] ?? null) ? Job::named($row['job']) : $defaultJob;

        if ($job === null) {
            throw new InvalidArgumentException(filled($row['job'] ?? null)
                ? "no job called \"{$row['job']}\". Add it under Jobs first."
                : 'no job. Add a Job column or choose a job when uploading.');
        }

        $date = self::date($row['start_date']);
        $endDate = filled($row['end_date'] ?? null) ? self::date($row['end_date']) : null;
        [$startsAt, $endsAt] = Shift::resolveTimes($date, self::time($row['start_time']), self::time($row['end_time']), $endDate);

        if ($endsAt->lte($startsAt)) {
            throw new InvalidArgumentException('the shift ends before it starts.');
        }

        $break = filled($row['break'] ?? null) ? self::number($row['break'], 'Break') : $job->default_break_minutes;
        $minutes = (int) round(($endsAt->getTimestamp() - $startsAt->getTimestamp()) / 60) - (int) $break;
        $paidHours = ($minutes + ($job->paid_breaks ? (int) $break : 0)) / 60;
        $csvHours = filled($row['hours'] ?? null) ? self::number($row['hours'], 'Hours') : null;
        $csvPay = filled($row['pay'] ?? null) ? self::number($row['pay'], 'Pay') : null;

        $rate = match (true) {
            filled($row['rate'] ?? null) => self::number($row['rate'], 'Rate'),
            $csvPay !== null && $paidHours > 0 => round($csvPay / $paidHours, 4),
            default => null,
        };

        $checks = [];

        if ($csvHours !== null && abs($csvHours - $minutes / 60) > 0.02) {
            $checks[] = "CSV says {$csvHours}h, the times give ".Format::hours($minutes);
        }

        if ($csvPay !== null && $rate !== null && abs($csvPay - round($paidHours * $rate, 2)) > 0.02) {
            $checks[] = 'CSV says '.Format::money($csvPay).', the times give '.Format::money($paidHours * $rate);
        }

        return [
            'job_id' => $job->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'break_minutes' => (int) $break,
            // Only keep a rate that differs from the job's, so changing the job's rate still applies.
            'rate' => $rate !== null && abs($rate - (float) $job->hourly_rate) >= 0.00005 ? $rate : null,
            'location' => Str::limit($row['location'] ?? '', 255, '') ?: null,
            'notes' => trim(implode("\n", array_filter([
                $checks ? 'Check: '.implode('; ', $checks).'.' : null,
                $row['notes'] ?? null,
            ]))) ?: null,
            'status' => ShiftStatus::Draft,
            'source' => 'import',
        ];
    }

    /** @return array<string, int> Our column => position in the file. */
    private static function mapHeader(array $header): array
    {
        $map = [];

        foreach ($header as $position => $name) {
            $normalised = Str::of((string) $name)->lower()->replaceMatches('/\(.*?\)/', '')->squish()->toString();

            foreach (self::COLUMNS as $column => $names) {
                if (! isset($map[$column]) && in_array($normalised, $names, true)) {
                    $map[$column] = $position;

                    break;
                }
            }
        }

        return $map;
    }

    private static function date(string $value): Carbon
    {
        foreach (['!d/m/Y', '!Y-m-d', '!d/m/y', '!d-m-Y', '!d.m.Y'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $value);
            } catch (Throwable) {
                continue;
            }

            // Rejects dates PHP would roll over, such as 31/02 becoming 3 March.
            if ($date !== null && $date->format(ltrim($format, '!')) === self::pad($value)) {
                return $date;
            }
        }

        throw new InvalidArgumentException("\"{$value}\" isn't a date. Use DD/MM/YYYY.");
    }

    /** "9:00", "09:00" or "09:00:00" → "09:00". */
    private static function time(string $value): string
    {
        if (! preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2})?$/', $value, $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            throw new InvalidArgumentException("\"{$value}\" isn't a time. Use 24-hour HH:MM.");
        }

        return sprintf('%02d:%s', $m[1], $m[2]);
    }

    private static function number(string $value, string $column): float
    {
        $clean = str_replace([',', '£', ' '], '', $value);

        if (! is_numeric($clean) || (float) $clean < 0) {
            throw new InvalidArgumentException("{$column} \"{$value}\" isn't a number.");
        }

        return (float) $clean;
    }

    /** "1/2/2026" → "01/02/2026" so a parsed date can be compared with what was written. */
    private static function pad(string $value): string
    {
        return preg_replace_callback('/(?<!\d)(\d)(?!\d)/', fn (array $m): string => '0'.$m[1], $value);
    }
}
