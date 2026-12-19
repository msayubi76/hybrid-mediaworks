<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What processing a webhook event did. Stored for auditing and support.
 */
enum WebhookEventOutcome: string
{
    /** The contribution status changed. */
    case Applied = 'applied';

    /** Valid event, but the transition is not allowed (e.g. success after refund). */
    case Ignored = 'ignored';

    /** No contribution with that reference. */
    case UnknownContribution = 'unknown_contribution';

    /** Event amount differs from the contribution amount (no partial payments/refunds). */
    case AmountMismatch = 'amount_mismatch';
}
