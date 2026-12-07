<?php

namespace App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages;

use App\Domain\Maintenance\Enums\MaintenanceIntakeStatus;
use App\Filament\Resources\Operations\MaintenanceIntakeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMaintenanceIntake extends CreateRecord
{
    protected static string $resource = MaintenanceIntakeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['submitted_by_id'] = auth()->id();
        $data['status'] = MaintenanceIntakeStatus::PENDING_REVIEW;

        return $data;
    }
}
