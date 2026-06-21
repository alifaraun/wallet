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
            // RESTRICT, not CASCADE: a DB-level cascade bypasses the model's
            // immutability guard and would silently destroy the ledger when a
            // wallet is deleted. Deactivate wallets (is_active = false) instead of
            // deleting them; a deliberate hard-delete must clear history first.
            $table->foreignId('wallet_id')->constrained('wallets')->restrictOnDelete();
            $table->string('currency', 10);
            $table->bigInteger('amount');
            $table->bigInteger('fee')->default(0);
            $table->bigInteger('net_amount');
            $table->bigInteger('balance_before');
            $table->bigInteger('balance_after');
            $table->string('type', 50);
            $table->boolean('debit');
            $table->string('description')->nullable();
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
