# Phase 0 Research: Returned Transaction Management and Re-review

**Feature:** 012-returned-transaction-management | **Date:** 2026-12-06 | **Plan:** [plan.md](./plan.md)

This document resolves the technical unknowns for Feature 012 against the verified live checkout. It does not reopen settled product decisions (Clarifications 2026-12-04/06/07) and does not expand API scope. Each decision records what was chosen, why, and the alternatives considered.

## Evidence base (verified live, 2026-12-06)

- Canonical contract: `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` (`/returns` at L1109; `TransactionSummary` L2314; `TransactionDetail` L2355; `Decision` L2770; `AuditEvent` L2828; `Evidence` L2794; `Revision` L2743; `CorrectedAwaitingDecisionCount` L2484; `ManagerSheetReview` L2491; `SeniorManagerSheetReview` L2587; `FinanceSheetReview` L2715).
- Backend: `lib/Controller/ReviewController.php` (`returns()` L308 → `formatSummary()` L578 → `TransactionPayloadFormatter::summary()`; `financeQueueItems()` L617 attaches `sheetTitle`); `lib/Application/Workflow/ManagementReviewService.php` (`getReturnsQueue()` L1221); `lib/Infrastructure/Http/TransactionPayloadFormatter.php` (`summary()` L57, `detail()` L120, `decision()` L518 — drops `revisionId`, `evidence()` L553).
- Frontend: `src/views/reviews/ReturnsQueueView.vue` (reads `latestDecision.stage` L143); `src/components/review/queueColumns.ts` (shared six + one own column); `src/types/api.ts` (`TransactionSummary` L200, `TransactionDetail` L250, `Decision` L683, `AuditEvent` L668, `Revision` L617); `src/components/common/CalendarDatePicker.vue`; `src/components/audit/RevisionHistory.vue`; `src/stores/reviews.ts` (`fetchReturnsQueue` L369); `src/services/reviewsApi.ts`; `l10n/fa.json`.
- Approved UX: `docs/UI/012-returned-transaction-management/01..04-design-notes.md`.

---

## D1 — Return-context data availability (returning stage, reviewer identity/role, reason, timestamp)

**Decision:** Present these from the existing RETURN `Decision` already delivered on authorized reads — `latestDecision` on list/returns rows, `managerDecision` on the Cost Center per-sheet read, `seniorDecision` on the Senior per-sheet read, and the return entry in `decisions[]` on the detail read. No new field.

**Rationale:** The `Decision` schema (`ocs-api.yaml` L2770) already carries `stage`, `decision`, `explanation?` (the return reason), `actor{userId,displayName,role}` (returning reviewer identity + role at return), and `decidedAt` (return timestamp). `TransactionSummary.latestDecision` (L2324) is populated by `TransactionPayloadFormatter::summary()` (L86) from the transaction's decision list; for an awaiting-correction transaction the most advanced recorded decision is the RETURN (formatter docblock L151–153). `ReturnsQueueView.vue` already reads `latestDecision.stage` (L143), proving the field is delivered on `/returns`.

**Alternatives considered:** (a) Add per-row `returnReason`/`returningReviewer`/`returnedAt` fields — rejected: not authorized (FR-012-083) and redundant with the `Decision` already delivered. (b) Client-side timestamp/reason matching — rejected as fabrication risk (FR-012-066).

## D2 — Corrected/resubmitted indicator and revision number (per row)

**Decision:** Derive the indicator from authoritative `activeRevision.number > 1` (corrected at least once) and display `activeRevision.number` as the revision number. No new field.

**Rationale:** A transaction begins at revision 1; a correction creates revision 2+ (`Revision` schema L2743, `number` L2748). `activeRevision` is present on every `TransactionSummary` (L2320). This is a factual read of authoritative revision data, not inference from status labels or timestamps.

**Alternatives considered:** (a) Add an explicit server `isCorrected` boolean — rejected: unnecessary; `activeRevision.number` is authoritative and already delivered. (b) Infer from `decisions[]` RETURN presence — rejected: `activeRevision.number` is simpler and equally authoritative.

## D3 — Per-row reviewer eligibility (current reviewer)

**Decision:** Use the existing state vocabularies — `ManagerTransactionState` (`AWAITING_MANAGER_DECISION`/`DECIDED_BY_MANAGER`/`RETURNED_FOR_CORRECTION`), `SeniorTransactionState` (`AWAITING_SENIOR_DECISION`/`DECIDED_BY_SENIOR`), `FinanceSheetStatus` (`AWAITING_DECISION`/`AWAITING_CORRECTION`/`REVIEW_COMPLETED`) — plus server `allowedActions` on the detail read. No new uniform boolean.

