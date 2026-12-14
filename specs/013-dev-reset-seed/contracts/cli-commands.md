# CLI Command Contracts: Development & Test Reset and Seed

## Overview

This document defines the exact command-line interface for the three OCC commands introduced by Feature 013. These are internal operational commands — not public APIs — but their contracts are documented here for implementation consistency, testing, and operational guide accuracy.

---

## Command: `pettycash:reset`

### Purpose
Remove all PettyCash operational data across all users and workflow states. Reset all financial account balances to zero. Preserve users, roles, reference data, and financial account definitions.

### Signature
```bash
occ pettycash:reset [--dry-run] [--confirm]
```

### Options

| Option | Short | Type | Required | Default | Description |
|--------|-------|------|----------|---------|-------------|
| `--dry-run` | | flag | No | false | Print deletion inventory without modifying data. Exit SUCCESS. |
| `--confirm` | `-y` | flag | No | false | Explicit confirmation for destructive execution. Required for actual execution. |

### Environment Prerequisites (Checked FIRST)

1. Nextcloud `debug` system value = `true`
2. Environment variable `PETTYCASH_DEV_RESET_ALLOWED=1`

If either prerequisite fails: exit FAILURE (1) with descriptive error message. No further processing.

### Behavior

#### Dry-run Mode (`--dry-run`)
1. Validate environment prerequisites
2. Acquire advisory lock (key: `0x50435253` — shared across all commands)
3. Execute preflight validation
4. Count rows in all operational tables (see Inventory below)
5. Count evidence files in AppData via `ISimpleFolder::delete()`-compatible read-only checks on the `evidence/` folder (`ISimpleRoot::getFolder()` / `ISimpleFolder::getDirectoryListing()`; `opendir()` is not part of the documented interface). Dry-run never creates folders, deletes files, or mutates storage.
6. Print formatted deletion inventory report
7. Release lock
8. Exit SUCCESS (0)

#### Execution Mode (`--confirm` without `--dry-run`)
1. Validate environment prerequisites
2. Validate `--confirm` flag present
3. Acquire advisory lock (key: `0x50435253` — shared across all commands; per-backend: PostgreSQL `pg_try_advisory_lock`, MySQL `GET_LOCK`, SQLite `flock()` on dedicated lock file)
4. Execute preflight validation
5. **Operational isolation enforced via shared lock participation**: normal application write paths (`SheetService::createSheet`, `TransactionService::createTransaction`, evidence upload, and all mutation paths — not restricted to the three creation methods) attempt non-blocking acquisition of the same lock before mutating; if the lock is held by this reset command, they are refused immediately with `ConcurrencyException`. No quarantine flag is used for atomic isolation.
6. Delete the entire `evidence/` AppData folder via `ISimpleFolder::delete()` (recursive removal of flat, nested, and orphaned evidence files), then delete evidence DB rows
7. Delete remaining operational data in dependency order (see Deletion Order)
8. Reset financial zero-state (balance_minor=0, delete movements)
9. Verify post-reset invariants
10. Print operational summary
11. Release lock
12. Exit SUCCESS (0)

#### Missing Confirmation (`--confirm` absent, no `--dry-run`)
1. Validate environment prerequisites
2. Print dry-run report
3. Print error: "Destructive operation requires --confirm flag. Run with --dry-run to preview."
4. Exit FAILURE (1)

### Deletion Inventory (Dry-run Report)

| Category | Tables | Notes |
|----------|--------|-------|
| Core operational | `pettycash_sheets`, `pettycash_transactions`, `pettycash_transaction_revisions`, `pettycash_workflow_decisions` | All rows |
| Evidence | `pettycash_evidence`, `pettycash_evidence_links` | All rows + AppData files |
| Financial | `pettycash_account_movements` | All rows |
| Audit | `pettycash_transaction_audit` | All rows |
| Command results | `pettycash_command_results` | Operational subset (`operation='transaction.create'`) |
| Configuration audit | `pettycash_configuration_audit` | Operational subset (entity_type IN operational types) |

