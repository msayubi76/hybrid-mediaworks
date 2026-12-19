<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects any webhook whose X-Signature is not hex(HMAC-SHA256(raw_body, secret)).
 * Runs before validation, storage or dispatch: an unsigned request touches nothing.
 */
class VerifyWebhookSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.payments.webhook_secret');

        // Fail closed: with an empty secret, or the public placeholder from
        // .env.example, anyone could compute a valid signature.
        if ($secret === '' || str_starts_with($secret, 'change-me')) {
            Log::error('Payment webhook rejected: WEBHOOK_SECRET is not configured');

            return $this->reject();
        }

        // Raw bytes exactly as received, never re-encoded JSON.
        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        $provided = $request->header('X-Signature');

        // hash_equals: constant-time comparison, no timing leak.
        if (! is_string($provided) || ! hash_equals($expected, $provided)) {
            Log::warning('Payment webhook rejected: invalid signature', ['ip' => $request->ip()]);

            return $this->reject();
        }

        return $next($request);
    }

    private function reject(): Response
    {
        return response()->json(['message' => 'Invalid signature.'], Response::HTTP_UNAUTHORIZED);
    }
}
