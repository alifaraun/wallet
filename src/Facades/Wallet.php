<?php

namespace Alifaraun\Wallet\Facades;

use Alifaraun\Wallet\WalletManager;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Alifaraun\Wallet\Models\Wallet createWallet(\Illuminate\Database\Eloquent\Model $holder, ?string $currency = null, ?string $name = null, float $minBalance = 0.0, ?string $ref = null, array $extra = [])
 * @method static \Alifaraun\Wallet\Models\WalletTransaction credit(\Alifaraun\Wallet\Models\Wallet $wallet, int|float|string $amount, string|\BackedEnum $type = \Alifaraun\Wallet\Enums\TransactionType::CREDIT, ?\Illuminate\Database\Eloquent\Model $operation = null, ?\Illuminate\Database\Eloquent\Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = [])
 * @method static \Alifaraun\Wallet\Models\WalletTransaction debit(\Alifaraun\Wallet\Models\Wallet $wallet, int|float|string $amount, string|\BackedEnum $type = \Alifaraun\Wallet\Enums\TransactionType::DEBIT, ?\Illuminate\Database\Eloquent\Model $operation = null, ?\Illuminate\Database\Eloquent\Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = [])
 * @method static \Alifaraun\Wallet\Models\WalletTransaction refund(\Alifaraun\Wallet\Models\Wallet $wallet, int|float|string $amount, \Illuminate\Database\Eloquent\Model $operation, ?\Illuminate\Database\Eloquent\Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = [])
 * @method static \Alifaraun\Wallet\Models\WalletTransaction reverse(\Alifaraun\Wallet\Models\WalletTransaction $transaction, ?\Illuminate\Database\Eloquent\Model $causer = null, ?string $description = null, array $extra = [])
 * @method static array transfer(\Alifaraun\Wallet\Models\Wallet $from, \Alifaraun\Wallet\Models\Wallet $to, int|float|string $amount, ?\Illuminate\Database\Eloquent\Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = [])
 *
 * @see WalletManager
 */
class Wallet extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return WalletManager::class;
    }
}
