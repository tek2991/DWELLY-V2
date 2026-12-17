<?php

namespace App\Filament\Pages\Operations;

use App\Domain\Agreement\Enums\DeboardingStatus;
use App\Domain\Agreement\Models\TenancyAgreement;
use App\Domain\Agreement\Models\TenantDeboarding;
use App\Domain\Audit\Enums\AuditExtensionStatus;
use App\Domain\Audit\Enums\AuditStatus;
use App\Domain\Audit\Models\Audit;
use App\Domain\Audit\Models\AuditExtensionRequest;
use App\Domain\Maintenance\Enums\MaintenanceExtensionStatus;
use App\Domain\Maintenance\Enums\MaintenanceIntakeStatus;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Models\MaintenanceExtensionRequest;
use App\Domain\Maintenance\Models\MaintenanceIntake;
use App\Domain\Maintenance\Models\MaintenanceRequest;
use App\Domain\Opportunity\Enums\OpportunityStatus;
use App\Domain\Opportunity\Models\Opportunity;
use App\Domain\Property\Models\Property;
use App\Domain\Property\Models\PropertyChangeRequest;
use App\Domain\Property\Services\PropertyChangeRequestService;
use App\Domain\Task\Enums\TaskStatus;
use App\Domain\Task\Models\Task;
use App\Filament\Resources\Operations\AuditResource;
use App\Filament\Resources\Operations\MaintenanceIntakeResource;
use App\Filament\Resources\Operations\MaintenanceRequestResource;
use App\Filament\Resources\Operations\OpportunityResource;
use App\Filament\Resources\Operations\TaskResource;
use App\Filament\Resources\Operations\TenantDeboardingResource;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\TenancyAgreements\TenancyAgreementResource;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

class OperationsDashboard extends Page
{
    protected string $view = 'filament.pages.operations.operations-dashboard';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::OutlinedPresentationChartLine;

    protected static \UnitEnum|string|null $navigationGroup = 'Properties & Leasing';

    protected static ?string $navigationLabel = 'Operations Dashboard';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Operations Command Center';

    #[Url(as: 'tab')]
    public string $activeTab = 'maintenance';

    public string $search = '';

