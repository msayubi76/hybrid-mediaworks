<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allocation_runs', function (Blueprint $table) {
            $table->id();
            // RESTRICT everywhere: a cascade would delete/update rows without firing the
            // insert-only triggers on MySQL.
            $table->foreignId('pool_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
            // 1, 2, 3... per pool. Unique: two runs can never claim the same place in a
            // pool's history, even if two admins create one at the same moment.
            $table->unsignedInteger('sequence');
            // The run this one corrects. Unique: a run is superseded at most once, so the
            // history is a single chain and "superseded" can be derived without an UPDATE.
            $table->foreignId('supersedes_id')->nullable()->unique()
                ->constrained('allocation_runs')->restrictOnDelete()->restrictOnUpdate();
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('total_cents');
            // Inputs used for this run (total, members, weights), so it can be reproduced.
            $table->json('snapshot');
            $table->foreignId('created_by_user_id')->nullable()
                ->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            // Insert-only: no updated_at.
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['pool_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allocation_runs');
    }
};
