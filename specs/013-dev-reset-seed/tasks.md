---
description: "Task list for Feature 013: Development & Test Reset and Seed"
---

# Tasks: 013-dev-reset-seed

**Input**: Design documents from `/specs/013-dev-reset-seed/`

**Prerequisites**: plan.md (required), spec.md (required for user stories), research.md, data-model.md, contracts/

**Tests**: Integration tests are explicitly required by the specification (SC-013-001 through SC-013-016). Unit tests for core logic are included.

**Organization**: Tasks are grouped by user story to enable independent implementation and testing of each story.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies)
- **[Story]**: Which user story this task belongs to (e.g., US1, US2, US3)
- Include exact file paths in descriptions

**Task status markers**: Both `[x]` (lowercase) and `[X]` (uppercase) denote a completed task; case is not significant for parsing. Feature 013 uses `[X]` in this ledger; Feature 001 uses `[x]`. A case-sensitive parser would incorrectly report Feature 013's `[X]` tasks as incomplete — both forms must be treated as equivalent.

## Path Conventions

- **Single project**: `lib/`, `tests/`, `docs/`, `appinfo/` at repository root
- Paths follow the structure defined in plan.md

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Project initialization and basic structure for the ResetSeed module

- [X] T001 Create `lib/Application/ResetSeed/` directory structure per plan.md
- [X] T002 Create `lib/Command/` directory for new commands (already exists)
- [X] T003 Create `docs/operations/` directory for operational guide
- [X] T004 [P] Create `tests/Unit/Application/ResetSeed/` directory structure
- [X] T005 [P] Create `tests/Integration/ResetSeed/` directory structure

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Core infrastructure that MUST be complete before ANY user story can be implemented

**⚠️ CRITICAL**: No user story work can begin until this phase is complete

- [X] T006 Create exception classes in `lib/Application/ResetSeed/Exception/`
  - `EnvironmentGateException.php`
  - `ConcurrencyException.php`
  - `PreflightException.php`
  - `SeedPrerequisiteException.php`
  - `EvidenceCleanupException.php`
- [X] T007 [P] Create `ResetSeedResult.php` DTO in `lib/Application/ResetSeed/`
- [X] T008 Create `EnvironmentGate.php` in `lib/Application/ResetSeed/`
  - Implements debug mode check via `IConfig::getSystemValueBool('debug')`
  - Implements env var check `PETTYCASH_DEV_RESET_ALLOWED=1`
  - Throws `EnvironmentGateException` with actionable messages
  - **Req**: FR-013-007, FR-013-033, FR-013-034, FR-013-035
- [X] T009 Create `SharedAdvisoryLock.php` in `lib/Application/ResetSeed/` — reader-writer flock() design
  - One `flock()` mechanism on a stable lock file `pettycash-reset.lock` in the Nextcloud data directory (`IConfig` `datadirectory`), used identically for mysql/pgsql/sqlite — no backend-specific locking mechanisms
  - Normal mutations acquire shared lock: `flock($fp, LOCK_SH | LOCK_NB)` — concurrent shared holders proceed, normal writes do not block each other (T009/T065)
  - Reset/seed/reset-seed acquire exclusive lock: `flock($fp, LOCK_EX | LOCK_NB)` — fails immediately if any lock is held; blocks normal writes and other reset/seed operations (FR-013-010, SC-013-011)
  - Lock file opened once with `fopen(..., 'c+')`; released via `flock($fp, LOCK_UN)` only — file never unlinked, remains as stable artifact
  - Require actual cross-process verification in the development environment (CLI via `occ`, HTTP via Apache mod_php, background via `cron.php` in `pettycash-lab-nextcloud-1` sharing `pettycash-lab_nc-data` volume)
  - Verify shared local filesystem guarantee before declaring atomic isolation (not NFS without `flock()`, not separate containers without shared volume)
  - Acquire after `EnvironmentGate`, before preflight; held for entire command duration including transaction commit and filesystem writes
  - Released in single `finally` block; nested service calls do not release prematurely (A2-1)
  - Crash-safe: OS releases flock on process exit/crash (including SIGKILL) — no stale state, no stale DB row, no manual stale-lock clearing (A2-1, A2-2)
  - Production unchanged: `EnvironmentGate` (debug + `PETTYCASH_DEV_RESET_ALLOWED=1`) checked before any lock acquisition; production refuses at gate and never touches lock (FR-013-033 to FR-013-035)
  - **Req**: FR-013-010, SC-013-011, PC-01, A2-1, A2-2
- [X] T010 Reconcile obsolete database-lock exclusions in `OperationalInventory.php` (`lib/Application/ResetSeed/`)
  - Retain corrected deletion order (PC-02): evidence_links → evidence → workflow_decisions → transaction_revisions → transactions → sheets → account_movements → transaction_audit → command_results → configuration_audit
  - Retain: `pettycash_workflow_decisions` deleted BEFORE `pettycash_transaction_revisions` (depends on revision_id)
  - Retain `getCountQueries()` for dry-run reporting
  - Retain exclusion of protected tables (currencies, cost_centers, expense_types, role_assignments, accounts)
  - Remove obsolete `command_id != '__reset_seed_lock__'` predicate from `pettycash_command_results` cleanup (no DB lock row with flock design — T009)
  - Preserve `operation IS NULL` legacy rows and unclassified command results unless explicitly classified as operational (do not over-delete)
  - `operation` column confirmed to exist (added by migration Version010500 — T055)
  - Broader command-result discriminators: transaction.create, evidence_link_create, transaction.update, transaction.delete, sheet.delete, sheet.submit, resubmit_correction, evidence.deactivate, evidence_link_deactivate, account.charge, review.decision.*
  - Configuration audit: deletes entity_type='account' only for event_type IN ('ACCOUNT_FUNDED', 'ACCOUNT_CHARGED') (A5-6, T056); preserves AccountCreated/Deactivated/Reactivated and all other reference-data events
  - **Req**: FR-013-002, FR-013-004, FR-013-006, PC-02, A6-1, A6-2
