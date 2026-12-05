<?php

namespace App\Filament\Resources\Properties\RelationManagers;

use App\Filament\Resources\Properties\Pages\PropertyFinancials;
use App\Filament\Resources\Properties\RelationManagers\Traits\LocksDuringPropertyOnboarding;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PricingVersionsRelationManager extends RelationManager
{
    use LocksDuringPropertyOnboarding;

    protected static string $relationship = 'pricingVersions';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return PropertyFinancials::canAccess(['record' => $ownerRecord->id]);
    }

    protected function canManageFinancials(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->can('property.financials.manage')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Accountant'])
            || $user->roles->isEmpty();
    }

    public function canCreate(): bool
    {
        return $this->canManageFinancials();
    }

    public function canEdit(Model $record): bool
    {
        return $this->canManageFinancials();
    }

    public function canDelete(Model $record): bool
    {
        return $this->canManageFinancials();
    }

    public function canDeleteAny(): bool
    {
        return $this->canManageFinancials();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('effective_from')
                    ->required(),
                DatePicker::make('effective_to'),
                TextInput::make('rent')
                    ->numeric()
                    ->prefix('₹'),
                TextInput::make('security_deposit')
                    ->numeric()
                    ->prefix('₹'),
                TextInput::make('society_fee')
                    ->numeric()
                    ->prefix('₹'),
                TextInput::make('booking_amount')
                    ->numeric()
                    ->prefix('₹'),
                Textarea::make('notes')
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('effective_from')
            ->columns([
                TextColumn::make('effective_from')
                    ->date()
                    ->sortable(),
                TextColumn::make('effective_to')
                    ->date()
                    ->sortable(),
                TextColumn::make('rent')
                    ->money('INR')
                    ->sortable(),
                TextColumn::make('security_deposit')
                    ->money('INR')
                    ->sortable(),
                TextColumn::make('society_fee')
                    ->money('INR')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
