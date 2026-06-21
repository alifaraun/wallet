<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Enums\TransactionType;
use Alifaraun\Wallet\Exceptions\CurrencyMismatchException;
use Alifaraun\Wallet\Exceptions\DuplicateReferenceException;
use Alifaraun\Wallet\Exceptions\WalletNotActiveException;
use Alifaraun\Wallet\Models\WalletTransaction;
use Alifaraun\Wallet\Tests\TestCase;

class TransferTest extends TestCase
{
    public function test_transfer_moves_balance_across_two_wallets(): void
    {
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 100.00);

        [$debit, $credit] = $this->manager()->transfer($from, $to, 40.00);

        $from->refresh();
        $to->refresh();
        $this->assertSame(60.0, $from->balance);
        $this->assertSame(40.0, $to->balance);
        $this->assertSame(TransactionType::TRANSFER_OUT->value, $debit->type);
        $this->assertSame(TransactionType::TRANSFER_IN->value, $credit->type);
    }

    public function test_cross_currency_transfer_is_rejected(): void
    {
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'EUR');
        $this->manager()->credit($from, 100.00);

        $this->expectException(CurrencyMismatchException::class);

        $this->manager()->transfer($from, $to, 10.00);
    }

    public function test_transfer_rolls_back_both_legs_on_partial_failure(): void
    {
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 100.00);

        // Make the credit leg fail.
        $to->update(['is_active' => false]);

        try {
            $this->manager()->transfer($from, $to, 40.00);
            $this->fail('Expected WalletNotActiveException');
        } catch (WalletNotActiveException $e) {
            // expected
        }

        $from->refresh();
        $this->assertSame(100.0, $from->balance); // debit leg rolled back
        $this->assertSame(0, WalletTransaction::whereIn('type', [
            TransactionType::TRANSFER_OUT->value,
            TransactionType::TRANSFER_IN->value,
        ])->count());
    }

    public function test_transfer_fee_is_charged_to_the_sender_only(): void
    {
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 100.00);

        [$debit, $credit] = $this->manager()->transfer($from, $to, 50.00, fee: 5.00);

        $from->refresh();
        $to->refresh();
        // Sender pays amount + fee; receiver gets the full amount; the fee leaves
        // the system (the two balances sum to 95, not 100).
        $this->assertSame(45.0, $from->balance);
        $this->assertSame(50.0, $to->balance);
        $this->assertSame(5.0, $debit->fee);
        $this->assertSame(0.0, $credit->fee);
    }

    public function test_transfer_reference_makes_a_replay_idempotent(): void
    {
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 100.00);

        [$debit, $credit] = $this->manager()->transfer($from, $to, 40.00, reference: 'xfer_1');

        // Both legs carry the shared reference (different wallets, so no collision).
        $this->assertSame('xfer_1', $debit->reference);
        $this->assertSame('xfer_1', $credit->reference);

        // Replaying the same transfer is rejected at the sender's leg and the whole
        // transfer rolls back — no double spend.
        try {
            $this->manager()->transfer($from, $to, 40.00, reference: 'xfer_1');
            $this->fail('Expected DuplicateReferenceException');
        } catch (DuplicateReferenceException $e) {
            $this->assertSame('xfer_1', $e->getReference());
        }

        $from->refresh();
        $to->refresh();
        $this->assertSame(60.0, $from->balance); // moved once
        $this->assertSame(40.0, $to->balance);
        $this->assertSame(2, WalletTransaction::whereIn('type', [
            TransactionType::TRANSFER_OUT->value,
            TransactionType::TRANSFER_IN->value,
        ])->count());
    }
}
