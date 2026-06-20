<?php

namespace Alifaraun\Wallet\Exceptions;

/**
 * Thrown when a caller-supplied string attribute would violate its storage
 * constraint (e.g. exceeds the column length), so the failure surfaces as a
 * typed, catchable exception instead of a raw database error.
 */
class InvalidAttributeException extends WalletException
{
    public function __construct(protected string $attribute, protected string $value, protected int $maxLength)
    {
        parent::__construct(sprintf('The "%s" value is too long: %d characters (max %d).', $attribute, mb_strlen($value), $maxLength));

        $this->context = [
            'attribute' => $attribute,
            'length' => mb_strlen($value),
            'max_length' => $maxLength,
        ];
    }

    public static function tooLong(string $attribute, string $value, int $maxLength): self
    {
        return new self($attribute, $value, $maxLength);
    }

    public function getAttribute(): string
    {
        return $this->attribute;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function getMaxLength(): int
    {
        return $this->maxLength;
    }
}
