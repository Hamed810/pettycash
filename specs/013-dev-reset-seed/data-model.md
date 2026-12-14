# Data Model: Development & Test Reset and Seed

## Overview

This feature operates on existing database tables. No new tables, columns, or schema changes are introduced (OD-02). The data model describes the operational entities affected by reset, the reference entities preserved, and the seed dataset structure.

---

## Operational Entities (Reset Target)

These tables contain business activity data that is **deleted** during reset. All rows are removed; tables remain.

### 1. Cost Sheet (`pettycash_sheets`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | Surrogate key |
| `public_id` | CHAR(36) | UUID, unique |
| `title` | VARCHAR(255) | |
| `owner_uid` | VARCHAR(64) | Nextcloud user UID |
| `account_id` | BIGINT FK | References `pettycash_accounts.id` |
| `currency_id` | BIGINT FK | References `pettycash_currencies.id` |
| `status` | VARCHAR(40) | OPEN, SUBMITTED, COST_CENTER, SENIOR, FINANCE, CORRECTION, COMPLETED, COMPLETED_WITH_REJECTIONS |
| `submitted_total_minor` | BIGINT NULL | |
| `created_at` | DATETIME | |
| `first_submitted_at` | DATETIME NULL | |
| `management_completed_at` | DATETIME NULL | |
| `finance_started_at` | DATETIME NULL | |
| `completed_at` | DATETIME NULL | |
| `lock_version` | INT | Optimistic locking |

**Reset action**: DELETE all rows.

**Dependencies**: Parent of `pettycash_transactions` (via `sheet_id`).

---

### 2. Transaction (`pettycash_transactions`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `sheet_id` | BIGINT FK | References `pettycash_sheets.id` |
| `owner_uid` | VARCHAR(64) | |
| `active_revision_id` | BIGINT FK NULL | References `pettycash_transaction_revisions.id` |
| `current_stage` | VARCHAR(24) | DRAFT, COST_CENTER, SENIOR, FINANCE, CORRECTION, COMPLETED |
| `current_status` | VARCHAR(24) | DRAFT, AWAITING_COST_CENTER_REVIEW, AWAITING_SENIOR_REVIEW, AWAITING_FINANCE_REVIEW, AWAITING_PURCHASER_CORRECTION, APPROVED, REJECTED |
| `final_outcome` | VARCHAR(16) NULL | APPROVED, REJECTED |
| `created_at` | DATETIME | |
| `updated_at` | DATETIME | |
| `lock_version` | INT | |

**Reset action**: DELETE all rows.

**Dependencies**: Child of sheets; parent of revisions, decisions, evidence, audit.

---

### 3. Transaction Revision (`pettycash_transaction_revisions`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `transaction_id` | BIGINT FK | References `pettycash_transactions.id` |
| `revision_number` | INT | 1 = draft, 2+ = corrections |
| `expense_date` | DATE | |
| `amount_minor` | BIGINT | |
| `description` | TEXT NULL | |
| `cost_center_id` | BIGINT FK NULL | |
| `cost_center_code` | VARCHAR(64) NULL | Snapshotted |
| `cost_center_name` | VARCHAR(255) NULL | Snapshotted |
| `expense_type_id` | BIGINT FK NULL | |
| `expense_type_title` | VARCHAR(255) NULL | Snapshotted |
| `manager_uid` | VARCHAR(64) NULL | |
| `senior_manager_uid` | VARCHAR(64) NULL | |
| `created_at` | DATETIME | |
| `created_by` | VARCHAR(64) | |
| `activated_at` | DATETIME NULL | |
| `supersedes_revision_id` | BIGINT FK NULL | |

**Reset action**: DELETE all rows.

**Dependencies**: Child of transactions; **referenced by** `pettycash_workflow_decisions.revision_id`.

---

### 4. Workflow Decision (`pettycash_workflow_decisions`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `transaction_id` | BIGINT FK | References `pettycash_transactions.id` |
| `revision_id` | BIGINT FK | References `pettycash_transaction_revisions.id` |
| `stage` | VARCHAR(24) | COST_CENTER, SENIOR, FINANCE, CORRECTION |
| `decision` | VARCHAR(16) | APPROVE, REJECT, RETURN |
| `explanation` | TEXT NULL | |
| `actor_uid` | VARCHAR(64) | |
| `actor_name` | VARCHAR(255) | |
| `actor_role` | VARCHAR(32) | |
| `command_id` | CHAR(36) | Unique |
| `decided_at` | DATETIME | |

