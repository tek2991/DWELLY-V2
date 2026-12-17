<?php

namespace App\Filament\Resources\Properties\RelationManagers;

use App\Domain\Property\Models\PropertyChangeRequest;
use App\Domain\Property\Services\PropertyChangeRequestService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ChangeRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'changeRequests';

    protected static ?string $title = 'Property Edit History';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('viewAny', PropertyChangeRequest::class) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('submitted_at', 'desc')
            ->columns([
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
                TextColumn::make('reviewer.name')
                    ->label('Reviewed By')
                    ->placeholder('—'),
            ])
            ->recordActions([
                Action::make('viewDiff')
                    ->label('View Diff')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (PropertyChangeRequest $record): string => "Edit Request #{$record->id} — {$record->target_label}")
                    ->modalWidth(Width::ThreeExtraLarge)
                    ->modalContent(fn (PropertyChangeRequest $record) => view('filament.components.property-change-diff', [
                        'record' => $record->loadMissing(['requester', 'reviewer']),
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

                Action::make('cancel')
                    ->label('Cancel')
                    ->icon('heroicon-o-trash')
                    ->color('gray')
                    ->visible(fn (PropertyChangeRequest $record): bool => auth()->user()?->can('cancel', $record) ?? false)
                    ->authorize(fn (PropertyChangeRequest $record): bool => auth()->user()?->can('cancel', $record) ?? false)
                    ->requiresConfirmation()
                    ->action(function (PropertyChangeRequest $record): void {
                        app(PropertyChangeRequestService::class)->cancel($record, auth()->user());

                        Notification::make()
                            ->info()
                            ->title('Change Request Cancelled')
                            ->send();
                    }),
            ]);
    }
}
