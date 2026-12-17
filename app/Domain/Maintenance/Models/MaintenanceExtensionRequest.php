<?php

namespace App\Domain\Maintenance\Models;

use App\Domain\Maintenance\Enums\MaintenanceExtensionStatus;
use App\Domain\Shared\Models\DomainModel;
use App\Domain\Shared\Traits\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class MaintenanceExtensionRequest extends DomainModel
{
    use BelongsToBranch, LogsActivity;

    protected $table = 'maintenance_extension_requests';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('maintenance')
            ->logOnly([
                'maintenance_request_id',
                'current_recommended_days',
                'requested_extra_days',
                'proposed_total_days',
                'reason',
                'status',
                'reviewed_by_id',
                'review_notes',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected $fillable = [
        'branch_id',
        'maintenance_request_id',
        'current_recommended_days',
        'requested_extra_days',
        'proposed_total_days',
        'reason',
        'status',
        'requested_by_id',
        'reviewed_by_id',
        'reviewed_at',
        'review_notes',
    ];

    protected $casts = [
        'current_recommended_days' => 'integer',
        'requested_extra_days' => 'integer',
        'proposed_total_days' => 'integer',
        'status' => MaintenanceExtensionStatus::class,
        'reviewed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $ext) {
            if (empty($ext->status)) {
                $ext->status = MaintenanceExtensionStatus::PENDING;
            }
            if (empty($ext->requested_by_id) && auth()->check()) {
                $ext->requested_by_id = auth()->id();
            }
        });
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class, 'maintenance_request_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function isPending(): bool
    {
        return $this->status === MaintenanceExtensionStatus::PENDING;
    }

    public function approve(User $reviewer, ?int $approvedExtraDays = null, ?string $notes = null): void
    {
        if (! $this->isPending()) {
            throw new \RuntimeException('Only pending extension requests can be approved.');
        }

        DB::transaction(function () use ($reviewer, $approvedExtraDays, $notes) {
            $request = $this->maintenanceRequest()->lockForUpdate()->firstOrFail();
            $extraDays = max(1, (int) ($approvedExtraDays ?? $this->requested_extra_days));
            $baseDays = (int) ($request->recommended_days ?? 0);
            $newTotalDays = $baseDays + $extraDays;

            $updateData = [
                'recommended_days' => $newTotalDays,
            ];

            if ($request->recommended_date) {
                $updateData['recommended_date'] = $request->recommended_date->copy()->addDays($extraDays);
            }

            $request->update($updateData);

            $this->update([
                'status' => MaintenanceExtensionStatus::APPROVED,
                'proposed_total_days' => $newTotalDays,
                'reviewed_by_id' => $reviewer->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);
        });
    }

    public function reject(User $reviewer, string $reason): void
    {
        if (! $this->isPending()) {
            throw new \RuntimeException('Only pending extension requests can be rejected.');
        }

        $this->update([
            'status' => MaintenanceExtensionStatus::REJECTED,
            'reviewed_by_id' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $reason,
        ]);
    }
}
