# Data Model: Feature 014 — Native Nextcloud Administration Settings

**Feature**: 014-nextcloud-admin-settings
**Branch**: `feat/014-nextcloud-admin-settings`
**Date**: 2026-12-17
**Source**: `specs/014-nextcloud-admin-settings/spec.md` §4.10 Key Entities, §4 Requirements, D-014-01 through D-014-13

**Purpose**: Document entities, fields, relationships, validation rules, and state transitions for the seven administration sections and configuration overview. No database schema changes are authorized in this planning mission; existing tables/columns are reused. This document is a design artifact only.

---

## 1. Entities

### 1.1 Petty Cash administration entry

The single Nextcloud Administration Settings entry exposing the seven configuration sections.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| entryId | string | Yes | Stable, server-assigned | Native settings section identifier |
| label | string | Yes | Non-empty | Display label in Nextcloud Administration Settings |
| route | string | Yes | Existing route preserved | Destination within native settings host |
| sections | array[sectionId] | Yes | Exactly 7 | Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit |

**Relationships**: Contains 7 administration sections.

**Validation**: Exactly seven sections; no duplicates; each section addressable by internal navigation.

---

### 1.2 Administration section

One of: Overview, Cost Centers, Finance Managers, Expense Types, Currencies, Petty Cash Accounts, Configuration Audit.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| sectionId | string | Yes | One of 7 canonical values | Stable section identity |
| label | string | Yes | Non-empty | Human-readable section name |
| path | string | Yes | Internal navigation path | Used by workspace internal navigation |
| order | integer | Yes | 1–7 | Display order in section navigation |

**State**: Always active; sections are not deactivated (D-014-01, D-014-06).

---

### 1.3 Cost center

A configurable cost center with code, name, description, validity, and current manager/senior manager assignments.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| costCenterId | string | Yes | Stable, existing primary key | Administrative identity (not title-based) |
| code | string | Yes | Non-empty, unique among active | Purchaser-facing code |
| name | string | Yes | Non-empty | Display name |
| description | string | No | May be empty | Prepopulated on edit |
| validFrom | date | Yes | <= validTo | Validity window start |
| validTo | date | No | >= validFrom | Validity window end; null = open-ended |
| status | enum | Yes | active/inactive/expired/future-valid | Derived from validity window + active flag |
| active | boolean | Yes | — | Activation flag (deactivation, not deletion) |
| managerUserId | string | Yes | Nextcloud-valid user ID | One current Cost Center Manager |
| seniorManagerUserId | string | Yes | Nextcloud-valid user ID | One current Senior Manager |
| version | integer | Yes | Optimistic concurrency | Conflict on stale update |

**Lifecycle states**: active, inactive, expired, future-valid.
- active: validFrom <= today <= validTo (or validTo null), active = true
- inactive: active = false (regardless of validity)
- expired: validTo set and validTo < today
- future-valid: validFrom > today

**Validation**:
- Creation requires both manager and senior manager (FR-014-003, SC-014-003).
- Edit prepopulates all existing values (FR-014-028).
- Inactive/expired/future-valid not selectable in purchaser workflows (FR-014-031).
- No physical deletion (D-014-03, FR-014-026).
- No new persisted workflow statuses for presentation (FR-014-032).

**Relationships**: 0..* cost center manager assignments; 0..* senior manager assignments; referenced by purchaser workflows (read-only selector).

---

### 1.4 Cost center / senior manager assignment

A time-bounded assignment of a user to manage a cost center, with historical attribution preserved.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| assignmentId | string | Yes | Stable, existing primary key | Administrative identity |
| costCenterId | string | Yes | References cost center | Entity identity |
| userId | string | Yes | Nextcloud-valid user ID | Assigned manager |
| role | enum | Yes | manager / senior_manager | Assignment type |
| validFrom | date | Yes | — | Validity window start |
| validTo | date | No | >= validFrom | Validity window end; null = open-ended |
| status | enum | Yes | active/inactive/ended/future-valid | Derived |
| active | boolean | Yes | — | Activation flag |
| version | integer | Yes | Optimistic concurrency | Conflict on stale update |

**Validation**:
- Historical attribution preserved on reassignment (FR-014-033, SC-014-005).
- Reassignment does not change historical decision attribution (edge case).
- One current manager and one current senior manager where applicable (FR-014-024/025).

---

### 1.5 Finance manager assignment

