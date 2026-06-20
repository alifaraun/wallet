<?php

namespace Alifaraun\Wallet\Exceptions;

class CurrencyMismatchException extends WalletException
{
    public function __construct(protected string $fromCurrency, protected string $toCurrency)
    {
        parent::__construct(sprintf('Currency mismatch: cannot operate across %s and %s.', $fromCurrency, $toCurrency));

        $this->context = [
            'from_currency' => $fromCurrency,
            'to_currency' => $toCurrency,
        ];
    }

    public function getFromCurrency(): string
    {
        return $this->fromCurrency;
    }

    public function getToCurrency(): string
    {
        return $this->toCurrency;
    }
}