- [X] T011 [P] Create `FinancialZeroState.php` in `lib/Application/ResetSeed/`
  - Direct UPDATE `pettycash_accounts SET balance_minor=0, lock_version=lock_version+1, updated_at=NOW(), updated_by='system:reset'` WHERE `balance_minor != 0` (PC-05)
  - DELETE all `pettycash_account_movements` rows
  - Post-reset verification: all balances=0, movements=0
  - Dry-run uses `countNonZeroBalances()` (accounts with balance_minor != 0) — NOT `countAll()` which includes zero-balance accounts (A5-1)
  - **Req**: FR-013-011, FR-013-012, SC-013-012, OD-03, PC-05, A5-1
- [X] T012 [P] Create `PurchaserResolver.php` in `lib/Application/ResetSeed/`
  - Resolves eligible purchasers: PETTYCASH_PURCHASER role + active IRR account + authorized cost center (PC-04)
  - Uses `RoleAssignmentRepository::findAllByRole()` filtered by active/validity
  - Uses `AccountRepository::findActiveByUserAndCurrency()` for IRR account
  - Uses `CostCenterRepository::findAllActiveOn()` for authorized cost centers
  - Deterministic sort by UID ASC
  - **Req**: FR-013-020, FR-013-023, PC-04
- [X] T013 [P] Create `DeterministicSeeder.php` in `lib/Application/ResetSeed/`
  - Fixed descriptions array, amounts (100000 + index*1000), Jalali dates via `morilog/jalali` (PC-06)
  - Cost center selection from purchaser's authorized cost centers (PC-04)
  - Expense type selection from first 2 active types
  - **Req**: FR-013-016, FR-013-021, FR-013-022, PC-04, PC-06
- [X] T014 [P] Create `SeedOrchestrator.php` in `lib/Application/ResetSeed/`
  - Preflight empty check (FR-013-024)
  - Session switching per purchaser via `IUserSession`/`IUserManager` (like DevSeedSheetsCommand)
  - Reuses `SheetService::createSheet()` and `TransactionService::createTransaction()` (FR-013-025)
  - Creates exactly 20 sheets × 5 transactions = 100 total, all IRR, all DRAFT
  - **Req**: FR-013-013 to FR-013-019, FR-013-024, FR-013-025, OD-04
- [X] T015 Create `ResetSeedService.php` + `ResetSeedServiceInterface.php` in `lib/Application/ResetSeed/`
  - Orchestrates: EnvironmentGate → SharedAdvisoryLock → Preflight → OperationalInventory → EvidenceCleanupManager → FinancialZeroState → SeedOrchestrator
  - Implements `executeReset()`, `executeSeed()`, `executeResetSeed()`
  - Acquire exclusive lock once after `EnvironmentGate`; hold for entire command duration including reset, seed, transaction commits, and filesystem operations; release in single `finally` block
  - `executeResetSeed` acquires exclusive lock once across reset+seed phases; internal seed call reuses already-held exclusive ownership (no re-acquisition, no deadlock)
  - Quarantine flag `pettycash.reset.in_progress` set via `IConfig` before destructive operations (observability only — T054); cleared in `finally` block
  - Handles dry-run, confirmation, failure reporting, lock release in finally
  - **Req**: FR-013-001, FR-013-013, FR-013-028, FR-013-031
- [X] T016 Create `DatabaseAdapter.php` in `lib/Infrastructure/Persistence/ResetSeed/`
  - Raw DELETE/UPDATE for audit/command tables without repositories
  - Chunked DELETE for large IN lists (MySQL/MariaDB ~1000 limit)
  - **Req**: FR-013-002, FR-013-004, PC-02

- [X] T054 Create `QuarantineManager.php` in `lib/Application/ResetSeed/`
  - Demoted to observability-only: `pettycash.reset.in_progress` flag via `IConfig` is set before destructive operations and cleared in `finally` block for visibility, NOT used for atomic isolation
  - `isQuarantined()`: read-only observability check; does not block or permit mutations
  - `authorizeInternal(true)`: permits the reset/seed command's own internal seed path to use application write services while the same command holds the shared lock; external callers always blocked
  - Stale flag detection: flag older than threshold with no active lock holder may be cleared for observability hygiene; elapsed time alone does NOT permit removal while an operation is active (A8-1)
  - NOT checked by normal write paths — atomic isolation is enforced solely by shared advisory lock participation (T009, T061, T065)
  - **Req**: A2-3, A3-1, A8-1, FR-013-010

- [X] T055 Verify `pettycash_command_results.operation` column existence in actual schema
  - Inspected migration chain: Version010200 (base table, no `operation` column) + Version010500 (adds `operation`, `target_public_id`, `actor_uid`, `result_json`, `result_status`)
  - **CONFIRMED**: `operation` column EXISTS (STRING(100), nullable), added by Version010500Date20261010000000
  - **CONFIRMED**: `target_public_id` column EXISTS (STRING(36), nullable)
  - `operation` is nullable — legacy rows may have NULL (pre-T251)
  - DbCommandResultRepository writes `operation` via IdempotencyService (`transaction.create`, `evidence_link_create`)
  - Operational cleanup predicate uses `operation IN ('transaction.create', 'evidence_link_create') AND command_id != '__reset_seed_lock__'`
  - **Req**: A6-1, FR-013-004

