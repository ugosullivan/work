<?php

namespace App\Filament\Pages;

use App\Models\Job;
use App\Support\Format;
use App\Support\WorkPeriod;
use App\Support\WorkTotals;
use BackedEnum;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Hours and pay per job for a period, with a total row. */
class Totals extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 2;

    /** @return array{0: Carbon, 1: Carbon} */
    private function period(?array $filters): array
    {
        $hasDates = filled($filters['dates']['from'] ?? null) || filled($filters['dates']['until'] ?? null);

        return WorkPeriod::resolve(
            $hasDates ? 'custom' : ($filters['period']['value'] ?? 'this_month'),
            $filters['dates']['from'] ?? null,
            $filters['dates']['until'] ?? null,
        );
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?array $filters): array {
                [$from, $to] = $this->period($filters);

                $totals = WorkTotals::between($from, $to, ($filters['job']['value'] ?? null) ? (int) $filters['job']['value'] : null);

                return collect($totals['rows'])
                    ->keyBy(fn (array $row): string => 'job-'.$row['job_id'])
                    ->put('total', $totals['total'])
                    ->all();
            })
            ->heading(function (): string {
                [$from, $to] = $this->period($this->tableFilters);

                return $from->format('j M Y').' – '.$to->format('j M Y');
            })
            ->columns([
                TextColumn::make('job')->weight(fn (array $record): ?string => $record['job_id'] === null ? 'bold' : null),
                TextColumn::make('days_worked')
                    ->label('Days')
                    ->formatStateUsing(fn (array $record): string => "{$record['days_worked']} of {$record['days_scheduled']}"),
                TextColumn::make('scheduled_minutes')->label('Scheduled')->formatStateUsing(fn (int $state): string => Format::hours($state)),
                TextColumn::make('actual_minutes')->label('Worked')->formatStateUsing(fn (int $state): string => Format::hours($state)),
                TextColumn::make('difference_minutes')
                    ->label('Diff')
                    ->formatStateUsing(fn (int $state): string => Format::difference($state))
                    ->color(fn (int $state): string => $state > 0 ? 'success' : ($state < 0 ? 'danger' : 'gray')),
                TextColumn::make('needs_times')
                    ->label('Needs times')
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray')
                    ->toggleable(),
                TextColumn::make('scheduled_pay')->label('Expected')->formatStateUsing(fn ($state): string => Format::money($state))->toggleable(),
                TextColumn::make('gross_pay')->label('Gross')->formatStateUsing(fn ($state): string => Format::money($state)),
                TextColumn::make('deductions')->formatStateUsing(fn ($state): string => $state > 0 ? '−'.Format::money($state) : '—'),
                TextColumn::make('net_pay')->label('Net')->formatStateUsing(fn ($state): string => Format::money($state))->weight('bold'),
            ])
            ->filters([
                SelectFilter::make('period')
                    ->options(WorkPeriod::options())
                    ->default('this_month')
                    ->selectablePlaceholder(false),
                Filter::make('dates')
                    ->label('Custom dates')
                    ->schema([
                        DatePicker::make('from')->label('Custom from'),
                        DatePicker::make('until')->label('Custom until'),
                    ]),
                SelectFilter::make('job')
                    ->options(fn (): array => Job::query()->orderBy('name')->pluck('name', 'id')->all()),
            ], layout: FiltersLayout::AboveContent)
            ->paginated(false)
            ->emptyStateHeading('No shifts in this period');
    }
}
