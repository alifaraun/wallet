<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Enums\TransactionType;
use Alifaraun\Wallet\Tests\TestCase;

class CreditTest extends TestCase
{
    public function test_credit_increases_balance_and_records_positive_net_amount(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $txn = $this->manager()->credit($wallet, 100.00, 'topup', fee: 5.00);

        $wallet->refresh();
        $this->assertSame(95.0, $wallet->balance);          // 100 - 5 fee
        $this->assertSame(9500, $wallet->balanceMinor());
        $this->assertFalse($txn->debit);
        $this->assertSame(9500, (int) $txn->getRawOriginal('net_amount')); // positive
        $this->assertSame(0.0, $txn->balance_before);
        $this->assertSame(95.0, $txn->balance_after);
    }

    public function test_credit_defaults_to_credit_type(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $txn = $this->manager()->credit($wallet, 10.00);

        $this->assertSame(TransactionType::CREDIT->value, $txn->type);
    }
}
