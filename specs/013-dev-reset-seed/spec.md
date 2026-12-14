# Feature Specification: Development & Test Reset and Seed

**Feature Branch**: `013-dev-reset-seed`

**Created**: 2026-12-12

**Status**: Draft

**Input**: User description: "Establish a permanent, documented, repeatable, and safe mechanism for resetting Pettycash operational data and rebuilding a standardized development/testing dataset."

## Clarifications

### Session 2026-12-12

- Q: Should the reset operation remove data for all users or only for a specific user context? → A: Reset must remove **all** Pettycash operational data across all users, while preserving users, roles, and reference data.
- Q: What constitutes a "development or testing environment" for the environment safety gate? → A: The command must require Nextcloud's `debug` system value to be `true` (matching the existing `DevSeedSheetsCommand` gate), and additionally check for an explicit environment marker (e.g., `PETTYCASH_DEV_RESET_ALLOWED=1` environment variable) to prevent accidental execution.
- Q: Should the seed operation use deterministic UUIDs for reproducible database IDs, or only deterministic logical data? → A: Only deterministic **logical data** (descriptions, amounts, dates, categories, cost centers) is required. Database IDs and timestamps may differ between runs; logical equivalence is the invariant.

### Session 2026-12-12 (Owner Decisions)

- **OD-01**: No backup requirement. No automatic backup creation, no mandatory existing backup, no backup verification prerequisite, no backup/restoration functionality. Existing backups remain untouched. Recovery of permanently deleted data is not guaranteed. Preflight validation, environment protection, consistency checks, and explicit failure reporting are retained.
- **OD-02**: Existing database only. Use the existing authorized application database. Do not create any additional, temporary, parallel, shadow, or backup database. Do not create additional tables or modify the database schema. Preserve unrelated Nextcloud data.
- **OD-03**: Zero financial balances. Preserve existing financial account definitions, identifiers, ownership, currencies, and assignments. Reset all financial account balances to zero (opening, current, available, stored, derived, cached). Remove all previous financial activity (funding, top-ups, withdrawals, deductions, transfers, payments, settlements, adjustments, account movements). Do not generate compensating movements or reversal transactions. Applies exclusively to authorized development/test reset. Production accounting rules unchanged.
- **OD-04**: Standardized initial dataset. After successful combined reset-and-seed: exactly 20 cost sheets, exactly 5 expense transactions per sheet, exactly 100 expense transactions, IRR currency for all, all sheets/transactions remain unsubmitted drafts, zero submitted sheets/transactions, zero review decisions, zero financial account movements, zero settlement records, zero accounts with nonzero balances. Seeded draft expense transactions must not generate financial movements or change account balances. Existing users and roles unchanged.

## User Scenarios & Testing

### User Story 1 — Reset All Operational Data (Priority: P1)

As a developer or tester, I want to remove all Pettycash business activity data (cost sheets, transactions, drafts, review decisions, approval/rejection history, corrections, revisions, workflow history, settlements, **financial balances**, **account movements**, **funding/top-up records**, **payments**, **transfers**, **financial adjustments**, notifications, evidence, uploads) so that I can start from a clean database state without affecting users, roles, or reference data.

**Why this priority**: This is the foundational destructive operation that enables repeatable testing. Without a safe, complete reset, test pollution accumulates and manual cleanup is error-prone.

**Independent Test**: Can be fully tested by populating the database with varied operational data across multiple users and workflow states, executing the reset command with confirmation, and verifying that all operational tables are empty, **all financial account balances are zero**, **all account movements are removed**, while user accounts, role assignments, cost centers, expense types, currencies, **financial account definitions**, and configuration remain intact.

**Acceptance Scenarios**:

1. **Given** a database with cost sheets in all states (OPEN, COST_CENTER, SENIOR, FINANCE, CORRECTION, COMPLETED, COMPLETED_WITH_REJECTIONS), transactions with revisions, evidence files, audit rows, workflow decisions, **account movements**, **financial balances**, **funding records**, **settlement records**, **payment records**, and notifications, **When** the reset command executes with valid confirmation in a debug-enabled environment, **Then** all operational data is removed, **all financial account balances are zero**, **all account movements are deleted**, orphaned evidence files are deleted from AppData, and zero operational rows remain.
2. **Given** the same preconditions, **When** the reset command runs in dry-run mode, **Then** no data is modified and a detailed report of what would be deleted is printed.
3. **Given** a production environment (debug=false), **When** the reset command is invoked, **Then** execution is refused with a clear error message and exit code FAILURE.
4. **Given** an environment where debug=true but the explicit allow marker is absent, **When** the reset command is invoked, **Then** execution is refused with a clear error message.

