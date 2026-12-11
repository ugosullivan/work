<?php

namespace App\Filament\Resources;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

/**
 * Shared list page for every resource on the site: one table, with create and
 * edit in modals. Each resource's page subclass only names its resource.
 */
abstract class ManageSimpleRecords extends ManageRecords
{
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