- [X] T056 Verify `pettycash_configuration_audit.entity_type` values match operational filter
  - Column EXISTS (STRING(64), from Version010200)
  - Verified actual `entity_type` values used by existing writers: 'sheet', 'transaction', 'evidence', 'account', 'audit_retention_policy'
  - Operational (to delete): 'sheet', 'transaction', 'evidence'
  - Financial operational events within account entity_type: 'ACCOUNT_FUNDED', 'ACCOUNT_CHARGED' (deleted)
  - Preserved (account configuration): 'ACCOUNT_CREATED', 'ACCOUNT_DEACTIVATED', 'ACCOUNT_REACTIVATED', and all other reference-data events
  - 'workflow_decision', 'account_movement', 'command_result' not used as entity_type values by any writer (harmless in filter)
  - **Req**: A6-2, FR-013-004

- [X] T057 Verify `updated_by = 'system:reset'` audit actor validity (A5-2)
  - `pettycash_accounts.updated_by` is STRING(64), NO foreign-key constraint (Version010000, auditColumns())
  - Synthetic identifier `'system:reset'` is acceptable — no FK rejection possible
  - Not a real Nextcloud user UID; documented as synthetic audit marker
  - **Req**: PC-05, A5-2, FR-013-011

- [X] T058 Verify `PrivateFileStore` method signatures (A6-3)
  - Interface at `lib/Application/Port/PrivateFileStore.php` confirmed
  - Methods: `put(string $key, string $content): void`, `read(string $key): string`, `deleteDraft(string $key): void`, `exists(string $key): bool`
  - Evidence-specific: `putEvidence()`, `readEvidence()`, `deleteDraftEvidence(string $key): void`, `getFileSize(string $key): int`, `checksumOfContent(string $content): string`
  - Exception types: `OCP\Files\NotFoundException`, `OCP\Files\NotPermittedException`, `RuntimeException`
  - **Req**: A1-1, A1-3, FR-013-003
- [X] T059 Verify retry-manifest storage outside evidence subtree uses supported public AppData interfaces (A1-2)
  - Manifest write/read/delete via `IAppData` file operations (`newFile`/`getFile`/`delete`) at AppData root — filesystem, not database
  - Do not assume direct root-level file operations are supported; verify through supported public interfaces only
  - Manifest key `pettycash-evidence-cleanup-manifest.json` stored OUTSIDE the `evidence/` subtree — survives `evidence/` folder deletion
  - Manifest survives database row deletion; persists for retry after interrupted cleanup
  - EvidenceCleanupManager authorized in ResetSeedService dependencies (T046/T047 implemented)
  - Runtime evidence-cleanup acceptance verified via T046/T047
  - **Req**: PC-03, A1-2, FR-013-003
- [X] T060 Replace backend-specific locking verification with reader-writer flock() design verification (A6-4)
  - Verify one `flock()` mechanism on stable lock file `pettycash-reset.lock` in Nextcloud data directory, used identically for mysql/pgsql/sqlite
  - Verify shared (LOCK_SH | LOCK_NB) for normal mutations: concurrent shared holders proceed, normal writes do not block each other
  - Verify exclusive (LOCK_EX | LOCK_NB) for reset/seed/reset-seed: fails immediately if any lock held
  - Require actual cross-process verification in development environment (CLI `occ`, HTTP Apache mod_php, background `cron.php` in `pettycash-lab-nextcloud-1` sharing `pettycash-lab_nc-data` volume)
  - Verify OS releases flock on process exit/crash (including SIGKILL) — no stale state, no stale DB row (A2-1, A2-2)
  - Verify production unchanged: `EnvironmentGate` before any lock acquisition; production refuses at gate (FR-013-033 to FR-013-035)
  - **Req**: A2-2, PC-01, FR-013-010

**Checkpoint**: Foundation ready — user story implementation can now begin

---

## Phase 3: User Story 1 — Reset All Operational Data (Priority: P1) 🎯 MVP

**Goal**: Implement `occ pettycash:reset` command that removes all PettyCash operational data across all users and workflow states, zeros financial balances, preserves reference data, with crash-safe evidence cleanup and operational isolation

**Independent Test**: Populate database with varied operational data across multiple users and workflow states, execute reset with confirmation, verify all operational tables empty, all account balances zero, all account movements deleted, evidence files deleted, quarantine flag set/cleared, while users, roles, cost centers, expense types, currencies, account definitions remain intact

### Tests for User Story 1

> **NOTE: Write these tests FIRST, ensure they FAIL before implementation**

- [X] T017 [P] [US1] Create `EnvironmentGateTest.php` in `tests/Unit/Application/ResetSeed/`
  - Test debug=true + env var=1 → passes
  - Test debug=false → throws EnvironmentGateException
  - Test debug=true + no env var → throws EnvironmentGateException
  - Test error message content
- [X] T018 [P] [US1] Create `SharedAdvisoryLockTest.php` in `tests/Unit/Application/ResetSeed/`
  - Test acquire/release per provider (mock IDBConnection)
  - Test concurrent acquisition returns false
  - Test SQLite uses command_results table
  - Test lock released on exception
  - Test SQLite lock record excluded from cleanup
- [X] T019 [P] [US1] Create `OperationalInventoryTest.php` in `tests/Unit/Application/ResetSeed/`
  - Test deletion order matches corrected dependency graph (PC-02)
  - Test count queries return correct SQL
  - Test protected tables excluded
  - Test lock exclusion predicate excludes `__reset_seed_lock__`
