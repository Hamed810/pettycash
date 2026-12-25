# Bug Assessment: Transaction details rendered inline instead of in shared modal

- **Slug**: transaction-details-inline
- **Created**: 2026-12-25
- **Source**: pasted text
- **Verdict**: valid
- **Severity**: high

## Report (verbatim / summarized)

Pasted bug report (no URL). Summary:

Per spec section 4.6 (FR-012-084 through FR-012-095), transaction details in management queues must be shown using a shared, dedicated modal component (`TransactionDetailsModal.vue`), used identically across Cost Center, Senior Manager, Finance queues, and purchaser sheets. The shared component must be opened from each transaction row via a "View shared details" button (`data-test="view-shared-details-btn"`). Expected behavior: clicking the button opens a separate modal overlay above the page; the underlying queue/row remain unchanged; details are NOT rendered inside the row; the row must NOT expand/collapse/display inline content; the modal is independently scrollable; closing restores the queue state.

The report asks to determine why clicking the details button renders/attempts to render details inside the transaction row instead of opening a separate modal, whether `TransactionDetailsModal.vue` is a true modal or an inline component, whether the cause is template placement/conditional rendering/state management/event propagation/overlay/CSS/integration, whether all queue views and purchaser sheets follow the same pattern, and whether FR-012-084–095 are satisfied.

## Symptom

Clicking a transaction row's "view details" gesture in the Cost Center, Senior Manager, or Finance queue renders/attempts to render the transaction details inline inside the row (an expandable drawer) instead of opening a separate `TransactionDetailsModal` overlay above the page. Purchaser sheets (TransactionSurface.vue) correctly open the modal. The shared modal component itself (`TransactionDetailsModal.vue`) is correctly implemented as a modal dialog, but it is not reached from the management queue rows.

## Reproduction

1. Open the Cost Center queue (or Senior Manager / Finance queue).
2. Locate a transaction row and activate its details view (title toggle / row click).
3. Observe that details render inline as an expanding drawer inside the row (`transaction-expanded-detail`) rather than opening the shared `TransactionDetailsModal` overlay.
4. (Expected per spec) A separate modal dialog should open above the page; the row must not expand or show inline content.

[NEEDS CLARIFICATION: which exact gesture the user activates — card title toggle (which routes to inline expansion when `expandable=true`), or a "View shared details" button, which does not exist in the queue views at the cited lines.]

## Suspected Code Paths

- `src/components/review/TransactionReviewCard.vue:313-318` — `onTitleActivate()`: when `props.expandable` is true, emits `toggleExpand` (inline expansion); otherwise emits `openDetails` (modal). All three queues pass `expandable="true"`, so title click always goes to inline expansion, never `openDetails`.
- `src/components/review/TransactionReviewCard.vue:150-169` — the inline expansion region `transaction-expanded-detail` renders `TransactionInlineDetail` in place inside the card (row-level detail rendering).
- `src/views/reviews/CostCenterQueueView.vue:315` — passes `:expandable="true"`; line 320 wires `@open-details="(transactionId) => openTransactionDetailModal(transactionId)"` (modal path, wired but unreachable from title when expandable=true); line 413 mounts `<TransactionDetailsModal v-model:open="modalOpen" :transaction-id="modalTransactionId!" :transparent-scrim="true" />`.
- `src/views/reviews/SeniorQueueView.vue:324` — passes `:expandable="true"`; line 442 mounts `<TransactionDetailsModal v-model:open="modalOpen" :transaction-id="modalTransactionId!" :transparent-scrim="true" />`.
- `src/views/reviews/FinanceQueueView.vue:225` — passes `:expandable="true"`; line 316 mounts `<TransactionDetailsModal v-model:open="modalOpen" :transaction-id="modalTransactionId!" :transparent-scrim="true" />`.
- `src/components/transactions/TransactionDetailsModal.vue` — proper modal: Teleport to body, fixed positioning, `z-index: calc(var(--z-index-dialog, 10000) + 10)`, scrim with `@click.stop="close"`, Escape-close via `onKeydown`, focus management (`dialogRef.focus()`).
- `src/components/transactions/TransactionSurface.vue:497` — purchaser sheets: `<NcButton data-test="view-shared-details-btn" @click="showDetailsModal = true">` correctly opens the modal.

## Root Cause Hypothesis

