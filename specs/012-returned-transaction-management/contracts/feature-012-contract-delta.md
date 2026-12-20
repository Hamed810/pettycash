# Feature 012 Contract Delta (Planning Delta — NOT a Replacement)

**Feature:** 012-returned-transaction-management | **Date:** 2026-12-06
**Canonical contract (authoritative):** `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`

> This file is a **planning delta**. It references and describes required changes to the canonical contract; it does **not** replace or compete with it. The canonical file is edited only in the authorized implementation stage. No endpoint, schema, or permission is expanded by this delta beyond the owner-approved exceptions in FR-012-083.

## 1. Reused surfaces (unchanged)

`GET /returns`, `GET`/`PATCH /transactions/{transactionId}`, `POST /transactions/{transactionId}/correction`, `POST /transactions/{transactionId}/resubmit`, `GET /transactions/{transactionId}/revisions`, `GET /transactions/{transactionId}/audit`, `/transactions/{transactionId}/evidence`, `/evidence/{evidenceId}`, `/queues/{stage}`, `/queues/cost-center/sheets/{sheetId}`, `/queues/senior/sheets`, `/queues/finance/sheets`. Request/response shapes unchanged.

## 2. Approved additive changes (Option A, 2026-12-06 and 2026-12-07) — production implementation pending

### 2.1 `Decision.revisionId` (optional)
- **Schema:** `Decision` (canonical L2770).
- **Change:** add optional property `revisionId: { type: string, format: uuid }`; **not** added to `required`.
- **Source:** internal `WorkflowDecision.revisionId` (`lib/Domain/Workflow/WorkflowDecision.php:15`), currently dropped by `TransactionPayloadFormatter::decision()` (L518–532).
- **Backend work:** emit `revisionId` in `decision()` when present.
- **Frontend work:** `revisionId?: string` on `Decision` (`src/types/api.ts:683`).
- **Compatibility:** additive; clients unaware of the field are unaffected.
- **Tests:** contract test (schema allows optional `revisionId`), integration test (formatter emits it), frontend type test.

### 2.2 `AuditEvent.revisionId` (optional)
- **Schema:** `AuditEvent` (canonical L2828).
- **Change:** add optional property `revisionId: { type: string, format: uuid }`; **not** added to `required`.
- **Source:** internal `AuditEvent.revisionId` (`lib/Domain/Audit/AuditEvent.php:15`); public shape currently omits it.
- **Backend work:** emit `revisionId` in the audit formatter when present.
- **Frontend work:** `revisionId?: string` on `AuditEvent` (`src/types/api.ts:668`).
- **Compatibility:** additive; clients unaware of the field are unaffected.
- **Tests:** contract test, integration test (audit formatter emits it), frontend type test.

### 2.3 `sheetTitle` on `GET /returns` (optional) — D5, Option A 2026-12-07
- **Schema:** the existing returned-transaction queue response object (`TransactionSummary`, canonical L2314) as served by `GET /returns` (canonical L1109).
- **Change:** add optional property `sheetTitle: { type: string }`; **not** added to `required`.
- **Source:** the authoritative cost-sheet title (`ExpenseSheet::title`), resolved server-side; never inferred from transaction descriptions or unrelated fields.
- **Backend work:** attach `sheetTitle` to each `/returns` item from the owning sheet's authoritative title (the finance queue already attaches it via `ReviewController::financeQueueItems` L617–645; the returns projection reuses the same authoritative source).
- **Frontend work:** `sheetTitle?: string` already exists on `TransactionSummary` (`src/types/api.ts:233`); US1 consumes it.
- **Compatibility:** additive; optional; existing clients unaffected; existing authorization behavior preserved.
- **Tests:** contract test (schema allows optional `sheetTitle`), integration test (`GET /returns` emits the owning sheet title), frontend consumption test.
- **Endpoint:** existing `GET /returns` only; **no new endpoint**.
### 2.4 Honest-unavailable behavior (fallback when fields absent)

All three approved additive fields (`Decision.revisionId`, `AuditEvent.revisionId`, `sheetTitle`) were implemented and verified in Batch 02. When a field is genuinely absent from a response, US4 shows the honest unavailable state for revision association (FR-012-064/065/066); association is never inferred from ordering or timestamps and never fabricated. When `sheetTitle` is absent from a `/returns` item, it is not inferred from transaction descriptions or unrelated fields.

### 2.5 `TransactionSummary.isCorrectedAndResubmitted` (optional, owner-approved 2026-12-15)
- **Schema:** `TransactionSummary` (canonical `ocs-api.yaml` L2314).
- **Change:** add optional property `isCorrectedAndResubmitted: { type: boolean }`; **not** added to `required`.
- **Semantics:** `true` iff the transaction's current active revision carries a `CORRECTED` audit event, written only by `ResubmitCorrection::execute()` on successful resubmission. The event associates both transaction identity and the relevant official revision identity (`revision_id`), so an unsubmitted correction draft is never classified as successfully resubmitted even if an earlier revision of the same transaction was corrected. Revision number > 1 alone is insufficient — legacy draft edits created numbered revisions (and supersedes links) without any genuine correction cycle.
- **Backend work:** `TransactionPayloadFormatter::summaryBatch()` resolves the flag in one audit query (`findRevisionIdsWithEventType(CORRECTED, ...)`) keyed by active revision ID. `ManagementReviewService::correctedAwaitingDecisionCount()` and the Senior/Finance SQL projections use the same revision-specific association.
- **Frontend work:** `isCorrectedAndResubmitted?: boolean` on `TransactionSummary` (`src/types/api.ts`); badge shows iff `=== true`; Initial filter uses `=== false`; Corrected filter uses `=== true`; absent/unknown is never silently treated as initial.
- **Compatibility:** additive; optional; existing clients unaffected; existing authorization behavior preserved.
- **Tests:** contract test (schema allows optional `isCorrectedAndResubmitted`), integration test (formatter emits true/false per revision association), frontend badge/filter/counter tests for all three reviewer roles.
- **Endpoint:** existing `GET /queues/{stage}`, `GET /queues/senior/sheets`, `GET /queues/finance/sheets`, `GET /returns` only; **no new endpoint**.

## 3. Resolved — no outstanding gap

D5 (owning sheet title on `GET /returns`) is resolved by the owner-approved optional `sheetTitle` in §2.3 (Option A, 2026-12-07; Clarifications Session 2026-12-07; FR-012-004/FR-012-083). No client composition fallback is required once delivered. No other API gap remains; any further API expansion requires separate owner approval.

## 4. Explicit non-changes

- No new endpoint.
- No DB schema or migration change.
- No permission/authorization expansion.
- `correctedAwaitingDecisionCount` (B01) and `financeReturnedCount` now use revision-specific authoritative classification via the `CORRECTED` audit event (revision-specific, not transaction-level).
- No change to `effectiveDecisions` (FR-094) semantics.
- No Vuetify or other unapproved UI dependency.