### User Story 2 — Preserve Users, Roles, and Reference Data (Priority: P1)

As a developer or tester, I want the reset operation to preserve all Nextcloud user accounts, authentication data, passwords, application role assignments, group memberships, authorization configuration, database schema, application source code, existing backups, unrelated Nextcloud applications, personal files, and essential reference data (cost centers, cost-center manager assignments, expense categories, supported currencies, workflow configuration, **financial account definitions, identifiers, ownership, currencies, and assignments**) so that the seeded dataset can be created against a valid, configured environment.

**Why this priority**: If reset destroys users or reference data, the subsequent seed cannot create valid records (transactions require cost centers, expense types, currencies; sheets require accounts and owners). Re-creating reference data manually before every seed defeats the purpose of automation.

**Independent Test**: Can be fully tested by creating users with various roles, assigning them to cost centers, configuring currencies and expense types, **creating financial accounts with balances**, executing reset, and verifying every user, role assignment, cost center, expense type, currency, configuration row, **and financial account definition (identifier, ownership, currency, assignment)** is unchanged, while **balances are zero**.

**Acceptance Scenarios**:

1. **Given** multiple users with PETTYCASH_PURCHASER, COST_CENTER_MANAGER, SENIOR_MANAGER, and FINANCE roles assigned to various cost centers, **When** reset executes, **Then** all role assignments and user accounts are preserved.
2. **Given** active and inactive cost centers, expense types, and currencies (including IRR), **When** reset executes, **Then** all reference data rows are preserved with their active/inactive states intact.
3. **Given** Nextcloud user passwords and session data, **When** reset executes, **Then** authentication continues to work for all users.
4. **Given** financial accounts with nonzero balances, funding history, and movement records, **When** reset executes, **Then** account definitions (identifiers, ownership, currencies, assignments) are preserved, **and all balances are zero with all movement history removed**.

### User Story 3 — Create Standardized Seed Dataset (Priority: P1)

As a developer or tester, I want to create exactly 20 draft cost sheets with exactly 5 expense transactions each (100 total), all in IRR currency, all in unsubmitted draft state, with zero review decisions, zero corrections, zero settlements, **zero financial account movements**, **zero accounts with nonzero balances**, distributed deterministically among existing eligible purchaser accounts, so that I have a consistent, representative test dataset for development and functional testing.

**Why this priority**: The standardized dataset is the primary deliverable. Its exact parameters (20 sheets, 5 transactions/sheet, 100 total, IRR, draft-only, **zero financial side effects**) are specified by the product owner for reproducible test conditions.

**Independent Test**: Can be fully tested by executing the seed command (after reset or on a clean database), then querying the database and API to verify exact counts, currency, states, distribution policy, **and that no financial account movements were created and all account balances remain zero**.

**Acceptance Scenarios**:

1. **Given** a clean database with at least one eligible purchaser account and required reference data (cost centers, expense types, IRR currency, **financial accounts with zero balances**), **When** the seed command executes, **Then** exactly 20 sheets and 100 transactions exist, all in OPEN/DRAFT state, all IRR, zero submitted/settled/reviewed records, **zero financial account movements, zero accounts with nonzero balances**.
2. **Given** the same preconditions, **When** the seed command executes twice in succession (without intervening reset), **Then** the second run fails with a clear error about incompatible nonempty dataset rather than creating duplicates.
3. **Given** multiple eligible purchasers with different cost-center assignments, **When** seed executes, **Then** sheets are distributed deterministically among them according to their permissions.
4. **Given** no eligible purchaser accounts or missing reference data, **When** seed executes, **Then** it fails safely before any writes with a clear error identifying the missing prerequisite.

### User Story 4 — Combined Reset-and-Seed Operation (Priority: P1)

