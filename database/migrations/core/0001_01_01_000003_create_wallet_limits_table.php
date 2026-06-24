<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_limits', function (Blueprint $table) {
            $table->id();
            $table->string('holder_type')->nullable();
            $table->foreignId('wallet_id')->nullable()->constrained('wallets')->cascadeOnDelete();
            $table->string('currency', 10);
            $table->bigInteger('min_amount')->nullable();
            $table->bigInteger('max_amount')->nullable();
            $table->bigInteger('daily_max_amount')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['wallet_id', 'currency']);
            $table->index(['holder_type', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_limits');
    }
};
