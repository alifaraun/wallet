# Changelog

All notable changes to `alifaraun/wallet` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Initial release: multi-currency wallets, polymorphic holders, debit/credit/transfer/reverse/refund
  operations, direction-aware limits (DB hierarchy for debit, config for credit), per-wallet overdraft,
  pessimistic-lock concurrency, O(1) daily-usage tracking, swappable currency repository, and an
  events-based notification hook.
- `extra` JSON column on `wallets`, settable via `createWallet()`/`walletOrCreate()`, for app-specific
  per-wallet metadata.
- `USDT` added to the default currency config (6 decimals).
- `WalletHolder::walletOrFail()` — fetch a holder's wallet or throw `WalletNotFoundException`.
- `credit`/`debit`/`refund`/`transfer` accept amounts and fees as `int|float|string`; a non-numeric
  string now throws `InvalidAmountException` instead of a raw `TypeError`.
- `currency` is now optional on `createWallet()`/`walletOrCreate()`/`wallet()`/`walletOrFail()`,
  falling back to `config('wallet.default_currency')`. That key now has **no hardcoded default** (set
  `WALLET_DEFAULT_CURRENCY`); omitting a currency while it is unset throws the new
  `MissingDefaultCurrencyException` instead of silently picking a currency.
- `transaction_ref_prefix` config (default `txn_`) for auto-generated transaction references.
- `InvalidAttributeException` — caller-supplied strings (`reference`, `type`, `description`, wallet
  `name`/`ref`) are length-checked up front, so an over-long value throws a typed exception instead of
  surfacing as a raw database error.
- `DuplicateReferenceException` — reusing a `reference` already present on a wallet is now rejected with a
  typed exception (carrying `getReference()` / `getWallet()`) instead of silently replaying. Enforced by an
  existence-only pre-check inside the wallet lock and the `(wallet_id, reference)` unique index as a race
  backstop.
- `transfer()` now accepts an optional `reference` (idempotency key). It keys both legs, so a replayed
  transfer is rejected at the sender with `DuplicateReferenceException` and the whole transfer rolls back
  instead of moving money twice.
- `Money::toMinor()` now rejects amounts beyond the **safe-integer range** (±2**53, `Money::MAX_SAFE_MINOR`)
  with `InvalidAmountException` instead of silently wrapping/zeroing — or, between 2**53 and 2**63, storing a
  value the float-based `MoneyCast` could no longer read back exactly. Every stored minor value (amount, fee,
  net_amount, balance) is therefore guaranteed to round-trip through the float boundary without precision loss.
- Currency `decimals` are now capped at `Money::MAX_DECIMALS` (15). A precision too high to represent exactly
  on the float boundary (e.g. 18-decimal "wei"-style currencies) is rejected the moment the currency is read,
  rather than corrupting ordinary amounts one transaction at a time. Both the config and Eloquent currency
  repositories enforce this.
- A movement whose **resulting balance** would leave the safe-integer range now throws
  `InvalidAmountException::balanceOverflow()` before anything is written (applies even to `reverse()`, which
  otherwise bypasses business rules — this is a storage-integrity guard).
- Caller-supplied `extra` JSON bags (on wallets and transactions) are size-capped at
  `WalletManager::EXTRA_MAX_LENGTH` (65535 encoded chars); an oversized bag throws `InvalidAttributeException`
  up front instead of letting an unbounded blob reach the JSON column.
- `ConfigCurrencyRepository` now validates each currency's `decimals` (non-negative integer) and throws a
  clear error on a malformed entry instead of letting `(int) null` resolve to `0` and corrupt amounts.
- `createWallet()` now rejects a non-finite `minBalance` with `InvalidAmountException` (a negative floor is
  still allowed for overdraft).
- `DuplicateWalletLimitException` — at most one `wallet_limits` row may exist per `(wallet_id, holder_type,
  currency)` scope, active or not; creating a second row for the same scope is rejected outright instead of
  silently resolving by insertion order. Update the existing row (and toggle `is_active` on it) instead of
  adding another. No DB-level unique index backs this (`NULL` isn't distinct-comparable to itself in a
  unique constraint, so the global/holder-type tiers can't be constrained that way without sentinel values
  in place of `NULL`); enforced at the model level via `creating`/`updating` events instead, which is an
  acceptable gap for these low-frequency admin-managed rows.
