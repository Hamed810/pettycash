# Phase 1 Data Model: Returned Transaction Management and Re-review

**Feature:** 012-returned-transaction-management | **Date:** 2026-12-06 | **Plan:** [plan.md](./plan.md) | **Research:** [research.md](./research.md)

This document extracts the entities from spec §4.6, their fields, relationships, validation rules, and state transitions, and maps them to the existing persistence and read-model projections. It introduces **no schema change**; the only additive data properties are the owner-approved optional `Decision.revisionId` / `AuditEvent.revisionId` (research D4) and the owner-approved optional `sheetTitle` on the existing `GET /returns` response (research D5). These are projection/response additions, not stored-data or schema changes.

## 1. Entities (from spec §4.6)

### 1.1 Returned Transaction
- **Definition:** a transaction in the `AWAITING_PURCHASER_CORRECTION` state returned by a review stage; the unit corrected and resubmitted through the existing correction experience, identified at sheet level in the purchaser Sheets list (US1, revised 2026-12-08).
- **Fields (read):** `id` (uuid), `sheetId` (uuid), `activeRevision` (`Revision`), `stage` (`TransactionStage`), `status` (`TransactionStatus` = `AWAITING_PURCHASER_CORRECTION`), `finalOutcome`, `latestDecision?` (`Decision` — the RETURN), `evidenceCount`, `evidenceRequired`, `version`.
- **Relationships:** belongs to one Owning Sheet; has one active Transaction Revision; has many Review Decisions; has many Evidence.
- **Validation:** server-authoritative capabilities only; `Correct` offered only when `allowedActions.canCorrect === true` and status is awaiting-correction (FR-012-009, FR-005-041).
- **State:** `AWAITING_PURCHASER_CORRECTION` (a correction draft may exist but does not change lifecycle; resubmission transitions back to `AWAITING_COST_CENTER_REVIEW`).

### 1.2 Owning Sheet (Cost Sheet)
- **Definition:** the sheet grouping the transaction; provides identity/title; status and settlement derived from transactions.
- **Fields (read):** `id` (uuid), `title`, `ownerId`, `ownerDisplayName`, `currency`, `status` (`SheetStatus`), `submittedTotalMinor`/`submittedTotal`, `submittedAt`, `version`.
- **Relationships:** has many Returned Transactions.
- **Validation:** sheet state read independently of transaction state (FR-012-013); sheet in `CORRECTION` still permits correction when the server authorizes it; edit/delete not offered (Edge Cases).
- **Note (D5):** the existing `GET /returns` response carries the owner-approved optional `sheetTitle` (Option A, 2026-12-07), populated from the authoritative cost-sheet title; it is optional and not in any `required` list (research D5).

### 1.3 Correction Draft (working revision)
- **Definition:** the purchaser's persisted but unsubmitted correction; labelled the working correction, not an official revision until resubmitted.
- **Fields (read/write):** the editable transaction fields the server permits on the active returned revision (`expenseDate`, `amountMinor`, `description?`, `costCenterId?`, `expenseTypeId?`); evidence add/remove.
- **Relationships:** applies to one Returned Transaction; becomes a new Transaction Revision only on resubmission.
- **Validation:** save (PATCH) never requires evidence; resubmit applies the conditional receipt rule (FR-091/FR-012-023/024); no field merge on `409` (FR-012-025/026).
- **State:** working (unsubmitted) → discarded or superseded by resubmission; never presented as a prior official revision (FR-012-023) and never shown to unauthorized reviewers (FR-012-030/068).

### 1.4 Transaction Revision
- **Definition:** an immutable version of a transaction; exactly one active; prior revisions viewable; superseded revisions not counted as separate transactions.
- **Fields (read):** `id` (uuid), `number` (int ≥ 1), `expenseDate`, `amount` (`Money`), `description?`, `costCenter` (`EntitySnapshot`), `expenseType` (`EntitySnapshot`), `createdBy`, `createdAt`, `activatedAt?` (datetime — authoritative submission/resubmission timestamp, recorded when the revision is activated via `activate()`; null when unavailable for legacy records), `active` (bool).
- **Relationships:** belongs to one Returned Transaction; has many Evidence (via `Evidence.revisionId`); decisions associate via `Decision.revisionId` (approved, pending).
- **Validation:** `number > 1` ⇒ corrected/resubmitted (research D2); `active` marks the current revision; read-only (FR-012-067).
- **State:** active ↔ superseded (a resubmission creates a new active revision; the prior becomes superseded, never deleted).

### 1.5 Review Decision
- **Definition:** an APPROVE, REJECT, or RETURN recorded at a stage and linked to a revision; effective only for the active revision and stage; a superseded-revision decision is history.
- **Fields (read):** `id` (uuid), `stage` (`COST_CENTER`/`SENIOR`/`FINANCE`), `decision` (`APPROVE`/`REJECT`/`RETURN`), `explanation?` (return reason), `actor` (`ActorSnapshot{userId,displayName,role}` — historical identity/role), `decidedAt`; **additive (approved, pending):** `revisionId?` (uuid).
- **Relationships:** belongs to one Transaction Revision (via `revisionId`); recorded by one actor.
- **Validation:** historical actor identity/role survive account disablement/deletion; read-only; never presented as effective for the active revision when superseded (FR-012-046).
- **State:** immutable/append-only.

