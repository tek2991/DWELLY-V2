<?php

namespace App\Domain\Maintenance\Enums;

enum MaintenanceIntakeStatus: string
{
    case PENDING_REVIEW = 'pending_review';
    case CONVERTED = 'converted';
    case REJECTED = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::PENDING_REVIEW => 'Pending Review',
            self::CONVERTED => 'Converted to Request',
            self::REJECTED => 'Rejected',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PENDING_REVIEW => 'warning',
            self::CONVERTED => 'success',
            self::REJECTED => 'danger',
        };
    }
}
