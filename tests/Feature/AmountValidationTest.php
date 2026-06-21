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

    public function test_non_finite_min_balance_is_rejected_on_wallet_creation(): void
    {
        // min_balance may be negative (overdraft) but must still be finite — an
        // INF/NAN floor would otherwise be silently cast to 0.
        $this->expectException(InvalidAmountException::class);

        $this->manager()->createWallet($this->makeHolder(), 'USD', minBalance: INF);
    }
}
