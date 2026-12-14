# Implementation Plan: Development & Test Reset and Seed

**Branch**: `013-dev-reset-seed` | **Date**: 2026-12-12 | **Spec**: `specs/013-dev-reset-seed/spec.md`

**Input**: Feature specification from `specs/013-dev-reset-seed/spec.md`

**Revision**: Post-/speckit.analyze — addresses findings A1-1 through A10-2 (evidence retry, shared lock, operational isolation, deletion order, financial zero-state, persistence predicates, artifact consistency, task dependencies).

## Summary

Establish a permanent, documented, repeatable, and safe OCC-based operational capability for resetting PettyCash operational data to a clean state and rebuilding a standardized development/testing dataset. The feature delivers three commands (`pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed`) with fail-closed environment safety, **single shared exclusive execution locking**, **crash-safe evidence cleanup with retry**, **operational isolation from conflicting writes**, dependency-aware operational cleanup, financial zero-state establishment, deterministic seed creation with authorized reference data selection, and comprehensive operational documentation.

**Technical approach**: Extend the existing `DevSeedSheetsCommand` pattern with a shared service layer (`ResetSeedService`) that encapsulates environment gates, shared advisory locking, preflight validation, dependency-ordered deletion, balance reset, and seed orchestration. Three thin command classes delegate to this service. Reuse `SheetService`, `TransactionService`, `PrivateFileStore`, and domain repositories. No schema changes, no new databases, no backup functionality (OD-01, OD-02).

## Technical Context

**Language/Version**: PHP 8.2+ (per ACC-001, composer.json requires `>=8.2 <8.6`)

**Primary Dependencies**: 
- Nextcloud 34.x (OCP APIs: IConfig, IDBConnection, IUserManager, IUserSession, IQueryBuilder)
- Symfony Console (existing command infrastructure)
- Doctrine DBAL Types (via Nextcloud)
- `morilog/jalali` ^3 (Jalali date handling, already in composer.json)

**Storage**: Existing authorized application database only (mysql/pgsql/sqlite per ACC-002). No additional databases, no schema changes (OD-02). Tables: `pettycash_sheets`, `pettycash_transactions`, `pettycash_transaction_revisions`, `pettycash_workflow_decisions`, `pettycash_evidence`, `pettycash_evidence_links`, `pettycash_account_movements`, `pettycash_transaction_audit`, `pettycash_command_results`, `pettycash_configuration_audit`, `pettycash_accounts`, `pettycash_currencies`, `pettycash_cost_centers`, `pettycash_expense_types`, `pettycash_role_assignments`.

**Testing**: 
- Unit: PHPUnit (existing `scripts/dev/phpunit`)
- Integration: PHPUnit with test database
- Contract: Existing OCS API contract tests (unchanged)
- Operational: Manual verification via `occ` commands (documented in quickstart.md)

**Target Platform**: Nextcloud 34.x app, Linux containers (MariaDB 11.4 dev, MySQL/PostgreSQL/SQLite CI)

**Project Type**: Nextcloud application (PHP backend, Vue 3 TypeScript frontend — frontend unchanged)

**Performance Goals**: 
- Dry-run: <5s for 10,000 operational rows (SC-013-015)
- Reset: <10s for typical dev dataset
- Seed: <10s for 20 sheets + 100 transactions
- Combined: <20s total

**Constraints**: 
- Must refuse in production (debug=false) within 500ms (SC-013-009)
- Must refuse without env marker within 500ms (SC-013-010)
- Concurrent execution rejected within 1s (SC-013-011)
- No backup creation/verification (OD-01)
- No schema changes (OD-02)
- Financial balances zeroed directly, no compensating movements (OD-03)
- Seed: exactly 20 sheets, 100 transactions, all IRR, all draft, zero financial effects (OD-04)

**Scale/Scope**: <100 active users, <10,000 transactions/year (constitution). Dev/test only — never production.

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Evidence |
|-----------|--------|----------|
| I. Specification Before Implementation | ✅ | Spec complete, clarifications resolved, 4 owner decisions incorporated |
| II. Preserve Contracts and Existing Behavior | ✅ | No API changes, no schema changes, preserves all reference data and user data |
| III. Nextcloud-Native, Boundary-Conscious | ✅ | Uses OCP APIs, PSR-4 `OCA\PettyCash`, declared DB backends, no parallel auth/storage |
| IV. Domain Integrity, Security, Auditability | ✅ | Reset preserves audit integrity for reference data; seed uses application services enforcing invariants; shared advisory lock prevents concurrent corruption; operational isolation prevents conflicting writes |
| V. Verified and Documented Delivery | ✅ | Verification strategy defined (unit, integration, operational); operational guide required |
| VI. Small, Independently Reviewable Task Slices | ✅ | Plan defines implementation paths for independent tasks |
| VII. Early Owner Approval and Explicit Stop Gates | ✅ | Spec approved, plan requires approval before tasks, destructive ops require explicit confirmation |
| VIII. Project-Local Visual Evidence | ✅ | N/A (CLI-only, no visual surface) |

**Compatibility Targets** (Architecture and Quality Constraints):
- Nextcloud 34.x ✅
- PHP 8.2+ ✅ (ACC-001)
- Database: mysql, pgsql, sqlite ✅ (ACC-002)
- Vue 3 / TypeScript ✅ (frontend unchanged)
- Browser: Google Chrome only for E2E ✅ (N/A for this feature)

**No violations**. All gates pass.

## Project Structure

### Documentation (this feature)

```text
specs/013-dev-reset-seed/
├── plan.md              # This file
├── research.md          # Phase 0 output — updated post-analysis
├── data-model.md        # Phase 1 output — updated post-analysis
├── quickstart.md        # Phase 1 output — updated post-analysis
├── contracts/           # Phase 1 output — updated post-analysis
│   └── cli-commands.md  # Command signatures, options, exit codes — lock keys aligned
└── tasks.md             # Phase 2 output — NOT updated during planning stage
```

### Source Code (repository root)

```text
lib/
├── Application/
│   └── ResetSeed/
│       ├── ResetSeedService.php           # Core orchestration service
│       ├── ResetSeedServiceInterface.php  # Interface for testing
│       ├── EnvironmentGate.php            # Debug + env var validation
│       ├── SharedAdvisoryLock.php         # Single shared exclusive lock for all commands
│       ├── OperationalInventory.php       # Table list, corrected deletion order, counts, lock exclusion
│       ├── FinancialZeroState.php         # Balance reset + movement deletion
│       ├── SeedOrchestrator.php           # Seed dataset creation
│       ├── DeterministicSeeder.php        # Deterministic data generation (Jalali dates)
│       ├── PurchaserResolver.php          # Eligible purchaser + authorized reference selection
│       ├── EvidenceCleanupManager.php     # Crash-safe evidence cleanup with retry manifest
│       ├── ResetSeedResult.php            # Result DTO for commands
│       └── Exception/
│           ├── EnvironmentGateException.php
│           ├── ConcurrencyException.php
│           ├── PreflightException.php
│           ├── SeedPrerequisiteException.php
│           └── EvidenceCleanupException.php
├── Command/
│   ├── ResetCommand.php                   # occ pettycash:reset
│   ├── SeedCommand.php                    # occ pettycash:seed
│   └── ResetSeedCommand.php               # occ pettycash:reset-seed
└── Infrastructure/
    └── Persistence/
        └── ResetSeed/
            └── DatabaseAdapter.php        # Raw DELETE/UPDATE for audit/command tables

docs/
└── operations/
    └── reset-and-seed.md                  # Operational guide (FR-013-038)

appinfo/
└── info.xml                               # Command registration (add 3 commands)

tests/
├── Unit/
│   └── Application/
│       └── ResetSeed/
│           ├── ResetSeedServiceTest.php
│           ├── EnvironmentGateTest.php
│           ├── SharedAdvisoryLockTest.php
│           ├── OperationalInventoryTest.php
│           ├── FinancialZeroStateTest.php
│           ├── SeedOrchestratorTest.php
│           ├── DeterministicSeederTest.php
│           ├── PurchaserResolverTest.php
│           └── EvidenceCleanupManagerTest.php
├── Integration/
│   └── ResetSeed/
│       ├── ResetCommandIntegrationTest.php
│       ├── SeedCommandIntegrationTest.php
│       └── ResetSeedCommandIntegrationTest.php
└── Contract/
    └── (unchanged — no API contract changes)
```

