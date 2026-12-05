<?php

namespace App\Filament\Resources\Operations;

use App\Domain\Task\Models\Task;
use App\Filament\Resources\Operations\TaskResource\Pages\CreateTask;
use App\Filament\Resources\Operations\TaskResource\Pages\EditTask;
use App\Filament\Resources\Operations\TaskResource\Pages\ListTasks;
use App\Filament\Resources\Operations\TaskResource\Schemas\TaskForm;
use App\Filament\Resources\Operations\TaskResource\Tables\TasksTable;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class TaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static \UnitEnum|string|null $navigationGroup = 'Maintenance & Field Ops';

    protected static ?string $navigationLabel = 'Operations Tasks';

    protected static ?int $navigationSort = 3;

    public static function canViewAny(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->roles->isEmpty()) {
            return true;
        }

        return $user->can('task.access')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager', 'Operations Executive']);
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->roles->isEmpty()) {
            return true;
        }

        return $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager']);
    }

    public static function canDeleteAny(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->roles->isEmpty()) {
            return true;
        }

        return $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager']);
    }

    public static function form(Schema $schema): Schema
    {
        return TaskForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return TasksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTasks::route('/'),
            'create' => CreateTask::route('/create'),
            'edit' => EditTask::route('/{record}/edit'),
        ];
    }
}