**Rationale:** These are the authoritative, already-delivered expressions of stage-specific eligibility (contract L2459/2567/2682). A transaction "currently requiring this reviewer's decision" maps to the awaiting-decision state for that role; `allowedActions` gates action buttons on an explicit `true`.

**Alternatives considered:** (a) Add `eligibleForCurrentReviewer` boolean — rejected: not authorized and redundant. (b) Client-derived eligibility from status — rejected: the contract already publishes server-computed state.

## D4 — Decision/AuditEvent revision association (`revisionId`)

**Decision:** Use the owner-approved Option A additive properties `Decision.revisionId: uuid` and `AuditEvent.revisionId: uuid` (optional, not in any `required` list). Production contract + backend population + frontend type + tests are future planned work. Until delivered, show the honest unavailable state (FR-012-066); never infer from ordering/timestamps.

**Rationale:** The internal domain objects carry the association (`WorkflowDecision.revisionId`, `lib/Domain/Workflow/WorkflowDecision.php:15`; `AuditEvent.revisionId`, `lib/Domain/Audit/AuditEvent.php:15`), but `TransactionPayloadFormatter::decision()` (L518–532) omits it and the public `AuditEvent` shape omits it (verified `api.ts` L668–690, contract L2770–2863). Association is therefore not reconstructable from existing authorized responses without a heuristic, which is prohibited. The additive optional property is backward-compatible (clients unaware of it are unaffected).

**Alternatives considered:** (a) Timestamp/order matching — rejected: fabrication, prohibited. (b) A new nested "revisions with decisions" endpoint — rejected: new endpoint not authorized; the additive property is the approved minimal change.

## D5 — Owning sheet title on `GET /returns` (RESOLVED — Option A approved 2026-12-07)

**Decision:** Add an optional, additive, backward-compatible `sheetTitle: string` property to the existing returned-transaction queue response object on the existing `GET /returns` endpoint (owner-approved Option A, 2026-12-07; Clarifications Session 2026-12-07; FR-012-004/FR-012-083). Populate it from the authoritative cost-sheet title; never infer it from transaction descriptions or unrelated fields; keep it optional (not in any `required` list); preserve existing authorization behavior; add no new endpoint. Contract change, backend population, and tests remain future planned work.

**Context:** `GET /returns` currently emits `TransactionSummary` with `sheetId` but not `sheetTitle`; the contract attaches `sheetTitle`/`sheetOwnerId`/`sheetOwnerDisplayName`/`sheetSubmittedAt` only on `GET /queues/finance` items (`ReviewController::financeQueueItems` L617–645; contract L2340–2354; `api.ts` L226–237). FR-012-004 requires the owning sheet title per entry; the approved optional `sheetTitle` delivers it.

**Rationale:** The owner closed the D5 gap by approving the minimal additive field rather than a client-side join, keeping the title authoritative and avoiding inference. The property is optional and backward-compatible, so existing clients are unaffected.

**Alternatives considered:** (a) Client composition from `GET /sheets` — no longer needed once the approved field is delivered (and would require CORRECTION-coverage verification). (b) Omit sheet title — rejected: violates FR-012-004. (c) Add `sheetOwner*` alongside — rejected: not approved; only `sheetTitle` is authorized.

## D6 — Persian Jalali and English Gregorian date handling

**Decision:** Reuse `src/components/common/CalendarDatePicker.vue` for date selection if verified suitable during implementation; Persian interface selects Jalali, English selects Gregorian; equivalent selected dates produce identical ISO filtering results. Localized date hints via `Intl.DateTimeFormat('fa-IR-u-ca-persian')` / `('en-US')`.

**Rationale:** The component already exists and is referenced by the approved design notes as the reuse candidate; the UX-012-01/02 prototypes used a native date input + localized hint only as a documented demonstration limitation. No new date-picker dependency is added without approval.

**Alternatives considered:** (a) Add an external Jalali date-picker dependency — rejected: not approved; verify existing component first. (b) Native `<input type="date">` in production — rejected as final acceptance (prototype limitation only).

## D7 — Responsive filter-toolbar (incl. 1201px breakpoint)

**Decision:** Lay out the US1 toolbar by available content width (not a fixed device breakpoint), wrapping intentionally at ~1200px and 1-col at ≤720px, with no clipped controls or horizontal overflow; verify at 1201px and 390px in both languages.

