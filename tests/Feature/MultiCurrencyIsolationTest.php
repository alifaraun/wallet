<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Tests\TestCase;

class MultiCurrencyIsolationTest extends TestCase
{
    public function test_same_holder_has_independent_balances_per_currency(): void
    {
        $holder = $this->makeHolder();
        $usd = $this->manager()->createWallet($holder, 'USD');
        $eur = $this->manager()->createWallet($holder, 'EUR');

        $this->manager()->credit($usd, 100.00);
        $this->manager()->credit($eur, 40.00);

        $usd->refresh();
        $eur->refresh();
        $this->assertSame(100.0, $usd->balance);
        $this->assertSame(40.0, $eur->balance);
        $this->assertSame(2, $holder->wallets()->count());
    }

    public function test_currency_code_is_normalized_to_uppercase(): void
    {
        $holder = $this->makeHolder();
        $a = $this->manager()->createWallet($holder, 'usd');
        $b = $this->manager()->createWallet($holder, 'USD');

        $this->assertSame($a->getKey(), $b->getKey()); // same wallet
        $this->assertSame('USD', $a->currency);
        $this->assertSame(1, Wallet::count());
    }

    public function test_holder_trait_lookup_resolves_case_insensitively(): void
    {
        $holder = $this->makeHolder();
        $this->manager()->createWallet($holder, 'USD');

        $this->assertNotNull($holder->wallet('usd'));
    }
}
