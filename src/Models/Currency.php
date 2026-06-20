<?php

namespace Alifaraun\Wallet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Optional convenience model backing EloquentCurrencyRepository. Unused by the
 * default ConfigCurrencyRepository.
 *
 * @property int $id
 * @property string $code
 * @property string $symbol
 * @property int $decimals
 * @property bool $is_active
 */
class Currency extends Model
{
    protected $fillable = ['code', 'symbol', 'decimals', 'is_active'];

    protected function casts(): array
    {
        return [
            'decimals' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