**Rationale:** UX-012-01 R10/R15 recorded the 1201px observation as a production obligation; content-width layout avoids the clipping seen with fixed breakpoints.

**Alternatives considered:** (a) Fixed 1200px breakpoint — rejected: the observed issue is at 1201px, so a fixed 1200px rule does not address it.

## D8 — Dark-theme support

**Decision:** Use Nextcloud theme tokens so all new/changed surfaces render correctly in light and dark themes; the approved prototypes are light-only, so dark theme is a production obligation verified in the browser matrix.

**Rationale:** Constitution requires the UI to remain usable and themes to be supported; prototypes did not restyle dark mode.

**Alternatives considered:** (a) Defer dark theme — rejected: it is a production obligation, not optional.

## D9 — Save/resubmit semantics and HTTP 409 recovery

**Decision:** Reuse the canonical `TransactionFormView.vue` behavior: Save (PATCH) and Resubmit (`POST /resubmit`) are distinct side effects; resubmit uses the stored version and does not auto-persist unsaved edits (save-first); `409` refetches and replaces the form with no field merge (`reloadAfterConflict()` L337; `persist()` L455); the resubmit control renders only for a returned transaction awaiting correction and applies the server's `evidenceRequired` receipt rule.

**Rationale:** Matches FR-005-024/025/026, FR-012-024/025/026, and the design-note §7/§10.4 observations. Any auto-save-then-resubmit or friendlier merge UX is a planning obligation, not an approved change.

**Alternatives considered:** (a) Auto-save before resubmit — rejected: changes canonical semantics without approval. (b) Field merge on `409` — rejected: FR-005-024 prohibits it.

## D10 — Testing and browser engine

**Decision:** PHPUnit (`scripts/dev/phpunit`) for backend projections/authorization/revision semantics; Vitest + `vue-tsc` for frontend units; Playwright in official Google Chrome `channel: 'chrome'` for required browser evidence (desktop + 390px, `fa` RTL + `en` LTR, dark theme, keyboard, no 390px h-scroll, zero console errors). Evidence under `artifacts/visual-review/<task-id>/<iteration>/`.

**Rationale:** Constitution Principles V/VIII and §9.1 mandate the Chrome channel and project-local evidence; a missing Chrome is a blocker, not a fallback.

**Alternatives considered:** (a) Bundled Chromium/Firefox/WebKit/Edge — prohibited for required evidence. (b) Manual-only verification — rejected where automation is feasible.

## D11 — Contract-delta handling

**Decision:** Record the additive `Decision.revisionId` / `AuditEvent.revisionId` and the owner-approved optional `sheetTitle` on `GET /returns` in a feature-local planning delta (`contracts/feature-012-contract-delta.md`) that references — never replaces — the canonical `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`. The canonical file is edited only in the authorized implementation stage.

**Rationale:** Keeps the canonical contract authoritative and makes the delta auditable; prevents a competing contract.

**Alternatives considered:** (a) Edit the canonical contract now — rejected: implementation is not authorized. (b) Create a standalone replacement contract — rejected: must not compete with the canonical contract.

---

## Resolved unknowns summary

| Unknown | Resolution | New API field? |
|---|---|---|
| Return context (stage/reviewer/reason/time) | D1 — from existing RETURN `Decision` | No |
| Corrected/resubmitted + revision number | D2 — from `activeRevision.number` | No |
| Per-row eligibility | D3 — existing state + `allowedActions` | No |
| Decision/AuditEvent revision association | D4 — approved `revisionId` (implemented and verified in Batch 02) | Yes (approved) |
| Owning sheet title on `/returns` | D5 — approved optional `sheetTitle` (Option A, 2026-12-07, implemented and verified in Batch 02) | Yes (approved) |
| Jalali/Gregorian dates | D6 — reuse `CalendarDatePicker.vue` | No |
| Responsive toolbar 1201px | D7 — content-width layout | No |
| Dark theme | D8 — Nextcloud tokens | No |
| Save/resubmit + 409 | D9 — reuse canonical form | No |
| Testing/browser | D10 — PHPUnit/Vitest/Playwright chrome | No |
| Contract delta | D11 — feature-local delta | N/A |

**Remaining `[NEEDS CLARIFICATION]` markers: 0.** D5 is resolved by the owner-approved optional `sheetTitle` on `GET /returns` (Option A, 2026-12-07). All three approved additive fields (`Decision.revisionId`, `AuditEvent.revisionId`, `sheetTitle`) were implemented and verified in Batch 02; no open owner authorization decision remains.