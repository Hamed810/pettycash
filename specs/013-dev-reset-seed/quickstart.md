# Quickstart: Development & Test Reset and Seed

## Prerequisites

- Nextcloud 34+ with PettyCash app enabled
- `debug` mode enabled in `config/config.php`: `'debug' => true`
- Environment variable `PETTYCASH_DEV_RESET_ALLOWED=1` set in the shell running `occ`
- MariaDB/MySQL/PostgreSQL/SQLite database (per ACC-002)
- At least one user with `PETTYCASH_PURCHASER` role and active IRR account (for seed)
- At least one active cost center and expense type (for seed)

## Command Reference

### 1. Reset Only: `occ pettycash:reset`

Removes all PettyCash operational data. Preserves users, roles, reference data, and financial account definitions. Resets all account balances to zero.

```bash
# Dry-run (safe, no changes)
occ pettycash:reset --dry-run

# Destructive execution (requires confirmation)
occ pettycash:reset --confirm
```

**Options**:
- `--dry-run` — Print deletion inventory (table row counts, file counts) without modifying data. Exit SUCCESS.
- `--confirm` — Required for destructive execution. Without it, command prints dry-run report and exits FAILURE.

**Exit codes**:
- `0` (SUCCESS) — Reset completed or dry-run completed
- `1` (FAILURE) — Environment gate failed, missing confirmation, lock contention, database error, or verification failed

**Output example (dry-run)**:
```
PettyCash Reset — Dry Run
Environment: debug=true, PETTYCASH_DEV_RESET_ALLOWED=1 ✓
Lock acquired ✓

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

**Output example (execution)**:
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

### 2. Seed Only: `occ pettycash:seed`

Creates standardized development dataset (20 sheets, 100 transactions, all IRR, all draft). Refuses to run if operational data exists.

```bash
# Dry-run (safe, no changes)
occ pettycash:seed --dry-run

# Execution (non-destructive, but requires valid environment)
occ pettycash:seed
```

**Options**:
- `--dry-run` — Print creation plan without modifying data. Exit SUCCESS.

**No `--confirm` required** — seed is non-destructive but refuses on nonempty dataset.

**Exit codes**:
- `0` (SUCCESS) — Seed completed or dry-run completed
- `1` (FAILURE) — Environment gate failed, prerequisites missing, nonempty dataset, database error, or verification failed

**Output example (dry-run)**:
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

**Output example (execution)**:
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

### 3. Combined Reset-and-Seed: `occ pettycash:reset-seed`

Atomic operational unit: reset then seed. Single confirmation. Standard developer workflow.

```bash
# Dry-run (both phases)
occ pettycash:reset-seed --dry-run

# Execution
occ pettycash:reset-seed --confirm
```

**Options**:
- `--dry-run` — Print both reset deletion inventory and seed creation plan. No changes.
- `--confirm` — Required for execution (inherited from reset phase).

**Exit codes**:
- `0` (SUCCESS) — Both phases completed
- `1` (FAILURE) — Any phase failed. If reset succeeds but seed fails: database left in reset state (empty operational, zero balances). No automatic rollback.

**Output example (dry-run)**:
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

**Output example (execution)**:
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

## Failure Scenarios

### Production Environment (debug=false)

```bash
$ occ pettycash:reset --confirm
<error>This command requires Nextcloud debug mode. Enable 'debug' in config.php and set PETTYCASH_DEV_RESET_ALLOWED=1.</error>
Exit: 1
```

### Missing Environment Marker

```bash
$ occ pettycash:reset --confirm
<error>Development reset not allowed. Set PETTYCASH_DEV_RESET_ALLOWED=1 in the environment.</error>
Exit: 1
```

### Missing Confirmation

```bash
$ occ pettycash:reset
<error>Destructive operation requires --confirm flag. Run with --dry-run to preview.</error>
Exit: 1
```

### Concurrent Execution

```bash
# Terminal 1
$ occ pettycash:reset --confirm
# (running...)