### Preserved (Never Deleted)

| Tables | Notes |
|--------|-------|
| `pettycash_currencies` | All rows |
| `pettycash_cost_centers` | All rows |
| `pettycash_expense_types` | All rows |
| `pettycash_role_assignments` | All rows |
| `pettycash_accounts` | Definitions preserved; `balance_minor` reset to 0 |
| Nextcloud core tables | Users, groups, preferences, etc. |

### Exit Codes

| Code | Constant | Meaning |
|------|----------|---------|
| 0 | `Command::SUCCESS` | Reset completed (or dry-run completed) |
| 1 | `Command::FAILURE` | Environment gate failed, missing confirmation, lock contention, database error, verification failed |

### Output Format (Execution)

```
PettyCash Reset — Executing
Environment: debug=true, PETTYCASH_DEV_RESET_ALLOWED=1 ✓
Lock acquired ✓
Preflight validation ✓

Deleting operational data...
  pettycash_evidence_links: 3 deleted
  pettycash_evidence: 15 deleted (15 AppData files)
  pettycash_workflow_decisions: 84 deleted
  pettycash_transaction_revisions: 210 deleted
  pettycash_transactions: 210 deleted
  pettycash_sheets: 42 deleted
  pettycash_account_movements: 56 deleted
  pettycash_transaction_audit: 312 deleted
  pettycash_command_results: 210 deleted
  pettycash_configuration_audit: 18 deleted

Financial zero-state:
  pettycash_accounts: 7 balances reset to 0

Verification:
  Operational tables: 0 rows ✓
  Account balances: all 0 ✓
  Account movements: 0 rows ✓
  Reference data: preserved ✓
  Nextcloud users: preserved ✓

Completed in 2.3s
Exit: SUCCESS
```

---

## Command: `pettycash:seed`

### Purpose
Create standardized development dataset: exactly 20 cost sheets, 5 expense transactions per sheet (100 total), all IRR currency, all unsubmitted drafts, zero financial effects.

### Signature
```bash
occ pettycash:seed [--dry-run]
```

### Options

| Option | Short | Type | Required | Default | Description |
|--------|-------|------|----------|---------|-------------|
| `--dry-run` | | flag | No | false | Print creation plan without modifying data. Exit SUCCESS. |

### Environment Prerequisites (Checked FIRST)

1. Nextcloud `debug` system value = `true`
2. Environment variable `PETTYCASH_DEV_RESET_ALLOWED=1`

Same as reset — checked before any other processing.

### Prerequisites (Validated After Environment Gates)

1. At least 1 eligible purchaser (PETTYCASH_PURCHASER role + active IRR account)
2. IRR currency exists and is active
3. At least 1 active cost center
4. At least 1 active expense type (2+ recommended for variation)
5. Operational dataset empty (0 rows in all operational tables)

If any prerequisite fails: exit FAILURE (1) with specific error identifying missing prerequisite. Zero writes.

### Behavior

#### Dry-run Mode (`--dry-run`)
1. Validate environment prerequisites
2. Acquire advisory lock (key: `0x50435253` — shared across all commands)
3. Validate all prerequisites
4. Calculate purchaser distribution (round-robin by UID)
5. Print formatted creation plan
6. Release lock
7. Exit SUCCESS (0)

#### Execution Mode (no flags)
1. Validate environment prerequisites
2. Acquire advisory lock (key: `0x50435253` — shared across all commands)
3. Validate all prerequisites (including empty operational dataset)
4. **Internal seed path authorized via `QuarantineManager::authorizeInternal(true)`** — the seed command already holds the shared lock; internal write services are permitted while external callers are blocked
5. For each of 20 sheets (round-robin across purchasers):
   a. Switch session to purchaser user
   b. `SheetService::createSheet(title, accountPublicId)` → OPEN, IRR
   c. For 5 transactions:
      i. `TransactionService::createTransaction(sheetId, date, amount, commandId, description, costCenterId, expenseTypeId)` → DRAFT, IRR
      ii. Deterministic logical data (see Seed Dataset)
   d. Restore previous session user
