<?php

namespace App\Filament\Resources\Billing\Pages;

use App\Filament\Pages\Billing\BulkGenerateMonthlyRent;
use App\Filament\Resources\Billing\RentDemandsResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListRentDemands extends ListRecords
{
    protected static string $resource = RentDemandsResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulkGenerateRent')
                ->label('Bulk Generate Rent')
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->visible(fn (): bool => BulkGenerateMonthlyRent::canAccess()
                    && (auth()->user()?->can('billing.rent.generate') || auth()->user()?->hasAnyRole(['Business Owner', 'Accountant']) || (bool) auth()->user()?->roles->isEmpty()))
                ->url(BulkGenerateMonthlyRent::getUrl()),
        ];
    }
}
