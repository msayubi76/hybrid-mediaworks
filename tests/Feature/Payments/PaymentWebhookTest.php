<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\ContributionStatus;
use App\Jobs\ProcessPaymentEvent;
use App\Models\Contribution;
use App\Models\WebhookEvent;
use App\Services\Payments\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-webhook-secret'; // matches phpunit.xml

    // ---------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function event(string $id, string $type, Contribution $contribution, ?int $amount = null): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'created' => 1765400000,
            'data' => [
                'contribution_id' => $contribution->reference,
                'amount_cents' => $amount ?? $contribution->amount_cents,
            ],
        ];
    }

    /**
     * Send a raw body exactly as given, with a signature computed over that raw body.
     */
    private function sendRaw(string $body, ?string $signature): TestResponse
    {
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($signature !== null) {
            $headers['HTTP_X_SIGNATURE'] = $signature;
        }

        return $this->call('POST', '/webhooks/payments', [], [], [], $headers, $body);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(array $payload, ?string $secret = self::SECRET): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->sendRaw($body, $secret === null ? null : hash_hmac('sha256', $body, $secret));
    }

    // ---------------------------------------------------------------
    // Required by the brief
    // ---------------------------------------------------------------

    public function test_valid_succeeded_event_marks_contribution_paid(): void
    {
        $contribution = Contribution::factory()->create(['amount_cents' => 2500]);

        $this->send($this->event('evt_1', 'payment.succeeded', $contribution))
            ->assertOk();

        $contribution->refresh();
        $this->assertSame(ContributionStatus::Paid, $contribution->status);
        $this->assertNotNull($contribution->paid_at);
    }

    public function test_bad_signature_is_rejected_with_401_before_anything_is_stored(): void
    {
        Queue::fake();
        $contribution = Contribution::factory()->create();

        $this->send($this->event('evt_1', 'payment.succeeded', $contribution), 'wrong-secret')
            ->assertUnauthorized();

        $this->assertDatabaseCount('webhook_events', 0);
        Queue::assertNothingPushed();
        $this->assertSame(ContributionStatus::Pending, $contribution->refresh()->status);
    }

    public function test_duplicate_event_is_processed_only_once(): void
    {
        Queue::fake();
        $contribution = Contribution::factory()->create();
        $payload = $this->event('evt_dup', 'payment.succeeded', $contribution);

        $this->send($payload)->assertOk();
        $this->send($payload)->assertOk(); // provider retry: still 200, so it stops retrying

        $this->assertDatabaseCount('webhook_events', 1);
        Queue::assertPushed(ProcessPaymentEvent::class, 1);
    }

    public function test_refund_before_success_ends_refunded(): void
    {
        $contribution = Contribution::factory()->create();

        $this->send($this->event('evt_refund', 'payment.refunded', $contribution))->assertOk();
        $this->send($this->event('evt_success', 'payment.succeeded', $contribution))->assertOk();

        $contribution->refresh();
        $this->assertSame(ContributionStatus::Refunded, $contribution->status);
        $this->assertNotNull($contribution->refunded_at);
    }

    // ---------------------------------------------------------------
    // Signature details
    // ---------------------------------------------------------------

    public function test_missing_signature_is_rejected(): void
    {
        $contribution = Contribution::factory()->create();

        $this->send($this->event('evt_1', 'payment.succeeded', $contribution), null)
            ->assertUnauthorized();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_signature_is_checked_against_the_raw_body(): void
    {
        $contribution = Contribution::factory()->create();
        $payload = $this->event('evt_1', 'payment.succeeded', $contribution);

        // Signed compact JSON, but the body sent has extra whitespace: same data,
        // different bytes. Re-encoding the parsed JSON would wrongly accept this.
        $signedBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $sentBody = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

        $this->sendRaw($sentBody, hash_hmac('sha256', $signedBody, self::SECRET))
            ->assertUnauthorized();

        // The same pretty body with a signature over its own bytes is accepted.
        $this->sendRaw($sentBody, hash_hmac('sha256', $sentBody, self::SECRET))
            ->assertOk();
    }

    public function test_empty_configured_secret_rejects_everything(): void
    {
        config(['services.payments.webhook_secret' => '']);
        $contribution = Contribution::factory()->create();
        $body = json_encode($this->event('evt_1', 'payment.succeeded', $contribution), JSON_THROW_ON_ERROR);

        // An attacker who knows the secret is empty could sign with ''.
        $this->sendRaw($body, hash_hmac('sha256', $body, ''))->assertUnauthorized();
    }

    public function test_placeholder_secret_from_env_example_rejects_everything(): void
    {
        // .env.example is public: a server still using its dummy value must not accept anything.
        $dummy = 'change-me-dummy-webhook-secret';
        config(['services.payments.webhook_secret' => $dummy]);
        $contribution = Contribution::factory()->create();
        $body = json_encode($this->event('evt_1', 'payment.succeeded', $contribution), JSON_THROW_ON_ERROR);

        $this->sendRaw($body, hash_hmac('sha256', $body, $dummy))->assertUnauthorized();
        $this->assertSame(0, WebhookEvent::count());
    }

    // ---------------------------------------------------------------
    // Processing rules
    // ---------------------------------------------------------------

    public function test_processing_happens_in_a_queued_job(): void
    {
        Queue::fake();
        $contribution = Contribution::factory()->create();

        $this->send($this->event('evt_1', 'payment.succeeded', $contribution))->assertOk();

        Queue::assertPushed(ProcessPaymentEvent::class);
        // Nothing applied yet: the controller only stores and queues.
        $this->assertSame(ContributionStatus::Pending, $contribution->refresh()->status);
    }

    public function test_success_then_refund_ends_refunded(): void
    {
        $contribution = Contribution::factory()->create();

        $this->send($this->event('evt_s', 'payment.succeeded', $contribution))->assertOk();
        $this->send($this->event('evt_r', 'payment.refunded', $contribution))->assertOk();

        $this->assertSame(ContributionStatus::Refunded, $contribution->refresh()->status);
    }

    public function test_duplicate_success_after_refund_does_not_reopen(): void
    {
        $contribution = Contribution::factory()->create();

        $this->send($this->event('evt_s', 'payment.succeeded', $contribution))->assertOk();
        $this->send($this->event('evt_r', 'payment.refunded', $contribution))->assertOk();
        $this->send($this->event('evt_s2', 'payment.succeeded', $contribution))->assertOk();

        $this->assertSame(ContributionStatus::Refunded, $contribution->refresh()->status);
    }

    public function test_running_the_same_job_twice_applies_it_once(): void
    {
        Queue::fake();
        $contribution = Contribution::factory()->create();
        $this->send($this->event('evt_1', 'payment.succeeded', $contribution))->assertOk();

        /** @var ProcessPaymentEvent $job */
        $job = Queue::pushed(ProcessPaymentEvent::class)->first();
        $job->handle(app(PaymentService::class));
        $paidAt = $contribution->refresh()->paid_at;

        $this->travel(5)->minutes();
        $job->handle(app(PaymentService::class)); // e.g. a queue retry

        $this->assertEquals($paidAt, $contribution->refresh()->paid_at);
    }

    public function test_amount_mismatch_does_not_mark_paid(): void
    {
        $contribution = Contribution::factory()->create(['amount_cents' => 2500]);

        $this->send($this->event('evt_1', 'payment.succeeded', $contribution, 1))->assertOk();

        $this->assertSame(ContributionStatus::Pending, $contribution->refresh()->status);
        $this->assertDatabaseHas('webhook_events', ['event_id' => 'evt_1', 'outcome' => 'amount_mismatch']);
    }

    public function test_unknown_contribution_is_recorded_and_ignored(): void
    {
        $payload = [
            'id' => 'evt_1',
            'type' => 'payment.succeeded',
            'created' => 1765400000,
            'data' => ['contribution_id' => 'c_does_not_exist', 'amount_cents' => 100],
        ];

        $this->send($payload)->assertOk();

        $this->assertDatabaseHas('webhook_events', ['event_id' => 'evt_1', 'outcome' => 'unknown_contribution']);
    }

    // ---------------------------------------------------------------
    // Input validation and abuse
    // ---------------------------------------------------------------

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidPayloads(): array
    {
        $valid = [
            'id' => 'evt_1',
            'type' => 'payment.succeeded',
            'created' => 1765400000,
            'data' => ['contribution_id' => 'c_1', 'amount_cents' => 100],
        ];

        return [
            'missing id' => [array_diff_key($valid, ['id' => true])],
            'unknown type' => [array_replace($valid, ['type' => 'payment.stolen'])],
            'float amount' => [array_replace_recursive($valid, ['data' => ['amount_cents' => 1.5]])],
            'negative amount' => [array_replace_recursive($valid, ['data' => ['amount_cents' => -100]])],
            'string amount' => [array_replace_recursive($valid, ['data' => ['amount_cents' => '100']])],
            'missing contribution' => [array_replace($valid, ['data' => ['amount_cents' => 100]])],
            'id too long' => [array_replace($valid, ['id' => str_repeat('x', 300)])],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_signed_but_invalid_payload_is_rejected(array $payload): void
    {
        $this->send($payload)->assertUnprocessable();

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_endpoint_is_rate_limited(): void
    {
        $contribution = Contribution::factory()->create();

        for ($i = 0; $i < 60; $i++) {
            $this->send($this->event("evt_{$i}", 'payment.succeeded', $contribution))->assertOk();
        }

        $this->send($this->event('evt_over', 'payment.succeeded', $contribution))->assertTooManyRequests();
    }

    public function test_logs_never_contain_the_payload_or_signature(): void
    {
        $contribution = Contribution::factory()->create(['amount_cents' => 4321]);
        $logged = [];
        Log::listen(function ($message) use (&$logged) {
            $logged[] = $message->message.' '.json_encode($message->context);
        });

        $payload = $this->event('evt_1', 'payment.succeeded', $contribution);
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, self::SECRET);
        $this->sendRaw($body, $signature)->assertOk();
        $this->send($payload, 'bad-secret')->assertUnauthorized();

        $all = implode("\n", $logged);
        $this->assertStringNotContainsString($signature, $all);
        $this->assertStringNotContainsString(self::SECRET, $all);
        $this->assertStringNotContainsString('4321', $all);
        $this->assertStringNotContainsString($contribution->user->email, $all);
    }
}
