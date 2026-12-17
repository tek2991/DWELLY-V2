<?php

namespace App\Domain\Property\Models;

use App\Domain\Shared\Models\DomainModel;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyChangeRequest extends DomainModel
{
    protected $table = 'property_change_requests';

    protected $casts = [
        'original_values' => 'array',
        'proposed_values' => 'array',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function getTargetLabelAttribute(): string
    {
        return match ($this->target_type) {
            'property' => 'Property Details',
            'rooms' => 'Room',
            'inventories' => 'Inventory',
            'amenities' => 'Amenity',
            'establishments' => 'Establishment',
            'photos' => 'Photo',
            'utilities' => 'Utility',
            default => ucfirst((string) $this->target_type),
        };
    }
}
