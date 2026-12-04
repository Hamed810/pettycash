# Bug Assessment: finance-holder-sheet-detail-ui-inconsistency

**Slug:** `finance-holder-sheet-detail-ui-inconsistency`  
**Feature:** `011-finance-holder-settlement`  
**Affected tasks:** T033 (Read-only settled-sheet detail), T037 (Localization, responsiveness, keyboard and focus)  
**Status:** Reopened — fix implemented; owner visual review pending (2026-12-02)

## Observed Behavior

1. Open the same holder and account ledger (Demo Holder 01, active IRR account).
2. Click the settled sheet titled `Demo Completed Mixed Sheet 2`.
3. Inspect the read-only sheet detail.

Observed:
- Overlapping table contents.
- Unreadable transaction identifiers and descriptions.
- Overlapping column headings.
- Malformed settlement rows.
- Inconsistent presentation compared with the established management review interfaces.

The representative sheet contains 5 transactions (3 approved, 2 rejected), posted amount 36,000 IRR, aggregate posting count 1.

## Expected Behavior

The settled-sheet detail reuses the established shared management-review presentation (read-only): sheet title + compact reference, purchaser identity, status, dates, total/approved/rejected counts, authoritative aggregate posted amount and posting count, all transactions (approved + rejected) with descriptions/dates/amounts/revision info, actual Cost Center/Senior/Finance decisions, evidence previews, accurate sheet-level settlement. Strictly read-only (no approve/reject/return/edit/submit). No overlapping content, compact identifiers, contained scrolling, RTL/LTR, light/dark, no horizontal overflow. Closing restores the account ledger, selected account, filters, pagination, scroll position, focus.

## Root Cause

`src/components/finance/CompletedSheetDetail.vue` renders an independent dense ten-column `<table>` (Reference, Revision, Description, Expense date, Amount, Final outcome, Cost Center, Senior Manager, Finance Manager, Evidence) with `overflow-x: auto` and `table-layout: fixed`.

Defects in the live implementation:

1. **Overlapping/malformed settlement rows.** Each transaction row is followed by a posting row (`<tr v-if="tx.posting !== null">`) emitting **11 `<td>` cells** (`colSpan="6"` + label + value + amount + balance + 2 empty) against a 10-column header, and a rejected row emitting a `<td colspan="4">` inside a 6-cell span. The cell count per row is inconsistent with the `<colgroup>`/header, producing malformed, overlapping table geometry.

2. **Unreadable identifiers/descriptions.** Transaction `reference` and `description` render as plain text in fixed-width columns with `overflow-wrap: anywhere`, forcing long identifiers/descriptions to wrap or clip instead of using the shared `CompactIdentifier` (first-8…last-4 truncation with full value in `title`/`aria-label`).

3. **Overlapping column headings.** Ten fixed `min-width` columns (160+70+200+120+100+90+100+100+120px ≈ 1,060px minimum) exceed narrow/contained widths, forcing heading collisions and horizontal overflow.

4. **No shared review presentation.** The component does not reuse `SheetDetailsModal`/review sub-components (`CompactIdentifier`, `ReviewStageMarkers`, `PriorDecisionHistory`, `SettlementLabel`, `EvidencePreview`, `BalanceAmount`), so it diverges visually from the management review interfaces (Cost Center/Senior/Finance queue views) the owner requires.

## Affected Transactions

All transactions render, including rejected ones (so data completeness is not the defect), but the presentation is unreadable and inconsistent.

## Safety Boundaries

The reopened fix remains confined to Finance Holder read-only
presentation:

- `src/components/finance/CompletedSheetDetail.vue` — thin adapter over
  the shared sheet-details modal and review components.
- `src/components/finance/HolderAccountList.vue` — keep the ledger
  mounted, capture the originating link, restore focus on close.
- `src/components/finance/AccountLedgerTable.vue` — expose
  `data-sheet-id` on the sheet link for focus fallback only.
- `src/components/review/SheetDetailsModal.vue` — optional stacking
  override, mobile frame width, and tab-scroll reset. These are
  presentational shell changes; no review behavior, decision, or action
  capability changed.

No changes to:
- Financial semantics, settlement rules, or the aggregate movement (posted amount 36,000 IRR, posting count 1 are server-authoritative and unchanged).
- Authorization (strict read-only preserved; no new permissions).
- API contracts (`CompletedSheetDetail` payload shape unchanged).
- Schema or the demonstration dataset.
- Review-stage decisions, approvals, evidence metadata, or export
  behavior.
- The holder directory, account cards, ledger selection/filtering, or
  unrelated screens.
- `CompletedSheetDetailView.vue` (the standalone completed-sheet-history route remains unchanged).

## Verification Gap

Existing `CompletedSheetDetail.spec.ts` asserts data rendering (title, reference, transactions, decisions, evidence) but does not assert layout (no overlapping cells, compact identifiers, read-only absence of mutation controls beyond three button testids) or consistency with shared components. The product owner observed the visual failure in Chrome.

