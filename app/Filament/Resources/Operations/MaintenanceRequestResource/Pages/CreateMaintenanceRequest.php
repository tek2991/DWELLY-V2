<?php

namespace App\Filament\Resources\Operations\MaintenanceRequestResource\Pages;

use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Opportunity\Models\Opportunity;
use App\Filament\Resources\Operations\MaintenanceRequestResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMaintenanceRequest extends CreateRecord
{
    protected static string $resource = MaintenanceRequestResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['owner_id']) && ! empty($data['opportunity_id'])) {
            $data['owner_id'] = Opportunity::find($data['opportunity_id'])?->owner_party_id;
        }

        $data['created_by_id'] = auth()->id();
        $data['status'] = ! empty($data['vendor_party_id'])
            ? MaintenanceStatus::VENDOR_ASSIGNED
            : MaintenanceStatus::CREATED;

        if (! empty($data['vendor_party_id'])) {
            $data['assigned_at'] = now();
        }

        if (! (auth()->user()?->can('attributeFault', new MaintenanceRequest()) ?? false)) {
            unset($data['payer_type'], $data['is_direct_vendor']);
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
