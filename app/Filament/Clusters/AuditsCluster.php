<?php

namespace App\Filament\Clusters;

use Filament\Clusters\Cluster;

class AuditsCluster extends Cluster
{
    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Audits & Inspections';

    protected static \UnitEnum|string|null $navigationGroup = 'Maintenance & Field Ops';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'audits';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->roles->isEmpty()) {
            return true;
        }

        return $user->can('audit.access')
            || $user->can('audit.viewAny')
            || $user->hasAnyRole(['Business Owner', 'City Manager', 'Operations Manager', 'Operations Executive']);
    }
}