- [X] T020 [P] [US1] Create `FinancialZeroStateTest.php` in `tests/Unit/Application/ResetSeed/`
  - Test balance reset via UPDATE with lock_version increment (PC-05)
  - Test dry-run uses countNonZeroBalances() not countAll() (A5-1)
  - Test movement deletion
  - Test post-reset verification fails if balances remain
- [X] T046 Implement evidence cleanup in `ResetSeedService::executeReset()` via `EvidenceCleanupManager`
  - Delete the entire `evidence/` AppData folder via `ISimpleFolder::delete()` (recursive removal of flat, nested, and orphaned files) BEFORE database rows (A1-1)
  - No DB-key enumeration; do not enumerate `appdata_key` values or use `opendir()` (unsupported)
  - Write retry manifest at AppData root (outside `evidence/` subtree) for any failed deletion (survives DB deletion)
  - Verify folder absence before database cleanup; throw `EvidenceCleanupException` if folder still present — complete cleanup cannot be proven
  - Delete evidence_links, then evidence rows from DB (correct order PC-02) only after folder confirmed gone
  - Clear manifest on success
  - Dry-run: read-only, verify folder existence only; do not represent unknown orphan counts as exact totals (A7)
  - Throw `EvidenceCleanupException` if any failure — command exits FAILURE; manifest persists for retry (A1-2)
  - **Req**: FR-013-003, FR-013-004, PC-03, A1-1, A1-2, A1-3
- [X] T047 Add `EvidenceCleanupManager.php` in `lib/Application/ResetSeed/`
  - Implements crash-safe evidence cleanup via `ISimpleFolder::delete()` on the dedicated `evidence/` AppData folder
  - `cleanup(bool $dryRun)`: dry-run verifies folder existence only (non-mutating); execution deletes folder recursively, verifies folder absence, then deletes DB rows in a transaction
  - `retryFailed(bool $dryRun)`: reads manifest at AppData root (outside deleted subtree), re-deletes folder if still present, verifies absence, idempotent DB deletes, clears manifest
  - DTO `EvidenceCleanupResult`: totalKeys, deletedKeys, orphanedKeys, failedKeys[] — dry-run reports folder existence and visible file count only, does not represent unknown orphan counts as exact totals
  - Manifest key `pettycash-evidence-cleanup-manifest.json` at AppData root, OUTSIDE the `evidence/` subtree — survives folder deletion
  - Production-adapter verification: recursive folder deletion, retry safety, manifest placement outside subtree, unrelated-file preservation, folder absence before database cleanup
  - Preserves unrelated AppData — only `evidence/` folder is deleted
  - Throw `EvidenceCleanupException` if complete cleanup cannot be proven
  - **Req**: PC-03, FR-013-003, A1-1, A1-2, A1-3
- [X] T021 [P] [US1] Create `ResetCommandIntegrationTest.php` in `tests/Integration/ResetSeed/`
  - Test full reset flow with populated database
  - Test dry-run mode reports counts without changes
  - Test missing --confirm prints dry-run and exits FAILURE
  - Test environment gates reject in production/without marker
  - Test shared lock prevents concurrent reset/seed/reset-seed
  - Test quarantine flag set during reset, cleared after (A2-3, A3-1)
  - Test concurrent normal application writes blocked during reset (A7-1)
  - Test evidence deletion failure prevents successful completion (A1-2)
  - Test interrupted execution: partial file deletion leaves manifest for retry (A1-1)
  - Test post-reset verification: operational tables=0, balances=0, movements=0, ref data preserved
  - Test idempotent: second reset on empty DB succeeds with 0 deletions
  - Test evidence ownership: residual files without DB references detected before completion (A9-1)
  - Test operational summary includes table counts, file counts, zero-balance confirmation
  - **Req**: FR-013-001 to FR-013-012, FR-013-003, FR-013-031, PC-01, PC-02, PC-03, PC-05

### Implementation for User Story 1

- [X] T022 [US1] Create `ResetCommand.php` in `lib/Command/`
  - Command name: `pettycash:reset`
  - Options: `--dry-run`, `--confirm`
  - Delegates to `ResetSeedService::executeReset()`
  - Checks quarantine flag before execution
  - Exit codes: 0=SUCCESS, 1=FAILURE
  - **Req**: FR-013-001, FR-013-008, FR-013-009, FR-013-012
- [X] T023 [US1] Register `ResetCommand` in `appinfo/info.xml`
  - Add `<command>OCA\PettyCash\Command\ResetCommand</command>`
  - **Req**: FR-013-001

---

## Phase 4: User Story 2 — Preserve Users, Roles, and Reference Data (Priority: P1)

**Goal**: Ensure reset operation preserves all Nextcloud user accounts, authentication data, role assignments, cost centers, expense types, currencies, financial account definitions while only zeroing balances

**Independent Test**: Create users with various roles, assign to cost centers, configure currencies and expense types, create financial accounts with balances, execute reset, verify every user, role assignment, cost center, expense type, currency, configuration row, and financial account definition (identifier, ownership, currency, assignment) is unchanged, while balances are zero

### Tests for User Story 2

> **NOTE: Write these tests FIRST, ensure they FAIL before implementation**

- [X] T024 [P] [US2] Add preservation assertions to `ResetCommandIntegrationTest.php`
  - Verify `pettycash_currencies` row count unchanged
  - Verify `pettycash_cost_centers` row count unchanged (including active/inactive)
  - Verify `pettycash_expense_types` row count unchanged
  - Verify `pettycash_role_assignments` row count unchanged (including validity)
  - Verify `pettycash_accounts` row count unchanged (definitions preserved)
  - Verify Nextcloud user tables untouched
  - Verify financial account `lock_version` incremented only for rows where balance was reset

