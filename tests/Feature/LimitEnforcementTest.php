<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\DailyLimitExceededException;
use Alifaraun\Wallet\Exceptions\InvalidOperationException;
use Alifaraun\Wallet\Exceptions\TransactionLimitExceededException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletLimit;
use Alifaraun\Wallet\Tests\TestCase;

class LimitEnforcementTest extends TestCase
{
    private function fundedWallet(float $amount = 100000): Wallet
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, $amount);

        return $wallet;
    }

    public function test_debit_per_transaction_max_breach_carries_rule_and_bound(): void
    {
        $wallet = $this->fundedWallet();
        $limit = WalletLimit::create([
            'wallet_id' => $wallet->getKey(),
            'currency' => 'USD',
            'type' => null,
            'max_amount' => 50.00,
        ]);

        try {
            $this->manager()->debit($wallet, 75.00);
            $this->fail('Expected TransactionLimitExceededException');
        } catch (TransactionLimitExceededException $e) {
            $this->assertSame('max', $e->getBreachedBound());
            $this->assertSame($limit->getKey(), $e->getLimit()?->getKey());
            $this->assertSame(75.0, $e->getAttemptedAmount());
        }
    }

    public function test_debit_fee_counts_toward_the_per_transaction_max(): void
    {
        $wallet = $this->fundedWallet();
        WalletLimit::create([
            'wallet_id' => $wallet->getKey(),
            'currency' => 'USD',
            'type' => null,
            'max_amount' => 50.00,
        ]);

        // amount 48 alone is under the 50 cap, but the fee makes the wallet move
        // 51 out — limits govern the net balance impact, so this is a breach.
        $this->expectException(TransactionLimitExceededException::class);
        $this->manager()->debit($wallet, 48.00, fee: 3.00);
    }

    public function test_cumulative_daily_debits_breach_daily_max(): void
    {
        $wallet = $this->fundedWallet();
        WalletLimit::create([
            'wallet_id' => $wallet->getKey(),
            'currency' => 'USD',
            'type' => null,
            'daily_max_amount' => 100.00,
        ]);

        $this->manager()->debit($wallet, 60.00); // ok, today total 60
        $this->manager()->debit($wallet, 30.00); // ok, today total 90

        $this->expectException(DailyLimitExceededException::class);
        $this->manager()->debit($wallet, 20.00); // would be 110 > 100
    }

    public function test_credit_limit_comes_from_config_with_null_rule(): void
    {
        config()->set('wallet.limits.credit.USD', ['min' => null, 'max' => 500.00, 'daily_min' => null, 'daily_max' => null]);
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        try {
            $this->manager()->credit($wallet, 600.00);
            $this->fail('Expected TransactionLimitExceededException');
        } catch (TransactionLimitExceededException $e) {
            $this->assertSame('max', $e->getBreachedBound());
            $this->assertNull($e->getLimit()); // credit breaches never reference a DB row
        }
    }

    public function test_credit_falls_back_to_default_currency_bounds(): void
    {
        config()->set('wallet.limits.credit', [
            'default' => ['min' => null, 'max' => 10.00, 'daily_min' => null, 'daily_max' => null],
        ]);
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $this->expectException(TransactionLimitExceededException::class);
        $this->manager()->credit($wallet, 50.00); // USD not listed -> default max 10
    }

    public function test_debit_daily_minimums_are_rejected_as_unsupported_configuration(): void
    {
        $wallet = $this->fundedWallet();
        WalletLimit::create([
            'wallet_id' => $wallet->getKey(),
            'currency' => 'USD',
            'type' => null,
            'daily_min_amount' => 100.00,
        ]);

        $this->expectException(InvalidOperationException::class);
        $this->manager()->debit($wallet, 10.00);
    }

    public function test_credit_daily_minimums_are_rejected_as_unsupported_configuration(): void
    {
        config()->set('wallet.limits.credit.USD', ['min' => null, 'max' => null, 'daily_min' => 100.00, 'daily_max' => null]);
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $this->expectException(InvalidOperationException::class);
        $this->manager()->credit($wallet, 10.00);
    }

    public function test_no_limits_anywhere_allows_large_amounts(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $txn = $this->manager()->credit($wallet, 1_000_000.00);

        $this->assertSame(1_000_000.0, $txn->amount);
    }
}
