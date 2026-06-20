<?php

namespace Alifaraun\Wallet\Support;

use Alifaraun\Wallet\Contracts\LimitResolver;
use Alifaraun\Wallet\Enums\TransactionType;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletLimit;
use Illuminate\Database\Eloquent\Collection;

/**
 * Resolves DEBIT limits by walking, most-specific-first:
 *   specific wallet -> holder-type default -> DB global default -> config fallback.
 *
 * The first DB tier with any matching row wins outright (tiers do not blend).
 * Within a winning tier, a type-specific row and a type-null ("all types") row
 * merge per-field (specific non-null wins, else the wildcard's value).
 */
class DefaultLimitResolver implements LimitResolver
{
    public function resolve(Wallet $wallet, string $currency, string|\BackedEnum|null $type): LimitResolution
    {
        $typeValue = $type === null ? null : TransactionType::normalize($type);

        /** @var class-string<WalletLimit> $model */
        $model = config('wallet.models.limit', WalletLimit::class);

        $tiers = [
            // specific wallet
            fn () => $model::query()
                ->where('wallet_id', $wallet->getKey()),
            // holder-type default (not wallet-specific)
            fn () => $model::query()
                ->whereNull('wallet_id')
                ->where('holder_type', $wallet->holder_type),
            // global default
            fn () => $model::query()
                ->whereNull('wallet_id')
                ->whereNull('holder_type'),
        ];

        foreach ($tiers as $tier) {
            $rows = $tier()
                ->where('is_active', true)
                ->where('currency', $currency)
                ->where(function ($q) use ($typeValue) {
                    $q->whereNull('type');
                    if ($typeValue !== null) {
                        $q->orWhere('type', $typeValue);
                    }
                })
                ->orderByDesc('priority')
                ->orderByDesc('id')
                ->get();

            if ($rows->isEmpty()) {
                continue;
            }

            return $this->mergeTier($rows, $typeValue);
        }

        return $this->configFallback($currency);
    }

    /**
     * @param  Collection<int, WalletLimit>  $rows
     */
    protected function mergeTier(Collection $rows, ?string $typeValue): LimitResolution
    {
        $specific = $rows->first(fn (WalletLimit $r) => $r->type === $typeValue && $typeValue !== null);
        $wildcard = $rows->first(fn (WalletLimit $r) => $r->type === null);

        $pick = function (string $field) use ($specific, $wildcard): array {
            if ($specific && $specific->minor($field) !== null) {
                return [$specific->minor($field), $specific];
            }
            if ($wildcard && $wildcard->minor($field) !== null) {
                return [$wildcard->minor($field), $wildcard];
            }

            return [null, null];
        };

        [$min, $minRule] = $pick('min_amount');
        [$max, $maxRule] = $pick('max_amount');
        [$dailyMin, $dailyMinRule] = $pick('daily_min_amount');
        [$dailyMax, $dailyMaxRule] = $pick('daily_max_amount');

        return new LimitResolution(min: $min, max: $max, dailyMin: $dailyMin, dailyMax: $dailyMax, minRule: $minRule, maxRule: $maxRule, dailyMinRule: $dailyMinRule, dailyMaxRule: $dailyMaxRule);
    }

    protected function configFallback(string $currency): LimitResolution
    {
        $c = config('wallet.limits.debit', []);

        $minor = fn ($v) => $v === null ? null : Money::toMinor($v, $currency);

        return new LimitResolution(min: $minor($c['default_min'] ?? null), max: $minor($c['default_max'] ?? null), dailyMin: $minor($c['daily_default_min'] ?? null), dailyMax: $minor($c['daily_default_max'] ?? null));
    }
}
