<?php

namespace Alifaraun\Wallet;

use Alifaraun\Wallet\Contracts\CurrencyRepository;
use Alifaraun\Wallet\Contracts\DailyUsageTracker;
use Alifaraun\Wallet\Contracts\LimitResolver;
use Alifaraun\Wallet\Enums\LowBalanceMode;
use Alifaraun\Wallet\Enums\TransactionType;
use Alifaraun\Wallet\Events\LimitBreached;
use Alifaraun\Wallet\Events\LowBalanceWarning;
use Alifaraun\Wallet\Events\TransactionRecorded;
use Alifaraun\Wallet\Events\WalletCreated;
use Alifaraun\Wallet\Exceptions\CurrencyMismatchException;
use Alifaraun\Wallet\Exceptions\DailyLimitExceededException;
use Alifaraun\Wallet\Exceptions\DuplicateReferenceException;
use Alifaraun\Wallet\Exceptions\InvalidAmountException;
use Alifaraun\Wallet\Exceptions\InvalidAttributeException;
use Alifaraun\Wallet\Exceptions\InvalidOperationException;
use Alifaraun\Wallet\Exceptions\MissingDefaultCurrencyException;
use Alifaraun\Wallet\Exceptions\TransactionLimitExceededException;
use Alifaraun\Wallet\Exceptions\UnknownCurrencyException;
use Alifaraun\Wallet\Models\Wallet;
use Alifaraun\Wallet\Models\WalletLimit;
use Alifaraun\Wallet\Models\WalletTransaction;
use Alifaraun\Wallet\Support\CreditLimits;
use Alifaraun\Wallet\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WalletManager
{
    /**
     * Max lengths for caller-supplied string columns. Kept in sync with the
     * migrations so over-long input fails with a typed exception rather than a
     * raw database error. Override in a subclass if you widen the columns.
     */
    public const REFERENCE_MAX_LENGTH = 64;

    public const TYPE_MAX_LENGTH = 50;

    public const DESCRIPTION_MAX_LENGTH = 255;

    public const WALLET_NAME_MAX_LENGTH = 255;

    public const WALLET_REF_MAX_LENGTH = 255;

    public const CURRENCY_MAX_LENGTH = 10;

    /**
     * Max encoded-JSON length for caller-supplied `extra` bags (on wallets and
     * transactions). Generous enough for real metadata, but a hard ceiling so a
     * hostile caller can't park multi-megabyte blobs in the ledger. Override in a
     * subclass if you genuinely need more.
     */
    public const EXTRA_MAX_LENGTH = 65535;

    public function __construct(protected CurrencyRepository $currencies, protected LimitResolver $limits, protected DailyUsageTracker $usage) {}

    /**
     * Normalize a caller-supplied currency code, falling back to the configured
     * default when none is given. There is intentionally no hardcoded default —
     * config('wallet.default_currency') must be set, otherwise this throws so the
     * misconfiguration surfaces immediately instead of silently picking a currency.
     */
    public static function resolveCurrency(?string $currency): string
    {
        $currency ??= config('wallet.default_currency');

        if (blank($currency)) {
            throw MissingDefaultCurrencyException::create();
        }

        return Str::upper($currency);
    }

    /* ----------------------------------------------------------------------
     | Wallet creation
     | ---------------------------------------------------------------------- */

    public function createWallet(Model $holder, ?string $currency = null, ?string $name = null, float $minBalance = 0.0, ?string $ref = null, array $extra = [], int|float|string|null $lowBalanceThreshold = null, string|LowBalanceMode|null $lowBalanceMode = null): Wallet
    {
        $currency = static::resolveCurrency($currency);

        $this->guardLength('currency', $currency, static::CURRENCY_MAX_LENGTH);

        if (!$this->currencies->exists($currency)) {
            throw UnknownCurrencyException::code($currency);
        }

        $this->guardLength('name', $name, static::WALLET_NAME_MAX_LENGTH);
        $this->guardLength('ref', $ref, static::WALLET_REF_MAX_LENGTH);
        $this->guardExtra($extra);

        // min_balance may be negative (overdraft) so it bypasses validateAmount's
        // positivity rule, but it must still be a finite number — otherwise an
        // INF/NAN floor would be silently cast to 0 minor units.
        if (!is_finite($minBalance)) {
            throw InvalidAmountException::notFinite($minBalance);
        }

        // The warning threshold is a plain magnitude (no overdraft-style sign
        // meaning), but null (disabled) must stay distinguishable from 0 (warn
        // at-or-below zero balance) — so this is validated/converted separately
        // from validateAmount(), which rejects null outright.
        if ($lowBalanceThreshold !== null && !is_finite((float) $lowBalanceThreshold)) {
            throw InvalidAmountException::notFinite((float) $lowBalanceThreshold);
        }

        // Idempotent fetch-or-create: if a wallet for this (holder, currency)
        // already exists it is returned AS-IS. The name/minBalance/ref/extra
        // arguments apply only when a new row is created here — they never update
        // an existing wallet (change those via the wallet directly).
        if ($existing = $this->findWallet($holder, $currency)) {
            return $existing;
        }

        $model = $this->walletModel();

        try {
            /** @var Wallet $wallet */
            $wallet = new $model;
            $wallet->forceFill([
                'ref' => $ref ?? $this->generateRef(),
                'name' => $name,
                'holder_type' => $holder->getMorphClass(),
                'holder_id' => $holder->getKey(),
                'currency' => $currency,
                'is_active' => true,
                'extra' => $extra ?: null,
                // The model's native enum cast validates a raw string against
                // LowBalanceMode on write (PHP's ValueError on a typo), same as
                // assigning it directly via $wallet->low_balance_mode.
                'low_balance_mode' => $lowBalanceMode,
            ]);
            $wallet->setBalanceMinor(0);
            $wallet->setMinBalanceMinor(Money::toMinor($minBalance, $currency));
            $wallet->setLowBalanceThresholdMinor($lowBalanceThreshold !== null ? Money::toMinor($lowBalanceThreshold, $currency) : null);
            $wallet->save();
        } catch (QueryException $e) {
            // Lost a race against a concurrent create; return the winner.
            if ($existing = $this->findWallet($holder, $currency)) {
                return $existing;
            }
            throw $e;
        }

        WalletCreated::dispatch($wallet);

        return $wallet;
    }

    protected function findWallet(Model $holder, string $currency): ?Wallet
    {
        return $this->walletModel()::query()
            ->where('holder_type', $holder->getMorphClass())
            ->where('holder_id', $holder->getKey())
            ->where('currency', $currency)
            ->first();
    }

    /* ----------------------------------------------------------------------
     | Public operations
     | ---------------------------------------------------------------------- */

    public function credit(Wallet $wallet, int|float|string $amount, string|\BackedEnum $type = TransactionType::CREDIT, ?Model $operation = null, ?Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = []): WalletTransaction
    {
        return $this->applyMovement($wallet, false, $amount, $fee, $type, $operation, $causer, $description, $reference, $extra, true, true);
    }

    public function debit(Wallet $wallet, int|float|string $amount, string|\BackedEnum $type = TransactionType::DEBIT, ?Model $operation = null, ?Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = []): WalletTransaction
    {
        return $this->applyMovement($wallet, true, $amount, $fee, $type, $operation, $causer, $description, $reference, $extra, true, true);
    }

    public function refund(Wallet $wallet, int|float|string $amount, Model $operation, ?Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = []): WalletTransaction
    {
        return $this->applyMovement($wallet, false, $amount, $fee, TransactionType::REFUND, $operation, $causer, $description, $reference, $extra, true, true);
    }

    public function reverse(WalletTransaction $transaction, ?Model $causer = null, ?string $description = null, array $extra = []): WalletTransaction
    {
        // transfer() commits both legs (transfer_out/transfer_in) atomically in one
        // outer transaction, so the pair is never partially recorded. But reverse()
        // only ever touches one wallet/transaction, so reversing a single leg would
        // unbalance the pair (the other wallet keeps its side of the transfer).
        // Refuse outright rather than silently leaving the system unbalanced; the
        // caller can move the funds back with a compensating transfer() instead.
        if (in_array($transaction->type, [TransactionType::TRANSFER_OUT->value, TransactionType::TRANSFER_IN->value], true)) {
            throw InvalidOperationException::cannotReverseTransferLeg($transaction->getKey(), $transaction->type);
        }

        /** @var Wallet $wallet */
        $wallet = $this->walletModel()::query()->findOrFail($transaction->wallet_id);

        $netMinor = abs((int) $transaction->getRawOriginal('net_amount'));
        $amount = Money::toMajor($netMinor, $wallet->currency);

        // Opposite direction; corrections bypass limits, the balance floor, and the
        // active check (a movement must stay reversible after the wallet is retired).
        // The deterministic reference 'rev_<id>' is unique per wallet, so it
        // identifies the one allowed reversal of that transaction: a second reverse
        // (even by a different causer) hits the per-wallet uniqueness check inside
        // the FOR UPDATE lock and throws DuplicateReferenceException rather than
        // re-crediting.
        return $this->applyMovement($wallet, !$transaction->debit, $amount, 0.0, TransactionType::REVERSE, $transaction, $causer, $description ?? "Reversal of transaction #{$transaction->getKey()}", 'rev_'.$transaction->getKey(), $extra, enforceLimits: false, enforceBalance: false, enforceActive: false);
    }

    /**
     * Move funds between two same-currency wallets in one atomic transaction.
     *
     * The optional `fee` is charged to the sender on top of the amount: the
     * sender's wallet loses `amount + fee` while the receiver gains the full
     * `amount`. The fee leaves the system (it is not credited anywhere) — model a
     * processor/service cut this way, or pass `fee: 0` for a 1:1 move.
     *
     * Pass `reference` to make the transfer idempotent: it keys the debit leg on
     * `$from` (and the credit leg on `$to`), so a replayed transfer with the same
     * reference hits the per-wallet uniqueness guard on the sender and rolls the
     * whole transfer back with DuplicateReferenceException instead of moving money
     * twice. Both legs share the reference, so it also doubles as a lookup key for
     * the pair.
     *
     * @return array{0: WalletTransaction, 1: WalletTransaction}
     */
    public function transfer(Wallet $from, Wallet $to, int|float|string $amount, ?Model $causer = null, int|float|string $fee = 0.0, ?string $description = null, ?string $reference = null, array $extra = []): array
    {
        if ($from->currency !== $to->currency) {
            throw new CurrencyMismatchException($from->currency, $to->currency);
        }

        if ($from->is($to)) {
            throw InvalidOperationException::sameWalletTransfer($from->getKey());
        }

        // Fail fast on bad input before acquiring any row locks.
        $this->validateAmount($amount);
        $this->validateAmount($fee, allowZero: true);
        $this->guardLength('reference', $reference, static::REFERENCE_MAX_LENGTH);

        $model = $this->walletModel();

        return DB::transaction(function () use ($from, $to, $amount, $causer, $fee, $description, $reference, $extra, $model) {
            // Lock both rows up front in deterministic id order to avoid deadlocks.
            $model::query()
                ->whereIn('id', [$from->getKey(), $to->getKey()])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $debit = $this->applyMovement($from, true, $amount, $fee, TransactionType::TRANSFER_OUT, $to, $causer, $description ?? "Transfer to wallet {$to->ref}", $reference, $extra, true, true);

            $credit = $this->applyMovement($to, false, $amount, 0.0, TransactionType::TRANSFER_IN, $from, $causer, $description ?? "Transfer from wallet {$from->ref}", $reference, $extra, true, true);

            return [$debit, $credit];
        }, $this->attempts());
    }

    /* ----------------------------------------------------------------------
     | Core pipeline
     | ---------------------------------------------------------------------- */

    protected function applyMovement(Wallet $wallet, bool $debit, int|float|string $amount, int|float|string $fee, string|\BackedEnum $type, ?Model $operation, ?Model $causer, ?string $description, ?string $reference, array $extra, bool $enforceLimits, bool $enforceBalance, bool $enforceActive = true): WalletTransaction
    {
        $this->validateAmount($amount);
        $this->validateAmount($fee, allowZero: true);
        $this->guardLength('type', TransactionType::normalize($type), static::TYPE_MAX_LENGTH);
        $this->guardLength('description', $description, static::DESCRIPTION_MAX_LENGTH);
        $this->guardLength('reference', $reference, static::REFERENCE_MAX_LENGTH);
        $this->guardExtra($extra);

        $walletModel = $this->walletModel();

        return DB::transaction(function () use ($wallet, $walletModel, $debit, $amount, $fee, $type, $operation, $causer, $description, $reference, $extra, $enforceLimits, $enforceBalance, $enforceActive): WalletTransaction {
            // One instant for the whole movement, so the daily-usage enforcement
            // read and the usage write resolve to the same calendar day even if the
            // wall clock crosses midnight between them.
            $at = now()->toImmutable();

            /** @var Wallet $locked */
            $locked = $walletModel::query()->whereKey($wallet->getKey())->lockForUpdate()->firstOrFail();

            // Reversals are corrections that must apply even to a retired wallet, so
            // they skip the active check (as well as limits and the balance floor).
            if ($enforceActive) {
                $locked->checkActive();
            }

            // Uniqueness: a reference is unique per wallet, so reusing one is
            // rejected outright. The check runs inside the wallet's FOR UPDATE lock
            // (which serializes movements on this wallet) and uses the
            // (wallet_id, reference) unique index via an existence-only query, so it
            // neither full-scans nor hydrates the existing row.
            if ($reference !== null && $this->referenceExists($locked, $reference)) {
                throw DuplicateReferenceException::for($locked, $reference);
            }

            $currency = $locked->currency;
            $amountMinor = Money::toMinor($amount, $currency);
            $feeMinor = Money::toMinor($fee, $currency);

            // Reject an amount that is positive in major units but rounds to zero
            // minor units (e.g. 0.004 USD). Otherwise it would record a no-op
            // 0-value transaction and silently consume any idempotency reference.
            if ($amountMinor <= 0) {
                throw InvalidAmountException::belowMinorUnit($amount, $currency);
            }

            if (!$debit && $feeMinor > $amountMinor) {
                throw InvalidAmountException::feeExceedsAmount(
                    Money::toMajor($amountMinor, $currency),
                    Money::toMajor($feeMinor, $currency)
                );
            }

            // Magnitude is the wallet's actual balance impact, which is what
            // limits are checked against: a debit moves amount + fee out, a credit
            // moves amount - fee in. So a fee can push a debit over its max bound
            // or pull a credit under its min bound — limits govern the net movement,
            // not the bare amount.
            $signedMinor = $debit ? -($amountMinor + $feeMinor) : ($amountMinor - $feeMinor);
            $magnitude = abs($signedMinor);

            if ($enforceLimits) {
                $debit
                    ? $this->enforceDebitLimits($locked, $magnitude, $at)
                    : $this->enforceCreditLimits($locked, $magnitude, $at);
            }

            // Debit-only: a credit's signedMinor is never negative (fee can't
            // exceed amount, checked above), so a credit can never push balance
            // further below min_balance — only toward or past it. Checking it
            // there would only ever block a wallet from recovering once it's
            // already below floor (e.g. after a reverse(), which bypasses this
            // check by design), never prevent the floor from being breached.
            if ($enforceBalance && $debit) {
                $locked->checkBalanceAvailable($signedMinor);
            }

            // Keep every stored minor value within the exact-integer range so the
            // balance round-trips through the MoneyCast float boundary without
            // silent precision loss. This is a storage-integrity guard, not a
            // business rule, so it applies even to reversals (which bypass limits
            // and the floor). The running sum can't overflow PHP's int here: every
            // prior write kept the balance within MAX_SAFE_MINOR.
            $newBalanceMinor = $locked->balanceMinor() + $signedMinor;
            if (abs($newBalanceMinor) > Money::MAX_SAFE_MINOR) {
                throw InvalidAmountException::balanceOverflow(Money::toMajor($newBalanceMinor, $currency));
            }

            $txn = $this->writeTransaction($locked, $debit, $amountMinor, $feeMinor, $signedMinor, $type, $operation, $causer, $description, $reference, $extra);

            $locked->setBalanceMinor($newBalanceMinor);
            $locked->save();

            // Daily usage exists only to enforce daily limits, so a movement that
            // bypasses limits (reverse()) records none: a correction is not volume.
            // Both trackers agree — LedgerSumUsage excludes reverse rows to match.
            if ($enforceLimits) {
                $this->usage->record($locked, $debit, $magnitude, $at);
            }

            TransactionRecorded::dispatch($txn, $locked);

            // $debit is exactly "this movement decreases balance" (a debit's
            // signedMinor is always strictly negative; a credit's is always >= 0,
            // fee can't exceed amount — enforced above), so it's the correct,
            // name-agnostic gate here. Keying off operation type instead would be
            // wrong: refund() is a credit-direction movement despite its name, and
            // reverse() can be either direction depending on what it undoes.
            if ($debit) {
                $this->maybeWarnLowBalance($locked, $txn);
            }

            return $txn;
        }, $this->attempts());
    }

    /**
     * Fire LowBalanceWarning when this movement leaves the wallet at or below
     * its configured threshold. Both modes are derived purely from this single
     * movement's own balance_before/balance_after (already computed above) and
     * the wallet's threshold — no extra "already warned" state to store or race
     * on: 'once' re-arms for free the next time balance recovers above the
     * threshold and crosses below it again, because the ledger itself is the
     * source of truth for "before".
     */
    protected function maybeWarnLowBalance(Wallet $wallet, WalletTransaction $txn): void
    {
        $thresholdMinor = $wallet->lowBalanceThresholdMinor();

        if ($thresholdMinor === null) {
            return;
        }

        $balanceAfterMinor = (int) $txn->getRawOriginal('balance_after');

        if ($balanceAfterMinor > $thresholdMinor) {
            return;
        }

        $balanceBeforeMinor = (int) $txn->getRawOriginal('balance_before');
        $mode = $wallet->lowBalanceMode();

        if ($mode === LowBalanceMode::ONCE && $balanceBeforeMinor <= $thresholdMinor) {
            return;
        }

        $currency = $wallet->currency;

        LowBalanceWarning::dispatch(
            $wallet,
            $txn,
            Money::toMajor($thresholdMinor, $currency),
            Money::toMajor($balanceBeforeMinor, $currency),
            Money::toMajor($balanceAfterMinor, $currency),
            $mode,
        );
    }

    protected function writeTransaction(Wallet $wallet, bool $debit, int $amountMinor, int $feeMinor, int $signedMinor, string|\BackedEnum $type, ?Model $operation, ?Model $causer, ?string $description, ?string $reference, array $extra): WalletTransaction
    {
        $model = $this->transactionModel();

        $balanceBefore = $wallet->balanceMinor();
        $balanceAfter = $balanceBefore + $signedMinor;

        // A caller-supplied reference is the idempotency key; otherwise mint a
        // unique one so every row carries a stable, non-null `reference`.
        $isIdempotencyKey = $reference !== null;
        $reference ??= $this->generateReference();

        /** @var WalletTransaction $txn */
        $txn = new $model;
        $txn->forceFill([
            'wallet_id' => $wallet->getKey(),
            'currency' => $wallet->currency,
            'type' => TransactionType::normalize($type),
            'debit' => $debit,
            'description' => $description,
            'reference' => $reference,
            'extra' => $extra ?: null,
            'operation_type' => $operation?->getMorphClass(),
            'operation_id' => $operation?->getKey(),
            'causer_type' => $causer?->getMorphClass(),
            'causer_id' => $causer?->getKey(),
        ]);
        $txn->setMoneyMinor([
            'amount' => $amountMinor,
            'fee' => $feeMinor,
            'net_amount' => $signedMinor,
            'balance_before' => $balanceBefore,
            'balance_after' => $balanceAfter,
        ]);

        try {
            $model::scopedMutation(fn () => $txn->save());
        } catch (QueryException $e) {
            // Uniqueness backstop for the race the in-transaction pre-check can't
            // see: a concurrent insert won the (wallet_id, reference) unique index
            // with the same caller reference. Surface it as a clear duplicate rather
            // than a raw DB error. (Auto-generated ULIDs don't take this branch — a
            // collision there is genuinely exceptional, so the original error stands.)
            if ($isIdempotencyKey && $this->referenceExists($wallet, $reference)) {
                throw DuplicateReferenceException::for($wallet, $reference);
            }
            throw $e;
        }

        return $txn;
    }

    /* ----------------------------------------------------------------------
     | Limit enforcement
     | ---------------------------------------------------------------------- */

    protected function enforceDebitLimits(Wallet $wallet, int $magnitude, CarbonInterface $at): void
    {
        $res = $this->limits->resolve($wallet, $wallet->currency);

        $this->enforceBounds($wallet, $magnitude, true, $res->min, $res->max, $res->dailyMax, $at, $res->minRule, $res->maxRule, $res->dailyMaxRule);
    }

    protected function enforceCreditLimits(Wallet $wallet, int $magnitude, CarbonInterface $at): void
    {
        $bounds = CreditLimits::for($wallet->currency);

        $this->enforceBounds($wallet, $magnitude, false, $bounds['min'], $bounds['max'], $bounds['daily_max'], $at);
    }

    /**
     * Shared per-transaction (min/max) and daily-max enforcement for both
     * directions. The min/max/dailyMax rules are the matched WalletLimit rows for
     * debit (so the thrown exception can cite the exact row) and null for credit,
     * which is config-only with no DB row. $debit selects which daily counter the
     * projection is checked against.
     */
    protected function enforceBounds(Wallet $wallet, int $magnitude, bool $debit, ?int $min, ?int $max, ?int $dailyMax, CarbonInterface $at, ?WalletLimit $minRule = null, ?WalletLimit $maxRule = null, ?WalletLimit $dailyMaxRule = null): void
    {
        if ($min !== null && $magnitude < $min) {
            $this->breachTransaction($wallet, $magnitude, 'min', $minRule);
        }
        if ($max !== null && $magnitude > $max) {
            $this->breachTransaction($wallet, $magnitude, 'max', $maxRule);
        }

        $current = $this->usage->total($wallet, $debit, $at);
        $projected = $current + $magnitude;

        if ($dailyMax !== null && $projected > $dailyMax) {
            $this->breachDaily($wallet, $magnitude, $current, 'max', $dailyMaxRule);
        }
    }

    protected function breachTransaction(Wallet $wallet, int $magnitude, string $bound, ?WalletLimit $rule): void
    {
        $e = TransactionLimitExceededException::make($wallet, $magnitude, $bound, $rule);
        LimitBreached::dispatch($wallet, $e);

        throw $e;
    }

    protected function breachDaily(Wallet $wallet, int $magnitude, int $dailyTotal, string $bound, ?WalletLimit $rule): void
    {
        $e = DailyLimitExceededException::make($wallet, $magnitude, $dailyTotal, $bound, $rule);
        LimitBreached::dispatch($wallet, $e);

        throw $e;
    }

    /* ----------------------------------------------------------------------
     | Helpers
     | ---------------------------------------------------------------------- */

    /**
     * The configured Wallet model class (host apps may bind a subclass via
     * config('wallet.models.wallet')).
     *
     * @return class-string<Wallet>
     */
    protected function walletModel(): string
    {
        return config('wallet.models.wallet', Wallet::class);
    }

    /**
     * The configured WalletTransaction model class.
     *
     * @return class-string<WalletTransaction>
     */
    protected function transactionModel(): string
    {
        return config('wallet.models.transaction', WalletTransaction::class);
    }

    /**
     * Whether this wallet already has a transaction with the given reference.
     * Scoped to the wallet (the reference is unique per wallet) and resolved with
     * an existence-only query (`SELECT 1 ... LIMIT 1`) that rides the
     * (wallet_id, reference) unique index — no full scan, no row hydration.
     */
    protected function referenceExists(Wallet $wallet, string $reference): bool
    {
        return $this->transactionModel()::query()
            ->where('wallet_id', $wallet->getKey())
            ->where('reference', $reference)
            ->exists();
    }

    /**
     * Reject a caller-supplied string that would overflow its column, with a
     * typed exception instead of a database error. No-op for null values.
     */
    protected function guardLength(string $attribute, ?string $value, int $max): void
    {
        if ($value !== null && mb_strlen($value) > $max) {
            throw InvalidAttributeException::tooLong($attribute, $value, $max);
        }
    }

    /**
     * Reject an oversized `extra` JSON bag up front (a typed exception instead of
     * letting an unbounded blob reach the JSON column). No-op for an empty bag or
     * one that isn't JSON-encodable here — the array cast handles the latter.
     *
     * @param  array<string, mixed>  $extra
     */
    protected function guardExtra(array $extra): void
    {
        if ($extra === []) {
            return;
        }

        $encoded = json_encode($extra);

        if ($encoded !== false && mb_strlen($encoded) > static::EXTRA_MAX_LENGTH) {
            throw InvalidAttributeException::tooLong('extra', $encoded, static::EXTRA_MAX_LENGTH);
        }
    }

    protected function validateAmount(int|float|string $amount, bool $allowZero = false): void
    {
        if (is_string($amount) && !is_numeric($amount)) {
            throw InvalidAmountException::notNumeric($amount);
        }

        $value = (float) $amount;

        if (!is_finite($value)) {
            throw InvalidAmountException::notFinite($value);
        }
        if ($allowZero ? $value < 0 : $value <= 0) {
            throw InvalidAmountException::notPositive($value);
        }
    }

    protected function generateRef(): string
    {
        return config('wallet.ref_prefix', 'wlt_').Str::lower((string) Str::ulid());
    }

    /**
     * Mint a unique, non-null reference for a transaction the caller didn't key.
     * ULID is time-ordered (good index locality on a hot ledger) and matches the
     * wallet `ref` scheme.
     */
    protected function generateReference(): string
    {
        return config('wallet.transaction_ref_prefix', 'txn_').Str::lower((string) Str::ulid());
    }

    protected function attempts(): int
    {
        // Already inside a transaction (e.g. a transfer leg)? Let the outermost
        // transaction own the deadlock retry — a deadlock aborts the whole stack,
        // so retrying a nested savepoint would be wasted (and would multiply the
        // configured attempts at each level).
        if (DB::transactionLevel() > 0) {
            return 1;
        }

        return max(1, (int) config('wallet.transaction_attempts', 3));
    }
}
