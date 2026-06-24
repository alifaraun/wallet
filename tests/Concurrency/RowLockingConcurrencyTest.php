<?php

namespace Alifaraun\Wallet\Tests\Concurrency;

use Alifaraun\Wallet\Models\WalletTransaction;

class RowLockingConcurrencyTest extends ConcurrencyTestCase
{
    /**
     * 20 real OS processes race to debit the same wallet that only has enough
     * balance for 10 of them. If WalletManager::applyMovement()'s
     * lockForUpdate() ever stopped serializing access to the wallet row (e.g. a
     * refactor that re-fetches the balance outside the lock, or drops the lock
     * entirely), this is the test that would catch it: the wallet would go
     * negative past its floor, or more than 10 debits would succeed. Neither is
     * observable with the rest of the suite's single-connection SQLite :memory:
     * setup, where there is no second connection to race against.
     */
    public function test_concurrent_debits_against_a_limited_balance_never_oversell_the_wallet(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 1000.00);

        $workerCount = 20;
        $debitAmount = 100.00;
        $expectedSuccesses = 10; // 1000 / 100, exactly draining the wallet to its 0 floor

        $payloads = array_fill(0, $workerCount, [
            'action' => 'debit',
            'wallet_id' => $wallet->getKey(),
            'amount' => $debitAmount,
        ]);

        $results = $this->runWorkers($payloads);

        $succeeded = array_filter($results, fn (array $r) => $r['ok']);
        $failed = array_filter($results, fn (array $r) => !$r['ok']);

        $this->assertCount($expectedSuccesses, $succeeded, 'Expected exactly enough debits to succeed to exhaust the balance: '.json_encode($results));
        $this->assertCount($workerCount - $expectedSuccesses, $failed);

        foreach ($failed as $r) {
            $this->assertSame('InsufficientBalanceException', $r['exception']);
        }

        $wallet->refresh();
        $this->assertSame(0.0, $wallet->balance);

        $this->assertSame(
            $expectedSuccesses,
            WalletTransaction::query()->where('wallet_id', $wallet->getKey())->where('debit', true)->count()
        );
    }
}
