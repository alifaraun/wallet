<?php

namespace Alifaraun\Wallet\Exceptions;

use Alifaraun\Wallet\Models\WalletLimit;

class DuplicateWalletLimitException extends WalletException
{
    public function __construct(protected ?int $walletId, protected ?string $holderType, protected string $currency)
    {
        parent::__construct(sprintf(
            'An active wallet limit already exists for this scope (wallet_id: %s, holder_type: %s, currency: %s).',
            $walletId ?? 'null',
            $holderType ?? 'null',
            $currency
        ));

        $this->context = [
            'wallet_id' => $walletId,
            'holder_type' => $holderType,
            'currency' => $currency,
        ];
    }

    public static function for(WalletLimit $limit): self
    {
        return new self($limit->wallet_id, $limit->holder_type, $limit->currency);
    }

    public function getWalletId(): ?int
    {
        return $this->walletId;
    }

    public function getHolderType(): ?string
    {
        return $this->holderType;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }
}