As a developer or tester, I want a single command that atomically (from an operational perspective) performs reset then seed, so that one invocation produces the standardized initial dataset from any starting state.

**Why this priority**: The combined operation is the standard developer workflow. Running two separate commands introduces a gap where the database is empty but unseeded, and requires the user to remember the sequence.

**Independent Test**: Can be fully tested by populating the database with arbitrary operational data, **including nonzero financial balances and movement history**, executing the combined command, and verifying the final state matches the seed specification exactly: **20 sheets, 100 transactions, all draft, all IRR, zero financial movements, zero nonzero balances**.

**Acceptance Scenarios**:

1. **Given** a database with mixed operational data, **When** the combined reset-and-seed command executes with confirmation, **Then** the result is identical to running reset then seed separately: exactly 20 sheets, 100 transactions, all draft, all IRR, **zero financial account movements, zero accounts with nonzero balances**.
2. **Given** the combined command, **When** dry-run mode is used, **Then** no data is modified and both the reset deletion report and seed creation plan are printed.
3. **Given** a seed failure after successful reset (e.g., database constraint violation during seeding), **Then** the failure is reported clearly, the database remains in the reset (empty operational) state **with zero financial balances**, and no partial seed data persists.

### User Story 5 — Environment Safety and Operational Controls (Priority: P1)

As a system operator, I want the reset and seed commands to be impossible to execute accidentally in production, to require explicit confirmation for destructive actions, to validate preconditions before any mutation, to protect against concurrent execution, and to provide clear operational summaries, so that the development capability never becomes a production incident.

**Why this priority**: This is a destructive data operation. The constitution (Principle IV, Principle VII) and AGENTS.md §7 require explicit human approval, fail-closed behavior, and protection against accidental execution. **No backup verification is required (OD-01).**

**Independent Test**: Can be fully tested by attempting execution in various environment configurations (production, debug without marker, debug with marker, concurrent invocations) and verifying the correct refusal or execution behavior.

**Acceptance Scenarios**:

1. **Given** a production Nextcloud instance (debug=false), **When** any reset or reset-seed command is invoked, **Then** execution is refused immediately.
2. **Given** a debug-enabled instance without the explicit allow marker, **When** a destructive command is invoked, **Then** execution is refused.
3. **Given** a debug-enabled instance with the allow marker, **When** a destructive command is invoked without `--confirm`, **Then** execution is refused with a message explaining the confirmation requirement.
4. **Given** a valid environment with confirmation, **When** two concurrent reset-seed commands are started, **Then** the second is rejected with a concurrency error.
5. **Given** successful execution, **Then** an operational summary is printed showing counts of deleted and created records, **confirmation that all financial balances are zero**, duration, and exit code SUCCESS.

### User Story 6 — Operational Documentation (Priority: P2)

As a developer or tester, I want a permanent operational guide at `docs/operations/reset-and-seed.md` that documents supported environments, prerequisites, exact commands, dry-run behavior, deletion/preservation inventories, **recovery expectations (recovery of permanently deleted data is not guaranteed)**, seeded record counts, currency and state requirements, purchaser selection policy, reference data prerequisites, verification commands, failure handling, and safe repeated usage, so that the capability is self-documenting and onboards new team members.

**Why this priority**: Undocumented operational commands become tribal knowledge and are eventually misused or abandoned. The guide must be discoverable from the repository documentation entry point.

**Independent Test**: Can be verified by reading the guide and confirming every required section is present and accurate against the implemented commands.

**Acceptance Scenarios**:

1. **Given** the operational guide, **When** a new developer follows it, **Then** they can successfully execute dry-run, reset-only, seed-only, and combined operations without external help.
2. **Given** the repository README or main documentation index, **Then** a link or reference to `docs/operations/reset-and-seed.md` is present.

## Requirements

### Functional Requirements

#### Reset Operation

