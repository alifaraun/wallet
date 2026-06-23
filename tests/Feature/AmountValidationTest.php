<?php

namespace Alifaraun\Wallet\Tests\Feature;

use Alifaraun\Wallet\Exceptions\InvalidAmountException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Tests\TestCase;

class AmountValidationTest extends TestCase
{
    private function wallet(): Wallet
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');
        $this->manager()->credit($wallet, 1000.00);

        return $wallet;
    }

    public function test_zero_amount_is_rejected(): void
    {
        $this->expectException(InvalidAmountException::class);

        $this->manager()->credit($this->manager()->createWallet($this->makeHolder(), 'USD'), 0);
    }

    public function test_negative_amount_is_rejected(): void
    {
        try {
            $this->manager()->debit($this->wallet(), -5.00);
            $this->fail('Expected InvalidAmountException');
        } catch (InvalidAmountException $e) {
            $this->assertSame(-5.0, $e->getAttemptedAmount());
        }
    }

    public function test_non_finite_amount_is_rejected(): void
    {
        $this->expectException(InvalidAmountException::class);

        $this->manager()->credit($this->manager()->createWallet($this->makeHolder(), 'USD'), INF);
    }

    public function test_non_numeric_string_throws_invalid_amount_not_type_error(): void
    {
        try {
            $this->manager()->credit($this->manager()->createWallet($this->makeHolder(), 'USD'), 'not-a-number');
            $this->fail('Expected InvalidAmountException');
        } catch (InvalidAmountException $e) {
            $this->assertSame('not-a-number', $e->context()['attempted_amount']);
        }
    }

    public function test_numeric_string_amount_credits_correctly(): void
    {
        $wallet = $this->manager()->createWallet($this->makeHolder(), 'USD');

        $txn = $this->manager()->credit($wallet, '12.50');

        $this->assertSame(1250, (int) $txn->getRawOriginal('amount'));
        $this->assertSame(12.5, $wallet->refresh()->balance);
    }

    public function test_negative_fee_is_rejected_but_zero_fee_is_allowed(): void
    {
        $wallet = $this->wallet();

        // Zero fee: fine.
        $this->manager()->debit($wallet, 10.00, fee: 0.0);

        // Negative fee: rejected.
        $this->expectException(InvalidAmountException::class);
        $this->manager()->debit($wallet, 10.00, fee: -1.00);
    }

    public function test_amount_that_rounds_to_zero_minor_units_is_rejected(): void
    {
        // 0.004 USD is positive in major units but rounds to 0 cents; it must not
        // record a silent no-op transaction.
        $wallet = $this->wallet();

        try {
            $this->manager()->credit($wallet, 0.004);
            $this->fail('Expected InvalidAmountException');
        } catch (InvalidAmountException $e) {
            $this->assertSame('USD', $e->context()['currency']);
        }

        // Balance untouched and no transaction beyond the funding credit.
        $this->assertSame(1000.0, $wallet->refresh()->balance);
        $this->assertSame(1, $wallet->transactions()->count());
    }

    public function test_amount_that_rounds_to_zero_does_not_consume_the_reference(): void
    {
        // A rejected sub-minor-unit movement must not burn the idempotency key.
        $wallet = $this->wallet();

        try {
            $this->manager()->credit($wallet, 0.004, reference: 'pay_1');
        } catch (InvalidAmountException $e) {
            // expected
        }

        // The reference is still usable for a real movement.
        $txn = $this->manager()->credit($wallet, 50.00, reference: 'pay_1');
        $this->assertSame('pay_1', $txn->reference);
        $this->assertSame(1050.0, $wallet->refresh()->balance);
    }

    public function test_zero_and_negative_refund_amounts_are_rejected(): void
    {
        $holder = $this->makeHolder();
        $wallet = $this->manager()->createWallet($holder, 'USD');

        try {
            $this->manager()->refund($wallet, 0, operation: $holder);
            $this->fail('Expected InvalidAmountException for a zero refund');
        } catch (InvalidAmountException $e) {
            $this->assertSame(0.0, $e->getAttemptedAmount());
        }

        try {
            $this->manager()->refund($wallet, -10.00, operation: $holder);
            $this->fail('Expected InvalidAmountException for a negative refund');
        } catch (InvalidAmountException $e) {
            $this->assertSame(-10.0, $e->getAttemptedAmount());
        }
    }

    public function test_zero_and_negative_transfer_amounts_are_rejected(): void
    {
        $from = $this->manager()->createWallet($this->makeHolder('A'), 'USD');
        $to = $this->manager()->createWallet($this->makeHolder('B'), 'USD');
        $this->manager()->credit($from, 100.00);

        try {
            $this->manager()->transfer($from, $to, 0);
            $this->fail('Expected InvalidAmountException for a zero transfer');
        } catch (InvalidAmountException $e) {
            $this->assertSame(0.0, $e->getAttemptedAmount());
        }

        try {
            $this->manager()->transfer($from, $to, -5.00);
            $this->fail('Expected InvalidAmountException for a negative transfer');
        } catch (InvalidAmountException $e) {
            $this->assertSame(-5.0, $e->getAttemptedAmount());
        }
    }

    public function test_non_finite_min_balance_is_rejected_on_wallet_creation(): void
    {
        // min_balance may be negative (overdraft) but must still be finite — an
        // INF/NAN floor would otherwise be silently cast to 0.
        $this->expectException(InvalidAmountException::class);

        $this->manager()->createWallet($this->makeHolder(), 'USD', minBalance: INF);
    }
}