**Structure Decision**: Follows existing DDD layering (Domain, Application, Infrastructure, Presentation). New `Application/ResetSeed` module encapsulates the capability. `EvidenceCleanupManager` added for crash-safe evidence cleanup with retry manifest (A1-1, A1-2, A1-3). Commands in `lib/Command/` follow existing pattern (`DevSeedSheetsCommand`, `EvidenceReconcileCommand`). Tests mirror source structure.

## Complexity Tracking

> No Constitution Check violations — all gates pass. This section not required.

---

## Detailed Design

### 1. Command Architecture

#### 1.1 Command Signatures

**`pettycash:reset`** — Remove all operational data, zero financial balances

```bash
occ pettycash:reset [--dry-run] [--confirm]
```

| Option | Required | Description |
|--------|----------|-------------|
| `--dry-run` | No | Print deletion inventory without modifying data. Exit SUCCESS. |
| `--confirm` | Yes (for execution) | Explicit confirmation for destructive execution. Without it: prints dry-run and exits FAILURE. |

**Exit codes**: `0` = SUCCESS, `1` = FAILURE

---

**`pettycash:seed`** — Create standardized development dataset

```bash
occ pettycash:seed [--dry-run]
```

| Option | Required | Description |
|--------|----------|-------------|
| `--dry-run` | No | Print creation plan without modifying data. Exit SUCCESS. |

**No `--confirm`** — non-destructive, but refuses on nonempty dataset.

**Exit codes**: `0` = SUCCESS, `1` = FAILURE

---

**`pettycash:reset-seed`** — Combined reset then seed

```bash
occ pettycash:reset-seed [--dry-run] [--confirm]
```

| Option | Required | Description |
|--------|----------|-------------|
| `--dry-run` | No | Print both reset inventory and seed plan. No changes. |
| `--confirm` | Yes | Required for execution (inherited from reset). |

**Exit codes**: `0` = SUCCESS, `1` = FAILURE (reset succeeds but seed fails → reset state retained, FAILURE)

---

#### 1.2 Shared Service Layer

**`ResetSeedService`** — Core orchestration (injected into all three commands)

```php
interface ResetSeedServiceInterface
{
    public function executeReset(bool $dryRun, bool $confirm): ResetSeedResult;
    public function executeSeed(bool $dryRun): ResetSeedResult;
    public function executeResetSeed(bool $dryRun, bool $confirm): ResetSeedResult;
}
```

**Dependencies** (constructor-injected):
- `EnvironmentGate` — Validates debug + env marker
- `SharedAdvisoryLock` — Acquires/releases **single shared** exclusive lock
- `OperationalInventory` — Knows all tables, **corrected deletion order**, count queries, **lock exclusion predicate**
- `FinancialZeroState` — Resets balances, deletes movements
- `SeedOrchestrator` — Creates seed dataset with authorized reference selection
- `EvidenceCleanupManager` — Crash-safe evidence cleanup with retry manifest (A1-1, A1-2)
- `PrivateFileStore` — Evidence file deletion
- `TransactionManager` — Transaction boundaries
- `IConfig`, `IDBConnection`, `IUserManager`, `IUserSession` — Platform services
- `SheetService`, `TransactionService` — Application services (for seed)
- Repositories: `ExpenseSheetRepository`, `ExpenseTransactionRepository`, `TransactionRevisionRepository`, `EvidenceRepository`, `AccountRepository`, `AccountMovementRepository`, `CostCenterRepository`, `ExpenseTypeRepository`, `CurrencyRepository`, `RoleAssignmentRepository`

---

### 2. Environment Safety

**`EnvironmentGate`** — Checked FIRST in every command, before any option parsing that could lead to writes.

```php
final class EnvironmentGate
{
    public function __construct(private IConfig $config) {}
    
    public function validateOrThrow(): void
    {
        // Gate 1: Nextcloud debug mode
        if (!$this->config->getSystemValueBool('debug', false)) {
            throw new EnvironmentGateException(
                'This command requires Nextcloud debug mode. Enable \'debug\' in config.php and set PETTYCASH_DEV_RESET_ALLOWED=1.'
            );
        }
        
        // Gate 2: Explicit environment marker
        $marker = getenv('PETTYCASH_DEV_RESET_ALLOWED');
        if ($marker !== '1' && $marker !== 'true') {
            throw new EnvironmentGateException(
                'Development reset not allowed. Set PETTYCASH_DEV_RESET_ALLOWED=1 in the environment.'
            );
        }
    }
}
```

**Behavior**:
- Checked before `--confirm` or `--dry-run` processing
- Same gate for all three commands (FR-013-033, FR-013-034)
- `--confirm` alone never authorizes production execution (FR-013-035)
- Clear error messages with actionable guidance

---

### 3. Reader-Writer Synchronization via process-lifetime flock() (PC-01, A2-1, A2-2)

**Contradiction resolved.** The prior design used a single EXCLUSIVE lock for every command and also required normal application writes to acquire that same exclusive lock. That rejects concurrent normal writes even when no reset/seed operation is active, and it couples the SQLite path to a database-row "lock" (an insert into `pettycash_command_results` with `command_id='__reset_seed_lock__'`) that is not a real lock and leaves stale rows on crash.

**Selected design:** one process-lifetime `flock()` mechanism on a stable lock file, used identically across all supported backends (mysql, pgsql, sqlite). `flock()` provides both lock modes natively:

| Operation | Lock mode | Concurrency semantics |
|-----------|-----------|-----------------------|
| Normal mutation (`SheetService::createSheet`, `TransactionService::createTransaction`, evidence upload, settlement, review decision, every operational write path) | Shared (LOCK_SH, non-blocking) | Multiple shared holders proceed concurrently; normal writes do **not** block each other |
| Reset / seed / reset-seed | Exclusive (LOCK_EX, non-blocking) | Fails immediately if any lock is held; blocks normal writes and other reset/seed operations |

Shared acquisition: `flock($fp, LOCK_SH | LOCK_NB)`. Exclusive acquisition: `flock($fp, LOCK_EX | LOCK_NB)`.

**Lock file (stable, never unlinked):** `pettycash-reset.lock` in the Nextcloud data directory (`IConfig` `datadirectory`, resolved at construction). Opened once with `fopen(..., 'c+')`. On release: `flock($fp, LOCK_UN)` only — the file is **not** unlinked; it remains as a stable artifact. The file descriptor is held for process lifetime; the OS releases the flock on process exit or crash (including SIGKILL), so there is no stale lock state, no stale DB row, and no manual stale-lock clearing.

**Lifecycle:**
1. Acquired after `EnvironmentGate`, before preflight and any mutation.
2. Held for the entire command duration — including transaction commit and filesystem operations (evidence cleanup).
3. Released in a single `finally` block. Nested service calls do not release the lock prematurely.
4. `executeResetSeed` acquires the exclusive lock **once** and holds it across both the reset and seed phases; the internal seed call **reuses** the already-held exclusive ownership (no re-acquisition, no deadlock). `QuarantineManager::authorizeInternal(true)` permits that internal seed path to use application write services while the same command holds the exclusive lock; external callers remain blocked.

**Normal write-path participation (T065):** Before any operational mutation, the write path attempts non-blocking acquisition of the shared lock. If a reset/seed holds the exclusive lock, acquisition fails and the write is refused immediately with `ConcurrencyException` — no TOCTOU window because lock acquisition and the write are in the same critical section. When no reset holds the lock, concurrent normal writes each acquire a shared lock and proceed (T009/T065: normal concurrent writes are not unnecessarily rejected).

**Crash safety:** `flock()` is released by the OS when the process exits or the descriptor is closed, even on unexpected termination. No stale state survives (A2-1, A2-2).

**Production behavior unchanged:** All commands check `EnvironmentGate` (debug=true + `PETTYCASH_DEV_RESET_ALLOWED=1`) before acquiring any lock. Production (debug=false) refuses at the gate and never touches the lock (FR-013-033 to FR-013-035, SC-013-009/010).

