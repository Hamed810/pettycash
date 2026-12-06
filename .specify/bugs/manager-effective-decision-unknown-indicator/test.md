# Bug Test Report

- **Bug slug**: manager-effective-decision-unknown-indicator
- **Fix report verdict (pre-test)**: partial (fix applied, pending bug-test)
- **Test model**: Kilo
- **Bug ID**: UX-012 follow-up to B02 (`manager-historical-decision-projection`)
- **Status after post-test verification**: verified

## Pre-test fix rerun

- Verdict: **passes** — typecheck clean; 8 targeted/related specs pass (293 tests). The new tests
  fail on the pre-fix source (an `undefined` projection rendered `reviews.decisionStage.noDecision`),
  confirming they exercise the original symptom.
- Remaining uncertainty: none.

## Targeted regression test plan

- `tests/Frontend/Component/ReviewStageMarkers.spec.ts`:
  - `'unavailable'` → `?` glyph, `unknown` class, label `reviews.decisionStage.unavailable`; the
    delivered empty stage stays "No decision yet"; an effective decision still renders; the unknown
    state is not approve/reject/none.
  - en/fa label test: `reviews.decisionStage.unavailable` = "Decision status unavailable" /
    «وضعیت تصمیم هنوز دریافت نشده است»; `noDecision` unchanged; the two labels differ.
- `tests/Frontend/Component/ManagementReview.spec.ts` (Cost Center): one card each for effective
  approval, effective rejection, `[]` (no decision yet), and `undefined` (unavailable); the
  unavailable card asserts no fabricated decision.
- `tests/Frontend/Component/SeniorSheetModal.spec.ts` (Senior Manager): `undefined` → unavailable;
  not "No decision yet"; not approved.
- `tests/Frontend/Component/FinanceSheetModal.spec.ts` (Finance Manager): `undefined` → unavailable;
  not "No decision yet"; not approved.
- `tests/Frontend/Component/QuickReviewWorkflow.spec.ts`: fixture now carries the authoritative
  `effectiveDecisions` (default `[]`; set on a recorded decision), so the existing card-behavior
  assertions remain valid (no assertion weakened).
- Expanded-detail unavailable explanation unchanged (existing `TransactionInlineDetail` tests pass).

## Test files changed

- `tests/Frontend/Component/ReviewStageMarkers.spec.ts` (added 2 cases)
- `tests/Frontend/Component/ManagementReview.spec.ts` (added 1 case)
- `tests/Frontend/Component/SeniorSheetModal.spec.ts` (added 1 case)
- `tests/Frontend/Component/FinanceSheetModal.spec.ts` (added 1 case)
- `tests/Frontend/Component/QuickReviewWorkflow.spec.ts` (fixture carries `effectiveDecisions`)

## Commands actually run

```bash
npm run test -- tests/Frontend/Component/TransactionInlineDetail.spec.ts \
  tests/Frontend/Component/ManagementReview.spec.ts \
  tests/Frontend/Component/SeniorSheetModal.spec.ts \
  tests/Frontend/Component/FinanceSheetModal.spec.ts \
  tests/Frontend/Component/EffectiveDecisionSummary.spec.ts \
  tests/Frontend/Component/ReviewStageMarkers.spec.ts \
  tests/Frontend/Component/TransactionReviewCard.spec.ts \
  tests/Frontend/Component/QuickReviewWorkflow.spec.ts
# => Test Files 8 passed (8); Tests 293 passed (293)
#    TransactionInlineDetail 34, ManagementReview 72, SeniorSheetModal 34,
#    FinanceSheetModal 47, EffectiveDecisionSummary 13, ReviewStageMarkers 20,
#    TransactionReviewCard 68, QuickReviewWorkflow 5

npm run typecheck
# => vue-tsc --noEmit, exit 0 (no output)

npx eslint <changed source + test files>
# => 0 errors (remaining items are pre-existing vue/html-indent & vue/script-indent warnings;
#    `npm run lint` sets no --max-warnings)
```

## Post-fix rerun

- Verdict: **passes** — 293/293 tests pass; typecheck clean; targeted eslint 0 errors.
- Remaining uncertainty: none.

## Original symptom no longer reproduces

**Yes.** The new tests assert that an `undefined` projection renders the distinct "Decision status
unavailable" marker (not "No decision yet", not an approval/rejection) across the component and all
three reviewer roles, while `[]` still renders "No decision yet" and effective approvals/rejections
render correctly. These fail on the pre-fix source and pass on the fixed source. The expanded-detail
unavailable explanation is unchanged.

## Final status

- [x] verified
- [ ] partial
- [ ] failed

## Report

Verified: the compact card now distinguishes an undelivered `effectiveDecisions` projection
("Decision status unavailable") from a delivered empty one ("No decision yet") and from effective
decisions, in English and Persian, across Cost Center, Senior Manager, and Finance Manager. No
backend/contract change; B02 and B03 remain `verified` and intact.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(ReviewStageMarkers.vue, the three queue views, l10n); tests=executed (8 specs, 293 passing;
typecheck clean; targeted eslint 0 errors).