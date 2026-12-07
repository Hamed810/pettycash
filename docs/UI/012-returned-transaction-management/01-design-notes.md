# UX-012-01 — Purchaser Returned Transactions Workspace — Design Notes

**Feature:** 012-returned-transaction-management
**Design package:** UX-012-01 (US1 only)
**Work type:** Standalone interactive UX prototype (design activity, not implementation)
**Artifact:** `docs/UI/012-returned-transaction-management/01-purchaser-returns.html`
**Owner visual approval status:** **APPROVED (2026-12-04)** — see the canonical record in `specs/012-returned-transaction-management/plan.md` (Constitution VII) and §11 below.

---

## 1. Purpose and scope

This package is a high-fidelity, self-contained HTML prototype for product-owner
visual review of the US1 *Purchaser Returned Transactions Workspace*. It is a
design artifact only. It is **not** application implementation, technical
planning, or a change to any specification, contract, schema, permission, or
workflow rule.

In scope: the single returned-transactions workspace (list, four summary cards,
search/filter/sort/pagination, six-column desktop table, mobile card reflow,
fa/en RTL/LTR, and the required demonstration states).

Out of scope (explicitly not started): the correction form (US2), the reviewer
re-review redesign (US3), revision comparison (US4), `speckit.plan`,
`speckit.tasks`, and implementation.

---

## 2. Requirement-to-design traceability

| Requirement | Design element in the prototype |
|---|---|
| FR-012-001 (list every returned transaction, one per transaction) | Six-column table + mobile cards render one row/card per returned transaction from a single fixture set. |
| FR-012-002 (exactly four primary summary cards) | `#summaryGrid` renders exactly four cards: Total, Cost Center, Senior, Finance. |
| FR-012-003 (search, filter, sort, pagination; state preserved across round trip) | Toolbar (search, stage, cost center, date range, sort) + pager; view/correct round trip is simulated without resetting `state`. |
| FR-012-004 (transaction + owning sheet identity) | Column 1 (transaction id) and Column 2 (sheet title + sheet id). |
| FR-012-005 (description, amount+currency, cost center) | Column 1 description; Column 2 cost center; Column 3 amount + currency code. |
| FR-012-006 (returning stage) | Column 4 stage badge (text label, not color-only). |
| FR-012-007 (returning reviewer identity + role) | Column 4 reviewer name + role text. |
| FR-012-008 (return reason + timestamp) | Column 5 reason; Column 4 timestamp. Long reasons wrap (`overflow-wrap:anywhere`, `.reason-text.long`). |
| FR-012-009 (View always; Correct only when authorized) | `actionsHtml()` always emits View; Correct/Continue only when `canCorrect`; otherwise a "Correction not authorized" text note. |
| FR-012-010 (loading/empty/error/permission states) | `renderState()` implements loading (spinner), empty, error+retry, permission-restricted (no data). |
| FR-012-011 (fa RTL / en LTR, 390px no scroll, keyboard, not color-only) | Language switch, `dir`/`lang` toggle, card reflow at ≤720px, `:focus-visible` outline, text+icon indicators. |
| FR-012-012 (server-authoritative actions; refetch on 409/422/404) | Represented as a design note; the prototype uses local fixtures only and models the "stale action disappears after refetch" via the simulated round trip. Not runtime-enforced here. |
| FR-012-013 (do not infer permission from sheet status) | Row actions read the row's own `canCorrect` only; sheet status is not consulted. |
| FR-012-014 (four cards count distinct transactions by latest return stage, once) | `summaryCounts()` counts each fixture once by its `stage`; no revision duplication in fixtures. |
| FR-012-015 (draft stays counted; success removes; fail keeps) | `hasDraft` rows remain counted; `resubmit('success')` adds to `removed` (drops count); `resubmit('fail')` leaves count. |
| FR-012-016 (counts independent of search/filter/sort/pagination) | `summaryCounts()` reads `currentRows()` only, never the filtered/sorted/paged set. |
| FR-012-017 (three stage counts sum to total; zero stage shows 0) | Total = cc + senior + finance by construction; `zeroCount` demo shows a 0 card. |
| FR-012-018 (card selects stage filter / Total clears; preserve unrelated; reset page) | `selectCard()` sets/clears `stage`, preserves other filters, resets `page=1`. |
| FR-012-019 (no monetary aggregation; draft at transaction level; no new status) | Cards show counts only, never money; draft is a per-row badge; no new workflow status introduced. |
| FR-012-080–083 (preserve rules; localizable; no API/DB/permission change) | Prototype is local-only, uses existing visual language, adds no endpoint/schema/permission. |
| SC-012-001 (all returned transactions discoverable with correct context) | Search covers description + transaction id + sheet id; full identity/return context per row. |
| SC-012-009 (fa RTL desktop+390px, en LTR, keyboard, no h-scroll) | Verified in browser (see §6). |
| SC-012-011 (four cards, sum invariant, counts stable, card applies/clears filter) | Verified in browser (see §6). |

