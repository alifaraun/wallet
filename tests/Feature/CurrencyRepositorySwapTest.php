<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Tests\Fixtures\CustomCurrencyRepository;
use Alifaraun\Wallet\Tests\TestCase;

class CurrencyRepositorySwapTest extends TestCase
{
    public function test_a_custom_repository_can_be_bound_without_the_package_currencies_table(): void
    {
        $this->app->instance(CurrencyRepository::class, new CustomCurrencyRepository);

        $holder = $this->makeHolder();
        // KWD has 3 decimals in the custom repo (not in the package's config defaults).
        $wallet = $this->manager()->createWallet($holder, 'KWD');

        $txn = $this->manager()->credit($wallet, 12.345);

        $this->assertSame(12345, (int) $txn->getRawOriginal('amount')); // 3 decimals -> 12345 minor units
        $this->assertSame(12.345, $txn->amount);
    }
}
