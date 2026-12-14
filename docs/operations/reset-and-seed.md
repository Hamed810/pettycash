# PettyCash Development & Test Reset and Seed — Operational Guide

# Permanent Operational Guide: PettyCash Development & Test Reset and Seed

## Supported Environments

The reset-and-seed commands are **development and test environments only**. They must never be run in production.

### Required Environment

| Requirement | Value |
|-------------|-------|
| Nextcloud version | 34+ |
| PettyCash app | Enabled |
| `debug` mode | `true` (in `config/config.php`) |
| Environment variable | `PETTYCASH_DEV_RESET_ALLOWED=1` |
| Database | MySQL/MariaDB/PostgreSQL/SQLite (per ACC-002) |
| Eligible purchaser | At least one user with `PETTYCASH_PURCHASER` role + active IRR account |
| Reference data | At least one active cost center and expense type |

### Authorization

This capability is **restricted to development and test environments**. Running these commands in production is prohibited.

---

## Exact Command Syntax

### `occ pettycash:reset`

Removes all PettyCash operational data across all users and workflow states, zeros financial account balances, and preserves users, roles, reference data, and financial account definitions.

```bash
# Dry-run (safe — prints what would be deleted, makes no changes)
occ pettycash:reset --dry-run

# Destructive execution (requires explicit confirmation)
occ pettycash:reset --confirm
```

**Options:**

| Option | Required | Description |
|--------|----------|-------------|
| `--dry-run` | No | Print deletion inventory without modifying data. Exit SUCCESS. |
| `--confirm` | Yes (for execution) | Explicit confirmation for destructive execution. Without it, command prints dry-run report and exits FAILURE. |

**Exit codes:**

| Code | Meaning |
|------|---------|
| 0 | SUCCESS — Reset completed or dry-run completed |
| 1 | FAILURE — Environment gate failed, missing confirmation, lock contention, database error, or verification failed |

**Output example (dry-run):**

```
PettyCash Reset — Dry Run
Environment: debug=true, PETTYCASH_DEV_RESET_ALLOWED=1 ✓

Deletion inventory:
  pettycash_sheets: 42 rows
  pettycash_transactions: 210 rows
  pettycash_transaction_revisions: 210 rows
  pettycash_workflow_decisions: 84 rows
  pettycash_evidence: 15 rows
  pettycash_evidence_links: 3 rows
  pettycash_account_movements: 56 rows
  pettycash_transaction_audit: 312 rows
  pettycash_command_results (operational): 210 rows
  pettycash_configuration_audit (operational): 18 rows
  Evidence files (AppData): 15 files

Preserved (not deleted):
  pettycash_currencies: 3 rows
  pettycash_cost_centers: 5 rows
  pettycash_expense_types: 8 rows
  pettycash_role_assignments: 12 rows
  pettycash_accounts: 7 rows (definitions preserved, balances → 0)
  Nextcloud users/groups: unchanged

Financial zero-state:
  All 7 account balances will be set to 0
  All 56 account movements will be deleted

Duration estimate: <5s
```

**Output example (execution):**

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

### `occ pettycash:seed`

Creates a standardized development dataset: exactly 20 unsubmitted draft IRR cost sheets with 5 expense transactions each (100 total). Refuses to run if operational data already exists.

```bash
# Dry-run (safe — prints creation plan, makes no changes)
occ pettycash:seed --dry-run

# Execution (non-destructive but requires valid environment)
occ pettycash:seed
```

**Options:**

| Option | Required | Description |
|--------|----------|-------------|
| `--dry-run` | No | Print creation plan without modifying data. Exit SUCCESS. |

**No `--confirm` required** — seed is non-destructive but refuses on nonempty dataset.

**Exit codes:**

| Code | Meaning |
|------|---------|
| 0 | SUCCESS — Seed completed or dry-run completed |
| 1 | FAILURE — Environment gate failed, prerequisites missing, nonempty dataset, database error, or verification failed |

**Output example (dry-run):**

```
PettyCash Seed — Dry Run
Environment: debug=true, PETTYCASH_DEV_RESET_ALLOWED=1 ✓

Prerequisites:
  Eligible purchasers: 3 (user1, user2, user3)
  IRR currency: active ✓
  Active cost centers: 2 ✓
  Active expense types: 4 ✓
  Operational data check: empty ✓

Creation plan:
  20 cost sheets (OPEN, IRR)
  100 expense transactions (DRAFT, IRR)
  Distribution: user1=7, user2=7, user3=6 sheets
  5 transactions per sheet
  Amounts: 100,000 to 200,000 IRR minor units
  Dates: 1403-01-01 to 1403-01-30 (Jalali)
  Cost center: From purchaser's authorized cost centers (deterministic selection)
  Expense types: alternating between first 2 active types
  Zero workflow decisions, corrections, evidence, financial movements

Financial effect: NONE (all draft, never submitted)
```

