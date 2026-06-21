<?php

namespace Alifaraun\Wallet\Tests;

use Alifaraun\Wallet\Tests\Fixtures\TestHolder;
use Alifaraun\Wallet\WalletManager;
use Alifaraun\Wallet\WalletServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [WalletServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('app.timezone', 'UTC');

        // The package ships no hardcoded default currency; host apps (and the
        // suite) must set one. Tests that need a different default override this.
        $app['config']->set('wallet.default_currency', 'USD');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations/core');
        $this->loadMigrationsFrom(__DIR__.'/Fixtures/migrations');
    }

    protected function makeHolder(?string $name = 'Acme'): TestHolder
    {
        return TestHolder::create(['name' => $name]);
    }

    protected function manager(): WalletManager
    {
        return $this->app->make(WalletManager::class);
    }
}