### Implementation for User Story 2

- [X] T025 [US2] Verify `OperationalInventory.php` excludes all protected tables from deletion
  - No DELETE queries for currencies, cost_centers, expense_types, role_assignments
  - Account definitions preserved in `FinancialZeroState` (only balance_minor updated)
  - Verified via `OperationalInventoryTest.php` (T019)
  - **Req**: FR-013-006, SC-013-002

---

## Phase 5: User Story 3 — Create Standardized Seed Dataset (Priority: P1)

**Goal**: Implement `occ pettycash:seed` command that creates exactly 20 draft cost sheets with 5 expense transactions each (100 total), all IRR, all unsubmitted drafts, with authorized cost center selection

**Independent Test**: Execute seed command on clean database with prerequisites, query database and API to verify exact counts, currency, states, distribution policy, authorized cost centers, and zero financial account movements/balance changes

### Tests for User Story 3

> **NOTE: Write these tests FIRST, ensure they FAIL before implementation**

- [X] T026 [P] [US3] Create `PurchaserResolverTest.php` in `tests/Unit/Application/ResetSeed/`
  - Test eligibility: PETTYCASH_PURCHASER role + active IRR account + authorized cost center (PC-04)
  - Test filtering: inactive role, expired validity, no IRR account, no authorized cost center
  - Test deterministic sort by UID
  - Test SeedPrerequisiteException when no eligible purchasers
- [X] T027 [P] [US3] Create `DeterministicSeederTest.php` in `tests/Unit/Application/ResetSeed/`
  - Test sheet titles: "Dev Reset Seed · Sheet 1" through "Dev Reset Seed · Sheet 20"
  - Test description cycle: 5 descriptions repeat
  - Test amounts: 100000, 101000, 102000... (base + index*1000)
  - Test Gregorian dates via DateTimeImmutable: 2024-03-01 + offset, converted to string
  - Test cost center from purchaser's authorized cost centers (PC-04)
  - Test expense types: first 2 active by ID
- [X] T028 [P] [US3] Create `SeedOrchestratorTest.php` in `tests/Unit/Application/ResetSeed/`
  - Test round-robin distribution across purchasers
  - Test session switching per purchaser
  - Test SheetService/TransactionService reuse
  - Test preflight empty check rejects nonempty DB
  - Test prerequisite validation fails before writes
  - Note: Depends on OCP\IUserSession and OCP\IUserManager - requires full Nextcloud runtime for execution
- [X] T029 [P] [US3] Create `SeedCommandIntegrationTest.php` in `tests/Integration/ResetSeed/`
  - Test full seed flow with valid prerequisites
  - Test dry-run mode prints creation plan without changes
  - Test environment gates (same as reset)
  - Test shared lock prevents concurrent seed/reset/reset-seed
  - Test prerequisite validation: missing purchasers, IRR, cost centers, expense types
  - Test nonempty dataset rejection (FR-013-024): exits FAILURE, 0 partial writes
  - Test post-seed verification: 20 sheets OPEN, 100 transactions DRAFT, all IRR, 5/sheet, 0 decisions, 0 movements, 0 balances
  - Test authorized cost center used for each transaction (PC-04)
  - Note: Requires full Nextcloud bootstrap for integration test execution

### Implementation for User Story 3

- [X] T030 [US3] Create `SeedCommand.php` in `lib/Command/`
  - Command name: `pettycash:seed`
  - Option: `--dry-run` (no --confirm needed)
  - Delegates to `ResetSeedService::executeSeed()`
  - Exit codes: 0=SUCCESS, 1=FAILURE
  - **Req**: FR-013-013, FR-013-027
- [X] T031 [US3] Register `SeedCommand` in `appinfo/info.xml`
  - Add `<command>OCA\PettyCash\Command\SeedCommand</command>`
  - **Req**: FR-013-013

---

## Phase 6: User Story 4 — Combined Reset-and-Seed Operation (Priority: P1)

**Goal**: Implement `occ pettycash:reset-seed` command that atomically (operationally) performs reset then seed

**Independent Test**: Populate database with arbitrary operational data including nonzero financial balances and movement history, execute combined command, verify final state matches seed specification exactly: 20 sheets, 100 transactions, all draft, all IRR, zero financial movements, zero nonzero balances

### Tests for User Story 4

> **NOTE: Write these tests FIRST, ensure they FAIL before implementation**

- [X] T032 [P] [US4] Create `ResetSeedCommandIntegrationTest.php` in `tests/Integration/ResetSeed/`
  - Test combined flow: reset then seed in single command
  - Test dry-run prints both reset inventory and seed plan
  - Test --confirm required (inherited from reset)
  - Test seed failure after successful reset: reset state retained (empty operational, zero balances), exits FAILURE, no auto-rollback (FR-013-031)
  - Test convergence: 3× reset-seed produces logically identical datasets (SC-013-007)
  - Test shared lock prevents any concurrent combination

### Implementation for User Story 4

- [X] T033 [US4] Create `ResetSeedCommand.php` in `lib/Command/`
  - Command name: `pettycash:reset-seed`
  - Options: `--dry-run`, `--confirm`
  - Delegates to `ResetSeedService::executeResetSeed()`
  - Exit codes: 0=SUCCESS, 1=FAILURE (reset succeeds but seed fails → FAILURE)
  - **Req**: FR-013-028, FR-013-029, FR-013-030, FR-013-031, FR-013-032
