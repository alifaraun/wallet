<?php

namespace Alifaraun\Wallet\Exceptions;

class ImmutableModelException extends WalletException
{
    public function __construct(string $modelClass, string $operation)
    {
        parent::__construct(sprintf('%s does not allow direct %s operations outside the wallet manager.', class_basename($modelClass), $operation));

        $this->context = [
            'model' => $modelClass,
            'operation' => $operation,
        ];
    }

    public static function for(string $modelClass, string $operation): self
    {
        return new self($modelClass, $operation);
    }
}
