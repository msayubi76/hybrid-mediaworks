<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentEventType;
use App\Enums\WebhookEventOutcome;
use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    /**
     * Deliberately empty: rows are written only by App\Services\Payments\PaymentService.
     *
     * @var list<string>
     */
    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'type' => PaymentEventType::class,
            'amount_cents' => 'integer',
            'provider_created' => 'integer',
            'processed_at' => 'datetime',
            'outcome' => WebhookEventOutcome::class,
        ];
    }
}
