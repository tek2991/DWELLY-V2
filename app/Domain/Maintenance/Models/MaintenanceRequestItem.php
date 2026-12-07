<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Property\Models\PropertyInventory;
use App\Domain\Property\Models\PropertyRoom;
use App\Domain\Property\Models\PropertyUtility;
use App\Domain\Shared\Models\DomainModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MaintenanceRequestItem extends DomainModel implements HasMedia
{
    use InteractsWithMedia, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('maintenance')
            ->logOnly(['itemable_type', 'itemable_id', 'issue_description', 'repair_action', 'actual_cost', 'status'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('issue_photos');
        $this->addMediaCollection('repaired_photos');
    }

    protected $table = 'maintenance_request_items';

    protected $fillable = [
        'maintenance_request_id',
        'itemable_type',
        'itemable_id',
        'issue_description',
        'repair_action',
        'estimated_cost',
        'actual_cost',
        'status',
    ];

    protected $casts = [
        'estimated_cost' => 'decimal:2',
        'actual_cost' => 'decimal:2',
    ];

    protected static function boot()
    {
        parent::boot();

        static::created(function ($item) {
            $request = $item->maintenanceRequest;
            if ($request && in_array($request->status, [MaintenanceStatus::DRAFT, MaintenanceStatus::CREATED])) {
                $request->update(['status' => MaintenanceStatus::REPAIR_ITEMS_ADDED]);
            }
        });
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function itemable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Format a human-readable target location/asset label for UI tables and modals.
     */
    public function getFormattedTargetLabel(bool $includeCategoryPrefix = true): string
    {
        $itemable = $this->itemable;

        if (! $itemable) {
            return $includeCategoryPrefix ? '🏢 General Property Area' : 'General Property Area';
        }

        if ($itemable instanceof PropertyRoom) {
            $name = $itemable->custom_name ?: ($itemable->roomDefinition?->name ?? "Room #{$itemable->id}");

            return $includeCategoryPrefix ? "🚪 Room: {$name}" : "🚪 {$name}";
        }

        if ($itemable instanceof PropertyInventory) {
            $name = $itemable->inventoryType?->name ?? "Item #{$itemable->id}";

            return $includeCategoryPrefix ? "📦 Inventory: {$name}" : "📦 {$name}";
        }

        if ($itemable instanceof PropertyUtility) {
            $name = $itemable->utilityType?->name ?? "Utility #{$itemable->id}";

            return $includeCategoryPrefix ? "⚡ Utility: {$name}" : "⚡ {$name}";
        }

        return 'Item';
    }
}
