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
            $table->foreignId('wallet_id')->constrained('wallets')->cascadeOnDelete();
            $table->date('usage_date');
            $table->string('direction', 6); // 'credit' | 'debit'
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
