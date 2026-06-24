<?php

namespace Alifaraun\Wallet\Support;

use Alifaraun\Wallet\Contracts\LimitResolver;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletLimit;

/**
 * Resolves DEBIT limits by walking, most-specific-first:
 *   specific wallet -> holder-type default -> DB global default -> config fallback.
 *
 * The first DB tier with any matching row wins outright (tiers do not blend).
 */
class DefaultLimitResolver implements LimitResolver
{
    public function resolve(Wallet $wallet, string $currency): LimitResolution
    {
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
                return $this->fromRule($tier->first());
            }
        }

        return $this->configFallback($currency);
    }

    protected function fromRule(WalletLimit $rule): LimitResolution
    {
        $min = $rule->minor('min_amount');
        $max = $rule->minor('max_amount');
        $dailyMax = $rule->minor('daily_max_amount');

        return new LimitResolution(
            min: $min,
            max: $max,
            dailyMax: $dailyMax,
            minRule: $min !== null ? $rule : null,
            maxRule: $max !== null ? $rule : null,
            dailyMaxRule: $dailyMax !== null ? $rule : null,
        );
    }

    protected function configFallback(string $currency): LimitResolution
    {
        $c = config('wallet.limits.debit', []);

        $minor = fn ($v) => $v === null ? null : Money::toMinor($v, $currency);

        return new LimitResolution(min: $minor($c['default_min'] ?? null), max: $minor($c['default_max'] ?? null), dailyMax: $minor($c['daily_default_max'] ?? null));
    }
}
