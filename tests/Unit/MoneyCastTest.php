<?php

namespace Alifaraun\Wallet\Tests\Unit;

use Alifaraun\Wallet\Exceptions\InvalidAmountException;
use Alifaraun\Wallet\Exceptions\MissingCurrencyContextException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Support\Money;
use Alifaraun\Wallet\Tests\TestCase;

class MoneyCastTest extends TestCase
{
    public function test_usd_round_trips_through_minor_units(): void
    {
        $this->assertSame(1250, Money::toMinor(12.50, 'USD'));
        $this->assertSame(12.5, Money::toMajor(1250, 'USD'));
    }

    public function test_accepts_string_amounts_to_avoid_float_input(): void
    {
        $this->assertSame(1250, Money::toMinor('12.50', 'USD'));
    }

    public function test_rounds_rather_than_truncates(): void
    {
        // 0.1 + 0.2 = 0.30000000000000004 in float; must round to 30 cents.
        $this->assertSame(30, Money::toMinor(0.1 + 0.2, 'USD'));
    }

    public function test_three_decimal_currency_is_exact(): void
    {
        // LYD has 3 decimals.
        $this->assertSame(12345, Money::toMinor(12.345, 'LYD'));
        $this->assertSame(12.345, Money::toMajor(12345, 'LYD'));
    }

    public function test_amount_beyond_integer_range_is_rejected(): void
    {
        // Would overflow the BIGINT/PHP int range when scaled to minor units;
        // must throw rather than silently wrap or zero out.
        $this->expectException(InvalidAmountException::class);
        Money::toMinor(1e30, 'USD');
    }

    public function test_zero_decimal_currency_is_exact(): void
    {
        // A 0-decimal currency: minor unit == major unit.
        config()->set('wallet.currencies.JPY', ['decimals' => 0, 'symbol' => '¥']);

        $this->assertSame(1500, Money::toMinor(1500, 'JPY'));
        $this->assertSame(1500.0, Money::toMajor(1500, 'JPY'));
    }

    public function test_cast_round_trips_on_a_model_attribute(): void
    {
        $holder = $this->makeHolder();
        $wallet = $this->manager()->createWallet($holder, 'USD');

        $txn = $this->manager()->credit($wallet, 12.50);

        // Stored as integer minor units, read back as major-unit float.
        $this->assertSame(1250, (int) $txn->getRawOriginal('amount'));
        $this->assertSame(12.5, $txn->amount);
    }

    public function test_money_cast_throws_when_currency_is_missing_on_read(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 12.50);

        $partial = Wallet::query()->select(['id', 'balance'])->findOrFail($wallet->getKey());

        $this->expectException(MissingCurrencyContextException::class);
        $unused = $partial->balance;
    }

    public function test_money_cast_throws_when_currency_is_missing_on_write(): void
    {
        $wallet = new Wallet;

        $this->expectException(MissingCurrencyContextException::class);

        $wallet->balance = 12.50;
    }
}