5. Verify post-seed invariants
6. Print operational summary
7. Release lock
8. Exit SUCCESS (0)

### Seed Dataset Specification

| Property | Value | Determinism |
|----------|-------|-------------|
| Sheet count | 20 | Fixed |
| Transactions per sheet | 5 | Fixed |
| Total transactions | 100 | Fixed |
| Currency | IRR | Fixed |
| Sheet status | OPEN | Fixed |
| Transaction status | DRAFT | Fixed |
| Workflow stage | DRAFT | Fixed |
| Workflow decisions | 0 | Fixed |
| Corrections | 0 | Fixed |
| Evidence | 0 | Fixed |
| Account movements | 0 | Fixed (draft never submitted) |
| Account balances | 0 | Fixed |

#### Purchaser Distribution
- Eligible purchasers sorted by `user_uid` ASC
- Sheets distributed round-robin: `sheet_index % purchaser_count`
- Example: 3 purchasers → 7, 7, 6 sheets

#### Logical Data Generation
| Field | Algorithm |
|-------|-----------|
| Sheet title | `Dev Reset Seed · Sheet {1..20}` |
| Description | Cycle: `["Office supplies", "Travel expense", "Meal allowance", "Equipment purchase", "Service fee"]` |
| Amount (minor) | `100000 + (global_index * 1000)` |
| Expense date | Jalali 1403-01-01 + `(global_index % 30)` days |
| Cost center | From purchaser's authorized cost centers (deterministic selection by ID ASC) |
| Expense type | Cycle through first 2 active expense types (by ID ASC) |

### Exit Codes

| Code | Constant | Meaning |
|------|----------|---------|
| 0 | `Command::SUCCESS` | Seed completed (or dry-run completed) |
| 1 | `Command::FAILURE` | Environment gate failed, prerequisite missing, nonempty dataset, database error, verification failed |

### Output Format (Execution)

```
PettyCash Seed — Executing
Environment: debug=true, PETTYCASH_DEV_RESET_ALLOWED=1 ✓
Lock acquired ✓
Preflight validation ✓
Prerequisites verified ✓
Operational dataset empty ✓

Creating seed data...
  Sheet 1/20 → user1 (DEV-RESET-001)
  Sheet 2/20 → user2 (DEV-RESET-002)
  ...
  Sheet 20/20 → user3 (DEV-RESET-020)
  100 transactions created

Verification:
  Sheets: 20 (all OPEN) ✓
  Transactions: 100 (all DRAFT) ✓
  Currency: all IRR ✓
  Workflow decisions: 0 ✓
  Account movements: 0 ✓
  Account balances: all 0 ✓
  Financial effects: 0 ✓

Completed in 4.1s
Exit: SUCCESS
```

---

## Command: `pettycash:reset-seed`

### Purpose
Combined operational unit: reset then seed. Single confirmation. Standard developer workflow.

### Signature
```bash
occ pettycash:reset-seed [--dry-run] [--confirm]
```

### Options

| Option | Short | Type | Required | Default | Description |
|--------|-------|------|----------|---------|-------------|
| `--dry-run` | | flag | No | false | Print both reset inventory and seed plan. No changes. |
| `--confirm` | `-y` | flag | No | false | Required for execution (inherited from reset phase). |

### Environment Prerequisites

Same as reset/seed — checked FIRST for both phases.

### Behavior

#### Dry-run Mode (`--dry-run`)
1. Validate environment prerequisites
2. Acquire advisory lock (key: `0x50435253` — shared across all commands)
3. Generate reset dry-run report (evidence file count via `ISimpleRoot::getDirectoryListing()` / `ISimpleFolder::getDirectoryListing()`, read-only)
4. Generate seed dry-run plan (prerequisites checked against post-reset state)
5. Print combined report
6. Release lock
7. Exit SUCCESS (0)