- **Low balance warning.** Wallets gain a nullable `low_balance_threshold` (disabled by default) and
  `low_balance_mode` (`'once'` or `'always'`, falling back to `config('wallet.low_balance.default_mode')`
  when unset). The new `LowBalanceWarning` event fires after commit (same guarantee as
  `TransactionRecorded`) whenever a balance-decreasing movement — `debit`, the `transfer_out` leg, or a
  `reverse()` that undoes a credit — leaves the wallet at or below its threshold. `once` fires only on the
  crossing itself (re-arming once balance recovers above the threshold); `always` fires on every qualifying
  movement. Both modes are derived purely from that single movement's own `balance_before`/`balance_after`
  — no extra "already warned" state to store or race on. `createWallet()`/`walletOrCreate()` accept the new
  `lowBalanceThreshold`/`lowBalanceMode` parameters; both are also editable post-creation via
  `$wallet->update([...])`.

### Changed

- **Supported versions: PHP 8.1+ on Laravel 10.** Models declare casts via the `protected $casts` property
  (instead of the Laravel 11-only `casts()` method); the two internal `: true` literal return types were
  relaxed to `: bool` for PHP 8.1; and the `wallets()` relation PHPDoc uses Laravel 10's single-argument
  `MorphMany<Wallet>` generic. CI runs the PHP 8.1–8.3 × Laravel 10 matrix.
- **The supported framework, Laravel 10, is in security-maintenance EOL.** `composer audit` therefore reports
  advisories against `laravel/framework` itself (pulled into the dev/test environment via
  `orchestra/testbench`, and the framework the host app already runs). These are framework-version advisories,
  not issues in this package's own code, and a host application controls its own framework patch level. The
  package ships no `composer audit` suppression and does not run `composer audit` in CI, so the report you see
  is unfiltered; clear it by moving the host app — and this package's Laravel support — onto a maintained
  framework release.
- **Removed the unimplemented daily-minimum limit.** The `daily_default_min` (debit) / `daily_min` (credit)
  config keys, the `wallet_limits.daily_min_amount` column, and the runtime guard that threw
  `InvalidOperationException` when either was set are gone. A daily *minimum* was never enforced — only
  rejected — so it was a confusing placeholder. Per-transaction `min`/`default_min` floors and all daily
  *maximums* are unchanged. (Pre-release migration edit — no published version shipped the column.)
- **Removed per-transaction-type scoping from debit limits.** The `wallet_limits.type` column, the
  `LimitResolver::resolve()` `$type` parameter, and the type-specific/wildcard per-field merge are gone — a
  debit limit rule now applies to every transaction type uniformly. The tier walk (specific wallet ->
  holder-type default -> global default -> config fallback) is unchanged. (Pre-release migration edit — no
  published version shipped the column.)
- **Removed the `wallet_limits.priority` column.** It only ever broke ties between multiple active rows
  matching the same scope, and `DuplicateWalletLimitException` now makes that impossible — at most one row
  per `(wallet_id, holder_type, currency)` scope can exist at all, so there is never a tie to break. Rows
  are now ordered by `id` alone (most-recently-created wins) purely as a defensive fallback in case a row
  bypasses the model guard via a raw insert. (Pre-release migration edit — no published version shipped the
  column.)
- **Foreign keys on `wallet_transactions.wallet_id` and `wallet_daily_usage.wallet_id` are now
  `ON DELETE RESTRICT` (was `CASCADE`).** A DB-level cascade bypassed the model immutability guard and would
  silently wipe the ledger when a wallet was deleted. Retire wallets with `is_active = false`; a hard-delete
  now requires clearing history first. (Pre-release migration edit — no published version shipped the
  cascade.)
