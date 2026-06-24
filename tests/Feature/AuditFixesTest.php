<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Contracts\DailyUsageTracker;
use Alifaraun\Wallet\Exceptions\InvalidAmountException;
use Alifaraun\Wallet\Exceptions\InvalidAttributeException;
use Alifaraun\Wallet\Support\CounterTableUsage;
use Alifaraun\Wallet\Support\LedgerSumUsage;
use Alifaraun\Wallet\Support\Money;
use Alifaraun\Wallet\Tests\TestCase;
use Alifaraun\Wallet\WalletManager;

class AuditFixesTest extends TestCase
{
    /* ----------------------------------------------------------------------
     | F2 — reversals do not count toward daily usage (both trackers agree)
     | ---------------------------------------------------------------------- */

    public function test_reversal_does_not_inflate_daily_usage_with_the_counter_tracker(): void
    {
        $tracker = new CounterTableUsage;

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00); // credit usage 10000
        $debit = $this->manager()->debit($wallet, 30.00); // debit usage 3000

        $this->manager()->reverse($debit); // credits 30 back, type=reverse

        // The reversal must not touch either direction's counter.
        $this->assertSame(3000, $tracker->total($wallet->refresh(), true));   // debit unchanged
        $this->assertSame(10000, $tracker->total($wallet, false));            // credit NOT inflated
    }

    public function test_reversal_does_not_inflate_daily_usage_with_the_ledger_sum_tracker(): void
    {
        $this->app->instance(DailyUsageTracker::class, new LedgerSumUsage);
        $tracker = new LedgerSumUsage;

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00); // credit usage 10000
        $debit = $this->manager()->debit($wallet, 30.00); // debit usage 3000

        $this->manager()->reverse($debit);

        // SUM over the ledger must skip the reverse row, matching the counter tracker.
        $this->assertSame(3000, $tracker->total($wallet->refresh(), true));
        $this->assertSame(10000, $tracker->total($wallet, false));
    }

    /* ----------------------------------------------------------------------
     | F4 — a movement may not push the balance past the safe-integer range
     | ---------------------------------------------------------------------- */

    public function test_balance_overflow_beyond_the_safe_integer_range_is_rejected(): void
    {
        config()->set('wallet.currencies.JPY', ['decimals' => 0, 'symbol' => '¥']);

        $wallet = $this->manager()->createWallet($this->makeHolder(), 'JPY');

        // Bring the balance exactly to the safe-integer boundary…
        $this->manager()->credit($wallet, Money::MAX_SAFE_MINOR);
        $this->assertSame((float) Money::MAX_SAFE_MINOR, $wallet->refresh()->balance);

        // …then one more minor unit would push it past the range — rejected, and
        // the balance is left untouched (the whole movement rolls back).
        try {
            $this->manager()->credit($wallet, 1);
            $this->fail('Expected InvalidAmountException for balance overflow');
        } catch (InvalidAmountException $e) {
            $this->assertArrayHasKey('resulting_balance', $e->context());
        }

        $this->assertSame((float) Money::MAX_SAFE_MINOR, $wallet->refresh()->balance);
    }

    /* ----------------------------------------------------------------------
     | S3 — an oversized `extra` bag is rejected up front
     | ---------------------------------------------------------------------- */

    public function test_oversized_extra_on_wallet_creation_is_rejected(): void
    {
        $extra = ['blob' => str_repeat('x', WalletManager::EXTRA_MAX_LENGTH + 1)];

        try {
            $this->manager()->createWallet($this->makeHolder(), 'USD', extra: $extra);
            $this->fail('Expected InvalidAttributeException');
        } catch (InvalidAttributeException $e) {
            $this->assertSame('extra', $e->getAttribute());
        }
    }

    public function test_oversized_extra_on_a_movement_is_rejected(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);

        $extra = ['blob' => str_repeat('x', WalletManager::EXTRA_MAX_LENGTH + 1)];

        $this->expectException(InvalidAttributeException::class);
        $this->manager()->debit($wallet, 10.00, extra: $extra);
    }

    public function test_normal_extra_is_still_accepted(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', extra: ['tier' => 'gold']);
        $txn = $this->manager()->credit($wallet, 10.00, extra: ['gateway' => 'meeg']);

        $this->assertSame(['tier' => 'gold'], $wallet->extra);
        $this->assertSame(['gateway' => 'meeg'], $txn->extra);
    }

    /* ----------------------------------------------------------------------
     | C1 — deadlock retry is enabled by default
     | ---------------------------------------------------------------------- */

    public function test_transaction_attempts_default_to_three(): void
    {
        $this->assertSame(3, (int) config('wallet.transaction_attempts'));
    }
}