#### Execution Mode (`--confirm`)
1. Validate environment prerequisites
2. Validate `--confirm` flag present
3. Acquire advisory lock (key: `0x50435253` — shared across all commands)
4. **RESET PHASE**: Execute full reset (as `pettycash:reset --confirm`)
5. **SEED PHASE**: Execute full seed (as `pettycash:seed`)
   - Internal seed path authorized via `QuarantineManager::authorizeInternal(true)` — same command already holds the shared lock
   - If seed fails: report failure, leave database in reset state (empty operational, zero balances), exit FAILURE
   - No automatic rollback of reset (reset is idempotent; empty state is valid retry point)
6. Final verification of combined invariants
7. Print combined operational summary
8. Release lock
9. Exit SUCCESS (0) or FAILURE (1)

### Exit Codes

| Code | Constant | Meaning |
|------|----------|---------|
| 0 | `Command::SUCCESS` | Both phases completed successfully |
| 1 | `Command::FAILURE` | Any phase failed. Reset succeeded but seed failed → reset state retained, FAILURE. |

### Output Format (Execution)

```
PettyCash Reset-and-Seed — Executing
Environment: debug=true, PETTYCASH_DEV_RESET_ALLOWED=1 ✓
Lock acquired ✓
Preflight validation ✓

=== RESET PHASE ===
[Same as pettycash:reset execution output]
Reset completed in 2.3s

=== SEED PHASE ===
[Same as pettycash:seed execution output]
Seed completed in 4.1s

=== FINAL VERIFICATION ===
  Sheets: 20 ✓
  Transactions: 100 ✓
  All IRR ✓
  All draft ✓
  Zero financial movements ✓
  Zero nonzero balances ✓

Total duration: 6.4s
Exit: SUCCESS
```

---

## Advisory Lock Keys

| Command | Lock Key (Hex) | Lock Key (Decimal) | Mnemonic |
|---------|----------------|-------------------|----------|
| `pettycash:reset` | `0x50435253` | 1346544211 | PCRS (PettyCash ReSet/SeeD — shared) |
| `pettycash:seed` | `0x50435253` | 1346544211 | PCRS (shared) |
| `pettycash:reset-seed` | `0x50435253` | 1346544211 | PCRS (shared) |

All three commands use the **same exclusive lock key**. Concurrent execution of any combination of these commands is prevented.

**Locking mechanism**:
- All backends: `flock()` on `pettycash-reset.lock` filesystem lock file (process-lifetime, OS releases on crash/exit, no stale-lock row, no circular dependency). Requires all participating processes to share the same verified locking filesystem.

**No new table or schema change** (OD-02) — SQLite uses a filesystem lock file, not a `pettycash_command_results` row. The `command_id='__reset_seed_lock__'` lock row approach is **not used**.

---

## Error Message Catalog

| Error Condition | Command(s) | Exit Code | Message Template |
|-----------------|------------|-----------|------------------|
| Debug mode disabled | All | 1 | `This command requires Nextcloud debug mode. Enable 'debug' in config.php and set PETTYCASH_DEV_RESET_ALLOWED=1.` |
| Env marker missing | All | 1 | `Development reset not allowed. Set PETTYCASH_DEV_RESET_ALLOWED=1 in the environment.` |
| Missing --confirm | reset, reset-seed | 1 | `Destructive operation requires --confirm flag. Run with --dry-run to preview.` |
| Lock contention | All | 1 | `Another reset/seed operation is in progress. Try again later.` |
| Nonempty dataset (seed) | seed, reset-seed | 1 | `Seed refused: operational data exists (pettycash_sheets: {n}, pettycash_transactions: {m}). Run reset first or use reset-seed.` |
| No eligible purchasers | seed, reset-seed | 1 | `Seed prerequisites not met: no eligible purchasers found (need PETTYCASH_PURCHASER role + active IRR account).` |
| IRR currency missing | seed, reset-seed | 1 | `Seed prerequisites not met: IRR currency not found or inactive.` |
| No active cost centers | seed, reset-seed | 1 | `Seed prerequisites not met: no active cost centers found.` |
| No active expense types | seed, reset-seed | 1 | `Seed prerequisites not met: no active expense types found.` |
| Financial verification failed | reset, reset-seed | 1 | `Financial zero-state verification failed: {n} accounts with nonzero balance, {m} movements remain.` |
| Seed verification failed | seed, reset-seed | 1 | `Seed verification failed: {specific invariant violation}`. |
| Database error | All | 1 | `Database error: {specific error message}` |

