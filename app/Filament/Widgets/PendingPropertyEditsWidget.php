<?php

namespace App\Filament\Widgets;

use App\Domain\Property\Models\PropertyChangeRequest;
use App\Filament\Pages\Operations\OperationsDashboard;
use Filament\Actions\Action;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class PendingPropertyEditsWidget extends BaseWidget
{
    protected static ?int $sort = 5;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null
            && OperationsDashboard::canAccess()
            && ($user->can('property.change.approve') || $user->can('property.change.bypass') || $user->can('property.viewAny'));
    }

    public function table(Table $table): Table
    {
        $targetUrl = OperationsDashboard::getUrl(['tab' => 'property_edits']);

        return $table
            ->query(
                PropertyChangeRequest::query()
                    ->pending()
                    ->with(['property', 'requester'])
                    ->latest('submitted_at')
            )
            ->recordUrl(fn (): string => $targetUrl)
            ->columns([
                Tables\Columns\TextColumn::make('property.building_name')
                    ->label('Property')
                    ->description(fn (PropertyChangeRequest $record): ?string => $record->summary)
                    ->searchable()
                    ->weight('semibold'),

                Tables\Columns\TextColumn::make('target_label')
                    ->label('Target')
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('requester.name')
                    ->label('Submitted By'),

                Tables\Columns\TextColumn::make('submitted_at')
                    ->label('Submitted')
                    ->since(),
            ])
            ->recordActions([
                Action::make('review')
                    ->label('Review')
                    ->icon('heroicon-m-arrow-top-right-on-square')
                    ->url($targetUrl),
            ])
            ->heading('Property Edits Awaiting Approval')
            ->emptyStateHeading('No Pending Property Edit Requests')
            ->emptyStateDescription('All submitted property edits have been reviewed.');
    }
}
