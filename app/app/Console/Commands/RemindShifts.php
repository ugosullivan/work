<?php

namespace App\Console\Commands;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use App\Notifications\ShiftEnded;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class RemindShifts extends Command
{
    protected $signature = 'shifts:remind';

    protected $description = 'Send a "log your shift" notification once each scheduled shift has ended';

    public function handle(): int
    {
        // Only shifts that ended in the last day, so importing an old rota doesn't send a burst of reminders.
        Shift::query()->with('job')
            ->where('status', ShiftStatus::Scheduled)
            ->whereNull('reminded_at')
            ->whereBetween('ends_at', [now()->subDay(), now()])
            ->get()
            ->filter(fn (Shift $shift): bool => $shift->ends_at->copy()->addMinutes($shift->job->reminder_minutes)->lte(now()))
            ->each(function (Shift $shift): void {
                Notification::route('ntfy', config('services.ntfy.topic'))->notifyNow(new ShiftEnded($shift));

                $shift->forceFill(['reminded_at' => now()])->saveQuietly();
                $this->info("Reminded: {$shift->label()}");
            });

        return self::SUCCESS;
    }
}
