<?php

namespace App\Notifications;

use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\Shift;
use App\Notifications\Channels\NtfyChannel;
use App\Notifications\Channels\NtfyMessage;
use App\Support\Format;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Sent a few minutes after a shift's scheduled end (the job's reminder_minutes).
 * Tapping it opens the shift's log page. "Worked as scheduled" confirms it from
 * the lock screen through a signed link that only works for this shift.
 */
class ShiftEnded extends Notification
{
    public function __construct(private Shift $shift) {}

    public function via(object $notifiable): array
    {
        return [NtfyChannel::class];
    }

    public function toNtfy(object $notifiable): NtfyMessage
    {
        $shift = $this->shift;
        $logUrl = ShiftResource::getUrl('log', ['record' => $shift]);

        return NtfyMessage::create("{$shift->job->name} · {$shift->scheduledRange()} (".Format::hours($shift->scheduled_minutes).'). When did you actually start and finish?')
            ->title('Log your shift')
            ->tags(['clock3'])
            ->click($logUrl)
            ->httpAction('Worked as scheduled', self::confirmUrl($shift))
            ->viewAction('Adjust times', $logUrl);
    }

    /** POST here marks the shift as worked as scheduled. Valid for 7 days. */
    public static function confirmUrl(Shift $shift): string
    {
        return URL::temporarySignedRoute('shifts.confirm', now()->addDays(7), ['shift' => $shift->id]);
    }
}