**Output example (execution):**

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

### `occ pettycash:reset-seed`

Combined operational unit: reset then seed. Single confirmation. Standard developer workflow.

```bash
# Dry-run (both phases)
occ pettycash:reset-seed --dry-run

# Execution (requires explicit confirmation)
occ pettycash:reset-seed --confirm
```

**Options:**

| Option | Required | Description |
|--------|----------|-------------|
| `--dry-run` | No | Print both reset deletion inventory and seed creation plan. No changes. |
| `--confirm` | Yes (for execution) | Explicit confirmation for destructive execution (inherited from reset phase). |

**Exit codes:**

| Code | Meaning |
|------|---------|
| 0 | SUCCESS — Both phases completed |
| 1 | FAILURE — Any phase failed. If reset succeeds but seed fails: database left in reset state (empty operational, zero balances). No automatic rollback. |

**Output example (dry-run):**

```
PettyCash Reset-and-Seed — Dry Run
Environment: debug=true, PETTYCASH_DEV_RESET_ALLOWED=1 ✓

=== RESET PHASE ===
[Same as pettycash:reset --dry-run output]

=== SEED PHASE ===
[Same as pettycash:seed --dry-run output]

Combined: Reset will delete 1,158 operational rows + 15 files,
then seed will create 20 sheets + 100 transactions.
Final state: 20 OPEN sheets, 100 DRAFT transactions, all IRR, zero financial effects.
```

**Output example (execution):**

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

## Environment Setup

### Enable Debug Mode

In `config/config.php`:

```php
'debug' => true,
```

### Set Environment Marker

In shell running `occ`:

```bash
export PETTYCASH_DEV_RESET_ALLOWED=1
```

Or inline:

```bash
PETTYCASH_DEV_RESET_ALLOWED=1 occ pettycash:reset --confirm
```

### Verify Environment

```bash
# Check debug mode
occ config:system:get debug
# Should output: true

# Check env var
echo $PETTYCASH_DEV_RESET_ALLOWED
# Should output: 1
```

---

## Destructive Operation Warnings

### ⚠️ IRREVERSIBLE DATA DELETION

The reset-and-seed commands **permanently delete** all PettyCash operational data:

- All cost sheets, expense transactions, transaction revisions, workflow decisions
- All evidence files and links
- All account movements (funding, top-ups, withdrawals, transfers, payments, settlements)
- All transaction audit records
- All command results related to operational data
- All configuration audit records related to operational entities

**Recovery of permanently deleted data is NOT guaranteed.** This tool provides **no backup creation or restoration functionality** (OD-01).

Before running destructive commands:

- [ ] Confirm you are in a development/test environment (not production)
- [ ] Confirm `debug=true` in Nextcloud config
- [ ] Confirm `PETTYCASH_DEV_RESET_ALLOWED=1` in environment
- [ ] Run `--dry-run` first to preview changes
- [ ] Have a separate database backup if this data matters (external to this tool)

---

## Existing-Database-Only Policy (OD-02)

This feature operates exclusively on the **existing authorized application database**. No new databases, tables, or schema changes are created.

- No `CREATE DATABASE`
- No `CREATE TABLE` or `ALTER TABLE`
- No schema migrations
- All operations use raw `DELETE` and `UPDATE` statements against existing tables

### Complete Preservation Inventory

| Table | Policy |
|-------|--------|
| `pettycash_currencies` | Preserved — all rows retained |
| `pettycash_cost_centers` | Preserved — all rows retained |
| `pettycash_expense_types` | Preserved — all rows retained |
| `pettycash_role_assignments` | Preserved — all rows retained |
| `pettycash_accounts` | Preserved — definitions preserved, `balance_minor` reset to 0 |

### Deleted Tables (Operational Data)

| Table | Policy |
|-------|--------|
| `pettycash_sheets` | All rows deleted |
| `pettycash_transactions` | All rows deleted |
| `pettycash_transaction_revisions` | All rows deleted |
| `pettycash_workflow_decisions` | All rows deleted |
| `pettycash_evidence` | All rows deleted + AppData files removed |
| `pettycash_evidence_links` | All rows deleted |
| `pettycash_account_movements` | All rows deleted |
| `pettycash_transaction_audit` | All rows deleted |
| `pettycash_command_results` | All rows deleted |
| `pettycash_configuration_audit` | Operational subset deleted |

---

## Zero-Balance Financial Baseline

After a reset operation:

