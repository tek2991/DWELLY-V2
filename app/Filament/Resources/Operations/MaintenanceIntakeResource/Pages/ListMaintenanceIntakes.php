<?php

namespace App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages;

use App\Filament\Resources\Operations\MaintenanceIntakeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMaintenanceIntakes extends ListRecords
{
    protected static string $resource = MaintenanceIntakeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Report Issue'),
        ];
    }
}
