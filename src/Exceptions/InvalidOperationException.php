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

    public static function cannotReverseTransferLeg(int|string|null $transactionId, string $type): self
    {
        return new self(
            'Cannot reverse a transfer leg directly: transfer() commits both legs atomically (or rolls back both), so a single-leg reverse() would unbalance the pair. Move the funds back with a compensating transfer() instead.',
            ['transaction_id' => $transactionId, 'type' => $type]
        );
    }
}
