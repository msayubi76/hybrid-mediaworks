<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PaymentWebhookRequest;
use App\Services\Payments\PaymentEventData;
use App\Services\Payments\PaymentService;
use Illuminate\Http\JsonResponse;

class PaymentWebhookController extends Controller
{
    /**
     * Signature already verified by middleware. Store, queue, answer 200 fast.
     */
    public function __invoke(PaymentWebhookRequest $request, PaymentService $payments): JsonResponse
    {
        $payments->receiveWebhook(PaymentEventData::fromValidated($request->validated()));

        return response()->json(['received' => true]);
    }
}
