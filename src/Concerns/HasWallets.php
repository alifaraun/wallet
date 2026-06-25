<?php

namespace Alifaraun\Wallet\Concerns;

use Alifaraun\Wallet\Enums\LowBalanceMode;
use Alifaraun\Wallet\Exceptions\WalletNotFoundException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\WalletManager;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Add to any Eloquent model to make it a wallet holder. Pair with the
 * Alifaraun\Wallet\Contracts\WalletHolder interface.
 */
trait HasWallets
{
    /**
     * @return MorphMany<Wallet, $this>
     */
    public function wallets(): MorphMany
    {
        /** @var class-string<Wallet> $model */
        $model = config('wallet.models.wallet', Wallet::class);

        return $this->morphMany($model, 'holder');
    }

    /**
     * Fetch this holder's wallet for a currency, or null. Defaults to
     * config('wallet.default_currency') when no currency is given.
     */
    public function wallet(?string $currency = null): ?Wallet
    {
        $currency = WalletManager::resolveCurrency($currency);

        /** @var Wallet|null $wallet */
        $wallet = $this->wallets()->where('currency', $currency)->first();

        return $wallet;
    }

    /**
     * Fetch this holder's wallet for a currency, or throw WalletNotFoundException.
     */
    public function walletOrFail(?string $currency = null): Wallet
    {
        return $this->wallet($currency) ?? throw WalletNotFoundException::for($this, $currency);
    }

    /**
     * Fetch or create this holder's wallet for a currency (idempotent). Defaults
     * to config('wallet.default_currency') when no currency is given.
     */
    public function walletOrCreate(?string $currency = null, ?string $name = null, float $minBalance = 0.0, array $extra = [], int|float|string|null $lowBalanceThreshold = null, string|LowBalanceMode|null $lowBalanceMode = null): Wallet
    {
        return app(WalletManager::class)->createWallet($this, $currency, $name, $minBalance, extra: $extra, lowBalanceThreshold: $lowBalanceThreshold, lowBalanceMode: $lowBalanceMode);
    }
}
