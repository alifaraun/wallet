<?php

namespace Alifaraun\Wallet\Exceptions;

class InvalidOperationException extends WalletException
{
    public function __construct(string $message, array $context = [])
    {
        parent::__construct($message);

        $this->context = $context;
    }

    public static function sameWalletTransfer(int|string|null $walletId): self
    {
        return new self('Cannot transfer to the same wallet.', [
            'wallet_id' => $walletId,
        ]);
    }
}