The shared `TransactionDetailsModal.vue` is correctly implemented as a modal dialog and is mounted in all three management queue views, but the `open-details` → `openTransactionDetailModal` → modal path is never triggered from a queue transaction row. All three queue views pass `:expandable="true"` to `TransactionReviewCard`, so `onTitleActivate()` (the row title click) emits `toggleExpand` — the inline expansion drawer — instead of `openDetails`. The modal path (`open-details` → `openTransactionDetailModal`) is wired (`@open-details="(transactionId) => openTransactionDetailModal(transactionId)"` in all three views) but is dead code from the row because `expandable=true` short-circuits `onTitleActivate` to inline expansion before `openDetails` can ever emit. Additionally, the `view-shared-details-btn` (`data-test="view-shared-details-btn"`) referenced in the report does not exist in any queue view or in `TransactionReviewCard.vue`; it exists only in purchaser surfaces (`TransactionSurface.vue:497`, `TransactionDetailView.vue:304`), which correctly open the modal. Confidence: high — grounded in code across all three queues.

## Proposed Remediation

**Preferred**: Align all three management queue views with the purchaser-sheet pattern so transaction details open the shared modal, not inline expansion. Change each queue view's `TransactionReviewCard` to not force inline expansion as the details trigger: either pass `:expandable="false"` (so title click emits `openDetails` → modal) or add an explicit `view-shared-details-btn` on each row whose `@click` calls `openTransactionDetailModal(transactionId)`. Keep `TransactionDetailsModal.vue` unchanged (already a correct modal). Remove or disable the inline-expansion path for the details gesture if the spec prohibits row-level inline detail rendering.

**Alternatives**:
- Keep inline expansion for the title toggle (UXC-V2-04/05 "drawer" baseline) but add a distinct "View shared details" button per row that calls `openTransactionDetailModal`, giving users both an inline summary and a full modal — however the report explicitly prohibits inline expansion/row-level detail rendering, so this may not satisfy FR-012-084–095.
- Remove `expandable`/inline expansion entirely from management queues and route every details gesture through `TransactionDetailsModal`.

**Files likely to change**:
- `src/views/reviews/CostCenterQueueView.vue` — `:expandable` and/or add a `view-shared-details-btn` + `@click` → `openTransactionDetailModal`
- `src/views/reviews/SeniorQueueView.vue` — same
- `src/views/reviews/FinanceQueueView.vue` — same
- `src/components/review/TransactionReviewCard.vue` — possibly gate `toggleExpand` vs `openDetails` (verify no behavioral regression for purchaser/path that relies on inline expansion)

**Tests to add or update**:
- Unit/component: assert clicking a transaction row's details trigger in each queue view opens `TransactionDetailsModal` (modalOpen becomes true) and does NOT render inline expansion (`transaction-expanded-detail` absent).
- E2E: cost center / senior / finance queue → click details → modal opens as overlay, row unchanged, close restores queue state (pagination/filters/sort/scroll).

## Risks & Considerations

- `expandable="true"` / inline expansion is described in `TransactionReviewCard.vue` comments as the "owner-approved v2 baseline" (UXC-V2-04/05). Removing or disabling it may conflict with an approved interaction; verify whether FR-012-084–095 supersedes UXC-V2-04/05 for management queues before removing inline expansion entirely.
- Changing the details gesture could affect other queue views or purchaser-sheet integration that relies on inline expansion.
- Stacked-modal focus/scrim behavior (transaction modal above sheet modal) must preserve Escape-close, scrim-click close, and focus restoration (UXC-V2-09 single-overlay rule).
- No database, migration, or API-contract impact.

## Open Questions

- [NEEDS CLARIFICATION] Does FR-012-084–095 supersede the UXC-V2-04/05 inline-expansion baseline for management queues, or are inline expansion and the shared modal intended to coexist for different gestures?
- [NEEDS CLARIFICATION] Which exact gesture did the user activate (card title toggle vs. a "View shared details" button)? The button does not exist in queue views; the title toggle routes to inline expansion.

## Extension Hooks — Before Bug Assess

No `before_bug_assess` hooks registered in `.specify/extensions.yml` — skipped silently.

## Mandatory Post-Execution Hooks

No `after_bug_assess` hooks registered in `.specify/extensions.yml` — skipped to Completion Report.

## Completion Report

**Slug**: transaction-details-inline (auto-generated; directory did not previously exist)
**Assessment path**: `.specify/bugs/transaction-details-inline/assessment.md`
**Verdict**: valid
**Severity**: high
**Next suggested step**: `/speckit.bug.fix slug=transaction-details-inline`
