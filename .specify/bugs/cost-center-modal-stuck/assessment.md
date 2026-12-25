# Bug Assessment: Cost Center sheet transaction detail modal gets stuck

- **Slug**: cost-center-modal-stuck
- **Created**: 2026-12-25
- **Source**: pasted text
- **Verdict**: likely valid, needs reproduction
- **Severity**: high

## Report (verbatim / summarized)

User input:
> "in cost center sheet after trying to see transaction detail in a modal it stuck"

No URL supplied; the report is freeform pasted text. It describes opening the cost center sheet (SheetDetailsModal) and attempting to view a transaction's details in a modal, after which the modal becomes unresponsive ("stuck").

## Symptom

When a user opens a cost center sheet from the Cost Center queue and then tries to view a transaction's details in a modal, the modal does not behave as expected — it appears to freeze or become unresponsive ("stuck"). The expected behavior is that opening a transaction's details from within a sheet presents a readable, closable `TransactionDetailsModal` overlay (with Escape-close, scrim-click close, and focus restoration), after which the user can continue working in the sheet.

## Reproduction

1. Open the Cost Center queue (`reviews.sheetQueue` / cost-center stage).
2. Open a sheet via `SheetDetailsModal` (the sheet-level aggregate surface over the mounted queue).
3. From within the sheet panel, activate a transaction's "view details" path (transaction card / detail modal).
4. Observe whether the `TransactionDetailsModal` opens, is closable (Escape / scrim / close button), and restores focus to the invoking control.

[NEEDS CLARIFICATION: exact gesture that triggers the detail modal from within the sheet panel — title click when `expandable` (which routes to `toggleExpand` inline expansion rather than `open-details`), an actions-button click, or another control.]

## Suspected Code Paths

- `src/views/reviews/CostCenterQueueView.vue:1126` — `openTransactionDetailModal()` sets `modalOpen.value = true` / `modalTransactionId.value = transactionId` to open `TransactionDetailsModal` as an overlay above the sheet modal.
- `src/views/reviews/CostCenterQueueView.vue:1016` — `openTransaction()` does `router.push({ name: 'review-detail', ... })`, i.e. full route navigation, NOT a modal. This is wired into `sharedQueueCell`'s `openDetail` callback via `queueCell()` (line 1364), so any path that reaches `openTransaction` navigates away instead of opening a modal.
- `src/components/review/TransactionReviewCard.vue:313` — `onTitleActivate()` emits `toggleExpand` when `expandable` (true for cost-center cards, line 316), otherwise emits `openDetails` → `openTransactionDetailModal()`.
- `src/components/transactions/TransactionDetailsModal.vue` — the modal component itself: `v-if="props.open"`, `loadData()` via `Promise.all([fetchTransactionForReview, fetchRevisions])`, Escape-close (`onKeydown`), scrim-click close (`@click.stop="close"`), focus management (`dialogRef.focus()`).
- `src/components/review/SheetDetailsModal.vue` — the parent sheet modal, `z-index: var(--z-index-dialog, 1000)`; `TransactionDetailsModal` renders at `z-index: calc(var(--z-index-dialog, 10000) + 10)` (higher, on top) with `transparentScrim="true"`.

## Root Cause Hypothesis

The cost center queue exposes two divergent "see transaction detail" mechanisms, and the user's gesture may land on the wrong one:

1. `openTransaction()` (line 1016) — full route navigation via `router.push()` to the `review-detail` route. If a transaction-row "View details" click reaches this, the user is navigated away from the sheet context entirely rather than presented an overlay modal — which reads as "the modal didn't open / it's stuck."
2. `openTransactionDetailModal()` (line 1126) — opens `TransactionDetailsModal` above the sheet modal. If this path is taken but the stacked modals (sheet modal at z-index 1000 + transaction modal at z-index 10010, transparent scrim) create focus or click-capture confusion, the modal can appear unresponsive.

Confidence: medium — the code clearly contains both a navigate-away path and an overlay path, but I cannot determine which gesture the user took or confirm a focus/z-index defect without live browser reproduction.

## Proposed Remediation

**Preferred**: Unify the "view transaction details" entry point in the cost center sheet so every gesture that should show details opens the overlay modal (`openTransactionDetailModal`) rather than navigating away (`openTransaction`). Audit every `openDetail`/`open-details`/`@open-details` wiring in the cost center queue path to confirm they all route through `openTransactionDetailModal`, not `router.push('review-detail')`. Verify the stacked-modal focus/scrim behavior (Escape close, scrim-click close, focus restore to the invoking card) so the modal cannot be left "stuck."

**Alternatives**:
- Remove the `openTransaction` navigation path entirely from cost center queue cells and route all detail views through the modal, eliminating the navigate-vs-modal inconsistency.
- Add an explicit "View details" button to `TransactionReviewCard` (independent of the expandable title toggle) so users always have a clear modal trigger.

**Files likely to change**:
- `src/views/reviews/CostCenterQueueView.vue` (audit `queueCell`/`openTransaction` wiring)
- `src/components/review/TransactionReviewCard.vue` (confirm `open-details` emit triggers)
- `src/components/transactions/TransactionDetailsModal.vue` (verify close/focus behavior under stacked modals)

**Tests to add or update**:
- Vitest: assert that clicking a transaction's detail trigger from within the cost center sheet panel opens `TransactionDetailsModal` (modalOpen becomes true) and does NOT call `router.push`.
- E2E: cost center sheet → open transaction detail modal → verify modal opens, is closable via Escape, and focus returns to the invoking card.

## Risks & Considerations

- Changing `openTransaction` from navigation to modal could affect other entry points that rely on route navigation to `review-detail`.
- Stacked modals (transaction modal above sheet modal) may have focus-trap or scrim-click edge cases; changing z-index or scrim transparency could break the single-overlay rule (UXC-V2-09).
- No database, migration, or API-contract impact.

## Open Questions

- [NEEDS CLARIFICATION] Which gesture triggers the detail modal from within the cost center sheet panel (card title when expandable, a View button, the inline expansion's details link)?
- [NEEDS CLARIFICATION] Does the modal actually fail to render, or does it render but become unresponsive (focus/scrim)?
- [NEEDS CLARIFICATION] Is the cost center queue in `viewMode === 'sheets'` (sheet panel) or `viewMode === 'transactions'` (transaction table via `sharedQueueCell` → `openTransaction`) when the bug occurs?

## Extension Hooks — Before Bug Assess

No `before_bug_assess` hooks registered in `.specify/extensions.yml` — skipped silently.

## Mandatory Post-Execution Hooks

No `after_bug_assess` hooks registered in `.specify/extensions.yml` — skipped to Completion Report.

## Completion Report

**Slug used**: cost-center-modal-stuck (auto-generated; directory did not previously exist)
**Assessment path**: `.specify/bugs/cost-center-modal-stuck/assessment.md`
**Verdict**: likely valid, needs reproduction
**Severity**: high
**Next suggested step**: `/speckit.bug.fix slug=cost-center-modal-stuck`
