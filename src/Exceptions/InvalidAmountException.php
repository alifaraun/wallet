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

    public static function notNumeric(string $amount): self
    {
        $e = new self(0.0, 'amount must be a numeric value');
        $e->context['attempted_amount'] = $amount;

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
