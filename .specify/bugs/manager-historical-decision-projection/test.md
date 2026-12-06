# Bug Test Report

- **Bug slug**: manager-historical-decision-projection
- **Fix report verdict (pre-test)**: partial (fix applied, pending bug-test)
- **Test model**: Kilo
- **Bug ID**: UX-012-BUG-BATCH-01 / B02
- **Status after post-test verification**: verified

## Pre-test fix rerun

- Verdict: **passes** — typecheck clean; the five targeted specs pass (194 tests) against the fixed
  source. The new B02 regression tests fail on the pre-fix source (the indicator read a superseded
  `decisions[]` approval as effective), confirming they exercise the original symptom.
- Remaining uncertainty: the compact card marker shows "No decision yet" for an undelivered
  projection (no distinct unknown glyph); the honest unavailable note is in the expanded detail.

## Targeted regression test plan

Primary tests proving the fix (all added/updated in this batch):

- `tests/Frontend/Component/TransactionInlineDetail.spec.ts` — new describe
  "Effective vs historical decisions (FR-012-046 / FR-094)":
  - absent projection → honest unknown note, no synthesized effective line, history intact;
  - empty projection `[]` → no unknown note, no effective line, history intact (distinct from absent);
  - effective entries → per-stage "Latest effective outcome" line, history intact;
  - superseded approval → no effective line, approval still visible as history;
  - returned revision → earlier approval not resurrected as effective, both history entries visible.
- `tests/Frontend/Component/ManagementReview.spec.ts` — CostCenter card indicator:
  effective CC approval shown; superseded CC approval → "No decision yet"; `latestDecision`-only →
  "No decision yet" (latestDecision never infers effectiveness).
- `tests/Frontend/Component/SeniorSheetModal.spec.ts` — Senior card indicator:
  superseded / `latestDecision` Senior approval → "No decision yet"; current effective Senior approval
  shown (existing completed-sheet test updated to seed the authoritative projection).
- `tests/Frontend/Component/FinanceSheetModal.spec.ts` — Finance card indicator:
  superseded / `latestDecision` Finance approval → "No decision yet"; current effective Finance
  approval shown.
- Fixtures in the four queue specs now supply the authoritative `effectiveDecisions` (derived from
  their single-revision decisions for legacy cases); no assertion was weakened or removed.

## Test files changed

- `tests/Frontend/Component/TransactionInlineDetail.spec.ts` (added 5 cases)
- `tests/Frontend/Component/ManagementReview.spec.ts` (added 1 case; updated returned-indicator
  assertion to the corrected FR-094 semantics; `seedTransactionDetails` + `seniorTransaction` fixtures
  carry `effectiveDecisions`)
- `tests/Frontend/Component/SeniorSheetModal.spec.ts` (added 1 case; `detail`/`decidedResult` fixtures
  carry `effectiveDecisions`)
- `tests/Frontend/Component/FinanceSheetModal.spec.ts` (added 1 case; `detail` fixture carries
  `effectiveDecisions`)
- `tests/Frontend/Component/EffectiveDecisionSummary.spec.ts` — unchanged (purchaser surface already
  correct; kept in the run as a guard).

## Commands actually run

```bash
npm run test -- tests/Frontend/Component/TransactionInlineDetail.spec.ts \
  tests/Frontend/Component/ManagementReview.spec.ts \
  tests/Frontend/Component/SeniorSheetModal.spec.ts \
  tests/Frontend/Component/FinanceSheetModal.spec.ts \
  tests/Frontend/Component/EffectiveDecisionSummary.spec.ts
# => Test Files 5 passed (5); Tests 194 passed (194)
#    TransactionInlineDetail 34, ManagementReview 71, SeniorSheetModal 33,
#    FinanceSheetModal 43, EffectiveDecisionSummary 13

npm run typecheck
# => vue-tsc --noEmit, exit 0 (no output)

npx eslint <the 4 changed source files + 4 changed test files>
# => 0 errors (remaining items are pre-existing vue/html-indent & vue/script-indent warnings;
#    `npm run lint` sets no --max-warnings, so warnings do not fail)
```

## Post-fix rerun

- Verdict: **passes** — 194/194 targeted tests pass; typecheck clean; targeted eslint has no errors.
- Remaining uncertainty: presentation-only (compact marker unknown state), documented above.

## Original symptom no longer reproduces

**Yes.** The B02 regression tests assert that a superseded-revision Cost Center / Senior / Finance
approval does NOT appear as the effective current decision (card indicator reads "No decision yet";
inline detail shows no effective line while keeping the approval in history), that a returned
revision's earlier approvals are not resurrected, that current active-revision approvals render
correctly, that `undefined` and `[]` differ, and that `latestDecision` is never used to infer
effectiveness. These fail on the pre-fix source and pass on the fixed source.

## Final status

- [x] verified
- [ ] partial
- [ ] failed

## Report

Verified: the shared effective-vs-historical indicator correction is applied; the original symptom
(historical/superseded approvals presented as effective) no longer reproduces under the targeted
regression suite; history remains visible; no backend/contract change was required. B03's
action-gating fix is verified separately in its own report.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(CostCenterQueueView.vue, SeniorQueueView.vue, FinanceQueueView.vue, TransactionInlineDetail.vue);
tests=executed (5 specs, 194 passing; typecheck clean; targeted eslint 0 errors).