---

## 3. Interaction rules

- **Summary cards.** Selecting a stage card sets `stage` to that stage and applies the
  stage filter; selecting **Total** clears the stage filter. Unrelated filters
  (search, cost center, date range, sort) are preserved. Pagination resets to page 1.
  Selected state is shown with a check glyph, a border, and the text "Selected"
  (never color alone). Counts never change with search/filter/sort/pagination.
- **Toolbar.** Search matches expense description, transaction id, and sheet id.
  Filters: returning stage, cost center, return date range. Sort defaults to
  most-recent-return-first. "Clear filters" resets all facets and returns to page 1.
  The result count reflects the filtered set.
- **Row actions.** `View` opens a read-only detail dialog. `Correct` (or
  `Continue Correction` when a draft exists) opens the correction dialog. When
  correction is not authorized, only `View` is shown plus a "Correction not
  authorized" note — no correction action.
- **Round trip.** View/correct open a dialog over the workspace; closing it returns
  to the same search/filter/sort/page (state is never reset).
- **Simulated resubmission.** Success removes the transaction from the current set
  and updates counts; failure keeps it counted and shows an error toast.
- **Demo state bar.** A non-product control selects the required demonstration
  states (see §5).

---

## 4. Visual references reused

- `docs/UI/pettycash-finance-holder-prototype-v3.html` — overall shell, top bar,
  sidebar, panel, table, pager, modal, toast, and token palette.
- `src/views/reviews/ReturnsQueueView.vue` — breadcrumb pattern, panel header,
  refresh action, loading/error/empty state shape, pagination.
- `src/views/sheets/SheetListView.vue` — toolbar layout, filter field pattern,
  result count, numbered pager window (5), card surface treatment.
- `src/views/transactions/TransactionListView.vue` — column vocabulary and the
  latest-decision/actor presentation style.
- `src/components/shared/ResponsiveTable.vue` — one data set rendered as a desktop
  `<table>` and a mobile card list (no horizontal scroll at 390px).
- `src/components/shared/StatusBadge.vue` — quiet tinted status pill palette
  (amber cost-center, review purple senior, green finance) with text labels.
- `src/l10n.ts` + `l10n/fa.json` — exact Persian/English labels reused where they
  exist (`navigation.*`, `reviews.returnsQueue`, `reviews.stage.*`,
  `common.refresh/retry/loading/view/edit/previous/next`, `transactions.*`).

No new design system is introduced; the prototype reuses the existing Pettycash
visual language and Nextcloud-compatible conventions.

---

## 5. Demonstration scenarios (selectable in the prototype)

1. Normal populated workspace.
2. Active search and filters.
3. Zero filtered results.
4. No returned transactions (empty).
5. Loading.
6. Error with retry.
7. Permission restricted (no data disclosed).
8. Zero-count stage card (Finance = 0; counts still sum to total).
9. Transaction with a correction draft (Continue Correction).
10. Transaction without correction permission (View only).
11. Successful simulated resubmission (transaction removed, counts updated).
12. Failed simulated resubmission (transaction stays counted).

All fixtures are local and fictional; no network or API calls are made.

---

## 6. Proposed design choices

- Exactly four primary cards in one row on wide screens; counts only, no money.
- Six desktop columns in the approved order; the return reason is its own column
  and wraps for long text.
