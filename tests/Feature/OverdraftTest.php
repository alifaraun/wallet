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
}
