<?php

namespace App\Filament\Resources\Operations;

use App\Domain\Maintenance\Enums\MaintenanceIntakeStatus;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Maintenance\Models\MaintenanceIntake;
use App\Domain\Property\Models\Property;
use App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages\CreateMaintenanceIntake;
use App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages\EditMaintenanceIntake;
use App\Filament\Resources\Operations\MaintenanceIntakeResource\Pages\ListMaintenanceIntakes;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class MaintenanceIntakeResource extends Resource
{
    protected static ?string $model = MaintenanceIntake::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static \UnitEnum|string|null $navigationGroup = 'Maintenance & Field Ops';

    protected static ?string $navigationLabel = 'Issue Reports (Intake)';

    protected static ?string $modelLabel = 'Issue Report';

    protected static ?string $pluralModelLabel = 'Issue Reports';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $count = MaintenanceIntake::where('status', MaintenanceIntakeStatus::PENDING_REVIEW)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('📋 Field Issue Report')
                ->description('Log a quick maintenance issue report for manager review and triage.')
                ->columnSpanFull()
                ->columns(2)
                ->schema([
                    Placeholder::make('intake_status_banner')
                        ->hiddenLabel()
                        ->columnSpanFull()
                        ->visible(fn ($record) => (bool) ($record && ! $record->isPendingReview()))
                        ->content(function ($record) {
                            if ($record->status === MaintenanceIntakeStatus::CONVERTED) {
                                $ticketNum = e($record->maintenanceRequest?->ticket_number ?? "#{$record->maintenance_request_id}");

                                return new HtmlString(
                                    "<div style=\"padding: 12px 16px; border-radius: 8px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 13px;\"><strong>Converted to Maintenance Request:</strong> {$ticketNum}</div>"
                                );
                            }

                            $reason = e($record->rejection_reason ?? 'No reason provided.');

                            return new HtmlString(
                                "<div style=\"padding: 12px 16px; border-radius: 8px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 13px;\"><strong>Rejected:</strong> {$reason}</div>"
                            );
                        }),

                    Select::make('property_id')
                        ->label('Target Property')
                        ->options(fn () => Property::all()->mapWithKeys(fn ($p) => [
                            $p->id => ($p->code ? "{$p->code} - " : '').($p->building_name ?: "Property #{$p->id}"),
                        ]))
                        ->searchable()
                        ->required()
                        ->disabled(fn ($record) => (bool) ($record && ! $record->isPendingReview()))
                        ->columnSpanFull(),

                    TextInput::make('title')
                        ->label('Issue Summary')
                        ->placeholder('e.g. Kitchen sink pipe leaking')
                        ->required()
                        ->maxLength(255)
                        ->disabled(fn ($record) => (bool) ($record && ! $record->isPendingReview()))
                        ->columnSpanFull(),

                    Select::make('reported_severity')
                        ->label('Severity')
                        ->options(MaintenanceSeverity::class)
                        ->default(MaintenanceSeverity::MEDIUM->value)
                        ->required()
                        ->disabled(fn ($record) => (bool) ($record && ! $record->isPendingReview())),

                    Select::make('reporter_type')
                        ->label('Reported By')
                        ->options([
                            'staff' => 'Dwelly Staff',
                            'tenant' => 'Tenant',
                            'owner' => 'Owner',
                        ])
                        ->default('staff')
                        ->required()
                        ->disabled(fn ($record) => (bool) ($record && ! $record->isPendingReview())),

                    Textarea::make('description')
                        ->label('Issue Description')
                        ->placeholder('Describe what was observed on site...')
                        ->rows(4)
                        ->required()
                        ->disabled(fn ($record) => (bool) ($record && ! $record->isPendingReview()))
                        ->columnSpanFull(),

                    SpatieMediaLibraryFileUpload::make('issue_photos')
                        ->collection('issue_photos')
                        ->label('Issue Photos / Videos')
                        ->multiple()
                        ->panelLayout('grid')
                        ->imagePreviewHeight('140')
                        ->openable()
                        ->downloadable()
                        ->previewable()
                        ->disabled(fn ($record) => (bool) ($record && ! $record->isPendingReview()))
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('intake_number')
                    ->label('Intake #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('property.code')
                    ->label('Property')
                    ->searchable()
                    ->sortable()
                    ->formatStateUsing(fn ($state, $record) => $state ?: ($record->property?->building_name ?? '—')),

                TextColumn::make('title')
                    ->label('Issue / Severity')
                    ->searchable()
                    ->limit(32)
                    ->description(fn ($record) => $record->reported_severity?->getLabel() ?? ucfirst((string) $record->reported_severity)),

                TextColumn::make('status')
                    ->badge()
                    ->sortable(),

                TextColumn::make('submittedBy.name')
                    ->label('Submitted By')
                    ->placeholder('—')
                    ->searchable(),

                TextColumn::make('maintenanceRequest.ticket_number')
                    ->label('Maintenance Ticket')
                    ->placeholder('—')
                    ->url(fn ($record) => $record->maintenanceRequest
                        ? MaintenanceRequestResource::getUrl('edit', ['record' => $record->maintenanceRequest])
                        : null)
                    ->color('primary'),

                TextColumn::make('created_at')
                    ->label('Submitted At')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options(MaintenanceIntakeStatus::class),
                SelectFilter::make('reported_severity')
                    ->label('Severity')
                    ->options(MaintenanceSeverity::class),
            ])
            ->recordActions([
                static::makeConvertAction(),
                static::makeRejectAction(),
            ]);
    }

    public static function makeConvertAction(): Action
    {
        return Action::make('convertToRequest')
            ->label('Convert to Request')
            ->icon('heroicon-o-arrow-right-circle')
            ->color('success')
            ->visible(fn (MaintenanceIntake $record): bool => auth()->user()?->can('convert', $record) ?? false)
            ->modalHeading('Convert Issue Report to Maintenance Request')
            ->modalDescription('Review severity, set target completion days, and assign staff to create an official Maintenance Request.')
            ->form(fn (MaintenanceIntake $record) => [
                Grid::make(2)
                    ->schema([
                        Select::make('severity')
                            ->label('Severity')
                            ->options(MaintenanceSeverity::class)
                            ->default($record->reported_severity?->value ?? MaintenanceSeverity::MEDIUM->value)
                            ->required(),

                        TextInput::make('recommended_days')
                            ->label('Recommended Days')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(365)
                            ->suffix('days')
                            ->placeholder('e.g. 5'),

                        Select::make('assigned_inspector_id')
                            ->label('Assigned Staff / Inspector')
                            ->options(fn () => User::pluck('name', 'id'))
                            ->default($record->submitted_by_id)
                            ->searchable()
                            ->nullable(),

                        Select::make('payer_type')
                            ->label('Who Pays? (Optional)')
                            ->options(PayerType::class)
                            ->nullable(),

                        Toggle::make('is_direct_vendor')
                            ->label('Direct Repair (Client Handles Vendor)')
                            ->default(false)
                            ->columnSpanFull(),
                    ]),
            ])
            ->action(function (MaintenanceIntake $record, array $data) {
                abort_unless(
                    auth()->user()?->can('convert', $record) ?? false,
                    403,
                    'Unauthorized to convert intake reports.'
                );

                $maintenanceRequest = $record->convertToMaintenanceRequest($data, auth()->user());

                Notification::make()
                    ->title('Converted to Maintenance Request')
                    ->body("Created Maintenance Request #{$maintenanceRequest->ticket_number}.")
                    ->success()
                    ->send();

                return redirect(MaintenanceRequestResource::getUrl('edit', ['record' => $maintenanceRequest]));
            });
    }

    public static function makeRejectAction(): Action
    {
        return Action::make('rejectIntake')
            ->label('Reject')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (MaintenanceIntake $record): bool => auth()->user()?->can('reject', $record) ?? false)
            ->modalHeading('Reject Issue Report')
            ->form([
                Textarea::make('rejection_reason')
                    ->label('Reason for Rejection')
                    ->placeholder('e.g. Duplicate report, minor wear & tear, or invalid issue...')
                    ->required()
                    ->rows(3),
            ])
            ->action(function (MaintenanceIntake $record, array $data) {
                abort_unless(
                    auth()->user()?->can('reject', $record) ?? false,
                    403,
                    'Unauthorized to reject intake reports.'
                );

                $record->reject($data['rejection_reason'], auth()->user());

                Notification::make()
                    ->title('Issue Report Rejected')
                    ->body("Intake #{$record->intake_number} has been rejected.")
                    ->warning()
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMaintenanceIntakes::route('/'),
            'create' => CreateMaintenanceIntake::route('/create'),
            'edit' => EditMaintenanceIntake::route('/{record}/edit'),
        ];
    }
}