A time-bounded assignment of a user as Finance Manager, with upsert/revocation semantics; stable identity; reactivate-in-place vs new-for-ended.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| financeAssignmentId | string | Yes | Stable, existing primary key | Administrative identity (D-014-10) |
| userId | string | Yes | Nextcloud-valid user ID | Finance Manager user |
| validFrom | date | Yes | — | Validity window start |
| validTo | date | No | >= validFrom | Validity window end; null = open-ended |
| status | enum | Yes | active/inactive/ended/future-valid | Derived |
| active | boolean | Yes | — | Activation flag |
| version | integer | Yes | Optimistic concurrency | Conflict on stale update |

**Lifecycle semantics (D-014-09)**:
- Inactive assignment whose validity still permits reactivation → reactivated by updating the same record.
- Ended assignment → preserved historically; reappointment creates a new assignment.
- Historical ended assignments NOT overwritten.
- Reappointment does NOT create unintended duplicate effective assignments.
- Historical transaction decisions and actor attribution unchanged.
- Existing shared Finance review queue preserved (D-014-09, FR-014-046).

**Future-assignment semantics (D-014-10)**:
- Administrative modification targets exact assignment by stable existing identity (FR-014-073).
- Editing a future assignment does NOT modify the currently effective assignment (FR-014-074).
- Editing does NOT create unintended duplicates (FR-014-075).
- Future assignment does NOT grant effective Finance Manager permissions before validity begins (FR-014-076).
- Required change explanations preserved (FR-014-043).

**Validation**:
- No cost-center-specific, currency-specific, or purchaser-specific Finance Managers (FR-014-047).
- No approval limits, custom roles, custom permission definitions (FR-014-048).
- Nextcloud-compatible user selection (FR-014-049, D-014-02).

**Relationships**: Referenced by Finance review queue; historical transaction decisions reference actor attribution.

---

### 1.6 Expense type

A purchaser-facing expense type with a stable existing identity, title (immutable after creation), description, evidence requirement, and active/inactive status.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| expenseTypeId | string | Yes | Stable, existing primary key | Administrative identity (not title-based) |
| title | string | Yes | Non-empty, immutable after creation | Display title |
| description | string | No | May be empty | — |
| evidenceRequired | boolean | Yes | — | Whether specific evidence required |
| active | boolean | Yes | — | Activation flag (deactivation, not deletion) |
| version | integer | Yes | Optimistic concurrency | Conflict on stale update |

**Validation (D-014-11)**:
- Titles immutable after creation (FR-014-059).
- Permitted title reuse after earlier type with same title becomes inactive (FR-014-059).
- Reactivation refused when another active type already holds same title under canonical title-comparison rules (FR-014-059).
- Editing/activation affects only the selected record (FR-014-053/054).
- Historical transaction associations unchanged (FR-014-057).
- Historical audit records lacking unambiguous entity identity not assigned to expense type by inference (FR-014-060).
- Inactive types visible to administrators but unavailable for new purchaser selections (FR-014-060).
- No expense type identifier changes or renaming semantics without separate approval (FR-014-059).
- Receipt validation and correction/resubmission rules preserved (FR-014-058).

**Relationships**: Referenced by purchaser expense type selector (read-only for active); historical transactions reference expenseTypeId.

---

### 1.7 Currency

A currency with code (immutable), name, decimal precision, and active/inactive status; default rial protections apply.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| currencyCode | string | Yes | Immutable after creation; ISO 4217 | Administrative identity |
| name | string | Yes | Non-empty | Display name |
| minorUnit | integer | Yes | 0–4 | Decimal precision |
| active | boolean | Yes | — | Activation flag |
| isDefaultIRR | boolean | Yes | Derived (code == 'IRR') | Default Iranian Rial flag |
| version | integer | Yes | Optimistic concurrency | Conflict on stale update |

**Validation (D-014-12)**:
- Currency code immutable after creation (FR-014-067, FR-014-077).
- Default IRR currency code immutable (FR-014-077).
- Default IRR decimal precision remains zero (minorUnit == 0) (FR-014-078).
- Default IRR currency definition cannot be deactivated (server-authoritative) (FR-014-078).
- Decimal precision NOT changeable when recorded financial amounts would be affected (FR-014-069).
- No exchange rates, currency conversion, cross-currency monetary aggregation (FR-014-070).
- Required change explanation for creation and actual changes (FR-014-071, D-014-08).
- Atomic mutation + audit recording; if audit fails, mutation not finalized (FR-014-071, SC-014-022).

**Account-level distinction (D-014-12)**:
- Currency-level default IRR protection does NOT apply to individual rial accounts.
- Authorized administrators may deactivate individual rial accounts per existing canonical rules (FR-014-068).
- Authorized administrators may reactivate eligible existing rial accounts (FR-014-068).
- Account identity, movements, balances, history preserved (FR-014-068).
- No direct balance editing or physical account deletion (D-014-12).

**Relationships**: Referenced by accounts (currency-specific), transactions (sheet currency), expense types (no direct link).