- A distinct **correction-draft** badge (pencil + text) that is separate from the
  **return-stage** badge and from any workflow status.
- View-only rows state "Correction not authorized" in text rather than hiding the
  action silently.
- Mobile reflows each transaction into a labelled card at ≤720px (verified at 390px).
- Meaning is carried by text and glyphs (badges, check marks, "Selected"), not by
  color alone; a visible `:focus-visible` outline supports keyboard use.

---

## 7. Known technical limitations / data-availability notes

Recorded for subsequent Spec Kit planning. The prototype does **not** assume these
fields already exist in the returns-queue response:

- **Returning reviewer display name and role-at-return** per row — the current
  `GET /returns` queue summary may not carry reviewer identity/role; the prototype
  shows it from fixtures and flags it as a data-availability dependency.
- **Return reason text** per row — may require the return event/decision detail,
  not only the queue summary.
- **Correction-draft presence flag** per row — the queue summary may not expose a
  per-transaction "has unsubmitted draft" boolean.
- **Per-row `canCorrect` capability** — must come from server-authoritative
  `allowedActions`; the prototype models it per fixture and does not infer it from
  sheet status (FR-012-013).
- **Return timestamp** — assumed available on the return event; confirm in contract.
- The prototype is a visual/interaction model only; it does not enforce
  server-authoritative capabilities, `409/422/404` refetch, or resubmission rules
  at runtime (those are backend responsibilities per FR-012-012/024/080).

These are recorded as limitations, not resolved by expanding the API.

---

## 8. Verification summary

See §6 of the final report for the actual browser checks and screenshot paths.
Owner visual approval remains **PENDING**.

---

## 9. Revision 2 — bounded refinement (owner feedback)

Owner approved overall structure; final visual acceptance remains **PENDING**. This
revision preserves the original prototype and refines it incrementally.

| ID | Change | Before → After |
|----|--------|----------------|
| R1 | Compact summary cards | padding 16/17px, value 30px → padding 11/14px, value 26px, tighter gaps; still exactly four cards, count hierarchy, accessible selected state, independent counts, same filter interactions. |
| R2 | Toolbar density | 6-col grid (7 controls wrapped) → 7-col grid, gap 8px, height 35px; all controls preserved (search, stage, cost center, date range, sort, clear, result count); no clipping. |
| R3 | Table readability | reviewer name 11px/600 → 13px/650 darker; role 11px → 12px; timestamp moved to `.cell-sub--time` 12px darker with line-height; six columns, reason access, ids, draft flags, actions unchanged. |
| R4 | Mobile summary | 1 column at ≤720px → 2×2 grid at 390px; labels wrap, counts prominent, selected state visible, no overflow. |
| R5 | Localized date selection | native ISO date + localized hint: Persian calendar (e.g. «۸ آذر ۱۴۰۵») with Persian digits for fa, Gregorian «November 29, 2026» for en; filtering uses equivalent ISO dates → identical results across languages. |
| R6 | Currency-safe amounts/sort | removed cross-currency `amountMinor` comparison; added subordinate currency selector; amount sort only within one selected currency (others in date order); explanatory note when no currency chosen; date sort preserved for mixed currencies; fraction digits localized. No conversion/rates invented. |
| R7 | English fixture localization | cost centers now use stable ids (`tech/central/lab/support`) for filtering with localized display labels; language switch preserves the selected cost-center filter. |
| R8 | Permission/loading/error disclosure | `render()` now handles data-sensitive modes first: permission hides summary, result count, toolbar and empties rows/cards (no hidden populated content); loading/error show non-authoritative «—» placeholders and hide the result count. |
| R9 | Active-filter demo both languages | demo term is language-aware (`تجهیزات`/`equipment`); switching language while the demo is active re-maps only the demo term and never rewrites ordinary user search text. |

### Revised verification (rev2)
40/40 targeted Playwright checks passed in Google Chrome (channel `chrome`): R1–R9 plus
affected existing behavior (card independence, resubmit success/fail, keyboard focus,
no 390px overflow in both languages, zero console errors). Revised screenshots in
`screenshots/rev2/` (8 files). Original `screenshots/*.png` preserved.

