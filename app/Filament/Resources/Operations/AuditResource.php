<?php

namespace App\Filament\Resources\Operations;

use App\Domain\Audit\Enums\AuditExtensionStatus;
use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Audit\Enums\AuditType;
use App\Domain\Audit\Models\Audit;
use App\Domain\Audit\Models\AuditDateLog;
use App\Filament\Clusters\AuditsCluster;
use App\Filament\Resources\Operations\AuditResource\Pages;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class AuditResource extends Resource
{
    protected static ?string $model = Audit::class;

    protected static ?string $cluster = AuditsCluster::class;

    protected static ?string $navigationLabel = 'All Audits';

    protected static ?int $navigationSort = 1;

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', Audit::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create', Audit::class) ?? false;
    }

    public static function makeChangeDateAction(string $name): Action
    {
        return Action::make($name)
            ->label('Change Date')
            ->icon('heroicon-o-calendar-days')
            ->color('primary')
            ->visible(fn (?Audit $record): bool => (bool) $record
                && (auth()->user()?->can('changeRecommendedDate', $record) ?? false))
            ->modalHeading('Change Recommended Date')
            ->modalDescription('Update the target completion date and record a mandatory remark.')
            ->form(fn (Audit $record): array => [
                Forms\Components\Placeholder::make('current_recommended_date')
                    ->label('Current Recommended Date')
                    ->content($record->recommended_date ? $record->recommended_date->format('d M Y') : 'Not Set'),
                Forms\Components\DatePicker::make('new_date')
                    ->label('New Recommended Date')
                    ->native(false)
                    ->minDate(now()->startOfDay())
                    ->rule('after_or_equal:today')
                    ->default($record->recommended_date && $record->recommended_date->gte(now()->startOfDay()) ? $record->recommended_date : null)
                    ->required(),
                Forms\Components\Textarea::make('remark')
                    ->label('Remark')
                    ->placeholder('Explain why the recommended date is being changed...')
                    ->rows(3)
                    ->required(),
            ])
            ->action(function (Audit $record, array $data, Set $set, $livewire): void {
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

                    AuditDateLog::create([
                        'branch_id' => $record->branch_id,
                        'audit_id' => $record->id,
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

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->can('update', $record) ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->can('delete', $record) ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Group::make()->schema([
                    Section::make('Audit Details')
                        ->schema([
                            Forms\Components\Select::make('property_id')
                                ->relationship('property', 'code')
                                ->getOptionLabelFromRecordUsing(fn ($record) => $record->building_name.($record->code ? ' ('.$record->code.')' : ''))
                                ->searchable()
                                ->preload()
                                ->required()
                                ->default(request()->query('property_id'))
                                ->disabled(fn (string $operation): bool => $operation === 'edit' || request()->has('property_id'))
                                ->dehydrated()
                                ->live()
                                ->afterStateUpdated(function (Set $set, $state) {
                                    if (! $state) {
                                        $set('reference_audit_id', null);

                                        return;
                                    }
                                    $latestAudit = Audit::where('property_id', $state)
                                        ->whereIn('status', [AuditStatus::COMPLETED, AuditStatus::APPROVED])
                                        ->orderBy('created_at', 'desc')
                                        ->first();
                                    if ($latestAudit) {
                                        $set('reference_audit_id', $latestAudit->id);
                                    }
                                }),

                            Forms\Components\Select::make('audit_type')
                                ->options(AuditType::class)
                                ->required()
                                ->default(request()->query('audit_type'))
                                ->disabled(fn (string $operation): bool => $operation === 'edit'),

                            Forms\Components\Select::make('tenant_id')
                                ->label('Linked Tenant')
                                ->relationship('tenant', 'display_name')
                                ->searchable()
                                ->preload()
                                ->placeholder('Select tenant (if applicable)'),

                            Forms\Components\Select::make('reference_audit_id')
                                ->label('Reference Audit')
                                ->options(function (Get $get, ?Audit $record) {
                                    $propertyId = $get('property_id');
                                    if (! $propertyId) {
                                        return [];
                                    }

                                    $query = Audit::where('property_id', $propertyId)
                                        ->whereIn('status', [AuditStatus::COMPLETED, AuditStatus::APPROVED]);

                                    if ($record) {
                                        $query->where('created_at', '<', $record->created_at);
                                    }

                                    return $query->get()->mapWithKeys(function ($audit) {
                                        return [$audit->id => $audit->audit_number.' ('.$audit->audit_type->getLabel().')'];
                                    });
                                })
                                ->searchable()
                                ->preload(),

                            Forms\Components\Select::make('inspector_id')
                                ->label('Assigned Inspector')
                                ->relationship('inspector', 'name')
                                ->searchable()
                                ->preload()
                                ->required()
                                ->disabled(fn () => ! (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                ->dehydrated(fn () => (bool) (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                ->default(fn () => auth()->id()),

                            Forms\Components\Select::make('reviewer_id')
                                ->label('Assigned Reviewer')
                                ->relationship('reviewer', 'name')
                                ->searchable()
                                ->preload()
                                ->required()
                                ->disabled(fn () => ! (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                ->dehydrated(fn () => (bool) (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                ->default(fn () => auth()->id()),

                            Forms\Components\DatePicker::make('scheduled_at')
                                ->label('Scheduled Date'),

                            Forms\Components\DatePicker::make('recommended_date')
                                ->label('Recommended Date')
                                ->native(false)
                                ->minDate(now()->startOfDay())
                                ->placeholder('Select target date')
                                ->disabled(fn (?Audit $record): bool => (bool) $record
                                    || ! (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                ->dehydrated(fn (?Audit $record): bool => ! $record
                                    && (bool) (auth()->user()?->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager'])))
                                ->helperText('Target completion date for this audit (from today onwards).')
                                ->hintAction(static::makeChangeDateAction('changeRecommendedDate')),
                        ])->columns(2),

                    Section::make('Notes')
                        ->schema([
                            Forms\Components\Textarea::make('notes')
                                ->maxLength(65535)
                                ->columnSpanFull(),
                        ]),
                ])->columnSpan(['lg' => 2]),

                Group::make()->schema([
                    Section::make('Status')
                        ->schema([
                            Forms\Components\Placeholder::make('audit_number')
                                ->label('Audit Number')
                                ->content(fn (?Audit $record): string => $record?->audit_number ?? 'Auto-generated'),

                            Forms\Components\Placeholder::make('status')
                                ->content(function (?Audit $record): HtmlString {
                                    $label = $record?->status?->getLabel() ?? 'Draft';
                                    $color = match ($record?->status) {
                                        AuditStatus::IN_PROGRESS => 'text-info-600',
                                        AuditStatus::COMPLETED => 'text-success-600',
                                        AuditStatus::APPROVED => 'text-primary-600',
                                        default => 'text-gray-600',
                                    };

                                    return new HtmlString("<span class=\"font-medium {$color}\">{$label}</span>");
                                }),

                            Forms\Components\Placeholder::make('completed_by_id')
                                ->label('Completed By')
                                ->content(fn (?Audit $record): ?string => $record?->completedBy?->name ?? '-')
                                ->visible(fn (?Audit $record) => $record && $record->completed_at),

                            Forms\Components\Placeholder::make('approved_by_id')
                                ->label('Approved By')
                                ->content(fn (?Audit $record): ?string => $record?->approvedBy?->name ?? '-')
                                ->visible(fn (?Audit $record) => $record && $record->approved_at),
                        ]),

                    Section::make('⏱ Resolution Time & Extensions')
                        ->visible(fn (?Audit $record) => (bool) $record)
                        ->headerActions([
                            static::makeChangeDateAction('changeRecommendedDateSection')
                                ->size('xs'),
                        ])
                        ->schema([
                            Forms\Components\Placeholder::make('audit_extension_requests_summary')
                                ->hiddenLabel()
                                ->content(function (?Audit $record): HtmlString {
                                    if (! $record) {
                                        return new HtmlString('');
                                    }

                                    $dueDate = $record->getDueDate();
                                    $currentTarget = $dueDate ? $dueDate->format('d M Y') : 'Not Set';
                                    $timeline = e($record->getDaysRemainingLabel());

                                    $dateLogs = $record->dateLogs()->with('changedBy')->reorder()->oldest('created_at')->get();
                                    $extensions = $record->extensionRequests()->with(['requestedBy', 'reviewedBy'])->reorder()->oldest('created_at')->get();

                                    $approvedDaysBefore = function ($cutoff) use ($extensions): int {
                                        return (int) $extensions
                                            ->filter(fn ($ext) => $ext->status === AuditExtensionStatus::APPROVED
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

                                    $html .= '<div>'
                                        .'<div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #6b7280;">Original Target Date</div>'
                                        ."<div style=\"font-weight: 700;\">{$originalTarget}"
                                        .($createdAtLabel ? " <span style=\"font-weight: 400; color: #6b7280;\">(Created {$createdAtLabel})</span>" : '')
                                        .'</div>'
                                        .'</div>';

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
                                                AuditExtensionStatus::APPROVED => 'background: #dcfce7; color: #166534;',
                                                AuditExtensionStatus::REJECTED => 'background: #fee2e2; color: #991b1b;',
                                                default => 'background: #fef3c7; color: #92400e;',
                                            };
                                            $statusLabel = e($ext->status?->getLabel() ?? 'Pending');
                                            $daysAdded = $ext->status === AuditExtensionStatus::APPROVED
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

                                    $html .= '<div style="padding-top: 2px;">'
                                        .'<div style="font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #6b7280;">Current Target Date</div>'
                                        ."<div style=\"font-weight: 700;\">{$currentTarget} &bull; <span style=\"font-weight: 600;\">{$timeline}</span></div>"
                                        .'</div>';

                                    $html .= '</div>';

                                    return new HtmlString($html);
                                }),
                        ]),
                ])->columnSpan(['lg' => 1]),
            ])
            ->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('audit_number')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('property.code')
                    ->searchable(),
                Tables\Columns\TextColumn::make('tenant.display_name')
                    ->label('Tenant')
                    ->searchable()
                    ->placeholder('N/A'),
                Tables\Columns\TextColumn::make('audit_type')
                    ->label('Type & Status')
                    ->html()
                    ->formatStateUsing(function ($state, Audit $record) {
                        $typeLabel = $record->audit_type?->getLabel() ?? '-';
                        $typeColor = $record->audit_type?->getColor() ?? 'gray';
                        $statusLabel = $record->status?->getLabel() ?? '-';
                        $statusColor = $record->status?->getColor() ?? 'gray';

                        $getBadgeStyle = function (string $color): string {
                            return match ($color) {
                                'success' => 'background-color: #dcfce7; color: #15803d; border: 1px solid #bbf7d0;',
                                'warning' => 'background-color: #fef3c7; color: #b45309; border: 1px solid #fde68a;',
                                'danger' => 'background-color: #fee2e2; color: #b91c1c; border: 1px solid #fecaca;',
                                'info' => 'background-color: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;',
                                'primary' => 'background-color: #e0e7ff; color: #4338ca; border: 1px solid #c7d2fe;',
                                'purple' => 'background-color: #f3e8ff; color: #6b21a8; border: 1px solid #e9d5ff;',
                                'teal' => 'background-color: #ccfbf1; color: #0f766e; border: 1px solid #99f6e4;',
                                default => 'background-color: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;',
                            };
                        };

                        $baseStyle = 'display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 6px; font-size: 0.75rem; font-weight: 600; line-height: 1.25;';

                        $typeBadge = '<span style="'.$baseStyle.' '.$getBadgeStyle($typeColor).'">'.e($typeLabel).'</span>';
                        $statusBadge = '<span style="'.$baseStyle.' '.$getBadgeStyle($statusColor).'">'.e($statusLabel).'</span>';

                        $lockedStyle = 'background-color: #ffe4e6; color: #be123c; border: 1px solid #fecdd3; gap: 4px;';
                        $lockedBadge = $record->is_locked
                            ? '<span style="'.$baseStyle.' '.$lockedStyle.'" title="Audit is locked"><svg style="width: 0.75rem; height: 0.75rem; color: #be123c;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>Locked</span>'
                            : '';

                        return '<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 6px;">'.
                            $typeBadge.
                            $statusBadge.
                            $lockedBadge.
                            '</div>';
                    }),
                Tables\Columns\TextColumn::make('inspector.name')
                    ->label('Inspector'),
                Tables\Columns\TextColumn::make('scheduled_at')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('days_remaining')
                    ->label('Timeline')
                    ->state(fn (Audit $record) => $record->getDaysRemainingLabel())
                    ->badge()
                    ->color(function (Audit $record) {
                        if (in_array($record->status, [AuditStatus::COMPLETED, AuditStatus::APPROVED])) {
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
                    ->description(fn (Audit $record) => $record->recommended_date
                        ? 'Target: '.$record->recommended_date->format('d M Y')
                        : ($record->recommended_days ? "Target: {$record->recommended_days}d" : null))
                    ->sortable(query: fn ($query, string $direction) => $query->orderBy('recommended_date', $direction)->orderBy('recommended_days', $direction)),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Last Updated')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(AuditStatus::class),
                Tables\Filters\SelectFilter::make('audit_type')
                    ->options(AuditType::class),
                Tables\Filters\TernaryFilter::make('is_locked')
                    ->label('Locked Status'),
            ])
            ->actions([
                Action::make('pdfReport')
                    ->label('PDF Report')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->tooltip('View / Download Inspection PDF Report')
                    ->modalHeading(fn (Audit $record) => "Inspection Report - {$record->audit_number}")
                    ->modalWidth(Width::SevenExtraLarge)
                    ->modalContent(fn (Audit $record) => view('components.audit-report-modal', ['audit' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                EditAction::make(),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAudits::route('/'),
            'create' => Pages\CreateAudit::route('/create'),
            'edit' => Pages\EditAudit::route('/{record}/edit'),
            'inspect' => Pages\InspectAudit::route('/{record}/inspect'),
            'review' => Pages\ReviewAudit::route('/{record}/review'),
        ];
    }
}