| Entity | State |
|--------|-------|
| `pettycash_accounts.balance_minor` | 0 for all accounts |
| `pettycash_accounts.lock_version` | Incremented by 1 on accounts where balance was reset |
| `pettycash_accounts.updated_at` | Updated to current timestamp on reset |
| `pettycash_accounts.updated_by` | Set to `system:reset` (synthetic identifier) |
| `pettycash_account_movements` | All rows deleted |
| Funding/top-up records | Removed (in account movements) |
| Withdrawal/deduction records | Removed |
| Transfer records | Removed |
| Payment records | Removed |
| Settlement records | Removed |
| Financial adjustment records | Removed |

**No compensating movements or reversal transactions are generated.** Account definitions (id, public_id, user_uid, currency_id, active) are preserved.

---

## Expected Seeded Record Counts

When seeded, the following invariants hold:

| Property | Value |
|----------|-------|
| Cost sheet count | Exactly 20 |
| Transactions per sheet | Exactly 5 |
| Total transactions | Exactly 100 |
| Currency | IRR (all sheets and transactions) |
| Sheet status | OPEN (all) |
| Transaction status | DRAFT, WORKFLOW_STAGE = DRAFT (all) |
| Workflow decisions | 0 |
| Corrections/revisions beyond initial | 0 |
| Financial account movements | 0 |
| Settlements | 0 |
| Evidence attachments | 0 |
| Account balances | All zero |

### Deterministic Distribution

| Field | Generation |
|-------|------------|
| Sheet title | `Dev Reset Seed · Sheet N` (1–20) |
| Description | Cycle: Office supplies, Travel expense, Meal allowance, Equipment purchase, Service fee |
| Amount (minor units) | `100000 + (global_index × 1000)` |
| Expense date | 2024-03-01 + offset (30-day range) |
| Cost center | From purchaser's authorized cost centers |
| Expense type | Cycle through first 2 active expense types |

### Purchaser Distribution

Sheets are distributed round-robin among eligible purchasers sorted by UID. Each purchaser must have:
1. Active `PETTYCASH_PURCHASER` role assignment valid today
2. Active IRR account
3. At least one authorized cost center (via role assignment)

---

## Operational Isolation / Quarantine

### Dual Environment Gates

All three commands enforce **fail-closed environment authorization**:

1. **Nextcloud debug mode** must be enabled (`'debug' => true` in `config/config.php`)
2. **Explicit environment marker** `PETTYCASH_DEV_RESET_ALLOWED=1` must be set

Both gates must pass; neither alone authorizes execution. `--confirm` alone never authorizes production execution.

### Shared Exclusive Lock

All three commands share a **single exclusive execution lock**. Concurrent execution of any combination (reset+seed, reset+reset-seed, seed+reset-seed, etc.) is prevented.

- All backends: `flock()` on `pettycash-reset.lock` filesystem lock file (process-lifetime, OS releases on crash/exit, no stale-lock row, no circular dependency). Requires all participating processes to share the same verified locking filesystem.

The lock is released in a `finally` block, ensuring release even on exception.

### Operational Isolation

During destructive operations, a quarantine flag (`pettycash.reset.in_progress`) is set via Nextcloud config to prevent conflicting application writes. The flag is cleared in the `finally` block after command completion.

Stale quarantine flags (older than 1 hour) are cleared only if no active lock is held — elapsed time alone does not permit removal while an operation is still active.

---

## Evidence Cleanup Retry Procedure

Evidence files are deleted **before** database rows (while keys are still available). A retry manifest is written to AppData for any failed file deletions, surviving database deletion for retry purposes.

| Outcome | Handling |
|---------|----------|
| File deleted successfully | Counted as deleted |
| File already absent | Counted as orphaned (idempotent) |
| Permission denied | Failed — retry recommended |
| I/O error | Failed — retry recommended |

If any evidence deletion fails, the command exits FAILURE and a retry manifest is persisted to AppData. A subsequent `retryFailed()` can re-attempt failed deletions using the manifest (filesystem-based, survives database row deletion).

---

## Failure Handling

| Failure Point | Handling |
|---------------|----------|
| Environment gate fail | Immediate FAILURE, no lock acquired, no changes |
| Lock acquisition fail | Immediate FAILURE with concurrency message |
| Preflight validation fail | FAILURE, lock released, no changes |
| Database constraint violation | Transaction rolls back, lock released, FAILURE |
| Evidence file deletion fail | `EvidenceCleanupException` thrown, lock released, FAILURE |
| Financial zero-state verification fail | Transaction rolls back, lock released, FAILURE |
| Seed prerequisite fail | FAILURE before any writes |
| Seed database error | Transaction rolls back, lock released, reset state retained |
| Seed verification fail | FAILURE, lock released, reset state retained |
| Any exception | Caught, lock released in `finally`, exit FAILURE with message |

A failed or partially completed operation **never reports success**.

---

## Verification Commands

### Post-Reset Verification

