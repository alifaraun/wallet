<?php

namespace Alifaraun\Wallet\Models;

use Alifaraun\Wallet\Casts\MoneyCast;
use Alifaraun\Wallet\Exceptions\DuplicateWalletLimitException;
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
 * @property float|null $min_amount
 * @property float|null $max_amount
 * @property float|null $daily_max_amount
 * @property bool $is_active
 */
class WalletLimit extends Model
{
    protected $fillable = [
        'holder_type', 'wallet_id', 'currency',
        'min_amount', 'max_amount', 'daily_max_amount',
        'is_active',
    ];

    // Mirrors the migration's column default so an unsaved instance reflects it
    // too — otherwise a fresh instance would see `is_active` as null (falsy)
    // before the DB default applies at INSERT.
    protected $attributes = [
        'is_active' => true,
    ];

    protected $casts = [
        'min_amount' => MoneyCast::class,
        'max_amount' => MoneyCast::class,
        'daily_max_amount' => MoneyCast::class,
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(fn (WalletLimit $limit) => $limit->guardAgainstDuplicateScope());
        static::updating(fn (WalletLimit $limit) => $limit->guardAgainstDuplicateScope());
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

    /**
     * At most one row may ever exist per (wallet_id, holder_type, currency)
     * scope — active or not. To change a rule, update the existing row (and
     * toggle is_active on it) rather than creating another one alongside it;
     * the resolver only ever needs one row per scope, so a second one would
     * just be dead data. No unique DB index backs this: NULL is never
     * distinct-comparable to itself in a unique constraint, so the
     * global/holder-type tiers (wallet_id null) can't be constrained that way
     * without replacing NULL with sentinel values. Acceptable here because
     * wallet_limits rows are low-frequency admin writes, not the contended
     * wallet ledger.
     */
    protected function guardAgainstDuplicateScope(): void
    {
        $duplicate = static::query()
            ->where('currency', $this->currency)
            ->where(fn ($q) => $this->wallet_id === null ? $q->whereNull('wallet_id') : $q->where('wallet_id', $this->wallet_id))
            ->where(fn ($q) => $this->holder_type === null ? $q->whereNull('holder_type') : $q->where('holder_type', $this->holder_type))
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
            ->exists();

        if ($duplicate) {
            throw DuplicateWalletLimitException::for($this);
        }
    }
}
