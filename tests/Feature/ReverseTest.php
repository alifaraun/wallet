<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Enums\TransactionType;
use Alifaraun\Wallet\Exceptions\DuplicateReferenceException;
use Alifaraun\Wallet\Exceptions\InvalidOperationException;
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

    public function test_reversing_a_debit_with_a_fee_credits_back_the_full_amount_plus_fee(): void
    {
        // A debit takes amount + fee out of the wallet in one movement; reversing
        // it must put back that same total, not just the bare amount.
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 1000.00);

        $debit = $this->manager()->debit($wallet, 100.00, fee: 5.00);
        $wallet->refresh();
        $this->assertSame(895.0, $wallet->balance); // 1000 - (100 + 5)

        $this->manager()->reverse($debit);

        $wallet->refresh();
        $this->assertSame(1000.0, $wallet->balance); // full 105 restored, fee included
    }

    public function test_reversing_a_credit_with_a_fee_restores_the_pre_credit_balance(): void
    {
        // A credit's fee is taken before the money ever reaches the wallet (net =
        // amount - fee), so reversing it only needs to remove what was actually
        // added — there is no separate fee leg inside the wallet to refund.
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 1000.00);

        $credit = $this->manager()->credit($wallet, 100.00, fee: 5.00);
        $wallet->refresh();
        $this->assertSame(1095.0, $wallet->balance); // 1000 + (100 - 5)

        $this->manager()->reverse($credit);

        $wallet->refresh();
        $this->assertSame(1000.0, $wallet->balance); // back to exactly the pre-credit balance
    }

    public function test_reverse_bypasses_limits_and_overdraft_floor(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 100.00);

        // Now tighten the credit cap so a normal 100.00 credit would be blocked.
        config()->set('wallet.limits.credit.USD', ['min' => null, 'max' => 1.00, 'daily_max' => null]);

        // Reversal credits 100 back anyway — corrections bypass limits.
        $reversal = $this->manager()->reverse($debit);

        $wallet->refresh();
        $this->assertSame(100.0, $wallet->balance);
        $this->assertSame(TransactionType::REVERSE->value, $reversal->type);
    }

    public function test_reverse_succeeds_on_an_inactive_wallet(): void
    {
        // Retiring a wallet (is_active = false) must not strand its history: a
        // correction has to stay possible. reverse() bypasses the active check.
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 30.00);

        $wallet->update(['is_active' => false]);

        $reversal = $this->manager()->reverse($debit);

        $wallet->refresh();
        $this->assertSame(100.0, $wallet->balance);
        $this->assertSame(TransactionType::REVERSE->value, $reversal->type);
    }

    public function test_reversing_the_same_transaction_twice_throws(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 30.00);

        $first = $this->manager()->reverse($debit);

        // The deterministic 'rev_<id>' reference is unique per wallet, so a second
        // reverse hits the duplicate-reference guard instead of crediting again.
        try {
            $this->manager()->reverse($debit);
            $this->fail('Expected DuplicateReferenceException');
        } catch (DuplicateReferenceException $e) {
            $this->assertSame('rev_'.$debit->getKey(), $e->getReference());
        }

        $wallet->refresh();
        $this->assertSame(100.0, $wallet->balance); // credited back once, not twice
        $this->assertSame(1, WalletTransaction::where('type', TransactionType::REVERSE->value)->count());
        $this->assertSame($first->getKey(), WalletTransaction::where('type', TransactionType::REVERSE->value)->first()->getKey());
    }

    public function test_reversing_either_leg_of_a_transfer_is_rejected(): void
    {
        // transfer() commits both legs atomically; reverse() only ever touches one
        // wallet, so reversing a single leg would unbalance the pair. It must be
        // refused outright rather than silently leaving the other side untouched.
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 100.00);

        [$debitLeg, $creditLeg] = $this->manager()->transfer($from, $to, 40.00);

        foreach ([$debitLeg, $creditLeg] as $leg) {
            try {
                $this->manager()->reverse($leg);
                $this->fail('Expected InvalidOperationException');
            } catch (InvalidOperationException $e) {
                $this->assertSame($leg->getKey(), $e->context()['transaction_id']);
            }
        }

        $from->refresh();
        $to->refresh();
        $this->assertSame(60.0, $from->balance);
        $this->assertSame(40.0, $to->balance);
        $this->assertSame(0, WalletTransaction::where('type', TransactionType::REVERSE->value)->count());
    }

    public function test_reverse_twice_throws_even_across_different_causers(): void
    {
        // A reversal undoes a specific transaction; it can happen at most once,
        // regardless of who triggers it (e.g. a retry job vs. a manual admin).
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 100.00);
        $debit = $this->manager()->debit($wallet, 30.00);

        $causerA = $this->makeHolder('A');
        $causerB = $this->makeHolder('B');

        $this->manager()->reverse($debit, causer: $causerA);

        $this->expectException(DuplicateReferenceException::class);

        try {
            $this->manager()->reverse($debit, causer: $causerB);
        } finally {
            $wallet->refresh();
            $this->assertSame(100.0, $wallet->balance); // credited back exactly once
            $this->assertSame(1, WalletTransaction::where('type', TransactionType::REVERSE->value)->count());
        }
    }
}