**Reset action**: DELETE all rows.

**Dependencies**: Child of transactions AND revisions. **Must be deleted BEFORE transaction revisions** (PC-02).

---

### 5. Evidence (`pettycash_evidence`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `transaction_id` | BIGINT FK | References `pettycash_transactions.id` |
| `origin_revision_id` | BIGINT FK | References `pettycash_transaction_revisions.id` |
| `appdata_key` | VARCHAR(1024) | Key for PrivateFileStore |
| `original_name` | VARCHAR(255) | |
| `media_type` | VARCHAR(255) | |
| `size_bytes` | BIGINT | |
| `checksum` | VARCHAR(128) | |
| `active` | BOOLEAN | Default true |
| `uploaded_by` | VARCHAR(64) | |
| `uploaded_at` | DATETIME | |
| `deactivated_by` | VARCHAR(64) NULL | |
| `deactivated_at` | DATETIME NULL | |
| `deactivation_reason` | TEXT NULL | |

**Reset action**: 
1. Delete the entire `evidence/` AppData folder via `ISimpleFolder::delete()` — documented as "Remove the folder and all the files in it" — recursive removal of flat, nested, and previously unknown orphaned files
2. Verify folder absence before database cleanup (`getFolder('evidence')` throws `NotFoundException` when absent)
3. Retry manifest stored at AppData root (`pettycash-evidence-cleanup-manifest.json`), OUTSIDE the deleted `evidence/` subtree — survives folder deletion
4. DELETE all evidence rows from `pettycash_evidence`
5. DELETE all rows from `pettycash_evidence_links`

**Dependencies**: Child of transactions; parent of evidence_links.

**Crash safety**: `ISimpleFolder::delete()` removes all evidence files while DB rows still exist (no key loss). If process crashes after folder deletion but before DB row deletion, retry reads manifest from AppData (outside deleted subtree) and re-deletes; DB deletes are idempotent. Folder absence is verified before DB cleanup; if folder still present after deletion, `EvidenceCleanupException` is thrown and complete cleanup cannot be proven.

**Enumeration mechanism**: `ISimpleFolder::delete()` on the `evidence/` folder — no `opendir()` (not part of the documented IAppData/ISimpleRoot/ISimpleFolder interface), no DB-key enumeration, no depth limit. Recursive deletion handles orphaned files by design.

---

### 6. Evidence Links (`pettycash_evidence_links`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `evidence_id` | BIGINT FK | References `pettycash_evidence.id` |
| `token_hash` | VARCHAR(128) | Unique |
| `active` | BOOLEAN | Default false |
| `expires_at` | DATETIME NULL | |
| `created_by` | VARCHAR(64) | |
| `created_at` | DATETIME | |
| `deactivated_by` | VARCHAR(64) NULL | |
| `deactivated_at` | DATETIME NULL | |

**Reset action**: DELETE all rows (after evidence).

---

### 7. Transaction Audit (`pettycash_transaction_audit`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `sheet_id` | BIGINT FK NULL | References `pettycash_sheets.id` |
| `transaction_id` | BIGINT FK NULL | References `pettycash_transactions.id` |
| `revision_id` | BIGINT FK NULL | References `pettycash_transaction_revisions.id` |
| `stage` | VARCHAR(24) | |
| `decision_id` | BIGINT FK NULL | References `pettycash_workflow_decisions.id` |
| `event_type` | VARCHAR(48) | REVISION_CREATED, TRANSACTION_CHANGED, SHEET_SUBMITTED, etc. |
| `actor_uid` | VARCHAR(64) | |
| `actor_name` | VARCHAR(255) | |
| `actor_role` | VARCHAR(32) | |
| `explanation` | TEXT | |
| `before_json` | TEXT | |
| `after_json` | TEXT | |
| `command_id` | CHAR(36) | |
| `occurred_at` | DATETIME | |

**Reset action**: DELETE all rows.

**Dependencies**: References operational IDs (sheet, transaction, revision, decision). No FK constraints to preserved tables.

---