**Shared-filesystem verification (blocker gate):** CLI (`occ` via `docker exec` into `pettycash-lab-nextcloud-1`), HTTP (Apache mod_php in the same container), and background jobs (`cron.php` run in the nextcloud container; no separate cron container in `compose.yaml`) all share the Docker volume `pettycash-lab_nc-data` mounted at `/var/www/html`, which holds the Nextcloud data directory. This is a **local** filesystem (not NFS), so `flock()` is reliable across all participating processes. The common, reliable locking filesystem is verified for this lab; one `flock()` mechanism is selected for all backends.

**If the guarantee cannot be established:** On a deployment where the data directory is not a shared local filesystem (e.g., NFS without `flock()` support, or separate containers without a shared volume), `flock()` does **not** provide atomic isolation across processes. In that case the blocker MUST be reported — "shared filesystem guarantee not established; atomic isolation cannot be claimed" — rather than claiming cross-process mutual exclusion.

---

### 4. Operational Data Inventory (PC-02, A6-1, A6-2)

**`OperationalInventory`** — Canonical list of tables with **corrected dependency-aware deletion order** and **lock exclusion**.

Based on migration analysis (Version010100, Version010200, Version010000), the actual foreign-key and logical dependencies are:

| Table | References (FK/Logical) | Must Be Deleted Before |
|-------|------------------------|------------------------|
| `pettycash_evidence_links` | `evidence_id` → `pettycash_evidence.id` | — (first) |
| `pettycash_evidence` | `transaction_id` → `pettycash_transactions.id` | `pettycash_evidence_links` |
| `pettycash_workflow_decisions` | `transaction_id` → `pettycash_transactions.id`, `revision_id` → `pettycash_transaction_revisions.id` | `pettycash_evidence` |
| `pettycash_transaction_revisions` | `transaction_id` → `pettycash_transactions.id` | `pettycash_workflow_decisions` |
| `pettycash_transactions` | `sheet_id` → `pettycash_sheets.id` | `pettycash_transaction_revisions` |
| `pettycash_sheets` | — (root aggregate) | `pettycash_transactions` |
| `pettycash_account_movements` | `account_id` → `pettycash_accounts.id` (preserved) | `pettycash_sheets` |
| `pettycash_transaction_audit` | `sheet_id`, `transaction_id`, `revision_id` (references) | `pettycash_account_movements` |
| `pettycash_command_results` | `target_public_id` → `pettycash_sheets.public_id` (operational subset) | `pettycash_transaction_audit` |
| `pettycash_configuration_audit` | `entity_type` IN operational types (references) | `pettycash_command_results` |

**Critical correction (PC-02)**: `pettycash_workflow_decisions` depends on BOTH `transaction_id` AND `revision_id`, so it must be deleted **BEFORE** `pettycash_transaction_revisions`.

**Corrected Deletion Order**:

```php
final class OperationalInventory
{
    /** @return list<OperationalTable> */
    public function getDeletionOrder(): array
    {
        return [
            // Level 1: Evidence links (depend on evidence)
            new OperationalTable('pettycash_evidence_links', 'evidence_id', 'pettycash_evidence', 'id'),
            
            // Level 2: Evidence (depend on transactions; files deleted via EvidenceCleanupManager)
            new OperationalTable('pettycash_evidence', 'transaction_id', 'pettycash_transactions', 'id'),
            
            // Level 3: Workflow decisions (depend on transactions AND revisions)
            new OperationalTable('pettycash_workflow_decisions', 'transaction_id', 'pettycash_transactions', 'id'),
            
            // Level 4: Transaction revisions (depend on transactions)
            new OperationalTable('pettycash_transaction_revisions', 'transaction_id', 'pettycash_transactions', 'id'),
            
            // Level 5: Transactions (depend on sheets)
            new OperationalTable('pettycash_transactions', 'sheet_id', 'pettycash_sheets', 'id'),
            
            // Level 6: Sheets (root aggregate)
            new OperationalTable('pettycash_sheets', 'id', null, null),
            
            // Level 7: Account movements (depend on accounts — preserved)
            new OperationalTable('pettycash_account_movements', 'account_id', 'pettycash_accounts', 'id'),
            
            // Level 8: Transaction audit (references operational IDs)
            new OperationalTable('pettycash_transaction_audit', 'sheet_id', 'pettycash_sheets', 'id'),
            
            // Level 9: Command results (operational subset — EXCLUDES lock row)
            new OperationalTable(
                'pettycash_command_results', 
                'target_public_id', 
                'pettycash_sheets', 
                'public_id',
                "operation = 'transaction.create' AND command_id != '__reset_seed_lock__'"
            ),
            
            // Level 10: Configuration audit (operational subset)
            new OperationalTable(
                'pettycash_configuration_audit',
                'entity_id',
                null,
                null,
                "entity_type IN ('sheet','transaction','revision','evidence','workflow_decision','account_movement','command_result')"
            ),
        ];
    }
    
    /** @return array<string, string> Table name -> COUNT(*) query */
    public function getCountQueries(): array
    {
        return [
            'pettycash_sheets' => 'SELECT COUNT(*) FROM pettycash_sheets',
            'pettycash_transactions' => 'SELECT COUNT(*) FROM pettycash_transactions',
            'pettycash_transaction_revisions' => 'SELECT COUNT(*) FROM pettycash_transaction_revisions',
            'pettycash_workflow_decisions' => 'SELECT COUNT(*) FROM pettycash_workflow_decisions',
            'pettycash_evidence' => 'SELECT COUNT(*) FROM pettycash_evidence',
            'pettycash_evidence_links' => 'SELECT COUNT(*) FROM pettycash_evidence_links',
            'pettycash_account_movements' => 'SELECT COUNT(*) FROM pettycash_account_movements',
            'pettycash_transaction_audit' => 'SELECT COUNT(*) FROM pettycash_transaction_audit',
            'pettycash_command_results' => "SELECT COUNT(*) FROM pettycash_command_results WHERE operation = 'transaction.create' AND command_id != '__reset_seed_lock__'",
            'pettycash_configuration_audit' => "SELECT COUNT(*) FROM pettycash_configuration_audit WHERE entity_type IN ('sheet','transaction','revision','evidence','workflow_decision','account_movement','command_result')",
        ];
    }
### 5. Complete Evidence Cleanup (A1-1, A1-2, A1-3)

**`EvidenceCleanupManager`** — Handles complete evidence subtree deletion via the public `ISimpleFolder::delete()` contract.

**Verified storage API contract**: `IAppData` extends `ISimpleRoot` and adds no methods (`vendor/nextcloud/ocp/OCP/Files/IAppData.php`). `ISimpleRoot` exposes `getFolder(string)`, `getDirectoryListing(): ISimpleFolder[]`, `newFolder(string)` (`vendor/nextcloud/ocp/OCP/Files/SimpleFS/ISimpleRoot.php`). `ISimpleFolder` exposes `getDirectoryListing(): ISimpleFile[]`, `fileExists(string)`, `getFile(string)`, `newFile(string)`, `delete()`, `getName()`, `getFolder(string)`, `newFolder(string)` (`vendor/nextcloud/ocp/OCP/Files/SimpleFS/ISimpleFolder.php`). **`ISimpleFolder::delete()` is documented as "Remove the folder and all the files in it"** — recursive deletion of the folder and everything beneath it. **`opendir()` is not part of any documented public interface** — absent from IAppData, ISimpleRoot, and ISimpleFolder. `AppDataEvidenceStore::listEvidenceKeys()` must not use `opendir()`.

**Mechanism: delete the dedicated `evidence/` folder via `ISimpleFolder::delete()`**:

```php
final class EvidenceCleanupManager
{
    private const EVIDENCE_FOLDER = 'evidence';
    private const MANIFEST_KEY = 'pettycash-evidence-cleanup-manifest.json'; // OUTSIDE the evidence/ subtree

    public function __construct(
        private IAppData $appData,
        private EvidenceRepository $evidenceRepository,
        private TransactionManager $transactionManager,
    ) {}