    public ?string $propertyFilter = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }


        return $user->hasAnyRole([
            'Business Owner',
            'City Manager',
            'Supply Manager',
            'Demand Manager',
            'Operations Manager',
            'Operations Executive',
        ]);
    }

    public function canViewLeaseRent(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole([
            'Business Owner',
            'City Manager',
            'Supply Manager',
            'Demand Manager',
            'Operations Manager',
            'Accountant',
            'admin',
        ]) || $user->can('property.financials.view');
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function approveMaintenanceExtension(string $extensionId): void
    {
        $ext = MaintenanceExtensionRequest::with('maintenanceRequest')->findOrFail($extensionId);
        abort_unless(
            $ext->maintenanceRequest && (auth()->user()?->can('reviewExtension', $ext->maintenanceRequest) ?? false),
            403,
            'Unauthorized to approve maintenance extension requests.'
        );

        if ($ext->isPending()) {
            $ext->approve(auth()->user());
            \Filament\Notifications\Notification::make()
                ->title('Maintenance Extension Approved')
                ->body("Added +{$ext->requested_extra_days} day(s) to Ticket #{$ext->maintenanceRequest->ticket_number}.")
                ->success()
                ->send();
        }
    }

    public function approveAuditExtension(string $extensionId): void
    {
        $ext = AuditExtensionRequest::with('audit')->findOrFail($extensionId);
        abort_unless(
            $ext->audit && (auth()->user()?->can('reviewExtension', $ext->audit) ?? false),
            403,
            'Unauthorized to approve audit extension requests.'
        );

        if ($ext->isPending()) {
            $ext->approve(auth()->user());
            \Filament\Notifications\Notification::make()
                ->title('Audit Extension Approved')
                ->body("Added +{$ext->requested_extra_days} day(s) to Audit #{$ext->audit->audit_number}.")
                ->success()
                ->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getQuickActions(): array
    {
        $actions = [];

        if (OpportunityResource::canCreate()) {
            $actions[] = [
                'label' => 'New Lead / Opportunity',
                'description' => 'Onboard property lead',
                'icon' => 'heroicon-m-sparkles',
                'color' => '#6366f1',
                'bg_light' => '#eef2ff',
                'border_color' => '#c7d2fe',
                'url' => OpportunityResource::getUrl('create'),
            ];
        }

        if (TenancyAgreementResource::canCreate()) {
            $actions[] = [
                'label' => 'New Tenancy / Lease',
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
                'label' => 'New Maintenance Ticket',
                'description' => 'Log repair or issue',
                'icon' => 'heroicon-m-wrench-screwdriver',
                'color' => '#dc2626',
                'bg_light' => '#fef2f2',
                'border_color' => '#fecaca',
                'url' => MaintenanceRequestResource::getUrl('create'),
            ];
        } elseif (MaintenanceIntakeResource::canCreate()) {
            $actions[] = [
                'label' => 'Report Issue (Intake)',
                'description' => 'Submit field issue report',
                'icon' => 'heroicon-m-clipboard-document-list',
                'color' => '#d97706',
                'bg_light' => '#fffbeb',
                'border_color' => '#fde68a',
                'url' => MaintenanceIntakeResource::getUrl('create'),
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

        if (TaskResource::canCreate()) {
            $actions[] = [
                'label' => 'Create Work Order / Task',
                'description' => 'Assign team task',
                'icon' => 'heroicon-m-plus-circle',
                'color' => '#7c3aed',
                'bg_light' => '#f5f3ff',
                'border_color' => '#ddd6fe',
                'url' => TaskResource::getUrl('create'),
            ];
        }

        return $actions;
    }

    public function getTabCounts(): array
    {
        $pipelineCount = Property::whereIn('status', ['Onboarding', 'onboarding', 'Vacant', 'vacant'])->count();

        $maintenanceCount = MaintenanceRequest::whereNotIn('status', [
            MaintenanceStatus::RESOLVED,
            MaintenanceStatus::CLOSED,
            MaintenanceStatus::CANCELLED,
        ])->count() + MaintenanceIntake::where('status', MaintenanceIntakeStatus::PENDING_REVIEW)->count();

        $auditsCount = Audit::whereIn('status', [
            AuditStatus::PENDING_REVIEW,
            AuditStatus::IN_REVIEW,
            AuditStatus::PARTIALLY_APPROVED,
        ])->count();

        $moveInsCount = TenancyAgreement::where('status', 'pending_move_in')
            ->orWhereBetween('start_date', [now()->subDays(7), now()->addDays(30)])
            ->count();

        $deboardingsCount = TenantDeboarding::whereNotIn('status', [
            DeboardingStatus::COMPLETED,
            DeboardingStatus::CANCELLED,
        ])->count();

        $renewalsCount = TenancyAgreement::where('status', 'active')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [now()->subDays(7), now()->addDays(90)])
            ->count();

        $propertyEditsCount = PropertyChangeRequest::query()->pending()->count();

        return [
            'pipeline' => $pipelineCount,
            'maintenance' => $maintenanceCount,
            'audits' => $auditsCount,
            'moveins_moveouts' => $moveInsCount + $deboardingsCount,
            'renewals' => $renewalsCount,
            'property_edits' => $propertyEditsCount,
        ];
    }

    public function getPropertyEditsData()
    {
        return PropertyChangeRequest::query()
            ->pending()
            ->with(['property', 'requester'])
            ->latest('submitted_at')
            ->get();
    }

    public function getRenewalsData(): array
    {
        $activeExpiring = TenancyAgreement::where('status', 'active')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [now()->subDays(7), now()->addDays(90)]);

        $criticalQuery = (clone $activeExpiring)
            ->whereBetween('end_date', [now()->subDays(7), now()->addDays(30)]);
        $criticalCount = (clone $criticalQuery)->count();
        $criticalRentAtRisk = (float) (clone $criticalQuery)->sum('rent_amount');

        $upcomingQuery = (clone $activeExpiring)
            ->whereBetween('end_date', [now()->addDays(31), now()->addDays(60)]);
        $upcomingCount = (clone $upcomingQuery)->count();
        $upcomingRentAtRisk = (float) (clone $upcomingQuery)->sum('rent_amount');

        $pipelineQuery = (clone $activeExpiring)
            ->whereBetween('end_date', [now()->addDays(61), now()->addDays(90)]);
        $pipelineCount = (clone $pipelineQuery)->count();
        $pipelineRentAtRisk = (float) (clone $pipelineQuery)->sum('rent_amount');

        $rentAtRiskTotal = (float) (clone $activeExpiring)->sum('rent_amount');

        $expiringAgreements = (clone $activeExpiring)
            ->with(['property.localityRef.city', 'tenants', 'deboarding'])
            ->orderBy('end_date', 'asc')
            ->limit(15)
            ->get();

        return [
            'total_expiring' => $activeExpiring->count(),
            'critical_count' => $criticalCount,
            'critical_rent_at_risk' => $criticalRentAtRisk,
            'upcoming_count' => $upcomingCount,
            'upcoming_rent_at_risk' => $upcomingRentAtRisk,
            'pipeline_count' => $pipelineCount,
            'pipeline_rent_at_risk' => $pipelineRentAtRisk,
            'rent_at_risk' => $rentAtRiskTotal,
            'agreements' => $expiringAgreements,
        ];
    }

    public function getPipelineData(): array
    {
        $total = Property::count();
        $occupied = Property::whereIn('status', ['Occupied', 'occupied'])->count();
        $vacant = Property::whereIn('status', ['Vacant', 'vacant'])->count();
        $onboarding = Property::whereIn('status', ['Onboarding', 'onboarding'])->count();
        $maintenance = Property::withOpenMaintenance()->count();
        $archived = Property::whereIn('status', ['Archived', 'archived'])->count();

        $activeUnits = $occupied + $vacant + $maintenance;
        $occupancyRate = $activeUnits > 0 ? round(($occupied / $activeUnits) * 100, 1) : 0.0;

        // Onboarding properties needing action
        $onboardingList = Property::whereIn('status', ['Onboarding', 'onboarding'])
            ->with(['localityRef.city', 'owner', 'onboardingProject'])
            ->latest('updated_at')
            ->limit(8)
            ->get();

        // Vacant properties ready for showings / lease
        $vacantList = Property::whereIn('status', ['Vacant', 'vacant'])
            ->with(['localityRef.city', 'financialTerms'])
            ->latest('updated_at')
            ->limit(8)
            ->get();

        // Active Opportunities / Supply Pipeline
        $activeOpportunities = Opportunity::whereNotIn('status', [
            OpportunityStatus::CONVERTED,
            OpportunityStatus::CLOSED_LOST,
        ]);
        $activeOpportunitiesCount = (clone $activeOpportunities)->count();
        $readyForMouCount = (clone $activeOpportunities)->where('status', OpportunityStatus::READY_FOR_MOU)->count();
        $recentOpportunities = (clone $activeOpportunities)
            ->with(['opportunitySource', 'assignedUser', 'latestActivity'])
            ->latest()
            ->limit(6)
            ->get();

        return [
            'total' => $total,
            'occupied' => $occupied,
            'vacant' => $vacant,
            'onboarding' => $onboarding,
            'maintenance' => $maintenance,
            'archived' => $archived,
            'occupancy_rate' => $occupancyRate,
            'onboarding_properties' => $onboardingList,
            'vacant_properties' => $vacantList,
            'active_opportunities_count' => $activeOpportunitiesCount,
            'ready_for_mou_count' => $readyForMouCount,
            'recent_opportunities' => $recentOpportunities,
        ];
    }

    public function getMaintenanceData(): array
    {
        $openQuery = MaintenanceRequest::whereNotIn('status', [
            MaintenanceStatus::RESOLVED,
            MaintenanceStatus::CLOSED,
            MaintenanceStatus::CANCELLED,
        ]);

        $allOpenTickets = (clone $openQuery)->get(['id', 'recommended_days', 'recommended_date', 'created_at', 'status', 'completed_at', 'resolved_at']);

        $overdueCount = 0;
        $dueSoonCount = 0;
        $thisWeekCount = 0;
        $laterOrUnsetCount = 0;

        foreach ($allOpenTickets as $openTicket) {
            $days = $openTicket->getDaysRemaining();
            if ($days === null || $days > 7) {
                $laterOrUnsetCount++;
            } elseif ($days < 0) {
                $overdueCount++;
            } elseif ($days <= 2) {
                $dueSoonCount++;
            } else {
                $thisWeekCount++;
            }
        }

        // SLA breached (> 48 hours without resolution)
        $slaBreachedCount = (clone $openQuery)->where('created_at', '<', now()->subHours(48))->count();

        // Active tickets list
        $tickets = (clone $openQuery)
            ->with(['property', 'vendor', 'assignedInspector', 'dateLogs.changedBy', 'extensionRequests.requestedBy'])
            ->orderByRaw("CASE 
                WHEN severity = 'emergency' THEN 1 
                WHEN severity = 'high' THEN 2 
                WHEN severity = 'medium' THEN 3 
                ELSE 4 
            END")
            ->latest('created_at')
            ->limit(10)
            ->get();

        // Active Tasks / Field work orders
        $now = now()->toDateTimeString();
        $tasks = Task::whereNotIn('status', [TaskStatus::COMPLETED, TaskStatus::CANCELLED])
            ->with(['property', 'assignedTo'])
            ->orderByRaw("CASE 
                WHEN due_date IS NOT NULL AND due_date < '{$now}' THEN 1 
                ELSE 2 
            END")
            ->latest('created_at')
            ->limit(10)
            ->get();

        $pendingIntakesQuery = MaintenanceIntake::where('status', MaintenanceIntakeStatus::PENDING_REVIEW);

        $pendingIntakes = (clone $pendingIntakesQuery)
            ->with(['property', 'submittedBy'])
            ->latest('created_at')
            ->limit(10)
            ->get();

        $pendingExtensionsQuery = MaintenanceExtensionRequest::where('status', MaintenanceExtensionStatus::PENDING);

        $pendingExtensions = (clone $pendingExtensionsQuery)
            ->with(['maintenanceRequest.property', 'requestedBy'])
            ->latest('created_at')
            ->limit(10)
            ->get();

        return [
            'total_open' => $openQuery->count(),
            'pending_intakes_count' => (clone $pendingIntakesQuery)->count(),
            'pending_intakes' => $pendingIntakes,
            'pending_extensions_count' => (clone $pendingExtensionsQuery)->count(),
            'pending_extensions' => $pendingExtensions,
            'overdue_count' => $overdueCount,
            'due_soon_count' => $dueSoonCount,
            'this_week_count' => $thisWeekCount,
            'later_or_unset_count' => $laterOrUnsetCount,
            'sla_breached' => $slaBreachedCount,
            'tickets' => $tickets,
            'tasks' => $tasks,
        ];
    }

    public function getAuditsData(): array
    {
        $pendingReviews = Audit::whereIn('status', [
            AuditStatus::PENDING_REVIEW,
            AuditStatus::IN_REVIEW,
            AuditStatus::PARTIALLY_APPROVED,
        ])
            ->with(['property', 'inspector', 'reviewer', 'dateLogs.changedBy', 'extensionRequests.requestedBy'])
            ->latest('updated_at')
            ->limit(10)
            ->get();

        $openAudits = Audit::whereNotIn('status', [
            AuditStatus::APPROVED,
            AuditStatus::COMPLETED,
        ])->get(['id', 'recommended_days', 'recommended_date', 'scheduled_at', 'created_at', 'status', 'completed_at', 'approved_at']);

        $overdueCount = 0;
        $dueSoonCount = 0;
        $thisWeekCount = 0;
        $laterOrUnsetCount = 0;

        foreach ($openAudits as $openAudit) {
            $days = $openAudit->getDaysRemaining();
            if ($days === null || $days > 7) {
                $laterOrUnsetCount++;
            } elseif ($days < 0) {
                $overdueCount++;
            } elseif ($days <= 2) {
                $dueSoonCount++;
            } else {
                $thisWeekCount++;
            }
        }

        $thisMonthCount = Audit::whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->count();

        $completedThisMonth = Audit::whereIn('status', [AuditStatus::APPROVED, AuditStatus::COMPLETED])
            ->whereMonth('updated_at', now()->month)
            ->whereYear('updated_at', now()->year)
            ->count();

        $pendingAuditExtensionsQuery = AuditExtensionRequest::where('status', AuditExtensionStatus::PENDING);

        $pendingAuditExtensions = (clone $pendingAuditExtensionsQuery)
            ->with(['audit.property', 'requestedBy'])
            ->latest('created_at')
            ->limit(10)
            ->get();

        return [
            'pending_review_count' => $pendingReviews->count(),
            'pending_extensions_count' => (clone $pendingAuditExtensionsQuery)->count(),
            'pending_extensions' => $pendingAuditExtensions,
            'overdue_count' => $overdueCount,
            'due_soon_count' => $dueSoonCount,
            'this_week_count' => $thisWeekCount,
            'later_or_unset_count' => $laterOrUnsetCount,
            'total_this_month' => $thisMonthCount,
            'completed_this_month' => $completedThisMonth,
            'pending_audits' => $pendingReviews,
        ];
    }

    public function getMoveInsMoveOutsData(): array
    {
        // Upcoming Move-Ins (next 30 days)
        $upcomingMoveIns = TenancyAgreement::whereBetween('start_date', [now()->subDays(7), now()->addDays(30)])
            ->with(['property', 'tenants'])
            ->orderBy('start_date', 'asc')
            ->limit(10)
            ->get();

        // Active Deboardings
        $activeDeboardings = TenantDeboarding::whereNotIn('status', [
            DeboardingStatus::COMPLETED,
            DeboardingStatus::CANCELLED,
        ])
            ->with(['property', 'tenancyAgreement', 'tenant'])
            ->latest('updated_at')
            ->limit(10)
            ->get();

        return [
            'upcoming_move_ins' => $upcomingMoveIns,
            'active_deboardings' => $activeDeboardings,
            'move_ins_count' => $upcomingMoveIns->count(),
            'deboardings_count' => $activeDeboardings->count(),
        ];
    }
}
