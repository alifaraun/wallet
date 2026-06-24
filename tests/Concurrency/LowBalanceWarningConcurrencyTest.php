<?php

namespace Alifaraun\Wallet\Tests\Concurrency;

use Alifaraun\Wallet\Enums\LowBalanceMode;

class LowBalanceWarningConcurrencyTest extends ConcurrencyTestCase
{
    /**
     * 20 real OS processes race to debit the same wallet in 'once' mode, which
     * only has enough balance for 10 of them (same setup as
     * RowLockingConcurrencyTest) and a threshold that exactly one of those 10
     * successful debits crosses. lockForUpdate() serializes them, so exactly
     * one worker should observe the crossing and fire LowBalanceWarning,
     * regardless of which one happens to win the race — proving the "once"
     * decision (computed fresh from this movement's own balance_before/after,
     * with no stored "already warned" flag to race on) can't double-fire or
     * miss under real contention.
     */
    public function test_concurrent_debits_crossing_the_threshold_fire_the_warning_exactly_once(): void
    {
        $wallet = $this->manager()->createWallet(
            $this->makeHolder(),
            'USD',
            lowBalanceThreshold: 500.00,
            lowBalanceMode: LowBalanceMode::ONCE,
        );
        $this->manager()->credit($wallet, 1000.00);

        $workerCount = 20;
        $debitAmount = 100.00;
        $expectedSuccesses = 10; // 1000 / 100, exactly draining the wallet to its 0 floor

        $payloads = array_fill(0, $workerCount, [
            'action' => 'low_balance_debit',
            'wallet_id' => $wallet->getKey(),
            'amount' => $debitAmount,
        ]);

        $results = $this->runWorkers($payloads);

        $succeeded = array_filter($results, fn (array $r) => $r['ok']);
        $this->assertCount($expectedSuccesses, $succeeded, 'Expected exactly enough debits to succeed to exhaust the balance: '.json_encode($results));

        // 1000 -> 900 -> ... -> 0 in steps of 100: exactly the 600 -> 500 step
        // crosses from above the threshold to at-or-below it. Whichever worker
        // happens to land that specific step, the total firings across every
        // worker combined must be exactly one — never zero, never more.
        $totalFired = array_sum(array_column($succeeded, 'low_balance_fired'));
        $this->assertSame(1, $totalFired, 'Expected exactly one LowBalanceWarning across all workers: '.json_encode($results));

        $wallet->refresh();
        $this->assertSame(0.0, $wallet->balance);
    }

    /**
     * Same race, but in 'always' mode every one of the successful debits that
     * lands at-or-below the threshold must fire — not just the crossing. With
     * threshold 500 and balance stepping 1000 -> 0 in 100s, that's the 6
     * successful debits that land at 500, 400, 300, 200, 100 and 0. This
     * proves 'always' doesn't under- or over-count under real contention
     * either.
     */
    public function test_concurrent_debits_in_always_mode_fire_once_per_qualifying_debit(): void
    {
        $wallet = $this->manager()->createWallet(
            $this->makeHolder(),
            'USD',
            lowBalanceThreshold: 500.00,
            lowBalanceMode: LowBalanceMode::ALWAYS,
        );
        $this->manager()->credit($wallet, 1000.00);

        $workerCount = 20;
        $debitAmount = 100.00;
        $expectedSuccesses = 10;
        $expectedFirings = 6; // balances 500, 400, 300, 200, 100 and 0 all qualify (<= 500)

        $payloads = array_fill(0, $workerCount, [
            'action' => 'low_balance_debit',
            'wallet_id' => $wallet->getKey(),
            'amount' => $debitAmount,
        ]);

        $results = $this->runWorkers($payloads);

        $succeeded = array_filter($results, fn (array $r) => $r['ok']);
        $this->assertCount($expectedSuccesses, $succeeded, json_encode($results));

        $totalFired = array_sum(array_column($succeeded, 'low_balance_fired'));
        $this->assertSame($expectedFirings, $totalFired, 'Expected exactly 5 LowBalanceWarning firings across all workers: '.json_encode($results));
    }
}
