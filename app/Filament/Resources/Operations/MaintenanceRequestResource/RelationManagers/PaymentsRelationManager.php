<?php

namespace App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers;

use App\Domain\Maintenance\Models\MaintenancePayment;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments & Receipts';

    public static function getIcon(\Illuminate\Database\Eloquent\Model $ownerRecord, string $pageClass): ?string
    {
        return 'heroicon-o-banknotes';
    }

    public function table(Table $table): Table
    {
        /** @var MaintenanceRequest $owner */
        $owner = $this->getOwnerRecord();

        return $table
            ->recordTitleAttribute('receipt_number')
            ->defaultSort('payment_date', 'desc')
            ->description(function () use ($owner): string {
                $totalPaid = $owner->getTotalPaidAmount();
                $totalInvoiced = $owner->getTotalInvoicedAmount();

                if ($totalInvoiced > 0) {
                    $balance = max(0, round($totalInvoiced - $totalPaid, 2));

                    return 'Invoiced: ₹'.number_format($totalInvoiced, 2).' • Total Paid: ₹'.number_format($totalPaid, 2).' • Balance: ₹'.number_format($balance, 2);
                }

                return 'Pre-Invoice Collections Total Paid: ₹'.number_format($totalPaid, 2);
            })
            ->columns([
                TextColumn::make('receipt_number')
                    ->label('Receipt #')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('clientQuote.quote_number')
                    ->label('Quote #')
                    ->placeholder('—')
                    ->badge()
                    ->color('info'),
                TextColumn::make('payment_date')
                    ->label('Date')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('party.display_name')
                    ->label('Paid By')
                    ->default('—'),
                TextColumn::make('payment_method')
                    ->label('Mode')
                    ->formatStateUsing(fn (?string $state) => ucfirst(str_replace('_', ' ', $state ?? 'bank_transfer')))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('reference')
                    ->label('Reference / UTR')
                    ->placeholder('—'),
                TextColumn::make('amount')
                    ->label('Amount')
                    ->money('INR')
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('invoice.invoice_number')
                    ->label('Invoice')
                    ->placeholder('Pre-Invoice')
                    ->badge()
                    ->color(fn (?MaintenancePayment $record) => $record?->invoice_id ? 'success' : 'warning'),
            ])
            ->headerActions([
                MaintenanceRequestResource::getRecordPaymentAction('recordPaymentInTable', $owner),
            ])
            ->recordActions([
                Action::make('downloadReceipt')
                    ->label('Receipt PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('primary')
                    ->url(fn (MaintenancePayment $record): string => route('billing.maintenance_payment.receipt', $record))
                    ->openUrlInNewTab(),
            ])
            ->emptyStateHeading('No payments recorded yet')
            ->emptyStateDescription('Record client payments towards this maintenance ticket before or after the invoice is raised.');
    }
}
