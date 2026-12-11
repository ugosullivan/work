<?php

namespace App\Console\Commands;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use Illuminate\Console\Command;

class CompleteShifts extends Command
{
    protected $signature = 'shifts:complete';

    protected $description = 'Log scheduled shifts that ended over a day ago as worked as scheduled';

    /** How long after a shift ends it is assumed worked, if you haven't logged it. */
    public const AFTER_HOURS = 24;

    public function handle(): int
    {
        // Drafts aren't touched: they still need confirming first.
        Shift::query()->with('job')
            ->where('status', ShiftStatus::Scheduled)
            ->where('ends_at', '<=', now()->subHours(self::AFTER_HOURS))
            ->get()
            ->each(function (Shift $shift): void {
                $shift->markWorkedAsScheduled();
                $this->info("Logged as worked: {$shift->label()}");
            });

        return self::SUCCESS;
    }
}
