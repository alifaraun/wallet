<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\InsufficientBalanceException;
use Alifaraun\Wallet\Models\WalletTransaction;
use Alifaraun\Wallet\Tests\TestCase;

class DebitTest extends TestCase
{
    public function test_debit_decreases_balance_and_records_negative_net_amount(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);

        $txn = $this->manager()->debit($wallet, 30.00, 'purchase', fee: 2.00);

        $wallet->refresh();
        $this->assertSame(68.0, $wallet->balance); // 100 - (30 + 2 fee)
        $this->assertTrue($txn->debit);
        $this->assertSame(-3200, (int) $txn->getRawOriginal('net_amount'));
    }

    public function test_debit_over_balance_throws_and_writes_no_row(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 20.00);

        try {
            $this->manager()->debit($wallet, 50.00);
            $this->fail('Expected InsufficientBalanceException');
        } catch (InsufficientBalanceException $e) {
            $this->assertSame(50.0, $e->getAttemptedAmount());
            $this->assertSame(20.0, $e->getAvailableBalance());
            $this->assertSame(0.0, $e->getMinBalance());
        }

        $wallet->refresh();
        $this->assertSame(20.0, $wallet->balance);
        $this->assertSame(1, WalletTransaction::count()); // only the credit
    }
}
