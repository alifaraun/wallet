<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_daily_usage', function (Blueprint $table) {
            $table->id();
            // RESTRICT, not CASCADE: keep wallet deletion a deliberate act that
            // can't silently drop accrued usage rows behind the immutability guard.
            $table->foreignId('wallet_id')->constrained('wallets')->restrictOnDelete();
            $table->date('usage_date');
            $table->string('direction', 6);
            $table->bigInteger('total')->default(0);
            $table->timestamps();

            $table->unique(['wallet_id', 'usage_date', 'direction'], 'wallet_daily_usage_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_daily_usage');
    }
};