### 8. Account Movements (`pettycash_account_movements`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `account_id` | BIGINT FK | References `pettycash_accounts.id` (preserved) |
| `movement_type` | VARCHAR(16) | CHARGE, CONSUMPTION |
| `amount_minor` | BIGINT | |
| `balance_after_minor` | BIGINT | |
| `description` | VARCHAR(1000) | |
| `source_revision_id` | BIGINT FK NULL | References `pettycash_transaction_revisions.id` |
| `source_decision_id` | BIGINT FK NULL | References `pettycash_workflow_decisions.id` |
| `command_id` | CHAR(36) | Unique |
| `actor_uid` | VARCHAR(64) | |
| `actor_name` | VARCHAR(255) | |
| `actor_role` | VARCHAR(32) | |
| `occurred_at` | DATETIME | |
| `sheet_public_id` | CHAR(36) NULL | Added in Version010600 |

**Reset action**: DELETE all rows.

**Dependencies**: References preserved `pettycash_accounts`. No cascade (accounts preserved).

**Note**: This table is the financial ledger. Deleting all rows removes all financial history. Account balances are separately reset to zero (see Financial Zero-State).

---

### 9. Command Results (`pettycash_command_results`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `command_id` | CHAR(36) | Unique |
| `payload_hash` | VARCHAR(64) | |
| `response_json` | TEXT | |
| `created_at` | DATETIME | |

**Reset action**: DELETE rows where `operation = 'transaction.create'` AND `target_public_id` IN (sheet public IDs being deleted). Other command results (e.g., account operations) are preserved per OD-02/OD-03.

**Note**: The DevSeedSheetsCommand only deletes command results for its fixture namespace (line 555-563). For full reset, we delete all command results tied to operational entities being removed.

**Also used for**: SQLite shared lock (special `command_id = '__reset_seed_lock__'`) — no new table needed.

---

### 10. Configuration Audit (`pettycash_configuration_audit`)

| Column | Type | Notes |
|--------|------|-------|
| `id` | BIGINT PK | |
| `public_id` | CHAR(36) | UUID, unique |
| `entity_type` | VARCHAR(64) | e.g., 'cost_center', 'expense_type', 'currency', 'role_assignment', 'account' |
| `entity_id` | VARCHAR(64) | |
| `event_type` | VARCHAR(48) | CREATED, UPDATED, DEACTIVATED, REACTIVATED |
| `actor_uid` | VARCHAR(64) | |
| `actor_name` | VARCHAR(255) | |
| `actor_role` | VARCHAR(32) | |
| `explanation` | TEXT | |
| `before_json` | TEXT | |
| `after_json` | TEXT | |
| `command_id` | CHAR(36) | |
| `occurred_at` | DATETIME | |

**Reset action**: DELETE rows where `entity_type` IN ('sheet', 'transaction', 'revision', 'evidence', 'workflow_decision', 'account_movement', 'command_result'). Preserve rows for reference data entities ('cost_center', 'expense_type', 'currency', 'role_assignment', 'account').

**Rationale**: This table audits both operational and reference data changes. Only operational audit rows are removed.

---

## Protected Entities (Preserved)

These tables are **never deleted or truncated** during reset. Their rows are preserved entirely.

### 1. Currencies (`pettycash_currencies`)

| Column | Type |
|--------|------|
| `id` | BIGINT PK |
| `code` | VARCHAR(3) | Unique (e.g., 'IRR', 'USD') |
| `name` | VARCHAR(100) |
| `minor_unit` | SMALLINT |
| `active` | BOOLEAN |
| `created_at`, `created_by`, `updated_at`, `updated_by`, `lock_version` | Audit |

**Preservation**: All rows, including active/inactive state.

---

### 2. Cost Centers (`pettycash_cost_centers`)

| Column | Type |
|--------|------|
| `id` | BIGINT PK |
| `public_id` | CHAR(36) |
| `code` | VARCHAR(64) | Unique |
| `name` | VARCHAR(255) |
| `description` | TEXT NULL |
| `valid_from` | DATE |
| `valid_to` | DATE NULL |
| `active` | BOOLEAN |
| `created_at`, `created_by`, `updated_at`, `updated_by`, `lock_version` | Audit |

**Preservation**: All rows, including validity dates and active state.

---

### 3. Expense Types (`pettycash_expense_types`)

| Column | Type |
|--------|------|
| `id` | BIGINT PK |
| `public_id` | CHAR(36) |
| `title` | VARCHAR(255) |
| `description` | TEXT NULL |
| `evidence_required` | BOOLEAN |
| `active` | BOOLEAN |
| `created_at`, `created_by`, `updated_at`, `updated_by`, `lock_version` | Audit |

**Preservation**: All rows.

---

### 4. Role Assignments (`pettycash_role_assignments`)