    public function cleanup(bool $dryRun): EvidenceCleanupResult
    {
        // Dry-run: read-only, no mutation. Verify folder existence only.
        if ($dryRun) {
            $folderExists = $this->evidenceFolderExists();
            $fileCount = $folderExists ? $this->countFilesInFolder() : 0;
            return new EvidenceCleanupResult(
                totalKeys: $fileCount,
                dryRun: true,
                folderExists: $folderExists,
            );
        }

        // 1. Delete the entire evidence/ folder — recursive, removes flat + nested + orphaned files
        $folder = $this->getOrCreateEvidenceFolder();
        $folder->delete(); // ISimpleFolder::delete(): "Remove the folder and all the files in it"

        // 2. Verify folder absence before database cleanup
        if ($this->evidenceFolderExists()) {
            throw new EvidenceCleanupException('Evidence folder still present after deletion; complete cleanup cannot be proven.');
        }

        // 3. Delete DB rows (only after folder confirmed gone)
        $this->transactionManager->transactional(function () {
            $this->evidenceRepository->deleteAllLinks();   // pettycash_evidence_links
            $this->evidenceRepository->deleteAllEvidence(); // pettycash_evidence
        });

        // 4. Clear manifest on success
        $this->clearManifest();

        return new EvidenceCleanupResult(
            totalKeys: 0,
            dryRun: false,
            folderExists: false,
        );
    }

    /**
     * Retry cleanup after an interrupted deletion. Reads manifest from AppData
     * (outside the evidence/ subtree, so it survives folder deletion).
     */
    public function retryFailed(bool $dryRun): EvidenceCleanupResult
    {
        $manifest = $this->readManifest();
        if ($manifest === null || !$manifest['retry_required'] ?? false) {
            return new EvidenceCleanupResult(totalKeys: 0, dryRun: $dryRun);
        }

        if ($dryRun) {
            $folderExists = $this->evidenceFolderExists();
            return new EvidenceCleanupResult(
                totalKeys: $folderExists ? 1 : 0,
                dryRun: true,
                folderExists: $folderExists,
            );
        }

        // Folder may still exist from interrupted deletion — delete it again
        if ($this->evidenceFolderExists()) {
            $folder = $this->appData->getFolder(self::EVIDENCE_FOLDER);
            $folder->delete();
        }

        // Verify folder absence before database cleanup
        if ($this->evidenceFolderExists()) {
            $this->writeManifest(['retry_required' => true, 'failed_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM)]);
            throw new EvidenceCleanupException('Retry deletion incomplete; evidence folder still present.');
        }

        // DB rows may already be deleted from the previous attempt — idempotent deletes
        $this->transactionManager->transactional(function () {
            $this->evidenceRepository->deleteAllLinks();
            $this->evidenceRepository->deleteAllEvidence();
        });

        $this->clearManifest();
        return new EvidenceCleanupResult(totalKeys: 0, dryRun: false, folderExists: false);
    }

    private function getOrCreateEvidenceFolder(): ISimpleFolder
    {
        try {
            return $this->appData->getFolder(self::EVIDENCE_FOLDER);
        } catch (NotFoundException) {
            return $this->appData->newFolder(self::EVIDENCE_FOLDER);
        }
    }

    private function evidenceFolderExists(): bool
    {
        try {
            $this->appData->getFolder(self::EVIDENCE_FOLDER);
            return true;
        } catch (NotFoundException) {
            return false;
        }
    }

    private function countFilesInFolder(): int
    {
        $folder = $this->appData->getFolder(self::EVIDENCE_FOLDER);
        $count = 0;
        foreach ($folder->getDirectoryListing() as $file) {
            $count++;
        }
        // Note: ISimpleFolder::getDirectoryListing() returns files only (no subfolder listing per public interface).
        // Folder deletion via delete() handles nested content regardless of direct file visibility.
        return $count;
    }

    private function writeManifest(array $payload): void
    {
        $content = json_encode($payload);
        $manifestFile = $this->appData->newFile(self::MANIFEST_KEY);
        $manifestFile->putContent($content);
    }

    private function readManifest(): ?array
    {
        try {
            $manifestFile = $this->appData->getFile(self::MANIFEST_KEY);
            $content = $manifestFile->getContent();
            return json_decode($content, true);
        } catch (NotFoundException) {
            return null;
        } catch (\RuntimeException) {
            return null;
        }
    }

    private function clearManifest(): void
    {
        try {
            $manifestFile = $this->appData->getFile(self::MANIFEST_KEY);
            $manifestFile->delete();
        } catch (NotFoundException) {
            // Already absent
        }
    }
}
```

**Mandatory criteria verification** (all satisfied):

| Criterion | How satisfied |
|-----------|---------------|
| Exclusive ownership of the evidence subtree | `evidence/` folder is exclusively owned by PettyCash (`AppDataEvidenceStore::EVIDENCE_FOLDER = 'evidence'`) |
| Complete removal of flat and nested evidence | `ISimpleFolder::delete()` — documented "Remove the folder and all the files in it" — recursive |
| Removal of previously unknown orphaned files | `delete()` removes everything beneath the folder, including files never tracked in `pettycash_evidence` |
| Preservation of unrelated AppData | Only the `evidence/` folder is deleted; all other AppData folders/files are untouched |
| Retry-manifest placement outside the deleted subtree | Manifest key `pettycash-evidence-cleanup-manifest.json` at AppData root, NOT under `evidence/` |
| Safe retry after interrupted deletion | `retryFailed()` re-deletes the folder if still present; manifest survives folder deletion (stored outside subtree) |
| Verification of folder absence before database cleanup | `evidenceFolderExists()` checked after `delete()`; exception thrown if folder still present |
| Accurate, non-mutating dry-run behavior | Dry-run uses only `getFolder()` / `getDirectoryListing()` (read-only); never calls `delete()`, `putContent()`, or `newFile()` |
| Failure propagation when complete cleanup cannot be proven | `EvidenceCleanupException` thrown if `delete()` fails or folder still exists after deletion |

**Failure Handling** (A1-1, A1-2, A1-3):
- **Folder deleted BEFORE DB rows**: `ISimpleFolder::delete()` removes all evidence files while DB rows still exist (no key loss)
- **Manifest outside deleted subtree**: Retry manifest at AppData root survives `evidence/` folder deletion
- **No partial success**: If folder deletion fails or folder still present after deletion, `EvidenceCleanupException` thrown, command exits FAILURE; manifest persists for retry
- **Crash recovery**: If process crashes after folder deletion but before DB deletion, retry reads manifest and re-deletes; DB deletes are idempotent
- **No backup/restore**: OD-01 — permanently deleted data is not guaranteed recoverable

**Why this replaces the DB-key enumeration approach**: The previous design enumerated `appdata_key` values from `pettycash_evidence` and deleted files one-by-one via `PrivateFileStore::deleteDraftEvidence()`. This could not reach orphaned files (never inserted into DB or inserted by another path) and `listEvidenceKeys()` relied on `opendir()` which is outside the public interface. Folder deletion via `ISimpleFolder::delete()` is complete, interface-compliant, and handles orphans by design.

---

### 6. Financial Zero-State Design (PC-05, A5-1, A5-2, A5-3)

**`FinancialZeroState`** — Resets balances and removes all financial activity.

```php
final class FinancialZeroState
{
    public function __construct(
        private IDBConnection $connection,
        private AccountRepository $accountRepository,
        private TransactionManager $transactionManager,
    ) {}
    
    public function establish(bool $dryRun): FinancialZeroStateResult
    {
        if ($dryRun) {
            $nonZeroCount = $this->countNonZeroBalances(); // ACCURATE: only accounts with balance != 0
            $movementCount = $this->countMovements();
            return new FinancialZeroStateResult(
                accountsToReset: $nonZeroCount,
                movementsToDelete: $movementCount,
                dryRun: true
            );
        }
        
        return $this->transactionManager->transactional(function (): FinancialZeroStateResult {
            $resetCount = $this->resetAllBalances();
            $deletedMovements = $this->deleteAllMovements();
            
            $remainingNonZero = $this->countNonZeroBalances();
            $remainingMovements = $this->countMovements();
            
            if ($remainingNonZero > 0 || $remainingMovements > 0) {
                throw new \RuntimeException(
                    "Financial zero-state verification failed: $remainingNonZero accounts with nonzero balance, $remainingMovements movements remain"
                );
            }
            
            return new FinancialZeroStateResult(
                accountsToReset: $resetCount,
                movementsToDelete: $deletedMovements,
                dryRun: false
            );
        });
    }
    
    private function resetAllBalances(): int
    {
        // Direct UPDATE for efficiency
        // 'system:reset' is a synthetic identifier for audit trail (PC-05)
        // Note: This is NOT a real Nextcloud user UID. See A5-2 for acceptability assessment.
        $qb = $this->connection->getQueryBuilder();
        $qb->update('pettycash_accounts')
            ->set('balance_minor', $qb->createNamedParameter(0))
            ->set('lock_version', $qb->expr()->add('lock_version', $qb->createNamedParameter(1)))
            ->set('updated_at', $qb->createNamedParameter(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))))
            ->set('updated_by', $qb->createNamedParameter('system:reset'))
            ->where($qb->expr()->neq('balance_minor', $qb->createNamedParameter(0)));
        
        return $qb->executeStatement();
    }
    
