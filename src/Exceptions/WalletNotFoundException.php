<?php

namespace Alifaraun\Wallet\Exceptions;

use Illuminate\Database\Eloquent\Model;

class WalletNotFoundException extends WalletException
{
    public function __construct(protected ?Model $holder = null, protected ?string $currency = null)
    {
        parent::__construct(sprintf('No %s wallet found for the given holder.', $currency ?? 'matching'));

        $this->context = [
            'holder_type' => $holder?->getMorphClass(),
            'holder_id' => $holder?->getKey(),
            'currency' => $currency,
        ];
    }

    public static function for(?Model $holder, ?string $currency): self
    {
        return new self($holder, $currency);
    }

    public function getHolder(): ?Model
    {
        return $this->holder;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }
}
