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
            $this->morphColumns($table, 'holder');
            $table->string('currency', 10);
            $table->bigInteger('balance')->default(0);
            $table->bigInteger('min_balance')->default(0);
            $table->bigInteger('low_balance_threshold')->nullable();
            $table->string('low_balance_mode', 10)->nullable();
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

    /**
     * Add polymorphic key columns whose id type matches config('wallet.morphs')
     * ('numeric' = unsignedBigInteger, or 'uuid' / 'ulid' for string keys).
     */
    private function morphColumns(Blueprint $table, string $name, bool $nullable = false): void
    {
        $method = match (config('wallet.morphs', 'numeric')) {
            'uuid' => $nullable ? 'nullableUuidMorphs' : 'uuidMorphs',
            'ulid' => $nullable ? 'nullableUlidMorphs' : 'ulidMorphs',
            default => $nullable ? 'nullableMorphs' : 'morphs',
        };

        $table->{$method}($name);
    }
};
