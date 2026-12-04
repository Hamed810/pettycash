# Bug Test: finance-ledger-balance-discrepancy — Fixture Integrity Regression Tests

- **Slug**: finance-ledger-balance-discrepancy
- **Status**: complete (fixture-integrity tests pass; historical data unrepaired)
- **Date**: 2026-12-02
- **Related tasks**: T038, T040, T041, T044

## Verification Scope

Fixture-integrity regression tests covering the confirmed 800,000 IRR fixture inconsistency, invalid balance-after chain detection, account balance vs reconstructed movement total, duplicate fixture execution, preservation of unrelated financial records, and rejection of inconsistent fixture generation.

The previously successful 54-assertion financial write-path reproduction (`FinanceLedgerBalanceReproductionTest.php`) remains valid evidence and is not repeated here.

## Database Identity

- Target database: `nextcloud_iso_test` (confirmed via `SELECT DATABASE()`)
- Protected database: `nextcloud` (not modified)
- All test writes are scoped to f011-namespaced rows only
- No demonstration accounts or fixture records outside the f011 namespace were modified

## Test File

`tests/Integration/Fixture/FinanceFixtureIntegrityTest.php`

Run command:
```
scripts/dev/in-container --user www-data php tests/Integration/Fixture/FinanceFixtureIntegrityTest.php
```

## Test Results

**18 assertions passed, 0 failed.**

| # | Test | Result |
|---|------|--------|
| 1 | Database is `nextcloud_iso_test` (not production `nextcloud`) | PASS |
| 2 | First fixture run succeeds (exit code 0) | PASS |
| 3 | No financial invariant violations after first run | PASS |
| 4 | 9 f011 accounts created | PASS |
| 5 | 17 f011 movements created | PASS |
| 6 | Holder 01 IRR balance_minor = 1,700,000 (derived from movement chain) | PASS |
| 7 | No non-f011 rows modified by first fixture run | PASS |
| 8 | Second fixture run succeeds (idempotent) | PASS |
| 9 | No duplicate movements on second run (17 → 17) | PASS |
| 10 | No invariant violations after second run | PASS |
| 11 | No non-f011 rows modified by second fixture run | PASS |
| 12 | Corrupted balance (999,999) detected by invariant validation | PASS |
| 13 | Corruption error references holder 01 IRR account balance | PASS |
| 14 | Invariants pass after balance restoration | PASS |
| 15 | Broken balance_after chain detected by invariant validation | PASS |
| 16 | Fixture re-run after corruption self-corrects (exit 0) | PASS |
| 17 | Invariants pass after fixture self-correction | PASS |

## Test Coverage Detail

### 1. Confirmed 800,000 IRR inconsistency detection

Holder 01's IRR account (`f0110000-0000-4000-8000-000000000301`) previously had `balance_minor = 1,700,000` hardcoded while the movement chain total differed when non-fixture movements were interleaved. The fix derives `balance_minor` from the f011 movement chain. Test 6 verifies the derived value equals 1,700,000.

### 2. Invalid historical balance-after detection

Test 15 manually corrupts a f011 movement's `balance_after_minor` to 999,999 and verifies `assertFinancialInvariants()` detects the chain breakage. Test 16 verifies the fixture self-corrects on re-run (upsert overwrites with the correct hardcoded `balance_after` value).

### 3. Account balance vs reconstructed movement total

Tests 3 and 10 verify `assertFinancialInvariants()` returns no errors — meaning every f011 account's `balance_minor` equals the sum of its signed f011 movement amounts, and every f011 movement's `balance_after_minor` chains correctly from the previous value.

### 4. Duplicate fixture execution

Tests 8–11 run the fixture twice and verify:
- Both runs succeed (exit 0)
- Movement count stays at 17 (no duplicates)
- No invariant violations after either run
- No non-f011 rows modified

### 5. Preservation of unrelated financial records

Tests 7 and 11 use `assertNonF011RowsUntouched()` to snapshot all non-f011 rows across `pettycash_sheets`, `pettycash_transactions`, `pettycash_accounts`, and `pettycash_account_movements` before and after fixture execution, verifying zero changes.

### 6. Rejection of inconsistent fixture generation

Tests 12–14 manually corrupt holder 01's `balance_minor` to 999,999 and verify `assertFinancialInvariants()` returns errors referencing the corrupted account. Test 14 restores the balance and verifies invariants pass again.

## What Was NOT Tested

- No application financial write-path retest (covered by `FinanceLedgerBalanceReproductionTest.php`: 54/54 passed)
- No historical demonstration account repair (872,000 IRR discrepancy on demo-holder-01 remains as-is)
- No 20-sheet, 100-transaction demonstration dataset verification (untouched in this batch)

## Classification

This test suite validates the **fixture data corruption fix** component of Classification B. The remaining historical divergences (2x 36,000 IRR at movements 6846 and 7456) are **not** addressed — they are not reproducible with the current application write path and require separate provenance evidence.

**The overall bug is NOT marked verified** while the existing demonstration account (demo-holder-01, account id 3221) remains financially inconsistent (stored balance 3,592,032 vs reconstructed 4,464,032, discrepancy −872,000 IRR).

## Evidence

- Test output: 18/18 passed, 0 failed
- Database: `nextcloud_iso_test`
- Test file: `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php`
- Fixture file: `tests/Fixture/seed-finance-holder-demo.php`
- No screenshots required (no visual surface)

---

## FIXTURE-04/05 — Ownership & Complete-Ledger Regression (2026-12-04)

### Isolation

The rewritten `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` exercises the
ACTUAL fixture functions (`f011PreflightOwnershipAndIntegrity`,
`f011ReconcileCompleteLedger`) against SYNTHETIC `f011regress%` data only. It does not
execute the fixture main flow (`F011_FIXTURE_SKIP_MAIN=1`), does not touch accounts 3221
or 5572, and deletes all synthetic rows at the end. A disposable database could not be
created (DB user lacks CREATE DATABASE), so the synthetic-namespace approach was used.

### Results — 20 assertions passed, 0 failed

| Case | Scenario | Result |
|---|---|---|
| A | Fresh fixture account: preflight passes, balance 0, chain valid | PASS |
| B | Valid fixture-only rerun: no duplicate, balance 1200, idempotent | PASS |
| C | Mixed account: preflight refuses (non-fixture movement detected) | PASS |
| D | Corrupted account: preflight refuses, no auto-repair, movement not rewritten | PASS |
| E | Multiple accounts: one unsafe → refuse, valid account not modified | PASS |
| F | Backdated movement: preflight rejects, existing balance unchanged | PASS |
| — | Synthetic rows cleaned up | PASS |
| — | Account 3221 unchanged (1,800,000 / lock 1) | PASS |
| — | Account 5572 unchanged (218,000 / lock 6) | PASS |

### Remaining canonical bug criteria (NOT verified)

1. Historical 36,000 IRR divergences at movements 6846 and 7456 — unresolved provenance.
2. Existing corrupted demonstration data (account 3221: 1,800,000 vs 3,764,032) — unrepaired.
3. Concurrency / API-retry idempotency — not tested.
4. Owner-authorized demonstration-data recovery — not performed.

A passing fixture regression suite does NOT establish the causes of the two historical
36,000 IRR discrepancies and does NOT repair existing corrupted data.
