<x-filament-panels::page>
    @php
        $tabCounts = $this->getTabCounts();
    @endphp

    <div style="display: flex; flex-direction: column; gap: 1.25rem; width: 100%;">
        
        <!-- Quick Launch & Fast Actions Section -->
        <x-filament::section>
            <x-slot name="heading">
                <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        <div style="width: 1.75rem; height: 1.75rem; border-radius: 0.375rem; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center;">
                            <x-filament::icon icon="heroicon-m-bolt" style="width: 1rem; height: 1rem;" />
                        </div>
                        <span style="font-weight: 700; font-size: 0.9375rem; color: #0f172a;">Quick Launch & Fast Actions</span>
                    </div>
                    <span style="font-size: 0.6875rem; font-weight: 600; color: #64748b; background: #f1f5f9; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                        Operations workflow shortcuts
                    </span>
                </div>
            </x-slot>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.625rem; margin-top: 0.25rem;">
                @foreach ($this->getQuickActions() as $action)
                    <a href="{{ $action['url'] }}" 
                       style="text-decoration: none; display: flex; align-items: center; gap: 0.625rem; padding: 0.625rem 0.75rem; border-radius: 0.5rem; background: #ffffff; border: 1px solid {{ $action['border_color'] }}; transition: all 0.15s ease; box-shadow: 0 1px 2px rgba(0,0,0,0.02);"
                       onmouseover="this.style.borderColor='{{ $action['color'] }}'; this.style.backgroundColor='{{ $action['bg_light'] }}'; this.style.transform='translateY(-1px)';"
                       onmouseout="this.style.borderColor='{{ $action['border_color'] }}'; this.style.backgroundColor='#ffffff'; this.style.transform='translateY(0)';">
                        <div style="width: 2rem; height: 2rem; border-radius: 0.375rem; background: {{ $action['bg_light'] }}; color: {{ $action['color'] }}; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                            <x-filament::icon :icon="$action['icon']" style="width: 1.125rem; height: 1.125rem;" />
                        </div>
                        <div style="min-width: 0; flex: 1;">
                            <div style="font-size: 0.75rem; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                {{ $action['label'] }}
                            </div>
                            <div style="font-size: 0.625rem; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                {{ $action['description'] }}
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </x-filament::section>

        <!-- Tab Navigation Bar -->
        <div style="background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 0.3125rem; display: flex; gap: 0.3125rem; overflow-x: auto;">
            
            <!-- Tab 1: Maintenance & Works -->
            @if(\App\Filament\Resources\Operations\MaintenanceRequestResource::canViewAny() || \App\Filament\Resources\Operations\TaskResource::canViewAny())
            <button 
                type="button"
                wire:click="setTab('maintenance')"
                style="display: flex; align-items: center; gap: 0.375rem; padding: 0.5rem 0.75rem; border-radius: 0.5rem; font-size: 0.8125rem; font-weight: 600; cursor: pointer; border: none; white-space: nowrap; transition: all 0.15s ease; {{ $activeTab === 'maintenance' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.06); font-weight: 700;' : 'background: transparent; color: #64748b;' }}">
                <x-filament::icon icon="heroicon-m-wrench-screwdriver" style="width: 1.125rem; height: 1.125rem; color: {{ $activeTab === 'maintenance' ? '#ef4444' : '#94a3b8' }};" />
                <span>Maintenance</span>
                <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.1rem 0.4375rem; border-radius: 9999px; {{ $activeTab === 'maintenance' ? 'background: #fee2e2; color: #dc2626;' : 'background: #e2e8f0; color: #64748b;' }}">
                    {{ $tabCounts['maintenance'] }}
                </span>
            </button>
            @endif

            <!-- Tab 3: Audits & Quality -->
            @if(\App\Filament\Resources\Operations\AuditResource::canViewAny())
            <button 
                type="button"
                wire:click="setTab('audits')"
                style="display: flex; align-items: center; gap: 0.375rem; padding: 0.5rem 0.75rem; border-radius: 0.5rem; font-size: 0.8125rem; font-weight: 600; cursor: pointer; border: none; white-space: nowrap; transition: all 0.15s ease; {{ $activeTab === 'audits' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.06); font-weight: 700;' : 'background: transparent; color: #64748b;' }}">
                <x-filament::icon icon="heroicon-m-clipboard-document-check" style="width: 1.125rem; height: 1.125rem; color: {{ $activeTab === 'audits' ? '#a855f7' : '#94a3b8' }};" />
                <span>Audits</span>
                <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.1rem 0.4375rem; border-radius: 9999px; {{ $activeTab === 'audits' ? 'background: #f3e8ff; color: #7e22ce;' : 'background: #e2e8f0; color: #64748b;' }}">
                    {{ $tabCounts['audits'] }}
                </span>
            </button>
            @endif

            <!-- Tab 4: Move-Ins & Deboardings -->
            @if(\App\Filament\Resources\TenancyAgreements\TenancyAgreementResource::canViewAny() || \App\Filament\Resources\Operations\TenantDeboardingResource::canViewAny())
            <button 
                type="button"
                wire:click="setTab('moveins_moveouts')"
                style="display: flex; align-items: center; gap: 0.375rem; padding: 0.5rem 0.75rem; border-radius: 0.5rem; font-size: 0.8125rem; font-weight: 600; cursor: pointer; border: none; white-space: nowrap; transition: all 0.15s ease; {{ $activeTab === 'moveins_moveouts' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.06); font-weight: 700;' : 'background: transparent; color: #64748b;' }}">
                <x-filament::icon icon="heroicon-m-arrows-right-left" style="width: 1.125rem; height: 1.125rem; color: {{ $activeTab === 'moveins_moveouts' ? '#10b981' : '#94a3b8' }};" />
                <span>Move-Ins / Outs</span>
                <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.1rem 0.4375rem; border-radius: 9999px; {{ $activeTab === 'moveins_moveouts' ? 'background: #ecfdf5; color: #059669;' : 'background: #e2e8f0; color: #64748b;' }}">
                    {{ $tabCounts['moveins_moveouts'] }}
                </span>
            </button>
            @endif

            <!-- Tab 4: Renewals & Expirations -->
            @if(\App\Filament\Resources\TenancyAgreements\TenancyAgreementResource::canViewAny())
            <button 
                type="button"
                wire:click="setTab('renewals')"
                style="display: flex; align-items: center; gap: 0.375rem; padding: 0.5rem 0.75rem; border-radius: 0.5rem; font-size: 0.8125rem; font-weight: 600; cursor: pointer; border: none; white-space: nowrap; transition: all 0.15s ease; {{ $activeTab === 'renewals' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.06); font-weight: 700;' : 'background: transparent; color: #64748b;' }}">
                <x-filament::icon icon="heroicon-m-clock" style="width: 1.125rem; height: 1.125rem; color: {{ $activeTab === 'renewals' ? '#8b5cf6' : '#94a3b8' }};" />
                <span>Renewals</span>
                <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.1rem 0.4375rem; border-radius: 9999px; {{ $activeTab === 'renewals' ? 'background: #ede9fe; color: #7c3aed;' : 'background: #e2e8f0; color: #64748b;' }}">
                    {{ $tabCounts['renewals'] }}
                </span>
            </button>
            @endif

            <!-- Tab 5: Portfolio & Pipeline -->
            @if(\App\Filament\Resources\Properties\PropertyResource::canViewAny() || \App\Filament\Resources\Operations\OpportunityResource::canViewAny())
            <button 
                type="button"
                wire:click="setTab('pipeline')"
                style="display: flex; align-items: center; gap: 0.375rem; padding: 0.5rem 0.75rem; border-radius: 0.5rem; font-size: 0.8125rem; font-weight: 600; cursor: pointer; border: none; white-space: nowrap; transition: all 0.15s ease; {{ $activeTab === 'pipeline' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.06); font-weight: 700;' : 'background: transparent; color: #64748b;' }}">
                <x-filament::icon icon="heroicon-m-building-office-2" style="width: 1.125rem; height: 1.125rem; color: {{ $activeTab === 'pipeline' ? '#0284c7' : '#94a3b8' }};" />
                <span>Pipeline</span>
                <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.1rem 0.4375rem; border-radius: 9999px; {{ $activeTab === 'pipeline' ? 'background: #e0f2fe; color: #0284c7;' : 'background: #e2e8f0; color: #64748b;' }}">
                    {{ $tabCounts['pipeline'] }}
                </span>
            </button>
            @endif

            <!-- Tab 6: Property Edits -->
            @if(\App\Filament\Pages\Properties\PropertyChangeApprovals::canAccess() || \App\Filament\Resources\Properties\PropertyResource::canViewAny())
            <button
                type="button"
                wire:click="setTab('property_edits')"
                style="display: flex; align-items: center; gap: 0.375rem; padding: 0.5rem 0.75rem; border-radius: 0.5rem; font-size: 0.8125rem; font-weight: 600; cursor: pointer; border: none; white-space: nowrap; transition: all 0.15s ease; {{ $activeTab === 'property_edits' ? 'background: #ffffff; color: #0f172a; box-shadow: 0 1px 3px rgba(0,0,0,0.06); font-weight: 700;' : 'background: transparent; color: #64748b;' }}">
                <x-filament::icon icon="heroicon-m-pencil-square" style="width: 1.125rem; height: 1.125rem; color: {{ $activeTab === 'property_edits' ? '#d97706' : '#94a3b8' }};" />
                <span>Property Edits</span>
                <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.1rem 0.4375rem; border-radius: 9999px; {{ $activeTab === 'property_edits' ? 'background: #fef3c7; color: #b45309;' : 'background: #e2e8f0; color: #64748b;' }}">
                    {{ $tabCounts['property_edits'] ?? 0 }}
                </span>
            </button>
            @endif

        </div>

        <!-- ================= TAB 1: PIPELINE ================= -->
        @if ($activeTab === 'pipeline')
            @php
                $pipeline = $this->getPipelineData();
            @endphp

            <!-- KPI Cards Grid -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.875rem;">
                
                <a href="{{ \App\Filament\Resources\Operations\OpportunityResource::getUrl() }}?activeTab=active" style="text-decoration: none; color: inherit; display: block;">
                    <div style="background: #ffffff; border: 1px solid #e0e7ff; border-radius: 0.75rem; padding: 1rem 1.25rem; border-left: 4px solid #6366f1; height: 100%; transition: all 0.2s ease;">
                        <div style="display: flex; align-items: center; justify-content: space-between;">
                            <div style="font-size: 0.6875rem; font-weight: 700; color: #4338ca; text-transform: uppercase;">Active Landlord Leads</div>
                            <x-filament::icon icon="heroicon-m-sparkles" style="width: 1.125rem; height: 1.125rem; color: #6366f1;" />
                        </div>
                        <div style="font-size: 1.625rem; font-weight: 800; color: #0f172a; margin-top: 0.25rem;">{{ $pipeline['active_opportunities_count'] }}</div>
                        <div style="font-size: 0.75rem; color: #6366f1; font-weight: 600; margin-top: 0.25rem;">
                            {{ $pipeline['ready_for_mou_count'] > 0 ? $pipeline['ready_for_mou_count'] . ' Ready for MOU &rarr;' : 'View Pipeline &rarr;' }}
                        </div>
                    </div>
                </a>

                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Occupancy Rate</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #059669; margin-top: 0.25rem;">{{ $pipeline['occupancy_rate'] }}%</div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 0.25rem;">{{ $pipeline['occupied'] }} of {{ $pipeline['occupied'] + $pipeline['vacant'] + $pipeline['maintenance'] }} active units</div>
                </div>

                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Ready to Lease (Vacant)</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #0284c7; margin-top: 0.25rem;">{{ $pipeline['vacant'] }}</div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 0.25rem;">Prepared & showing ready</div>
                </div>

                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #64748b; text-transform: uppercase;">In Onboarding</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #d97706; margin-top: 0.25rem;">{{ $pipeline['onboarding'] }}</div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 0.25rem;">Awaiting audit & setup</div>
                </div>

                <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #64748b; text-transform: uppercase;">Under Turn / Repairs</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #dc2626; margin-top: 0.25rem;">{{ $pipeline['maintenance'] }}</div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 0.25rem;">Vacated / turnover prep</div>
                </div>

            </div>

            <!-- Two Columns: Onboarding Queue & Vacant Showcase -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 1.25rem; margin-top: 0.5rem;">
                
                <!-- Onboarding Queue -->
                <x-filament::section>
                    <x-slot name="heading">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <span style="font-weight: 700; font-size: 0.9375rem;">Onboarding Properties Pending Activation</span>
                            <a href="{{ \App\Filament\Pages\Properties\OnboardingQueue::getUrl() }}" style="font-size: 0.75rem; color: #0284c7; text-decoration: none; font-weight: 600;">View All &rarr;</a>
                        </div>
                    </x-slot>

                    <div style="overflow-x: auto;">
                        <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                    <th style="padding: 0.625rem 0.5rem;">Code</th>
                                    <th style="padding: 0.625rem 0.5rem;">Property / Address</th>
                                    <th style="padding: 0.625rem 0.5rem;">Owner</th>
                                    <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($pipeline['onboarding_properties'] as $prop)
                                    <tr style="border-bottom: 1px solid #f1f5f9;">
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">
                                            @if ($prop->code)
                                                <span style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.75rem; font-weight: 700; background: #f1f5f9; color: #0f172a; padding: 0.15rem 0.45rem; border-radius: 0.375rem; border: 1px solid #e2e8f0;">
                                                    #{{ $prop->code }}
                                                </span>
                                            @else
                                                <span style="display: inline-flex; align-items: center; gap: 0.25rem; font-size: 0.6875rem; font-weight: 600; color: #b45309; background: #fffbeb; padding: 0.15rem 0.45rem; border-radius: 0.375rem; border: 1px dashed #fcd34d;" title="Code pending assignment during onboarding">
                                                    <span style="width: 0.375rem; height: 0.375rem; border-radius: 9999px; background: #f59e0b; display: inline-block;"></span>
                                                    N/A
                                                </span>
                                            @endif
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem;">
                                            <div style="display: flex; align-items: center; gap: 0.375rem; flex-wrap: wrap;">
                                                <span style="font-weight: 600; color: #1e293b;">{{ $prop->building_name ?? $prop->name ?? 'Property' }}</span>
                                                @if ($prop->onboardingProject)
                                                    @php
                                                        $stage = $prop->onboardingProject->status;
                                                        $stageBadge = match ($stage) {
                                                            'Activated' => ['bg' => '#ecfdf5', 'color' => '#059669', 'border' => '#a7f3d0'],
                                                            'Pending Review' => ['bg' => '#fffbeb', 'color' => '#b45309', 'border' => '#fde68a'],
                                                            'Changes Requested' => ['bg' => '#fef2f2', 'color' => '#dc2626', 'border' => '#fecaca'],
                                                            'In Progress' => ['bg' => '#eff6ff', 'color' => '#2563eb', 'border' => '#bfdbfe'],
                                                            default => ['bg' => '#f8fafc', 'color' => '#64748b', 'border' => '#e2e8f0'],
                                                        };
                                                    @endphp
                                                    <span style="font-size: 0.625rem; font-weight: 600; padding: 0.05rem 0.375rem; border-radius: 9999px; background: {{ $stageBadge['bg'] }}; color: {{ $stageBadge['color'] }}; border: 1px solid {{ $stageBadge['border'] }};">
                                                        {{ $stage }}
                                                    </span>
                                                @endif
                                            </div>
                                            <div style="font-size: 0.6875rem; color: #64748b;">{{ $prop->localityRef?->name ?? $prop->city ?? 'N/A' }}</div>
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $prop->owner?->display_name ?? 'Pending' }}</td>
                                        <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                            <a href="{{ \App\Filament\Resources\Properties\PropertyResource::getUrl('onboarding', ['record' => $prop]) }}" style="font-weight: 600; color: #0284c7; text-decoration: none;">Manage</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" style="padding: 1.5rem; text-align: center; color: #64748b;">No properties currently stuck in onboarding.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                <!-- Vacant Properties Ready for Showings -->
                <x-filament::section>
                    <x-slot name="heading">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <span style="font-weight: 700; font-size: 0.9375rem;">Vacant Properties Ready to Lease</span>
                            <span style="font-size: 0.6875rem; font-weight: 700; background: #ecfdf5; color: #059669; padding: 0.125rem 0.5rem; border-radius: 9999px;">Ready</span>
                        </div>
                    </x-slot>

                    <div style="overflow-x: auto;">
                        <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                    <th style="padding: 0.625rem 0.5rem;">Code</th>
                                    <th style="padding: 0.625rem 0.5rem;">Property / City</th>
                                    <th style="padding: 0.625rem 0.5rem;">Target Rent</th>
                                    <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($pipeline['vacant_properties'] as $prop)
                                    <tr style="border-bottom: 1px solid #f1f5f9;">
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">
                                            @if ($prop->code)
                                                <span style="font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 0.75rem; font-weight: 700; background: #f1f5f9; color: #0f172a; padding: 0.15rem 0.45rem; border-radius: 0.375rem; border: 1px solid #e2e8f0;">
                                                    #{{ $prop->code }}
                                                </span>
                                            @else
                                                <span style="display: inline-flex; align-items: center; font-size: 0.6875rem; font-weight: 600; color: #64748b; background: #f8fafc; padding: 0.15rem 0.45rem; border-radius: 0.375rem; border: 1px dashed #cbd5e1;">
                                                    Unassigned
                                                </span>
                                            @endif
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem;">
                                            <div style="font-weight: 600; color: #1e293b;">{{ $prop->building_name ?? $prop->name ?? 'Property' }}</div>
                                            <div style="font-size: 0.6875rem; color: #64748b;">{{ $prop->localityRef?->name ?? $prop->city ?? 'N/A' }}</div>
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">
                                            ₹{{ number_format($prop->financialTerms->first()?->target_rent ?? 0) }}
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                            <a href="{{ \App\Filament\Resources\Properties\PropertyResource::getUrl('edit', ['record' => $prop]) }}" style="font-weight: 600; color: #0284c7; text-decoration: none;">View</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" style="padding: 1.5rem; text-align: center; color: #64748b;">No vacant properties currently waiting.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

            </div>

            <!-- Active Landlord Pipeline Section -->
            <x-filament::section style="margin-top: 1.25rem;">
                <x-slot name="heading">
                    <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <x-filament::icon icon="heroicon-m-sparkles" style="width: 1.25rem; height: 1.25rem; color: #6366f1;" />
                            <span style="font-weight: 700; font-size: 0.9375rem;">Active Landlord Leads & Supply Pipeline</span>
                            <span style="font-size: 0.6875rem; font-weight: 700; background: #e0e7ff; color: #4338ca; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                {{ $pipeline['active_opportunities_count'] }} Active
                            </span>
                        </div>
                        <a href="{{ \App\Filament\Resources\Operations\OpportunityResource::getUrl() }}?activeTab=active" style="font-size: 0.75rem; color: #0284c7; text-decoration: none; font-weight: 600;">View All Opportunities &rarr;</a>
                    </div>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                <th style="padding: 0.625rem 0.5rem;">Opportunity #</th>
                                <th style="padding: 0.625rem 0.5rem;">Lead Title / Owner</th>
                                <th style="padding: 0.625rem 0.5rem;">Relationship Manager</th>
                                <th style="padding: 0.625rem 0.5rem;">Expected Rent</th>
                                <th style="padding: 0.625rem 0.5rem;">Status</th>
                                <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($pipeline['recent_opportunities'] as $opp)
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $opp->number }}</td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <div style="font-weight: 600; color: #1e293b;">{{ $opp->title }}</div>
                                        <div style="font-size: 0.6875rem; color: #64748b;">👤 {{ $opp->owner_name ?? 'N/A' }}</div>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <div style="font-weight: 600; color: #1e293b; display: flex; align-items: center; gap: 0.375rem;">
                                            @if ($opp->assignedUser)
                                                <span>{{ $opp->assignedUser->name }}</span>
                                            @else
                                                <span style="color: #94a3b8; font-style: italic; font-weight: 400;">Unassigned</span>
                                            @endif
                                        </div>
                                        @php
                                            $latestAct = $opp->latestActivity;
                                        @endphp
                                        @if ($latestAct)
                                            <div style="font-size: 0.6875rem; color: #64748b; margin-top: 0.1875rem; display: flex; align-items: center; gap: 0.25rem;" @if($latestAct->notes) title="{{ $latestAct->notes }}" @endif>
                                                <span style="font-weight: 600; color: #4338ca;">{{ $latestAct->activity_type?->getLabel() ?? ucfirst($latestAct->activity_type?->value ?? 'Activity') }}</span>
                                                <span style="color: #94a3b8;">&bull;</span>
                                                <span style="color: #64748b;">{{ ($latestAct->performed_at ?? $latestAct->created_at)?->diffForHumans() }}</span>
                                            </div>
                                        @else
                                            <div style="font-size: 0.6875rem; color: #94a3b8; margin-top: 0.1875rem;">
                                                Created {{ $opp->created_at?->diffForHumans() }}
                                            </div>
                                        @endif
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">
                                        {{ $opp->expected_rent > 0 ? '₹' . number_format($opp->expected_rent) : '—' }}
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <span style="display: inline-flex; align-items: center; padding: 0.125rem 0.5rem; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; background: #e0f2fe; color: #0369a1;">
                                            {{ $opp->status->getLabel() }}
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                        <a href="{{ \App\Filament\Resources\Operations\OpportunityResource::getUrl('view', ['record' => $opp]) }}" style="font-weight: 600; color: #0284c7; text-decoration: none;">View</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="padding: 1.5rem; text-align: center; color: #64748b;">No active opportunities currently in pipeline.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

        <!-- ================= TAB 2: MAINTENANCE & WORKS ================= -->
        @elseif ($activeTab === 'maintenance')
            @php
                $maint = $this->getMaintenanceData();
            @endphp

            @if(($maint['pending_intakes_count'] ?? 0) > 0 && \App\Filament\Resources\Operations\MaintenanceIntakeResource::canViewAny())
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: 0.75rem 1rem; border-radius: 0.75rem; background: #fffbeb; border: 1px solid #fde68a;">
                    <div style="display: flex; align-items: center; gap: 0.625rem; font-size: 0.8125rem; color: #92400e;">
                        <x-filament::icon icon="heroicon-m-clipboard-document-list" style="width: 1.25rem; height: 1.25rem; color: #d97706;" />
                        <span><strong>{{ $maint['pending_intakes_count'] }}</strong> field issue report(s) pending manager triage and conversion.</span>
                    </div>
                    <a href="{{ \App\Filament\Resources\Operations\MaintenanceIntakeResource::getUrl('index') }}" style="font-size: 0.75rem; font-weight: 700; color: #b45309; text-decoration: none; white-space: nowrap;">Review Intake Queue &rarr;</a>
                </div>
            @endif

            <!-- Pending Resolution Extension Requests -->
            <x-filament::section>
                <x-slot name="heading">
                    <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <span style="font-weight: 700; font-size: 0.9375rem;">Pending Resolution Extension Requests</span>
                            @if(($maint['pending_extensions_count'] ?? 0) > 0)
                                <span style="font-size: 0.6875rem; font-weight: 700; background: #dbeafe; color: #1d4ed8; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                    {{ $maint['pending_extensions_count'] }} Pending
                                </span>
                            @endif
                        </div>
                    </div>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                <th style="padding: 0.625rem 0.5rem;">Ticket #</th>
                                <th style="padding: 0.625rem 0.5rem;">Property</th>
                                <th style="padding: 0.625rem 0.5rem;">Requested By</th>
                                <th style="padding: 0.625rem 0.5rem;">Extension</th>
                                <th style="padding: 0.625rem 0.5rem;">Reason</th>
                                <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($maint['pending_extensions'] as $ext)
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $ext->maintenanceRequest?->ticket_number ?? '—' }}</td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $ext->maintenanceRequest?->property?->building_name ?? 'N/A' }}</td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $ext->requestedBy?->name ?? '—' }}</td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <span style="font-size: 0.6875rem; font-weight: 700; background: #fef3c7; color: #b45309; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                            +{{ $ext->requested_extra_days }}d (to {{ $ext->proposed_total_days }}d)
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ \Illuminate\Support\Str::limit($ext->reason, 45) }}</td>
                                    <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                        <div style="display: inline-flex; align-items: center; gap: 0.5rem;">
                                            @if($ext->maintenanceRequest && auth()->user()?->can('reviewExtension', $ext->maintenanceRequest))
                                                <button type="button" wire:click="approveMaintenanceExtension('{{ $ext->id }}')" style="font-size: 0.75rem; font-weight: 700; color: #16a34a; background: #dcfce7; border: none; padding: 0.25rem 0.5rem; border-radius: 0.375rem; cursor: pointer;">
                                                    Approve
                                                </button>
                                            @endif
                                            @if($ext->maintenanceRequest)
                                                <a href="{{ \App\Filament\Resources\Operations\MaintenanceRequestResource::getUrl('edit', ['record' => $ext->maintenanceRequest]) }}" style="font-size: 0.75rem; font-weight: 600; color: #0284c7; text-decoration: none;">Review</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="padding: 1.25rem; text-align: center; color: #64748b;">No pending resolution extension requests.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <!-- Days Grouping Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.875rem;">
                <div style="background: #fff1f2; border: 1px solid #fecdd3; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #be123c; text-transform: uppercase;">Overdue</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #9f1239; margin-top: 0.25rem;">{{ $maint['overdue_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #e11d48; margin-top: 0.25rem;">Past recommended days</div>
                </div>

                <div style="background: #fff7ed; border: 1px solid #fed7aa; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #c2410c; text-transform: uppercase;">Due Soon (0–2 Days)</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #9a3412; margin-top: 0.25rem;">{{ $maint['due_soon_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #ea580c; margin-top: 0.25rem;">Due today or within 2 days</div>
                </div>

                <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #1d4ed8; text-transform: uppercase;">This Week (3–7 Days)</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #1e40af; margin-top: 0.25rem;">{{ $maint['this_week_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #2563eb; margin-top: 0.25rem;">3 to 7 days remaining</div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #475569; text-transform: uppercase;">7+ Days / Unscheduled</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #0f172a; margin-top: 0.25rem;">{{ $maint['later_or_unset_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 0.25rem;">More than 7 days or no target</div>
                </div>
            </div>

            <!-- Active Tickets Table -->
            <x-filament::section>
                <x-slot name="heading">
                    <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                        <span style="font-weight: 700; font-size: 0.9375rem;">Active Maintenance Requests & Work Orders</span>
                        <a href="{{ \App\Filament\Resources\Operations\MaintenanceRequestResource::getUrl('index') }}" style="font-size: 0.75rem; color: #0284c7; text-decoration: none; font-weight: 600;">View All Tickets &rarr;</a>
                    </div>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                <th style="padding: 0.625rem 0.5rem;">Ticket #</th>
                                <th style="padding: 0.625rem 0.5rem;">Issue Title</th>
                                <th style="padding: 0.625rem 0.5rem;">Property</th>
                                <th style="padding: 0.625rem 0.5rem;">Severity</th>
                                <th style="padding: 0.625rem 0.5rem;">Days Left / Overdue</th>
                                <th style="padding: 0.625rem 0.5rem;">Assigned To</th>
                                <th style="padding: 0.625rem 0.5rem;">Status</th>
                                <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($maint['tickets'] as $ticket)
                                @php
                                    $daysRemaining = $ticket->getDaysRemaining();
                                    $daysBadgeStyle = $daysRemaining === null
                                        ? 'background: #f1f5f9; color: #64748b;'
                                        : ($daysRemaining < 0
                                            ? 'background: #fee2e2; color: #dc2626;'
                                            : ($daysRemaining <= 1
                                                ? 'background: #ffedd5; color: #ea580c;'
                                                : 'background: #dcfce7; color: #16a34a;'));
                                    $severityVal = $ticket->severity?->value ?? (string) $ticket->severity;
                                @endphp
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $ticket->ticket_number }}</td>
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 600; color: #1e293b;">{{ $ticket->title }}</td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $ticket->property?->building_name ?? 'N/A' }}</td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.125rem 0.5rem; border-radius: 9999px; {{ $severityVal === 'emergency' ? 'background: #fee2e2; color: #dc2626;' : ($severityVal === 'high' ? 'background: #ffedd5; color: #ea580c;' : 'background: #f1f5f9; color: #475569;') }}">
                                            {{ strtoupper($severityVal ?: 'MEDIUM') }}
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        @php
                                            $dueDate = $ticket->getDueDate();
                                            $targetDateLabel = $dueDate ? $dueDate->format('d M Y') : 'Not Set';
                                            $sortedDateLogs = $ticket->dateLogs->sortBy('created_at');
                                            $sortedExtensions = $ticket->extensionRequests->sortBy('created_at');
                                        @endphp
                                        <div
                                            x-data="{ open: false, top: 0, left: 0 }"
                                            @mouseenter="const r = $el.getBoundingClientRect(); top = r.bottom + 8; left = r.left; open = true;"
                                            @mouseleave="open = false"
                                            style="display: inline-block; position: relative;"
                                        >
                                            <span style="cursor: default; font-size: 0.6875rem; font-weight: 700; padding: 0.125rem 0.5rem; border-radius: 9999px; {{ $daysBadgeStyle }}">
                                                {{ $ticket->getDaysRemainingLabel() }}
                                            </span>
                                            <div
                                                x-show="open"
                                                x-cloak
                                                x-transition.opacity.duration.150ms
                                                :style="`position: fixed; top: ${top}px; left: ${left}px; z-index: 9999; pointer-events: none;`"
                                            >
                                                <div style="background: #ffffff; color: #1e293b; border: 1px solid #e2e8f0; padding: 0.625rem 0.75rem; border-radius: 0.625rem; box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(15, 23, 42, 0.08); font-size: 0.75rem; line-height: 1.45; min-width: 260px; max-width: 340px; white-space: normal;">
                                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                                        <span style="font-size: 0.6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b;">Target Date</span>
                                                        <span style="font-weight: 700; color: #0f172a;">{{ $targetDateLabel }}</span>
                                                    </div>

                                                    @foreach ($sortedDateLogs as $log)
                                                        @php
                                                            $prev = $log->previous_date ? $log->previous_date->format('d M Y') : 'Not Set';
                                                            $next = $log->new_date->format('d M Y');
                                                        @endphp
                                                        <div style="margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid #f1f5f9;">
                                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                                                <span style="font-weight: 600; color: #0f172a;">{{ $prev }} &rarr; {{ $next }}</span>
                                                                <span style="font-size: 0.625rem; font-weight: 700; padding: 0.0625rem 0.375rem; border-radius: 9999px; background: #e0f2fe; color: #0369a1;">Date Changed</span>
                                                            </div>
                                                            <div style="margin-top: 0.1875rem; color: #475569; font-size: 0.6875rem;">{{ $log->remark }}</div>
                                                        </div>
                                                    @endforeach

                                                    @foreach ($sortedExtensions as $ext)
                                                        @php
                                                            $statusLabel = $ext->status?->getLabel() ?? 'Pending';
                                                            $daysAdded = $ext->status === \App\Domain\Maintenance\Enums\MaintenanceExtensionStatus::APPROVED
                                                                && $ext->proposed_total_days !== null
                                                                && $ext->current_recommended_days !== null
                                                                ? max(1, (int) ($ext->proposed_total_days - $ext->current_recommended_days))
                                                                : (int) $ext->requested_extra_days;
                                                            $extPillStyle = match ($ext->status) {
                                                                \App\Domain\Maintenance\Enums\MaintenanceExtensionStatus::APPROVED => 'background: #dcfce7; color: #166534;',
                                                                \App\Domain\Maintenance\Enums\MaintenanceExtensionStatus::REJECTED => 'background: #fee2e2; color: #991b1b;',
                                                                default => 'background: #fef3c7; color: #92400e;',
                                                            };
                                                        @endphp
                                                        <div style="margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid #f1f5f9;">
                                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                                                <span style="font-weight: 600; color: #0f172a;">Extension: +{{ $daysAdded }}d</span>
                                                                <span style="font-size: 0.625rem; font-weight: 700; padding: 0.0625rem 0.375rem; border-radius: 9999px; {{ $extPillStyle }}">{{ $statusLabel }}</span>
                                                            </div>
                                                            <div style="margin-top: 0.1875rem; color: #475569; font-size: 0.6875rem;">{{ $ext->reason }}</div>
                                                        </div>
                                                    @endforeach

                                                    @if ($sortedDateLogs->isEmpty() && $sortedExtensions->isEmpty())
                                                        <div style="margin-top: 0.375rem; padding-top: 0.375rem; border-top: 1px solid #f1f5f9; color: #94a3b8; font-size: 0.6875rem;">
                                                            No date changes or extensions.
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $ticket->assignedInspector?->name ?? 'Unassigned' }}</td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <span style="font-size: 0.6875rem; font-weight: 600; color: #0284c7; background: #e0f2fe; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                            {{ $ticket->status->getLabel() }}
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                        <a href="{{ \App\Filament\Resources\Operations\MaintenanceRequestResource::getUrl('edit', ['record' => $ticket]) }}" style="font-weight: 600; color: #0284c7; text-decoration: none;">Manage</a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" style="padding: 1.5rem; text-align: center; color: #64748b;">No active maintenance tickets found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            @if(\App\Filament\Resources\Operations\MaintenanceIntakeResource::canViewAny())
                <!-- Pending Issue Reports (Intake Queue) -->
                <x-filament::section>
                    <x-slot name="heading">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%; gap: 0.75rem;">
                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                <span style="font-weight: 700; font-size: 0.9375rem;">Pending Issue Reports (Intake Queue)</span>
                                @if(($maint['pending_intakes_count'] ?? 0) > 0)
                                    <span style="font-size: 0.6875rem; font-weight: 700; background: #fef3c7; color: #b45309; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                        {{ $maint['pending_intakes_count'] }} Pending
                                    </span>
                                @endif
                            </div>
                            <div style="display: flex; align-items: center; gap: 0.75rem;">
                                @if(\App\Filament\Resources\Operations\MaintenanceIntakeResource::canCreate())
                                    <a href="{{ \App\Filament\Resources\Operations\MaintenanceIntakeResource::getUrl('create') }}" style="font-size: 0.75rem; color: #d97706; text-decoration: none; font-weight: 600;">+ Report Issue</a>
                                @endif
                                <a href="{{ \App\Filament\Resources\Operations\MaintenanceIntakeResource::getUrl('index') }}" style="font-size: 0.75rem; color: #0284c7; text-decoration: none; font-weight: 600;">View All Reports &rarr;</a>
                            </div>
                        </div>
                    </x-slot>

                    <div style="overflow-x: auto;">
                        <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                    <th style="padding: 0.625rem 0.5rem;">Intake #</th>
                                    <th style="padding: 0.625rem 0.5rem;">Issue Summary</th>
                                    <th style="padding: 0.625rem 0.5rem;">Property</th>
                                    <th style="padding: 0.625rem 0.5rem;">Severity</th>
                                    <th style="padding: 0.625rem 0.5rem;">Submitted By</th>
                                    <th style="padding: 0.625rem 0.5rem;">Submitted</th>
                                    <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($maint['pending_intakes'] as $intake)
                                    @php
                                        $intakeSeverity = $intake->reported_severity?->value ?? (string) $intake->reported_severity;
                                    @endphp
                                    <tr style="border-bottom: 1px solid #f1f5f9;">
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $intake->intake_number }}</td>
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 600; color: #1e293b;">{{ $intake->title }}</td>
                                        <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $intake->property?->building_name ?? 'N/A' }}</td>
                                        <td style="padding: 0.625rem 0.5rem;">
                                            <span style="font-size: 0.6875rem; font-weight: 700; padding: 0.125rem 0.5rem; border-radius: 9999px; {{ $intakeSeverity === 'emergency' ? 'background: #fee2e2; color: #dc2626;' : ($intakeSeverity === 'high' ? 'background: #ffedd5; color: #ea580c;' : 'background: #f1f5f9; color: #475569;') }}">
                                                {{ strtoupper($intakeSeverity ?: 'MEDIUM') }}
                                            </span>
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $intake->submittedBy?->name ?? '—' }}</td>
                                        <td style="padding: 0.625rem 0.5rem; color: #64748b;">{{ $intake->created_at?->diffForHumans() }}</td>
                                        <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                            <a href="{{ \App\Filament\Resources\Operations\MaintenanceIntakeResource::getUrl('edit', ['record' => $intake]) }}" style="font-weight: 600; color: #d97706; text-decoration: none;">
                                                {{ auth()->user()?->can('convert', $intake) ? 'Review / Convert' : 'View' }}
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" style="padding: 1.5rem; text-align: center; color: #64748b;">No pending issue reports awaiting triage.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @endif

        <!-- ================= TAB 3: AUDITS & QUALITY ================= -->
        @elseif ($activeTab === 'audits')
            @php
                $audits = $this->getAuditsData();
            @endphp

            <!-- Pending Audit Extension Requests -->
            <x-filament::section>
                <x-slot name="heading">
                    <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                        <div style="display: flex; align-items: center; gap: 0.5rem;">
                            <span style="font-weight: 700; font-size: 0.9375rem;">Pending Audit Extension Requests</span>
                            @if(($audits['pending_extensions_count'] ?? 0) > 0)
                                <span style="font-size: 0.6875rem; font-weight: 700; background: #dbeafe; color: #1d4ed8; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                    {{ $audits['pending_extensions_count'] }} Pending
                                </span>
                            @endif
                        </div>
                    </div>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                <th style="padding: 0.625rem 0.5rem;">Audit #</th>
                                <th style="padding: 0.625rem 0.5rem;">Property</th>
                                <th style="padding: 0.625rem 0.5rem;">Requested By</th>
                                <th style="padding: 0.625rem 0.5rem;">Extension</th>
                                <th style="padding: 0.625rem 0.5rem;">Reason</th>
                                <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($audits['pending_extensions'] as $ext)
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $ext->audit?->audit_number ?? '—' }}</td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $ext->audit?->property?->building_name ?? 'N/A' }}</td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $ext->requestedBy?->name ?? '—' }}</td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <span style="font-size: 0.6875rem; font-weight: 700; background: #fef3c7; color: #b45309; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                            +{{ $ext->requested_extra_days }}d (to {{ $ext->proposed_total_days }}d)
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ \Illuminate\Support\Str::limit($ext->reason, 45) }}</td>
                                    <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                        <div style="display: inline-flex; align-items: center; gap: 0.5rem;">
                                            @if($ext->audit && auth()->user()?->can('reviewExtension', $ext->audit))
                                                <button type="button" wire:click="approveAuditExtension('{{ $ext->id }}')" style="font-size: 0.75rem; font-weight: 700; color: #16a34a; background: #dcfce7; border: none; padding: 0.25rem 0.5rem; border-radius: 0.375rem; cursor: pointer;">
                                                    Approve
                                                </button>
                                            @endif
                                            @if($ext->audit)
                                                <a href="{{ \App\Filament\Resources\Operations\AuditResource::getUrl('edit', ['record' => $ext->audit]) }}" style="font-size: 0.75rem; font-weight: 600; color: #0284c7; text-decoration: none;">Review</a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="padding: 1.25rem; text-align: center; color: #64748b;">No pending audit extension requests.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <!-- Days Grouping Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 0.875rem;">
                <div style="background: #fff1f2; border: 1px solid #fecdd3; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #be123c; text-transform: uppercase;">Overdue</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #9f1239; margin-top: 0.25rem;">{{ $audits['overdue_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #e11d48; margin-top: 0.25rem;">Past recommended days</div>
                </div>

                <div style="background: #fff7ed; border: 1px solid #fed7aa; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #c2410c; text-transform: uppercase;">Due Soon (0–2 Days)</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #9a3412; margin-top: 0.25rem;">{{ $audits['due_soon_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #ea580c; margin-top: 0.25rem;">Due today or within 2 days</div>
                </div>

                <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #1d4ed8; text-transform: uppercase;">This Week (3–7 Days)</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #1e40af; margin-top: 0.25rem;">{{ $audits['this_week_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #2563eb; margin-top: 0.25rem;">3 to 7 days remaining</div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 0.75rem; padding: 1rem 1.25rem;">
                    <div style="font-size: 0.6875rem; font-weight: 700; color: #475569; text-transform: uppercase;">7+ Days / Unscheduled</div>
                    <div style="font-size: 1.625rem; font-weight: 800; color: #0f172a; margin-top: 0.25rem;">{{ $audits['later_or_unset_count'] }}</div>
                    <div style="font-size: 0.75rem; color: #64748b; margin-top: 0.25rem;">More than 7 days or no target</div>
                </div>
            </div>

            <!-- Review Queue Table -->
            <x-filament::section>
                <x-slot name="heading">
                    <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                        <span style="font-weight: 700; font-size: 0.9375rem;">Audits Requiring Manager Review</span>
                        <a href="{{ \App\Filament\Pages\Operations\InspectionQueue::getUrl() }}" style="font-size: 0.75rem; color: #0284c7; text-decoration: none; font-weight: 600;">Inspection Queue &rarr;</a>
                    </div>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                <th style="padding: 0.625rem 0.5rem;">Audit #</th>
                                <th style="padding: 0.625rem 0.5rem;">Property</th>
                                <th style="padding: 0.625rem 0.5rem;">Audit Type</th>
                                <th style="padding: 0.625rem 0.5rem;">Days Left / Overdue</th>
                                <th style="padding: 0.625rem 0.5rem;">Inspector</th>
                                <th style="padding: 0.625rem 0.5rem;">Status</th>
                                <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($audits['pending_audits'] as $audit)
                                @php
                                    $auditDaysRemaining = $audit->getDaysRemaining();
                                    $auditDaysBadgeStyle = $auditDaysRemaining === null
                                        ? 'background: #f1f5f9; color: #64748b;'
                                        : ($auditDaysRemaining < 0
                                            ? 'background: #fee2e2; color: #dc2626;'
                                            : ($auditDaysRemaining <= 1
                                                ? 'background: #ffedd5; color: #ea580c;'
                                                : 'background: #dcfce7; color: #16a34a;'));
                                @endphp
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $audit->audit_number }}</td>
                                    <td style="padding: 0.625rem 0.5rem; font-weight: 600; color: #1e293b;">{{ $audit->property?->building_name ?? 'N/A' }}</td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <span style="font-size: 0.6875rem; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                            {{ $audit->audit_type }}
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        @php
                                            $auditDueDate = $audit->getDueDate();
                                            $auditTargetDateLabel = $auditDueDate ? $auditDueDate->format('d M Y') : 'Not Set';
                                            $auditSortedDateLogs = $audit->dateLogs->sortBy('created_at');
                                            $auditSortedExtensions = $audit->extensionRequests->sortBy('created_at');
                                        @endphp
                                        <div
                                            x-data="{ open: false, top: 0, left: 0 }"
                                            @mouseenter="const r = $el.getBoundingClientRect(); top = r.bottom + 8; left = r.left; open = true;"
                                            @mouseleave="open = false"
                                            style="display: inline-block; position: relative;"
                                        >
                                            <span style="cursor: default; font-size: 0.6875rem; font-weight: 700; padding: 0.125rem 0.5rem; border-radius: 9999px; {{ $auditDaysBadgeStyle }}">
                                                {{ $audit->getDaysRemainingLabel() }}
                                            </span>
                                            <div
                                                x-show="open"
                                                x-cloak
                                                x-transition.opacity.duration.150ms
                                                :style="`position: fixed; top: ${top}px; left: ${left}px; z-index: 9999; pointer-events: none;`"
                                            >
                                                <div style="background: #ffffff; color: #1e293b; border: 1px solid #e2e8f0; padding: 0.625rem 0.75rem; border-radius: 0.625rem; box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.12), 0 8px 10px -6px rgba(15, 23, 42, 0.08); font-size: 0.75rem; line-height: 1.45; min-width: 260px; max-width: 340px; white-space: normal;">
                                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                                        <span style="font-size: 0.6875rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: #64748b;">Target Date</span>
                                                        <span style="font-weight: 700; color: #0f172a;">{{ $auditTargetDateLabel }}</span>
                                                    </div>

                                                    @foreach ($auditSortedDateLogs as $log)
                                                        @php
                                                            $prev = $log->previous_date ? $log->previous_date->format('d M Y') : 'Not Set';
                                                            $next = $log->new_date->format('d M Y');
                                                        @endphp
                                                        <div style="margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid #f1f5f9;">
                                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                                                <span style="font-weight: 600; color: #0f172a;">{{ $prev }} &rarr; {{ $next }}</span>
                                                                <span style="font-size: 0.625rem; font-weight: 700; padding: 0.0625rem 0.375rem; border-radius: 9999px; background: #e0f2fe; color: #0369a1;">Date Changed</span>
                                                            </div>
                                                            <div style="margin-top: 0.1875rem; color: #475569; font-size: 0.6875rem;">{{ $log->remark }}</div>
                                                        </div>
                                                    @endforeach

                                                    @foreach ($auditSortedExtensions as $ext)
                                                        @php
                                                            $statusLabel = $ext->status?->getLabel() ?? 'Pending';
                                                            $daysAdded = $ext->status === \App\Domain\Audit\Enums\AuditExtensionStatus::APPROVED
                                                                && $ext->proposed_total_days !== null
                                                                && $ext->current_recommended_days !== null
                                                                ? max(1, (int) ($ext->proposed_total_days - $ext->current_recommended_days))
                                                                : (int) $ext->requested_extra_days;
                                                            $extPillStyle = match ($ext->status) {
                                                                \App\Domain\Audit\Enums\AuditExtensionStatus::APPROVED => 'background: #dcfce7; color: #166534;',
                                                                \App\Domain\Audit\Enums\AuditExtensionStatus::REJECTED => 'background: #fee2e2; color: #991b1b;',
                                                                default => 'background: #fef3c7; color: #92400e;',
                                                            };
                                                        @endphp
                                                        <div style="margin-top: 0.5rem; padding-top: 0.5rem; border-top: 1px solid #f1f5f9;">
                                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;">
                                                                <span style="font-weight: 600; color: #0f172a;">Extension: +{{ $daysAdded }}d</span>
                                                                <span style="font-size: 0.625rem; font-weight: 700; padding: 0.0625rem 0.375rem; border-radius: 9999px; {{ $extPillStyle }}">{{ $statusLabel }}</span>
                                                            </div>
                                                            <div style="margin-top: 0.1875rem; color: #475569; font-size: 0.6875rem;">{{ $ext->reason }}</div>
                                                        </div>
                                                    @endforeach

                                                    @if ($auditSortedDateLogs->isEmpty() && $auditSortedExtensions->isEmpty())
                                                        <div style="margin-top: 0.375rem; padding-top: 0.375rem; border-top: 1px solid #f1f5f9; color: #94a3b8; font-size: 0.6875rem;">
                                                            No date changes or extensions.
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; color: #475569;">{{ $audit->inspector?->name ?? 'Unassigned' }}</td>
                                    <td style="padding: 0.625rem 0.5rem;">
                                        <span style="font-size: 0.6875rem; font-weight: 600; color: #7e22ce; background: #f3e8ff; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                            {{ $audit->status->value }}
                                        </span>
                                    </td>
                                    <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                        @if(auth()->user()?->can('review', $audit))
                                            <a href="{{ \App\Filament\Resources\Operations\AuditResource::getUrl('review', ['record' => $audit]) }}" style="font-weight: 700; color: #7e22ce; text-decoration: none;">Review & Approve</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="padding: 1.5rem; text-align: center; color: #64748b;">No audits currently awaiting review.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

        <!-- ================= TAB 4: MOVE-INS & DEBOARDINGS ================= -->
        @elseif ($activeTab === 'moveins_moveouts')
            @php
                $lifecycle = $this->getMoveInsMoveOutsData();
            @endphp

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 1.25rem;">
                
                <!-- Upcoming Move-Ins -->
                <x-filament::section>
                    <x-slot name="heading">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <span style="font-weight: 700; font-size: 0.9375rem;">Upcoming Tenant Move-Ins</span>
                            <span style="font-size: 0.6875rem; font-weight: 700; background: #ecfdf5; color: #059669; padding: 0.125rem 0.5rem; border-radius: 9999px;">Next 30 Days</span>
                        </div>
                    </x-slot>

                    <div style="overflow-x: auto;">
                        <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                    <th style="padding: 0.625rem 0.5rem;">Agreement</th>
                                    <th style="padding: 0.625rem 0.5rem;">Property</th>
                                    <th style="padding: 0.625rem 0.5rem;">Start Date</th>
                                    <th style="padding: 0.625rem 0.5rem;">Deposit</th>
                                    <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($lifecycle['upcoming_move_ins'] as $ag)
                                    <tr style="border-bottom: 1px solid #f1f5f9;">
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $ag->code }}</td>
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 600; color: #1e293b;">{{ $ag->property?->building_name ?? 'Property' }}</td>
                                        <td style="padding: 0.625rem 0.5rem; color: #059669; font-weight: 600;">
                                            {{ $ag->start_date ? \Carbon\Carbon::parse($ag->start_date)->format('d M Y') : 'Pending' }}
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; color: #475569;">₹{{ number_format($ag->security_deposit ?? 0) }}</td>
                                        <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                            <a href="{{ \App\Filament\Resources\TenancyAgreements\TenancyAgreementResource::getUrl('edit', ['record' => $ag]) }}" style="font-weight: 600; color: #0284c7; text-decoration: none;">View</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" style="padding: 1.5rem; text-align: center; color: #64748b;">No upcoming move-ins in the next 30 days.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                <!-- Active Deboardings -->
                <x-filament::section>
                    <x-slot name="heading">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <span style="font-weight: 700; font-size: 0.9375rem;">Active Deboardings / Move-Outs</span>
                            <a href="{{ \App\Filament\Resources\Operations\TenantDeboardingResource::getUrl('index') }}" style="font-size: 0.75rem; color: #e11d48; text-decoration: none; font-weight: 600;">View All &rarr;</a>
                        </div>
                    </x-slot>

                    <div style="overflow-x: auto;">
                        <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                    <th style="padding: 0.625rem 0.5rem;">Deboarding #</th>
                                    <th style="padding: 0.625rem 0.5rem;">Property</th>
                                    <th style="padding: 0.625rem 0.5rem;">Vacating Date</th>
                                    <th style="padding: 0.625rem 0.5rem;">Status</th>
                                    <th style="padding: 0.625rem 0.5rem; text-align: right;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($lifecycle['active_deboardings'] as $deb)
                                    <tr style="border-bottom: 1px solid #f1f5f9;">
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">{{ $deb->code }}</td>
                                        <td style="padding: 0.625rem 0.5rem; font-weight: 600; color: #1e293b;">{{ $deb->property?->building_name ?? 'Property' }}</td>
                                        <td style="padding: 0.625rem 0.5rem; color: #e11d48; font-weight: 600;">
                                            {{ $deb->target_vacating_date ? \Carbon\Carbon::parse($deb->target_vacating_date)->format('d M Y') : 'N/A' }}
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem;">
                                            <span style="font-size: 0.6875rem; font-weight: 700; background: #ffe4e6; color: #be123c; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                                {{ $deb->status->getLabel() }}
                                            </span>
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                            <a href="{{ \App\Filament\Resources\Operations\TenantDeboardingResource::getUrl('edit', ['record' => $deb]) }}" style="font-weight: 600; color: #e11d48; text-decoration: none;">Track</a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" style="padding: 1.5rem; text-align: center; color: #64748b;">No active deboardings in progress.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

            </div>

        @endif

        <!-- ================= TAB 5: RENEWALS & EXPIRATIONS ================= -->
        @if ($activeTab === 'renewals')
            @php
                $renewals = $this->getRenewalsData();
                $canViewLeaseRent = $this->canViewLeaseRent();
            @endphp

            <div style="display: flex; flex-direction: column; gap: 1.25rem;">
                
                <!-- Renewals Horizon & Rent at Risk Metrics -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.875rem;">
                    
                    <!-- 1. Critical < 30 Days -->
                    <x-filament::section style="border-left: 4px solid #ef4444;">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between;">
                            <div>
                                <div style="font-size: 0.6875rem; font-weight: 700; color: #991b1b; text-transform: uppercase;">Critical (&lt; 30 Days)</div>
                                <div style="font-size: 1.5rem; font-weight: 800; color: #0f172a; margin-top: 0.25rem;">{{ $renewals['critical_count'] }}</div>
                                <div style="font-size: 0.8125rem; font-weight: 700; color: #dc2626; margin-top: 0.25rem;">₹{{ number_format($renewals['critical_rent_at_risk'], 0) }} <span style="font-weight: 500; font-size: 0.6875rem; color: #64748b;">/ mo at risk</span></div>
                                <div style="font-size: 0.6875rem; color: #ef4444; font-weight: 600; margin-top: 0.2rem;">Urgent notice / action needed</div>
                            </div>
                            <div style="width: 2.25rem; height: 2.25rem; border-radius: 0.5rem; background: #fef2f2; color: #dc2626; display: flex; align-items: center; justify-content: center;">
                                <x-filament::icon icon="heroicon-m-exclamation-triangle" style="width: 1.25rem; height: 1.25rem;" />
                            </div>
                        </div>
                    </x-filament::section>

                    <!-- 2. Upcoming 31-60 Days -->
                    <x-filament::section style="border-left: 4px solid #f59e0b;">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between;">
                            <div>
                                <div style="font-size: 0.6875rem; font-weight: 700; color: #92400e; text-transform: uppercase;">Upcoming (31–60 Days)</div>
                                <div style="font-size: 1.5rem; font-weight: 800; color: #0f172a; margin-top: 0.25rem;">{{ $renewals['upcoming_count'] }}</div>
                                <div style="font-size: 0.8125rem; font-weight: 700; color: #d97706; margin-top: 0.25rem;">₹{{ number_format($renewals['upcoming_rent_at_risk'], 0) }} <span style="font-weight: 500; font-size: 0.6875rem; color: #64748b;">/ mo at risk</span></div>
                                <div style="font-size: 0.6875rem; color: #d97706; font-weight: 600; margin-top: 0.2rem;">Renewal negotiation window</div>
                            </div>
                            <div style="width: 2.25rem; height: 2.25rem; border-radius: 0.5rem; background: #fffbeb; color: #d97706; display: flex; align-items: center; justify-content: center;">
                                <x-filament::icon icon="heroicon-m-chat-bubble-left-right" style="width: 1.25rem; height: 1.25rem;" />
                            </div>
                        </div>
                    </x-filament::section>

                    <!-- 3. Pipeline 61-90 Days -->
                    <x-filament::section style="border-left: 4px solid #3b82f6;">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between;">
                            <div>
                                <div style="font-size: 0.6875rem; font-weight: 700; color: #1e40af; text-transform: uppercase;">Pipeline (61–90 Days)</div>
                                <div style="font-size: 1.5rem; font-weight: 800; color: #0f172a; margin-top: 0.25rem;">{{ $renewals['pipeline_count'] }}</div>
                                <div style="font-size: 0.8125rem; font-weight: 700; color: #2563eb; margin-top: 0.25rem;">₹{{ number_format($renewals['pipeline_rent_at_risk'], 0) }} <span style="font-weight: 500; font-size: 0.6875rem; color: #64748b;">/ mo at risk</span></div>
                                <div style="font-size: 0.6875rem; color: #2563eb; font-weight: 600; margin-top: 0.2rem;">Early tenant check-in</div>
                            </div>
                            <div style="width: 2.25rem; height: 2.25rem; border-radius: 0.5rem; background: #eff6ff; color: #2563eb; display: flex; align-items: center; justify-content: center;">
                                <x-filament::icon icon="heroicon-m-calendar" style="width: 1.25rem; height: 1.25rem;" />
                            </div>
                        </div>
                    </x-filament::section>

                    <!-- 4. Monthly Rent at Risk -->
                    <x-filament::section style="border-left: 4px solid #8b5cf6;">
                        <div style="display: flex; align-items: flex-start; justify-content: space-between;">
                            <div>
                                <div style="font-size: 0.6875rem; font-weight: 700; color: #6d28d9; text-transform: uppercase;">Monthly Rent at Risk</div>
                                <div style="font-size: 1.5rem; font-weight: 800; color: #0f172a; margin-top: 0.25rem;">₹{{ number_format($renewals['rent_at_risk'], 0) }}</div>
                                <div style="font-size: 0.6875rem; color: #7c3aed; font-weight: 600; margin-top: 0.25rem;">Across {{ $renewals['total_expiring'] }} expiring leases</div>
                            </div>
                            <div style="width: 2.25rem; height: 2.25rem; border-radius: 0.5rem; background: #f5f3ff; color: #7c3aed; display: flex; align-items: center; justify-content: center;">
                                <x-filament::icon icon="heroicon-m-currency-rupee" style="width: 1.25rem; height: 1.25rem;" />
                            </div>
                        </div>
                    </x-filament::section>

                </div>

                <!-- Expiring Leases & Renewal Pipeline Table -->
                <x-filament::section>
                    <x-slot name="heading">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <div style="display: flex; align-items: center; gap: 0.5rem;">
                                <span style="font-weight: 700; font-size: 0.9375rem;">Expiring Leases & Renewal Pipeline (&lt; 90 Days)</span>
                                <span style="font-size: 0.6875rem; font-weight: 700; background: #ede9fe; color: #7c3aed; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                    {{ $renewals['total_expiring'] }} Active Leases
                                </span>
                            </div>
                            <a href="{{ \App\Filament\Resources\TenancyAgreements\TenancyAgreementResource::getUrl('index') }}" style="font-size: 0.75rem; color: #7c3aed; text-decoration: none; font-weight: 600;">View All Leases &rarr;</a>
                        </div>
                    </x-slot>

                    <div style="overflow-x: auto;">
                        <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                                    <th style="padding: 0.625rem 0.5rem;">Property / Unit</th>
                                    <th style="padding: 0.625rem 0.5rem;">Primary Tenant</th>
                                    @if ($canViewLeaseRent)
                                        <th style="padding: 0.625rem 0.5rem;">Monthly Rent</th>
                                    @endif
                                    <th style="padding: 0.625rem 0.5rem;">Expiry Date & Countdown</th>
                                    <th style="padding: 0.625rem 0.5rem;">Notice Period</th>
                                    <th style="padding: 0.625rem 0.5rem;">Status / Deboarding</th>
                                    <th style="padding: 0.625rem 0.5rem; text-align: right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($renewals['agreements'] as $agr)
                                    @php
                                        $tenant = $agr->tenants->first();
                                        $endDate = \Carbon\Carbon::parse($agr->end_date);
                                        $diffDays = (int) now()->diffInDays($endDate, false);
                                    @endphp
                                    <tr style="border-bottom: 1px solid #f1f5f9;">
                                        <td style="padding: 0.625rem 0.5rem;">
                                            <div style="font-weight: 700; color: #0f172a;">{{ $agr->property?->building_name ?? 'Property' }}</div>
                                            <div style="font-size: 0.6875rem; color: #64748b;">{{ $agr->property?->code ?? $agr->code }}</div>
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem;">
                                            <div style="font-weight: 600; color: #1e293b;">{{ $tenant?->display_name ?? 'Tenant' }}</div>
                                            <div style="font-size: 0.6875rem; color: #64748b;">{{ $tenant?->phone_number ?? '-' }}</div>
                                        </td>
                                        @if ($canViewLeaseRent)
                                            <td style="padding: 0.625rem 0.5rem; font-weight: 700; color: #0f172a;">
                                                ₹{{ number_format($agr->rent_amount, 0) }}
                                            </td>
                                        @endif
                                        <td style="padding: 0.625rem 0.5rem;">
                                            <div style="font-weight: 600; color: #1e293b;">{{ $endDate->format('d M Y') }}</div>
                                            @if ($diffDays < 0)
                                                <span style="font-size: 0.6875rem; font-weight: 700; background: #fee2e2; color: #b91c1c; padding: 0.1rem 0.375rem; border-radius: 9999px;">
                                                    Expired ({{ abs($diffDays) }}d ago)
                                                </span>
                                            @elseif ($diffDays <= 30)
                                                <span style="font-size: 0.6875rem; font-weight: 700; background: #fef2f2; color: #dc2626; padding: 0.1rem 0.375rem; border-radius: 9999px;">
                                                    {{ $diffDays }} days left
                                                </span>
                                            @elseif ($diffDays <= 60)
                                                <span style="font-size: 0.6875rem; font-weight: 700; background: #fef3c7; color: #d97706; padding: 0.1rem 0.375rem; border-radius: 9999px;">
                                                    {{ $diffDays }} days left
                                                </span>
                                            @else
                                                <span style="font-size: 0.6875rem; font-weight: 700; background: #eff6ff; color: #2563eb; padding: 0.1rem 0.375rem; border-radius: 9999px;">
                                                    {{ $diffDays }} days left
                                                </span>
                                            @endif
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; color: #64748b;">
                                            {{ $agr->notice_period_days ?? 30 }} days
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem;">
                                            @if ($agr->deboarding)
                                                <span style="font-size: 0.6875rem; font-weight: 700; background: #ffe4e6; color: #be123c; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                                    Deboarding: {{ $agr->deboarding->status?->getLabel() ?? 'Active' }}
                                                </span>
                                            @else
                                                <span style="font-size: 0.6875rem; font-weight: 600; background: #ecfdf5; color: #059669; padding: 0.125rem 0.5rem; border-radius: 9999px;">
                                                    Active Lease
                                                </span>
                                            @endif
                                        </td>
                                        <td style="padding: 0.625rem 0.5rem; text-align: right;">
                                            <div style="display: flex; align-items: center; justify-content: flex-end; gap: 0.5rem;">
                                                @if(\App\Filament\Resources\TenancyAgreements\TenancyAgreementResource::canEdit($agr))
                                                    <a href="{{ \App\Filament\Resources\TenancyAgreements\TenancyAgreementResource::getUrl('edit', ['record' => $agr]) }}" 
                                                       style="font-size: 0.75rem; font-weight: 600; color: #2563eb; text-decoration: none; padding: 0.25rem 0.5rem; background: #eff6ff; border-radius: 0.375rem;">
                                                        View Lease
                                                    </a>
                                                @endif
                                                @if (! $agr->deboarding && auth()->user()?->can('deboard', $agr))
                                                    <a href="{{ \App\Filament\Resources\TenancyAgreements\TenancyAgreementResource::getUrl('deboard', ['record' => $agr]) }}" 
                                                       style="font-size: 0.75rem; font-weight: 600; color: #e11d48; text-decoration: none; padding: 0.25rem 0.5rem; background: #fff1f2; border-radius: 0.375rem;">
                                                        Deboard
                                                    </a>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $canViewLeaseRent ? 7 : 6 }}" style="padding: 1.5rem; text-align: center; color: #64748b;">
                                            No leases expiring within the next 90 days. All active tenancies are secured.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

            </div>

        @elseif ($activeTab === 'property_edits')
            @php
                $propertyEdits = $this->getPropertyEditsData();
            @endphp

            <x-filament::section>
                <x-slot name="heading">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap;">
                        <span>Pending Property Edit Queue ({{ $propertyEdits->count() }})</span>
                        @if(\App\Filament\Pages\Properties\PropertyChangeApprovals::canAccess())
                            <a href="{{ \App\Filament\Pages\Properties\PropertyChangeApprovals::getUrl() }}"
                               style="font-size: 0.75rem; font-weight: 600; color: #0284c7; text-decoration: none;">
                                Open Full Approval Queue &rarr;
                            </a>
                        @endif
                    </div>
                </x-slot>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; text-align: left; border-collapse: collapse; font-size: 0.8125rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b; font-size: 0.75rem; text-transform: uppercase;">
                                <th style="padding: 0.625rem 0.75rem;">Property</th>
                                <th style="padding: 0.625rem 0.75rem;">Target</th>
                                <th style="padding: 0.625rem 0.75rem;">Action</th>
                                <th style="padding: 0.625rem 0.75rem;">Summary</th>
                                <th style="padding: 0.625rem 0.75rem;">Submitted By</th>
                                <th style="padding: 0.625rem 0.75rem;">Submitted</th>
                                <th style="padding: 0.625rem 0.75rem; text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($propertyEdits as $editReq)
                                <tr style="border-bottom: 1px solid #f1f5f9;">
                                    <td style="padding: 0.75rem; font-weight: 600;">
                                        @if ($editReq->property)
                                            <a href="{{ \App\Filament\Resources\Properties\PropertyResource::getUrl('edit', ['record' => $editReq->property]) }}"
                                               style="color: #0f172a; text-decoration: none;">
                                                {{ $editReq->property->building_name }}
                                            </a>
                                            @if ($editReq->property->code)
                                                <div style="font-size: 0.7rem; color: #64748b; font-family: monospace;">#{{ $editReq->property->code }}</div>
                                            @endif
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td style="padding: 0.75rem;">{{ $editReq->target_label }}</td>
                                    <td style="padding: 0.75rem;">{{ ucfirst($editReq->action) }}</td>
                                    <td style="padding: 0.75rem; color: #475569;">{{ $editReq->summary }}</td>
                                    <td style="padding: 0.75rem;">{{ $editReq->requester?->name ?? 'Unknown' }}</td>
                                    <td style="padding: 0.75rem; color: #64748b;">{{ $editReq->submitted_at?->diffForHumans() }}</td>
                                    <td style="padding: 0.75rem; text-align: right;">
                                        @if (\App\Filament\Pages\Properties\PropertyChangeApprovals::canAccess())
                                            <a href="{{ \App\Filament\Pages\Properties\PropertyChangeApprovals::getUrl() }}"
                                               style="font-size: 0.75rem; font-weight: 600; color: #0284c7; text-decoration: none; padding: 0.25rem 0.625rem; background: #e0f2fe; border-radius: 0.375rem;">
                                                Review &amp; Approve
                                            </a>
                                        @elseif ($editReq->property)
                                            <a href="{{ \App\Filament\Resources\Properties\PropertyResource::getUrl('edit', ['record' => $editReq->property]) }}"
                                               style="font-size: 0.75rem; font-weight: 600; color: #475569; text-decoration: none; padding: 0.25rem 0.625rem; background: #f1f5f9; border-radius: 0.375rem;">
                                                View Property
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" style="padding: 1.5rem; text-align: center; color: #64748b;">
                                        No pending property edit requests.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

        @endif

    </div>
</x-filament-panels::page>
