# Bug Assessment: Returned sheet indicator truncated and label too long

- **Slug**: sheet-returned-indicator-truncation
- **Created**: 2026-12-11T21:00:00Z
- **Source**: pasted text (product owner live inspection)
- **Verdict**: valid
- **Severity**: medium

## Report (verbatim)

The English indicator is truncated as "Contains returned tr..." and has insufficient visual prominence.

## Symptom

The `sheets.returnedTransactions` translation ("Contains returned transactions") is too long for the available inline space. The CSS at `SheetListView.vue:1689-1693` clamps the text to `max-inline-size: 18ch` with `text-overflow: ellipsis`, producing a truncated, unreadable label ("Contains returned tr..."). The Persian translation ("تراکنش برگشتی موجود") is also long and subject to the same truncation.

## Reproduction

1. Open the Sheets list.
2. Locate a sheet containing one or more transactions awaiting purchaser correction.
3. Observe the returned-transaction indicator next to the sheet identity.

## Suspected Code Paths

- `src/views/sheets/SheetListView.vue:491-499` — indicator markup renders `t('pettycash', 'sheets.returnedTransactions')` as visible text.
- `src/views/sheets/SheetListView.vue:1689-1693` — `.sheet-identity__returned-text` clamps `max-inline-size: 18ch` with `text-overflow: ellipsis`.
- `l10n/en.json:675` — `"sheets.returnedTransactions": "Contains returned transactions"`.
- `l10n/fa.json:816` — `"sheets.returnedTransactions": "تراکنش برگشتی موجود"`.

## Root Cause Hypothesis

Confidence: high. The indicator label was carried over from the standalone Returns Queue UX where more horizontal space was available. In the compact Sheets row, `18ch` is insufficient for "Contains returned transactions" (29 chars) or its Persian equivalent. The label should be shortened to "Returned" / "دارای برگشتی" and the truncation clamp removed so the full label is always visible.

## Proposed Remediation

**Preferred**:
1. Change `l10n/en.json:675` to `"sheets.returnedTransactions": "Returned"`.
2. Change `l10n/fa.json:816` to `"sheets.returnedTransactions": "دارای برگشتی"`.
3. Remove `overflow: hidden; text-overflow: ellipsis; max-inline-size: 18ch` from `.sheet-identity__returned-text` so the compact label always renders fully.
4. Keep the warning presentation conventions (alert icon + text) and three-state data semantics unchanged.
5. Do not change the indicator data source (`fetchAllReturnsQueue()` / `returnedSheetIds`).

**Files likely to change**:
- `src/views/sheets/SheetListView.vue`
- `l10n/en.json`
- `l10n/fa.json`

**Tests to add or update**:
- Vitest component test asserting the indicator text renders "Returned" (en) / "دارای برگشتی" (fa) without ellipsis truncation.

## Risks & Considerations

- Short label change is covered by the catalog-completeness gate (same key, different value).
- No API, database, authorization, or financial-rule changes.
- Do not alter three-state semantics (confirmed returned / confirmed absence / unavailable).

## Open Questions

- None.