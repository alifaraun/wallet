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

        $walletKey = $wallet->getKey();
        $holderType = $wallet->holder_type;

        // Fetch every candidate row across all three tiers in one query (instead of
        // up to three sequential round-trips), then pick the most-specific tier in
        // PHP. Ordering is applied once and preserved when partitioning.
        $rows = $model::query()
            ->where('is_active', true)
            ->where('currency', $currency)
            ->where(function ($q) use ($typeValue) {
                $q->whereNull('type');
                if ($typeValue !== null) {
                    $q->orWhere('type', $typeValue);
                }
            })
            ->where(function ($q) use ($walletKey, $holderType) {
                // Tier 1: this wallet's own rows. Tier 2/3: non-wallet rows whose
                // holder_type matches this holder, or is null (applies to all).
                $q->where('wallet_id', $walletKey)
                    ->orWhere(function ($q2) use ($holderType) {
                        $q2->whereNull('wallet_id')
                            ->where(function ($q3) use ($holderType) {
                                $q3->whereNull('holder_type')
                                    ->orWhere('holder_type', $holderType);
                            });
                    });
            })
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->get();

        if ($rows->isEmpty()) {
            return $this->configFallback($currency);
        }

        // Most-specific-first: specific wallet -> holder-type default -> global
        // default. The first non-empty tier wins outright (tiers do not blend).
        $tiers = [
            $rows->filter(fn (WalletLimit $r) => $r->wallet_id !== null),
            $rows->filter(fn (WalletLimit $r) => $r->wallet_id === null && $r->holder_type !== null),
            $rows->filter(fn (WalletLimit $r) => $r->wallet_id === null && $r->holder_type === null),
        ];

        foreach ($tiers as $tier) {
            if ($tier->isNotEmpty()) {
                return $this->mergeTier($tier->values(), $typeValue);
            }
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