- [X] T034 [US4] Register `ResetSeedCommand` in `appinfo/info.xml`
  - Add `<command>OCA\PettyCash\Command\ResetSeedCommand</command>`
  - **Req**: FR-013-028

---

## Phase 7: User Story 5 — Environment Safety and Operational Controls (Priority: P1)

**Goal**: Ensure all three commands enforce fail-closed environment safety, require explicit confirmation for destructive actions, validate preconditions, protect against concurrent execution, enforce operational isolation, provide clear operational summaries

**Independent Test**: Attempt execution in various environment configurations (production, debug without marker, debug with marker, concurrent invocations, concurrent normal writes during reset) and verify correct refusal or execution behavior

### Tests for User Story 5

> **NOTE: Write these tests FIRST, ensure they FAIL before implementation**

- [X] T035 [P] [US5] Add environment rejection tests to integration test classes
  - Test debug=false → all commands exit 1 within 500ms (SC-013-009)
  - Test debug=true + no env marker → all commands exit 1 within 500ms (SC-013-010)
  - Test --confirm alone in production → refused (FR-013-035)
- [X] T036 [P] [US5] Add concurrency tests to integration test classes
  - Test reset + seed concurrent → second exits 1 (SC-013-011)
  - Test reset + reset-seed concurrent → second exits 1
  - Test seed + reset-seed concurrent → second exits 1
  - Test reset-seed + reset-seed concurrent → second exits 1
- [X] T037 [P] [US5] Add dry-run non-mutation test
  - Populate DB → --dry-run → verify DB unchanged (SC-013-015)
- [X] T038 [P] [US5] Add failure reporting tests
  - All failure paths → nonzero exit, clear message, no silent success (SC-013-011)
- [X] T039 [P] [US5] Add no-backup/schema-change verification
  - Verify no backup files created (OD-01)
  - Verify no ALTER TABLE executed (OD-02)
- [X] T061 [P] [US5] Add concurrent normal application writes during reset test — follows T065 implementation
  - Start reset/seed/reset-seed operation holding the shared flock (exclusive)
  - Attempt concurrent normal application write (sheet creation, transaction creation, evidence upload, and other mutation paths) during reset
  - Verify write path attempts non-blocking acquisition of the same shared flock (LOCK_SH | LOCK_NB); acquisition fails because exclusive lock held → write refused immediately with ConcurrencyException
  - Verify no TOCTOU window: lock acquisition and write are in the same critical section
  - Verify consistent activation across CLI (`occ`), HTTP (Apache mod_php), and background (`cron.php`) processes — a CLI-only environment variable must not allow HTTP writes to bypass synchronization
  - Verify no unintended production write rejection outside reset: normal writes proceed when no reset holds the lock
  - Verify quarantine flag is observability-only and does not enforce write blocking (T054)
  - **Req**: A2-3, A3-1, A7-1, FR-013-010
- [X] T062 [P] [US5] Add crash recovery and production behavior preservation test
  - Verify flock stale-lock recovery: OS releases lock automatically on process exit/crash (including SIGKILL) — no stale lock row, no circular dependency, no manual stale-lock clearing needed
  - Verify lock ownership validated during release (same file descriptor that acquired must release)
  - Verify unexpected process termination releases protection safely — no stale state survives
  - Verify production behavior unchanged: `EnvironmentGate` (debug + env marker) checked before any lock acquisition; production refuses at gate and never touches lock (FR-013-033 to FR-013-035)
  - Verify quarantine flag stale detection: flag older than threshold with no active lock holder may be cleared for observability; elapsed time alone does NOT permit removal while an operation is active (A8-1)
  - Verify quarantine flag is observability-only — does not block or permit mutations (T054)
  - **Req**: A8-1, PC-01

### Implementation for User Story 5

- [X] T040 [US5] Verify `EnvironmentGate` checked FIRST in all commands (before option parsing)
  - **Req**: FR-013-033, FR-013-034, FR-013-035
- [X] T041 [US5] Verify `SharedAdvisoryLock` acquired after environment gate, before preflight
  - Single lock for all commands (PC-01)
  - Released in finally block
  - **Req**: FR-013-010, PC-01
- [X] T042 [US5] Verify operational summary output includes: tables affected, rows deleted/created per table, financial zero-state confirmation (balances=0, movements=0), evidence cleanup result (deleted, orphaned, failed), quarantine flag status, duration, exit code
  - Tables affected, rows deleted/created per table
  - Files deleted
  - Financial zero-state confirmation (balances=0, movements=0)
  - Evidence cleanup result (deleted, orphaned, failed)
  - Quarantine flag status
  - Duration
  - Exit code
  - **Req**: FR-013-012, FR-013-036, FR-013-037

---

## Phase 8: User Story 6 — Operational Documentation (Priority: P2)

**Goal**: Create permanent operational guide at `docs/operations/reset-and-seed.md` discoverable from repository documentation entry point

**Independent Test**: Read the guide and confirm every required section is present and accurate against the implemented commands; verify link from `docs/operations.md`

### Tests for User Story 6

> **NOTE: Write these tests FIRST, ensure they FAIL before implementation**

- [X] T043 [P] [US6] Create documentation verification test (manual checklist)
  - Verify all sections present per US6 acceptance criteria
  - Verify command syntax matches implementation
  - Verify no-backup policy stated (OD-01)
  - Verify existing-database-only policy stated (OD-02)
  - Verify financial zero-state mechanism documented
  - Verify failure handling and retry procedure documented
  - Verify evidence cleanup retry procedure documented
  - Verify operational isolation / quarantine procedure documented
  - Verify link from `docs/operations.md`

