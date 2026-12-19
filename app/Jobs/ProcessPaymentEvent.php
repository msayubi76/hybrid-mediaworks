<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Payments\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Applies a stored payment webhook event. Carries only the event id, so no
 * payload data sits in the queue. Safe to retry: processing is idempotent.
 */
class ProcessPaymentEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> seconds between retries */
    public array $backoff = [10, 30, 60, 300];

    public function __construct(public readonly string $eventId) {}

    public function handle(PaymentService $payments): void
    {
        $payments->processEvent($this->eventId);
    }
}
