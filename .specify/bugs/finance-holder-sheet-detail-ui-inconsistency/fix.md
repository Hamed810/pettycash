# Bug Fix: finance-holder-sheet-detail-ui-inconsistency

**Slug:** `finance-holder-sheet-detail-ui-inconsistency`  
**Feature:** `011-finance-holder-settlement`  
**Status:** Reopened fix implemented — automated verification passed; owner visual review pending

## Reopened fix — actual shared review modal (2026-12-02)

The first fix below (independent card layout built from small shared
primitives) is preserved as history but was rejected by owner review. The
reopened requirement is the actual management-review presentation used by
the Cost Center, Senior, and Finance queue views.

### Implementation

`src/components/finance/CompletedSheetDetail.vue` is now a thin
read-only adapter:

- Renders the real `SheetDetailsModal` with a `SheetDetailsModalAdapter`.
- Uses the canonical `identity-meta`, `tab-transactions`,
  `tab-approvals`, `tab-overview`, `tab-history`, and `overlays` slots.
- Header: title, `CompactIdentifier` reference, purchaser, created and
  completed dates, canonical completed status, shared close control.
- Transactions: real `TransactionReviewCard` + `TransactionInlineDetail`
  with `readOnly = true`, `showActions = false`, `allowedActions = null`,
  and `detailStage = null`; one expanded card at a time.
- Maps the completed-history read model to `TransactionSummary` /
  `TransactionDetail` only for fields the shared card and inline detail
  render. Cost center and expense type remain in the shared unavailable
  state; no full revision identity, version, or capability is invented.
  The authoritative revision number is shown beside each shared card.
- Decisions: chronological `decisionHistory` when present, otherwise the
  latest per-stage decisions; all three stages render through the shared
  inline detail.
- Evidence: `FinanceEvidenceMetadata` mapped to the shared `Evidence`
  shape for `EvidencePreview`; the contract does not carry
  transaction/revision linkage, so those technical relation fields are
  empty and never displayed.
- Approvals: real `SheetApprovalsSummary` with honest unavailable stage
  aggregates; no client-side substitution for the missing server
  aggregate.
- Overview: counts, aggregate posted amount once, posting count, and
  completion date from server fields only.
- History: established honest unavailable state; no invented history.

### Context and stacking

- `HolderAccountList.vue` no longer unmounts `AccountLedgerTable` while
  the shared sheet modal is open. The ledger selection, filters,
  pagination, and scroll position remain mounted behind it.
- Closing the sheet modal focuses the originating ledger sheet link, with
  a `data-sheet-id` fallback if the node was replaced.
- `AccountLedgerTable.vue` exposes `data-sheet-id` on the sheet link for
  that fallback.
- `SheetDetailsModal.vue` accepts an optional `zIndex` prop (default
  unchanged) so the teleported shared layer renders above the holder
  modal. The evidence preview stays inside the shared modal's stacking
  context, so no additional pointer-intercepting layer is introduced.
- The shared shell keeps its fixed frame at 391–640px
  (`calc(100vw - 32px)`), fixing the Pixel-class 412px case that
  previously collapsed to `100vw - 140px`; switching tabs also resets the
  tab-content scroll offset so Approvals/Overview start at their first
  row.
- The existing recharge-dialog pointer-events correction is untouched.

### Files changed by the reopened fix

- `src/components/finance/CompletedSheetDetail.vue`
- `src/components/finance/HolderAccountList.vue`
- `src/components/finance/AccountLedgerTable.vue` (`data-sheet-id` only)
- `src/components/review/SheetDetailsModal.vue` (optional `zIndex`,
  391–640px fixed frame, tab-scroll reset)
- `tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts`
- `tests/Frontend/Component/Finance/HolderAccountList.spec.ts`
- `tests/Frontend/Component/SheetDetailsModal.spec.ts`
- `tests/E2E/finance-manager.spec.ts`
- `tests/E2E/finance-holder-browser-verify.spec.ts`
- `tests/E2E/finance-holder-screenshot.spec.ts`

No API, schema, authorization, financial-calculation, settlement,
fixture, or database change was made. `CompletedSheetDetailView.vue`
remains unchanged.

### Financial / authorization preservation

- Posted amount and posting count remain server-authoritative and render
  once at sheet scope.
- All approved and rejected transactions remain present.
- Strict read-only: no approve/reject/return/edit/submit control, and
  the browser journey records zero PettyCash OCS mutation requests.
- No financial or authorization boundary changed.

---

## Historical first fix (superseded)

## Root cause

`src/components/finance/CompletedSheetDetail.vue` rendered an independent dense ten-column `<table>` (Reference, Revision, Description, Expense date, Amount, Final outcome, Cost Center, Senior Manager, Finance Manager, Evidence) with `overflow-x: auto`, `table-layout: fixed`, and fixed `min-width` columns totaling ≈1,060px.

Defects in the live implementation:

1. **Malformed / overlapping settlement rows.** Each transaction row was followed by a posting row emitting **11 `<td>` cells** (`colSpan="6"` + label + value + amount + balance + 2 empty) against a 10-column header, and rejected rows emitted a `<td colspan="4">` inside a 6-cell span. Cell count per row was inconsistent with the header/`<colgroup>`, producing malformed, overlapping table geometry.
2. **Unreadable identifiers/descriptions.** `reference` and `description` rendered as plain text in fixed-width columns with `overflow-wrap: anywhere`, forcing long identifiers/descriptions to wrap or clip instead of using the shared `CompactIdentifier` (first-8…last-4 truncation, full value in `title`/`aria-label`).
3. **Overlapping column headings / horizontal overflow.** Ten fixed minimum-width columns exceeded narrow/contained widths, forcing heading collisions and horizontal document overflow.
4. **No shared review presentation.** The component did not reuse `SheetDetailsModal`/review sub-components, so it diverged visually from the management review interfaces (Cost Center/Senior/Finance queue views) the owner requires reused.

