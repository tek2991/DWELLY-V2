<?php

namespace App\Filament\Resources\Billing\MaintenanceQuotationResource\Pages;

use App\Filament\Resources\Billing\MaintenanceQuotationResource;
use App\Filament\Resources\Billing\MaintenanceQuotationResource\Pages\Concerns\HasMaintenanceQuotationWorkflowHeader;
use App\Filament\Resources\Billing\MaintenanceQuotationResource\Schemas\MaintenanceQuotationForm;
use BackedEnum;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class ManageClientQuotation extends EditRecord
{
    use HasMaintenanceQuotationWorkflowHeader;

    protected static string $resource = MaintenanceQuotationResource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?string $navigationLabel = '2. Quotation & Pricing';

    protected static ?string $title = 'Maintenance Quotation – Client Pricing & Official PDF';

    public function form(Schema $schema): Schema
    {
        return MaintenanceQuotationForm::configurePricingForm($schema);
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $quote = $this->getRecord();

        if ($quote?->maintenanceRequest?->payer_type?->isDwellyAbsorbed()) {
            redirect(ManageQuotationWorkOrders::getUrl(['record' => $quote]));

            return;
        }

        abort_unless(
            $quote && (auth()->user()?->can('applyMargin', $quote) ?? false),
            403,
            'Quotation & Pricing is restricted to Accountant, City Manager, and Business Owner.'
        );
    }

    protected function getFormActions(): array
    {
        return [];
    }
}
