<?php

namespace Alifaraun\Wallet\Models;

use Alifaraun\Wallet\Casts\MoneyCast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Debit-only limit rule. Bounds are positive magnitudes. Read for the resolver
 * in raw minor units via minor(); exposed to humans as major-unit floats via the
 * MoneyCast.
 *
 * @property int $id
 * @property string|null $holder_type
 * @property int|null $wallet_id
 * @property string $currency
 * @property string|null $type
 * @property float|null $min_amount
 * @property float|null $max_amount
 * @property float|null $daily_min_amount
 * @property float|null $daily_max_amount
 * @property int $priority
 * @property bool $is_active
 */
class WalletLimit extends Model
{
    protected $fillable = [
        'holder_type', 'wallet_id', 'currency', 'type',
        'min_amount', 'max_amount', 'daily_min_amount', 'daily_max_amount',
        'priority', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_amount' => MoneyCast::class,
            'max_amount' => MoneyCast::class,
            'daily_min_amount' => MoneyCast::class,
            'daily_max_amount' => MoneyCast::class,
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(config('wallet.models.wallet', Wallet::class));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Raw minor-unit value of a bound column (null = unlimited for that bound).
     */
    public function minor(string $key): ?int
    {
        $value = $this->attributes[$key] ?? null;

        return $value === null ? null : (int) $value;
    }
}