All transactions (including rejected ones) were present, so data completeness was not the defect — the presentation was unreadable and inconsistent.

## Fix

Rewrote `src/components/finance/CompletedSheetDetail.vue` to present the settled sheet read-only using the existing shared review sub-components (no new visual system, no `TransactionReviewCard` — that expects `TransactionSummary`/`activeRevision` and would require inventing fields the finance sheet payload does not carry):

- Sheet header: title + compact reference (`CompactIdentifier` for the reference, full value in `title`/`aria-label`).
- Sheet meta: reference, title, purchaser, status, created/completed dates, total/approved/rejected counts, **sheet-level** aggregate posted amount (`BalanceAmount` once) and posting count — presented at sheet scope, not implied per-transaction.
- Transactions: one card per transaction (approved and rejected) with compact reference + revision, description, expense date, amount (`BalanceAmount`), shared `SettlementLabel` outcome, and `ReviewStageMarkers` showing the actual Cost Center / Senior / Finance decisions (`tx.decisions`, cast to `ReviewStageDecisions`).
- Evidence: per-transaction "Open evidence" buttons driving the existing `EvidencePreview` overlay (mounted once, `v-model:open`, documents + index for 1/N navigation), read-only.
- Posting info (date/amount/balance-after) shown only where `tx.posting` exists; genuine per-transaction posting preserved.
- Strict read-only: no approve/reject/return/edit/submit controls; no financial mutation; no authorization expansion.
- Layout: contained scrolling, no fixed column widths or `overflow-x: auto`, `overflow-wrap: anywhere`, logical alignment properties (`margin-inline-start`) for RTL/LTR, responsive single-column meta at ≤390px, light/dark via theme variables, no horizontal document overflow.
- Closing (`closeDetail` → `store.closeCompletedSheet()` + `emit('close')`) restores the account ledger (the caller toggles `sheetDetailOpen`, re-showing `AccountLedgerTable` with the selected account, filters, pagination and scroll position).

## Files changed

- `src/components/finance/CompletedSheetDetail.vue` — replaced the dense table with shared read-only review sub-components; removed the broken table/colSpan posting rows.
- `tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts` — aligned test `decisions` data to the real `Decision` schema field (`decision` not `value`); added three `finance-holder-sheet-detail-ui-inconsistency` regression tests.

## Shared review components reused

- `CompactIdentifier` (sheet + transaction references)
- `ReviewStageMarkers` (Cost Center / Senior / Finance decisions)
- `SettlementLabel` (settled / rejected outcome per transaction)
- `BalanceAmount` (amounts, sheet-level posted amount once)
- `EvidencePreview` (evidence overlay)
- `formatSheetDate` / `formatSheetDateTime` (date formatting)

None of these shared components were modified; reuse is backward-compatible.

## Financial / authorization preservation

- Posted amount (36,000 IRR) and posting count (1) remain server-authoritative; presented once at sheet scope, not per-transaction.
- All transactions including rejected ones render; no data invented.
- Strict read-only: no approve/reject/return/edit/submit; no financial mutation; no authorization expansion.
- No change to API contracts (`CompletedSheetDetail` payload shape unchanged), settlement rules, schema, or the demonstration dataset.
- `CompletedSheetDetailView.vue` (standalone completed-sheet-history route) unchanged.

## Regression tests added

`tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts`:

1. `finance-holder-sheet-detail-ui-inconsistency: renders sheet and transaction references as compact identifiers` — sheet reference and every transaction reference render as `CompactIdentifier` with the full value in `title`/`aria-label`.
2. `finance-holder-sheet-detail-ui-inconsistency: presents sheet-level aggregate posted amount and posting count once` — posted amount and posting count render and the posted-amount label appears exactly once (sheet scope).
3. `finance-holder-sheet-detail-ui-inconsistency: shows shared settlement outcome per transaction` — one `settlement-label-settled` (approved) and one `settlement-label-rejected` (rejected); text contains "Settled" and "Rejected; not settled".

Pre-existing assertions retained: header data, all transactions, amounts, rejected row without posting row, evidence button / no-evidence, no mutation controls, error state, close emits `close`.

## Verification actually executed

- `npx vitest run tests/Frontend/Component/Finance/CompletedSheetDetail.spec.ts` — 14 passed (11 pre-existing + 3 new).
- Full finance component suite: 85 passed across 8 files.
- `npx vue-tsc --noEmit` — clean (cast at the `ReviewStageMarkers` boundary for the schema/type mismatch).
- `npx eslint src tests/Frontend` — exit 0 (0 errors).
- `npx stylelint` on changed `.vue` files — clean.
- `npm run build` — `✓ built in 8.53s`.

## Browser verification (blocked)

Journeys C (settled sheet → shared read-only detail → close → original ledger), D (expand → evidence → close → return), E (mixed/fully approved details) and F (desktop/mobile, Persian RTL, English LTR) require a signed-in Chrome session against the live lab (`channel: 'chrome'`). The `pettycash-e2e` credentials do not authenticate against the running lab instance (sign-in remains on `/login`); no browser journey could be executed and no screenshots captured under `artifacts/visual-review/finance-holder-regression-fixes/`. See fix.md for the environment blocker detail.

## Spec Kit status

`fixed` — implementation and unit/static verification complete. Not marked `verified` because the mandatory browser reproduction (read-only shared sheet-detail presentation visibly replacing the broken table in Chrome) could not be executed due to the environment sign-in blocker above.
