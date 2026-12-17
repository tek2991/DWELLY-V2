<?php

namespace App\Filament\Resources\Properties\RelationManagers;

use App\Domain\Property\Models\Property;
use App\Domain\Property\Models\RoomDefinition;
use App\Domain\Property\Models\RoomType;
use App\Filament\Resources\Properties\RelationManagers\Traits\LocksDuringPropertyOnboarding;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use App\Filament\Resources\Properties\RelationManagers\Traits\StagesPropertyRelationChanges;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class RoomsRelationManager extends RelationManager
{
    use LocksDuringPropertyOnboarding;
    use StagesPropertyRelationChanges;

    protected static string $relationship = 'rooms';

    public function canMutateRooms(): bool
    {
        $property = $this->getOwnerRecord();
        $user = auth()->user();

        if (! $property instanceof Property || ! $user) {
            return false;
        }

        $status = strtolower($property->status ?? 'draft');
        $onboardingStatus = $property->onboardingProject?->status ?? 'Draft';

        if (in_array($status, ['draft', 'onboarding']) || $onboardingStatus !== 'Activated') {
            return $user->can('update', $property);
        }

        return $user->can('updateStructure', $property);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('room_definition_id')
                    ->relationship('roomDefinition', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->unique(modifyRuleUsing: function (Unique $rule, RelationManager $livewire) {
                        return $rule->where('property_id', $livewire->getOwnerRecord()->id);
                    }, ignoreRecord: true),
                TextInput::make('custom_name')
                    ->maxLength(255),
                TextInput::make('floor')
                    ->numeric(),
                TextInput::make('area')
                    ->numeric(),
                Textarea::make('description'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('roomDefinition.roomType.name')
                    ->label('Type')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('roomDefinition.name')
                    ->label('Definition')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('custom_name')
                    ->label('Custom Name')
                    ->searchable(),
                TextColumn::make('floor')
                    ->sortable(),
            ])
            ->filters([
                //
            ])
            ->headerActions([
                Action::make('addRooms')
                    ->visible(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms())
                    ->authorize(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms())
                    ->label('Add Rooms')
                    ->icon('heroicon-o-plus')
                    ->form([
                        Select::make('room_type_id')
                            ->label('Room Type')
                            ->options(RoomType::query()->pluck('name', 'id'))
                            ->live()
                            ->afterStateUpdated(fn ($set) => $set('room_definition_ids', [])),

                        CheckboxList::make('room_definition_ids')
                            ->label('Room Definitions')
                            ->options(fn ($get) => RoomDefinition::query()
                                ->where('room_type_id', $get('room_type_id'))
                                ->pluck('name', 'id')
                            )
                            ->disableOptionWhen(fn (string $value, RelationManager $livewire) => $livewire->getOwnerRecord()->rooms()->where('room_definition_id', $value)->exists()
                            )
                            ->visible(fn ($get) => filled($get('room_type_id')))
                            ->columns(2)
                            ->bulkToggleable()
                            ->hintAction(
                                Action::make('createDefinition')
                                    ->label('Add New Definition')
                                    ->icon('heroicon-m-plus')
                                    ->form([
                                        TextInput::make('name')
                                            ->required()
                                            ->maxLength(255),
                                    ])
                                    ->action(function (array $data, $get, $set) {
                                        $def = RoomDefinition::create([
                                            'room_type_id' => $get('room_type_id'),
                                            'name' => $data['name'],
                                            'slug' => Str::slug($data['name'].'-'.uniqid()),
                                        ]);

                                        $current = $get('room_definition_ids') ?? [];
                                        $current[] = (string) $def->id;
                                        $set('room_definition_ids', $current);
                                    })
                            ),
                    ])
                    ->action(function (array $data, RelationManager $livewire) {
                        $property = $livewire->getOwnerRecord();
                        $definitionIds = $data['room_definition_ids'] ?? [];
                        foreach ($definitionIds as $defId) {
                            if (! $property->rooms()->where('room_definition_id', $defId)->exists()) {
                                $livewire->createOrStageRelationRecord([
                                    'room_definition_id' => $defId,
                                ], "Added room definition #{$defId}");
                            }
                        }
                        Notification::make()
                            ->title($livewire->requiresApprovalForOwner() ? 'Rooms submitted for approval' : 'Rooms added successfully')
                            ->success()
                            ->send();

                        $livewire->dispatch('refresh-onboarding-progress');
                    }),
            ])
            ->recordActions([
                $this->configureEditAction(EditAction::make())
                    ->visible(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms())
                    ->authorize(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms()),
                $this->configureDeleteAction(DeleteAction::make())
                    ->visible(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms())
                    ->authorize(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms()),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    $this->configureDeleteBulkAction(DeleteBulkAction::make())
                        ->visible(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms())
                        ->authorize(fn (RelationManager $livewire): bool => ! $livewire->isReadOnly() && $livewire->canMutateRooms()),
                ]),
            ]);
    }
}