### 1.6 Return Event
- **Definition:** the act of returning a transaction, carrying reason, returning reviewer identity, returning stage, timestamp.
- **Fields (read):** carried by the RETURN `Decision` (`stage`, `actor`, `explanation`, `decidedAt`) and the `TRANSACTION_RETURNED` `AuditEvent`; returned revision via `Decision.revisionId` (approved, pending).
- **Relationships:** one Return Event per return; many across multiple correction cycles.
- **Validation:** presented to the extent authorized; returning stage MAY remain visible under restricted access while identity/role/reason/timestamp/revision each independently remain unavailable (FR-012-066, Clarifications 2026-12-07).
- **State:** historical, read-only.

### 1.7 Review Stage
- **Definition:** Cost Center, Senior, or Finance; determines sequence, eligibility, and the reviewer role that acts.
- **Fields (read):** enum `TransactionStage`/`Decision.stage`.
- **Validation:** sequence Cost Center → Senior → Finance; a corrected transaction restarts at Cost Center (FR-049); stage-specific eligibility preserved (FR-012-047).
- **State:** fixed vocabulary.

### 1.8 Evidence / Attachment
- **Definition:** a receipt or supporting file attached to a revision, with active/inactive lifecycle, inline-safe preview eligibility, and audit history.
- **Fields (read):** `id` (uuid), `transactionId` (uuid), `revisionId` (uuid), `name`, `mediaType`, `sizeBytes`, `active`, `uploadedBy`, `uploadedAt`, `deactivatedAt?`, `deactivationReason?`.
- **Relationships:** belongs to one Transaction Revision; belongs to one Returned Transaction.
- **Validation:** inline-safe preview only for authorized safe media types (images, PDF, plain text; SVG never inline); non-safe types download-only; no deletion/rewrite of stored evidence (FR-012-022, FR-060).
- **State:** active → inactive (deactivated, retained); draft evidence may be deleted.

## 2. Read-model projections (no schema change)

### 2.1 Returns queue item (`GET /returns` → `TransactionSummary[]`) [SUPERSEDED]

> **Superseded (2026-12-08):** The standalone purchaser Returns Queue is removed from scope. `GET /returns` and its `TransactionSummary` response are retained as shared backend functionality (no frontend page consumes them exclusively). The owner-approved optional `sheetTitle` on `GET /returns` (D5) was implemented and verified in Batch 02 and remains available on the endpoint as shared backend functionality.

- Carries `id`, `sheetId`, `activeRevision`, `stage`, `status`, `finalOutcome`, `latestDecision?` (RETURN), `evidenceCount`, `evidenceRequired`, `version`.
- Return context (stage/reviewer/reason/time) read from `latestDecision` (D1). Corrected indicator from `activeRevision.number` (D2). Owning sheet title from the approved optional `sheetTitle` (D5).

### 2.2 Manager/Senior/Finance per-sheet review item
- `ManagerSheetReview` / `SeniorManagerSheetReview` / `FinanceSheetReview` carry `sheet`, `progress`, `correctedAwaitingDecisionCount` (B01), and `transactions[]`.
- Per-transaction return context from `managerDecision` / `seniorDecision` / `latestDecision`; eligibility from `managerState` / `seniorState` / `financeStatus` + `allowedActions` (D3).

### 2.3 Transaction detail (`GET /transactions/{id}` → `TransactionDetail`)
- `TransactionSummary` + `allowedActions`, `decisions[]` (full history), `effectiveDecisions?` (FR-094, active-revision only), `evidence[]`.
- Effective-vs-historical distinction (B02/B03) and `undefined`/`[]`/delivered tri-state (follow-up bug).

### 2.4 Revision and audit reads
- `GET /transactions/{id}/revisions` → `Revision[]` (timeline, D2/D4).
- `GET /transactions/{id}/audit` → `AuditEvent[]`; revision association via `AuditEvent.revisionId` (implemented in Batch 02; D4).

## 3. Additive data properties (approved Option A — implemented and verified in Batch 02)

| Schema | Property | Type | Required? | Source |
|---|---|---|---|---|
| `Decision` | `revisionId` | uuid | No (optional) | `WorkflowDecision.revisionId` (domain) |
| `AuditEvent` | `revisionId` | uuid | No (optional) | `AuditEvent.revisionId` (domain) |
| `TransactionSummary` | `sheetTitle` | string | No (optional) | `ExpenseSheet::title` (authoritative) |

All three are additive, backward-compatible, and never added to any `required` list (FR-012-083). Backend population: `TransactionPayloadFormatter::decision()` emits `revisionId`; the audit formatter emits `revisionId`; `GET /returns` items carry `sheetTitle`. Frontend: `revisionId?: string` on `Decision`/`AuditEvent` and `sheetTitle?: string` on `TransactionSummary` in `src/types/api.ts`.

## 4. State transitions (summary)

- Returned Transaction: `AWAITING_PURCHASER_CORRECTION` → (resubmit) → `AWAITING_COST_CENTER_REVIEW` (new active revision; prior superseded; historical decisions retained).
- Correction Draft: working → (save) persisted working; → (resubmit) becomes new revision; → (discard) discarded.
- Transaction Revision: active → (new revision on resubmit) superseded (retained, read-only).
- Evidence: active → (deactivate) inactive (retained); draft → (delete) removed.
- Review Decision / Return Event / AuditEvent: append-only, immutable.

## 5. Invariants preserved

- Exactly one active revision per transaction; superseded revisions never counted as separate transactions (FR-012-048).
- Historical decisions/audit are append-only and distinct from technical logs (Constitution IV).
- Authorization enforced server-side; no client-side inference of permission from status (FR-012-013/053).
- No schema/migration change; forward-only migrations unchanged (ACC-002).