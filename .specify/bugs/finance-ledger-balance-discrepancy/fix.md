# Bug Fix: finance-ledger-balance-discrepancy — Fixture Balance Inconsistency

- **Slug**: finance-ledger-balance-discrepancy
- **Status**: fixed (fixture mechanism only; historical data unrepaired)
- **Date**: 2026-12-02
- **Related tasks**: T038, T040, T041, T044

## Summary

Corrected the confirmed fixture-integrity defect in `tests/Fixture/seed-finance-holder-demo.php` where the seeded account `balance_minor` was hardcoded independently of the persisted movement chain. The confirmed discrepancy component traced to this fixture is **800,000 IRR** on holder 01's IRR account (`demo-holder-01`, public_id `f0110000-0000-4000-8000-000000000301`).

No application financial logic was modified. No historical demonstration records were altered. The remaining historical divergences (2x 36,000 IRR at movements 6846 and 7456) remain unreproduced and require separate provenance evidence.

## Root Cause

`seed-finance-holder-demo.php:472` set `pettycash_accounts.balance_minor = 1,700,000` for holder 01's IRR account as a hardcoded value, while the fixture's own movement chain (charges 2,000,000 + 500,000 − consumptions 300,000 − 500,000) also totals 1,700,000. The two values agreed within the fixture file, but the hardcoding meant any future modification to movements without a corresponding balance update would silently produce inconsistency. When `reconstruct-demo-dataset.py` subsequently ran `AccountService::charge()` on the same account, it read the hardcoded `balance_minor = 1,700,000` and produced movement 6846 with `balance_after_minor = 2,200,000` instead of the chain-correct 3,000,000 — an 800,000 IRR error.

## Changes to Source Code

### `tests/Fixture/seed-finance-holder-demo.php`

Three changes:

| Location | Before | After | Reason |
|----------|--------|-------|--------|
| Step 4: account creation (lines ~470-486) | `balanceMinor` hardcoded per account (e.g. 1700000, 800000, -300000, ...) | `balanceMinor => 0` for all accounts | Balances are derived from the movement chain, never hardcoded |
| After Step 6: new reconciliation block | (absent) | Computes `balance_minor` from the sum of signed f011 movement amounts per account; validates every f011 movement's `balance_after_minor` against the running balance chain; aborts with a visible error on any mismatch; then persists derived `balance_minor` to the accounts table | Ensures account balances always agree with the movement chain by construction |
| New function: `assertFinancialInvariants()` | (absent) | Standalone validation function that returns a list of error messages for any f011 account/movement invariant violation (balance_after chain breakage or balance_minor vs movement-chain mismatch). Does not modify data, does not abort — intended for test usage. | Enables regression tests to verify fixture integrity independently |

The reconciliation block validates only f011-namespaced movements (`public_id LIKE 'f011%'`). Non-f011 movements on f011 accounts (e.g. from `reconstruct-demo-dataset.py`) are not managed by the fixture and are excluded from validation.

## Database Identity

- Target database: `nextcloud_iso_test` (confirmed via `SELECT DATABASE()`)
- Protected database: `nextcloud` (not modified)
- All fixture writes are scoped to the `f011` public-ID namespace
- Isolation assertion (`assertForeignRowsUntouched`) confirms no non-f011 rows are modified

## Files Changed

- `tests/Fixture/seed-finance-holder-demo.php` — fixture balance derivation + validation
- `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` — NEW: fixture-integrity regression tests
- `.specify/bugs/finance-ledger-balance-discrepancy/fix.md` — this file
- `.specify/bugs/finance-ledger-balance-discrepancy/test.md` — test documentation

## Verification

Fixture integrity test: `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php`

**18 assertions passed, 0 failed.**

| Check | Result |
|-------|--------|
| Database is `nextcloud_iso_test` (not production) | PASS |
| First fixture run succeeds (exit 0) | PASS |
| No financial invariant violations after first run | PASS |
| 9 f011 accounts created | PASS |
| 17 f011 movements created | PASS |
| Holder 01 IRR balance_minor = 1,700,000 (derived) | PASS |
| No non-f011 rows modified by first run | PASS |
| Second fixture run succeeds (idempotent) | PASS |
| No duplicate movements on second run (17 → 17) | PASS |
| No invariant violations after second run | PASS |
| No non-f011 rows modified by second run | PASS |
| Corrupted balance (999999) detected by validation | PASS |
| Corruption error references holder 01 IRR account | PASS |
| Invariants pass after balance restoration | PASS |
| Broken balance_after chain detected by validation | PASS |
| Fixture re-run after corruption self-corrects | PASS |
| Invariants pass after self-correction | PASS |

## Read-Only Reconstruction Plan

The current 20-sheet, 100-transaction demonstration dataset remains **untouched** in this batch. The following plan is prepared for future owner-authorized execution only.

