# Bug Fix Report

- **Bug slug**: manager-effective-decision-unknown-indicator
- **Assessment verdict (pre-fix)**: valid
- **Severity**: low
- **Fix model**: Kilo
- **Status after post-fix verification**: fix applied, pending bug-test
- **Related bug**: manager-historical-decision-projection (B02, `verified`) — this is a follow-up;
  B02's records are preserved unchanged. B03 is untouched.

## Pre-fix reproduction rerun

Reproduced by source inspection and the new regression tests.

- `ReviewStageMarkers.vue::presentationFor()` mapped `null`/absent to "No decision yet"; there was no
  "unavailable" state, so an `undefined` projection rendered identically to `[]`.
- `stageDecisionsFor()` in all three views returned all-`null` for an `undefined` projection.
- Reproduced by: the new tests assert `reviews.decisionStage.unavailable` for an `undefined`
  projection; they fail on the pre-fix source (which rendered `reviews.decisionStage.noDecision`).

## Root cause

The compact indicator had only a decided/undecided vocabulary; the projection-level "unknown" state
was not representable, so FR-094's `undefined` ("not delivered") collapsed into "No decision yet".

## Fix applied

- **Production files changed**:
  - `src/components/review/ReviewStageMarkers.vue` — added a distinct `'unavailable'` per-stage
    value; `presentationFor('unavailable')` → glyph `?`, label `reviews.decisionStage.unavailable`,
    class `unknown`; added a dashed, unfilled marker style (distinct shape, not colour alone) and a
    forced-colors variant. No layout/dimension/typography change.
  - `src/views/reviews/CostCenterQueueView.vue`, `SeniorQueueView.vue`, `FinanceQueueView.vue` —
    `stageDecisionsFor()` returns `'unavailable'` for every stage when `effectiveDecisions === undefined`;
    `[]` still yields `null` ("No decision yet"); effective decisions unchanged.
  - `l10n/en.json`, `l10n/en.js` — `reviews.decisionStage.unavailable` = "Decision status unavailable".
  - `l10n/fa.json`, `l10n/fa.js` — `reviews.decisionStage.unavailable` = «وضعیت تصمیم هنوز دریافت نشده است».
- **Three states**: effective decision → decision marker; `[]` → "No decision yet"; `undefined` →
  "Decision status unavailable". `undefined` is never synthesized and never implies approval/rejection/
  absence.
- **Symptom addressed**: the compact card now distinguishes an undelivered projection from a delivered
  empty one.
- **Scope discipline**: no backend, API-contract, database, authorization, financial-rule, workflow, or
  specification change. No card redesign. B01 not touched. B03 unchanged.

## Post-fix reproduction rerun

- Verdict: **fixed (pending bug-test)** — the new regression tests exercise all three states across the
  component and all three reviewer roles; see test.md.
- Remaining uncertainty: none.

## Risks & considerations

- Historical decisions remain available; effective indicators unchanged for delivered projections.
- `effectiveDecisions` optional; `undefined` handled distinctly.
- No financial/settlement rule touched.
- B02/B03 fixes preserved; this only adds the missing "unknown" state.

## Contract change checklist

- [ ] affected
- [x] **not affected** — no API request/response, error code, or payload field added/removed/renamed.

## Final status

- [ ] verified
- [x] **partial**
- [ ] failed

## Report

Partial: the unknown-indicator correction is applied and pending the bug-test stage.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(ReviewStageMarkers.vue, the three queue views, l10n); tests=executed (8 specs, 293 passing) — see
test.md.