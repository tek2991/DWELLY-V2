<?php

namespace App\Filament\Resources\Operations;

use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Maintenance\Services\MaintenancePaymentService;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\CreateMaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\EditMaintenanceRequest;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Pages\ListMaintenanceRequests;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\RepairExecutionRelationManager;
use App\Filament\Resources\Operations\MaintenanceRequestResource\RelationManagers\VerificationAuditRelationManager;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Schemas\MaintenanceRequestForm;
use App\Filament\Resources\Operations\MaintenanceRequestResource\Tables\MaintenanceRequestsTable;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Tek2991\Accounting\Facades\Accounting;
use Tek2991\Accounting\Models\Account;

class MaintenanceRequestResource extends Resource
{
    protected static ?string $model = MaintenanceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static \UnitEnum|string|null $navigationGroup = 'Maintenance & Field Ops';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return MaintenanceRequestForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MaintenanceRequestsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
            RepairExecutionRelationManager::class,
            VerificationAuditRelationManager::class,
            PaymentsRelationManager::class,
        ];
    }

    public static function getRecordPaymentAction(string $name = 'recordPayment', ?MaintenanceRequest $fixedRecord = null, ?string $clientQuoteId = null): Action
    {
        $resolveRecord = function (mixed $record = null) use ($fixedRecord): ?MaintenanceRequest {
            if ($fixedRecord) {
                return $fixedRecord;
            }

            return $record instanceof MaintenanceRequest ? $record : null;
        };

        return Action::make($name)
            ->label('Record Payment')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(function (mixed $record = null) use ($resolveRecord): bool {
                $target = $resolveRecord($record);
                if (! $target) {
                    return false;
                }

                if ($target->is_direct_vendor || (bool) $target->payer_type?->isDwellyAbsorbed()) {
                    return false;
                }

                return (auth()->user()?->can('recordPayment', $target) ?? false)
                    && (filled($target->owner_id) || filled($target->tenant_id) || filled($target->opportunity?->owner_party_id) || filled($target->mou?->party_id));
            })
            ->authorize(function (mixed $record = null) use ($resolveRecord): bool {
                $target = $resolveRecord($record);

                return (bool) ($target && (auth()->user()?->can('recordPayment', $target) ?? false));
            })
            ->modalHeading(fn (mixed $record = null) => 'Record Maintenance Payment — #'.($resolveRecord($record)?->ticket_number ?? ''))
            ->form([
                TextInput::make('amount')
                    ->label('Payment Amount')
                    ->numeric()
                    ->minValue(0.01)
                    ->prefix('₹')
                    ->required(),
                Select::make('payment_account_id')
                    ->label('Deposit To (Bank / Cash Account)')
                    ->options(fn () => Account::bankAndCashOptionsWithDefault())
                    ->default(fn () => Accounting::getDefaultBankAccountId())
                    ->allowHtml()
                    ->searchable()
                    ->preload()
                    ->required(),
                Select::make('payment_method')
                    ->label('Payment Mode')
                    ->options([
                        'bank_transfer' => 'Bank Transfer / NEFT / IMPS',
                        'upi' => 'UPI',
                        'cheque' => 'Cheque',
                        'cash' => 'Cash',
                    ])
                    ->default('bank_transfer')
                    ->required(),
                DatePicker::make('payment_date')
                    ->label('Payment Date')
                    ->default(now())
                    ->required(),
                TextInput::make('reference')
                    ->label('Transaction Reference / UTR')
                    ->placeholder('e.g. UTR12345678'),
                Textarea::make('notes')
                    ->label('Payment Remarks')
                    ->rows(2),
            ])
            ->action(function (mixed $record = null, array $data = []) use ($resolveRecord, $clientQuoteId): void {
                $target = $resolveRecord($record);
                abort_unless($target && (auth()->user()?->can('recordPayment', $target) ?? false), 403, 'Unauthorized to record maintenance payment.');

                if ($clientQuoteId) {
                    $data['maintenance_client_quote_id'] = $clientQuoteId;
                }

                $payment = app(MaintenancePaymentService::class)->recordPayment($target, $data);

                Notification::make()
                    ->title('Payment Recorded')
                    ->body("Receipt {$payment->receipt_number} generated for ₹".number_format((float) $payment->amount, 2).'.')
                    ->success()
                    ->send();
            });
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', MaintenanceRequest::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create', MaintenanceRequest::class) ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can('update', $record) ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->can('delete', $record) ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMaintenanceRequests::route('/'),
            'create' => CreateMaintenanceRequest::route('/create'),
            'edit' => EditMaintenanceRequest::route('/{record}/edit'),
        ];
    }
}
