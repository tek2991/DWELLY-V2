<?php

namespace App\Filament\Pages\Properties;

use App\Domain\Property\Models\PropertyChangeRequest;
use App\Domain\Property\Services\PropertyChangeRequestService;
use App\Filament\Resources\Properties\PropertyResource;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;

class PropertyChangeApprovals extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.properties.property-change-approvals';

    protected static \UnitEnum|string|null $navigationGroup = 'Properties & Leasing';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Property Change Approvals';

    protected static ?int $navigationSort = 3;

    public function getTitle(): string|Htmlable
    {
        return 'Property Change Approval Queue';
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->can('property.change.approve') || $user->can('property.change.bypass');
    }

    public static function getNavigationBadge(): ?string
    {
        $count = PropertyChangeRequest::query()->pending()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                PropertyChangeRequest::query()
                    ->with(['property', 'requester', 'reviewer'])
                    ->latest('submitted_at')
            )
            ->columns([
                TextColumn::make('property.building_name')
                    ->label('Property')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(fn (PropertyChangeRequest $record): ?string => $record->property?->code ? "#{$record->property->code}" : null)
                    ->url(fn (PropertyChangeRequest $record): ?string => $record->property ? PropertyResource::getUrl('edit', ['record' => $record->property]) : null),

                TextColumn::make('target_label')
                    ->label('Target')
                    ->badge()
                    ->color('info'),

                TextColumn::make('action')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'create' => 'success',
                        'delete' => 'danger',
                        default => 'warning',
                    }),

                TextColumn::make('summary')
                    ->label('Summary')
                    ->wrap()
                    ->limit(60),

                TextColumn::make('requester.name')
                    ->label('Submitted By')
                    ->searchable(),

                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        'cancelled' => 'gray',
                        default => 'warning',
                    }),

                TextColumn::make('submitted_at')
                    ->label('Submitted')
                    ->dateTime('d M Y, H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                        'cancelled' => 'Cancelled',
                    ])
                    ->default('pending'),
            ])
            ->recordActions([
                Action::make('viewDiff')
                    ->label('Review Diff')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (PropertyChangeRequest $record): string => "Edit Request #{$record->id} — {$record->property?->building_name}")
                    ->modalWidth(Width::ThreeExtraLarge)
                    ->modalContent(fn (PropertyChangeRequest $record) => view('filament.components.property-change-diff', [
                        'record' => $record,
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PropertyChangeRequest $record): bool => auth()->user()?->can('approve', $record) ?? false)
                    ->authorize(fn (PropertyChangeRequest $record): bool => auth()->user()?->can('approve', $record) ?? false)
                    ->requiresConfirmation()
                    ->modalHeading('Approve & Apply Property Edit')
                    ->modalDescription('Approving this request will immediately apply the proposed changes to the live property.')
                    ->form([
                        Textarea::make('review_notes')
                            ->label('Approval Notes (Optional)')
                            ->rows(2),
                    ])
                    ->action(function (PropertyChangeRequest $record, array $data): void {
                        app(PropertyChangeRequestService::class)->approve(
                            $record,
                            auth()->user(),
                            $data['review_notes'] ?? null,
                        );

                        Notification::make()
                            ->success()
                            ->title('Change Request Approved')
                            ->body('The proposed changes have been applied to the property.')
                            ->send();
                    }),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (PropertyChangeRequest $record): bool => auth()->user()?->can('reject', $record) ?? false)
                    ->authorize(fn (PropertyChangeRequest $record): bool => auth()->user()?->can('reject', $record) ?? false)
                    ->form([
                        Textarea::make('review_notes')
                            ->label('Rejection Reason')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (PropertyChangeRequest $record, array $data): void {
                        app(PropertyChangeRequestService::class)->reject(
                            $record,
                            auth()->user(),
                            $data['review_notes'],
                        );

                        Notification::make()
                            ->warning()
                            ->title('Change Request Rejected')
                            ->body('The edit request was rejected without modifying the property.')
                            ->send();
                    }),
            ]);
    }
}
