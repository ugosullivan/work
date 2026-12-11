<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ShiftStatus: string implements HasColor, HasLabel
{
    /** Imported from a CSV and waiting for you to check it. Ignored everywhere else. */
    case Draft = 'draft';

    /** On the rota. Once it has ended it "needs times". */
    case Scheduled = 'scheduled';

    case Worked = 'worked';
    case Missed = 'missed';

    /** Taken off the rota. Counts as neither scheduled nor worked. */
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Cancelled => 'gray',
            self::Scheduled => 'info',
            self::Worked => 'success',
            self::Missed => 'danger',
        };
    }

    /** @return list<self> Statuses that count towards scheduled hours. */
    public static function counted(): array
    {
        return [self::Scheduled, self::Worked, self::Missed];
    }
}
