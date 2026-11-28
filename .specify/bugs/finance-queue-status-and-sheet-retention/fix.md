# Bug Fix: finance-queue-status-and-sheet-retention

- **Slug**: `finance-queue-status-and-sheet-retention`
- **Fixed**: 2026-11-26
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Two confirmed high-severity defects in the Finance sheet queue (Feature 009) are corrected:

**Defect A — Incorrect Finance completion classification.** The frontend classified Finance-pending transactions solely by `tx.status === 'AWAITING_FINANCE_REVIEW'`, a status no code path produces. Finance-eligible transactions reach Finance as `SENIOR_APPROVED` and `SENIOR_REJECTED` at the Finance stage. All six incorrect `AWAITING_FINANCE_REVIEW` classifications were removed and replaced with a single Finance-pending predicate (`stage === 'FINANCE' && status in {SENIOR_APPROVED, SENIOR_REJECTED}` on the current active revision) applied to the authoritative sheet read model. Summary counts, status badges, status sorting, and tab membership now derive from consistent, server-authoritative classification semantics. No workflow state machine, financial outcome, or decision-policy change was made.

**Defect B — Loss of sheet visibility after Finance decisions.** Previously Finance-visible sheets disappeared from the frontend grouping once their transactions left the currently-actionable queue. An additive, authoritative Finance sheet-level read model (`GET /queues/finance/sheets`) now retains decided and returned sheets server-side. Each sheet is classified into exactly one of three statuses in precedence order — `AWAITING_DECISION` > `AWAITING_CORRECTION` > `REVIEW_COMPLETED` — on current-revision semantics. Retained visibility survives queue refresh, browser reload, logout/login, application restart, completion of all Finance decisions, return for correction, and subsequent workflow-stage changes. No database schema changes, no frontend caching, no synthetic statuses, no unrestricted historical retrieval.