---

### 1.8 Petty cash account

A holder- and currency-specific account with identity, status, authorized balance, and authorized ledger; one per user-and-currency.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| accountId | string | Yes | Stable, existing primary key | Administrative identity |
| holderUserId | string | Yes | Nextcloud-valid user ID | Account holder |
| currencyCode | string | Yes | References currency | Account currency |
| status | enum | Yes | active/inactive | Activation flag |
| authorizedBalance | decimal | Yes | Currency minor units | Authoritative balance |
| authorizedLedger | array[movement] | Yes | Read-only history | Ledger entries |
| version | integer | Yes | Optimistic concurrency | Conflict on stale update |

**Validation**:
- One account per holder and currency (FR-014-088).
- Existing provisioning rules preserved (FR-014-088).
- Inactive default-account protections preserved (FR-014-088).
- Financial posting and settlement behavior preserved (FR-014-089).
- Exact monetary precision preserved (FR-014-089).
- Historical movements preserved (FR-014-089).
- Concurrency/idempotency safeguards preserved (FR-014-089).
- No direct balance editing (FR-014-091).
- Financial movements not deleted (FR-014-092).
- Balances NOT calculated from filtered/paginated ledger (FR-014-093).
- Balances NOT aggregated across currencies (FR-014-094).
- Personal-account ownership boundary not weakened (FR-014-095).
- Account creation and funding separate operations (FR-014-090).
- Nextcloud-compatible user selection for holder selection (FR-014-096, D-014-02).

**Relationships**: Holder directory (administrator-scoped); currency-specific cards; ledger reads; funding navigation (to main app).

---

### 1.9 Configuration audit record

A read-only record of an authorized configuration change.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| auditId | string | Yes | Stable, server-assigned | Record identity |
| timestamp | datetime | Yes | Server-generated | — |
| actorIdentity | string | Yes | Nextcloud user ID | Actor |
| entityType | string | Yes | cost_center / finance_assignment / expense_type / currency / account / ... | Entity type |
| entityIdentity | string | Yes | Stable entity ID | Entity identity |
| operation | string | Yes | create / update / activate / deactivate / ... | Operation |
| explanation | string | No | Non-empty when required | Change explanation (D-014-08) |
| previousValue | JSON | No | Shown only where available | Honest unavailable if missing |
| newValue | JSON | No | Shown only where available | Honest unavailable if missing |

**Validation (D-014-05, FR-014-100–110)**:
- Reuses `ConfigurationAuditService::record()`; no competing subsystem.
- Distinction between configuration audit and transaction audit preserved.
- Existing audit visibility and retention requirements preserved.
- Previous/new values/explanations shown only where authoritative records provide them.
- Missing historical information shown as honestly unavailable (not fabricated).
- Historical events NOT reconstructed or invented.
- No sensitive unrelated audit payloads or technical logs exposed.
- Audit export out of initial scope unless separately approved.

**Relationships**: Covers cost centers, cost center/senior manager assignments, finance assignments, expense types, currencies, petty cash account creation/lifecycle changes, other applicable configuration events.

---

### 1.10 Change explanation

A required, non-fabricated explanation accompanying a sensitive configuration change.

| Field | Type | Required | Validation | Notes |
|-------|------|----------|------------|-------|
| explanation | string | Yes (for sensitive changes) | Non-empty, not whitespace-only | Meaningful explanation |
| fabricated | boolean | Derived | Must be false | Change explanations not fabricated (FR-014-072) |

**Validation**: Whitespace-only explanations invalid (FR-014-071); server-authoritative validation (FR-014-071); not fabricated (FR-014-072).

---

## 2. State Transitions

### 2.1 Cost center lifecycle

```
created(active) --> edited(active)
     |                    |
     v                    v
deactivated(inactive) <-- reactivated(active)
     |
     v
expired (derived from validTo)
future-valid (derived from validFrom > today)
```

- Deactivation is not deletion (D-014-03).
- Reactivation preserves the same record (D-014-03).
- Expired/future-valid are derived statuses, not separate persisted statuses (FR-014-032).

### 2.2 Finance assignment lifecycle

```
created(active) --> edited(active, future-valid)
     |                    |
     v                    v
revoked(ended) --> reappointed(new assignment)
     |
     v
inactive-but-valid --> reactivated(same record, active)
     |
     v
expired (derived from validTo)
```

- Ended assignments preserved historically; reappointment creates new assignment (D-014-09).
- Inactive-but-valid reactivated by updating same record (D-014-09).
- Future assignments edited by stable ID; do not affect effective assignment (D-014-10).

### 2.3 Expense type lifecycle

