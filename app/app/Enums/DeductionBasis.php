<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How often a job's fixed deduction (for example Caprinos' insurance) is taken.
 * Weekly and monthly ones are only taken in weeks or months with at least one
 * worked shift, and are counted on the first worked shift of that week or month.
 */
enum DeductionBasis: string implements HasLabel
{
    case PerShift = 'shift';
    case PerWeek = 'week';
    case PerMonth = 'month';

    public function getLabel(): string
    {
        return match ($this) {
            self::PerShift => 'Per shift worked',
            self::PerWeek => 'Per week worked',
            self::PerMonth => 'Per month worked',
        };
    }
}
