<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * What a fan may see about one of their own contributions. Nothing else:
 * no internal ids, no user data, no allocation or member data.
 */
final readonly class ContributionSummary
{
    public function __construct(
        public string $reference,
        public string $poolName,
        public int $amountCents,
        public string $date,
        public string $status,
    ) {}

    /**
     * The exact shape sent to the browser. Tests assert these keys and no others.
     *
     * @return array{reference: string, pool_name: string, amount_cents: int, date: string, status: string}
     */
    public function toArray(): array
    {
        return [
            'reference' => $this->reference,
            'pool_name' => $this->poolName,
            'amount_cents' => $this->amountCents,
            'date' => $this->date,
            'status' => $this->status,
        ];
    }
}
