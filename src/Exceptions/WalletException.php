<?php

namespace Alifaraun\Wallet\Exceptions;

use RuntimeException;

abstract class WalletException extends RuntimeException
{
    /**
     * @var array<string, mixed>
     */
    protected array $context = [];

    /**
     * Structured context for this failure, accessible by generic handlers.
     *
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return $this->context;
    }
}