```
created(active) --> edited(active, title immutable)
     |
     v
deactivated(inactive) --> reactivated(active, if no title collision)
     |
     v
inactive (visible to admins, not purchaser-selectable)
```

- Reactivation refused when another active type holds same title (D-014-11).
- Title immutable (D-014-11).

### 2.4 Currency lifecycle

```
created(active) --> edited(active, code immutable)
     |
     v
deactivated(inactive) --default IRR: prohibited-->
     |
     v
inactive (visible to admins)
```

- Default IRR cannot be deactivated (D-014-12).
- Precision not changeable when amounts exist (FR-014-069).
- Individual rial accounts: deactivate/reactivate per canonical rules (D-014-12).

### 2.5 Account lifecycle

```
created(active, zero balance) --> activated(active)
     |
     v
deactivated(inactive) --> reactivated(active, eligible)
     |
     v
inactive (movements preserved, no balance editing)
```

- One account per holder and currency.
- Deactivation not deletion; movements preserved.
- No direct balance editing (D-014-03).

---

## 3. Concurrency and Atomicity

### Entity-specific concurrency (confirmed from source inspection)

| Entity | Stable identifier | Persisted lock_version | Concurrency control | Conflict behavior |
|--------|------------------|----------------------|---------------------|-------------------|
| Cost center | `publicId` / `id` | Yes (`pettycash_cost_centers.lock_version`) | Optimistic: `lock_version` in WHERE clause + `expectedVersion` param | 409 `ConfigurationConflict::staleVersion` on mismatch |
| Expense type | `publicId` / `id` | Yes (`pettycash_expense_types.lock_version`) | Optimistic: `lock_version` in WHERE clause | 409 on stale `lock_version` |
| Currency | `code` (identity) | Yes (`pettycash_currencies.lock_version`) | Optimistic: `lock_version` in WHERE clause + `expectedVersion` param | 409 `ConfigurationConflict::staleVersion` on mismatch |
| Petty cash account | `publicId` / `id` | Yes (`pettycash_accounts.lock_version`) | `SharedAdvisoryLock` + `lockVersion`/`expectedVersion` | 409 `StaleAccountVersion` on mismatch |
| Role assignment / finance assignment | `publicId` / `id` | **No** (`pettycash_role_assignments` has no `lock_version` column) | None via version; guarded by unique `public_id` and assignment rules | Not version-based |

**Important**: Domain objects (`CostCenter`, `ExpenseType`, `Currency`, `RoleAssignment`, `Account`) all declare `public int $lockVersion = 0`, but `DbRoleAssignmentRepository` explicitly documents that `pettycash_role_assignments` has no `lock_version` column — every role-assignment write that touched it failed with "Unknown column 'lock_version'". Do not prescribe persisted `lock_version` for role assignments or finance assignments.

**Finance assignment concurrency strategy (D-014-09, D-014-10)**: Existing `FinanceAssignmentService` does NOT require `expectedVersion`. For stable-identity future-assignment editing, use a bounded strategy:
1. **Assignment selection**: target by existing `publicId`/stable ID (D-014-10, FR-014-073).
2. **Validity overlap protection**: re-read the target row inside the mutation; reject edits that would create an overlap with the currently effective assignment for the same user (D-014-10, FR-014-074).
3. **Duplicate-effective-assignment prevention**: before committing a reactivation/reappointment, verify no other active/in-window assignment exists for the same user (D-014-09, FR-014-075).
4. **No schema change**: do not add `lock_version` to `pettycash_role_assignments`; rely on unique public ID and application-level overlap checks.

### Atomic configuration audit (confirmed existing mechanism)

`ConfigurationAuditService::record()` runs the mutation **and** the audit append inside a single `TransactionManager::transactional()` call (mutation first, then audit append). If audit recording throws, the transaction rolls back and the configuration change is not committed unrecorded (FR-014-071, SC-014-022, D-014-08). `NextcloudTransactionManager` implements `beginTransaction()`, `commit()`, `rollback()`, and exception propagation over `OCP\IDBConnection`. Currency mutations pass the validated non-empty change explanation into `ConfigurationAuditService::record()` via the `$changeReason` parameter. Rollback on audit failure is preserved by the existing transactional wrapper. No audit-first compensation strategy is introduced as a substitute for atomicity.

**No schema changes authorized.** Existing tables/columns are reused. Stable identities use existing primary keys. If a schema change is later deemed genuinely required, the exact reason, alternatives, and owner decision must be identified; no assumption of approval.

---

## 4. No Schema Changes

No database schema changes or migrations are authorized in this planning mission. Existing tables/columns are reused. Stable identities use existing primary keys. If a schema change is later deemed genuinely required, the exact reason, alternatives, and owner decision must be identified; no assumption of approval.
