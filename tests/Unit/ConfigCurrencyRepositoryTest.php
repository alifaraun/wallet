<?php

namespace Alifaraun\Wallet\Tests\Unit;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Exceptions\UnknownCurrencyException;
use Alifaraun\Wallet\Repositories\ConfigCurrencyRepository;
use Alifaraun\Wallet\Tests\TestCase;

class ConfigCurrencyRepositoryTest extends TestCase
{
    private function repo(): CurrencyRepository
    {
        return $this->app->make(ConfigCurrencyRepository::class);
    }

    public function test_exists_is_case_insensitive(): void
    {
        $this->assertTrue($this->repo()->exists('USD'));
        $this->assertTrue($this->repo()->exists('usd'));
        $this->assertFalse($this->repo()->exists('XXX'));
    }

    public function test_returns_configured_decimals_and_symbol(): void
    {
        config()->set('wallet.currencies.JPY', ['decimals' => 0, 'symbol' => '¥']);

        $this->assertSame(2, $this->repo()->decimals('USD'));
        $this->assertSame(3, $this->repo()->decimals('LYD'));
        $this->assertSame(0, $this->repo()->decimals('JPY'));
        $this->assertSame('$', $this->repo()->symbol('USD'));
    }

    public function test_throws_for_unknown_currency(): void
    {
        $this->expectException(UnknownCurrencyException::class);

        $this->repo()->decimals('XXX');
    }

    public function test_throws_when_decimals_is_missing_from_a_currency_entry(): void
    {
        // A known code with a malformed entry must fail loudly, not silently
        // resolve to 0 decimals and corrupt amounts.
        config()->set('wallet.currencies.BAD', ['symbol' => 'B']);

        $this->expectException(\RuntimeException::class);
        $this->repo()->decimals('BAD');
    }

    public function test_throws_when_decimals_is_negative(): void
    {
        config()->set('wallet.currencies.NEG', ['decimals' => -1, 'symbol' => 'N']);

        $this->expectException(\RuntimeException::class);
        $this->repo()->decimals('NEG');
    }
}
