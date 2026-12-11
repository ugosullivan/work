<?php

namespace App\Filament\Resources\Jobs;

use App\Enums\DeductionBasis;
use App\Filament\Resources\Jobs\Pages\ManageJobs;
use App\Models\Job;
use App\Support\Format;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class JobResource extends Resource
{
    protected static ?string $model = Job::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBriefcase;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->helperText('Must match the Job column in a CSV, if you use one.'),
                TextInput::make('hourly_rate')
                    ->numeric()
                    ->minValue(0)
                    ->step(0.01)
                    ->prefix('£')
                    ->helperText('A shift with its own rate uses that instead.'),
                TextInput::make('default_break_minutes')
                    ->label('Default break')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->suffix('min')
                    ->default(0)
                    ->required(),
                TextInput::make('reminder_minutes')
                    ->label('Remind me after the shift ends')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->suffix('min')
                    ->default(20)
                    ->required(),
                Toggle::make('paid_breaks')->helperText('Breaks are paid, so they count towards pay but not hours worked.'),
                Toggle::make('is_active')->label('Active')->default(true),
                Repeater::make('deductions')
                    ->helperText('Fixed amounts taken off your pay, such as insurance. Weekly and monthly ones are only taken in weeks or months you work.')
                    ->schema([
                        TextInput::make('label')->required()->default('Insurance')->maxLength(100),
                        TextInput::make('amount')->required()->numeric()->minValue(0.01)->step(0.01)->prefix('£'),
                        Select::make('per')->label('Taken')->options(DeductionBasis::class)->default(DeductionBasis::PerMonth->value)->required(),
                    ])
                    ->columns(3)
                    ->defaultItems(0)
                    ->addActionLabel('Add deduction')
                    ->columnSpanFull(),
                Textarea::make('notes')->rows(3)->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('hourly_rate')
                    ->label('Rate')
                    ->formatStateUsing(fn (?float $state): string => $state === null ? '—' : Format::money($state).'/h'),
                TextColumn::make('deductions')
                    ->state(fn (Job $record): string => $record->deductionRules()
                        ->map(fn (array $rule): string => "{$rule['label']} ".Format::money($rule['amount']).' '.strtolower($rule['per']->getLabel()))
                        ->implode(', ') ?: '—'),
                TextColumn::make('reminder_minutes')->label('Reminder')->suffix(' min after'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->defaultSort('name')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription('This also deletes every shift for this job.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageJobs::route('/')];
    }
}
