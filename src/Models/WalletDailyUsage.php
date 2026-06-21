<?php

namespace Alifaraun\Wallet\Models;

use Alifaraun\Wallet\Concerns\InteractsWithImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Running daily total per (wallet, day, direction), in minor units. Maintained
 * by CounterTableUsage inside the wallet's locked transaction.
 *
 * @property int $id
 * @property int $wallet_id
 * @property string $usage_date
 * @property string $direction
 * @property int $total
 */
class WalletDailyUsage extends Model
{
    use InteractsWithImmutability;

    protected $table = 'wallet_daily_usage';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        // usage_date is kept as a plain 'Y-m-d' string so firstOrCreate lookups
        // match exactly (a date/datetime cast would reformat and miss the row).
        return [
            'total' => 'integer',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(config('wallet.models.wallet', Wallet::class));
    }
}
