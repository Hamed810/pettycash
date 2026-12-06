# Bug Fix Report

- **Bug slug**: manager-historical-decision-projection
- **Assessment verdict (pre-fix)**: valid
- **Severity**: high
- **Fix model**: Kilo
- **Status after post-fix verification**: fix applied, pending bug-test
- **Related bug**: finance-revision-decision-gating (B03) — shared root cause; B03's action-gating fix is applied separately in its own fix report.

## Pre-fix reproduction rerun

Reproduced by source inspection (no runtime; this is a static-first fix).

- `stageDecisionsFor()` in all three manager queue views derived the per-stage card indicator from the
  full `decisions[]` history plus a `latestDecision` fallback, so a superseded-revision approval
  presented as the effective current decision (FR-012-046 / FR-050 / FR-094 / FR-009-043 violation).
- `TransactionInlineDetail.vue` grouped the full `decisions[]` by stage with no effective/historical
  distinction, so a superseded approval appeared as a current decision in the expanded history.
- The authoritative `effectiveDecisions` projection (FR-094) was consumed only by the purchaser
  `TransactionSurface.vue`, never by the manager surfaces.
- Reproduced by: the new regression tests (see test.md) fail on the pre-fix source; the pre-fix
  indicator read `reviews.outcome.approved` from a superseded `decisions[]` entry where the active
  revision had no effective decision.

## Root cause

The manager surfaces used the transaction's complete `decisions[]` history (and `latestDecision`) as
the source for the effective stage indicator. `Decision` carries no revision attribution
(`src/types/api.ts`), so a superseded-revision decision was indistinguishable from a current one and
presented as effective. The server already computes the correct active-revision projection
(`effectiveDecisions`, FR-094); the frontend simply did not consume it.

## Fix applied

- **Production files changed**:
  - `src/views/reviews/CostCenterQueueView.vue` — `stageDecisionsFor()` now sources the per-stage
    indicator exclusively from `effectiveDecisions` (active revision; RETURN excluded). No
    `latestDecision`/`decisions[]`/`managerDecision` fallback.
  - `src/views/reviews/SeniorQueueView.vue` — `stageDecisionsFor()` sources from `effectiveDecisions`
    (detail read, with the patched `result.transaction` as fallback); removed the now-unused
    `latestCostCenterDecision()` helper. `latestSeniorDecision()` is retained because it still feeds
    the `seniorState` presentation state (not the effective indicator).
  - `src/views/reviews/FinanceQueueView.vue` — `stageDecisionsFor()` sources from `effectiveDecisions`
    (detail read, with the patched entry as fallback).
  - `src/components/review/TransactionInlineDetail.vue` — keeps the full `decisions[]` history
    (never deleted); adds a per-stage "Latest effective outcome" line sourced from `effectiveDecisions`
    so the effective decision is distinguishable from history; shows an honest "Not provided by the
    server" note when `effectiveDecisions === undefined` (never synthesized). No change to
    `PriorDecisionHistory.vue` or `l10n/en.json` (reused existing keys).
- **`[]` vs `undefined`**: `[]` = delivered, no effective decision (no note, no effective line);
  `undefined` = not delivered (honest unknown note). Never treated as equivalent; never synthesized
  from `decisions[]`; `latestDecision` never infers effectiveness.
- **Symptom addressed**: historical/superseded approvals no longer present as the effective current
  decision; current active-revision approvals render correctly; history stays visible.
- **Scope discipline**: no backend, API-contract, database, authorization, financial-rule, workflow,
  or specification change. No manager UI redesign. B01 not touched.

## Post-fix reproduction rerun

- Verdict: **fixed (pending bug-test)** — the new regression tests exercise the original symptom
  (superseded CC/Senior/Finance approvals, returned-revision resurrection, `undefined` vs `[]`,
  `latestDecision` ignored) against the fixed source; see test.md for executed results.
- Remaining uncertainty: none for the indicator projection. The compact card marker has no distinct
  "unknown" glyph (it shows "No decision yet" for an undelivered projection); the honest unavailable
  presentation lives in the expanded detail. This is a presentation limitation, not a correctness gap.

## Risks & considerations

- Historical display is preserved (FR-012-046, FR-012-064); only the effective indicator changed.
- `effectiveDecisions` is optional; consumers treat `undefined` as "not yet delivered" and never
  synthesize from `decisions[]` (FR-094).
- No financial/settlement rule touched.
- Shared root cause with B03; B03's `financeCardDecided()` gating fix is documented in its own report.

## Contract change checklist

- [ ] affected
- [x] **not affected** — no API request/response, error code, or payload field added/removed/renamed;
  the existing `effectiveDecisions` field is consumed as-is.

## Final status

- [ ] verified
- [x] **partial**
- [ ] failed

## Report

Partial: the shared indicator correction is applied and pending the bug-test stage, which will
independently assess whether the original symptom no longer reproduces and confirm terminal status.

---

Code intelligence: CGC=not needed (known symbols/paths; cross-component flow verified in source);
Serena=not needed (exact symbols read from source); Context7=not needed; source=verified
(CostCenterQueueView.vue, SeniorQueueView.vue, FinanceQueueView.vue, TransactionInlineDetail.vue,
TransactionReviewCard.vue, ReviewStageMarkers.vue, api.ts); tests=executed (5 targeted specs, 194
passing) — see test.md.