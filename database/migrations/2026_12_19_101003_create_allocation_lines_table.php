<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allocation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('allocation_run_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
            $table->foreignId('member_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedBigInteger('amount_cents');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['allocation_run_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allocation_lines');
    }
};
