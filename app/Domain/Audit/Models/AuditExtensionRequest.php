<?php

namespace App\Domain\Audit\Models;

use App\Domain\Audit\Enums\AuditExtensionStatus;
use App\Domain\Shared\Models\DomainModel;
use App\Domain\Shared\Traits\BelongsToBranch;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class AuditExtensionRequest extends DomainModel
{
    use BelongsToBranch, LogsActivity;

    protected $table = 'audit_extension_requests';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('audit')
            ->logOnly([
                'audit_id',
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
        'audit_id',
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
        'status' => AuditExtensionStatus::class,
        'reviewed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $ext) {
            if (empty($ext->status)) {
                $ext->status = AuditExtensionStatus::PENDING;
            }
            if (empty($ext->requested_by_id) && auth()->check()) {
                $ext->requested_by_id = auth()->id();
            }
        });
    }

    public function audit(): BelongsTo
    {
        return $this->belongsTo(Audit::class, 'audit_id');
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
        return $this->status === AuditExtensionStatus::PENDING;
    }

    public function approve(User $reviewer, ?int $approvedExtraDays = null, ?string $notes = null): void
    {
        if (! $this->isPending()) {
            throw new \RuntimeException('Only pending audit extension requests can be approved.');
        }

        DB::transaction(function () use ($reviewer, $approvedExtraDays, $notes) {
            $audit = $this->audit()->lockForUpdate()->firstOrFail();
            $extraDays = max(1, (int) ($approvedExtraDays ?? $this->requested_extra_days));
            $baseDays = (int) ($audit->recommended_days ?? 0);
            $newTotalDays = $baseDays + $extraDays;

            $updateData = [
                'recommended_days' => $newTotalDays,
            ];

            if ($audit->recommended_date) {
                $updateData['recommended_date'] = $audit->recommended_date->copy()->addDays($extraDays);
            }

            $audit->update($updateData);

            $this->update([
                'status' => AuditExtensionStatus::APPROVED,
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
            throw new \RuntimeException('Only pending audit extension requests can be rejected.');
        }

        $this->update([
            'status' => AuditExtensionStatus::REJECTED,
            'reviewed_by_id' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $reason,
        ]);
    }
}
