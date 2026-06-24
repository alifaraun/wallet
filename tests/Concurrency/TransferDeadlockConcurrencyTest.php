<?php

namespace Alifaraun\Wallet\Tests\Concurrency;

class TransferDeadlockConcurrencyTest extends ConcurrencyTestCase
{
    /**
     * 30 real OS processes fire transfer()s between the same two wallets in
     * both directions at once. transfer() locks both wallet rows up front in
     * deterministic id order specifically to avoid an A-locks-1-waits-for-2 /
     * B-locks-2-waits-for-1 deadlock; this is the test that would catch a
     * regression to per-leg locking (e.g. locking `from` then `to` in call
     * order instead of id order). Every transfer must complete - none should
     * hit a deadlock or lock-wait-timeout error - and because every leg here
     * moves the same amount with no fee, the combined balance of both wallets
     * must land back exactly where it started.
     */
    public function test_bidirectional_concurrent_transfers_do_not_deadlock_and_conserve_balance(): void
    {
        $walletA = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $walletB = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($walletA, 1000.00);
        $this->manager()->credit($walletB, 1000.00);

        $perDirection = 15;
        $amount = 10.00;

        $payloads = [];
        for ($i = 0; $i < $perDirection; $i++) {
            $payloads[] = ['action' => 'transfer', 'from_wallet_id' => $walletA->getKey(), 'to_wallet_id' => $walletB->getKey(), 'amount' => $amount];
            $payloads[] = ['action' => 'transfer', 'from_wallet_id' => $walletB->getKey(), 'to_wallet_id' => $walletA->getKey(), 'amount' => $amount];
        }
        shuffle($payloads);

        $results = $this->runWorkers($payloads);

        foreach ($results as $i => $r) {
            $this->assertTrue($r['ok'], "Worker #{$i} transfer failed (expected none to deadlock or error): ".json_encode($r));
        }

        $walletA->refresh();
        $walletB->refresh();

        $this->assertSame(2000.0, $walletA->balance + $walletB->balance, 'Total balance across both wallets must be conserved.');
        $this->assertSame(1000.0, $walletA->balance);
        $this->assertSame(1000.0, $walletB->balance);
    }
}
