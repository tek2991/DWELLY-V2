<?php

namespace App\Filament\Resources\Operations\MaintenanceRequestResource\Schemas;

use App\Domain\Maintenance\Enums\MaintenanceExtensionStatus;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Maintenance\Models\MaintenanceRequestDateLog;
use App\Domain\Maintenance\Services\MaintenanceBillingService;
use App\Domain\Mou\Models\Mou;
use App\Domain\Opportunity\Enums\OpportunityStatus;
use App\Domain\Opportunity\Models\Opportunity;
use App\Domain\Property\Models\Property;
use App\Filament\Resources\Billing\MaintenanceQuotationResource;
use App\Filament\Resources\Operations\AuditResource;
use App\Filament\Resources\Operations\MaintenanceRequestResource;
use App\Models\User;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class MaintenanceRequestForm
{
    public static function isOverviewReadOnlyForCurrentUser(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return true;
        }

        return $user->hasRole('Operations Executive')
            && ! $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager', 'Demand Manager', 'admin']);
    }

    public static function makeChangeDateAction(string $name): Action
    {
        return Action::make($name)
            ->label('Change Date')
            ->icon('heroicon-o-calendar-days')
            ->color('primary')
            ->visible(fn (?MaintenanceRequest $record): bool => (bool) $record
                && ! $record->isLocked()
                && (auth()->user()?->can('changeRecommendedDate', $record) ?? false))
            ->modalHeading('Change Recommended Date')
            ->modalDescription('Update the target completion date and record a mandatory remark.')
            ->form(fn (MaintenanceRequest $record): array => [
                Placeholder::make('current_recommended_date')
                    ->label('Current Recommended Date')
                    ->content($record->recommended_date ? $record->recommended_date->format('d M Y') : 'Not Set'),
                DatePicker::make('new_date')
                    ->label('New Recommended Date')
                    ->native(false)
                    ->minDate(now()->startOfDay())
                    ->rule('after_or_equal:today')
                    ->default($record->recommended_date && $record->recommended_date->gte(now()->startOfDay()) ? $record->recommended_date : null)
                    ->required(),
                Textarea::make('remark')
                    ->label('Remark')
                    ->placeholder('Explain why the recommended date is being changed...')
                    ->rows(3)
                    ->required(),
            ])
            ->action(function (MaintenanceRequest $record, array $data, Set $set, $livewire): void {
                abort_unless(
                    auth()->user()?->can('changeRecommendedDate', $record) ?? false,
                    403,
                    'Unauthorized to change recommended date.'
                );

                $newDate = Carbon::parse($data['new_date'])->toDateString();

                DB::transaction(function () use ($record, $newDate, $data): void {
                    $previousDate = $record->recommended_date?->toDateString();

                    $record->update([
                        'recommended_date' => $newDate,
                    ]);

                    MaintenanceRequestDateLog::create([
                        'branch_id' => $record->branch_id,
                        'maintenance_request_id' => $record->id,
                        'previous_date' => $previousDate,
                        'new_date' => $newDate,
                        'remark' => $data['remark'],
                        'changed_by_id' => auth()->id(),
                    ]);
                });

                $set('recommended_date', $newDate);

                if (method_exists($livewire, 'refreshFormData')) {
                    $livewire->refreshFormData(['recommended_date']);
                }

                Notification::make()
                    ->title('Recommended Date Updated')
                    ->body('Target date updated to '.Carbon::parse($newDate)->format('d M Y').'.')
                    ->success()
                    ->send();
            });
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(3)
                ->columnSpanFull()
                ->disabled(fn () => static::isOverviewReadOnlyForCurrentUser())
                ->schema([
                    // Main Left Column (2 Cols)
                    Grid::make(1)
                        ->columnSpan(2)
                        ->schema([
                            Placeholder::make('maintenance_request_locked_banner')
                                ->hiddenLabel()
                                ->columnSpanFull()
                                ->visible(fn ($record) => (bool) ($record && $record->isLocked()))
                                ->content(function ($record) {
                                    $quote = $record->currentClientQuote ?? $record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                                    $quoteNumber = $quote ? " #{$quote->quote_number}" : '';

                                    $reason = $record->is_direct_vendor
                                        ? 'On-site repairs have been authorized and are in progress under the Direct Repair route.'
                                        : ($quote ? 'The Maintenance Quotation'.e($quoteNumber).' for this ticket has been approved.' : 'Repairs have been authorized and are in progress.');

                                    return new HtmlString(
                                        '<div style="background-color: rgba(30, 58, 138, 0.06); border: 1px solid rgba(37, 99, 235, 0.25); border-left: 4px solid #2563eb; padding: 14px 18px; border-radius: 8px; margin-bottom: 8px; font-size: 13px; color: #1e3a8a; display: flex; align-items: flex-start; gap: 12px;">'.
                                        '<span style="font-size: 20px; line-height: 1;">🔒</span>'.
                                        '<div>'.
                                        '<strong style="font-size: 14px; display: block; margin-bottom: 2px;">Maintenance Request Locked</strong>'.
                                        '<span>'.$reason.' Target property, issue details, defect items, and financial responsibility are permanently locked to preserve contract and billing integrity. Track ongoing repairs in the Repair Execution tab.</span>'.
                                        '</div>'.
                                        '</div>'
                                    );
                                }),

                            // 📍 Section 1: Target Property & Context
                            Section::make('📍 Target Property & Context')
                                ->schema([
                                    Hidden::make('owner_id'),

                                    Radio::make('target_type')
                                        ->label('Target Type')
                                        ->options([
                                            'property' => 'Onboarded Property',
                                            'pre_mou' => 'Pre-MOU Opportunity',
                                        ])
                                        ->inline()
                                        ->inlineLabel(false)
                                        ->dehydrated(false)
                                        ->live()
                                        ->default(function (?MaintenanceRequest $record): string {
                                            if ($record?->property_id) {
                                                return 'property';
                                            }

                                            if ($record?->opportunity_id || $record?->mou_id || request()->query('opportunity_id') || request()->query('mou_id')) {
                                                return 'pre_mou';
                                            }

                                            return 'property';
                                        })
                                        ->afterStateHydrated(function (Radio $component, ?MaintenanceRequest $record): void {
                                            if ($record?->property_id) {
                                                $component->state('property');
                                            } elseif ($record?->opportunity_id || $record?->mou_id) {
                                                $component->state('pre_mou');
                                            }
                                        })
                                        ->disabled(fn ($record) => (bool) ($record && $record->isLocked()))
                                        ->afterStateUpdated(function (?string $state, Set $set): void {
                                            if ($state === 'property') {
                                                $set('opportunity_id', null);
                                                $set('mou_id', null);
                                                $set('owner_id', null);
                                            } elseif ($state === 'pre_mou') {
                                                $set('property_id', null);
                                            }
                                        }),

                                    Select::make('opportunity_id')
                                        ->label('Pre-MOU Opportunity (No MOU Required)')
                                        ->options(fn ($record) => Opportunity::with('ownerParty')
                                            ->whereNotNull('owner_party_id')
                                            ->where(function ($query) use ($record) {
                                                $query->where(function ($q) {
                                                    $q->whereNotIn('status', [
                                                        OpportunityStatus::CONVERTED->value,
                                                        OpportunityStatus::CLOSED_LOST->value,
                                                    ])
                                                    ->whereDoesntHave('mou', fn ($mouQuery) => $mouQuery->whereNotNull('property_id'));
                                                });

                                                if ($record?->opportunity_id) {
                                                    $query->orWhere('id', $record->opportunity_id);
                                                }
                                            })
                                            ->latest()
                                            ->get()
                                            ->mapWithKeys(fn ($o) => [
                                                $o->id => "{$o->number} — ".($o->title ?: 'Untitled Opportunity'),
                                            ]))
                                        ->default(fn () => request()->query('opportunity_id') ?: (request()->query('mou_id') ? Mou::find(request()->query('mou_id'))?->opportunity_id : null))
                                        ->searchable()
                                        ->live()
                                        ->visible(fn (Get $get): bool => $get('target_type') === 'pre_mou')
                                        ->required(fn (Get $get): bool => $get('target_type') === 'pre_mou')
                                        ->disabled(fn ($record) => (bool) ($record && $record->isLocked()))
                                        ->afterStateUpdated(function ($state, Set $set) {
                                            if ($state) {
                                                $opportunity = Opportunity::with('mou')->find($state);
                                                if ($opportunity) {
                                                    $set('owner_id', $opportunity->owner_party_id);
                                                    $set('mou_id', $opportunity->mou?->id);
                                                    $set('property_id', null);
                                                }
                                            }
                                        })
                                        ->helperText('For pre-MOU civil/renovation work where only basic owner details are resolved.'),

                                    Hidden::make('mou_id')
                                        ->default(fn () => request()->query('mou_id')),

                                    Select::make('property_id')
                                        ->label('Target Property')
                                        ->options(fn () => Property::all()->mapWithKeys(fn ($p) => [
                                            $p->id => ($p->code ? "{$p->code} - " : '').($p->building_name ?: "Property #{$p->id}"),
                                        ]))
                                        ->default(fn () => request()->query('property_id'))
                                        ->searchable()
                                        ->visible(fn (Get $get): bool => $get('target_type') !== 'pre_mou')
                                        ->required(fn (Get $get): bool => $get('target_type') !== 'pre_mou')
                                        ->live()
                                        ->disabled(fn ($record) => (bool) ($record && $record->isLocked()))
                                        ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                            if ($state) {
                                                $property = Property::find($state);
                                                $hasActiveTenant = $property && $property->agreements()->where('status', 'active')->whereHas('tenants')->exists();
                                                if (! $hasActiveTenant) {
                                                    if ($get('payer_type') === 'tenant') {
                                                        $set('payer_type', null);
                                                        $set('is_direct_vendor', null);
                                                    }
                                                    if ($get('reporter_type') === 'tenant') {
                                                        $set('reporter_type', 'staff');
                                                    }
                                                }
                                            }
                                        })
                                        ->helperText(function ($record) {
                                            if ($record && $record->isLocked()) {
                                                return '🔒 Locked: Target property cannot be changed because the quotation has been approved.';
                                            }

                                            return 'Select an onboarded property for this maintenance ticket.';
                                        }),

                                    Placeholder::make('property_summary')
                                        ->label('')
                                        ->columnSpanFull()
                                        ->content(function (Get $get) {
                                            $propertyId = $get('property_id');
                                            $mouId = $get('mou_id');
                                            $opportunityId = $get('opportunity_id');

                                            if (! $propertyId && ($mouId || $opportunityId)) {
                                                $mou = $mouId ? Mou::with(['opportunity', 'party'])->find($mouId) : null;
                                                $opportunity = $mou?->opportunity ?? ($opportunityId ? Opportunity::with('ownerParty')->find($opportunityId) : null);
                                                if (! $mou && ! $opportunity) {
                                                    return '';
                                                }

                                                $targetLabel = $mou
                                                    ? e($mou->number).' — '.e($opportunity?->title ?? 'Untitled Opportunity')
                                                    : e($opportunity->number).' — '.e($opportunity->title ?: 'Untitled Opportunity');
                                                $address = e($mou?->legal_terms['address'] ?? $opportunity?->address ?? 'Address not specified');
                                                $ownerName = e($mou?->party?->display_name ?? $opportunity?->ownerParty?->display_name ?? $opportunity?->owner_name ?? 'Resolved Owner');

                                                return new HtmlString(
                                                    '<div style="background-color: rgba(217, 119, 6, 0.05); border: 1px solid rgba(217, 119, 6, 0.25); border-radius: 8px; padding: 16px; font-size: 13px; color: inherit;">'.
                                                    '<div style="font-weight: 700; font-size: 14px; margin-bottom: 8px; color: inherit; display: flex; align-items: center; justify-content: space-between;">'.
                                                    '<span>🏗️ Pre-MOU Renovation Context</span>'.
                                                    '<span style="padding: 2px 8px; font-size: 10px; border-radius: 4px; background: #d97706; color: #fff; font-weight: 600;">PRE-MOU</span>'.
                                                    '</div>'.
                                                    '<div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;">'.
                                                    '<div><span style="color: rgba(128, 128, 128, 0.8); font-size: 11px;">'.($mou ? 'MOU / Opportunity' : 'Opportunity').'</span><br><strong>'.$targetLabel.'</strong></div>'.
                                                    '<div><span style="color: rgba(128, 128, 128, 0.8); font-size: 11px;">Owner (Billing Party)</span><br><strong>'.$ownerName.'</strong></div>'.
                                                    '<div style="grid-column: span 2;"><span style="color: rgba(128, 128, 128, 0.8); font-size: 11px;">Site Address</span><br><strong>'.$address.'</strong></div>'.
                                                    '</div>'.
                                                    '</div>'
                                                );
                                            }

                                            if (! $propertyId) {
                                                return new HtmlString(
                                                    '<div style="background-color: rgba(128, 128, 128, 0.05); border: 1px dashed rgba(128, 128, 128, 0.25); border-radius: 8px; padding: 14px; text-align: center; color: rgba(128, 128, 128, 0.8); font-size: 13px;">'.
                                                    '📍 Select a target property or Pre-MOU target to view owner and context.'.
                                                    '</div>'
                                                );
                                            }

                                            $property = Property::with(['mous.party', 'agreements.tenants', 'maintenanceRequests'])->find($propertyId);
                                            if (! $property) {
                                                return '';
                                            }

                                            $ownerName = $property->mous->first()?->party?->display_name ?? 'Not Specified';
                                            $latestAgreement = $property->agreements()->where('status', 'active')->first();
                                            $tenantName = $latestAgreement?->tenants->first()?->display_name ?? 'Vacant / No Active Tenant';
                                            $openTicketsCount = $property->maintenanceRequests()->whereNotIn('status', ['closed', 'cancelled'])->count();
                                            $code = $property->code ? e($property->code).' - ' : '';
                                            $buildingName = e($property->building_name ?: 'Property #'.$property->id);

                                            return new HtmlString(
                                                '<div style="background-color: rgba(37, 99, 235, 0.04); border: 1px solid rgba(37, 99, 235, 0.15); border-radius: 8px; padding: 16px; font-size: 13px; color: inherit;">'.
                                                '<div style="font-weight: 700; font-size: 14px; margin-bottom: 8px; color: inherit; display: flex; align-items: center; justify-content: space-between;">'.
                                                '<span>📍 Property Context Panel</span>'.
                                                '<span style="padding: 2px 8px; font-size: 10px; border-radius: 4px; background: #2563eb; color: #fff; font-weight: 600;">ACTIVE</span>'.
                                                '</div>'.
                                                '<div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px;">'.
                                                '<div><span style="color: rgba(128, 128, 128, 0.8); font-size: 11px;">Property</span><br><strong>'.$code.$buildingName.'</strong></div>'.
                                                '<div><span style="color: rgba(128, 128, 128, 0.8); font-size: 11px;">Owner</span><br><strong>'.e($ownerName).'</strong></div>'.
                                                '<div><span style="color: rgba(128, 128, 128, 0.8); font-size: 11px;">Tenant</span><br><strong>'.e($tenantName).'</strong></div>'.
                                                '<div><span style="color: rgba(128, 128, 128, 0.8); font-size: 11px;">Open Maintenance</span><br><strong style="color: #d97706;">'.$openTicketsCount.' Active Ticket(s)</strong></div>'.
                                                '</div>'.
                                                '</div>'
                                            );
                                        }),
                                ]),

                            // 🛠 Section 2: Issue Details
                            Section::make('🛠 Issue Details')
                                ->description(fn ($record) => (bool) ($record && $record->isLocked()) ? '🔒 Issue details are locked because the maintenance quotation has been approved.' : null)
                                ->columns(2)
                                ->schema([
                                    TextInput::make('title')
                                        ->label('Issue Title')
                                        ->placeholder('e.g. Kitchen Pipe Leakage / Master Bedroom AC Not Cooling')
                                        ->required()
                                        ->disabled(fn ($record) => (bool) ($record && $record->isLocked()))
                                        ->columnSpanFull(),

                                    Select::make('severity')
                                        ->label('Severity')
                                        ->options(MaintenanceSeverity::class)
                                        ->default(MaintenanceSeverity::MEDIUM->value)
                                        ->required()
                                        ->disabled(fn ($record) => (bool) ($record && $record->isLocked())),

                                    DatePicker::make('recommended_date')
                                        ->label('Recommended Date')
                                        ->native(false)
                                        ->minDate(now()->startOfDay())
                                        ->placeholder('Select target date')
                                        ->helperText('Target completion date for this request (from today onwards).')
                                        ->disabled(fn ($record) => (bool) $record)
                                        ->dehydrated(fn ($record) => ! $record)
                                        ->hintAction(static::makeChangeDateAction('changeRecommendedDate')),

                                    Select::make('reporter_type')
                                        ->label('Reported By')
                                        ->options(function (Get $get, $record) {
                                            $propertyId = $get('property_id') ?? $record?->property_id;
                                            $hasActiveTenant = false;
                                            if ($propertyId) {
                                                $property = Property::find($propertyId);
                                                if ($property) {
                                                    $hasActiveTenant = $property->agreements()
                                                        ->where('status', 'active')
                                                        ->whereHas('tenants')
                                                        ->exists();
                                                }
                                            }

                                            $options = [
                                                'owner' => 'Owner',
                                                'staff' => 'Dwelly Staff',
                                            ];

                                            if ($hasActiveTenant) {
                                                $options['tenant'] = 'Tenant';
                                            }

                                            return $options;
                                        })
                                        ->default('staff')
                                        ->required()
                                        ->disabled(fn ($record) => (bool) ($record && $record->isLocked())),

                                    Textarea::make('description')
                                        ->label('Detailed Description')
                                        ->placeholder('Describe the issue, specific damage symptoms, affected areas, or emergency instructions...')
                                        ->rows(5)
                                        ->required()
                                        ->disabled(fn ($record) => (bool) ($record && $record->isLocked()))
                                        ->columnSpanFull(),
                                ]),

                            // 💰 Section 3: Repair Decision & Financial Responsibility
                            Section::make('💰 Repair Decision & Financial Responsibility')
                                ->description(function ($record) {
                                    if ($record && $record->isLocked()) {
                                        return '🔒 Financial responsibility and execution route are locked because repair work has been authorized / in progress.';
                                    }

                                    $hasActiveQuote = (bool) ($record && ($record->current_client_quote_id || $record->clientQuotes()->where('status', '!=', 'archived')->exists()));
                                    if ($hasActiveQuote) {
                                        return '🔒 Financial responsibility and execution route are locked because an official Maintenance Quotation has been created for this ticket.';
                                    }

                                    return 'Determine financial responsibility and execution route for this maintenance request.';
                                })
                                ->headerActions([
                                    Action::make('unlockFinancialDecision')
                                        ->label('Unlock & Archive Quotation')
                                        ->icon('heroicon-o-lock-open')
                                        ->color('danger')
                                        ->size('sm')
                                        ->button()
                                        ->visible(function ($record) {
                                            if (! $record) {
                                                return false;
                                            }

                                            if (! (auth()->user()?->can('attributeFault', $record) ?? false)) {
                                                return false;
                                            }

                                            return (bool) ($record->current_client_quote_id || $record->clientQuotes()->where('status', '!=', 'archived')->exists());
                                        })
                                        ->disabled(function ($record) {
                                            if (! $record) {
                                                return false;
                                            }
                                            if ($record->isQuotationApproved()) {
                                                return true;
                                            }
                                            $quote = $record->currentClientQuote ?? $record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                                            $hasWorkOrders = ($quote && ! empty($quote->awarded_vendor_quote_ids))
                                                || $record->vendorQuotes()->where('is_awarded', true)->exists()
                                                || in_array($record->status, [MaintenanceStatus::IN_PROGRESS, MaintenanceStatus::WORK_COMPLETED, MaintenanceStatus::CLOSED, MaintenanceStatus::CANCELLED]);

                                            return $hasWorkOrders;
                                        })
                                        ->tooltip(function ($record) {
                                            if (! $record) {
                                                return null;
                                            }
                                            if ($record->isQuotationApproved()) {
                                                return 'Cannot unlock financial responsibility after quotation is approved / repairs started.';
                                            }
                                            $quote = $record->currentClientQuote ?? $record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                                            $hasWorkOrders = ($quote && ! empty($quote->awarded_vendor_quote_ids))
                                                || $record->vendorQuotes()->where('is_awarded', true)->exists()
                                                || in_array($record->status, [MaintenanceStatus::IN_PROGRESS, MaintenanceStatus::WORK_COMPLETED, MaintenanceStatus::CLOSED, MaintenanceStatus::CANCELLED]);

                                            return $hasWorkOrders ? 'Cannot unlock financial responsibility after Work Orders have been issued or repairs started.' : 'Archive active quotation and unlock Who Pays / Execution Route';
                                        })
                                        ->requiresConfirmation()
                                        ->modalHeading('⚠️ Unlock Financial Responsibility & Archive Quotation?')
                                        ->modalDescription(function ($record) {
                                            $quote = $record?->currentClientQuote ?? $record?->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                                            $quoteNum = $quote ? "Quotation #{$quote->quote_number}" : 'the active Quotation';

                                            return "Unlocking will archive {$quoteNum} and reset the financial decision lock on this ticket, allowing you to change Who Pays? and the Execution Route. Are you sure you want to proceed?";
                                        })
                                        ->modalSubmitActionLabel('Yes, Archive Quotation & Unlock')
                                        ->action(function ($record, $livewire) {
                                            if (! $record) {
                                                return;
                                            }

                                            abort_unless(
                                                auth()->user()?->can('attributeFault', $record) ?? false,
                                                403,
                                                'Unauthorized to unlock financial responsibility.'
                                            );

                                            try {
                                                app(MaintenanceBillingService::class)->archiveQuotationAndUnlock($record);

                                                Notification::make()
                                                    ->title('Financial Responsibility Unlocked')
                                                    ->body('Active quotation has been archived. You can now modify Who Pays? and the Execution Route.')
                                                    ->success()
                                                    ->send();

                                                $livewire->redirect(
                                                    MaintenanceRequestResource::getUrl('edit', ['record' => $record])
                                                );
                                            } catch (\Throwable $e) {
                                                Notification::make()
                                                    ->title('Unlock Failed')
                                                    ->body($e->getMessage())
                                                    ->danger()
                                                    ->send();
                                            }
                                        }),
                                ])
                                ->columns(2)
                                ->schema([
                                    Select::make('payer_type')
                                        ->label('Who Pays?')
                                        ->placeholder('Select Financial Responsibility')
                                        ->options(function (Get $get, $record) {
                                            $propertyId = $get('property_id') ?? $record?->property_id;

                                            $hasActiveTenant = false;
                                            if ($propertyId) {
                                                $property = Property::find($propertyId);
                                                if ($property) {
                                                    $hasActiveTenant = $property->agreements()
                                                        ->where('status', 'active')
                                                        ->whereHas('tenants')
                                                        ->exists();
                                                }
                                            }

                                            $options = [
                                                'owner' => '👤 Owner Pays',
                                            ];

                                            if ($hasActiveTenant) {
                                                $options['tenant'] = '🏠 Tenant Pays';
                                                $options['split'] = '🤝 Split (Owner & Tenant)';
                                            }

                                            $options['dwelly'] = '🏢 Dwelly Absorbed (Internal Expense)';

                                            return $options;
                                        })
                                        ->required(fn ($record) => auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)
                                        ->live()
                                        ->disabled(fn ($record) => (bool) (($record && ($record->isLocked() || $record->current_client_quote_id || $record->clientQuotes()->where('status', '!=', 'archived')->exists())) || ! (auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)))
                                        ->dehydrated(fn ($record) => auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)
                                        ->afterStateUpdated(function ($state, Set $set) {
                                            if (in_array($state, ['dwelly', PayerType::DWELLY->value, PayerType::DWELLY_DIRECT_ABSORBED->value])) {
                                                $set('is_direct_vendor', 0);
                                            } elseif (blank($state)) {
                                                $set('is_direct_vendor', null);
                                            }
                                        })
                                        ->helperText(function (Get $get, $record) {
                                            if (! (auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)) {
                                                return '🔒 Financial responsibility attribution requires Operations Manager or City Manager permission.';
                                            }

                                            if ($record && $record->isLocked()) {
                                                return '🔒 Locked: Financial responsibility cannot be changed because repairs have been authorized / in progress.';
                                            }

                                            if ($record && ($record->current_client_quote_id || $record->clientQuotes()->where('status', '!=', 'archived')->exists())) {
                                                $quote = $record->currentClientQuote ?? $record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                                                $quoteRef = $quote ? " (#{$quote->quote_number})" : '';

                                                return "🔒 Locked: Financial responsibility cannot be changed because Maintenance Quotation{$quoteRef} is active. Use 'Unlock & Archive Quotation' above to change.";
                                            }

                                            $propertyId = $get('property_id') ?? $record?->property_id;
                                            if ($propertyId) {
                                                $property = Property::find($propertyId);
                                                $hasActiveTenant = $property && $property->agreements()->where('status', 'active')->whereHas('tenants')->exists();
                                                if (! $hasActiveTenant) {
                                                    return 'Property is currently vacant (no active tenant). Only Owner or Dwelly can be selected.';
                                                }
                                            }

                                            return 'Select who is financially responsible for this repair.';
                                        }),

                                    Radio::make('is_direct_vendor')
                                        ->label('Execution Route')
                                        ->visible(fn (Get $get) => filled($get('payer_type')))
                                        ->options(function (Get $get) {
                                            $payer = $get('payer_type');
                                            if (in_array($payer, ['dwelly', PayerType::DWELLY->value, PayerType::DWELLY_DIRECT_ABSORBED->value])) {
                                                return [
                                                    0 => 'Dwelly Coordinates (Internal Expense)',
                                                ];
                                            }

                                            return [
                                                0 => 'Dwelly Coordinates (Multi-Vendor Sourcing & Invoicing)',
                                                1 => 'Owner/Tenant Repairs Directly (Dwelly audits only)',
                                            ];
                                        })
                                        ->formatStateUsing(fn ($state) => $state === null ? 0 : ($state ? 1 : 0))
                                        ->dehydrateStateUsing(fn ($state) => (bool) $state)
                                        ->default(0)
                                        ->required(fn ($record) => auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)
                                        ->live()
                                        ->disabled(fn ($record) => (bool) (($record && ($record->isLocked() || $record->current_client_quote_id || $record->clientQuotes()->where('status', '!=', 'archived')->exists())) || ! (auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)))
                                        ->dehydrated(fn ($record) => auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)
                                        ->helperText(function (Get $get, $record) {
                                            if (! (auth()->user()?->can('attributeFault', $record ?? new MaintenanceRequest()) ?? false)) {
                                                return '🔒 Execution route requires Operations Manager or City Manager permission.';
                                            }

                                            if ($record && $record->isLocked()) {
                                                return '🔒 Locked: Execution route cannot be modified because repairs have been authorized / in progress.';
                                            }

                                            if ($record && ($record->current_client_quote_id || $record->clientQuotes()->where('status', '!=', 'archived')->exists())) {
                                                return '🔒 Locked: Execution route cannot be modified because an active Maintenance Quotation is linked.';
                                            }

                                            return 'Choose whether Dwelly manages vendors or client repairs directly.';
                                        }),

                                    Placeholder::make('decision_route_banner')
                                        ->label('')
                                        ->columnSpanFull()
                                        ->content(function (Get $get, $record) {
                                            $payer = $get('payer_type');
                                            $isDirect = $get('is_direct_vendor');
                                            $hasQuotation = (bool) ($record && ($record->current_client_quote_id || $record->clientQuotes()->where('status', '!=', 'archived')->exists()));
                                            $isLocked = (bool) ($record && $record->isLocked());

                                            if (blank($payer)) {
                                                return new HtmlString('<div style="font-size: 13px; color: #d97706; background-color: rgba(217, 119, 6, 0.08); border-left: 4px solid #d97706; padding: 10px 14px; border-radius: 4px;">⚠️ <strong>Decision Required:</strong> Please assign financial responsibility above before preparing quotations or starting repairs.</div>');
                                            }

                                            if ($isLocked) {
                                                $routeText = $isDirect
                                                    ? 'Direct Repair Route (Client handles contractor directly)'
                                                    : 'Dwelly-Coordinated Route';

                                                return new HtmlString('<div style="font-size: 13px; color: #1e3a8a; background-color: rgba(30, 58, 138, 0.06); border-left: 4px solid #2563eb; padding: 10px 14px; border-radius: 4px;">🔒 <strong>Financial Responsibility & Execution Route Locked:</strong> Repairs are authorized & in progress ('.e($routeText).'). Financial decision is permanently locked.</div>');
                                            }

                                            if ($hasQuotation) {
                                                $quote = $record->currentClientQuote ?? $record->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
                                                $quoteNum = $quote ? $quote->quote_number : 'Active';

                                                return new HtmlString('<div style="font-size: 13px; color: #1e3a8a; background-color: rgba(30, 58, 138, 0.06); border-left: 4px solid #2563eb; padding: 10px 14px; border-radius: 4px;">🔒 <strong>Financial Responsibility Locked:</strong> Maintenance Quotation <strong>#'.e($quoteNum).'</strong> is created. Financial responsibility and execution route are locked to ensure billing integrity. To reassign, click <strong>Unlock & Archive Quotation</strong> in the section header.</div>');
                                            }

                                            if ($isDirect) {
                                                return new HtmlString('<div style="font-size: 13px; color: #2563eb; background-color: rgba(37, 99, 235, 0.06); border-left: 4px solid #2563eb; padding: 10px 14px; border-radius: 4px;">🛠 <strong>Direct Repair Route Active:</strong> The paying party will hire and pay their contractor directly. Dwelly will track defect items and conduct the <strong>Post-Repair Verification Audit</strong> once completed.</div>');
                                            }

                                            return new HtmlString('<div style="font-size: 13px; color: #16a34a; background-color: rgba(22, 163, 74, 0.06); border-left: 4px solid #16a34a; padding: 10px 14px; border-radius: 4px;">🏢 <strong>Dwelly-Coordinated Route Active:</strong> Dwelly will collect multi-vendor trade estimates, prepare a formal client quotation, secure approval proof, and handle accounting settlement.</div>');
                                        }),
                                ]),

                            // 💳 Financial & Quotations Bridge Section (Visible when a Quotation exists & user can view quotes)
                            Section::make('💳 Financial Quotations & Settlement Job')
                                ->visible(fn (Get $get, $record) => $record
                                    && ! $get('is_direct_vendor')
                                    && (auth()->user()?->can('viewAny', \App\Domain\Maintenance\Models\MaintenanceClientQuote::class) ?? false)
                                    && (bool) ($record->currentClientQuote ?? $record->clientQuotes()->where('status', '!=', 'archived')->first()))
                                ->schema([
                                    Placeholder::make('financial_workflow_bridge')
                                        ->label('')
                                        ->columnSpanFull()
                                        ->content(function ($record) {
                                            if (! $record) {
                                                return '';
                                            }

                                            $quote = $record->currentClientQuote ?? $record->clientQuotes()->latest()->first();
                                            if (! $quote) {
                                                return '';
                                            }

                                            $quoteUrl = MaintenanceQuotationResource::getUrl('edit', ['record' => $quote]);
                                            $quoteStatus = e(ucfirst($quote->status));
                                            $color = match ($quote->status) {
                                                'approved' => '#16a34a',
                                                'rejected' => '#dc2626',
                                                'pending_approval' => '#d97706',
                                                default => '#6b7280',
                                            };
                                            $totalVendor = number_format((float) $record->total_vendor_cost, 2);
                                            $totalClient = number_format((float) $quote->total_amount, 2);
                                            $vendorQuotesCount = $record->vendorQuotes()->count();

                                            $pendingAlert = '';
                                            if ($quote->status !== 'approved') {
                                                $pendingAlert = '<div style="background-color: rgba(217, 119, 6, 0.08); border-left: 4px solid #d97706; padding: 10px 14px; border-radius: 4px; margin-bottom: 12px; font-size: 13px; color: #b45309;">'.
                                                    '<strong>⏳ Quotation Approval Pending:</strong> Physical repairs are locked until client approval proof is recorded in the Maintenance & Field Ops module.'.
                                                    '</div>';
                                            }

                                            $canEditQuote = auth()->user()?->can('update', $quote) ?? false;
                                            $editBtn = $canEditQuote
                                                ? '<a href="'.e($quoteUrl).'" target="_blank" style="display: inline-flex; align-items: center; padding: 6px 14px; background-color: #2563eb; color: #fff; font-weight: 600; font-size: 12px; border-radius: 6px; text-decoration: none;">Open Financial Workflow &rarr;</a>'
                                                : '';

                                            return new HtmlString(
                                                '<div style="background-color: rgba(128, 128, 128, 0.03); border: 1px solid rgba(128, 128, 128, 0.2); padding: 18px; border-radius: 8px;">'.
                                                $pendingAlert.
                                                '<div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">'.
                                                '<div><strong style="font-size: 15px;">Quotation #'.e($quote->quote_number).'</strong> <span style="margin-left: 8px; padding: 3px 8px; border-radius: 4px; font-size: 11px; font-weight: 700; background-color: '.$color.'; color: #fff; text-transform: uppercase;">'.$quoteStatus.'</span></div>'.
                                                $editBtn.
                                                '</div>'.
                                                '<div style="display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; font-size: 13px;">'.
                                                '<div><span style="color: gray;">Vendor Estimates ('.$vendorQuotesCount.' trades):</span><br><strong style="font-size: 15px;">₹'.$totalVendor.'</strong></div>'.
                                                '<div><span style="color: gray;">Client Quoted Price:</span><br><strong style="font-size: 15px; color: #2563eb;">₹'.$totalClient.'</strong></div>'.
                                                '<div><span style="color: gray;">Payer Share (Owner / Tenant):</span><br><strong>₹'.number_format((float) $quote->owner_amount, 2).' / ₹'.number_format((float) $quote->tenant_amount, 2).'</strong></div>'.
                                                '</div>'.
                                                '</div>'
                                            );
                                        }),
                                ]),

                            // 🔍 Verification Audit Card (Visible only when an audit has been triggered)
                            Section::make('🔍 Post-Repair Verification Audit')
                                ->visible(fn ($record) => $record && filled($record->triggered_audit_id))
                                ->schema([
                                    Placeholder::make('linked_audit')
                                        ->label('')
                                        ->columnSpanFull()
                                        ->content(function ($record) {
                                            if (! $record || ! $record->triggered_audit_id || ! $record->triggeredAudit) {
                                                return new HtmlString(
                                                    '<div style="background-color: rgba(128, 128, 128, 0.03); border: 1px dashed rgba(128, 128, 128, 0.25); padding: 16px; border-radius: 8px; color: inherit; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">'.
                                                        '<div>'.
                                                        '<div style="font-weight: 700; font-size: 14px; color: inherit;">No Verification Audit Triggered Yet</div>'.
                                                        '<div style="font-size: 13px; color: rgba(128, 128, 128, 0.85); margin-top: 2px;">Trigger post-repair audit after repairs are completed to conduct quality inspection.</div>'.
                                                        '</div>'.
                                                        '</div>'
                                                );
                                            }

                                            $audit = $record->triggeredAudit;
                                            $statusLabel = e($audit->status?->getLabel() ?? (is_string($audit->status) ? ucfirst($audit->status) : ($audit->status?->value ?? 'Pending')));
                                            $auditNumber = e($audit->audit_number);
                                            $typeLabel = e($audit->audit_type?->getLabel() ?? 'Maintenance Verification');
                                            $inspectorName = e($audit->inspector?->name ?? $record->assignedInspector?->name ?? 'Unassigned');

                                            try {
                                                $inspectUrl = AuditResource::getUrl('inspect', ['record' => $audit]);
                                            } catch (\Throwable $e) {
                                                $inspectUrl = url("/operations/audits/{$audit->id}/inspect");
                                            }

                                            try {
                                                $editUrl = AuditResource::getUrl('edit', ['record' => $audit]);
                                            } catch (\Throwable $e) {
                                                $editUrl = url("/operations/audits/{$audit->id}/edit");
                                            }

                                            return new HtmlString(
                                                '<div style="background-color: rgba(128, 128, 128, 0.03); border: 1px solid rgba(128, 128, 128, 0.2); padding: 16px; border-radius: 8px; display: flex; align-items: center; justify-content: space-between; color: inherit; flex-wrap: wrap; gap: 12px;">'.
                                                    '<div>'.
                                                    '<div style="font-weight: 700; font-size: 15px; color: inherit;">Audit #'.$auditNumber.'</div>'.
                                                    '<div style="font-size: 13px; color: rgba(128, 128, 128, 0.85); margin-top: 4px;">Type: <strong>'.$typeLabel.'</strong> | Status: <span style="padding: 2px 8px; font-size: 11px; border-radius: 4px; font-weight: 600; background-color: #dbeafe; color: #1e40af; text-transform: uppercase;">'.$statusLabel.'</span></div>'.
                                                    '<div style="font-size: 12px; color: rgba(128, 128, 128, 0.7); margin-top: 4px;">Assigned Inspector: <strong>'.$inspectorName.'</strong></div>'.
                                                    '</div>'.
                                                    '<div style="display: flex; gap: 8px; align-items: center;">'.
                                                    '<a href="'.e($editUrl).'" target="_blank" style="display: inline-flex; align-items: center; padding: 6px 12px; background-color: rgba(37, 99, 235, 0.1); color: #2563eb; font-weight: 600; font-size: 12px; border-radius: 6px; text-decoration: none;">View Audit &rarr;</a>'.
                                                    '<a href="'.e($inspectUrl).'" target="_blank" style="display: inline-flex; align-items: center; padding: 6px 14px; background-color: #2563eb; color: #ffffff; font-weight: 600; font-size: 12px; border-radius: 6px; text-decoration: none;">Inspect &rarr;</a>'.
                                                    '</div>'.
                                                    '</div>'
                                            );
                                        }),
                                ]),

                            // 🧾 Direct Repair Settlement (Visible when Direct & authorized)
                            Section::make('Direct Repair Settlement')
                                ->visible(fn (Get $get) => (bool) $get('is_direct_vendor')
                                    && (auth()->user()?->can('maintenance.sign_off')
                                        || auth()->user()?->can('maintenance.fault.attribute')
                                        || auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager', 'Accountant'])))
                                ->columns(2)
                                ->schema([
                                    Placeholder::make('direct_settlement_notice')
                                        ->columnSpanFull()
                                        ->content(new HtmlString('<div style="background-color: rgba(37, 99, 235, 0.05); border-left: 4px solid #2563eb; padding: 10px 14px; border-radius: 4px; font-size: 13px;"><strong>Direct Repair Mode:</strong> Client pays vendor directly. Track payment proof below and ensure post-repair audit is completed.</div>')),

                                    TextInput::make('direct_payment_reference')
                                        ->label('Direct Payment / Vendor Ref')
                                        ->placeholder('e.g. UPI Ref / Receipt # / Vendor Contact'),

                                    Textarea::make('direct_payment_notes')
                                        ->label('Settlement Notes')
                                        ->rows(2)
                                        ->columnSpanFull(),

                                    SpatieMediaLibraryFileUpload::make('direct_payment_receipts')
                                        ->collection('direct_payment_receipts')
                                        ->multiple()
                                        ->panelLayout('grid')
                                        ->imagePreviewHeight('140')
                                        ->reorderable()
                                        ->openable()
                                        ->downloadable()
                                        ->previewable()
                                        ->label('Direct Payment Receipts / Invoices')
                                        ->columnSpanFull(),
                                ]),
                        ]),

                    // Right Sidebar (1 Col)
                    Grid::make(1)
                        ->columnSpan(1)
                        ->schema([
                            // 👤 Internal Assignment Section
                            Section::make('👤 Ticket Status & Assignment')
                                ->schema([
                                    Placeholder::make('status_header_badge')
                                        ->label('Operational Status')
                                        ->content(function ($record) {
                                            $status = $record?->status ?? MaintenanceStatus::CREATED;
                                            $label = e($status->getLabel());
                                            $lockedBadge = ($record && $record->isLocked())
                                                ? ' <span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 700; background: rgba(128, 128, 128, 0.15); color: #374151; border: 1px solid rgba(128, 128, 128, 0.3);">🔒 Locked</span>'
                                                : '';

                                            return new HtmlString("<div style=\"display: flex; align-items: center; gap: 6px; flex-wrap: wrap;\"><span style=\"display: inline-flex; align-items: center; padding: 3px 10px; border-radius: 9999px; font-size: 12px; font-weight: 700; background: rgba(37, 99, 235, 0.15); color: #1e40af; border: 1px solid rgba(37, 99, 235, 0.3);\">{$label}</span>{$lockedBadge}</div>");
                                        }),

                                    Placeholder::make('quotation_status_badge')
                                        ->label('Quotation Status')
                                        ->visible(fn (Get $get, $record) => $record
                                            && ! $get('is_direct_vendor')
                                            && (auth()->user()?->can('viewAny', \App\Domain\Maintenance\Models\MaintenanceClientQuote::class) ?? false))
                                        ->content(function ($record) {
                                            $quote = $record->currentClientQuote ?? $record->clientQuotes()->latest()->first();
                                            if (! $quote) {
                                                return new HtmlString('<span style="font-size: 12px; color: #6b7280; font-weight: 500;">Not Created Yet</span>');
                                            }
                                            if ($quote->status === 'approved') {
                                                return new HtmlString('<span style="display: inline-flex; align-items: center; padding: 2px 10px; border-radius: 9999px; font-size: 12px; font-weight: 600; background: rgba(16, 185, 129, 0.15); color: #047857; border: 1px solid rgba(16, 185, 129, 0.3);">✅ Approved</span>');
                                            }
                                            if ($quote->status === 'rejected') {
                                                return new HtmlString('<span style="display: inline-flex; align-items: center; padding: 2px 10px; border-radius: 9999px; font-size: 12px; font-weight: 600; background: rgba(239, 68, 68, 0.15); color: #b91c1c; border: 1px solid rgba(239, 68, 68, 0.3);">❌ Rejected</span>');
                                            }

                                            return new HtmlString('<span style="display: inline-flex; align-items: center; padding: 2px 10px; border-radius: 9999px; font-size: 12px; font-weight: 600; background: rgba(245, 158, 11, 0.15); color: #b45309; border: 1px solid rgba(245, 158, 11, 0.3);">⏳ Pending Approval</span>');
                                        }),

                                    Placeholder::make('ticket_info')
                                        ->label('')
                                        ->content(function ($record) {
                                            $ticketNum = $record?->ticket_number ?? 'Generated after creation';

                                            return new HtmlString("<div style=\"font-size: 12px; color: #6b7280;\">Ticket #: <strong>{$ticketNum}</strong></div>");
                                        }),

                                    Select::make('assigned_inspector_id')
                                        ->label('Assigned Inspector / Staff')
                                        ->options(fn () => User::pluck('name', 'id'))
                                        ->searchable()
                                        ->preload()
                                        ->nullable()
                                        ->default(auth()->id())
                                        ->disabled(fn () => ! (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                        ->dehydrated(fn () => (bool) (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                        ->helperText('Field staff responsible for coordinating and inspecting this ticket.'),
                                ]),

                            // ⏱ Resolution Time & Extensions
                            Section::make('⏱ Resolution Time & Extensions')
                                ->visible(fn ($record) => (bool) $record)
                                ->headerActions([
                                    static::makeChangeDateAction('changeRecommendedDateSection')
                                        ->size('xs'),
                                ])
                                ->schema([
                                    Placeholder::make('extension_requests_summary')
                                        ->hiddenLabel()
                                        ->content(function ($record) {
                                            if (! $record) {
                                                return '';
                                            }

                                            $dueDate = $record->getDueDate();
                                            $currentTarget = $dueDate ? $dueDate->format('d M Y') : 'Not Set';
                                            $timeline = e($record->getDaysRemainingLabel());

                                            $dateLogs = $record->dateLogs()->with('changedBy')->reorder()->oldest('created_at')->get();
                                            $extensions = $record->extensionRequests()->with(['requestedBy', 'reviewedBy'])->reorder()->oldest('created_at')->get();

                                            $approvedDaysBefore = function ($cutoff) use ($extensions): int {
                                                return (int) $extensions
                                                    ->filter(fn ($ext) => $ext->status === MaintenanceExtensionStatus::APPROVED
                                                        && ($cutoff === null || ($ext->reviewed_at ?? $ext->created_at)?->lt($cutoff)))
                                                    ->sum(fn ($ext) => $ext->proposed_total_days !== null && $ext->current_recommended_days !== null
                                                        ? max(1, (int) ($ext->proposed_total_days - $ext->current_recommended_days))
                                                        : (int) $ext->requested_extra_days);
                                            };

                                            if ($dateLogs->isNotEmpty()) {
                                                $firstLog = $dateLogs->first();
                                                $originalDate = $firstLog->previous_date?->copy();
                                                if ($originalDate) {
                                                    $originalDate->subDays($approvedDaysBefore($firstLog->created_at));
                                                }
                                            } else {
                                                $originalDate = $dueDate?->copy();
                                                if ($originalDate) {
                                                    $originalDate->subDays($approvedDaysBefore(null));
                                                }
                                            }

                                            $originalTarget = $originalDate ? $originalDate->format('d M Y') : 'Not Set';
                                            $createdAtLabel = $record->created_at ? $record->created_at->format('d M Y') : '';

                                            $events = collect();
                                            foreach ($dateLogs as $log) {
                                                $events->push([
                                                    'type' => 'date_change',
                                                    'at' => $log->created_at,
                                                    'item' => $log,
                                                ]);
                                            }
                                            foreach ($extensions as $ext) {
                                                $events->push([
                                                    'type' => 'extension',
                                                    'at' => $ext->created_at,
                                                    'item' => $ext,
                                                ]);
                                            }
                                            $events = $events->sortBy(fn (array $e) => $e['at']?->timestamp ?? 0)->values();

                                            $html = '<div style="border-left: 2px solid rgba(128,128,128,0.25); padding-left: 12px; margin-left: 4px; display: flex; flex-direction: column; gap: 8px; font-size: 12px;">';

                                            // 1. Original Target Date
                                            $html .= '<div>'
                                                .'<div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #6b7280;">Original Target Date</div>'
                                                ."<div style=\"font-weight: 700;\">{$originalTarget}"
                                                .($createdAtLabel ? " <span style=\"font-weight: 400; color: #6b7280;\">(Created {$createdAtLabel})</span>" : '')
                                                .'</div>'
                                                .'</div>';

                                            // 2. Chronological Date Changes & Extensions
                                            foreach ($events as $event) {
                                                if ($event['type'] === 'date_change') {
                                                    $log = $event['item'];
                                                    $prev = $log->previous_date ? $log->previous_date->format('d M Y') : 'Not Set';
                                                    $next = $log->new_date->format('d M Y');
                                                    $by = e($log->changedBy?->name ?? 'Manager');
                                                    $at = $log->created_at ? $log->created_at->format('d M Y, h:i A') : '';
                                                    $remark = e($log->remark);

                                                    $html .= '<div style="padding: 8px 10px; border-radius: 6px; border: 1px solid rgba(128,128,128,0.2);">'
                                                        .'<div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">'
                                                        ."<strong>{$prev} &rarr; {$next}</strong>"
                                                        .'<span style="padding: 1px 6px; border-radius: 9999px; font-size: 10px; font-weight: 700; background: #e0f2fe; color: #0369a1;">Date Changed</span>'
                                                        .'</div>'
                                                        ."<div style=\"color: #6b7280; margin-top: 2px; font-size: 11px;\">By {$by}".($at ? " &bull; {$at}" : '').'</div>'
                                                        ."<div style=\"margin-top: 4px;\">{$remark}</div>"
                                                        .'</div>';
                                                } else {
                                                    $ext = $event['item'];
                                                    $statusColor = match ($ext->status) {
                                                        MaintenanceExtensionStatus::APPROVED => 'background: #dcfce7; color: #166534;',
                                                        MaintenanceExtensionStatus::REJECTED => 'background: #fee2e2; color: #991b1b;',
                                                        default => 'background: #fef3c7; color: #92400e;',
                                                    };
                                                    $statusLabel = e($ext->status?->getLabel() ?? 'Pending');
                                                    $daysAdded = $ext->status === MaintenanceExtensionStatus::APPROVED
                                                        && $ext->proposed_total_days !== null
                                                        && $ext->current_recommended_days !== null
                                                        ? max(1, (int) ($ext->proposed_total_days - $ext->current_recommended_days))
                                                        : (int) $ext->requested_extra_days;
                                                    $reqBy = e($ext->requestedBy?->name ?? 'Staff');
                                                    $at = $ext->created_at ? $ext->created_at->format('d M Y, h:i A') : '';
                                                    $reason = e($ext->reason);
                                                    $notesHtml = $ext->review_notes
                                                        ? '<div style="margin-top: 4px; color: #4b5563;"><em>Manager note: '.e($ext->review_notes).'</em></div>'
                                                        : '';

                                                    $html .= '<div style="padding: 8px 10px; border-radius: 6px; border: 1px solid rgba(128,128,128,0.2);">'
                                                        .'<div style="display: flex; justify-content: space-between; align-items: center; gap: 6px;">'
                                                        ."<strong>Extension: +{$daysAdded} day(s)</strong>"
                                                        ."<span style=\"padding: 1px 6px; border-radius: 9999px; font-size: 10px; font-weight: 700; {$statusColor}\">{$statusLabel}</span>"
                                                        .'</div>'
                                                        ."<div style=\"color: #6b7280; margin-top: 2px; font-size: 11px;\">By {$reqBy}".($at ? " &bull; {$at}" : '').'</div>'
                                                        ."<div style=\"margin-top: 4px;\">{$reason}</div>"
                                                        .$notesHtml
                                                        .'</div>';
                                                }
                                            }

                                            // 3. Current Target Date
                                            $html .= '<div style="padding-top: 2px;">'
                                                .'<div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #6b7280;">Current Target Date</div>'
                                                ."<div style=\"font-weight: 700;\">{$currentTarget} &bull; <span style=\"font-weight: 600;\">{$timeline}</span></div>"
                                                .'</div>';

                                            $html .= '</div>';

                                            return new HtmlString($html);
                                        }),
                                ]),

                            // ✍️ Client Repair Acceptance Summary & Proof
                            Section::make('✍️ Client Repair Acceptance')
                                ->visible(fn ($record) => (bool) ($record && ($record->hasClientAcceptance() || $record->isWorkCompleted())))
                                ->schema([
                                    View::make('filament.forms.components.client-acceptance-summary-card'),
                                ]),
                        ]),
                ]),
        ]);
    }
}
