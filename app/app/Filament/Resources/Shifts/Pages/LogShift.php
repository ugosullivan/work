<?php

namespace App\Filament\Resources\Shifts\Pages;

use App\Enums\ShiftStatus;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Models\Shift;
use App\Support\Format;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Enter what you actually worked. The shift reminder opens this page, so it
 * is kept short for a phone: two times, a break, and one-tap alternatives.
 *
 * @property Shift $record
 */
class LogShift extends EditRecord
{
    protected static string $resource = ShiftResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Log shift';
    }

    public function getSubheading(): ?string
    {
        return $this->record->label();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('scheduled')
                    ->state(fn (): string => $this->record->scheduledRange().' · '.Format::hours($this->record->scheduled_minutes)
                        .($this->record->break_minutes ? " after a {$this->record->break_minutes} min break" : ''))
                    ->columnSpanFull(),
                TimePicker::make('actual_start')->label('Started')->seconds(false)->required(),
                TimePicker::make('actual_end')->label('Finished')->seconds(false)->required(),
                TextInput::make('actual_break_minutes')->label('Break')->numeric()->integer()->minValue(0)->suffix('min')->required(),
                Textarea::make('notes')->rows(2)->columnSpanFull(),
            ]);
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $shift = $this->record;

        return [
            'actual_start' => ($shift->actual_starts_at ?? $shift->starts_at)->format('H:i'),
            'actual_end' => ($shift->actual_ends_at ?? $shift->ends_at)->format('H:i'),
            'actual_break_minutes' => $shift->actual_break_minutes ?? $shift->break_minutes,
            'notes' => $shift->notes,
        ];
    }

    /** @param  Shift  $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->notes = $data['notes'] ?? null;
        $record->logActual(substr($data['actual_start'], 0, 5), substr($data['actual_end'], 0, 5), (int) $data['actual_break_minutes']);

        return $record;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        $shift = $this->record;

        return 'Logged '.Format::hours($shift->actual_minutes).' ('.Format::difference($shift->differenceMinutes()).')';
    }

    protected function getRedirectUrl(): ?string
    {
        return ShiftResource::getUrl();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('worked')
                ->label('Worked as scheduled')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->action(function (): void {
                    $this->record->markWorkedAsScheduled();
                    $this->redirect(ShiftResource::getUrl());
                }),
            Action::make('missed')
                ->label('Missed')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->requiresConfirmation()
                ->action(function (): void {
                    $this->record->markAs(ShiftStatus::Missed);
                    $this->redirect(ShiftResource::getUrl());
                }),
        ];
    }
}