- **FR-013-001**: The system MUST provide an OCC command `pettycash:reset` that removes all Pettycash operational data across all users and workflow states.
- **FR-013-002**: The reset command MUST cover deletion of: cost sheets (`pettycash_sheets`), transactions (`pettycash_transactions`), transaction revisions (`pettycash_transaction_revisions`), workflow decisions (`pettycash_workflow_decisions`), evidence metadata (`pettycash_evidence`), evidence links (`pettycash_evidence_links`), transaction audit (`pettycash_transaction_audit`), account movements (`pettycash_account_movements`), command results (`pettycash_command_results`), and configuration audit (`pettycash_configuration_audit`) rows tied to operational activity.
- **FR-013-003**: The reset command MUST delete associated evidence files from Nextcloud AppData storage (via `PrivateFileStore`), not only database metadata.
- **FR-013-004**: The reset command MUST handle dependency order correctly (evidence before transactions, transactions before sheets, audit rows before their parent entities, command results before their targets) to avoid foreign key constraint violations.
- **FR-013-005**: The reset command MUST be idempotent: running it twice in succession MUST succeed the second time with zero deletions reported.
- **FR-013-006**: The reset command MUST NOT delete: `pettycash_currencies`, `pettycash_cost_centers`, `pettycash_expense_types`, `pettycash_role_assignments`, `pettycash_accounts`, Nextcloud user tables, or any tables owned by other applications.
- **FR-013-007**: The reset command MUST require Nextcloud `debug` system value = `true` AND an explicit environment marker (e.g., `PETTYCASH_DEV_RESET_ALLOWED=1`).
- **FR-013-008**: The reset command MUST require a `--confirm` flag for destructive execution; without it, the command MUST print a dry-run report and exit FAILURE.
- **FR-013-009**: The reset command MUST support a `--dry-run` mode that prints the complete deletion inventory (table names, row counts, file counts) without modifying any data.
- **FR-013-010**: The reset command MUST acquire an advisory lock (e.g., `pg_advisory_lock` / `GET_LOCK` / SQLite equivalent) to prevent concurrent execution; a concurrent attempt MUST fail immediately with a clear error.
- **FR-013-011**: The reset command MUST reset all financial account balances to zero (including opening, current, available, stored, derived, and cached balances) and remove all financial activity (account funding, top-ups, withdrawals, deductions, transfers, payments, settlements, financial adjustments, account movements) without generating compensating movements or reversal transactions. (Replaces former backup verification requirement per OD-01, OD-03)
- **FR-013-012**: The reset command MUST print an operational summary on completion: tables affected, rows deleted per table, files deleted, **confirmation that all financial balances are zero**, duration, and exit status.

#### Seed Operation

- **FR-013-013**: The system MUST provide an OCC command `pettycash:seed` that creates the standardized development dataset.
- **FR-013-014**: The seed command MUST create exactly 20 cost sheets (`ExpenseSheet` entities in `OPEN` status).
- **FR-013-015**: The seed command MUST create exactly 5 draft expense transactions per cost sheet (100 expense transactions total).
- **FR-013-016**: All seeded cost sheets and expense transactions MUST use IRR (Iranian Rial) currency.
- **FR-013-017**: All seeded cost sheets MUST remain in `OPEN` status; zero sheets in `SUBMITTED`, `COST_CENTER`, `SENIOR`, `FINANCE`, `CORRECTION`, `COMPLETED`, or `COMPLETED_WITH_REJECTIONS` states.
- **FR-013-018**: All seeded expense transactions MUST be in `DRAFT` status with `WORKFLOW_STAGE = DRAFT`; zero transactions in any review, correction, or completed state.
- **FR-013-019**: The seed command MUST create zero workflow decisions, zero corrections, zero revisions beyond the initial draft, zero financial account movements, zero settlements, zero evidence attachments, **and must not change any financial account balances**.
- **FR-013-020**: The seed command MUST distribute sheets deterministically among existing eligible purchaser accounts (users with at least one active IRR petty-cash account and PETTYCASH_PURCHASER role or equivalent permission).
- **FR-013-021**: The seed command MUST use deterministic logical data (descriptions, amounts, dates, expense types, cost centers) so that repeated executions produce logically identical datasets (database IDs and timestamps may differ).
- **FR-013-022**: The seed command MUST provide representative variation across: transaction descriptions (e.g., "Office supplies", "Travel expense", "Meal allowance"), amounts (varying minor units), expense dates (spread across a recent Jalali month), expense types (at least 2 active types), and cost centers (at least 1 active cost center).
- **FR-013-023**: The seed command MUST fail safely (exit FAILURE, no partial writes) if: no eligible purchaser accounts exist, no active IRR currency exists, no active cost centers exist, or no active expense types exist.
- **FR-013-024**: The seed command MUST reject execution (exit FAILURE) if the database already contains any operational data (sheets, transactions, or related rows), rather than silently creating duplicates or deleting existing data.
- **FR-013-025**: The seed command MUST reuse existing application services (`SheetService::createSheet`, `TransactionService::createTransaction`) so that seeded data exercises the same invariants, audit trail, and idempotency as live client operations.
- **FR-013-026**: The seed command MUST create reference data (cost center, expense types) directly via repositories if missing, mirroring the `DevSeedSheetsCommand` pattern, because reference data creation is not a business write.
- **FR-013-027**: The seed command MUST require the same environment gates as reset (debug=true, explicit allow marker) but MUST NOT require `--confirm` because it is non-destructive (it refuses on nonempty dataset instead).

