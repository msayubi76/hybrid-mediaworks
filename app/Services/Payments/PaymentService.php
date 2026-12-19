<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\ContributionStatus;
use App\Enums\WebhookEventOutcome;
use App\Jobs\ProcessPaymentEvent;
use App\Models\Contribution;
use App\Models\WebhookEvent;
use App\Services\Pools\PoolService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Owns contributions and webhook events. Other services must go through this
 * class instead of querying those tables.
 */
final class PaymentService
{
    /** Statuses a fan sees on "My contributions": completed payments and refunds. */
    private const FAN_VISIBLE_STATUSES = [ContributionStatus::Paid, ContributionStatus::Refunded];

    public function __construct(private readonly PoolService $pools) {}

    /**
     * A fan's own paid and refunded contributions, newest first.
     * Scoped by user id in the query itself: another fan's rows are never loaded.
     *
     * @return list<ContributionSummary>
     */
    public function contributionsForFan(int $userId): array
    {
        $contributions = Contribution::query()
            ->where('user_id', $userId)
            ->whereIn('status', self::FAN_VISIBLE_STATUSES)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['reference', 'pool_id', 'amount_cents', 'status', 'created_at']);

        $poolNames = $this->pools->namesByIds($contributions->pluck('pool_id')->all());

        return $contributions
            ->map(fn (Contribution $c): ContributionSummary => $this->summarise($c, $poolNames))
            ->values()
            ->all();
    }

    /**
     * One of the fan's own contributions by its public reference, or null.
     * Another fan's reference returns null exactly like a reference that does not
     * exist, so the caller answers 404 and leaks nothing.
     */
    public function contributionForFan(int $userId, string $reference): ?ContributionSummary
    {
        $contribution = Contribution::query()
            ->where('user_id', $userId)
            ->where('reference', $reference)
            ->whereIn('status', self::FAN_VISIBLE_STATUSES)
            ->first(['reference', 'pool_id', 'amount_cents', 'status', 'created_at']);

        if ($contribution === null) {
            return null;
        }

        return $this->summarise($contribution, $this->pools->namesByIds([$contribution->pool_id]));
    }

    /**
     * @param  array<int, string>  $poolNames
     */
    private function summarise(Contribution $contribution, array $poolNames): ContributionSummary
    {
        return new ContributionSummary(
            reference: $contribution->reference,
            poolName: $poolNames[$contribution->pool_id] ?? '',
            amountCents: $contribution->amount_cents,
            date: $contribution->created_at->toDateString(),
            status: $contribution->status->value,
        );
    }

    /**
     * Store a verified webhook event and queue it for processing.
     * Safe to call twice for the same event: the unique index on event_id makes
     * the second insert a no-op, so the event is queued only once.
     */
    public function receiveWebhook(PaymentEventData $event): void
    {
        $now = now();

        $inserted = WebhookEvent::query()->insertOrIgnore([
            'event_id' => $event->eventId,
            'type' => $event->type->value,
            'contribution_reference' => $event->contributionReference,
            'amount_cents' => $event->amountCents,
            'provider_created' => $event->providerCreated,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($inserted === 0) {
            Log::info('Duplicate payment webhook ignored', $this->logContext($event));

            return;
        }

        Log::info('Payment webhook received', $this->logContext($event));

        ProcessPaymentEvent::dispatch($event->eventId)->afterCommit();
    }

    /**
     * Apply a stored event to its contribution. Idempotent: an event that was
     * already processed (e.g. a queue retry) is skipped.
     */
    public function processEvent(string $eventId): void
    {
        DB::transaction(function () use ($eventId): void {
            $event = WebhookEvent::query()
                ->where('event_id', $eventId)
                ->lockForUpdate()
                ->first();

            if ($event === null || $event->processed_at !== null) {
                return;
            }

            $contribution = Contribution::query()
                ->where('reference', $event->contribution_reference)
                ->lockForUpdate()
                ->first();

            $outcome = $this->apply($event, $contribution);

            $event->forceFill([
                'processed_at' => now(),
                'outcome' => $outcome,
            ])->save();

            Log::info('Payment webhook processed', [
                'event_id' => $event->event_id,
                'type' => $event->type->value,
                'outcome' => $outcome->value,
            ]);
        });
    }

    /**
     * Sum of paid contributions for a pool, in cents. Refunded and pending
     * contributions are excluded. Public entry point for the allocation service.
     */
    public function paidTotalForPool(int $poolId): int
    {
        return (int) Contribution::query()
            ->where('pool_id', $poolId)
            ->where('status', ContributionStatus::Paid)
            ->sum('amount_cents');
    }

    private function apply(WebhookEvent $event, ?Contribution $contribution): WebhookEventOutcome
    {
        if ($contribution === null) {
            return WebhookEventOutcome::UnknownContribution;
        }

        if ($contribution->amount_cents !== $event->amount_cents) {
            return WebhookEventOutcome::AmountMismatch;
        }

        $target = $event->type->targetStatus();

        // Out-of-order safety lives here: refunded is terminal, so a late
        // payment.succeeded is ignored instead of overwriting the refund.
        if (! $contribution->status->canTransitionTo($target)) {
            return WebhookEventOutcome::Ignored;
        }

        $contribution->status = $target;
        if ($target === ContributionStatus::Paid) {
            $contribution->paid_at = now();
        } else {
            $contribution->refunded_at = now();
        }
        $contribution->save();

        return WebhookEventOutcome::Applied;
    }

    /**
     * Ids and type only: never amounts, payloads, signatures or personal data.
     *
     * @return array<string, string>
     */
    private function logContext(PaymentEventData $event): array
    {
        return [
            'event_id' => $event->eventId,
            'type' => $event->type->value,
        ];
    }
}
