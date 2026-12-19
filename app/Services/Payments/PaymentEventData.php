<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\PaymentEventType;

/**
 * A verified, validated payment provider event.
 */
final readonly class PaymentEventData
{
    public function __construct(
        public string $eventId,
        public PaymentEventType $type,
        public int $providerCreated,
        public string $contributionReference,
        public int $amountCents,
    ) {}

    /**
     * @param  array{id: string, type: string, created: int, data: array{contribution_id: string, amount_cents: int}}  $validated
     */
    public static function fromValidated(array $validated): self
    {
        return new self(
            eventId: $validated['id'],
            type: PaymentEventType::from($validated['type']),
            providerCreated: $validated['created'],
            contributionReference: $validated['data']['contribution_id'],
            amountCents: $validated['data']['amount_cents'],
        );
    }
}
