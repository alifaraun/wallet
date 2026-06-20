<?php

namespace Alifaraun\Wallet\Exceptions;

use Alifaraun\Wallet\Models\Wallet;

class DuplicateReferenceException extends WalletException
{
    public function __construct(protected string $reference, protected ?Wallet $wallet = null)
    {
        parent::__construct(sprintf(
            'A transaction with reference "%s" already exists for this wallet.',
            $reference
        ));

        $this->context = [
            'reference' => $reference,
            'wallet_id' => $wallet?->getKey(),
        ];
    }

    public static function for(Wallet $wallet, string $reference): self
    {
        return new self($reference, $wallet);
    }

    public function getReference(): string
    {
        return $this->reference;
    }

    public function getWallet(): ?Wallet
    {
        return $this->wallet;
    }
}
