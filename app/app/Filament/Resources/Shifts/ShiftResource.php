<?php

namespace App\Filament\Resources\Shifts;

use App\Enums\ShiftStatus;
use App\Filament\Resources\Shifts\Pages\LogShift;
use App\Filament\Resources\Shifts\Pages\ManageShifts;
use App\Models\Job;
use App\Models\Shift;
use App\Support\Format;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ShiftResource extends Resource
{
    protected static ?string $model = Shift::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 1;

    /** The scheduled side of a shift. Actual times are logged on the LogShift page. */
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('job_id')
                    ->label('Job')
                    ->options(fn (): array => Job::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => Job::query()->active()->count() === 1 ? Job::query()->active()->value('id') : null)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $set('break_minutes', Job::find($state)?->default_break_minutes ?? 0)),
                DatePicker::make('date')->required()->native(false)->displayFormat('D j M Y')->default(today()),
                TimePicker::make('start_time')->label('Start')->seconds(false)->required(),
                TimePicker::make('end_time')
                    ->label('End')
                    ->seconds(false)
                    ->required()
                    ->helperText('Earlier than the start means the next day.'),
                TextInput::make('break_minutes')->label('Break')->numeric()->integer()->minValue(0)->suffix('min')->default(0)->required(),
                TextInput::make('rate')
                    ->numeric()
                    ->minValue(0)
                    ->step(0.01)
                    ->prefix('£')
                    ->placeholder('Job rate')
                    ->helperText('Only if this shift pays differently.'),
                TextInput::make('location')->maxLength(255),
                Select::make('status')
                    ->options(ShiftStatus::class)
                    ->required()
                    ->visibleOn('edit'),
                Textarea::make('notes')->rows(3)->columnSpanFull(),
            ]);
    }

    /** Record → form state. */
    public static function formData(Shift $shift): array
    {
        return [
            'job_id' => $shift->job_id,
            'date' => $shift->starts_at->toDateString(),
            'start_time' => $shift->starts_at->format('H:i'),
            'end_time' => $shift->ends_at->format('H:i'),
            'break_minutes' => $shift->break_minutes,
            'rate' => $shift->rate,
            'location' => $shift->location,
            'status' => $shift->status,
            'notes' => $shift->notes,
        ];
    }

    /** Form state → attributes. */
    public static function attributes(array $data): array
    {
        [$startsAt, $endsAt] = Shift::resolveTimes($data['date'], substr($data['start_time'], 0, 5), substr($data['end_time'], 0, 5));

        unset($data['date'], $data['start_time'], $data['end_time']);

        return ['starts_at' => $startsAt, 'ends_at' => $endsAt] + $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('job'))
            ->columns([
                TextColumn::make('starts_at')
                    ->label('Date')
                    ->date('D j M')
                    ->description(fn (Shift $record): string => $record->job->name)
                    ->sortable(),
                TextColumn::make('scheduled')
                    ->state(fn (Shift $record): string => $record->scheduledRange())
                    ->description(fn (Shift $record): string => Format::hours($record->scheduled_minutes)),
                TextColumn::make('actual')
                    ->state(fn (Shift $record): string => $record->actualRange() ?? ($record->status === ShiftStatus::Missed ? 'Missed' : '—'))
                    ->description(fn (Shift $record): ?string => $record->actual_minutes === null ? null : Format::hours($record->actual_minutes)),
                TextColumn::make('difference')
                    ->label('Diff')
                    ->state(fn (Shift $record): string => Format::difference($record->differenceMinutes()))
                    ->color(fn (Shift $record): string => match (true) {
                        ($record->differenceMinutes() ?? 0) > 0 => 'success',
                        ($record->differenceMinutes() ?? 0) < 0 => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('pay')
                    ->state(fn (Shift $record): string => Format::money($record->status === ShiftStatus::Worked ? $record->actualPay() : $record->scheduledPay()))
                    ->description(fn (Shift $record): string => match (true) {
                        $record->paid_at !== null => 'paid '.$record->paid_at->format('j M'),
                        $record->isUnpaid() => 'unpaid',
                        default => 'expected',
                    })
                    ->color(fn (Shift $record): ?string => $record->paid_at !== null ? 'success' : null)
                    ->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (Shift $record): string => $record->needsTimes() ? 'Needs times' : $record->status->getLabel())
                    ->color(fn (Shift $record): string => $record->needsTimes() ? 'warning' : $record->status->getColor()),
                TextColumn::make('location')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('notes')->limit(40)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('starts_at', 'desc')
            ->filters([
                SelectFilter::make('job_id')->label('Job')->relationship('job', 'name'),
                SelectFilter::make('status')->options(ShiftStatus::class)->multiple(),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from'),
                        DatePicker::make('until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, $date) => $query->where('date', '>=', substr($date, 0, 10)))
                        ->when($data['until'] ?? null, fn (Builder $query, $date) => $query->where('date', '<=', substr($date, 0, 10)))),
            ])
            ->recordActions([
                Action::make('confirm')
                    ->label('Confirm')
                    ->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (Shift $record): bool => $record->status === ShiftStatus::Draft)
                    ->action(fn (Shift $record) => $record->markAs(ShiftStatus::Scheduled)),
                Action::make('worked')
                    ->label('Worked as scheduled')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Shift $record): bool => $record->status === ShiftStatus::Scheduled && $record->hasStarted())
                    ->action(function (Shift $record): void {
                        $record->markWorkedAsScheduled();
                        Notification::make()->title('Logged as worked as scheduled')->success()->send();
                    }),
                Action::make('log')
                    ->label(fn (Shift $record): string => $record->status === ShiftStatus::Worked ? 'Change times' : 'Log times')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (Shift $record): string => static::getUrl('log', ['record' => $record]))
                    ->visible(fn (Shift $record): bool => in_array($record->status, [ShiftStatus::Scheduled, ShiftStatus::Worked], true) && $record->hasStarted()),
                Action::make('paid')
                    ->label('Mark paid')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->color('success')
                    ->visible(fn (Shift $record): bool => $record->isUnpaid())
                    ->action(function (Shift $record): void {
                        $record->markPaid();
                        Notification::make()->title('Marked as paid')->success()->send();
                    }),
                ActionGroup::make([
                    Action::make('unpaid')
                        ->label('Mark unpaid')
                        ->icon(Heroicon::OutlinedBanknotes)
                        ->visible(fn (Shift $record): bool => $record->paid_at !== null)
                        ->action(fn (Shift $record) => $record->markPaid(false)),
                    Action::make('missed')
                        ->label('Missed')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (Shift $record): bool => in_array($record->status, [ShiftStatus::Scheduled, ShiftStatus::Worked], true))
                        ->requiresConfirmation()
                        ->action(fn (Shift $record) => $record->markAs(ShiftStatus::Missed)),
                    Action::make('cancel')
                        ->label('Cancelled')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->visible(fn (Shift $record): bool => $record->status === ShiftStatus::Scheduled)
                        ->requiresConfirmation()
                        ->modalDescription('Taken off the rota: it no longer counts as scheduled.')
                        ->action(fn (Shift $record) => $record->markAs(ShiftStatus::Cancelled)),
                    Action::make('reset')
                        ->label('Back to scheduled')
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->visible(fn (Shift $record): bool => in_array($record->status, [ShiftStatus::Worked, ShiftStatus::Missed, ShiftStatus::Cancelled], true))
                        ->requiresConfirmation()
                        ->action(fn (Shift $record) => $record->markAs(ShiftStatus::Scheduled)),
                    EditAction::make()
                        ->mutateRecordDataUsing(fn (array $data, Shift $record): array => static::formData($record))
                        ->mutateDataUsing(fn (array $data): array => static::attributes($data)),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('confirm')
                        ->label('Confirm drafts')
                        ->icon(Heroicon::OutlinedCheck)
                        ->action(fn (Collection $records) => $records
                            ->filter(fn (Shift $shift): bool => $shift->status === ShiftStatus::Draft)
                            ->each->markAs(ShiftStatus::Scheduled)),
                    BulkAction::make('worked')
                        ->label('Mark worked as scheduled')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Drafts and scheduled shifts that have started are logged as worked at their scheduled times. Others are left as they are.')
                        ->action(function (Collection $records): void {
                            $shifts = $records->filter(fn (Shift $shift): bool => in_array($shift->status, [ShiftStatus::Draft, ShiftStatus::Scheduled], true)
                                && $shift->hasStarted());
                            $shifts->each->markWorkedAsScheduled();
                            Notification::make()->title("Logged {$shifts->count()} shift(s) as worked")->success()->send();
                        }),
                    BulkAction::make('paid')
                        ->label('Mark paid')
                        ->icon(Heroicon::OutlinedBanknotes)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Worked shifts are marked as paid today. Others are left as they are.')
                        ->action(function (Collection $records): void {
                            $shifts = $records->filter(fn (Shift $shift): bool => $shift->isUnpaid());
                            $shifts->each->markPaid();
                            Notification::make()->title("Marked {$shifts->count()} shift(s) as paid")->success()->send();
                        }),
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageShifts::route('/'),
            'log' => LogShift::route('/{record}/log'),
        ];
    }
}
