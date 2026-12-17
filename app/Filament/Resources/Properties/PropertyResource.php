<?php

namespace App\Filament\Resources\Properties;

use App\Domain\Auth\Enums\RoleName;
use App\Domain\Property\Models\Property;
use App\Filament\Resources\Properties\Pages\EditProperty;
use App\Filament\Resources\Properties\Pages\ListProperties;
use App\Filament\Resources\Properties\Pages\OnboardingDashboard;
use App\Filament\Resources\Properties\Pages\PropertyFinancials;
use App\Filament\Resources\Properties\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\Properties\RelationManagers\AmenitiesRelationManager;
use App\Filament\Resources\Properties\RelationManagers\AuditsRelationManager;
use App\Filament\Resources\Properties\RelationManagers\ChangeRequestsRelationManager;
use App\Filament\Resources\Properties\RelationManagers\EstablishmentsRelationManager;
use App\Filament\Resources\Properties\RelationManagers\InventoriesRelationManager;
use App\Filament\Resources\Properties\RelationManagers\MaintenanceRequestsRelationManager;
use App\Filament\Resources\Properties\RelationManagers\PhotosRelationManager;
use App\Filament\Resources\Properties\RelationManagers\PricingVersionsRelationManager;
use App\Filament\Resources\Properties\RelationManagers\RoomsRelationManager;
use App\Filament\Resources\Properties\RelationManagers\TasksRelationManager;
use App\Filament\Resources\Properties\RelationManagers\UtilitiesRelationManager;
use App\Filament\Resources\Properties\Schemas\PropertyForm;
use App\Filament\Resources\Properties\Tables\PropertiesTable;
use BackedEnum;
use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PropertyResource extends Resource
{
    protected static ?string $model = Property::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static \UnitEnum|string|null $navigationGroup = 'Properties & Leasing';

    protected static ?string $navigationLabel = 'Properties';

    protected static ?int $navigationSort = 2;

    public static function shouldRegisterNavigation(): bool
    {
        $user = auth()->user();

        return static::canViewAny()
            && ($user?->hasRole(RoleName::BUSINESS_OWNER->value) || ($user?->can('property.access') ?? false));
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('viewAny', Property::class) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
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
        return PropertyForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PropertiesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            RoomsRelationManager::class,
            InventoriesRelationManager::class,
            AmenitiesRelationManager::class,
            EstablishmentsRelationManager::class,
            PhotosRelationManager::class,
            PricingVersionsRelationManager::class,
            UtilitiesRelationManager::class,
            RelationGroup::make('Operations, Tasks & Audits', [
                TasksRelationManager::class,
                MaintenanceRequestsRelationManager::class,
                AuditsRelationManager::class,
            ]),
            ActivitiesRelationManager::class,
            ChangeRequestsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProperties::route('/'),
            'edit' => EditProperty::route('/{record}/edit'),
            'financials' => PropertyFinancials::route('/{record}/financials'),
            'onboarding' => OnboardingDashboard::route('/{record}/onboarding'),
        ];
    }
}
