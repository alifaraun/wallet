<?php

namespace Alifaraun\Wallet;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Contracts\DailyUsageTracker;
use Alifaraun\Wallet\Contracts\LimitResolver;
use Alifaraun\Wallet\Repositories\ConfigCurrencyRepository;
use Alifaraun\Wallet\Support\CounterTableUsage;
use Alifaraun\Wallet\Support\DefaultLimitResolver;
use Illuminate\Support\ServiceProvider;

class WalletServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wallet.php', 'wallet');

        $this->app->singleton(CurrencyRepository::class, function ($app) {
            $class = config('wallet.currency_repository', ConfigCurrencyRepository::class);

            return $app->make($class);
        });

        $this->app->singleton(LimitResolver::class, function ($app) {
            $class = config('wallet.limit_resolver', DefaultLimitResolver::class);

            return $app->make($class);
        });

        $this->app->singleton(DailyUsageTracker::class, function ($app) {
            $class = config('wallet.daily_usage', CounterTableUsage::class);

            return $app->make($class);
        });

        $this->app->singleton(WalletManager::class, function ($app) {
            return new WalletManager($app->make(CurrencyRepository::class), $app->make(LimitResolver::class), $app->make(DailyUsageTracker::class));
        });

        $this->app->alias(WalletManager::class, 'wallet');
    }

    public function boot(): void
    {
        $coreMigrations = __DIR__.'/../database/migrations/core';
        $optionalCurrencyMigrations = __DIR__.'/../database/migrations/optional';

        $this->loadMigrationsFrom($coreMigrations);

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/wallet.php' => $this->app->configPath('wallet.php'),
            ], 'wallet-config');

            $this->publishes([
                $coreMigrations => $this->app->databasePath('migrations'),
            ], 'wallet-migrations');

            $this->publishes([
                $optionalCurrencyMigrations => $this->app->databasePath('migrations'),
            ], 'wallet-currency-migrations');
        }
    }
}