```bash
# Verify operational tables empty
occ db:execute "SELECT 'sheets' AS t, COUNT(*) FROM pettycash_sheets
UNION ALL SELECT 'transactions', COUNT(*) FROM pettycash_transactions
UNION ALL SELECT 'revisions', COUNT(*) FROM pettycash_transaction_revisions
UNION ALL SELECT 'decisions', COUNT(*) FROM pettycash_workflow_decisions
UNION ALL SELECT 'evidence', COUNT(*) FROM pettycash_evidence
UNION ALL SELECT 'evidence_links', COUNT(*) FROM pettycash_evidence_links
UNION ALL SELECT 'account_movements', COUNT(*) FROM pettycash_account_movements
UNION ALL SELECT 'txn_audit', COUNT(*) FROM pettycash_transaction_audit;"

# All should return 0

# Verify account balances zero
occ db:execute "SELECT public_id, user_uid, balance_minor FROM pettycash_accounts WHERE balance_minor != 0;"
# Should return 0 rows

# Verify reference data preserved
occ db:execute "SELECT COUNT(*) FROM pettycash_currencies;"
occ db:execute "SELECT COUNT(*) FROM pettycash_cost_centers;"
occ db:execute "SELECT COUNT(*) FROM pettycash_expense_types;"
occ db:execute "SELECT COUNT(*) FROM pettycash_role_assignments;"
occ db:execute "SELECT COUNT(*) FROM pettycash_accounts;"
# Counts should match pre-reset
```

### Post-Seed Verification

```bash
# Verify exact counts
occ db:execute "SELECT COUNT(*) FROM pettycash_sheets;"              # 20
occ db:execute "SELECT COUNT(*) FROM pettycash_transactions;"       # 100
occ db:execute "SELECT COUNT(*) FROM pettycash_transaction_revisions;" # 100
occ db:execute "SELECT COUNT(*) FROM pettycash_workflow_decisions;" # 0
occ db:execute "SELECT COUNT(*) FROM pettycash_evidence;"           # 0
occ db:execute "SELECT COUNT(*) FROM pettycash_account_movements;"  # 0

# Verify all sheets OPEN
occ db:execute "SELECT COUNT(*) FROM pettycash_sheets WHERE status != 'OPEN';" # 0

# Verify all transactions DRAFT
occ db:execute "SELECT COUNT(*) FROM pettycash_transactions WHERE current_status != 'DRAFT' OR current_stage != 'DRAFT';" # 0

# Verify all IRR
occ db:execute "SELECT COUNT(*) FROM pettycash_sheets WHERE currency_id != (SELECT id FROM pettycash_currencies WHERE code = 'IRR');" # 0

# Verify 5 transactions per sheet
occ db:execute "SELECT sheet_id, COUNT(*) FROM pettycash_transactions GROUP BY sheet_id HAVING COUNT(*) != 5;" # 0 rows

# Verify zero financial effects
occ db:execute "SELECT COUNT(*) FROM pettycash_accounts WHERE balance_minor != 0;" # 0
occ db:execute "SELECT COUNT(*) FROM pettycash_account_movements;" # 0
```

---

## Safe Repeated Usage

### Idempotent Reset

```bash
$ occ pettycash:reset --confirm
# First run: deletes data
$ occ pettycash:reset --confirm
# Second run: "0 rows deleted" — succeeds, idempotent
```

### Convergent Reset-and-Seed

```bash
$ occ pettycash:reset-seed --confirm
# Run 1: creates 20 sheets, 100 transactions
$ occ pettycash:reset-seed --confirm
# Run 2: same result — converges to identical logical dataset
$ occ pettycash:reset-seed --confirm
# Run 3: same result
```

### Seed Twice Without Reset (Fails)

```bash
$ occ pettycash:seed
# Succeeds
$ occ pettycash:seed
# Fails: "operational data exists"
```

---

## Limitation Summary

| Capability | Supported? |
|------------|------------|
| Backup creation | ❌ No |
| Backup verification | ❌ No |
| Backup restoration | ❌ No |
| New database creation | ❌ No |
| Schema changes | ❌ No |
| Production execution | ❌ No |
| Compensating movements | ❌ No |
| Concurrent execution | ❌ Rejected |
| Reset-and-seed convergence | ✅ Yes |
| Evidence cleanup retry | ✅ Yes (via AppData manifest) |
| Dry-run | ✅ Yes |

---

## Related Documentation

- Specification: `specs/013-dev-reset-seed/spec.md`
- Plan: `specs/013-dev-reset-seed/plan.md`
- Data Model: `specs/013-dev-reset-seed/data-model.md`
- Research: `specs/013-dev-reset-seed/research.md`
- Quickstart: `specs/013-dev-reset-seed/quickstart.md`
- Constitution: `.specify/memory/constitution.md`
- AGENTS.md: Repository engineering rules