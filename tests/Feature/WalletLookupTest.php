<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\MissingDefaultCurrencyException;
use Alifaraun\Wallet\Exceptions\UnknownCurrencyException;
use Alifaraun\Wallet\Exceptions\WalletNotFoundException;
use Alifaraun\Wallet\Tests\TestCase;

class WalletLookupTest extends TestCase
{
    public function test_wallet_or_fail_returns_the_wallet_when_present(): void
    {
        $holder = $this->makeHolder();
        $created = $this->manager()->createWallet($holder, 'USD');

        $this->assertSame($created->getKey(), $holder->walletOrFail('usd')->getKey());
    }

    public function test_wallet_or_fail_throws_when_missing(): void
    {
        $holder = $this->makeHolder();

        try {
            $holder->walletOrFail('USD');
            $this->fail('Expected WalletNotFoundException');
        } catch (WalletNotFoundException $e) {
            $this->assertSame('USD', $e->getCurrency());
            $this->assertSame($holder->getKey(), $e->getHolder()?->getKey());
        }
    }

    public function test_creating_a_wallet_with_an_unknown_currency_throws(): void
    {
        try {
            $this->manager()->createWallet($this->makeHolder(), 'XXX');
            $this->fail('Expected UnknownCurrencyException');
        } catch (UnknownCurrencyException $e) {
            $this->assertSame('XXX', $e->getCurrencyCode());
        }
    }

    public function test_currency_defaults_to_config_default_currency(): void
    {
        config()->set('wallet.default_currency', 'EUR');
        $holder = $this->makeHolder();

        $created = $holder->walletOrCreate();             // no currency
        $this->assertSame('EUR', $created->currency);

        $this->assertSame($created->getKey(), $holder->wallet()->getKey());       // no currency
        $this->assertSame($created->getKey(), $holder->walletOrFail()->getKey()); // no currency
    }

    public function test_omitting_currency_without_a_configured_default_throws(): void
    {
        config()->set('wallet.default_currency', null);
        $holder = $this->makeHolder();

        $this->expectException(MissingDefaultCurrencyException::class);

        $holder->walletOrCreate(); // no currency, no default configured
    }
}