# Terminal 2
$ occ pettycash:reset --confirm
<error>Another reset/seed operation is in progress. Try again later.</error>
Exit: 1
```

### Seed on Nonempty Database

```bash
$ occ pettycash:seed
<error>Seed refused: operational data exists (pettycash_sheets: 20, pettycash_transactions: 100). Run reset first or use reset-seed.</error>
Exit: 1
```

### Missing Prerequisites

```bash
$ occ pettycash:seed
<error>Seed prerequisites not met: no eligible purchasers found (need PETTYCASH_PURCHASER role + active IRR account).</error>
Exit: 1
```

### Seed Failure After Reset (Combined)

```bash
$ occ pettycash:reset-seed --confirm
# Reset succeeds...
# Seed fails (e.g., DB constraint)...

<error>Seed phase failed: [specific error]. Database is in reset state (empty operational, zero balances). Re-run seed manually.</error>
Exit: 1
```

---

## Repeated Usage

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

## Operational Guide

The complete operational guide is at:
```
docs/operations/reset-and-seed.md
```

It covers:
- Supported environments and prerequisites
- Exact command syntax and options
- Destructive operation warnings
- Existing-database-only policy
- No-backup policy (OD-01)
- Complete reset/preservation inventory
- Zero-balance financial baseline
- Expected seeded record counts
- Verification commands
- Failure handling and recovery expectations
- Safe repeated usage patterns

---

## Integration with Development Workflow

### Typical Developer Session

```bash
# 1. Start with clean standardized dataset
PETTYCASH_DEV_RESET_ALLOWED=1 occ pettycash:reset-seed --confirm

# 2. Run tests, develop features
npm run test:e2e

# 3. Reset to clean state when needed
PETTYCASH_DEV_RESET_ALLOWED=1 occ pettycash:reset --confirm

# 4. Re-seed for fresh data
PETTYCASH_DEV_RESET_ALLOWED=1 occ pettycash:seed
```

### CI Pipeline

```yaml
# .github/workflows/test.yml
- name: Reset and seed test database
  run: |
    export PETTYCASH_DEV_RESET_ALLOWED=1
    occ pettycash:reset-seed --confirm
```

---

## Safety Checklist

Before running destructive commands:

- [ ] Confirm `debug=true` in Nextcloud config
- [ ] Confirm `PETTYCASH_DEV_RESET_ALLOWED=1` in environment
- [ ] Confirm you are in a development/test environment (not production)
- [ ] Run `--dry-run` first to preview changes
- [ ] Understand that **recovery of permanently deleted data is not guaranteed** (OD-01)
- [ ] Have a database backup if this data matters (external to this tool)

---

## Troubleshooting

### Lock Not Released (Stuck)

If a command crashes while holding the lock, the lock is automatically released when the database connection closes. Wait a few seconds and retry.

### "Unknown fixture owner uid" (Seed)

Ensure the purchaser users exist in Nextcloud and have the correct role assignments. Check with:
```bash
occ user:list
occ pettycash:role:list  # if such command exists
```

### "No eligible purchasers" (Seed)

Create a user with `PETTYCASH_PURCHASER` role and an active IRR account:
```bash
occ user:add purchaser1 --password=...
occ pettycash:account:create purchaser1 IRR  # hypothetical command
occ pettycash:role:assign purchaser1 PETTYCASH_PURCHASER  # hypothetical
```

### Verification Queries Timeout

For large databases, add `LIMIT 1` to verification queries or run with longer timeout.

---

## Related Documentation

- Specification: `specs/013-dev-reset-seed/spec.md`
- Plan: `specs/013-dev-reset-seed/plan.md`
- Data Model: `specs/013-dev-reset-seed/data-model.md`
- Research: `specs/013-dev-reset-seed/research.md`
- Operational Guide: `docs/operations/reset-and-seed.md`
- Constitution: `.specify/memory/constitution.md`
- AGENTS.md: Repository engineering rules