| Column | Type |
|--------|------|
| `id` | BIGINT PK |
| `public_id` | CHAR(36) |
| `user_uid` | VARCHAR(64) |
| `role` | VARCHAR(32) | PETTYCASH_PURCHASER, COST_CENTER_MANAGER, SENIOR_MANAGER, FINANCE |
| `cost_center_id` | BIGINT FK NULL | |
| `valid_from` | DATE |
| `valid_to` | DATE NULL |
| `active` | BOOLEAN |
| `created_at`, `created_by`, `updated_at`, `updated_by` | Audit (no lock_version) |

**Preservation**: All rows, including validity and active state.

---

### 5. Financial Accounts (`pettycash_accounts`)

| Column | Type |
|--------|------|
| `id` | BIGINT PK |
| `public_id` | CHAR(36) |
| `user_uid` | VARCHAR(64) |
| `currency_id` | BIGINT FK | References `pettycash_currencies.id` |
| `balance_minor` | BIGINT | Default 0 — **RESET TO 0** |
| `active` | BOOLEAN |
| `created_at`, `created_by`, `updated_at`, `updated_by`, `lock_version` | Audit |

**Preservation**: 
- Account definitions (id, public_id, user_uid, currency_id, active, audit columns) — **PRESERVED**
- `balance_minor` — **SET TO 0** (OD-03)
- `lock_version` — **INCREMENTED** during reset to maintain optimistic locking integrity
- `updated_at` — **SET TO NOW()**
- `updated_by` — **SET TO 'system:reset'** (synthetic identifier for audit trail)

**Unique constraint**: `(user_uid, currency_id)` — one account per user per currency.

---

## Nextcloud Platform Entities (Preserved, External)

These are not PettyCash tables but are explicitly preserved:

- `oc_users` — User accounts
- `oc_groups` — Groups
- `oc_group_user` — Group memberships
- `oc_user_status` — User status
- `oc_preferences` — User preferences
- All other Nextcloud core tables
- Other applications' tables

---

## Seed Dataset (Created by `pettycash:seed`)

### Seed Invariants (OD-04, FR-013-013 to FR-013-022)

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

### Purchaser Eligibility (FR-013-020, PC-04)

A user is an eligible purchaser if:
1. Has active role assignment: `role = 'PETTYCASH_PURCHASER'` AND `active = true` AND validity includes today
2. Has at least one active IRR account (`pettycash_accounts` WHERE `currency_id` = IRR currency ID AND `active = true`)
3. Has at least one authorized cost center (via active role assignment with non-null `cost_center_id` valid today)

### Deterministic Distribution Algorithm

1. Fetch all eligible purchasers, sort by `user_uid` ASC
2. For sheet index 0..19: assign to `purchasers[sheet_index % purchaser_count]`
3. This ensures reproducible distribution and fair allocation

### Deterministic Logical Data (PC-06: Jalali dates via morilog/jalali)

| Field | Generation |
|-------|------------|
| Sheet title | `Dev Reset Seed · Sheet {1..20}` |
| Transaction description | Cycle: `["Office supplies", "Travel expense", "Meal allowance", "Equipment purchase", "Service fee"]` |
| Amount (minor units) | `100000 + (transaction_global_index * 1000)` — 100,000 IRR = 1,000 Tomans base |
| Expense date | Jalali 1403-01-01 + `(transaction_global_index % 30)` days (spread across one month), converted to Gregorian via `morilog/jalali` |
| Cost center | **First authorized cost center for the purchaser** (by surrogate ID ASC) — PC-04 |
| Expense type | Cycle through first 2 active expense types (by ID ASC) |

### Seed Prerequisites (FR-013-023, PC-04)

Must exist before seed:
- At least 1 eligible purchaser (PETTYCASH_PURCHASER role + active IRR account + authorized cost center)
- IRR currency exists and is active
- At least 1 active cost center
- At least 1 active expense type (preferably 2+ for variation)

If any missing: exit FAILURE with specific error, zero writes.

### Seed Nonempty Rejection (FR-013-024)

Before any write, count rows in all operational tables. If any > 0: exit FAILURE with table names, zero writes.

---

## Financial Zero-State (Post-Reset) (PC-05)

