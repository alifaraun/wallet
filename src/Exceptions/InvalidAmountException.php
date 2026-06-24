<?php

namespace Alifaraun\Wallet\Exceptions;

class InvalidAmountException extends WalletException
{
    public function __construct(protected float $attemptedAmount, protected string $reason)
    {
        parent::__construct(sprintf('Invalid amount %s: %s', $attemptedAmount, $reason));

        $this->context = [
            'attempted_amount' => $attemptedAmount,
            'reason' => $reason,
        ];
    }

    public static function notPositive(float $amount): self
    {
        return new self($amount, 'amount must be greater than zero');
    }

    public static function notFinite(float $amount): self
    {
        return new self($amount, 'amount must be a finite number');
    }

    public static function overflow(float $amount): self
    {
        return new self($amount, 'amount is too large to store as an integer minor unit');
    }

    public static function balanceOverflow(float $resultingBalance): self
    {
        $e = new self($resultingBalance, 'the resulting wallet balance would exceed the safe integer range');
        $e->context['resulting_balance'] = $resultingBalance;

        return $e;
    }

    public static function belowMinorUnit(int|float|string $amount, string $currency): self
    {
        $e = new self((float) $amount, sprintf('amount is smaller than one minor unit of %s and would round to zero', $currency));
        $e->context['attempted_amount'] = $amount;
        $e->context['currency'] = $currency;

        return $e;
    }

    public static function notNumeric(string $amount): self
    {
        $e = new self(0.0, 'amount must be a numeric value');
        $e->context['attempted_amount'] = $amount;

        return $e;
    }

    public static function feeExceedsAmount(float $amount, float $fee): self
    {
        $e = new self($amount, 'fee must not exceed the amount');
        $e->context['fee'] = $fee;

        return $e;
    }

    public function getAttemptedAmount(): float
    {
        return $this->attemptedAmount;
    }

    public function getReason(): string
    {
        return $this->reason;
    }
}
