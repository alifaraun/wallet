<?php

namespace Alifaraun\Wallet\Models;

use Alifaraun\Wallet\Casts\MoneyCast;
use Alifaraun\Wallet\Enums\TransactionType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property int $wallet_id
 * @property string $currency
 * @property float $amount
 * @property float $fee
 * @property float $net_amount
 * @property float $balance_before
 * @property float $balance_after
 * @property string $type
 * @property bool $debit
 * @property string|null $description
 * @property string $reference
 * @property array<string, mixed>|null $extra
 */
class WalletTransaction extends Model
{
    protected $fillable = [
        'wallet_id', 'currency', 'amount', 'fee', 'net_amount', 'balance_before', 'balance_after',
        'type', 'debit', 'description', 'reference', 'extra',
        'operation_type', 'operation_id', 'causer_type', 'causer_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => MoneyCast::class,
            'fee' => MoneyCast::class,
            'net_amount' => MoneyCast::class,
            'balance_before' => MoneyCast::class,
            'balance_after' => MoneyCast::class,
            'debit' => 'boolean',
            'extra' => 'array',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(config('wallet.models.wallet', Wallet::class));
    }

    public function operation(): MorphTo
    {
        return $this->morphTo();
    }

    public function causer(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Exclude transactions that have been reversed.
     */
    public function scopeNotReversed(Builder $query): Builder
    {
        $table = $this->getTable();
        $morphClass = $this->getMorphClass();
        $reverseType = TransactionType::REVERSE->value;

        $query->leftJoin("{$table} as reversals", function ($join) use ($table, $morphClass, $reverseType) {
            $join->on("{$table}.id", '=', 'reversals.operation_id')
                ->where('reversals.operation_type', '=', $morphClass)
                ->where('reversals.type', '=', $reverseType);
        })->whereNull('reversals.id');

        if (empty($query->getQuery()->columns)) {
            $query->select("{$table}.*");
        }

        return $query;
    }

    public function scopeForWallet(Builder $query, Wallet|int $wallet): Builder
    {
        return $query->where('wallet_id', $wallet instanceof Wallet ? $wallet->getKey() : $wallet);
    }

    /**
     * Set money columns directly in raw minor units, bypassing the major-unit
     * cast (the manager already knows the values in minor units).
     *
     * @param  array<string, int>  $values
     */
    public function setMoneyMinor(array $values): static
    {
        foreach ($values as $key => $val) {
            $this->attributes[$key] = $val;
            unset($this->classCastCache[$key]);
        }

        return $this;
    }
}
