<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

class OperationsQuickActionsWidget extends Widget
{
    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.operations-quick-actions';

    protected int | string | array $columnSpan = 'full';

    public static function canView(): bool
    {
        return \App\Filament\Resources\Operations\MOUResource::canCreate()
            || \App\Filament\Resources\Operations\MaintenanceRequestResource::canCreate()
            || \App\Filament\Resources\Parties\PartyResource::canCreate();
    }
}
