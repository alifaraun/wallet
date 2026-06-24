<?php

namespace Alifaraun\Wallet\Tests\Concurrency;

use Alifaraun\Wallet\Models\WalletTransaction;

class DuplicateReferenceConcurrencyTest extends ConcurrencyTestCase
{
    /**
     * 10 real OS processes concurrently credit the same wallet with the same
     * caller-supplied reference (the idempotency key). Exactly one must win;
     * the rest must observe DuplicateReferenceException, not double-credit the
     * wallet. The in-transaction existence check alone can't prove this (it
     * only protects against scans that already see the row); this proves the
     * (wallet_id, reference) unique index backstop actually holds under
     * concurrent inserts from separate connections.
     */
    public function test_only_one_concurrent_credit_with_the_same_reference_is_applied(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $workerCount = 10;
        $amount = 25.00;
        $reference = 'race-ref';

        $payloads = array_fill(0, $workerCount, [
            'action' => 'credit',
            'wallet_id' => $wallet->getKey(),
            'amount' => $amount,
            'reference' => $reference,
        ]);

        $results = $this->runWorkers($payloads);

        $succeeded = array_filter($results, fn (array $r) => $r['ok']);
        $failed = array_filter($results, fn (array $r) => !$r['ok']);

        $this->assertCount(1, $succeeded, 'Expected exactly one credit to win the reference race: '.json_encode($results));
        $this->assertCount($workerCount - 1, $failed);

        foreach ($failed as $r) {
            $this->assertSame('DuplicateReferenceException', $r['exception']);
        }

        $wallet->refresh();
        $this->assertSame($amount, $wallet->balance);

        $this->assertSame(
            1,
            WalletTransaction::query()->where('wallet_id', $wallet->getKey())->where('reference', $reference)->count()
        );
    }
}