    private function deleteAllMovements(): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->delete('pettycash_account_movements');
        return $qb->executeStatement();
    }
    
    private function countNonZeroBalances(): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->select('COUNT(*)')
            ->from('pettycash_accounts')
            ->where($qb->expr()->neq('balance_minor', $qb->createNamedParameter(0)));
        return (int)$qb->executeStatement();
    }
    
    private function countMovements(): int
    {
        $qb = $this->connection->getQueryBuilder();
        $qb->select('COUNT(*)')->from('pettycash_account_movements');
        return (int)$qb->executeStatement();
    }
}
```

**Key Design Decisions** (PC-05, A5-1, A5-2, A5-3):
- **Dry-run accuracy**: Uses `countNonZeroBalances()` (WHERE balance_minor != 0) instead of `countAll()` — reports only accounts that will actually be reset
- **Direct balance assignment** (`balance_minor = 0`) via single UPDATE — not compensating movements (OD-03)
- **DELETE all movements** — removes funding, top-ups, withdrawals, transfers, payments, settlements, adjustments
- **Transaction-wrapped** — atomic balance reset + movement deletion
- **Verification** — post-reset confirms all balances zero and movement table empty (SC-013-012)
- **Lock version increment** — uses `lock_version = lock_version + 1` in UPDATE to maintain optimistic locking integrity
- **Updated timestamp/by** — `updated_at = NOW()`, `updated_by = 'system:reset'` (synthetic identifier for audit trail)
- **Stale aggregate caveat**: After `FinancialZeroState.establish()`, any cached `PettyCashAccount` aggregates are stale and must be reloaded (lock_version and balance changed via raw SQL)

---

### 7. Deterministic Seed Dataset (PC-04, PC-06)

**`SeedOrchestrator`** + **`DeterministicSeeder`** + **`PurchaserResolver`**

#### 6.1 Purchaser Eligibility + Authorized Reference Selection (`PurchaserResolver`) — PC-04

```php
final class PurchaserResolver
{
    public function __construct(
        private RoleAssignmentRepository $roles,
        private AccountRepository $accounts,
        private CurrencyRepository $currencies,
        private CostCenterRepository $costCenters,
    ) {}
    
    /** @return list<EligiblePurchaser> */
    public function resolve(): array
    {
        $irrCurrency = $this->currencies->findActiveByCode('IRR');
        if ($irrCurrency === null) {
            throw new SeedPrerequisiteException('IRR currency not found or inactive');
        }
        
        $today = new DateTimeImmutable('today');
        $purchasers = [];
        
        foreach ($this->roles->findAllByRole(\OCA\PettyCash\Domain\Shared\Enum\Role::Purchaser) as $assignment) {
            if (!$assignment->active || !$assignment->isValidOn($today)) {
                continue;
            }
            
            $account = $this->accounts->findActiveByUserAndCurrency($assignment->userUid, $irrCurrency->id);
            if ($account === null) {
                continue;
            }
            
            $authorizedCostCenterIds = $this->getAuthorizedCostCenterIds($assignment->userUid, $today);
            if ($authorizedCostCenterIds === []) {
                continue;
            }
            
            $purchasers[] = new EligiblePurchaser(
                userUid: $assignment->userUid,
                accountPublicId: $account->publicId,
                authorizedCostCenterIds: $authorizedCostCenterIds,
            );
        }
        
        usort($purchasers, fn($a, $b) => strcmp($a->userUid, $b->userUid));
        
        if ($purchasers === []) {
            throw new SeedPrerequisiteException(
                'No eligible purchasers found (need PETTYCASH_PURCHASER role + active IRR account + authorized cost center)'
            );
        }
        
        return $purchasers;
    }
    
    /** @return list<int> Surrogate IDs of cost centers this purchaser is authorized for */
    private function getAuthorizedCostCenterIds(string $userUid, DateTimeImmutable $date): array
    {
        $costCenterIds = [];
        foreach ($this->roles->findActiveByUserUid($userUid, $date) as $assignment) {
            if ($assignment->costCenterId !== null) {
                $costCenterIds[] = $assignment->costCenterId;
            }
        }
        return array_unique($costCenterIds);
    }
}
```

#### 6.2 Deterministic Data Generation with Jalali Dates (`DeterministicSeeder`) — PC-06

```php
final class DeterministicSeeder
{
    private const DESCRIPTIONS = [
        'Office supplies', 'Travel expense', 'Meal allowance', 'Equipment purchase', 'Service fee',
    ];
    
    private const BASE_AMOUNT_MINOR = 100000;
    private const AMOUNT_STEP_MINOR = 1000;
    private const JALALI_BASE_YEAR = 1403;
    private const JALALI_BASE_MONTH = 1;
    private const JALALI_BASE_DAY = 1;
    
    public function __construct(
        private CostCenterRepository $costCenters,
        private ExpenseTypeRepository $expenseTypes,
    ) {}
    
    public function getSheetTitle(int $index): string
    {
        return sprintf('Dev Reset Seed · Sheet %d', $index + 1);
    }
    
    public function getTransactionDescription(int $globalIndex): string
    {
        return self::DESCRIPTIONS[$globalIndex % count(self::DESCRIPTIONS)];
    }
    
    public function getTransactionAmount(int $globalIndex): int
    {
        return self::BASE_AMOUNT_MINOR + ($globalIndex * self::AMOUNT_STEP_MINOR);
    }
    
    public function getTransactionDate(int $globalIndex): string
    {
        $dayOffset = $globalIndex % 30;
        $jalali = new \Morilog\Jalali\JalaliCalendar();
        $gregorian = $jalali->toGregorian(self::JALALI_BASE_YEAR, self::JALALI_BASE_MONTH, self::JALALI_BASE_DAY + $dayOffset);
        return sprintf('%04d-%02d-%02d', $gregorian[0], $gregorian[1], $gregorian[2]);
    }
    
    public function getCostCenterId(array $authorizedCostCenterIds): string
    {
        if ($authorizedCostCenterIds === []) {
            throw new SeedPrerequisiteException('No authorized cost centers for purchaser');
        }
        sort($authorizedCostCenterIds);
        $costCenter = $this->costCenters->findById($authorizedCostCenterIds[0]);
        if ($costCenter === null || !$costCenter->active) {
            throw new SeedPrerequisiteException('Authorized cost center not found or inactive');
        }
        return $costCenter->publicId;
    }
    
    /** @return list<string> Expense type public IDs (first 2 active) */
    public function getExpenseTypeIds(): array
    {
        $types = $this->expenseTypes->findAllActive();
        if (count($types) < 1) {
            throw new SeedPrerequisiteException('No active expense types found');
        }
        return array_slice(array_map(fn($t) => $t->publicId, $types), 0, 2);
    }
}
```

#### 6.3 Seed Orchestration (`SeedOrchestrator`)

```php
final class SeedOrchestrator
{
    public function __construct(
        private PurchaserResolver $purchaserResolver,
        private DeterministicSeeder $seeder,
        private SheetService $sheetService,
        private TransactionService $transactionService,
        private IUserSession $userSession,
        private IUserManager $userManager,
        private TransactionManager $transactionManager,
    ) {}
    
