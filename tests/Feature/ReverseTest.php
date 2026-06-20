<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Enums\TransactionType;
use Alifaraun\Wallet\Models\WalletTransaction;
use Alifaraun\Wallet\Tests\TestCase;

class ReverseTest extends TestCase
{
    public function test_reversing_a_debit_credits_back_and_excludes_original_from_not_reversed(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 30.00);

        $reversal = $this->manager()->reverse($debit);

        $wallet->refresh();
        $this->assertSame(100.0, $wallet->balance); // back to pre-debit
        $this->assertSame(TransactionType::REVERSE->value, $reversal->type);
        $this->assertFalse($reversal->debit);
        $this->assertSame($debit->getKey(), $reversal->operation_id);

        $notReversedIds = WalletTransaction::notReversed()->pluck('id');
        $this->assertNotContains($debit->getKey(), $notReversedIds);
    }

    public function test_reverse_bypasses_limits_and_overdraft_floor(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 100.00);

        // Now tighten the credit cap so a normal 100.00 credit would be blocked.
        config()->set('wallet.limits.credit.USD', ['min' => null, 'max' => 1.00, 'daily_min' => null, 'daily_max' => null]);

        // Reversal credits 100 back anyway — corrections bypass limits.
        $reversal = $this->manager()->reverse($debit);

        $wallet->refresh();
        $this->assertSame(100.0, $wallet->balance);
        $this->assertSame(TransactionType::REVERSE->value, $reversal->type);
    }

    public function test_reversing_the_same_transaction_twice_is_idempotent(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 30.00);

        $first = $this->manager()->reverse($debit);
        $second = $this->manager()->reverse($debit);

        $this->assertSame($first->getKey(), $second->getKey()); // replayed, not re-applied

        $wallet->refresh();
        $this->assertSame(100.0, $wallet->balance); // credited back once, not twice
        $this->assertSame(1, WalletTransaction::where('type', TransactionType::REVERSE->value)->count());
    }

    public function test_reverse_is_idempotent_even_across_different_causers(): void
    {
        // A reversal undoes a specific transaction; it must happen at most once,
        // regardless of who triggers it (e.g. a retry job vs. a manual admin).
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 30.00);

        $causerA = $this->makeHolder('A');
        $causerB = $this->makeHolder('B');

        $first = $this->manager()->reverse($debit, causer: $causerA);
        $second = $this->manager()->reverse($debit, causer: $causerB);

        $this->assertSame($first->getKey(), $second->getKey()); // replayed the first reversal

        $wallet->refresh();
        $this->assertSame(100.0, $wallet->balance); // credited back exactly once
        $this->assertSame(1, WalletTransaction::where('type', TransactionType::REVERSE->value)->count());
    }
}
