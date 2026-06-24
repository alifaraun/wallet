<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\InsufficientBalanceException;
use Alifaraun\Wallet\Tests\TestCase;

class OverdraftTest extends TestCase
{
    public function test_debit_may_go_negative_down_to_the_overdraft_floor(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', minBalance: -500.00);

        $this->manager()->debit($wallet, 300.00);

        $wallet->refresh();
        $this->assertSame(-300.0, $wallet->balance);
    }

    public function test_debit_below_the_floor_throws_and_reports_the_floor(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', minBalance: -500.00);

        try {
            $this->manager()->debit($wallet, 600.00);
            $this->fail('Expected InsufficientBalanceException');
        } catch (InsufficientBalanceException $e) {
            $this->assertSame(-500.0, $e->getMinBalance());
            $this->assertSame(600.0, $e->getAttemptedAmount());
        }

        $wallet->refresh();
        $this->assertSame(0.0, $wallet->balance);
    }

    public function test_a_credit_is_accepted_even_while_balance_is_already_below_the_floor(): void
    {
        // Only reverse() can land a wallet below its own floor (it bypasses this
        // check by design). A wallet stuck there must still be able to receive
        // partial credits back toward the floor, not just a single lump sum that
        // fully clears it.
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD', minBalance: 0.0);

        $creditTxn = $this->manager()->credit($wallet, 200.00);
        $this->manager()->debit($wallet, 150.00);
        $this->manager()->reverse($creditTxn);

        $wallet->refresh();
        $this->assertSame(-150.0, $wallet->balance);

        $this->manager()->credit($wallet, 50.00);

        $wallet->refresh();
        $this->assertSame(-100.0, $wallet->balance);
    }

    public function test_refund_is_never_blocked_by_insufficient_funds(): void
    {
        $holder = $this->makeHolder();
        $wallet = $this->manager()->createWallet($holder, 'USD', minBalance: -100.00);

        $this->manager()->debit($wallet, 100.00); // balance now -100, exactly at the floor

        $this->manager()->refund($wallet, 30.00, operation: $holder);

        $wallet->refresh();
        $this->assertSame(-70.0, $wallet->balance);
    }

    public function test_transfer_credit_leg_is_never_blocked_by_insufficient_funds(): void
    {
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD', minBalance: -50.00);
        $this->manager()->credit($from, 100.00);
        $this->manager()->debit($to, 50.00); // receiver balance now -50, exactly at the floor

        $this->manager()->transfer($from, $to, 20.00);

        $to->refresh();
        $this->assertSame(-30.0, $to->balance);
    }
}