## Code Intelligence Path

Source-verified: `CompletedSheetDetail.vue` (template table + colSpan rows + scoped style), `SheetDetailsModal.vue` + `TransactionReviewCard.vue` + `TransactionInlineDetail.vue` + `CompactIdentifier.vue` + `ReviewStageMarkers.vue` + `PriorDecisionHistory.vue` + `SettlementLabel.vue` + `EvidencePreview.vue` + `BalanceAmount.vue` (shared review components and their props), `CompletedSheetDetail`/`CompletedSheetTransaction` types in `src/generated/api.ts` (2106-2173) and `src/types/api.ts` (1080). `AccountLedgerTable.vue` confirms `sheetDetailEligible`/`sheet` ledger-row shape used to open the detail.

## Reopened — owner visual review (2026-12-02)

**Status:** Reopened — confirmed defect.

The prior fix replaced the dense table with an independent card layout in
`CompletedSheetDetail.vue`, composed from small shared primitives
(`CompactIdentifier`, `ReviewStageMarkers`, `SettlementLabel`,
`BalanceAmount`, `EvidencePreview`). Owner review confirmed the result is
still not the established management-review presentation: the Finance
Holder completed-sheet detail must reuse the actual shared
`SheetDetailsModal` shell and `TransactionReviewCard` /
`TransactionInlineDetail` / `SheetApprovalsSummary`, not an independently
composed layout.

The reopened defect requires:

- The actual `SheetDetailsModal` adapter/slot architecture used by the
  Cost Center, Senior, and Finance queue views.
- Header title, compact reference, purchaser, created/completed dates,
  correct completed status, and the shared close control.
- Canonical `Transactions`, `Approvals`, `Overview`, and `History` tabs.
- Shared read-only transaction cards and inline expansion, one expanded
  transaction at a time.
- Authoritative description, expense date, transaction identity,
  revision, amount, final outcome, all three stage decisions, and
  evidence; contract-missing cost center and expense type keep the
  established unavailable presentation.
- Canonical status labels `sheets.status.completed` and
  `sheets.status.completed_with_rejections`; the previous `Active`
  fallback is incorrect.
- No approve/reject/return/edit/submit controls and no mutation request.
- The holder account ledger stays mounted with its selection, filters,
  pagination, and scroll position; closing restores focus to the
  originating sheet link.
- The shared modal and evidence preview layer above the holder modal
  without introducing another pointer-intercepting layer.

The prior browser evidence in `test.md` remains preserved historically,
but it is superseded for the presentation requirement because it verified
the independent layout rather than actual shared-component reuse.

## Resolution — shared-modal reuse (2026-12-02)

**Status:** Fixed; automated verification passed. Owner visual acceptance
is not claimed.

`src/components/finance/CompletedSheetDetail.vue` is now a thin
read-only adapter over the actual `SheetDetailsModal`,
`TransactionReviewCard`, `TransactionInlineDetail`,
`SheetApprovalsSummary`, and `EvidencePreview`:

- `SheetDetailsModalAdapter` identity carries the title, compact
  reference, purchaser, created/completed dates, and canonical
  `sheets.status.completed` / `sheets.status.completed_with_rejections`
  labels.
- Canonical `Transactions`, `Approvals`, `Overview`, and `History` tabs
  are used. The shared inline detail renders the three stage decisions
  and evidence. One transaction expands at a time.
- `CompletedSheetTransaction` is mapped to `TransactionSummary` /
  `TransactionDetail` without inventing contract-missing data: cost
  center and expense type keep the shared unavailable state; the
  completed-history payload's revision number remains visible; full
  revision identity, version, and capability fields are not fabricated.
- The Approvals tab renders the shared summary with honest unavailable
  stage aggregates because the contract carries no sheet-level
  `stageApprovedTotals`. History renders the established honest
  unavailable message.
- Overview shows server-authoritative counts, aggregate posted amount
  once, posting count, and completion date.
- `HolderAccountList.vue` keeps `AccountLedgerTable` mounted behind the
  shared modal, so the account selection, filters, pagination, and scroll
  position survive. Closing restores focus to the originating ledger
  sheet link (with a sheet-id fallback if the node was replaced).
- `SheetDetailsModal` gained an optional `zIndex` prop (default
  unchanged) so the teleported shared layer can sit above the holder
  modal without adding another pointer-intercepting layer.
- The shared shell now keeps its fixed frame usable at 391–640px
  (Pixel-class phones previously got `100vw - 140px`, about 272px) and
  resets the tab-content scroll position when switching tabs. Both are
  backward-compatible presentation corrections verified in the mobile
  journey.
- No mutation control or mutation request exists on the completed
  surface.

Verification evidence is recorded in `test.md`. Screenshots are under
`artifacts/visual-review/finance-holder-shared-sheet-modal/`.
