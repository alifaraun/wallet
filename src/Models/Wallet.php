<?php

namespace Alifaraun\Wallet\Models;

use Alifaraun\Wallet\Casts\MoneyCast;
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
 * @property bool $is_active
 * @property array<string, mixed>|null $extra
 */
class Wallet extends Model
{
    // Deliberately excludes currency, holder_type, holder_id, balance and
    // min_balance: those are set once by the WalletManager via forceFill() and
    // must never be mass-assignable from request input (repointing a wallet's
    // holder, or changing its currency, would reinterpret the stored minor-unit
    // integer at a different precision and silently corrupt the balance).
    protected $fillable = [
        'ref', 'name', 'is_active', 'extra',
    ];

    protected function casts(): array
    {
        return [
            'balance' => MoneyCast::class,
            'min_balance' => MoneyCast::class,
            'is_active' => 'boolean',
            'extra' => 'array',
        ];
    }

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
        return (int) ($this->attributes['balance'] ?? 0);
    }

    public function minBalanceMinor(): int
    {
        return (int) ($this->attributes['min_balance'] ?? 0);
    }

    public function setBalanceMinor(int $minor): static
    {
        $this->attributes['balance'] = $minor;
        unset($this->classCastCache['balance']);

        return $this;
    }

    public function setMinBalanceMinor(int $minor): static
    {
        $this->attributes['min_balance'] = $minor;
        unset($this->classCastCache['min_balance']);

        return $this;
    }

    /* ----------------------------------------------------------------------
     | Guards
     | ---------------------------------------------------------------------- */

    public function checkActive(): true
    {
        if (!$this->is_active) {
            throw WalletNotActiveException::forWallet($this);
        }

        return true;
    }

    /**
     * Ensure applying a signed minor-unit amount keeps balance >= min_balance.
     */
    public function checkBalanceAvailable(int $signedMinor): true
    {
        if (($this->balanceMinor() + $signedMinor) < $this->minBalanceMinor()) {
            throw InsufficientBalanceException::make($this, $signedMinor, $this->balanceMinor(), $this->minBalanceMinor());
        }

        return true;
    }
}