No existing API consumer is broken: the actionable `GET /queues/finance` contract and its meaning are preserved unchanged; `GET /queues/finance/sheets` is purely additive.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `specs/009-finance-manager-expense-review/spec.md` | modified | FR-009-033 amended to the three-status model; FR-009-026 authorizes the additive endpoint; FR-009-038..FR-009-047 added (retention, read-only completed/returned, precedence, tab membership, current-revision awareness, pending statistics, authorization-safe information, refresh/reload persistence, modal reconciliation). Success criteria and acceptance criteria extended (SC-009-011..SC-009-019, AC-17..AC-26). |
| `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` | modified | Additive `GET /queues/finance/sheets` path plus `FinanceSheetQueue`, `FinanceSheetQueueItem`, `FinanceSheetSummary`, `FinanceSheetProgress` schemas. |
| `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` + `src/generated/api.ts` | modified | Contract regenerated via the repository's supported OpenAPI validation/type generation; no manual patching of generated artifacts. |
| `appinfo/routes.php` | modified | `GET /api/v1/queues/finance/sheets` → `review#financeSheets`, declared before the generic `{stage}` route. |
| `lib/Controller/ReviewController.php` | modified | New `financeSheets()` action and `financeSheetSummary()` helper; returns the paged Finance sheet list gated by the actor's active `FINANCE` role. |
| `lib/Application/Workflow/ManagementReviewService.php` | modified | New `getFinanceSheets()` service method: database-aggregated sheet rows, three-status classification on current-revision semantics, deterministic ordering, server-side pagination. |
| `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php` | modified | New `financeSheetListRows()`: one compact row per sheet that has legitimately reached Finance review (currently finance-eligible, decided at Finance, or returned from Finance on the active revision), aggregated entirely in SQL with no N+1. |
| `lib/Domain/Expense/Repository/ExpenseTransactionRepository.php` | modified | Interface declaration of `financeSheetListRows()`. |
| `tests/TestDoubles/InMemoryExpenseTransactionRepository.php` | modified | In-memory mirror of `financeSheetListRows()` for contract-test isolation. |
| `tests/Contract/Controller/FinanceReviewControllerTest.php` | modified | Added `testFinanceSheets*` cases covering awaiting, settled→completed, returned→correction, paging, and authorization behavior. |
| `src/views/reviews/FinanceQueueView.vue` | modified | Consumes `financeSheets` (server-authoritative) instead of deriving status from `AWAITING_FINANCE_REVIEW`; three-status tabs (All / Awaiting your decision / Review completed), summary counts, status badges, status sorting, returned indicator, modal reconciliation after a decision (sheet retained, modal not closed merely because the actionable set empties), read-only completed/returned handling. |
| `src/views/reviews/FinanceQueueView.vue` | modified (this batch) | The modal's `entries` (Transactions tab content) now derives from the authoritative per-sheet Finance detail read (`financeSheetReviews`, `GET /queues/finance/sheets/{sheetId}`), which retains decided and returned transactions, instead of from the currently-actionable `financeQueue` (which drops a transaction once it leaves the Finance-actionable stage). `onDecided()` refreshes the sheet-detail cache post-decision (`fetchFinanceSheetReview(origin, true)`) so close/reopen and queue refresh render the retained content. Fixes the owner-reported regression: Approve, Reject, and Return no longer empty the Transactions tab. |
| `src/composables/useFinanceQueue.ts` | unchanged | `fetchAllFinanceQueues`, `checkFinanceQueueCompleteness`, `dedupeFinanceTransactions` retained for the flat transaction queue (used for per-sheet transaction entries). |
| `src/stores/reviews.ts` | modified | New `financeSheets` state and `fetchFinanceSheets()` action (proven-complete: all pages fetched so no retained sheet is truncated). |
| `src/services/reviewsApi.ts` | modified | New `fetchFinanceSheets()` / `fetchAllFinanceSheets()` over `GET /queues/finance/sheets`. |
| `src/types/api.ts` | modified | `FinanceSheetStatus`, `FinanceSheetProgress`, `FinanceSheetSummary`, `FinanceSheetQueueItem` types; `stageApprovedTotals` carried as optional on `FinanceSheetSummary`. |
| `l10n/en.json`, `l10n/en.js`, `l10n/fa.json`, `l10n/fa.js` | modified | Added `reviews.sheetQueue.tabReviewCompleted`; JS/JSON equivalence preserved; catalog completeness re-verified. |
| `tests/Frontend/Component/FinanceQueue.spec.ts` | modified | Rewritten to the sheet-based model; Defect A (senior-approved/senior-rejected pending) and Defect B (mixed, all-decided, returned-only, returned+pending, superseded-revision, refresh/reload, summary counts, badge/sorting, tab membership, read-only completed/returned, modal reconciliation) cases. |
| `tests/Frontend/Composables/FinanceSheetQueue.spec.ts` | modified | Adapted to the contract `FinanceSheetQueueItem` shape; grouping/currency/no-fabrication assertions retained. |
| `tests/Frontend/Component/FinanceSheetModal.spec.ts` | modified | Adapted to seed `financeSheets`/`financeQueue` and query rows by `id`; stage-approved-totals consensus (UXC-7F-05) preserved. |
| `tests/Frontend/Component/FinanceReview.spec.ts` | modified | `mountFinanceQueue` adapted to return sheet rows from `/queues/finance/sheets` matching the new sheet-based view. |
| `.specify/bugs/finance-queue-status-and-sheet-retention/assessment.md` | modified | Product owner decision record (APPROVED) recorded; Defect B reclassified from requirement gap to confirmed defect. |
| `.specify/bugs/finance-queue-status-and-sheet-retention/fix.md` | added | This report. |
| `.specify/bugs/finance-queue-status-and-sheet-retention/test.md` | added | Verification record. |

## What was intentionally NOT changed

Database schema, financial settlement/posting rules, approval/rejection/return rules, the workflow state machine, Finance decision permissions, authorization scope, Senior/Cost Center Manager/Purchaser behavior, the actionable `GET /queues/finance` contract, Feature 007 behavior, and unrelated UI.

## Protected behavior preserved

Finance decision permissions; settlement and ledger behavior; financial posting rules; currency semantics; approval/rejection/return rules; audit history; idempotency/command-ID and expected-version protections; Senior/Cost Center/Purchaser behavior; existing account/report consumers; the recent approved visual work (shared table surface, gray headers, row separators, compact sheet identity, wallet icon, purchaser avatars, compact density, shared summary cards, management toolbar styling, Finance navigation access).
