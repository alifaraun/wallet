<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->string('ref')->unique();
            $table->string('name')->nullable();
            $table->morphs('holder');
            $table->string('currency', 10);
            $table->bigInteger('balance')->default(0);
            $table->bigInteger('min_balance')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('extra')->nullable();
            $table->timestamps();

            $table->unique(['holder_type', 'holder_id', 'currency'], 'wallets_holder_currency_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
