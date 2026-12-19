<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PaymentEventType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates the webhook body. Runs only after the signature was verified.
 */
class PaymentWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Authenticity is established by VerifyWebhookSignature.
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::enum(PaymentEventType::class)],
            'created' => ['required', 'integer:strict', 'min:0'],
            'data' => ['required', 'array'],
            'data.contribution_id' => ['required', 'string', 'max:64'],
            // strict: a real JSON integer, not "100" or 100.0.
            'data.amount_cents' => ['required', 'integer:strict', 'min:1'],
        ];
    }
}
