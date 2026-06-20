<?php

namespace Alifaraun\Wallet\Exceptions;

use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletLimit;
use Alifaraun\Wallet\Support\Money;

class DailyLimitExceededException extends WalletException
{
    public function __construct(protected Wallet $wallet, protected float $attemptedAmount, protected float $dailyTotal, protected string $breachedBound, protected ?WalletLimit $limit = null)
    {
        parent::__construct(sprintf('Daily limit exceeded on the %s bound: attempted %s, today total %s on wallet %s.', $breachedBound, $attemptedAmount, $dailyTotal, $wallet->ref));

        $this->context = [
            'wallet_id' => $wallet->getKey(),
            'attempted_amount' => $attemptedAmount,
            'daily_total' => $dailyTotal,
            'breached_bound' => $breachedBound,
            'limit_id' => $limit?->getKey(),
        ];
    }

    /**
     * @param  string  $bound  'min'|'max'
     */
    public static function make(Wallet $wallet, int $attemptedMinor, int $dailyTotalMinor, string $bound, ?WalletLimit $limit = null): self
    {
        return new self($wallet, Money::toMajor(abs($attemptedMinor), $wallet->currency), Money::toMajor($dailyTotalMinor, $wallet->currency), $bound, $limit);
    }

    public function getWallet(): Wallet
    {
        return $this->wallet;
    }

    public function getAttemptedAmount(): float
    {
        return $this->attemptedAmount;
    }

    public function getDailyTotal(): float
    {
        return $this->dailyTotal;
    }

    public function getBreachedBound(): string
    {
        return $this->breachedBound;
    }

    public function getLimit(): ?WalletLimit
    {
        return $this->limit;
    }
}