---

## Verification Queries (Post-Execution)

### Post-Reset
```sql
-- Operational tables empty
SELECT 'sheets' t, COUNT(*) FROM pettycash_sheets
UNION ALL SELECT 'transactions', COUNT(*) FROM pettycash_transactions
UNION ALL SELECT 'revisions', COUNT(*) FROM pettycash_transaction_revisions
UNION ALL SELECT 'decisions', COUNT(*) FROM pettycash_workflow_decisions
UNION ALL SELECT 'evidence', COUNT(*) FROM pettycash_evidence
UNION ALL SELECT 'evidence_links', COUNT(*) FROM pettycash_evidence_links
UNION ALL SELECT 'movements', COUNT(*) FROM pettycash_account_movements
UNION ALL SELECT 'txn_audit', COUNT(*) FROM pettycash_transaction_audit;

-- Account balances zero
SELECT COUNT(*) FROM pettycash_accounts WHERE balance_minor != 0;

-- Reference data preserved
SELECT COUNT(*) FROM pettycash_currencies;
SELECT COUNT(*) FROM pettycash_cost_centers;
SELECT COUNT(*) FROM pettycash_expense_types;
SELECT COUNT(*) FROM pettycash_role_assignments;
SELECT COUNT(*) FROM pettycash_accounts;
```

### Post-Seed / Post-Reset-Seed
```sql
-- Exact counts
SELECT COUNT(*) FROM pettycash_sheets;                      -- 20
SELECT COUNT(*) FROM pettycash_transactions;                -- 100
SELECT COUNT(*) FROM pettycash_transaction_revisions;       -- 100
SELECT COUNT(*) FROM pettycash_workflow_decisions;          -- 0
SELECT COUNT(*) FROM pettycash_evidence;                    -- 0
SELECT COUNT(*) FROM pettycash_account_movements;           -- 0

-- All sheets OPEN
SELECT COUNT(*) FROM pettycash_sheets WHERE status != 'OPEN';  -- 0

-- All transactions DRAFT
SELECT COUNT(*) FROM pettycash_transactions 
WHERE current_status != 'DRAFT' OR current_stage != 'DRAFT';   -- 0

-- All IRR
SELECT COUNT(*) FROM pettycash_sheets 
WHERE currency_id != (SELECT id FROM pettycash_currencies WHERE code = 'IRR');  -- 0

-- 5 transactions per sheet
SELECT sheet_id, COUNT(*) FROM pettycash_transactions 
GROUP BY sheet_id HAVING COUNT(*) != 5;  -- 0 rows

-- Zero financial effects
SELECT COUNT(*) FROM pettycash_accounts WHERE balance_minor != 0;  -- 0
SELECT COUNT(*) FROM pettycash_account_movements;  -- 0
```

---

## Implementation Notes

### Command Registration (`appinfo/info.xml`)
```xml
<commands>
    <command>OCA\PettyCash\Command\DevSeedSheetsCommand</command>
    <command>OCA\PettyCash\Command\EvidenceReconcileCommand</command>
    <command>OCA\PettyCash\Command\ResetCommand</command>
    <command>OCA\PettyCash\Command\SeedCommand</command>
    <command>OCA\PettyCash\Command\ResetSeedCommand</command>
</commands>
```

### Dependency Injection (Container)
All three commands receive `ResetSeedServiceInterface` plus their specific dependencies. The service is a shared singleton.

### Testing Contract Compliance
Integration tests must verify:
- Exact option parsing (flags, aliases)
- Exact exit codes for each scenario
- Exact output format (key phrases, structure)
- Environment gate precedence (checked before --confirm)
- Lock behavior (acquire/release, contention)
- Dry-run non-mutation
- Prerequisite validation order
- Verification query results