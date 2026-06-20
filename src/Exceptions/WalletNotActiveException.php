<?php

namespace Alifaraun\Wallet\Exceptions;

use Alifaraun\Wallet\Models\Wallet;

class WalletNotActiveException extends WalletException
{
    public function __construct(protected Wallet $wallet)
    {
        parent::__construct(sprintf('Wallet %s is not active.', $wallet->ref));

        $this->context = ['wallet_id' => $wallet->getKey()];
    }

    public static function forWallet(Wallet $wallet): self
    {
        return new self($wallet);
    }

    public function getWallet(): Wallet
    {
        return $this->wallet;
    }
}