| Entity | State |
|--------|-------|
| `pettycash_accounts.balance_minor` | 0 for all rows |
| `pettycash_accounts.lock_version` | Incremented by 1 for rows where balance was reset |
| `pettycash_accounts.updated_at` | NOW() for rows where balance was reset |
| `pettycash_accounts.updated_by` | 'system:reset' for rows where balance was reset (synthetic identifier, not a real Nextcloud user UID) |
| `pettycash_account_movements` | 0 rows |
| Funding/top-up records | Removed (in account_movements) |
| Withdrawal/deduction records | Removed (in account_movements) |
| Transfer records | Removed (in account_movements) |
| Payment records | Removed (in account_movements) |
| Settlement records | Removed (in account_movements) |
| Financial adjustment records | Removed (in account_movements) |

**Mechanism**: 
1. `UPDATE pettycash_accounts SET balance_minor = 0, lock_version = lock_version + 1, updated_at = NOW(), updated_by = 'system:reset' WHERE balance_minor != 0`
2. `DELETE FROM pettycash_account_movements`

**Dry-run accuracy**: Uses `COUNT(*) WHERE balance_minor != 0` (not `countAll()`) to report only accounts that will actually be reset.

**Stale aggregate caveat**: After `FinancialZeroState` completes, any in-memory `PettyCashAccount` aggregates are stale (balance and lock_version changed via raw SQL). Aggregates must be reloaded from the repository before use.

No compensating movements generated (OD-03).

---

## Corrected Deletion Order (Dependency Graph) — PC-02

Based on migration analysis (Version010100, Version010200, Version010000):

```
pettycash_evidence_links
    ↓ (FK to evidence_id)
pettycash_evidence
    ↓ (FK to transaction_id)
pettycash_workflow_decisions
    ↓ (FK to transaction_id, revision_id)
pettycash_transaction_revisions
    ↓ (FK to transaction_id)
pettycash_transactions
    ↓ (FK to sheet_id)
pettycash_sheets
    ↓ (no FK from operational tables)
pettycash_account_movements
    ↓ (FK to account_id, but accounts preserved)
pettycash_transaction_audit
    ↓ (references sheet/transaction/revision/decision IDs)
pettycash_command_results (operational subset)
    ↓ (references sheet public IDs)
pettycash_configuration_audit (operational subset)
    ↓ (references operational entity_types)
```

**Key Correction**: `pettycash_workflow_decisions` depends on BOTH `transaction_id` AND `revision_id`, so it must be deleted **BEFORE** `pettycash_transaction_revisions` (PC-02).

**Evidence files**: Deleted via `ISimpleFolder::delete()` on the dedicated `evidence/` AppData folder — recursive removal of flat, nested, and previously unknown orphaned files. Retry manifest stored at AppData root (`pettycash-evidence-cleanup-manifest.json`), outside the deleted subtree. Folder absence verified before DB cleanup.

---

## Entity Ownership Summary

| Entity | Owner | Reset Policy |
|--------|-------|--------------|
| Sheets | Purchaser (owner_uid) | DELETE all |
| Transactions | Purchaser (owner_uid) | DELETE all |
| Revisions | System (snapshots) | DELETE all |
| Workflow Decisions | Review actors | DELETE all (BEFORE revisions) |
| Evidence | Purchaser (uploaded_by) | DELETE files + rows |
| Evidence Links | System | DELETE all |
| Transaction Audit | System | DELETE operational rows |
| Account Movements | System (ledger) | DELETE all |
| Command Results | System | DELETE operational subset |
| Configuration Audit | System | DELETE operational subset |
| Accounts | User (user_uid) | PRESERVE definition, RESET balance_minor=0, INCREMENT lock_version |
| Currencies | System | PRESERVE all |
| Cost Centers | System | PRESERVE all |
| Expense Types | System | PRESERVE all |
| Role Assignments | System | PRESERVE all |
| Nextcloud Users | Platform | PRESERVE all |

---

## State Transitions (Seed Only)

```
[Empty Operational DB] 
    → (seed) 
    → 20 ExpenseSheet(status=OPEN) 
        → each sheet: 5 ExpenseTransaction(status=DRAFT, stage=DRAFT) 
            → each transaction: 1 TransactionRevision(number=1, draft) 
                → (no activation, no submission, no decisions)
```

No financial movements created. No balance changes.

---

## Verification Queries (Post-Reset)

