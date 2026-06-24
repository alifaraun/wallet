<?php

namespace Alifaraun\Wallet\Models;

use Alifaraun\Wallet\Casts\MoneyCast;
use Alifaraun\Wallet\Enums\LowBalanceMode;
use Alifaraun\Wallet\Exceptions\InsufficientBalanceException;
use Alifaraun\Wallet\Exceptions\WalletNotActiveException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property int $id
 * @property string $ref
 * @property string|null $name
 * @property string $holder_type
 * @property int $holder_id
 * @property string $currency
 * @property float $balance
 * @property float $min_balance
 * @property float|null $low_balance_threshold
 * @property LowBalanceMode|null $low_balance_mode
 * @property bool $is_active
 * @property array<string, mixed>|null $extra
 */
class Wallet extends Model
{
    // Deliberately excludes ref, currency, holder_type, holder_id and balance:
    // those are set once by the WalletManager via forceFill() and must never be
    // mass-assignable from request input (repointing a wallet's holder, or
    // changing its currency, would reinterpret the stored minor-unit integer at
    // a different precision and silently corrupt the balance; ref is the
    // wallet's stable identity key). The rest are editable post-creation via
    // $wallet->update([...]).
    protected $fillable = [
        'name', 'min_balance', 'low_balance_threshold', 'low_balance_mode', 'is_active', 'extra',
    ];

    protected $casts = [
        'balance' => MoneyCast::class,
        'min_balance' => MoneyCast::class,
        'low_balance_threshold' => MoneyCast::class,
        'low_balance_mode' => LowBalanceMode::class,
        'is_active' => 'boolean',
        'extra' => 'array',
    ];

    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(config('wallet.models.transaction', WalletTransaction::class));
    }

    public function limits(): HasMany
    {
        return $this->hasMany(config('wallet.models.limit', WalletLimit::class));
    }

    public function dailyUsage(): HasMany
    {
        return $this->hasMany(config('wallet.models.daily_usage', WalletDailyUsage::class));
    }

    public function scopeCurrency(Builder $query, string $currency): Builder
    {
        return $query->where('currency', $currency);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /* ----------------------------------------------------------------------
     | Minor-unit accessors (raw integer storage, bypassing the float cast)
     | ---------------------------------------------------------------------- */

    public function balanceMinor(): int
    {
        return $this->readMinor('balance');
    }

    public function minBalanceMinor(): int
    {
        return $this->readMinor('min_balance');
    }

    public function setBalanceMinor(int $minor): static
    {
        return $this->writeMinor('balance', $minor);
    }

    public function setMinBalanceMinor(int $minor): static
    {
        return $this->writeMinor('min_balance', $minor);
    }

    /**
     * Raw minor-unit threshold, or null when the warning is disabled for this
     * wallet. Unlike balance/min_balance, null is a meaningful distinct value
     * here (not 0), so this doesn't go through readMinor()'s null->0 coercion.
     */
    public function lowBalanceThresholdMinor(): ?int
    {
        $value = $this->attributes['low_balance_threshold'] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function setLowBalanceThresholdMinor(?int $minor): static
    {
        $this->attributes['low_balance_threshold'] = $minor;
        unset($this->classCastCache['low_balance_threshold']);

        return $this;
    }

    /**
     * This wallet's effective warning mode: its own column, or
     * config('wallet.low_balance.default_mode') when unset.
     */
    public function lowBalanceMode(): LowBalanceMode
    {
        return $this->low_balance_mode
            ?? LowBalanceMode::tryFrom((string) config('wallet.low_balance.default_mode', LowBalanceMode::ONCE->value))
            ?? LowBalanceMode::ONCE;
    }

    /**
     * Read a money column as its raw stored minor-unit integer, bypassing the
     * major-unit MoneyCast (an absent/null column reads as 0).
     */
    protected function readMinor(string $key): int
    {
        return (int) ($this->attributes[$key] ?? 0);
    }

    /**
     * Write a raw minor-unit integer straight to a money column, clearing the
     * cast cache so a later major-unit read reflects the new value.
     */
    protected function writeMinor(string $key, int $minor): static
    {
        $this->attributes[$key] = $minor;
        unset($this->classCastCache[$key]);

        return $this;
    }

    /* ----------------------------------------------------------------------
     | Guards
     | ---------------------------------------------------------------------- */

    public function checkActive(): bool
    {
        if (!$this->is_active) {
            throw WalletNotActiveException::forWallet($this);
        }

        return true;
    }

    /**
     * Ensure applying a signed minor-unit amount keeps balance >= min_balance.
     */
    public function checkBalanceAvailable(int $signedMinor): bool
    {
        if (($this->balanceMinor() + $signedMinor) < $this->minBalanceMinor()) {
            throw InsufficientBalanceException::make($this, $signedMinor, $this->balanceMinor(), $this->minBalanceMinor());
        }

        return true;
    }
}
