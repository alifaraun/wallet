<?php

namespace Alifaraun\Wallet\Exceptions;

class MissingDefaultCurrencyException extends WalletException
{
    public function __construct()
    {
        parent::__construct(
            'No currency was given and config("wallet.default_currency") is not set. '
            .'Set WALLET_DEFAULT_CURRENCY in your environment or "default_currency" in config/wallet.php.'
        );
    }

    public static function create(): self
    {
        return new self;
    }
}
