<?php

namespace Alifaraun\Wallet\Exceptions;

use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Support\Money;

class InsufficientBalanceException extends WalletException
{
    public function __construct(protected Wallet $wallet, protected float $attemptedAmount, protected float $availableBalance, protected float $minBalance)
    {
        parent::__construct(sprintf('Insufficient balance: attempted %s, available %s (floor %s) on wallet %s.', $attemptedAmount, $availableBalance, $minBalance, $wallet->ref));

        $this->context = [
            'wallet_id' => $wallet->getKey(),
            'attempted_amount' => $attemptedAmount,
            'available_balance' => $availableBalance,
            'min_balance' => $minBalance,
        ];
    }

    /**
     * @param  int  $attemptedMinor  signed minor-unit amount being applied (negative for debit)
     * @param  int  $balanceMinor  current balance in minor units
     * @param  int  $minBalanceMinor  overdraft floor in minor units
     */
    public static function make(Wallet $wallet, int $attemptedMinor, int $balanceMinor, int $minBalanceMinor): self
    {
        return new self($wallet, Money::toMajor(abs($attemptedMinor), $wallet->currency), Money::toMajor($balanceMinor, $wallet->currency), Money::toMajor($minBalanceMinor, $wallet->currency));
    }

    public function getWallet(): Wallet
    {
        return $this->wallet;
    }

    public function getAttemptedAmount(): float
    {
        return $this->attemptedAmount;
    }

    public function getAvailableBalance(): float
    {
        return $this->availableBalance;
    }

    public function getMinBalance(): float
    {
        return $this->minBalance;
    }
}