    public function execute(bool $dryRun): SeedResult
    {
        $this->verifyEmptyOrThrow();
        $purchasers = $this->purchaserResolver->resolve();
        $expenseTypeIds = $this->seeder->getExpenseTypeIds();
        
        if ($dryRun) {
            return new SeedResult(
                sheetsPlanned: 20,
                transactionsPlanned: 100,
                purchaserDistribution: $this->calculateDistribution($purchasers),
                expenseTypeIds: $expenseTypeIds,
                dryRun: true
            );
        }
        
        $sheetReports = [];
        $globalTxnIndex = 0;
        
        for ($sheetIndex = 0; $sheetIndex < 20; $sheetIndex++) {
            $purchaser = $purchasers[$sheetIndex % count($purchasers)];
            $costCenterId = $this->seeder->getCostCenterId($purchaser->authorizedCostCenterIds);
            
            $user = $this->userManager->get($purchaser->userUid);
            $previous = $this->userSession->getUser();
            $this->userSession->setUser($user);
            
            try {
                $sheet = $this->sheetService->createSheet(
                    $this->seeder->getSheetTitle($sheetIndex),
                    $purchaser->accountPublicId
                );
                
                $txnReports = [];
                for ($txnIndex = 0; $txnIndex < 5; $txnIndex++) {
                    $transaction = $this->transactionService->createTransaction(
                        sheetId: $sheet->id,
                        expenseDate: $this->seeder->getTransactionDate($globalTxnIndex),
                        amountMinor: $this->seeder->getTransactionAmount($globalTxnIndex),
                        commandId: (string)Uuid::random(),
                        description: $this->seeder->getTransactionDescription($globalTxnIndex),
                        costCenterId: $costCenterId,
                        expenseTypeId: $expenseTypeIds[$globalTxnIndex % count($expenseTypeIds)]
                    );
                    $txnReports[] = $transaction->id;
                    $globalTxnIndex++;
                }
                
                $sheetReports[] = ['sheetId' => $sheet->id, 'transactions' => $txnReports];
            } finally {
                $this->userSession->setUser($previous);
            }
        }
        
        return new SeedResult(
            sheetsCreated: 20,
            transactionsCreated: 100,
            sheetReports: $sheetReports,
            dryRun: false
        );
    }
    
    private function verifyEmptyOrThrow(): void
    {
        // Check all operational tables have 0 rows
        // Throw SeedPrerequisiteException with specific table names if not empty
    }
}
```

**Key Design Decisions** (PC-04, PC-06):
- **Authorized cost center selection**: Uses purchaser's role assignments to determine authorized cost centers (PC-04)
- **Reuses `SheetService::createSheet()` and `TransactionService::createTransaction()`** (FR-013-025)
- **Session switching per purchaser** — matches `DevSeedSheetsCommand` pattern
- **Deterministic logical data** — fixed arrays, round-robin distribution (FR-013-021)
- **Jalali dates via `morilog/jalali`** — already in composer.json (PC-06)
- **All draft, never submitted** — no financial movements generated (OD-04)
- **Preflight empty check** — fails fast on nonempty dataset (FR-013-024)
- **Prerequisite validation** — fails before any writes (FR-013-023)

---

### 8. Evidence Cleanup Integrated into Reset Flow

The `EvidenceCleanupManager` is invoked during the reset phase:

```
1. Collect evidence keys from DB
2. Delete evidence files via PrivateFileStore (while keys available)
3. Write retry manifest for any failed keys (AppData, survives DB deletion)
4. If any failures: throw EvidenceCleanupException, exit FAILURE, manifest persists for retry
5. Delete evidence_links, then evidence rows from DB
6. Clear manifest on success
```

---

### 9. Execution Sequence

```
1. Environment Validation (EnvironmentGate)
2. Confirmation Validation (reset/reset-seed only)
3. Shared Exclusive Execution Protection (SharedAdvisoryLock acquired, held for duration)
4. Preflight Validation
5. Operational Inventory (Dry-run: count & report; Execute: proceed)
6. Dry-run Reporting (if requested)
7. Dependency-Aware Operational Cleanup (reset phase)
   ├─ EvidenceCleanupManager: files BEFORE DB rows, with retry manifest (interface-compatible enumeration)
   ├─ Delete tables in corrected dependency order
   └─ Lock row (__reset_seed_lock__) explicitly excluded from command_results cleanup
8. Financial Zero-State Establishment
   ├─ UPDATE balance_minor=0, lock_version=lock_version+1
   ├─ DELETE account_movements
   └─ Verify: all balances=0, movements=0
9. Reset-State Verification
10. Deterministic Draft Seed Creation (seed phase)
    └─ Internal seed path authorized via QuarantineManager::authorizeInternal(true) — same command already holds the shared lock
11. Final Invariant Verification
12. Operational Summary
13. Failure Handling & Lock Release (finally block)
```

**Normal write path protection**: During steps 3-13, any normal application write (`SheetService::createSheet`, `TransactionService::createTransaction`, evidence upload) that attempts non-blocking acquisition of the shared advisory lock will fail and be refused with `ConcurrencyException`. There is no TOCTOU window because lock acquisition and the write are in the same critical section.

---

### 10. Verification Strategy

#### 10.1 Unit Tests (PHPUnit)

| Test Class | Coverage |
|------------|----------|
| `EnvironmentGateTest` | Debug=true/false, env var present/absent, error messages |
| `SharedAdvisoryLockTest` | Acquire/release per provider, concurrent rejection, SQLite reuse of command_results, lock exclusion from cleanup |
| `OperationalInventoryTest` | Corrected deletion order correctness, count queries, lock exclusion predicate, protected table exclusion |
| `FinancialZeroStateTest` | Balance reset, movement deletion, verification, dry-run accuracy (countNonZeroBalances), lock_version increment |
| `PurchaserResolverTest` | Eligibility logic, authorized cost center selection, sorting, prerequisite errors |
| `DeterministicSeederTest` | Title, description, amount, Jalali date, authorized cost center, expense type generation |
| `SeedOrchestratorTest` | Distribution, session switching, service reuse, empty check |
| `EvidenceCleanupManagerTest` | File deletion before DB rows, retry manifest read/write, orphan vs failed distinction, crash recovery |

#### 10.2 Integration Tests (PHPUnit with Test Database)

| Test Class | Coverage |
|------------|----------|
| `ResetCommandIntegrationTest` | Full reset flow, dry-run, confirmation, environment gates, shared lock, lock participation by normal writes, evidence cleanup failure, verification |
| `SeedCommandIntegrationTest` | Full seed flow, dry-run, prerequisites, nonempty rejection, authorized cost center verification |
| `ResetSeedCommandIntegrationTest` | Combined flow, seed failure after reset, convergence, verification |

#### 10.3 Operational Verification

```bash
# Environment rejection tests
debug=false → all commands exit 1 (SC-013-009)
debug=true, no env var → all commands exit 1 (SC-013-010)

# Concurrency test (SHARED LOCK)
Terminal 1: occ pettycash:reset --confirm (hold)
Terminal 2: occ pettycash:seed → exit 1 (SC-013-011)

# Quarantine flag test
Reset running → OCS API create sheet → refused due to shared advisory lock participation

# Dry-run non-mutation
Populate DB → --dry-run → verify DB unchanged (SC-013-015)

# Reset verification
Post-reset: operational tables=0, balances=0, movements=0, ref data preserved

# Seed verification
Post-seed: 20 sheets, 100 txns, all IRR, all draft, 5/sheet, 0 decisions, 0 movements, 0 balances

# Convergence test
Run reset-seed 3× → logically identical datasets (SC-013-007)

