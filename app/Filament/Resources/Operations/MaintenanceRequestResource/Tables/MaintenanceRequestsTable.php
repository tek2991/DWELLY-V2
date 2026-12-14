<?php

namespace App\Filament\Resources\Operations\MaintenanceRequestResource\Tables;

use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Audit\Services\AuditReviewService;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Enums\PayerType;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class MaintenanceRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('ticket_number')
                    ->label('Ticket #')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('property.code')
                    ->label('Property / Target')
                    ->searchable()
                    ->sortable()
                    ->formatStateUsing(fn ($state, $record) => $state ?: ($record->property?->building_name ?? $record->getTargetLabel()))
                    ->tooltip(function ($record) {
                        $property = $record->property;
                        if (! $property) {
                            return $record->mou?->opportunity?->address ?? $record->opportunity?->address;
                        }

                        $parts = array_filter([
                            $property->building_name,
                            $property->locality ?? $property->area,
                            $property->city,
                        ]);

                        return ! empty($parts) ? implode(', ', $parts) : ($property->building_name ?: "Property #{$property->id}");
                    }),

                TextColumn::make('title')
                    ->label('Title / Severity')
                    ->searchable()
                    ->limit(28)
                    ->tooltip(fn ($record) => $record->title)
                    ->description(fn ($record) => $record->severity?->getLabel() ?? ucfirst((string) $record->severity)),

                TextColumn::make('days_remaining')
                    ->label('Timeline')
                    ->state(fn ($record) => $record->getDaysRemainingLabel())
                    ->badge()
                    ->color(function ($record) {
                        if (in_array($record->status, [MaintenanceStatus::RESOLVED, MaintenanceStatus::CLOSED, MaintenanceStatus::CANCELLED])) {
                            return 'gray';
                        }
                        $days = $record->getDaysRemaining();
                        if ($days === null) {
                            return 'gray';
                        }
                        if ($days < 0) {
                            return 'danger';
                        }
                        if ($days <= 1) {
                            return 'warning';
                        }

                        return 'success';
                    })
                    ->description(fn ($record) => $record->recommended_date
                        ? 'Target: '.$record->recommended_date->format('d M Y')
                        : ($record->recommended_days ? "Target: {$record->recommended_days}d" : null))
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('recommended_date', $direction)->orderBy('recommended_days', $direction)),

                TextColumn::make('status')
                    ->badge()
                    ->sortable(),

                TextColumn::make('payer_type')
                    ->label('Payer / Route')
                    ->badge()
                    ->sortable()
                    ->description(fn ($record) => $record->is_direct_vendor ? 'Direct' : 'Dwelly Coordinated'),

                TextColumn::make('total_client_cost')
                    ->label('Quoted (₹)')
                    ->money('INR')
                    ->visible(fn (): bool => auth()->user()?->can('viewAny', \App\Domain\Maintenance\Models\MaintenanceClientQuote::class) ?? false)
                    ->state(fn ($record) => $record->total_client_cost > 0 ? $record->total_client_cost : $record->quotation_amount)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('assignedInspector.name')
                    ->label('Assigned To')
                    ->placeholder('Unassigned')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('created_at')
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('property')
                    ->label('Property')
                    ->relationship('property', 'building_name')
                    ->searchable()
                    ->preload(),
                SelectFilter::make('status')
                    ->options(MaintenanceStatus::class),
                SelectFilter::make('severity')
                    ->label('Severity')
                    ->options(MaintenanceSeverity::class),
                SelectFilter::make('payer_type')
                    ->options(PayerType::class),
                TernaryFilter::make('is_direct_vendor')
                    ->label('Execution Route')
                    ->trueLabel('Direct Repair')
                    ->falseLabel('Dwelly Coordinated'),
            ])
            ->recordActions([
                Action::make('closeTicket')
                    ->label('Close Ticket')
                    ->icon('heroicon-o-lock-closed')
                    ->color(fn ($record) => $record->isWorkCompleted() ? 'success' : 'gray')
                    ->disabled(fn ($record) => ! $record->isWorkCompleted())
                    ->tooltip(fn ($record) => ! $record->isWorkCompleted()
                        ? 'Work must be marked completed with client acceptance before closing this ticket.'
                        : 'Close this completed maintenance ticket.')
                    ->requiresConfirmation()
                    ->modalHeading('Close Maintenance Request')
                    ->modalDescription('Are you sure you want to close this maintenance ticket?')
                    ->visible(fn ($record) => ! in_array($record->status, [MaintenanceStatus::CLOSED, MaintenanceStatus::CANCELLED])
                        && (auth()->user()?->can('signOff', $record) ?? false))
                    ->action(function ($record) {
                        abort_unless(
                            auth()->user()?->can('signOff', $record) ?? false,
                            403,
                            'Unauthorized to sign off or close maintenance tickets.'
                        );

                        if ($record->triggered_audit_id && $record->triggeredAudit) {
                            $auditStatus = $record->triggeredAudit->status;
                            $statusVal = $auditStatus instanceof AuditStatus ? $auditStatus->value : (string) $auditStatus;
                            if (! in_array($statusVal, ['approved', 'completed']) && ! $record->triggeredAudit->is_locked) {
                                Notification::make()
                                    ->title('Cannot Close Maintenance Request')
                                    ->body('The linked post-repair verification audit is currently in progress. Please approve or complete the audit first.')
                                    ->warning()
                                    ->persistent()
                                    ->send();

                                return;
                            }
                        }

                        $record->update([
                            'status' => MaintenanceStatus::CLOSED,
                            'resolved_at' => $record->resolved_at ?? now(),
                            'completed_at' => $record->completed_at ?? now(),
                        ]);

                        if ($record->triggered_audit_id && $record->triggeredAudit && ! $record->triggeredAudit->is_locked) {
                            app(AuditReviewService::class)->lockAudit($record->triggeredAudit, auth()->user());
                        }

                        Notification::make()
                            ->title('Maintenance Request Closed')
                            ->body("Ticket #{$record->ticket_number} has been closed successfully.")
                            ->success()
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }
}
