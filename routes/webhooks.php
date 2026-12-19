<?php

declare(strict_types=1);

use App\Http\Controllers\PaymentWebhookController;
use App\Http\Middleware\VerifyWebhookSignature;
use Illuminate\Support\Facades\Route;

/*
| Machine-to-machine routes. Loaded outside the `web` group: no session, no
| cookies, no CSRF (the HMAC signature is the authentication).
| Order matters: rate limit first (cheap), then signature, then validation.
*/

Route::post('/webhooks/payments', PaymentWebhookController::class)
    ->middleware(['throttle:payment-webhooks', VerifyWebhookSignature::class])
    ->name('webhooks.payments');
