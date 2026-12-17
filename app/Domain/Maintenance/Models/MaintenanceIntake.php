<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Maintenance\Enums\MaintenanceIntakeStatus;
use App\Domain\Maintenance\Enums\MaintenanceSeverity;
use App\Domain\Maintenance\Enums\MaintenanceStatus;
use App\Domain\Property\Models\Property;
use App\Domain\Shared\Models\DomainModel;
use App\Domain\Shared\Traits\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class MaintenanceIntake extends DomainModel implements HasMedia
{
    use BelongsToBranch, InteractsWithMedia, LogsActivity, SoftDeletes;

    protected $table = 'maintenance_intakes';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('maintenance')
            ->logOnly([
                'property_id',
                'title',
                'reported_severity',
                'reporter_type',
                'status',
                'reviewed_by_id',
                'maintenance_request_id',
                'rejection_reason',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('issue_photos');
    }

    protected $fillable = [
        'branch_id',
        'intake_number',
        'property_id',
        'reported_severity',
        'reporter_type',
        'title',
        'description',
        'status',
        'submitted_by_id',
        'reviewed_by_id',
        'reviewed_at',
        'rejection_reason',
        'maintenance_request_id',
    ];

    protected $casts = [
        'reported_severity' => MaintenanceSeverity::class,
        'status' => MaintenanceIntakeStatus::class,
        'reviewed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $intake) {
            if (empty($intake->intake_number)) {
                $intake->intake_number = self::generateIntakeNumber();
            }
            if (empty($intake->status)) {
                $intake->status = MaintenanceIntakeStatus::PENDING_REVIEW;
            }
            if (empty($intake->submitted_by_id) && auth()->check()) {
                $intake->submitted_by_id = auth()->id();
            }
        });
    }

    public static function generateIntakeNumber(): string
    {
        $year = now()->year;
        $latest = self::withTrashed()
            ->where('intake_number', 'like', "INT-{$year}-%")
            ->orderByDesc('intake_number')
            ->first();

        $nextNum = 1;
        if ($latest && preg_match('/INT-\d{4}-(\d+)/', $latest->intake_number, $matches)) {
            $nextNum = (int) $matches[1] + 1;
        }

        return sprintf('INT-%d-%05d', $year, $nextNum);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function isPendingReview(): bool
    {
        return $this->status === MaintenanceIntakeStatus::PENDING_REVIEW;
    }

    /**
     * Convert this intake report into a full MaintenanceRequest.
     */
    public function convertToMaintenanceRequest(array $overrides, User $reviewer): MaintenanceRequest
    {
        if (! $this->isPendingReview()) {
            throw new \RuntimeException('Only pending intake reports can be converted.');
        }

        return DB::transaction(function () use ($overrides, $reviewer) {
            $request = MaintenanceRequest::create([
                'branch_id' => $this->branch_id,
                'property_id' => $this->property_id,
                'title' => $overrides['title'] ?? $this->title,
                'description' => $overrides['description'] ?? $this->description,
                'severity' => $overrides['severity'] ?? $this->reported_severity ?? MaintenanceSeverity::MEDIUM,
                'recommended_days' => $overrides['recommended_days'] ?? null,
                'recommended_date' => $overrides['recommended_date'] ?? null,
                'reporter_type' => $overrides['reporter_type'] ?? $this->reporter_type ?? 'staff',
                'assigned_inspector_id' => $overrides['assigned_inspector_id'] ?? $this->submitted_by_id,
                'payer_type' => $overrides['payer_type'] ?? null,
                'is_direct_vendor' => (bool) ($overrides['is_direct_vendor'] ?? false),
                'status' => MaintenanceStatus::CREATED,
                'created_by_id' => $this->submitted_by_id ?? $reviewer->id,
            ]);

            foreach ($this->getMedia('issue_photos') as $media) {
                $media->copy($request, 'issue_photos');
            }

            $this->update([
                'status' => MaintenanceIntakeStatus::CONVERTED,
                'maintenance_request_id' => $request->id,
                'reviewed_by_id' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            return $request;
        });
    }

    public function reject(string $reason, User $reviewer): void
    {
        if (! $this->isPendingReview()) {
            throw new \RuntimeException('Only pending intake reports can be rejected.');
        }

        $this->update([
            'status' => MaintenanceIntakeStatus::REJECTED,
            'rejection_reason' => $reason,
            'reviewed_by_id' => $reviewer->id,
            'reviewed_at' => now(),
        ]);
    }
}
