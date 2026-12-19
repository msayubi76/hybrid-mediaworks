<?php

declare(strict_types=1);

namespace App\Enums;

enum ContributionStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Refunded = 'refunded';

    /**
     * Allowed moves:
     *   pending -> paid      (payment.succeeded)
     *   pending -> refunded  (payment.refunded arrived before payment.succeeded)
     *   paid    -> refunded  (payment.refunded)
     * `refunded` is terminal: nothing moves a contribution out of it, so a late
     * payment.succeeded can never overwrite a refund.
     */
    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => $next === self::Paid || $next === self::Refunded,
            self::Paid => $next === self::Refunded,
            self::Refunded => false,
        };
    }
}
