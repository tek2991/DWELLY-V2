<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Operations\AuditResource;
use App\Filament\Resources\Operations\MaintenanceRequestResource;
use App\Filament\Resources\Operations\OpportunityResource;
use App\Filament\Resources\TenancyAgreements\TenancyAgreementResource;
use Filament\Widgets\Widget;

class DashboardQuickActionsWidget extends Widget
{
    protected string $view = 'filament.widgets.dashboard-quick-actions-widget';

    protected int | string | array $columnSpan = [
        'default' => 'full',
        'sm' => 'full',
        'md' => 'full',
        'lg' => 'full',
        'xl' => 'full',
    ];

    protected static ?int $sort = 0;

    public static function canView(): bool
    {
        return count((new static())->getQuickActions()) > 0;
    }

    public function getQuickActions(): array
    {
        $actions = [];
        $user = auth()->user();

        if (OpportunityResource::canCreate()) {
            $actions[] = [
                'label' => 'Add Opportunity',
                'description' => 'Onboard new lead',
                'icon' => 'heroicon-m-sparkles',
                'color' => '#0284c7',
                'bg_light' => '#f0f9ff',
                'border_color' => '#bae6fd',
                'url' => OpportunityResource::getUrl('create'),
            ];
        }

        if (TenancyAgreementResource::canCreate()) {
            $actions[] = [
                'label' => 'New Tenancy',
                'description' => 'Draft lease agreement',
                'icon' => 'heroicon-m-document-text',
                'color' => '#059669',
                'bg_light' => '#ecfdf5',
                'border_color' => '#a7f3d0',
                'url' => TenancyAgreementResource::getUrl('create'),
            ];
        }

        if (MaintenanceRequestResource::canCreate()) {
            $actions[] = [
                'label' => 'Log Repair Ticket',
                'description' => 'Maintenance issue',
                'icon' => 'heroicon-m-wrench-screwdriver',
                'color' => '#dc2626',
                'bg_light' => '#fef2f2',
                'border_color' => '#fecaca',
                'url' => MaintenanceRequestResource::getUrl('create'),
            ];
        }

        if (AuditResource::canCreate()) {
            $actions[] = [
                'label' => 'Schedule Audit',
                'description' => 'Property inspection',
                'icon' => 'heroicon-m-clipboard-document-check',
                'color' => '#d97706',
                'bg_light' => '#fffbeb',
                'border_color' => '#fde68a',
                'url' => AuditResource::getUrl('create'),
            ];
        }

        if (\App\Filament\Pages\Billing\BulkGenerateMonthlyRent::canAccess()
            && ($user?->can('billing.rent.generate') || $user?->hasAnyRole(['Business Owner', 'Accountant']) || (bool) $user?->roles->isEmpty())) {
            $actions[] = [
                'label' => 'Generate Rent',
                'description' => 'Monthly billing cycle',
                'icon' => 'heroicon-m-banknotes',
                'color' => '#10b981',
                'bg_light' => '#f0fdf4',
                'border_color' => '#bbf7d0',
                'url' => url('/operations/bulk-generate-monthly-rent'),
            ];
        }

        if (\App\Filament\Pages\Billing\BulkGenerateOwnerPayouts::canAccess()
            && ($user?->can('payout.bulk.generate') || $user?->can('payout.disburse') || $user?->hasAnyRole(['Business Owner', 'Accountant']) || (bool) $user?->roles->isEmpty())) {
            $actions[] = [
                'label' => 'Disburse Payouts',
                'description' => 'Batch owner transfer',
                'icon' => 'heroicon-m-arrow-up-tray',
                'color' => '#2563eb',
                'bg_light' => '#eff6ff',
                'border_color' => '#bfdbfe',
                'url' => url('/operations/bulk-generate-owner-payouts'),
            ];
        }

        if (\App\Filament\Pages\Operations\OperationsDashboard::canAccess() && TenancyAgreementResource::canViewAny()) {
            $actions[] = [
                'label' => 'Renewals Console',
                'description' => 'Expiring lease pipeline',
                'icon' => 'heroicon-m-arrow-path',
                'color' => '#7c3aed',
                'bg_light' => '#f5f3ff',
                'border_color' => '#ddd6fe',
                'url' => url('/operations/operations-dashboard?tab=renewals'),
            ];
        }

        return $actions;
    }
}
