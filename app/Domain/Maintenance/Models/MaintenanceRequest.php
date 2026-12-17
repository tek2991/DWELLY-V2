<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Audit\Models\Audit;
use App\Domain\Finance\Models\VendorBill;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Maintenance\Enums\PayerType;
use App\Domain\Mou\Models\Mou;
use App\Domain\Opportunity\Models\Opportunity;
use App\Domain\Party\Models\Party;
use App\Domain\Property\Models\Property;
use App\Domain\Shared\Models\DomainModel;
use App\Domain\Shared\Traits\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MaintenanceRequest extends DomainModel implements HasMedia
{
    use SoftDeletes, InteractsWithMedia, BelongsToBranch, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('maintenance')
            ->logOnly([
                'property_id',
                'mou_id',
                'opportunity_id',
                'title',
                'severity',
                'recommended_days',
                'recommended_date',
                'status',
                'payer_type',
                'is_direct_vendor',
                'is_dwelly_involved',
                'current_client_quote_id',
                'quotation_status',
                'quotation_amount',
                'total_vendor_cost',
                'total_client_cost',
                'owner_amount',
                'tenant_amount',
                'dwelly_amount',
                'vendor_party_id',
                'assigned_inspector_id',
                'owner_invoice_id',
                'tenant_invoice_id',
                'bill_id',
                'triggered_audit_id',
                'client_accepted_at',
                'client_accepted_by_name',
                'completed_at',
                'resolved_at',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected $table = 'maintenance_requests';

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('issue_photos');
        $this->addMediaCollection('repair_proofs');
        $this->addMediaCollection('quotation_files');
        $this->addMediaCollection('quotation_approval_proofs');
        $this->addMediaCollection('direct_payment_receipts');
        $this->addMediaCollection('client_acceptance_proofs');
        $this->addMediaCollection('generated_maintenance_pdf')->singleFile();
    }

    protected $fillable = [
        'branch_id',
        'ticket_number',
        'property_id',
        'mou_id',
        'opportunity_id',
        'tenant_id',
        'tenant_deboarding_id',
        'owner_id',
        'vendor_party_id',
        'assigned_inspector_id',
        'reporter_type',
        'title',
        'description',
        'severity',
        'recommended_days',
        'recommended_date',
        'status',
        'payer_type',
        'is_direct_vendor',
        'is_dwelly_involved',
        'current_client_quote_id',
        'quotation_amount',
        'quotation_status',
        'quotation_notes',
        'quotation_approved_at',
        'quotation_approval_notes',
        'total_cost',
        'vendor_cost',
        'total_vendor_cost',
        'total_client_cost',
        'dwelly_amount',
        'owner_amount',
        'tenant_amount',
        'direct_payment_reference',
        'direct_payment_notes',
        'bill_id',
        'owner_invoice_id',
        'tenant_invoice_id',
        'triggered_audit_id',
        'assigned_at',
        'completed_at',
        'client_accepted_at',
        'client_accepted_by_name',
        'client_acceptance_notes',
        'resolved_at',
        'created_by_id',
    ];

    protected $casts = [
        'severity' => MaintenanceSeverity::class,
        'recommended_days' => 'integer',
        'recommended_date' => 'date',
        'status' => MaintenanceStatus::class,
        'payer_type' => PayerType::class,
        'is_direct_vendor' => 'boolean',
        'is_dwelly_involved' => 'boolean',
        'quotation_amount' => 'decimal:2',
        'total_cost' => 'decimal:2',
        'vendor_cost' => 'decimal:2',
        'total_vendor_cost' => 'decimal:2',
        'total_client_cost' => 'decimal:2',
        'dwelly_amount' => 'decimal:2',
        'owner_amount' => 'decimal:2',
        'tenant_amount' => 'decimal:2',
        'quotation_approved_at' => 'datetime',
        'assigned_at' => 'datetime',
        'completed_at' => 'datetime',
        'client_accepted_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($request) {
            if (empty($request->ticket_number)) {
                $request->ticket_number = self::generateTicketNumber();
            }
            if ($request->mou_id) {
                $mou = Mou::find($request->mou_id);
                if ($mou) {
                    if (empty($request->owner_id) && $mou->party_id) {
                        $request->owner_id = $mou->party_id;
                    }
                    if (empty($request->opportunity_id) && $mou->opportunity_id) {
                        $request->opportunity_id = $mou->opportunity_id;
                    }
                    if (empty($request->branch_id) && $mou->branch_id) {
                        $request->branch_id = $mou->branch_id;
                    }
                }
            }
            if (empty($request->owner_id) && $request->property_id) {
                $mouPartyId = Mou::where('property_id', $request->property_id)->whereNotNull('party_id')->latest()->value('party_id');
                if ($mouPartyId) {
                    $request->owner_id = $mouPartyId;
                }
            }
        });

        static::saving(function ($request) {
            if ($request->mou_id) {
                $mou = Mou::find($request->mou_id);
                if ($mou) {
                    if (empty($request->owner_id) && $mou->party_id) {
                        $request->owner_id = $mou->party_id;
                    }
                    if (empty($request->opportunity_id) && $mou->opportunity_id) {
                        $request->opportunity_id = $mou->opportunity_id;
                    }
                    if (empty($request->branch_id) && $mou->branch_id) {
                        $request->branch_id = $mou->branch_id;
                    }
                }
            }
            if (empty($request->owner_id) && $request->property_id) {
                $mouPartyId = Mou::where('property_id', $request->property_id)->whereNotNull('party_id')->latest()->value('party_id');
                if ($mouPartyId) {
                    $request->owner_id = $mouPartyId;
                }
            }
        });

        static::updated(function ($request) {
            if ($request->isDirty('status') && ($request->status === MaintenanceStatus::CLOSED || $request->status === MaintenanceStatus::CLOSED->value)) {
                if ($request->triggered_audit_id && $request->triggeredAudit) {
                    app(\App\Domain\Audit\Services\AuditReviewService::class)->lockAudit($request->triggeredAudit, auth()->user());
                }
            }
        });
    }

    public static function generateTicketNumber(): string
    {
        $year = date('Y');
        $prefix = "MNT-{$year}-";

        $latest = static::withTrashed()
            ->where('ticket_number', 'like', "{$prefix}%")
            ->orderBy('ticket_number', 'desc')
            ->lockForUpdate()
            ->first();

        $nextNumber = $latest ? ((int) substr($latest->ticket_number, -5)) + 1 : 1;

        do {
            $candidate = $prefix . str_pad((string) $nextNumber, 5, '0', STR_PAD_LEFT);
            $nextNumber++;
        } while (static::withTrashed()->where('ticket_number', $candidate)->exists());

        return $candidate;
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    public function mou(): BelongsTo
    {
        return $this->belongsTo(Mou::class, 'mou_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class, 'opportunity_id');
    }

    public function isPreMou(): bool
    {
        return empty($this->property_id) && (! empty($this->mou_id) || ! empty($this->opportunity_id));
    }

    public function getTargetLabel(): string
    {
        if ($this->property) {
            $code = $this->property->code ? "{$this->property->code} - " : '';

            return $code.($this->property->building_name ?: $this->property->name ?: "Property #{$this->property->id}");
        }

        if ($this->mou) {
            $oppTitle = $this->mou->opportunity?->title ?: $this->opportunity?->title;

            return $oppTitle
                ? "{$oppTitle} (MOU {$this->mou->number})"
                : "MOU {$this->mou->number}";
        }

        if ($this->opportunity) {
            return $this->opportunity->title ?: "Opportunity {$this->opportunity->number}";
        }

        return 'Unassigned Target';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'tenant_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'owner_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'vendor_party_id');
    }

    public function assignedInspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_inspector_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaintenanceRequestItem::class, 'maintenance_request_id');
    }

    public function vendorQuotes(): HasMany
    {
        return $this->hasMany(MaintenanceVendorQuote::class, 'maintenance_request_id');
    }

    public function clientQuotes(): HasMany
    {
        return $this->hasMany(MaintenanceClientQuote::class, 'maintenance_request_id');
    }

    public function currentClientQuote(): BelongsTo
    {
        return $this->belongsTo(MaintenanceClientQuote::class, 'current_client_quote_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MaintenancePayment::class, 'maintenance_request_id');
    }

    public function getTotalInvoicedAmount(): float
    {
        $total = 0.0;
        if ($this->ownerInvoice) {
            $total += (float) $this->ownerInvoice->grand_total;
        }
        if ($this->tenantInvoice) {
            $total += (float) $this->tenantInvoice->grand_total;
        }

        return round($total, 2);
    }

    public function getTotalPaidAmount(): float
    {
        $unlinkedPayments = (float) $this->payments()->whereNull('invoice_id')->sum('amount');
        $invoicedPaid = 0.0;

        if ($this->ownerInvoice) {
            $invoicedPaid += (float) $this->ownerInvoice->amount_paid;
        }
        if ($this->tenantInvoice) {
            $invoicedPaid += (float) $this->tenantInvoice->amount_paid;
        }

        return round($unlinkedPayments + $invoicedPaid, 2);
    }

    public function isDirectRepair(): bool
    {
        return (bool) $this->is_direct_vendor;
    }

    public function isDwellyCoordinated(): bool
    {
        return !$this->is_direct_vendor;
    }

    public function isQuotationApproved(): bool
    {
        if ($this->quotation_status === 'approved') {
            return true;
        }

        if ($this->currentClientQuote && $this->currentClientQuote->status === 'approved') {
            return true;
        }

        $statusVal = $this->status instanceof MaintenanceStatus ? $this->status->value : (string) $this->status;

        return in_array($statusVal, [
            MaintenanceStatus::QUOTATION_APPROVED->value,
            MaintenanceStatus::WORK_ORDER_ISSUED->value,
            MaintenanceStatus::IN_PROGRESS->value,
            MaintenanceStatus::WORK_COMPLETED->value,
            MaintenanceStatus::AUDIT_PENDING->value,
            MaintenanceStatus::AUDIT_APPROVED->value,
            MaintenanceStatus::INVOICED->value,
            MaintenanceStatus::RESOLVED->value,
            MaintenanceStatus::CLOSED->value,
        ]);
    }

    public function isLocked(): bool
    {
        if ($this->isQuotationApproved()) {
            return true;
        }

        $statusVal = $this->status instanceof MaintenanceStatus ? $this->status->value : (string) $this->status;

        return in_array($statusVal, [
            MaintenanceStatus::CLOSED->value,
            MaintenanceStatus::CANCELLED->value,
        ]);
    }

    public function hasClientAcceptance(): bool
    {
        return filled($this->client_accepted_at) || $this->hasMedia('client_acceptance_proofs');
    }

    public function isWorkCompleted(): bool
    {
        $statusVal = $this->status instanceof MaintenanceStatus ? $this->status->value : (string) $this->status;

        return in_array($statusVal, [
            MaintenanceStatus::WORK_COMPLETED->value,
            MaintenanceStatus::AUDIT_PENDING->value,
            MaintenanceStatus::AUDIT_APPROVED->value,
            MaintenanceStatus::INVOICED->value,
            MaintenanceStatus::RESOLVED->value,
            MaintenanceStatus::CLOSED->value,
        ]);
    }

    public function canTransitionTo(MaintenanceStatus $target): bool
    {
        $current = $this->status instanceof MaintenanceStatus
            ? $this->status
            : (MaintenanceStatus::tryFrom((string) $this->status) ?? MaintenanceStatus::CREATED);

        return $current->canTransitionTo($target);
    }

    /**
     * Get unbilled payable vendor quotes for this maintenance request.
     * Only considers vendor quotes that were officially awarded (or all quotes if none specifically awarded).
     */
    public function getUnbilledPayableQuotes(): \Illuminate\Database\Eloquent\Collection
    {
        $quote = $this->currentClientQuote ?? $this->clientQuotes()->where('status', '!=', 'archived')->latest()->first();
        $awardedIds = (array) ($quote?->awarded_vendor_quote_ids ?? []);

        $quotesQuery = $this->vendorQuotes()->whereNull('bill_id');

        if (! empty($awardedIds)) {
            return $quotesQuery->whereIn('id', $awardedIds)->get();
        }

        if ($this->vendorQuotes()->where('is_awarded', true)->exists()) {
            return $quotesQuery->where('is_awarded', true)->get();
        }

        return $quotesQuery->get();
    }

    /**
     * Check if there are any unbilled vendor payables (quotes or legacy direct vendor).
     */
    public function hasUnbilledVendorPayables(): bool
    {
        if ($this->is_direct_vendor) {
            return false;
        }

        if ($this->vendorQuotes()->exists()) {
            return $this->getUnbilledPayableQuotes()->isNotEmpty();
        }

        return empty($this->bill_id) && filled($this->vendor_party_id);
    }

    public function syncQuotationTotals(): void
    {
        $clientQuote = $this->current_client_quote_id
            ? MaintenanceClientQuote::find($this->current_client_quote_id)
            : ($this->currentClientQuote ?? $this->clientQuotes()->latest()->first());

        if ($clientQuote && $clientQuote->items()->count() > 0) {
            $totalVendor = (float) $clientQuote->items()->get()->sum(function ($it) {
                return round(((float) ($it->quantity ?? 1)) * ((float) ($it->vendor_cost ?? 0)), 2);
            });
        } else {
            $totalVendor = (float) $this->vendorQuotes()->sum('quoted_cost');
        }

        $this->total_vendor_cost = $totalVendor;
        $this->vendor_cost = $totalVendor;

        if ($clientQuote) {
            $this->total_client_cost = (float) $clientQuote->total_amount;
            $this->quotation_amount = (float) $clientQuote->total_amount;
            $this->total_cost = (float) $clientQuote->total_amount;
            $this->owner_amount = (float) $clientQuote->owner_amount;
            $this->tenant_amount = (float) $clientQuote->tenant_amount;
            $this->dwelly_amount = (float) $clientQuote->dwelly_amount;
        } elseif ($this->isDirectRepair()) {
            $this->total_client_cost = 0.00;
        }

        $this->saveQuietly();
    }

    public function vendorParty(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'vendor_party_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(\Tek2991\Accounting\Models\Bill::class, 'bill_id');
    }

    public function ownerInvoice(): BelongsTo
    {
        return $this->belongsTo(\Tek2991\Accounting\Models\Invoice::class, 'owner_invoice_id');
    }

    public function tenantInvoice(): BelongsTo
    {
        return $this->belongsTo(\Tek2991\Accounting\Models\Invoice::class, 'tenant_invoice_id');
    }

    public function triggeredAudit(): BelongsTo
    {
        return $this->belongsTo(Audit::class, 'triggered_audit_id');
    }

    public function verificationAudits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Audit::class, 'id', 'triggered_audit_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function deboarding(): BelongsTo
    {
        return $this->belongsTo(\App\Domain\Agreement\Models\TenantDeboarding::class, 'tenant_deboarding_id');
    }

    public function tasks(): \Illuminate\Database\Eloquent\Relations\MorphMany
    {
        return $this->morphMany(\App\Domain\Task\Models\Task::class, 'taskable');
    }

    public function extensionRequests(): HasMany
    {
        return $this->hasMany(MaintenanceExtensionRequest::class, 'maintenance_request_id')->latest();
    }

    public function dateLogs(): HasMany
    {
        return $this->hasMany(MaintenanceRequestDateLog::class, 'maintenance_request_id')->latest();
    }

    public function getDueDate(): ?\Carbon\Carbon
    {
        if ($this->recommended_date) {
            return $this->recommended_date->copy()->startOfDay();
        }

        if ($this->recommended_days === null || ! $this->created_at) {
            return null;
        }

        return $this->created_at->copy()->startOfDay()->addDays((int) $this->recommended_days);
    }

    public function getDaysRemaining(): ?int
    {
        $dueDate = $this->getDueDate();
        if (! $dueDate) {
            return null;
        }

        $referenceDate = in_array($this->status, [
            MaintenanceStatus::RESOLVED,
            MaintenanceStatus::CLOSED,
            MaintenanceStatus::CANCELLED,
        ])
            ? ($this->completed_at ?? $this->resolved_at ?? now())
            : now();

        return (int) $referenceDate->copy()->startOfDay()->diffInDays($dueDate, false);
    }

    public function getDaysRemainingLabel(): string
    {
        $days = $this->getDaysRemaining();
        if ($days === null) {
            return '—';
        }

        if ($days === 0) {
            return 'Due today';
        }

        if ($days > 0) {
            return $days === 1 ? '1 day left' : "{$days} days left";
        }

        $overdue = abs($days);

        return $overdue === 1 ? '1 day overdue' : "{$overdue} days overdue";
    }
}