### Implementation for User Story 6

- [X] T044 [US6] Create `docs/operations/reset-and-seed.md`
  - Sections per plan.md: Supported Environments, Prerequisites, Exact Command Syntax, Destructive Warnings, Existing-DB-Only Policy, No-Backup Policy, Complete Reset Inventory, Complete Preservation Inventory, Zero-Balance Financial Baseline, Expected Seeded Record Counts, Verification Commands, Failure Handling, Safe Repeated Usage, Evidence Cleanup Retry Procedure, Operational Isolation / Quarantine
  - **Req**: FR-013-038
- [X] T045 [US6] Add link to `docs/operations/reset-and-seed.md` in `docs/operations.md`
  - **Req**: FR-013-039

---

## Phase 9: Polish & Cross-Cutting Concerns

**Purpose**: Improvements that affect multiple user stories, final validation

- [X] T048 [P] Run quickstart.md validation scenarios manually
  - Test all three commands with --dry-run
  - Test reset with --confirm
  - Test seed on clean DB
  - Test reset-seed with --confirm
  - Test environment rejection
  - Test concurrent execution rejection
- [X] T049 [P] Run PHPUnit test suite for ResetSeed module
  - `scripts/dev/phpunit tests/Unit/Application/ResetSeed/`
  - `scripts/dev/phpunit tests/Integration/ResetSeed/`
- [X] T050 [P] Run static analysis
  - `npm run typecheck` (if PHP files affected)
  - `npm run lint`
  - `scripts/dev/phpunit --filter ResetSeed`
- [X] T051 Verify requirements traceability: all 39 FRs covered by tasks
- [X] T052 Verify success criteria coverage: all 16 SCs have verification tasks
- [X] T053 Verify owner decisions unchanged: OD-01 through OD-04

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: No dependencies - can start immediately
- **Foundational (Phase 2)**: Depends on Setup completion - **BLOCKS all user stories**
  - All T006-T016, T054-T060 must complete before any user story
- **User Stories (Phases 3-8)**: All depend on Foundational phase completion
  - US1 (Reset) and US2 (Preserve) can be implemented together (same reset flow)
  - US3 (Seed) depends on US1/US2 (needs clean DB from reset)
  - US4 (Combined) depends on US1+US3
  - US5 (Safety) is cross-cutting, verified across all commands
  - US6 (Documentation) depends on all commands implemented
- **Polish (Phase 9)**: Depends on all user stories complete

### User Story Dependencies

- **US1 (Reset) + US2 (Preserve)**: Can start after Foundational - Core reset functionality including evidence cleanup (T046, T047 integrated into core flow)
- **US3 (Seed)**: Can start after Foundational - Needs US1 for clean DB verification but can be developed in parallel
- **US4 (Combined)**: Depends on US1 + US3 - Orchestrates both
- **US5 (Safety)**: Cross-cutting - Verified across all command implementations; includes concurrent write tests (T055, T056)
- **US6 (Documentation)**: Depends on all commands implemented

### Within Each User Story

- Tests (if included) MUST be written and FAIL before implementation
- Core service classes before commands
- Commands before integration tests
- Story complete before moving to next priority

### Parallel Opportunities

- All Setup tasks (T001-T005) marked [P] can run in parallel
- All Foundational implementation tasks (T006-T016, T054-T060) can run in parallel after T006 (exceptions)
- All Foundational unit test tasks (T017-T021, T026-T029) marked [P] can run in parallel
- T022 (ResetCommand) and T030 (SeedCommand) can run in parallel after Foundational
- T035-T039, T055, T056 [P] can run in parallel (US5 tests)
- T044 (Documentation) can start after command interfaces stable

---

## Implementation Strategy

### MVP First (User Story 1 + 2 Only)

1. Complete Phase 1: Setup
2. Complete Phase 2: Foundational (CRITICAL - blocks all stories, includes quarantine + uncertainty verification)
3. Complete Phase 3: US1 Reset + US2 Preserve
4. **STOP and VALIDATE**: Test reset independently with populated DB
5. Deploy/demo if ready

### Incremental Delivery

1. Complete Setup + Foundational → Foundation ready
2. Add US1+US2 (Reset) → Test independently → Deploy/Demo (MVP!)
3. Add US3 (Seed) → Test independently → Deploy/Demo
4. Add US4 (Combined) → Test independently → Deploy/Demo
5. Add US5 (Safety verification) → Cross-cutting
6. Add US6 (Documentation) → Final deliverable

### Parallel Team Strategy

With multiple developers:

1. Team completes Setup + Foundational together
2. Once Foundational is done:
   - Developer A: US1+US2 (Reset commands + integration tests)
   - Developer B: US3 (Seed command + integration tests)
   - Developer C: US4 (Combined command) + US5 (Safety tests) + US6 (Documentation)
3. Stories complete and integrate independently

---

## Notes

- [P] tasks = different files, no dependencies
- [Story] label maps task to specific user story for traceability
- Each user story should be independently completable and testable
- Verify tests fail before implementing
- Commit after each task or logical group
- Stop at any checkpoint to validate story independently
- Avoid: vague tasks, same file conflicts, cross-story dependencies that break independence
- Evidence cleanup (T046, T047) is part of US1 core reset flow, NOT deferred to polish
- Operational isolation (T054, T055, T056) is part of foundational phase, blocks all destructive operations
- Uncertainty verification (T055-T060) is mandatory prerequisite, not optional polish

---

## Requirements & Success Criteria Coverage Summary

