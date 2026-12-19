<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            // Idempotency key. The unique index (not a PHP check) guarantees a provider
            // event is stored, and therefore processed, at most once, even when two
            // deliveries of the same event arrive at the same moment.
            $table->string('event_id')->unique();
            $table->string('type', 32);
            $table->string('contribution_reference', 64);
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedBigInteger('provider_created');
            // Only the fields we need are stored: never the raw payload.
            $table->timestamp('processed_at')->nullable();
            $table->string('outcome', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
