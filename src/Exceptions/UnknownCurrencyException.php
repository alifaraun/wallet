<?php

namespace Alifaraun\Wallet\Exceptions;

class UnknownCurrencyException extends WalletException
{
    public function __construct(protected string $currencyCode)
    {
        parent::__construct(sprintf('Unknown currency code: %s', $currencyCode));

        $this->context = ['currency_code' => $currencyCode];
    }

    public static function code(string $code): self
    {
        return new self($code);
    }

    public function getCurrencyCode(): string
    {
        return $this->currencyCode;
    }
}