### Exact fixture-owned records affected

All rows with `public_id LIKE 'f011%'` across:
- `oc_pettycash_accounts` — 9 accounts (6 holders, multi-currency)
- `oc_pettycash_account_movements` — 17 movements (charges and consumptions)
- `oc_pettycash_sheets` — 9 sheets (sheet01a–01d, sheet02a, sheet03a–06a)
- `oc_pettycash_transactions` — 13 transactions
- `oc_pettycash_transaction_revisions` — 13 revisions
- `oc_pettycash_workflow_decisions` — 36 decisions
- `oc_pettycash_evidence` — 3 evidence rows
- `oc_pettycash_cost_centers` — 1 row
- `oc_pettycash_expense_types` — 2 rows
- `oc_pettycash_role_assignments` — 6 rows

### Accounts and dependent financial history

| Account | Public ID | Holder | Currency | Derived balance_minor |
|---------|-----------|--------|----------|----------------------|
| acct01_irr | f011...0301 | demo-holder-01 | IRR | 1,700,000 |
| acct02_irr | f011...0302 | demo-holder-02 | IRR | 800,000 |
| acct02_usd | f011...0303 | demo-holder-02 | USD | 25,000 |
| acct02_eur | f011...0304 | demo-holder-02 | EUR | 17,500 |
| acct03_irr | f011...0305 | demo-holder-03 | IRR | -300,000 |
| acct04_irr | f011...0306 | demo-holder-04 | IRR | 0 |
| acct05_usd | f011...0307 | demo-holder-05 | USD | 40,000 |
| acct06_irr | f011...0308 | demo-holder-06 | IRR | 750,000 |
| acct06_usd | f011...0309 | demo-holder-06 | USD | 10,000 (inactive) |

### Backup and validated recovery procedure

1. **Before any change**: `mysqldump` (or equivalent) of all `f011%` rows across the business tables above, plus `oc_pettycash_accounts` and `oc_pettycash_account_movements` for f011 accounts.
2. **Store backup**: under `artifacts/backup/f011-fixture-pre-restore-<timestamp>.sql` (inside repository, not `/tmp`).
3. **Run fixture**: `scripts/dev/in-container php tests/Fixture/seed-finance-holder-demo.php` (debug mode required).
4. **Validate**: `assertFinancialInvariants($db)` returns empty; `assertNonF011RowsUntouched` confirms no non-f011 rows changed.
5. **Rollback**: Restore from backup SQL if validation fails.

### Safe cleanup order

If cleanup is ever required, delete in dependency order:
1. `oc_pettycash_evidence` (references transactions/revisions)
2. `oc_pettycash_workflow_decisions` (references transactions/revisions)
3. `oc_pettycash_account_movements` (references accounts/revisions/decisions)
4. `oc_pettycash_transaction_revisions` (references transactions)
5. `oc_pettycash_transactions` (references sheets)
6. `oc_pettycash_sheets` (references accounts)
7. `oc_pettycash_accounts` (references users/currencies)
8. `oc_pettycash_role_assignments` (references cost centers)
9. `oc_pettycash_cost_centers`, `oc_pettycash_expense_types` (standalone)

### Workflow-based regeneration sequence

The fixture uses `f011Upsert` (insert-or-update keyed on `public_id`), so repeated execution is safe: it replaces the fixture set rather than appending. No direct application-service calls are used; all writes are direct SQL upserts within the `f011` namespace.

### Preservation of the approved 20-sheet distribution

The 20-sheet, 100-transaction demonstration dataset (created by `reconstruct-demo-dataset.php`) is **not** part of the f011 fixture namespace and is **not** touched by this fix or by fixture re-execution.

### Reconciliation criteria for every account

For every f011 account:
1. `balance_minor = SUM(signed amount_minor)` over all f011 movements for that account
2. Each f011 movement's `balance_after_minor = previous balance_after_minor + signed amount` (running from 0)
3. `balance_minor = last f011 movement's balance_after_minor` (or 0 if no f011 movements)
4. No non-f011 rows modified (verified by `assertNonF011RowsUntouched`)

## What Was NOT Done

- No application-code modifications (financial engine untouched)
- No financial-rule or settlement-semantics changes
- No existing demonstration account modifications
- No historical balance corrections (872,000 IRR total discrepancy on demo-holder-01 remains as-is)
- No demonstration dataset deletion or reconstruction (20-sheet, 100-transaction dataset preserved)
- No schema changes or migrations
- No authorization or API-contract changes
- No git writes or deployment

## Classification

This fix addresses the **fixture data corruption component** (800,000 IRR at movement 6816) of Classification B. The remaining historical divergences (2x 36,000 IRR at movements 6846 and 7456) are **not** addressed by this fix — they are not reproducible with the current application write path and require separate provenance evidence.