```sql
-- All operational tables empty
SELECT 'sheets' AS table_name, COUNT(*) FROM pettycash_sheets
UNION ALL SELECT 'transactions', COUNT(*) FROM pettycash_transactions
UNION ALL SELECT 'revisions', COUNT(*) FROM pettycash_transaction_revisions
UNION ALL SELECT 'decisions', COUNT(*) FROM pettycash_workflow_decisions
UNION ALL SELECT 'evidence', COUNT(*) FROM pettycash_evidence
UNION ALL SELECT 'evidence_links', COUNT(*) FROM pettycash_evidence_links
UNION ALL SELECT 'account_movements', COUNT(*) FROM pettycash_account_movements
UNION ALL SELECT 'transaction_audit', COUNT(*) FROM pettycash_transaction_audit
-- command_results and configuration_audit require WHERE clauses

-- All account balances zero
SELECT public_id, user_uid, balance_minor FROM pettycash_accounts WHERE balance_minor != 0;
-- Expected: 0 rows

-- Reference data preserved
SELECT COUNT(*) FROM pettycash_currencies;
SELECT COUNT(*) FROM pettycash_cost_centers;
SELECT COUNT(*) FROM pettycash_expense_types;
SELECT COUNT(*) FROM pettycash_role_assignments;
SELECT COUNT(*) FROM pettycash_accounts; -- definitions preserved
```

---

## Verification Queries (Post-Seed)

```sql
-- Exact counts
SELECT COUNT(*) FROM pettycash_sheets; -- 20
SELECT COUNT(*) FROM pettycash_transactions; -- 100
SELECT COUNT(*) FROM pettycash_transaction_revisions; -- 100 (rev 1 only)
SELECT COUNT(*) FROM pettycash_workflow_decisions; -- 0
SELECT COUNT(*) FROM pettycash_evidence; -- 0
SELECT COUNT(*) FROM pettycash_account_movements; -- 0

-- All sheets OPEN
SELECT COUNT(*) FROM pettycash_sheets WHERE status != 'OPEN'; -- 0

-- All transactions DRAFT
SELECT COUNT(*) FROM pettycash_transactions WHERE current_status != 'DRAFT' OR current_stage != 'DRAFT'; -- 0

-- All IRR currency
SELECT COUNT(*) FROM pettycash_sheets WHERE currency_id != (SELECT id FROM pettycash_currencies WHERE code = 'IRR'); -- 0
SELECT COUNT(*) FROM pettycash_transactions t 
JOIN pettycash_sheets s ON t.sheet_id = s.id 
WHERE s.currency_id != (SELECT id FROM pettycash_currencies WHERE code = 'IRR'); -- 0

-- 5 transactions per sheet
SELECT sheet_id, COUNT(*) as txn_count FROM pettycash_transactions GROUP BY sheet_id HAVING txn_count != 5; -- 0 rows

-- All account balances zero
SELECT COUNT(*) FROM pettycash_accounts WHERE balance_minor != 0; -- 0
```

---

## Traceability

| Spec Element | Data Model Section |
|--------------|-------------------|
| FR-013-002 (operational tables) | Operational Entities |
| FR-013-003 (evidence files) | Evidence |
| FR-013-004 (deletion order) | **Corrected Deletion Order** (PC-02) |
| FR-013-006 (preserved tables) | Protected Entities |
| FR-013-011 (zero balances) | Financial Zero-State |
| FR-013-013 to FR-013-022 (seed) | Seed Dataset |
| FR-013-024 (nonempty rejection) | Seed Prerequisites |
| OD-01 (no backup) | N/A (operational) |
| OD-02 (existing DB only) | Overview |
| OD-03 (zero balances, preserve accounts) | Financial Zero-State, Protected Entities |
| OD-04 (seed invariants) | Seed Dataset |
| PC-02 (corrected deletion order) | Corrected Deletion Order |
| PC-04 (authorized cost centers) | Purchaser Eligibility, Deterministic Logical Data |
| PC-05 (financial zero-state verification) | Financial Zero-State |
| PC-06 (Jalali dates) | Deterministic Logical Data |

---

## Migration Verification (PC-02 Source)

The corrected deletion order is derived from these migration files:

| Migration | Tables Created | Key Dependencies |
|-----------|----------------|------------------|
| Version010000 | currencies, cost_centers, expense_types, role_assignments, accounts, account_movements | account_movements → accounts |
| Version010100 | sheets, transactions, transaction_revisions, workflow_decisions | transactions → sheets; revisions → transactions; **decisions → transactions, revisions** |
| Version010200 | evidence, evidence_links, transaction_audit, configuration_audit, command_results | evidence_links → evidence; evidence → transactions; audit references operational IDs |

**Critical finding**: `pettycash_workflow_decisions` has FK columns for both `transaction_id` and `revision_id` (Version010100 lines 63-68), confirming it must be deleted before `pettycash_transaction_revisions`.