#### Combined Reset-and-Seed Operation

- **FR-013-028**: The system MUST provide an OCC command `pettycash:reset-seed` that executes reset then seed as a single operational unit.
- **FR-013-029**: The combined command MUST support `--dry-run` mode that prints both the reset deletion report and the seed creation plan without modifying data.
- **FR-013-030**: The combined command MUST require `--confirm` for execution (inherited from the reset phase).
- **FR-013-031**: If the reset phase succeeds but the seed phase fails, the combined command MUST report the failure clearly, leave the database in the reset (empty operational) state **with zero financial balances**, and exit FAILURE. No automatic rollback of the reset is attempted (the reset is idempotent and the empty state is a valid starting point for manual retry).
- **FR-013-032**: The combined command MUST always converge to the standardized initial dataset regardless of the starting database state: exactly 20 sheets, 100 expense transactions, all draft, all IRR, zero financial account movements, zero accounts with nonzero balances.

#### Environment Safety

- **FR-013-033**: All three commands (`pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed`) MUST refuse execution when Nextcloud `debug` system value is `false` (production).
- **FR-013-034**: All three commands MUST refuse execution when the explicit environment allow marker is absent, even if `debug=true`.
- **FR-013-035**: The `--confirm` flag alone MUST NOT authorize execution in production; the environment gates are mandatory and checked first.
- **FR-013-036**: Commands MUST use nonzero exit codes on any failure (validation, environment, concurrency, database, file storage).
- **FR-013-037**: Operational summaries MUST NOT expose credentials, passwords, or sensitive financial content (amounts in the summary are acceptable as they are synthetic test data).

#### Documentation

- **FR-013-038**: An operational guide MUST be created at `docs/operations/reset-and-seed.md` covering all sections specified in US6, including the statement that **recovery of permanently deleted data is not guaranteed** (per OD-01).
- **FR-013-039**: The repository's main documentation entry point (README or docs index) MUST include a discoverable reference to the operational guide.

### Key Entities

- **Cost Sheet** (`ExpenseSheet`): Aggregates transactions; has status (OPEN, SUBMITTED, COST_CENTER, SENIOR, FINANCE, CORRECTION, COMPLETED, COMPLETED_WITH_REJECTIONS), owner, account, currency, title, totals.
- **Transaction** (`ExpenseTransaction`): Belongs to a sheet; has current revision, stage, status, owner.
- **Transaction Revision** (`TransactionRevision`): Immutable snapshot of transaction business data (date, amount, description, cost center, expense type, evidence flag); revision 1 is the draft, subsequent revisions are corrections.
- **Workflow Decision** (`WorkflowDecision`): Records an actor's decision (APPROVE, REJECT, RETURN) at a stage for a revision.
- **Evidence** (`Evidence`): Metadata for uploaded files; references AppData storage key, transaction, revision.
- **Account Movement** (`AccountMovement`): Financial ledger entry (CHARGE or CONSUMPTION) tied to an account and optionally a revision/sheet.
- **Financial Account** (`pettycash_accounts`): Account definition with identifier, ownership, currency, assignment, and balance. **Balances are reset to zero during development/test reset (OD-03); definitions are preserved.**
- **Reference Data**: Currencies (`pettycash_currencies`), Cost Centers (`pettycash_cost_centers`), Expense Types (`pettycash_expense_types`), Role Assignments (`pettycash_role_assignments`).
- **Audit Records**: Transaction Audit (`pettycash_transaction_audit`), Configuration Audit (`pettycash_configuration_audit`), Command Results (`pettycash_command_results`).

