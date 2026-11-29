# Data Model: Feature 011 Finance Holder Settlement

**Feature**: 011-finance-holder-settlement  
**Status**: Technical design documentation only. No schema, migration, or application change implemented.  
**Relationship**: Extends `specs/001-pettycash-v1-core/data-model.md`; existing tables and constraints unchanged unless explicitly marked PROPOSED.

---

## Scope principle

No historical financial record is rewritten, consolidated, deleted, or retroactively replaced (D2, D4 FR-011-011). Feature 011 introduces a new settlement PATH for sheets in aggregate mode and a new aggregate movement ROW; it does not alter existing legacy rows.

## Entities (aggregate view)

| Entity | Role in Feature 011 |
|--------|---------------------|
| Expense Sheet | Grouping of transactions; settlement mode is derived per sheet (R1). Terminal only when every transaction is terminal. |
| Expense Transaction | Smallest decision unit; carries `final_outcome` (APPROVED/REJECTED) at terminal state. |
| Transaction Revision | Immutable business-data version; `amount_minor` feeds the aggregate approved total. |
| Workflow Decision | Immutable stage opinion; the FINAL finance decision triggers aggregate settlement. |
| Petty-Cash Account | Currency-specific balance; the aggregate movement debits the sheet's currency account. |
| Account Movement | NEW: one aggregate CONSUMPTION row per aggregate-mode settled sheet (amount = sum of approved). Legacy rows unchanged. |
| Transaction Audit Event | Append-only; records settlement events and the aggregate movement. |

## Settlement mode derivation (R1)

Mode is a derived function of existing data, computed at decision time:

```
settlement_mode(sheet) =
  AGGREGATE  if no CONSUMPTION movement exists whose source_revision_id
              resolves (revision → transaction → sheet) to any transaction of the sheet
  LEGACY     otherwise
```

No new sheet column is required. A `settlement_mode` column on `pettycash_sheets` is a documented owner option only (see PROPOSED schema below).

## Aggregate movement (new row type)

One authoritative `AccountMovement` of type `CONSUMPTION` is created per aggregate-mode sheet once every transaction is terminal:

| Source of value | Aggregate movement field |
|-----------------|--------------------------|
| `id` / `public_id` | New UUID (existing `Uuid::random()`) |
| `account_id` | The sheet's currency account (surrogate `pettycash_accounts.id`) |
| `movement_type` | `CONSUMPTION` |
| `amount_minor` | Sum of `amount_minor` of active revisions for transactions with `final_outcome = APPROVED` (positive minor units) |
| `balance_after_minor` | Account balance after subtracting `amount_minor` (exact, currency-isolated) |
| `description` | Sheet title + localized aggregate-settlement label |
| `source_revision_id` | The FINAL (triggering) decision's revision public id |
| `source_decision_id` | The FINAL (triggering) decision's public id |
| `command_id` | The final decision's command id (idempotent replay key) |
| `occurred_at` | UTC now |
| `sheet_public_id` | PROPOSED: sheet's public UUID (see PROPOSED schema below) |

If the approved total is 0 (fully rejected sheet), NO movement is created and no balance effect occurs (D1, FR-011-004).

## Aggregate movement provenance invariants (A02)

The aggregate movement's provenance is split into three distinct roles that must never be conflated:

| Provenance role | Field | Meaning | Constraints |
|-----------------|-------|---------|-------------|
| Authoritative source sheet | `sheet_public_id` | The Cost Sheet the aggregate movement settles. | Populated for every aggregate movement; NULL for legacy per-transaction movements and recharge rows (A02). |
| Contributing approved set | Derived, not stored | Every transaction revision of the sheet with `final_outcome = APPROVED` and its authorizing `WorkflowDecision`, resolved server-side from immutable sheet/transaction/revision/decision records. | Stable, authoritative, complete, and sufficient to reproduce the exact posted amount (sum of approved revisions). No synthetic representative revision or decision is fabricated. |
| Settlement-trigger decision | `source_revision_id`/`source_decision_id` | The actual final decision (APPROVE or REJECT) whose processing made the last transaction terminal and therefore triggered settlement. | Identifies the actor whose decision closed the sheet. A final rejection is the **trigger**, not the **authorization**: a rejecting officer contributes no approved amount and acquires no charged-account eligibility from the rejection alone (A04). |

