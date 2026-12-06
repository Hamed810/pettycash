# Bug Fix Report

- **Bug slug**: finance-revision-decision-gating
- **Assessment verdict (pre-fix)**: valid
- **Severity**: high
- **Fix model**: Kilo
- **Status after post-fix verification**: fix applied, pending bug-test
- **Related bug**: manager-historical-decision-projection (B02) — same shared root cause; the
  indicator correction is implemented and verified in B02's report and is not duplicated here.

## Pre-fix reproduction rerun

Reproduced by source inspection (no runtime).

- `financeCardDecided()` returned `true` when `entry.latestDecision?.stage === 'FINANCE'` or when the
  full `decisions[]` contained any `FINANCE` entry, regardless of revision. A Finance decision from a
  superseded revision therefore marked the active revision decided, withholding the decide bar
  (`:show-actions="!financeCardDecided(entry)"`) and short-circuiting the decide/detail paths.
- The server's own `currentFinanceDecision()` (`ManagementReviewService.php`) is active-revision
  scoped, so the sheet `financeStatus` could legitimately read `AWAITING_DECISION` while the card was
  incorrectly treated as decided — a frontend/backend mismatch.
- Reproduced by: the new B03 regression tests (see test.md) fail on the pre-fix source.

## Root cause

`financeCardDecided()` conflated "Finance decided this transaction at some point" (full `decisions[]`
/ `latestDecision`) with "Finance decided the **active** revision". `Decision` has no revision
attribution, so the client could not scope to the active revision from `decisions[]`; only
`effectiveDecisions` (or the server `financeStatus`) can. This is the action-gating instance of the
same root cause as B02.

## Fix applied

- **Production files changed**:
  - `src/views/reviews/FinanceQueueView.vue` — `financeCardDecided()` now returns `true` only when
    the current session recorded a Finance decision (`decidedTransactionIds`, the optimistic patch)
    or the server's active-revision `effectiveDecisions` projection contains a `FINANCE` entry.
    `latestDecision` and `decisions[].some(stage === 'FINANCE')` are removed. An absent projection
    (`undefined`) is not a Finance decision. `allowedActions` remains the authority for actual
    capabilities; sheet-level `financeStatus`, awaiting-correction visibility, retention, and
    settlement behavior are untouched.
- **Shared with B02**: the indicator projection (`stageDecisionsFor`) was corrected in B02; B03 only
  changes the gating predicate. No duplicate implementation.
- **Symptom addressed**: a superseded Finance decision no longer suppresses active-revision review;
  a current effective Finance decision still suppresses repeated actions; session decisions keep the
  existing patch behavior.
- **Scope discipline**: no backend, API-contract, database, authorization, financial-rule, workflow,
  or specification change. B01 not touched. No manager UI redesign.

## Post-fix reproduction rerun

- Verdict: **fixed (pending bug-test)** — the new B03 regression tests exercise the original symptom
  (superseded Finance approval suppressing review; missing projection treated as decided; effective
  Finance decision suppressing repeats) against the fixed source; see test.md.
- Remaining uncertainty: none for the gating predicate.

## Risks & considerations

- Finance retention (FR-009-038) and awaiting-correction visibility (FR-009-040) are unchanged; the
  fix alters gating only, not discoverability.
- `effectiveDecisions` optional; `undefined` is never read as "decided".
- No financial/settlement rule change (FR-011-004/007, FR-012-049 preserved).
- Overlaps B02; both use the same current-revision source.

## Contract change checklist

- [ ] affected
- [x] **not affected** — no API request/response, error code, or payload field added/removed/renamed;
  the existing `effectiveDecisions` field is consumed as-is.

## Final status

- [ ] verified
- [x] **partial**
- [ ] failed

## Report

Partial: the Finance action-gating correction is applied and pending the bug-test stage, which will
independently assess whether the original symptom no longer reproduces and confirm terminal status.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(FinanceQueueView.vue, ManagementReviewService.php, api.ts); tests=executed (5 targeted specs, 197
passing) — see test.md.