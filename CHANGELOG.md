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

### Changed

- Renamed the transaction `merchant_reference` column/argument to **`reference`**, made it **non-null**
  and **unique per wallet** (`(wallet_id, reference)`). When no reference is supplied, a unique ULID is
  generated, so every transaction has a stable public identifier. Reusing a reference on a wallet is
  **rejected** (`DuplicateReferenceException`) — **independent of the causer** — rather than replaying.
- A transaction can be reversed **at most once**: `reverse()` uses a deterministic per-wallet reference
  (`rev_<id>`), so a second reverse — regardless of the causer — throws `DuplicateReferenceException`
  instead of crediting back twice.

### Fixed

- The unique `(wallet_id, reference)` index closes the NULL-causer gap that the old composite index on
  `(merchant_reference, causer_type, causer_id)` left open.
- Nested transactions (transfer legs) no longer multiply `transaction_attempts` retries; the outermost
  transaction owns the deadlock retry.