| Requirement | Task Coverage |
|-------------|---------------|
| FR-013-001 to FR-013-012 (Reset) | T008-T011, T015, T022-T023, T017-T021, T046-T047 |
| FR-013-013 to FR-013-027 (Seed) | T012-T014, T015, T030-T031, T026-T029 |
| FR-013-028 to FR-013-032 (Combined) | T015, T033-T034, T032 |
| FR-013-033 to FR-013-037 (Safety) | T008, T009, T015, T035-T042, T061-T062 |
| FR-013-038 to FR-013-039 (Documentation) | T044-T045, T043 |
| OD-01 (No backup) | T011, T046, T039, T044 |
| OD-02 (Existing DB only) | T009, T010, T011, T016 |
| OD-03 (Zero balances) | T011, T020, T015 |
| OD-04 (Seed invariants) | T013, T014, T027, T029 |
| PC-01 (Shared lock) | T009, T036 |
| PC-02 (Deletion order) | T010, T016, T019, T046 |
| PC-03 (Evidence failure) | T006, T046, T047 |
| PC-04 (Authorized cost centers) | T012, T013, T026, T027 |
| PC-05 (Financial zero-state) | T011, T020 |
| PC-06 (Uncertainties resolved) | T009, T013, T016 |
| PC-07 (Proportionate) | T006-T016 (consolidated) |
| A1-1 (Evidence retry) | T046, T047, T021 |
| A1-2 (No partial success) | T046, T021 |
| A1-3 (Orphan vs failed) | T046, T021 |
| A2-1 (Shared lock) | T009, T036, T056 |
| A2-2 (SQLite lock protection) | T009, T010, T060 |
| A2-3/A3-1/A10-1 (Operational isolation) | T015, T054, T061, T021 |
| A4-1 (Evidence not deferred) | T046, T047 in Phase 3 |
| A5-1 (Dry-run accuracy) | T011, T020 |
| A5-2 (updated_by validity) | T057 |
| A6-1 (operation column) | T055 |
| A6-2 (entity_type values) | T056 |
| A8-1 (Stale lock recovery) | T054, T062 |
| A9-1 (Evidence ownership) | T021 |

| Success Criteria | Verification Task |
|------------------|-------------------|
| SC-013-001 (100% operational data deleted) | T021 |
| SC-013-002 (100% reference data preserved) | T024 |
| SC-013-003 (20 sheets, 100 txns) | T029 |
| SC-013-004 (100% IRR) | T029 |
| SC-013-005 (100% OPEN sheets) | T029 |
| SC-013-006 (100% DRAFT txns) | T029 |
| SC-013-007 (3× convergence) | T032 |
| SC-013-008 (nonempty rejection <1s) | T029 |
| SC-013-009 (prod rejection <500ms) | T035 |
| SC-013-010 (no marker rejection <500ms) | T035 |
| SC-013-011 (concurrency rejection <1s) | T036 |
| SC-013-012 (zero balances) | T021 |
| SC-013-013 (seed zero financial) | T029 |
| SC-013-014 (combined zero financial) | T032 |
| SC-013-015 (dry-run <5s) | T021, T029 |
| SC-013-016 (documentation complete) | T043 |

---

**Note on task ID sequencing**: Existing IDs T001-T053 are preserved. New IDs T054-T067 are added for confirmed coverage gaps identified in analysis findings A1-1 through A10-2 (quarantine mechanism, persistence uncertainty verification, concurrent write testing, stale-lock recovery, evidence ownership).

## Phase 10: Convergence

**Purpose**: Remediate gaps identified during final convergence assessment. Mandatory safety requirements (quarantine enforcement, DI wiring) must be resolved before the feature can be classified as converged.

- [X] T063 Implement concrete ConfigReader, ConfigWriter, DatabaseConnection port implementations and register all three in lib/AppInfo/Application.php DI container per plan §3.2 and spec dependencies §226-228 (missing)
- [X] T064 Register ResetSeedService and all ResetSeed dependencies (EnvironmentGate, SharedAdvisoryLock, OperationalInventory, FinancialZeroState, SeedOrchestrator, EvidenceCleanupManager, QuarantineManager, PurchaserResolver, DeterministicSeeder) in lib/AppInfo/Application.php DI container per plan §3.2 and spec dependencies §226-228 (missing)
- [X] T065 Require shared-lock participation by every relevant mutation path — before mutations in SheetService::createSheet, TransactionService::createTransaction, evidence upload, and all operational mutation paths, attempt non-blocking acquisition of the same shared flock (LOCK_SH | LOCK_NB); if acquisition fails because a reset/seed operation holds the exclusive lock, refuse immediately with ConcurrencyException; lock acquisition and write are in the same critical section (no TOCTOU window); applies to every normal mutation path, not only the three creation methods; consistent activation across CLI (`occ`), HTTP (Apache mod_php), and background (`cron.php`) processes — a CLI-only environment variable must not allow HTTP writes to bypass synchronization; QuarantineManager is observability-only and NOT used for write-path enforcement per plan §3 and A2-3/A3-1
- [X] T066 Confirm EvidenceCleanupManager handles orphaned evidence files without AppData enumeration — `ISimpleFolder::delete()` on the dedicated `evidence/` folder removes flat, nested, and previously unknown orphaned files by design; no `opendir()` or DB-key enumeration; manifest outside deleted subtree; unrelated AppData preserved per FR-013-003 and T046/T047
- [X] T067 Review and remove duplicate T022/T023 task entries in tasks.md Phase 3 where both completed [X] and pending [ ] versions exist per data integrity requirement (unrequested)
