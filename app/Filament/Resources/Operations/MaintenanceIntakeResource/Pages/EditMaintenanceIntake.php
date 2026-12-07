<?php

namespace App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages;

use App\Filament\Resources\Operations\MaintenanceIntakeResource;
use Filament\Resources\Pages\EditRecord;

class EditMaintenanceIntake extends EditRecord
{
    protected static string $resource = MaintenanceIntakeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MaintenanceIntakeResource::makeConvertAction(),
            MaintenanceIntakeResource::makeRejectAction(),
        ];
    }
}