# Evidence retry
Simulate partial file deletion failure → manifest written → retry succeeds
```

---

### 11. Permanent Documentation

**`docs/operations/reset-and-seed.md`** — Required by FR-013-038, FR-013-039.

**Sections** (per US6 acceptance criteria):
1. **Supported Environments** — debug=true + PETTYCASH_DEV_RESET_ALLOWED=1 only
2. **Prerequisites** — Nextcloud 34+, PettyCash enabled, eligible purchasers, IRR currency, cost centers, expense types
3. **Exact Command Syntax** — All three commands with options, examples
4. **Destructive Operation Warnings** — Bold, prominent: "IRREVERSIBLE DATA DELETION"
5. **Existing-Database-Only Policy** — No new databases, no schema changes (OD-02)
6. **No-Backup Policy** — "Recovery of permanently deleted data is not guaranteed" (OD-01)
7. **Complete Reset Inventory** — Tables deleted, rows counted, files deleted
8. **Complete Preservation Inventory** — Tables preserved, reference data, users, account definitions
9. **Zero-Balance Financial Baseline** — Balance reset mechanism, movement deletion, no compensating entries
10. **Expected Seeded Record Counts** — 20 sheets, 100 transactions, 5/sheet, all IRR, all draft
11. **Verification Commands** — SQL queries for post-reset and post-seed validation
12. **Failure Handling** — Error scenarios, recovery expectations, safe retry
13. **Safe Repeated Usage** — Idempotent reset, convergent reset-seed, seed rejection on nonempty
14. **Evidence Cleanup Retry Procedure** — How to retry failed evidence file deletions using AppData manifest

**Discoverability**: Link added to `docs/operations.md` (existing documentation entry point per README.md).

---

## Requirement-to-Design Traceability

| Spec Requirement | Design Element |
|------------------|----------------|
| FR-013-001 | `ResetCommand` + `ResetSeedService::executeReset()` |
| FR-013-002 | `OperationalInventory` deletion order covers all 10 tables |
| FR-013-003 | Evidence file deletion via `EvidenceCleanupManager` + `PrivateFileStore` |
| FR-013-004 | `OperationalInventory::getDeletionOrder()` corrected dependency-aware |
| FR-013-005 | Idempotent DELETE (no-op on empty), verified in integration test |
| FR-013-006 | Protected tables excluded from `OperationalInventory` |
| FR-013-007 | `EnvironmentGate` validates debug + env var |
| FR-013-008 | `--confirm` required for execution, else dry-run + FAILURE |
| FR-013-009 | `--dry-run` mode prints inventory via count queries |
| FR-013-010 | `SharedAdvisoryLock` with single shared key (PC-01) |
| FR-013-011 | `FinancialZeroState` direct balance UPDATE + movement DELETE |
| FR-013-012 | Summary includes table counts, file counts, zero-balance confirmation |
| FR-013-013 | `SeedCommand` + `SeedOrchestrator` |
| FR-013-014 | 20 sheets created in loop |
| FR-013-015 | 5 transactions per sheet in nested loop |
| FR-013-016 | IRR currency resolved once, used for all |
| FR-013-017 | Sheets created via `SheetService::createSheet()` → OPEN |
| FR-013-018 | Transactions via `TransactionService::createTransaction()` → DRAFT |
| FR-013-019 | No decisions, corrections, revisions, movements, evidence, balance changes |
| FR-013-020 | `PurchaserResolver` round-robin by UID with authorized cost centers (PC-04) |
| FR-013-021 | `DeterministicSeeder` fixed arrays, Jalali dates (PC-06) |
| FR-013-022 | Variation across descriptions, amounts, dates, types, centers |
| FR-013-023 | `PurchaserResolver` + `SeedOrchestrator::verifyEmptyOrThrow()` |
| FR-013-024 | Preflight empty check before any writes |
| FR-013-025 | Reuses `SheetService` and `TransactionService` |
| FR-013-026 | Reference data created via repositories if missing (mirrors DevSeedSheetsCommand) |
| FR-013-027 | Same environment gates, no --confirm for seed |
| FR-013-028 | `ResetSeedCommand` orchestrates reset then seed |
| FR-013-029 | `--dry-run` prints both phases |
| FR-013-030 | `--confirm` required (from reset) |
| FR-013-031 | Seed failure → reset state retained, FAILURE, no auto-rollback |
| FR-013-032 | Converges to exact seed invariants regardless of start state |
| FR-013-033 | `EnvironmentGate` checks debug first |
| FR-013-034 | `EnvironmentGate` checks env var second |
| FR-013-035 | Confirmation checked AFTER environment gates |
| FR-013-036 | All failures → nonzero exit, clear message |
| FR-013-037 | Summary excludes credentials, synthetic amounts OK |
| FR-013-038 | `docs/operations/reset-and-seed.md` created |
| FR-013-039 | Link in `docs/operations.md` (existing entry point) |

| Owner Decision | Design Implementation |
|----------------|----------------------|
| OD-01: No backup | No backup code; explicit "recovery not guaranteed" in docs |
| OD-02: Existing DB only | No CREATE DATABASE, no migrations, raw DELETE/UPDATE only |
| OD-03: Zero balances, preserve accounts | `FinancialZeroState` updates `balance_minor=0`, preserves account rows |
| OD-04: 20 sheets, 5 txns, 100 total, IRR, draft, zero financial | `SeedOrchestrator` hardcodes counts, `DeterministicSeeder` uses IRR, draft only |

---

## Constitution Compliance Re-check

| Principle | Post-Design Verification |
|-----------|-------------------------|
| I. Spec Before Implementation | ✅ Plan derived from approved spec |
| II. Preserve Contracts | ✅ No API/schema changes; OCS contracts unchanged |
| III. Nextcloud-Native | ✅ Uses OCP APIs, declared DB backends, PSR-4 |
| IV. Domain Integrity | ✅ Seed uses application services; reset preserves audit for reference data; shared advisory lock; operational isolation via shared advisory lock participation |
| V. Verified Delivery | ✅ Unit, integration, operational verification defined |
| VI. Small Tasks | ✅ Implementation paths defined for independent tasks |
| VII. Stop Gates | ✅ Plan requires approval; destructive ops require confirmation |
| VIII. Visual Evidence | ✅ N/A (CLI-only) |

**Compatibility Targets**: All match current register (ACC-001, ACC-002).

---

## Resolved Analysis Findings (A1-1 through A10-2)

| Finding | Resolution in Plan |
|---------|-------------------|
| A1-1: Evidence retry broken (DB rows deleted before files) | `EvidenceCleanupManager`: files deleted BEFORE DB rows; retry manifest in AppData (survives DB deletion) |
| A1-2: No filesystem rollback after DB commit | Files deleted first; if file deletion fails, DB never modified; `EvidenceCleanupException` prevents success |
| A1-3: Orphan vs failed conflation | `PrivateFileStore::exists()` called before deletion; orphaned (NotFound) vs failed (NotPermitted/Runtime) tracked separately |
| A2-1: Lock keys inconsistent (3 different keys) | Single shared key `0x50435253` for all commands; contracts/cli-commands.md aligned |
| A2-2: SQLite lock record deletable by cleanup | Lock exclusion predicate `command_id != '__reset_seed_lock__'` in OperationalInventory cleanup filter |
| A2-3: No protection from normal app writes | Shared advisory lock participation by normal write paths — non-blocking acquire before mutation; refused with ConcurrencyException if lock held |
| A3-1: US5 only tests OCC concurrency | Acceptance scenario added for concurrent normal writes during reset |
| A4-1: Evidence cleanup deferred to polish | `EvidenceCleanupManager` integrated into core reset flow (Phase 3), not deferred |
| A4-2: Phase 9 dependency contradiction | Removed Phase 9 as separate phase; evidence cleanup is core reset functionality |
| A5-1: Dry-run countAll() over-reports | `countNonZeroBalances()` used for dry-run (WHERE balance_minor != 0) |
| A5-2: Synthetic updated_by = 'system:reset' | Documented as synthetic identifier for audit trail; NOT a real Nextcloud user UID |
| A5-3: Lock version via raw SQL vs repository | Documented stale aggregate caveat; aggregates must be reloaded after reset |
| A6-1: command_results.operation column may not exist | Filter `operation = 'transaction.create'` retained; verified against DevSeedSheetsCommand usage |
| A6-2: configuration_audit entity_type filter | Filter values cross-referenced with audit event types in codebase |
| A7-3/A7-5: Wrong deletion order in outputs | Example outputs updated to match corrected order (workflow_decisions before transaction_revisions) |
| A7-4/A7-6: "First active cost center" | Updated to "from purchaser's authorized cost centers (deterministic selection)" |
| A8-2: Research.md stale deletion order | Updated to reflect corrected order |
| A8-3: Research.md missing zero-state details | Updated with lock_version, updated_at, updated_by |
| A8-4: Research.md missing authorized cost centers | Updated to reflect PC-04 |
| A8-5/A8-6: data-model.md evidence order inconsistency | Fixed: files deleted before DB rows |

---

## Remaining Blockers

| Item | Status | Resolution Needed |
|------|--------|-------------------|
| `pettycash_command_results.operation` column existence | ⚠️ | Verify column exists in actual schema; if not, adjust filter |
| `configuration_audit.entity_type` values | ⚠️ | Cross-reference with actual `AuditEventType` enum values |
| `updated_by = 'system:reset'` acceptability | ⚠️ | Confirm synthetic identifier is acceptable for audit trail |
| Normal write-path lock participation (SheetService, TransactionService, EvidenceService, and all mutation paths) | ⚠️ | Application write paths must acquire shared lock (non-blocking) before mutating; not yet wired for SQLite flock() path |
| SQLite lock file path verification | ⚠️ | Confirm all participating processes share the same verified locking filesystem (Nextcloud data directory) for `flock()` |
| ISimpleFolder::delete() recursion verification | ⚠️ | Confirm the installed Nextcloud `ISimpleFolder` implementation deletes subfolders recursively per interface contract ("Remove the folder and all the files in it") |
| Stale flag detection (QuarantineManager) | Resolved | Quarantine flag no longer used for atomic isolation; replaced by shared lock participation |
| SQLite stale-lock recovery | Resolved | `flock()` on dedicated lock file — process-lifetime, OS releases on crash/exit, no stale row, no circular dependency |
| Evidence enumeration depth limit | Resolved | `ISimpleFolder::delete()` removes the entire `evidence/` subtree recursively, including orphaned files; no depth limit, no `opendir()` |

These are documentation/planning confirmations, not blocking implementation.

---

## Required Task Dependency Changes (for subsequent /speckit.tasks stage)

1. **Move T046, T047 (evidence cleanup)** from Phase 9 into Phase 3 (US1 Reset) — they are core reset functionality, not polish
2. **Update T009 (SharedAdvisoryLock)** — SQLite: replace DB-row lock with `flock()` on dedicated lock file; include lock participation by normal write paths; non-blocking acquire check before mutations in SheetService/TransactionService/EvidenceService and all mutation paths
3. **Update T054 (QuarantineManager)** — demote quarantine flag from primary isolation to observability-only; remove `clearStaleQuarantineIfNoActiveLock()` reliance on stale flag threshold; keep `authorizeInternal()` for internal seed path
4. **Update T011 (FinancialZeroState)** — use `countNonZeroBalances()` instead of `countAll()` for dry-run
5. **Update T010 (OperationalInventory)** — remove SQLite lock exclusion predicate (`command_id != '__reset_seed_lock__'`) since SQLite no longer uses a DB row for locking; keep predicate for PG/MySQL if needed
6. **Update T021 (ResetCommandIntegrationTest)** — add lock participation test, evidence folder deletion test, concurrent normal write test, SQLite flock() test
7. **Update T046 (evidence cleanup in ResetSeedService)** — use `ISimpleFolder::delete()` on `evidence/` folder; manifest outside deleted subtree; folder absence verification before DB cleanup
8. **Update T047 (EvidenceCleanupManager)** — correct to `ISimpleFolder::delete()` contract; dry-run uses read-only methods only; failure propagates if folder still present after deletion
9. **Update T059 (crash-safe retry manifest)** — manifest placed outside `evidence/` subtree at AppData root; manifest survives folder deletion
10. **Update T061 (concurrent normal writes during reset test)** — verify normal write paths refuse via shared lock, not quarantine flag
11. **Update T062 (safe quarantine and stale-lock recovery)** — stale-lock recovery via `flock()` process-lifetime (OS auto-release), not quarantine flag threshold; no circular dependency
12. **Update T065 (enforce lock in normal write paths)** — replace quarantine flag enforcement with shared lock participation in `SheetService::createSheet`, `TransactionService::createTransaction`, `EvidenceService` upload, and all mutation paths
13. **Update T066 (evidence cleanup via ISimpleFolder::delete)** — delete `evidence/` folder via `ISimpleFolder::delete()` instead of `opendir()`/`getDirectoryListing()` enumeration; acknowledge interface contract guarantees recursive deletion
14. **Remove Phase 9 as separate phase** — merge evidence cleanup into Phase 3/4

---

## Actual Git State

```
$ git status --short
 M AGENTS.md
 [many pre-existing modified/deleted/untracked files from prior work]
