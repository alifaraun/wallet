<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->cascadeOnDelete();
            $table->string('currency', 10);
            $table->bigInteger('amount');
            $table->bigInteger('fee')->default(0);
            $table->bigInteger('net_amount');
            $table->bigInteger('balance_before');
            $table->bigInteger('balance_after');
            $table->string('type', 50);
            $table->boolean('debit');
            $table->string('description')->nullable();
            // Idempotency key + stable public id. Caller-supplied when retrying an
            // operation, otherwise an auto-generated ULID (`txn_…`, ~30 chars).
            // Always non-null; unique per wallet.
            $table->string('reference', 64);
            $table->json('extra')->nullable();
            $table->nullableMorphs('operation');
            $table->nullableMorphs('causer');
            $table->timestamps();

            $table->unique(['wallet_id', 'reference'], 'wallet_txn_wallet_reference_unique');
            $table->index(['wallet_id', 'created_at']);
            $table->index(['wallet_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
