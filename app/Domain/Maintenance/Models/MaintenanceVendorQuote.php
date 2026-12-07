<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Party\Models\Party;
use App\Domain\Party\Models\VendorTrade;
use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Tek2991\Accounting\Models\Bill;

class MaintenanceVendorQuote extends DomainModel implements HasMedia
{
    use InteractsWithMedia, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('maintenance')
            ->logOnly([
                'vendor_party_id',
                'trade_title',
                'vendor_quote_number',
                'quoted_cost',
                'final_cost',
                'status',
                'is_awarded',
                'work_order_number',
                'work_order_issued_at',
                'bill_id',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected $table = 'maintenance_vendor_quotes';

    protected $fillable = [
        'maintenance_request_id',
        'maintenance_request_item_id',
        'maintenance_request_item_ids',
        'vendor_party_id',
        'vendor_trade_id',
        'trade_title',
        'vendor_quote_number',
        'vendor_quote_date',
        'scope_of_work',
        'quoted_cost',
        'final_cost',
        'status',
        'is_awarded',
        'work_order_number',
        'work_order_issued_at',
        'bill_id',
        'assigned_at',
        'completed_at',
        'notes',
    ];

    protected $casts = [
        'maintenance_request_item_ids' => 'array',
        'is_awarded' => 'boolean',
        'vendor_quote_date' => 'date',
        'work_order_issued_at' => 'datetime',
        'quoted_cost' => 'decimal:2',
        'final_cost' => 'decimal:2',
        'assigned_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::created(function ($vendorQuote) {
            $ticket = $vendorQuote->maintenanceRequest;
            if ($ticket && in_array($ticket->status, [
                MaintenanceStatus::DRAFT,
                MaintenanceStatus::CREATED,
                MaintenanceStatus::REPAIR_ITEMS_ADDED,
                MaintenanceStatus::VENDOR_ASSIGNED,
            ])) {
                $ticket->update(['status' => MaintenanceStatus::VENDOR_QUOTES_COLLECTION]);
            }
        });

        static::saved(function ($vendorQuote) {
            $ticket = $vendorQuote->maintenanceRequest;
            if ($ticket) {
                $ticket->currentClientQuote?->recalculateTotals();
                $ticket->syncQuotationTotals();
            }
        });

        static::deleted(function ($vendorQuote) {
            $ticket = $vendorQuote->maintenanceRequest;
            if ($ticket) {
                $ticket->currentClientQuote?->recalculateTotals();
                $ticket->syncQuotationTotals();
            }
        });
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('vendor_quote_files');
        $this->addMediaCollection('work_order_letter_pdf');
        $this->addMediaCollection('vendor_work_photos');
        $this->addMediaCollection('vendor_invoice_files');
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function defectItem(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequestItem::class, 'maintenance_request_item_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'vendor_party_id');
    }

    public function vendorTrade(): BelongsTo
    {
        return $this->belongsTo(VendorTrade::class, 'vendor_trade_id');
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class, 'bill_id');
    }

    public function clientQuoteItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(MaintenanceClientQuoteItem::class, 'vendor_quote_id');
    }

    /**
     * Get the effective agreed work order cost (final_cost if set, otherwise from linked line items or quoted_cost).
     */
    public function getEffectiveWorkOrderCost(?MaintenanceClientQuote $clientQuote = null): float
    {
        if ($this->final_cost !== null && (float) $this->final_cost > 0) {
            return (float) $this->final_cost;
        }

        $quote = $clientQuote ?? $this->maintenanceRequest?->currentClientQuote;
        if ($quote) {
            $items = $quote->items()
                ->where(function ($q) {
                    $q->where('vendor_quote_id', $this->id)
                      ->orWhere(function ($sq) {
                          $sq->whereNull('vendor_quote_id')
                             ->where('vendor_party_id', $this->vendor_party_id);
                      });
                })
                ->get();

            if ($items->isNotEmpty()) {
                return (float) $items->sum(fn ($it) => (float) ($it->quantity ?? 1) * (float) ($it->vendor_cost ?? 0));
            }
        }

        return (float) ($this->quoted_cost ?? 0.0);
    }
}
