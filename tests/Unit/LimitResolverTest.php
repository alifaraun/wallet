<?php

namespace Alifaraun\Wallet\Tests\Unit;

use Alifaraun\Wallet\Contracts\LimitResolver;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletLimit;
use Alifaraun\Wallet\Tests\Fixtures\TestHolder;
use Alifaraun\Wallet\Tests\TestCase;

class LimitResolverTest extends TestCase
{
    private function wallet(): Wallet
    {
        return $this->manager()->createWallet($this->makeHolder(), 'USD');
    }

    private function resolve(Wallet $wallet)
    {
        return $this->app->make(LimitResolver::class)->resolve($wallet, 'USD');
    }

    public function test_no_rules_means_unlimited(): void
    {
        $res = $this->resolve($this->wallet());

        $this->assertNull($res->min);
        $this->assertNull($res->max);
        $this->assertNull($res->dailyMax);
    }

    public function test_global_rule_applies_when_no_more_specific(): void
    {
        WalletLimit::create([
            'currency' => 'USD',
            'max_amount' => 1000.00,
        ]);

        $res = $this->resolve($this->wallet());

        $this->assertSame(100000, $res->max); // 1000.00 USD in cents
    }

    public function test_wallet_specific_rule_overrides_holder_type_and_global(): void
    {
        $wallet = $this->wallet();

        WalletLimit::create(['currency' => 'USD', 'max_amount' => 1000.00]);
        WalletLimit::create(['holder_type' => TestHolder::class, 'currency' => 'USD', 'max_amount' => 2000.00]);
        WalletLimit::create(['wallet_id' => $wallet->getKey(), 'currency' => 'USD', 'max_amount' => 500.00]);

        $res = $this->resolve($wallet);

        $this->assertSame(50000, $res->max); // wallet-specific 500.00 wins
    }

    public function test_config_fallback_applies_when_no_db_rows(): void
    {
        config()->set('wallet.limits.debit.default_max', 750.00);

        $res = $this->resolve($this->wallet());

        $this->assertSame(75000, $res->max);
    }
}
