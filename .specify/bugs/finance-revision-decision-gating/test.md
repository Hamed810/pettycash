# Bug Test Report

- **Bug slug**: finance-revision-decision-gating
- **Fix report verdict (pre-test)**: partial (fix applied, pending bug-test)
- **Test model**: Kilo
- **Bug ID**: UX-012-BUG-BATCH-01 / B03
- **Status after post-test verification**: verified

## Pre-test fix rerun

- Verdict: **passes** — typecheck clean; the five targeted specs pass (197 tests) against the fixed
  source. The new B03 regression tests fail on the pre-fix source (a superseded `decisions[]` /
  `latestDecision` Finance decision suppressed the decide bar), confirming they exercise the original
  symptom.
- Remaining uncertainty: none for the gating predicate.

## Targeted regression test plan

Primary tests proving the fix (added in `tests/Frontend/Component/FinanceSheetModal.spec.ts`, describe
"Finance decision gating (FR-009-043 / FR-012-047)"):

- a superseded Finance approval (history / `latestDecision` only, empty effective projection) does NOT
  suppress active-revision review — the decide bar is present;
- a current effective Finance decision (in `effectiveDecisions`) suppresses repeated Finance decision
  actions — no decide bar;
- a missing effective projection (`undefined`) is NOT treated as an existing Finance decision — the
  decide bar is present even when `decisions[]` carries a Finance approval.
- Existing coverage retained and still passing: `allowedActions` controls actual capabilities; a
  successful session decision keeps the session patch behavior (no repeated actions); Finance
  awaiting-correction and retained-sheet behavior unchanged.

## Test files changed

- `tests/Frontend/Component/FinanceSheetModal.spec.ts` (added 3 B03 cases; `detail` fixture carries
  the authoritative `effectiveDecisions`; the decided-state test seeds the effective projection)
- `tests/Frontend/Component/TransactionInlineDetail.spec.ts`, `ManagementReview.spec.ts`,
  `SeniorSheetModal.spec.ts` — unchanged in the B03 stage (B02 stage); kept in the run as guards.
- `tests/Frontend/Component/EffectiveDecisionSummary.spec.ts` — unchanged (purchaser guard).

## Commands actually run

```bash
npm run test -- tests/Frontend/Component/TransactionInlineDetail.spec.ts \
  tests/Frontend/Component/ManagementReview.spec.ts \
  tests/Frontend/Component/SeniorSheetModal.spec.ts \
  tests/Frontend/Component/FinanceSheetModal.spec.ts \
  tests/Frontend/Component/EffectiveDecisionSummary.spec.ts
# => Test Files 5 passed (5); Tests 197 passed (197)
#    TransactionInlineDetail 34, ManagementReview 71, SeniorSheetModal 33,
#    FinanceSheetModal 46, EffectiveDecisionSummary 13

npm run typecheck
# => vue-tsc --noEmit, exit 0 (no output)

npx eslint src/views/reviews/FinanceQueueView.vue tests/Frontend/Component/FinanceSheetModal.spec.ts
# => 0 errors (remaining items are pre-existing vue/html-indent & vue/script-indent warnings;
#    `npm run lint` sets no --max-warnings, so warnings do not fail)
```

## Post-fix rerun

- Verdict: **passes** — 197/197 targeted tests pass; typecheck clean; targeted eslint has no errors.
- Remaining uncertainty: none.

## Original symptom no longer reproduces

**Yes.** The B03 regression tests assert that a superseded Finance approval does not suppress
active-revision review (decide bar present), that a current effective Finance decision suppresses
repeated actions (no decide bar), and that a missing effective projection is not read as a Finance
decision (decide bar present). These fail on the pre-fix source and pass on the fixed source.
Sheet-level `financeStatus`, awaiting-correction, and retention behavior are unchanged (existing
tests still pass).

## Final status

- [x] verified
- [ ] partial
- [ ] failed

## Report

Verified: the Finance action-gating correction is applied; the original symptom (a superseded Finance
decision suppressing active-revision review) no longer reproduces under the targeted regression suite;
Finance retention and awaiting-correction behavior remain intact; no backend/contract change was
required. This is the action-gating instance of the shared root cause verified in B02.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(FinanceQueueView.vue, ManagementReviewService.php); tests=executed (5 specs, 197 passing; typecheck
clean; targeted eslint 0 errors).