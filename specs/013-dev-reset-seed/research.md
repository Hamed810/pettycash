# Research: Development & Test Reset and Seed

## Decisions

### 1. Command Architecture: Three Commands with Shared Service Layer

**Decision**: Three separate OCC commands (`pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed`) sharing a common service layer (`ResetSeedService`).

**Rationale**: 
- The spec explicitly requires three commands (FR-013-001, FR-013-013, FR-013-028)
- Each command has different safety requirements (reset needs `--confirm`, seed does not)
- Shared service layer avoids code duplication for environment gates, locking, and database operations
- Matches Symfony Console best practices for related operational commands

**Alternatives considered**:
- Single command with subcommands — rejected because Symfony Console subcommands have different flag inheritance
- Single command with mode flag — rejected because it conflates destructive and non-destructive operations

---

### 2. Environment Safety: Debug Gate + Explicit Marker

**Decision**: Use Nextcloud's `debug` system value AND environment variable `PETTYCASH_DEV_RESET_ALLOWED=1`.

**Rationale**:
- `DevSeedSheetsCommand` already uses the debug gate as established pattern
- Environment variable provides defense-in-depth against accidental debug-mode enablement in production
- Both must be true; neither alone is sufficient (FR-013-033, FR-013-034)

---

### 3. Concurrency Protection: Per-Backend Crash-Safe Locking (PC-01, A2-1, A2-2)

**Decision**: Use **one shared lock** covering all three commands with key `0x50435253`, with per-backend crash-safe synchronization:

| Backend | Mechanism | Crash safety | Stale-lock recovery |
|---------|-----------|--------------|---------------------|
| PostgreSQL | `pg_try_advisory_lock` / `pg_advisory_unlock` | Connection-scoped; auto-released on connection close | Automatic — no stale state survives connection death |
| MySQL / MariaDB | `GET_LOCK` / `RELEASE_LOCK` | Connection-scoped; auto-released on connection close | Automatic — no stale state survives connection death |
| SQLite | `flock()` on a dedicated lock file | File-descriptor lifetime; OS releases on process exit/crash | Automatic — no stale row, no circular dependency |

**Rationale**:
- Spec requires exclusive execution locking (FR-013-010)
- Single lock prevents concurrent execution of ANY combination (reset+seed, reset+reset-seed, etc.)
- Advisory locks (PG/MySQL) are session-scoped and automatically released on connection close — crash-safe by design
- SQLite `flock()` is process-lifetime — the OS releases it automatically when the process crashes or exits; no stale lock row, no circular dependency where an existing row prevents reacquisition
- No additional table or schema changes required (OD-02) — SQLite uses a filesystem lock file, not a DB table
- Works across all three declared database backends (mysql, pgsql, sqlite)