### Remaining limitations (unchanged + rev2)
- The native date-picker popup follows the browser locale; the prototype presents the
  selected value in the active calendar (Persian/Gregorian) and filters on the
  equivalent ISO date. Exact in-popup Jalali calendar interaction would require an
  external date-picker dependency, which is intentionally not added (self-contained).
- Data-availability limitations in §7 still apply (reviewer identity/role, return
  reason, draft flag, per-row capability, return timestamp are fixtures, not assumed
  present in the returns-queue response).
- This model does not support image input; no pixel-level visual inspection is claimed.

---

## 10. Revision 3 — final bounded refinement (R10–R15)

Owner approved the remaining six refinements; final visual acceptance remains **PENDING**.

| ID | Change | Result |
|----|--------|--------|
| R10 | Filter-toolbar alignment | `align-items:start` with fixed label height; search min 200px; currency sub-select nested under sort with an associating inline border; date hints / sub-control no longer break the input baseline; intentional 2-col wrap ≤1200px and 1-col ≤720px; no clipped controls, no overflow. |
| R11 | Transient notification lifecycle | Added `clearToast()` (cancels timer, hides, resets); invoked on language switch and demonstration-state change; permission state clears any prior message; new success/error messages for the current operation are preserved. |
| R12 | Exact fractional formatting | `nf(n, opts)` now forwards options to `Intl.NumberFormat`; `fmtMoney` keeps minor-unit precision incl. leading/trailing zeros and negatives; verified en + fa. |
| R13 | Pagination after resubmission | `render()` clamps `state.page` to the available range **before** slicing; page 3 of 12 (size 5) with both rows resubmitted → 10 remain, page becomes 2, five rows shown, range 6–10 of 10; final removal → empty state; failed resubmit unchanged; unrelated filters preserved. |
| R14 | Correct visual evidence | 10 fresh screenshots captured only after asserting `documentElement.lang`/`dir`; no stale toasts; mobile transaction-card shots are element captures showing info, reason, actions. Prior evidence preserved. |
| R15 | Persian date-picker planning handoff | Obligation recorded in §11; no custom calendar or dependency added. |

### R15 planning obligation (handoff to Spec Kit planning)
The production Persian interface **must** provide Persian-calendar (Jalali) date
selection consistent with established Pettycash conventions; the English interface
**must** provide Gregorian date selection; equivalent selected dates **must** produce
equivalent filtering results. During the subsequent authorized Spec Kit planning
stage, verify whether an existing production date-selection component or utility is
available and suitable and reuse it rather than building a new one. The prototype's
native `<input type="date">` plus localized date hint is a **documented demonstration
limitation**, not final production acceptance. This mission does not modify the
feature specification.

### Rev3 verification
50/50 targeted Playwright checks passed in Google Chrome (channel `chrome`):
R12 exact formatting (en + fa, incl. negatives), R13 pagination regression, R11
notification lifecycle, R10 toolbar at 1440/1024 + baseline-with-hint, R14
language/direction-correct screenshots, zero console errors. Screenshots in
`screenshots/rev3/` (10 files). Earlier `screenshots/` and `screenshots/rev2/`
evidence preserved.

---

## 11. UX-012-01 approval record

- **Status:** UX-012-01 Revision 3 — **final owner visual approval granted**.
- **Approval date:** 2026-12-04.
- **Scope of approval:** the UX-012-01 Revision 3 purchaser returned-transactions
  workspace prototype (`01-purchaser-returns.html`) and its `screenshots/rev3/`
  evidence. The approved UX-012-01 HTML and screenshots are not to be modified.
- **Remaining production planning obligations (not part of this approval):**
  - Persian-calendar (Jalali) date selection in production, reusing the existing
    `CalendarDatePicker.vue` if suitable (verify during authorized Spec Kit planning).
  - Responsive filter-toolbar layout based on available content width, including the
    observed issue at 1201px.
  - Existing API data-availability and full-dataset filtering limitations.
- **Prototype approval is not production acceptance.** Final production acceptance
  remains a separate owner gate.