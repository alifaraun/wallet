<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Enums\TransactionType;
use Alifaraun\Wallet\Exceptions\TransactionLimitExceededException;
use Alifaraun\Wallet\Tests\TestCase;

class RefundTest extends TestCase
{
    public function test_refund_credits_back_and_links_the_operation(): void
    {
        $holder = $this->makeHolder();
        $wallet = $this->manager()->createWallet($holder, 'USD');

        $txn = $this->manager()->refund($wallet, 25.00, operation: $holder, description: 'Refund order');

        $wallet->refresh();
        $this->assertSame(25.0, $wallet->balance);
        $this->assertSame(TransactionType::REFUND->value, $txn->type);
        $this->assertSame($holder->getMorphClass(), $txn->operation_type);
        $this->assertSame($holder->getKey(), $txn->operation_id);
    }

    public function test_refund_is_limit_checked_like_a_credit(): void
    {
        config()->set('wallet.limits.credit.USD', ['min' => null, 'max' => 10.00, 'daily_min' => null, 'daily_max' => null]);

        $holder = $this->makeHolder();
        $wallet = $this->manager()->createWallet($holder, 'USD');

        $this->expectException(TransactionLimitExceededException::class);

        $this->manager()->refund($wallet, 25.00, operation: $holder);
    }
}