**SQLite flock() design**:
- Open a dedicated lock file (in Nextcloud's data directory, shared by all participating processes)
- Acquire exclusive non-blocking lock (`LOCK_EX | LOCK_NB`)
- Hold the file descriptor open for the entire operation duration (including transaction commit and filesystem writes)
- Release by closing the file descriptor (or explicit `LOCK_UN`) in a `finally` block
- On crash/exit, the OS releases the flock automatically — no stale-lock detection needed

**Normal write path participation**:
- Normal application write paths (`SheetService::createSheet`, `TransactionService::createTransaction`, evidence upload, and all mutation paths — not restricted to the three creation methods) attempt non-blocking acquisition of the same shared lock before mutating
- If acquisition fails (reset holds the lock), the write is refused immediately with `ConcurrencyException` — lock acquisition and write are in the same critical section, no TOCTOU window
- Internal seed path authorized via `QuarantineManager::authorizeInternal(true)` to bypass while the same command holds the lock

**No quarantine flag**: The `IConfig`-based `pettycash.reset.in_progress` flag is NOT used for atomic isolation. An advisory flag checked separately from the mutation cannot prevent TOCTOU races. The shared lock is the sole enforcement mechanism.

**Alternatives considered**:
- Per-command lock keys — rejected because they allow concurrent execution of different commands (violates PC-01)
- Dedicated lock table — rejected because it requires schema change (OD-02)
- SQLite DB-row lock (`pettycash_command_results` with `command_id='__reset_seed_lock__'`) — **rejected**: circular stale-lock recovery; an existing lock row prevents the reacquisition required to remove it
- File-based lock (flock) — **selected for SQLite**: process-lifetime, OS auto-release on crash, no circular dependency, requires all processes to share the same verified locking filesystem

---

### 4. Operational Data Inventory: Dependency-Aware Deletion Order (PC-02)

**Decision**: Delete in this corrected order (respecting foreign keys and logical dependencies):

1. `pettycash_evidence_links` (depends on evidence)
2. `pettycash_evidence` (depends on transactions)
3. `pettycash_workflow_decisions` (depends on transactions AND revisions)
4. `pettycash_transaction_revisions` (depends on transactions)
5. `pettycash_transactions` (depends on sheets)
6. `pettycash_sheets` (root aggregate)
7. `pettycash_account_movements` (depends on accounts — preserved)
8. `pettycash_transaction_audit` (references operational IDs)
9. `pettycash_command_results` (operational subset, excludes lock row)
10. `pettycash_configuration_audit` (operational subset)

**Critical correction**: `pettycash_workflow_decisions` depends on BOTH `transaction_id` AND `revision_id`, so it must be deleted **BEFORE** `pettycash_transaction_revisions`.

**Rationale**:
- Foreign key constraints require children before parents
- Evidence files deleted BEFORE evidence metadata rows (keys still available)
- Audit and command results tables have no FK constraints but reference operational IDs
- `pettycash_configuration_audit` contains both operational and reference-data rows; only delete rows where `entity_type` matches operational entities
- Lock row (`command_id='__reset_seed_lock__'`) excluded from `pettycash_command_results` cleanup (A2-2)

**Alternatives considered**:
- TRUNCATE with CASCADE — rejected because it would require disabling FK checks and could affect preserved tables
- Single DELETE with JOINs — rejected because it's complex and backend-specific

---

### 5. Complete Evidence Cleanup via `ISimpleFolder::delete()` (A1-1, A1-2, A1-3)

**Verified storage API contract**: `IAppData` extends `ISimpleRoot` and adds no methods (`vendor/nextcloud/ocp/OCP/Files/IAppData.php`). `ISimpleRoot` exposes `getFolder(string)`, `getDirectoryListing(): ISimpleFolder[]`, `newFolder(string)` (`vendor/nextcloud/ocp/OCP/Files/SimpleFS/ISimpleRoot.php`). `ISimpleFolder` exposes `getDirectoryListing(): ISimpleFile[]`, `fileExists(string)`, `getFile(string)`, `newFile(string)`, `delete()`, `getName()`, `getFolder(string)`, `newFolder(string)` (`vendor/nextcloud/ocp/OCP/Files/SimpleFS/ISimpleFolder.php`). **`ISimpleFolder::delete()` is documented as "Remove the folder and all the files in it"** — recursive deletion of the folder and everything beneath it. **`opendir()` is not part of any documented public interface** — absent from IAppData, ISimpleRoot, and ISimpleFolder. `AppDataEvidenceStore::listEvidenceKeys()` must not use `opendir()`.

**Mechanism**: Delete the dedicated `evidence/` folder via `ISimpleFolder::delete()`:

1. Get the `evidence/` folder via `$this->appData->getFolder('evidence')` (or `newFolder('evidence')` if absent)
2. Call `$folder->delete()` — removes the folder and ALL contents recursively, including orphaned files never tracked in `pettycash_evidence`
3. Verify folder absence before database cleanup (`getFolder('evidence')` throws `NotFoundException` when absent)
4. Delete DB rows (`pettycash_evidence_links`, `pettycash_evidence`) only after folder confirmed gone
5. Retry manifest stored at AppData root (`pettycash-evidence-cleanup-manifest.json`), OUTSIDE the deleted `evidence/` subtree — survives folder deletion
6. Clear manifest on success

**Mandatory criteria verification** (all satisfied):

| Criterion | How satisfied |
|-----------|---------------|
| Exclusive ownership of the evidence subtree | `evidence/` folder is exclusively owned by PettyCash (`AppDataEvidenceStore::EVIDENCE_FOLDER = 'evidence'`) |
| Complete removal of flat and nested evidence | `ISimpleFolder::delete()` — documented "Remove the folder and all the files in it" — recursive |
| Removal of previously unknown orphaned files | `delete()` removes everything beneath the folder, including files never tracked in `pettycash_evidence` |
| Preservation of unrelated AppData | Only the `evidence/` folder is deleted; all other AppData folders/files are untouched |
| Retry-manifest placement outside the deleted subtree | Manifest at AppData root, NOT under `evidence/` |
| Safe retry after interrupted deletion | `retryFailed()` re-deletes the folder if still present; manifest survives folder deletion |
| Verification of folder absence before DB cleanup | `getFolder('evidence')` checked after `delete()`; exception thrown if folder still present |
| Accurate, non-mutating dry-run behavior | Dry-run uses only `getFolder()` / `getDirectoryListing()` (read-only); never calls `delete()`, `putContent()`, or `newFile()` |
| Failure propagation when complete cleanup cannot be proven | `EvidenceCleanupException` thrown if `delete()` fails or folder still exists after deletion |

**Failure Handling** (A1-1, A1-2, A1-3):
- **Folder deleted BEFORE DB rows**: `ISimpleFolder::delete()` removes all evidence files while DB rows still exist (no key loss)
- **Manifest outside deleted subtree**: Retry manifest at AppData root survives `evidence/` folder deletion
- **No partial success**: If folder deletion fails or folder still present after deletion, `EvidenceCleanupException` thrown, command exits FAILURE; manifest persists for retry
- **Crash recovery**: If process crashes after folder deletion but before DB deletion, retry re-deletes; DB deletes are idempotent
- **No backup/restore**: OD-01 — permanently deleted data is not guaranteed recoverable

**Why this replaces the DB-key enumeration approach**: The previous design enumerated `appdata_key` values from `pettycash_evidence` and deleted files one-by-one via `PrivateFileStore::deleteDraftEvidence()`. This could not reach orphaned files (never inserted into DB or inserted by another path) and `listEvidenceKeys()` relied on `opendir()` which is outside the public interface. Folder deletion via `ISimpleFolder::delete()` is complete, interface-compliant, and handles orphans by design.

**Alternatives considered**:
- DB-key enumeration + per-file deletion — **rejected**: cannot reach orphaned files; `opendir()` not in public interface
- `getDirectoryListing()` recursive enumeration — **rejected**: no method to list subfolders by name; `getFolder(string $name)` requires knowing the name in advance; deep orphan enumeration not possible
- `ISimpleFolder::delete()` on `evidence/` folder — **selected**: complete recursive removal, interface-compliant, handles orphans by design

---

### 6. Deterministic Seed: Round-Robin Purchaser Distribution (PC-04, PC-06)

**Decision**: 
- Fetch eligible purchasers (users with PETTYCASH_PURCHASER role + active IRR account + authorized cost center) sorted by UID
- Distribute 20 sheets round-robin among them
- Use Jalali date offsets from reference date 1403-01-01 via `morilog/jalali`
- Use fixed amounts: 100000 + (index * 1000) minor units
- Use at least 2 active expense types, 1 active cost center from purchaser's authorized set
- All descriptions from fixed array cycled deterministically

**Rationale**:
- Spec requires deterministic logical data (FR-013-021)
- Round-robin by UID sort order is documented, repeatable
- Fixed date/amount/description arrays ensure logical equivalence across runs
- Reuses `SheetService::createSheet()` and `TransactionService::createTransaction()` (FR-013-025)
- Draft transactions don't trigger financial movements (OD-04)
- Jalali dates via `morilog/jalali` already in composer.json (PC-06)
- Cost center selected from purchaser's authorized cost centers (PC-04)

**Alternatives considered**:
- Random distribution with fixed seed — rejected because round-robin is more transparent
- Single purchaser — rejected because spec requires distribution among eligible purchasers (FR-013-020)
- New dependency for dates — rejected because `morilog/jalali` already available

---

### 7. Seed Precondition Validation: Fail-Fast on Nonempty Dataset

**Decision**: Before any writes, count operational rows across all operational tables. If any > 0, exit FAILURE with specific table names.

**Rationale**:
- FR-013-024: "reject execution if the database already contains any operational data"
- Must fail before any mutation (no partial writes)
- Checking all tables ensures seed only runs on truly clean/reset state

**Alternatives considered**:
- Delete existing then seed — rejected by FR-013-024 explicitly
- TRUNCATE then seed — rejected because it conflates reset and seed

---

### 8. Operational Isolation from Conflicting Writes (A2-3, A3-1, A10-1)

**Decision**: Use **shared advisory lock participation by normal write paths** as the sole enforcement mechanism for atomic operational isolation.

**Rationale**:
- Shared advisory lock (key `0x50435253`) prevents concurrent reset/seed/reset-seed commands but does not block normal application writes via OCS API
- Normal write paths (`SheetService::createSheet`, `TransactionService::createTransaction`, evidence upload) attempt **non-blocking acquisition of the same shared advisory lock** before mutating
- If acquisition fails (reset holds the lock), the write is refused immediately with `ConcurrencyException` — lock acquisition and write are in the same critical section, so there is no TOCTOU window
- **No quarantine flag**: The `IConfig`-based `pettycash.reset.in_progress` flag is NOT used for atomic isolation. An advisory flag checked separately from the mutation cannot prevent TOCTOU races.
- **Lock ownership**: Advisory locks are connection-scoped; same connection that acquires must release (in `finally` block)
- **Crash recovery**: Advisory locks auto-release on connection close (PostgreSQL `pg_advisory_lock`, MySQL `GET_LOCK`); SQLite lock row removed explicitly on release; stale lock row cleared by re-acquisition
- **Internal seed authorization**: `QuarantineManager::authorizeInternal(true)` permits the reset/seed command's own internal seed path to use application write services while the lock is held by the same command; external callers are always blocked
- **Background operations**: Background jobs/cron writing operational data must also acquire the shared lock (non-blocking) before mutating, or be refused during an active reset
- Uses existing Nextcloud infrastructure (`IDBConnection` advisory locks) — no new tables, no schema changes (OD-02), works across all three declared backends (mysql, pgsql, sqlite)

**Alternatives considered**:
- Quarantine flag via `IConfig` — rejected because it is TOCTOU (checked separately from mutation) and is "another advisory flag" that cannot substitute for atomic isolation
- Per-command lock keys — rejected because they allow concurrent execution of different commands
- Dedicated lock table — rejected because it requires schema change (OD-02)
- File-based lock — rejected because it doesn't work in clustered/containerized environments

---

### 9. Financial Zero-State: Direct Balance Assignment (PC-05, A5-1, A5-2, A5-3)

**Decision**: 
- Set `pettycash_accounts.balance_minor = 0` for all accounts directly via UPDATE
- Increment `lock_version`, set `updated_at=NOW()`, `updated_by='system:reset'`
- DELETE all rows from `pettycash_account_movements`
- Dry-run uses `countNonZeroBalances()` (WHERE balance_minor != 0) — accurate count of accounts to reset
- Do NOT generate compensating movements or reversal transactions (OD-03)

**Rationale**:
- `PettyCashAccount::balanceMinor` is the stored balance field
- Balance is updated by `charge()` and `consume()` methods which create AccountMovement rows
- Account movements are the ledger; deleting them removes history
- Direct assignment is explicit and matches OD-03
- Dry-run accuracy: only accounts with non-zero balance are counted
- `updated_by='system:reset'` is a synthetic identifier for audit trail, NOT a real Nextcloud user UID

**Alternatives considered**:
- Generate reversing movements — rejected by OD-03 explicitly
- Only delete movements, leave balance — rejected because balance would be inconsistent with empty ledger
- Drop and recreate accounts table — rejected by OD-02 (no schema changes)

---

## Technology Choices

| Area | Choice | Source |
|------|--------|--------|
| CLI Framework | Symfony Console (existing) | DevSeedSheetsCommand, EvidenceReconcileCommand |
| Database Access | Nextcloud IDBConnection / IQueryBuilder | Existing migrations and repositories |
| Advisory Lock | Single shared key `0x50435253`; PostgreSQL `pg_try_advisory_lock`; MySQL `GET_LOCK`; SQLite `flock()` on dedicated lock file (process-lifetime, no DB row) | FR-013-010, ACC-002, PC-01 |
| File Storage | PrivateFileStore port | Existing pattern in DevSeedSheetsCommand |
| Environment Gate | IConfig::getSystemValueBool('debug') + getenv('PETTYCASH_DEV_RESET_ALLOWED') | FR-013-007, DevSeedSheetsCommand |
| Quarantine Flag | Not used for atomic isolation (demoted to observability only); shared lock participation is the enforcement mechanism | A2-3, A3-1, A10-1 |
| Evidence Enumeration | `ISimpleFolder::delete()` on dedicated `evidence/` folder (recursive, interface-compliant); no `opendir()`; no DB-key enumeration | A1-1, A1-3, FR-013-003 |
| Transaction Management | TransactionManager port | SheetService, TransactionService |
| Audit Writing | AuditWriter port | TransactionService |
| Evidence Cleanup | EvidenceCleanupManager — `ISimpleFolder::delete()` on `evidence/` folder; manifest outside deleted subtree; folder absence verified before DB cleanup | A1-1, A1-2, A1-3 |
| Date Handling | morilog/jalali ^3 (already in composer.json) | PC-06 |

---

## Integration Points

| Component | Integration Method |
|-----------|-------------------|
| SheetService | `createSheet(title, accountId?)` — reused for seed |
| TransactionService | `createTransaction(sheetId, date, amount, commandId, description?, costCenterId?, expenseTypeId?)` — reused for seed |
| PrivateFileStore | `deleteDraftEvidence(key)`, `exists(key)`, `put(key, content)`, `read(key)` — evidence cleanup + retry manifest |
| AccountRepository | `countAll()`, `findActiveByUserAndCurrency()` — for balance reset and purchaser eligibility |
| AccountMovementRepository | Raw DELETE via DatabaseAdapter — for movement removal |
| CostCenterRepository | `findAllActiveOn()` — for seed prerequisites |
| ExpenseTypeRepository | `findAllActive()` — for seed prerequisites |
| RoleAssignmentRepository | `findAllByRole()`, `findActiveByUserUid()` — for purchaser eligibility and authorized cost centers |
| CurrencyRepository | `findActiveByCode('IRR')` — for seed currency |
| IDBConnection | Advisory lock, raw DELETE/UPDATE for audit/command tables |
| IConfig | Debug gate check only; quarantine flag demoted to observability-only (not used for atomic isolation) |
| IUserManager | User lookup for seed distribution |
| IUserSession | Session switching for seed |

---

## Database Backend Compatibility (ACC-002)

All operations must work on `mysql`, `pgsql`, `sqlite`:

- Advisory lock: Use `IDBConnection::getDatabaseProvider()` to select correct lock function
- SQLite: Uses existing `pettycash_command_results` table for lock row — no new table
- Bulk DELETE: Chunk IN lists where backend has limits (MySQL/MariaDB ~1000)
- Transaction wrapping: Use `TransactionManager` for application-level transactions
- Date handling: Use DateTimeImmutable; Jalali dates generated in PHP via `morilog/jalali`, stored as Gregorian DATE_IMMUTABLE

---

## Traceability to Spec

| Spec Requirement | Research Decision |
|------------------|-------------------|
| FR-013-001, FR-013-013, FR-013-028 | Three separate commands with shared service |
| FR-013-007, FR-013-033-035 | Debug gate + env var, checked first |
| FR-013-010 | Shared advisory lock with single key |
| FR-013-002, FR-013-004 | Dependency-aware deletion order (workflow_decisions before transaction_revisions) |
| FR-013-003 | Evidence file deletion via EvidenceCleanupManager + PrivateFileStore |
| FR-013-011 | Direct balance UPDATE + movement DELETE |
| FR-013-013, FR-013-025 | Reuse SheetService/TransactionService |
| FR-013-020 | Round-robin by UID among eligible purchasers with authorized cost centers |
| FR-013-021 | Fixed arrays for descriptions, amounts, dates |
| FR-013-024 | Preflight count check, fail if > 0 |
| FR-013-009, FR-013-029 | Dry-run = SELECT COUNT + report |
| FR-013-031 | Seed failure leaves reset state; no auto-rollback |
| OD-01 | No backup; explicit failure reporting |
| OD-02 | Existing DB only; no schema changes |
| OD-03 | Direct balance reset, no compensating movements |
| OD-04 | 20 sheets, 5 txns/sheet, 100 total, IRR, draft only, zero financial effects |
| A2-3/A3-1/A10-1 | Shared advisory lock participation by normal write paths for operational isolation |
| A5-1 | Dry-run uses countNonZeroBalances() for accuracy |
| A5-2 | updated_by='system:reset' documented as synthetic identifier |