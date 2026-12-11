<?php

namespace App\Filament\Resources\Shifts\Widgets;

use App\Models\Shift;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class WorkOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Work';

    protected function getStats(): array
    {
        return array_map(
            fn (array $stat): Stat => Stat::make($stat['label'], $stat['value'])
                ->description($stat['description'])
                ->color($stat['color']),
            Shift::stats(),
        );
    }
}