- Removed `currency`, `holder_type`, `holder_id`, `balance` and `ref` from `Wallet::$fillable` so they can't
  be mass-assigned from request input (changing a wallet's currency would reinterpret its stored minor-unit
  balance at a different precision; `ref` is the wallet's stable identity key). They are still set once by
  the manager via `forceFill()`. `name`, `min_balance`, `is_active` and `extra` remain (or, for
  `min_balance`, are newly) mass-assignable, so a wallet's floor, label, active state and metadata can be
  edited post-creation via `$wallet->update([...])`.
- The transfer `fee` is documented as charged to the sender on top of the amount (sender pays
  `amount + fee`, receiver gets `amount`); the fee leaves the system.
- **`transaction_attempts` now defaults to `3` (was `1`).** Deadlock/lock-wait auto-retry is on out of the
  box; a retry is safe because the whole movement rolls back first. Set `WALLET_TRANSACTION_ATTEMPTS=1` to
  opt out, or raise it under heavy contention.
- **Reversals no longer count toward daily usage in either direction.** A reversal is a correction, not
  volume, and already bypasses the limits — so it now also records no daily usage (it neither inflates the
  opposite direction nor decrements the original). Both trackers agree: `CounterTableUsage` records nothing
  for a `reverse()`, and `LedgerSumUsage` excludes `reverse` rows from its `SUM()`. (Previously a reversal
  recorded gross usage on the opposite direction, which could push later legitimate movements over a daily
  maximum purely on correction volume.)

- Renamed the transaction `merchant_reference` column/argument to **`reference`**, made it **non-null**
  and **unique per wallet** (`(wallet_id, reference)`). When no reference is supplied, a unique ULID is
  generated, so every transaction has a stable public identifier. Reusing a reference on a wallet is
  **rejected** (`DuplicateReferenceException`) — **independent of the causer** — rather than replaying.
- A transaction can be reversed **at most once**: `reverse()` uses a deterministic per-wallet reference
  (`rev_<id>`), so a second reverse — regardless of the causer — throws `DuplicateReferenceException`
  instead of crediting back twice.

### Fixed

- `reverse()` now rejects a `transfer_out`/`transfer_in` transaction outright with `InvalidOperationException`, instead of reversing that one leg and unbalancing the pair (the other wallet's matching leg was previously left untouched, since `transfer()` commits both legs atomically and `reverse()` only ever touches one wallet). Undo a transfer with a compensating `transfer()` in the opposite direction instead.
- The `min_balance` floor is now only enforced on **debits**. A credit's net movement can never be negative
  (fee can't exceed amount), so it can never push balance further below the floor — checking it there only
  ever blocked a wallet from recovering once already below floor (reachable via `reverse()`, which bypasses
  the floor by design), turning a temporary dip into a stuck wallet that needed one lump-sum credit instead
  of allowing partial repayment.
- The unique `(wallet_id, reference)` index closes the NULL-causer gap that the old composite index on
  `(merchant_reference, causer_type, causer_id)` left open.
- Nested transactions (transfer legs) no longer multiply `transaction_attempts` retries; the outermost
  transaction owns the deadlock retry.
- An amount that is positive in major units but rounds to **zero** minor units (e.g. `0.004` USD) is now
  rejected with `InvalidAmountException` instead of recording a silent no-op transaction and consuming any
  caller-supplied idempotency `reference`.
- `reverse()` now bypasses the active-wallet check (as well as limits and the balance floor), so a movement
  can still be corrected after its wallet is deactivated (`is_active = false`); previously this threw
  `WalletNotActiveException`.
- `LedgerSumUsage` now computes the daily window in the app timezone (matching how `created_at` is stored)
  instead of UTC. Under a non-UTC `app.timezone`, movements near the day boundary were misattributed and
  could slip past daily maximums; the default `CounterTableUsage` was unaffected.
- The daily-usage enforcement read and the usage write now share a single instant captured per movement
  (threaded into `DailyUsageTracker::total()`/`record()`), so a wall-clock tick across midnight mid-transaction
  can no longer split them across two calendar days and misattribute a boundary movement.
- `Money::toMinor()`'s overflow guard was tightened from the int/BIGINT boundary (`2**63`) to the exact-float
  boundary (`2**53`); past `2**53` a float can't represent every integer, so both the conversion and any later
  `MoneyCast` read would lose precision. Storing only exactly-representable minor values fixes that latent
  read-back drift.
- `createWallet()` length-checks the `currency` code (≤ 10) up front, so an over-long code throws
  `InvalidAttributeException` instead of a raw database error.
