<?php

namespace App\Filament\Resources\Shifts\Pages;

use App\Enums\ShiftStatus;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Filament\Resources\Shifts\Widgets\WorkOverview;
use App\Models\Job;
use App\Models\Shift;
use App\Support\ShiftCsv;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class ManageShifts extends ManageRecords
{
    protected static string $resource = ShiftResource::class;

    protected function getHeaderWidgets(): array
    {
        return [WorkOverview::class];
    }

    public function getTabs(): array
    {
        $drafts = Shift::query()->where('status', ShiftStatus::Draft)->count();
        $needsTimes = Shift::query()->needsTimes()->count();

        return [
            'all' => Tab::make('All'),
            'needs_times' => Tab::make('Needs times')
                ->badge($needsTimes ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->needsTimes()),
            'upcoming' => Tab::make('Upcoming')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ShiftStatus::Scheduled)->where('ends_at', '>', now())),
            'unpaid' => Tab::make('Unpaid')
                ->modifyQueryUsing(fn (Builder $query) => $query->unpaid()),
            'drafts' => Tab::make('Drafts')
                ->badge($drafts ?: null)
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ShiftStatus::Draft)),
        ];
    }

    protected function getHeaderActions(): array
    {
        $drafts = fn (): int => Shift::query()->where('status', ShiftStatus::Draft)->count();

        return [
            CreateAction::make()
                ->label('Add shift')
                ->mutateDataUsing(fn (array $data): array => ShiftResource::attributes($data)),
            $this->importAction(),
            Action::make('confirmDrafts')
                ->label(fn (): string => "Confirm {$drafts()} draft(s)")
                ->icon(Heroicon::OutlinedCheck)
                ->color('success')
                ->visible(fn (): bool => $drafts() > 0)
                ->requiresConfirmation()
                ->modalDescription('Checked the imported shifts? They go on the rota and get reminders.')
                ->action(function (): void {
                    Shift::query()->where('status', ShiftStatus::Draft)->get()->each->markAs(ShiftStatus::Scheduled);
                    Notification::make()->title('Drafts confirmed')->success()->send();
                }),
            ActionGroup::make([
                $this->copyWeekAction(),
                Action::make('discardDrafts')
                    ->label('Discard drafts')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => $drafts() > 0)
                    ->requiresConfirmation()
                    ->action(function (): void {
                        Shift::query()->where('status', ShiftStatus::Draft)->delete();
                        Notification::make()->title('Drafts discarded')->success()->send();
                    }),
            ]),
        ];
    }

    private function importAction(): Action
    {
        return Action::make('import')
            ->label('Import CSV')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalDescription('Rows are added as drafts. Check them in the Drafts tab, then confirm. The format is in docs/CSV.md.')
            ->schema([
                FileUpload::make('file')
                    ->label('CSV file')
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'text/comma-separated-values'])
                    ->maxSize(1024)
                    ->storeFiles(false)
                    ->required(),
                Select::make('job_id')
                    ->label('Job')
                    ->options(fn (): array => Job::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('For rows without a Job column.'),
            ])
            ->action(function (array $data, Action $action): void {
                /** @var TemporaryUploadedFile $file */
                $file = $data['file'];

                try {
                    $result = ShiftCsv::import((string) $file->get(), Job::find($data['job_id'] ?? null));
                } catch (InvalidArgumentException $e) {
                    Notification::make()->title('Could not read the CSV')->body($e->getMessage())->danger()->persistent()->send();
                    $action->halt();

                    return;
                }

                $lines = array_filter([
                    "{$result['created']} draft shift(s) added.",
                    $result['flagged'] ? "{$result['flagged']} have a \"Check:\" note where the file's hours or pay don't match the times." : null,
                    $result['duplicates'] ? "{$result['duplicates']} already existed and were skipped." : null,
                    ...array_slice($result['skipped'], 0, 10),
                    count($result['skipped']) > 10 ? '…and '.(count($result['skipped']) - 10).' more skipped lines.' : null,
                ]);

                Notification::make()
                    ->title('CSV imported')
                    ->body(implode("\n", $lines))
                    ->status($result['skipped'] ? 'warning' : 'success')
                    ->persistent()
                    ->send();

                $this->activeTab = 'drafts';
            });
    }

    /** Copy a week's shifts into another week as scheduled shifts, skipping ones already there. */
    private function copyWeekAction(): Action
    {
        return Action::make('copyWeek')
            ->label('Copy a week')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->modalDescription('Copies every shift in the first week to the same days and times in the second.')
            ->schema([
                DatePicker::make('from')->label('Copy the week of')->default(now()->subWeek()->startOfWeek(CarbonInterface::MONDAY))->required(),
                DatePicker::make('to')->label('Into the week of')->default(now()->startOfWeek(CarbonInterface::MONDAY))->required(),
            ])
            ->action(function (array $data): void {
                $from = Carbon::parse($data['from'])->startOfWeek(CarbonInterface::MONDAY);
                $to = Carbon::parse($data['to'])->startOfWeek(CarbonInterface::MONDAY);
                $offset = (int) $from->diffInDays($to);
                $copied = 0;

                Shift::query()->counted()
                    ->whereBetween('date', [$from->toDateString(), $from->copy()->endOfWeek(CarbonInterface::SUNDAY)->toDateString()])
                    ->get()
                    ->each(function (Shift $shift) use ($offset, &$copied): void {
                        // addDays keeps the wall-clock time, so a copy across a clock change still starts at 17:00.
                        $startsAt = $shift->starts_at->copy()->addDays($offset);

                        $exists = Shift::query()->where('job_id', $shift->job_id)->where('starts_at', $startsAt)
                            ->where('status', '!=', ShiftStatus::Cancelled)->exists();

                        if ($exists) {
                            return;
                        }

                        Shift::create([
                            'job_id' => $shift->job_id,
                            'starts_at' => $startsAt,
                            'ends_at' => $shift->ends_at->copy()->addDays($offset),
                            'break_minutes' => $shift->break_minutes,
                            'rate' => $shift->rate,
                            'location' => $shift->location,
                            'status' => ShiftStatus::Scheduled,
                        ]);
                        $copied++;
                    });

                Notification::make()->title("{$copied} shift(s) copied")->success()->send();
            });
    }
}