**Domain invariants**:
- The aggregate movement is authorized by the contributing approved set (the approved transactions' decisions), not by any single transaction or decision.
- The final rejection is never represented as authorization for the aggregate expense; it is recorded solely as the settlement-trigger event.
- Completed-sheet detail must not attribute the aggregate expense to a rejected transaction, must not duplicate the aggregate amount across transaction rows, and must not report an incorrect posting count (one movement per settled sheet).
- The set is complete: every approved transaction revision contributing to the amount is reachable through the sheet's transaction set; no approved amount is omitted and no rejected amount is included.
- The set is sufficient: `SUM(amount_minor)` over the contributing approved revisions equals `amount_minor` on the aggregate movement exactly, in minor units, with currency isolation.

**Affected consumers and contract changes**:
- `FinanceLedgerService::ledgerRow()` and `FinanceRead::ledgerContextFor()` resolve each movement's sheet via the revision→transaction→sheet chain (legacy and aggregate alike). The `sheet_public_id` column (P1) provides direct sheet linkage as an optimization, not as a replacement for the revision chain.
- `CompletedSheetHistoryService` posts the aggregate movement once per settled sheet (`postedAmount` = approved total, `postingCount` = 1; fully rejected → 0/0). It must not iterate transaction rows to re-derive a per-transaction expense.
- `specs/011-finance-holder-settlement/contract-changes.md` documents the additive `irrBalance` field only; no contract change is required for aggregate provenance because `source_revision_id`/`source_decision_id` semantics are preserved unchanged (they remain the triggering decision, per `AccountMovement::__construct` documentation).

**Historical movements**: legacy per-transaction movements retain their existing `source_revision_id`/`source_decision_id` semantics unchanged (they name the per-transaction source and authorizing decision). The aggregate-mode reinterpretation above applies only to newly created aggregate movements.


The following additive, forward-safe schema changes are proposed to support explicit sheet linkage and holder-directory IRR balance. None is implemented in this batch; each requires a separately authorized migration.

### P1 — `pettycash_account_movements`: add `sheet_public_id` (nullable UUID, indexed)

| Field | Type | Nullable | Default | Rules |
|-------|------|----------|---------|-------|
| `sheet_public_id` | UUID (CHAR(36)) | YES | NULL | For aggregate movements: the source sheet's public UUID (authoritative sheet identity). NULL for legacy per-transaction movements and recharge rows (unchanged rows keep NULL). Indexed for sheet→movement lookups. |

**Authoritative sheet identity**: `sheet_public_id` references the Cost Sheet's public UUID (the same value projected as `sheet.id`/`sheet.reference` in ledger rows and `sheetPublicId` in completed-sheet history). It is the direct sheet linkage for aggregate movements, complementing (not replacing) the revision→transaction→sheet provenance chain (`source_revision_id` → `pettycash_transaction_revisions.public_id` → transaction → sheet).

**Compatibility with historical movements**: the column is additive and nullable; no backfill, no default, no row rewrite. Existing legacy consumption movements and recharge rows keep `sheet_public_id = NULL`. Historical movement identifiers, timestamps, amounts, and `balance_after_minor` are preserved unchanged.

**Existing revision and decision provenance**: `source_revision_id` (transaction revision public UUID) and `source_decision_id` (finance decision public UUID) remain required for consumption movements and unchanged in semantics for legacy rows. For aggregate movements they name the settlement-trigger decision (the final APPROVE or REJECT), while `sheet_public_id` names the sheet. The contributing approved set is derivable server-side from the sheet's transaction set (see provenance invariants above); no existing consumer is required to read `sheet_public_id`.

**Migration and rollback strategy**:
- Forward: `ALTER TABLE pettycash_account_movements ADD COLUMN sheet_public_id CHAR(36) NULL ... ; ADD INDEX idx_pettycash_account_movements_sheet_public_id (sheet_public_id);`
- Rollback: `ALTER TABLE pettycash_account_movements DROP INDEX idx_pettycash_account_movements_sheet_public_id, DROP COLUMN sheet_public_id;` — restores the pre-Feature-011 schema exactly; no data loss because the column is newly added and contains no application data until populated by implementation.
- No application data migration is required for the column itself; population of `sheet_public_id` occurs at write time only for new aggregate movements (T009 implementation scope).
- Migration-file implementation, isolated migration testing, and migration execution are three separate owner-gated steps; none is performed in this documentation batch.

**Indexing requirements**: a non-unique B-tree index on `sheet_public_id` for efficient sheet→movement lookups. The index does **not** enforce uniqueness (see T004); duplicate-prevention is provided by `command_id`/`source_revision_id` uniqueness plus settlement-mode gating, not by `sheet_public_id`.

**Compatibility with declared database targets**: `CHAR(36)` UUID storage, nullable, and a non-unique index are supported identically by MySQL, MariaDB, PostgreSQL, and SQLite. No target-specific data type, default, or backfill is required.

**Owner-gated**: migration-file implementation, isolated migration testing, and migration execution against the existing application environment are each separately authorized; none is approved or performed in this batch. If owners prefer zero new columns, fall back to the existing `source_revision_id → sheet` chain for sheet linkage and mark explicit `sheet_public_id` as post-V1.


The IRR balance for the holder directory is derived from existing `pettycash_accounts.balance_minor` where `currency = IRR` and `user_uid = holder`, reconciled against the latest movement's `balance_after_minor`. No schema change; this is a read-model projection (see contract-changes.md P2).

**Owner-approved**: P1 is an approved schema change (unique nullable `sheet_public_id`, implemented as migration `Version010600Date20261129000000`). Migration execution against the existing environment remains separately owner-gated; no backfill, no `settlement_mode` column.

## Duplicate-prevention guarantees (T004)

### Uniqueness is not equivalent to sheet-level uniqueness

The existing unique constraints (`pettycash_account_movements.public_id`, `command_id`, consumption `source_revision_id`) do **not** provide sheet-level uniqueness:
- `command_id` prevents replay of the same command, but a duplicate settlement attempt under a *different* command ID is not blocked by `command_id`.
- `source_revision_id` prevents double-consumption of a single revision, but an aggregate movement names only the final decision's revision; it does not bound the number of aggregate movements per sheet.
- Neither constraint prevents two aggregate movements for the same sheet under two different command IDs.

A sheet-level guarantee must come from settlement-mode discrimination plus the unique constraints acting together, not from any single column.

### Settlement-mode discrimination (A01)

Mode is determined at decision time using authoritative recorded movement provenance and sheet lifecycle state, within the transaction + row-lock boundary (T005):

1. **Previously completed / historical sheet** (all transactions terminal, sheet `COMPLETED` or `COMPLETED_WITH_REJECTIONS`): no new settlement; the sheet is outside the mode determination.
2. **Already-recorded aggregate sheet-level movement** (an aggregate `CONSUMPTION` movement carrying this sheet's `sheet_public_id` exists): the sheet has already settled in aggregate mode; no further movement. This state is reachable only after terminal completion, so it coincides with state 1 in practice; the check defends against inconsistent partial states.
3. **Existing legacy transaction-level expense movements** (a legacy per-transaction `CONSUMPTION` movement whose `source_revision_id` resolves to any transaction of the sheet, and which does NOT carry this sheet's `sheet_public_id` as an aggregate movement): LEGACY mode; continue per-transaction settlement via Feature 001 FR-040 / Feature 008 FR-008-026.
4. **Unsettled aggregate-mode sheet** (no consumption movement for any transaction of the sheet): AGGREGATE mode; create exactly one aggregate movement at terminal completion.

Distinguishing legacy from aggregate at the row level:
- **Aggregate movement**: `sheet_public_id` set to the sheet's public UUID; `source_revision_id`/`source_decision_id` name the settlement-trigger decision (final APPROVE or REJECT).
- **Legacy movement**: `sheet_public_id = NULL`; `source_revision_id`/`source_decision_id` name the per-transaction source revision and authorizing decision.

Do not treat the mere existence of any consumption movement as unconditional legacy mode (M1): the presence of an aggregate movement carrying this sheet's `sheet_public_id` indicates aggregate settlement already occurred, not legacy per-transaction settlement.

### Duplicate settlement under different command IDs

A duplicate settlement attempt using a different command ID is prevented by:
- Settlement-mode gating: once the sheet is terminal, all transactions are decided, so `refuseIfAlreadyDecided()` blocks any further decision on the sheet's transactions (FR-085).
- Row locks (sheet → transaction → revision → account) serialize concurrent terminal decisions within one transaction; only the decision making the last transaction terminal creates the movement.
- Idempotency (`command_id`) prevents replay of the same command.

The `sheet_public_id` unique constraint (assessed below) is a secondary defensive backstop, not the primary mechanism.

### Assessment: unique nullable `sheet_public_id` constraint

A unique, nullable `sheet_public_id` index (only aggregate movements populate the field) was assessed as a defensive backstop for "exactly one aggregate movement per eligible sheet":

| Target | Multiple NULLs under unique? | Non-NULL uniqueness per sheet | Suitable? |
|--------|------------------------------|-------------------------------|-----------|
| MySQL | Yes (NULLs distinct) | Yes | Yes |
| MariaDB | Yes (NULLs distinct) | Yes | Yes |
| PostgreSQL | Yes (NULLs distinct) | Yes | Yes |
| SQLite | Yes (NULLs distinct) | Yes | Yes |

**Compatibility**: historical rows (`sheet_public_id = NULL`) and recharge rows (`sheet_public_id = NULL`) do not collide under uniqueness because multiple NULLs are permitted on all four targets. Legacy per-transaction movements keep NULL. No existing row is affected.

**Recommendation (owner-approved)**: adopted as a defensive backstop. The primary guarantee remains settlement-mode gating + row locks + idempotency; the unique nullable `sheet_public_id` index (`pettycash_account_movements_sheet_uniq`) is the secondary defensive backstop and is implemented as migration `Version010600Date20261129000000`. It does not by itself prevent duplicates under different command IDs (those are prevented by terminal gating).

**Approved design**:
```
ALTER TABLE pettycash_account_movements
  ADD COLUMN sheet_public_id CHAR(36) NULL,
  ADD CONSTRAINT pettycash_account_movements_sheet_uniq UNIQUE (sheet_public_id);
```
with `sheet_public_id` nullable (P1). Migration-file implementation and isolated migration testing are complete (T052/T055); migration execution against the existing application environment remains owner-gated.

### Summary of duplicate-prevention layering
| Layer | Mechanism | Prevents |
|-------|-----------|----------|
| Settlement-mode gating | Terminal-outcome check within lock boundary | Second settlement of an already-terminal sheet |
| Row locks | sheet → transaction → revision → account | Concurrent terminal decisions producing two movements |
| Idempotency (`command_id`) | `IdempotencyService::execute` + unique index | Replay of the same command |
| `source_revision_id` uniqueness | Unique index on consumption | Double-consumption of one revision |
| `sheet_public_id` unique index | Owner-gated proposal only | Defensive backstop: two aggregate movements for one sheet under different command IDs |

## Constraints preserved (unchanged)

- Unique `pettycash_account_movements.public_id` and `command_id` (idempotency key for the aggregate movement = final decision command id).
- Unique consumption `source_revision_id` (a revision cannot consume twice). The aggregate movement's `source_revision_id` = the final decision's revision; this revision is consumed exactly once by the aggregate movement.
- `AccountMovement` validation: consumption requires non-null `source_revision_id` and `source_decision_id`; both are set for aggregate movements.
- Account balance may be negative (owed-to-holder semantics preserved); exact minor-unit arithmetic; currency isolation (no cross-currency aggregation).
- `lock_version` optimistic concurrency on account and sheet; first-write-wins per FR-085.

## State transitions (sheet)

| From | To | Condition |
|------|----|-----------|
| any non-terminal | `COMPLETED` | All transactions terminal, at least one approved, aggregate movement posted (aggregate mode) OR per-transaction postings complete (legacy mode) |
| any non-terminal | `COMPLETED_WITH_REJECTIONS` | All transactions terminal, zero approved (fully rejected); no movement posted |
| terminal | terminal | No further transition (terminal transactions never reopen) |

Sheet completion is part of the same atomic unit as the final decision and the aggregate movement (D4 FR-011-009).