## Success Criteria

### Measurable Outcomes

- **SC-013-001**: Reset command deletes 100% of operational data rows across all Pettycash operational tables in a single execution, verified by post-reset row counts of zero.
- **SC-013-002**: Reset command preserves 100% of reference data rows (currencies, cost centers, expense types, role assignments, **financial account definitions**) and 100% of Nextcloud user/authentication data.
- **SC-013-003**: Seed command creates exactly 20 cost sheets and exactly 100 expense transactions (5 per sheet) in a single execution.
- **SC-013-004**: 100% of seeded cost sheets and expense transactions use IRR currency.
- **SC-013-005**: 100% of seeded cost sheets are in OPEN status; 0% in any submitted or reviewed state.
- **SC-013-006**: 100% of seeded expense transactions are in DRAFT status; 0% have workflow decisions, corrections, or settlements.
- **SC-013-007**: Repeated combined reset-and-seed executions (3+ times) produce logically identical datasets (same sheet count, transaction count, currency, status, distribution pattern, logical field values).
- **SC-013-008**: Standalone seed command rejects execution on nonempty operational dataset within 1 second, with zero partial writes.
- **SC-013-009**: All destructive commands refuse execution in production (debug=false) within 500ms, with clear error message.
- **SC-013-010**: All destructive commands refuse execution without explicit allow marker within 500ms, with clear error message.
- **SC-013-011**: Concurrent execution of any two destructive commands is rejected at the second invocation with a concurrency error, within 1 second.
- **SC-013-012**: Reset command sets all financial account balances to zero and removes all account movements, verified by post-reset balance queries returning zero and movement table row count of zero. (Replaces former backup validation criterion per OD-01, OD-03)
- **SC-013-013**: Seed command creates zero financial account movements and leaves all financial account balances at zero, verified by movement table row count of zero and balance queries returning zero.
- **SC-013-014**: Combined reset-and-seed produces zero financial account movements and zero accounts with nonzero balances, verified by post-execution queries.
- **SC-013-015**: Dry-run mode completes in under 5 seconds for a database with 10,000 operational rows, with zero data modifications.
- **SC-013-016**: Operational guide at `docs/operations/reset-and-seed.md` is complete, accurate, and linked from the repository documentation entry point.

## Assumptions

- The existing `DevSeedSheetsCommand` pattern (debug gate, session user switching, application service reuse, repository-based reference data creation, AppData file cleanup via `PrivateFileStore`) is the correct architectural model to extend.
- Nextcloud's `debug` system value is the appropriate primary environment discriminator for development-only commands, as already established by `DevSeedSheetsCommand`.
- An additional explicit environment marker (environment variable) provides defense-in-depth against accidental debug-mode enablement in production.
- Advisory locks via the database connection are sufficient for concurrency protection; the lock is held for the duration of the command execution.
- **No backup verification is required or implemented (OD-01).**
- The `PrivateFileStore` port correctly deletes AppData files when given the stored keys; no direct filesystem access is needed.
- The distribution of sheets among purchasers uses a deterministic algorithm (e.g., round-robin by user UID sort order) that is documented in the operational guide.
- No new database schema changes, API contracts, or application roles are required for this feature.
- The existing `ExpenseSheet::open()`, `TransactionService::createTransaction()`, and related domain logic correctly enforce all financial validation rules on seeded data.
- Jalali calendar dates for seeded transactions are generated using a deterministic seed (e.g., fixed offset from a reference date) so that logical dates are reproducible.
- **Financial account balances are reset by direct value assignment, not by generating compensating movements (OD-03).**
- **Seeded draft expense transactions do not trigger financial account movements because they remain in DRAFT state and are never submitted (OD-04).**

## Dependencies

