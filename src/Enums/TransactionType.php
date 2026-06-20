<?php

namespace Alifaraun\Wallet\Enums;

/**
 * Generic transaction kinds the package itself uses. Host apps are NOT limited
 * to these — every WalletManager method accepts `string|\BackedEnum`, so a host
 * can pass its own kinds (e.g. 'card_issue', 'voucher_sale') without modifying
 * the package.
 */
enum TransactionType: string
{
    case CREDIT = 'credit';
    case DEBIT = 'debit';
    case TRANSFER_OUT = 'transfer_out';
    case TRANSFER_IN = 'transfer_in';
    case REVERSE = 'reverse';
    case REFUND = 'refund';

    /**
     * Normalize a string|BackedEnum type to its string value.
     */
    public static function normalize(string|\BackedEnum $type): string
    {
        return $type instanceof \BackedEnum ? (string) $type->value : $type;
    }
}
