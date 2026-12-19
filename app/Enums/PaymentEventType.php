<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentEventType: string
{
    case Succeeded = 'payment.succeeded';
    case Refunded = 'payment.refunded';

    /**
     * The contribution status this event asks for.
     */
    public function targetStatus(): ContributionStatus
    {
        return match ($this) {
            self::Succeeded => ContributionStatus::Paid,
            self::Refunded => ContributionStatus::Refunded,
        };
    }
}