- **Existing OCC command infrastructure**: `appinfo/info.xml` command registration, Symfony Console integration.
- **Application services**: `SheetService`, `TransactionService`, `AccountAdministrationService` for account resolution.
- **Domain repositories**: `ExpenseSheetRepository`, `ExpenseTransactionRepository`, `TransactionRevisionRepository`, `EvidenceRepository`, `CostCenterRepository`, `ExpenseTypeRepository`, `CurrencyRepository`, `RoleAssignmentRepository`, `AccountRepository`.
- **Ports**: `PrivateFileStore` (evidence file deletion), `CurrentUser` (session context), `TransactionManager` (atomic operations), `AuditWriter` (audit trail for seeded data).
- **Existing migrations**: All `pettycash_*` tables up to Version010600.
- **Nextcloud platform**: `IConfig` (debug gate), `IUserManager`, `IUserSession`, `IDBConnection` (advisory locks, raw deletes for audit/command tables).
- **Environment**: `PETTYCASH_DEV_RESET_ALLOWED=1` environment variable (or equivalent marker) in development/test deployments.

## Explicit Exclusions

- **No production data deletion feature**: This capability is strictly for development and testing environments. It will never be exposed in production.
- **No web endpoint, public API, UI button, or remotely accessible mechanism**: Only OCC CLI commands.
- **No database schema changes**: All tables already exist; no migrations are added.
- **No additional, temporary, parallel, shadow, or backup databases**: Uses existing authorized application database only (OD-02).
- **No API contract changes**: The OCS API (`contracts/ocs-api.yaml`) is unchanged.
- **No new application roles or permissions**: Uses existing role assignments.
- **No financial rule changes**: Seeded data complies with existing validation; no rules are relaxed or tightened.
- **No backup creation, verification, or restoration functionality** (OD-01).
- **No automatic rollback of reset on seed failure**: The reset is idempotent; the empty state with zero balances is a valid recovery point. Manual re-execution of seed is the documented recovery.
- **No atomicity claim across database and filesystem**: The command uses best-effort ordering (database rows first, then files, or vice versa as appropriate) and reports partial failures honestly.
- **No evidence file backup/restore**: Evidence files are synthetic/test data; they are deleted and recreated. Production evidence is never touched because the command refuses to run in production.
- **No compensating movements or reversal transactions to achieve zero balances** (OD-03).

## Cross-Feature Traceability

| Requirement | Traces To | Notes |
|-------------|-----------|-------|
| FR-013-001–012 | Constitution Principle IV (audit integrity), AGENTS.md §7 (operational safety) | Reset must not orphan audit rows or evidence files |
| FR-013-006 | Constitution Principle II (preserve contracts), US2 | Reference data and financial account definitions preservation is explicit |
| FR-013-011 | OD-01, OD-03 | Zero financial balances, no backup requirement |
| FR-013-013–027 | US3, existing `DevSeedSheetsCommand` (T060) | Reuses application services, mirrors fixture pattern |
| FR-013-019, FR-013-032 | OD-04 | Zero financial movements from seeded drafts |
| FR-013-020 | Constitution Principle IV (authorization at trusted boundaries) | Purchaser selection respects existing permissions |
| FR-013-025 | Constitution Principle IV (server-side enforcement) | Seeded data exercises real invariants |
| FR-013-033–035 | Constitution Principle VII (explicit stop gates), AGENTS.md §7 | Environment gates are mandatory, not optional |
| FR-013-038–039 | US6, AGENTS.md §11 (documentation) | Operational guide is a required deliverable |

## Specification Quality Checklist

- [ ] No implementation details (languages, frameworks, APIs) — only user-facing behavior and data requirements
- [ ] Focused on user value and business needs
- [ ] Written for non-technical stakeholders
- [ ] All mandatory sections completed
- [ ] No [NEEDS CLARIFICATION] markers remain (all resolved in Clarifications section)
- [ ] Requirements are testable and unambiguous
- [ ] Success criteria are measurable
- [ ] Success criteria are technology-agnostic
- [ ] All acceptance scenarios are defined
- [ ] Edge cases are identified (concurrent execution, partial seed failure, missing prerequisites, zero-balance verification)
- [ ] Scope is clearly bounded (development/test only, no production, no schema changes, no API changes, no backup functionality, no additional databases)
- [ ] Dependencies and assumptions identified
- [ ] All functional requirements have clear acceptance criteria
- [ ] User scenarios cover primary flows (reset, seed, combined, dry-run, safety gates)
- [ ] Feature meets measurable outcomes defined in Success Criteria
- [ ] No implementation details leak into specification