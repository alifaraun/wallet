<?php

namespace Alifaraun\Wallet\Exceptions;

use Illuminate\Database\Eloquent\Model;

class MissingCurrencyContextException extends WalletException
{
    public function __construct(string $modelClass, string $attribute, string $currencyKey)
    {
        parent::__construct(sprintf('%s requires the "%s" attribute to cast "%s".', class_basename($modelClass), $currencyKey, $attribute));

        $this->context = [
            'model' => $modelClass,
            'attribute' => $attribute,
            'currency_key' => $currencyKey,
        ];
    }

    public static function forModel(Model $model, string $attribute, string $currencyKey): self
    {
        return new self($model::class, $attribute, $currencyKey);
    }
}