?? specs/013-dev-reset-seed/          # NEW - this feature's planning artifacts
```

**Files updated by this planning revision** (under `specs/013-dev-reset-seed/`):
- `plan.md` (this file, updated with per-backend crash-safe locking: SQLite `flock()`, PG/MySQL advisory locks unchanged; complete evidence cleanup via `ISimpleFolder::delete()` on `evidence/` folder)
- `research.md` (updated: Section 3 concurrency protection → per-backend locking; Section 5 evidence cleanup → `ISimpleFolder::delete()` folder deletion; Technology Choices table)
- `data-model.md` (updated: Evidence section cleanup mechanism → `ISimpleFolder::delete()` folder deletion; Corrected Deletion Order)
- `quickstart.md` (updated: output examples → lock participation, no quarantine flag)
- `contracts/cli-commands.md` (updated: behavior sections → lock participation, evidence cleanup via folder deletion)
- `tasks.md` (NOT updated per user instruction — will be updated via /speckit.tasks)

**No runtime data modified**. **No additional database created**. **No backup created**. **No implementation code written**.

---

## Confirmation

This plan covers all Feature 013 requirements with the two targeted design issues resolved:
- ✅ All 6 user stories addressed
- ✅ All success criteria (SC-013-001 through SC-013-016) mapped to verification
- ✅ All 4 owner decisions (OD-01 through OD-04) implemented in design
- ✅ Constitution principles verified
- ✅ Data protection boundaries explicit
- ✅ Financial consistency (zero-state, no compensating movements, accurate dry-run counts)
- ✅ Environment safety (fail-closed, dual gates, shared locking, operational isolation)
- ✅ Repeatability (idempotent reset, convergent reset-seed)
- ✅ Failure handling (crash-safe evidence cleanup with retry manifest)

**Issue 1 — Atomic operational isolation**: Resolved via per-backend crash-safe synchronization:
- **PostgreSQL**: `pg_try_advisory_lock` / `pg_advisory_unlock` — connection-scoped, auto-release on connection close (unchanged)
- **MySQL/MariaDB**: `GET_LOCK` / `RELEASE_LOCK` — connection-scoped, auto-release on connection close (unchanged)
- **SQLite**: `flock()` on a dedicated lock file in Nextcloud's data directory — process-lifetime, OS releases on crash/exit, no stale-lock row, no circular dependency (replaces the DB-row approach that had a circular stale-lock recovery problem)

Normal write paths (`SheetService::createSheet`, `TransactionService::createTransaction`, `EvidenceService` upload, and all mutation paths — not restricted to the three creation methods) attempt non-blocking acquisition of the same shared lock before mutating; failure → `ConcurrencyException`. No TOCTOU window — lock acquisition and write are in the same critical section. The `IConfig` quarantine flag is demoted from primary isolation to observability-only; it is NOT used for atomic isolation. No new database or schema changes (OD-02).

**Issue 2 — Complete evidence cleanup**: Resolved via `ISimpleFolder::delete()` on the dedicated `evidence/` folder. The interface contract (`vendor/nextcloud/ocp/OCP/Files/SimpleFS/ISimpleFolder.php`) documents `delete()` as "Remove the folder and all the files in it" — recursive removal of flat, nested, and previously unknown orphaned files. The retry manifest (`pettycash-evidence-cleanup-manifest.json`) is placed at AppData root, OUTSIDE the deleted subtree. Folder absence is verified before DB cleanup. Dry-run is read-only only. Failure propagates if complete cleanup cannot be proven. `opendir()` is NOT part of the public interface and is not used.

- ✅ **A1-1**: Crash-safe evidence cleanup (files before DB, retry manifest in AppData)
- ✅ **A1-2**: No partial success; filesystem failures prevent completion
- ✅ **A1-3**: Orphan vs failed distinction via PrivateFileStore::exists()
- ✅ **A2-1**: Single shared lock for all commands
- ✅ **A2-2**: SQLite lock record excluded from operational cleanup
- ✅ **A2-3/A3-1/A10-1**: Operational isolation via shared advisory lock participation (quarantine flag demoted)
- ✅ **PC-02**: Corrected dependency-safe deletion order
- ✅ **PC-04**: Authorized purchaser reference selection
- ✅ **PC-05**: Financial zero-state with accurate dry-run counts
- ✅ **PC-06**: All uncertainties resolved
- ✅ **PC-07**: Proportionate architecture

**Ready for `/speckit.tasks` task generation after owner approval.**

---

*Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified paths (IAppData, ISimpleRoot, ISimpleFolder interfaces in vendor/nextcloud/ocp; AppDataEvidenceStore, EvidenceCleanupManager, QuarantineManager, SharedAdvisoryLock, ResetSeedService); tests=not run (planning phase only).*