# Bug Assessment: Role-independent returned transaction count

- **Slug**: manager-returned-count-scope
- **Created**: 2026-12-05
- **Source**: pasted text (UX-012-03 manager-review audit candidate 1)
- **Verdict**: valid
- **Severity**: medium

## Report (summarized)

The sheet-level secondary "N returned transactions" count may depend on the
stage that originally returned the transaction rather than on the current
reviewer's decision eligibility. Cost Center counts returns whose `decisions[]`
contains a `COST_CENTER` RETURN; Senior counts returns whose `decisions[]`
contains a `SENIOR` RETURN; Finance uses a separate server-provided count
(`financeReturnedCount`). Verified against FR-012-041 and FR-012-054.

## Symptom

Expected (FR-012-041 / FR-012-054): the secondary count includes only
corrected/resubmitted transactions that **currently require a decision from the
relevant reviewer**, and it MUST NOT depend on which role returned the
transaction. Actual: the Cost Center and Senior surfaces derive the count from
the **returning** stage recorded in the full `decisions[]` collection, so a
transaction returned by Cost Center is counted on the Cost Center surface even
when it is not currently awaiting that reviewer, and a transaction returned by a
different stage but currently awaiting this reviewer is not counted. The three
surfaces therefore do not share one counting rule (SC-012-004).

## Reproduction

Static source inspection only; no runtime reproduction was performed in this
assessment (runtime checks are out of scope for this mission).

1. On a sheet in Cost Center review, a transaction whose current revision is
   `AWAITING_MANAGER_DECISION` but whose `decisions[]` contains no
   `COST_CENTER` RETURN is **not** counted by `sheetReturnedCount()`
   (`CostCenterQueueView.vue:971-980`), even if it is a corrected transaction
   currently requiring the Cost Center decision.
2. A transaction whose `decisions[]` contains a `COST_CENTER` RETURN but whose
   current revision is no longer awaiting Cost Center is still excluded by the
   `managerState` guard, but the count is keyed to the returning stage rather
   than to current eligibility.
3. On the Senior surface, `spanReturnedIndicator()`
   (`SeniorQueueView.vue:842-853`) counts any transaction whose `decisions[]`
   contains a `SENIOR` RETURN with **no eligibility guard at all**, so a
   superseded Senior return is counted regardless of the current revision's
   state.
4. Finance uses `sheet.financeReturnedCount` (`FinanceQueueView.vue:608-614`),
   which the backend computes on current-revision semantics
   (`ManagementReviewService.php:1336-1358`, `currentFinanceDecision()` at
   `:912-932`). This is the only role whose count is both current-revision
   scoped and independent of the returning role.

[NEEDS CLARIFICATION: exact per-role expected counts for a mixed
returner/eligibility fixture — to be confirmed in the fix/test stage with a
runtime fixture.]

## Suspected Code Paths

- `src/views/reviews/CostCenterQueueView.vue:971-980` — `sheetReturnedCount()`
  counts `managerState === 'AWAITING_MANAGER_DECISION'` transactions whose
  `decisions[]` has a `COST_CENTER` RETURN. Keys on returning stage.
- `src/views/reviews/SeniorQueueView.vue:842-853` — `spanReturnedIndicator()`
  counts `decisions[]` with a `SENIOR` RETURN, with no eligibility guard.
- `src/views/reviews/FinanceQueueView.vue:608-614` — `spanReturnedIndicator()`
  reads server `financeReturnedCount` (current-revision scoped). Correct
  reference implementation.
- `lib/Application/Workflow/ManagementReviewService.php:912-932, 1336-1358` —
  backend `currentFinanceDecision()` / `returnedForCorrection` are
  active-revision scoped; confirms the Finance count is the intended semantics.
- `src/types/api.ts:461` — `financeReturnedCount?: number` (server-provided).
- `src/types/api.ts:656-663` — `Decision` carries **no revision attribution**,
  so the client cannot reconstruct current-revision scoping from `decisions[]`
  alone.

## Root Cause Hypothesis

The Cost Center and Senior secondary counts are computed client-side by
filtering the transaction's full `decisions[]` history for a RETURN at the
**reviewer's own stage**, rather than by counting corrected transactions whose
**current active revision** is awaiting that reviewer's decision. Because
`Decision` has no revision field (api.ts:656-663), the client cannot scope to
the active revision from `decisions[]`; only the server can (as it already does
for Finance via `financeReturnedCount`). The defect therefore originates in
**frontend aggregation** for Cost Center and Senior; the backend already exposes
a correct, role-independent, current-revision count for Finance but does not yet
expose an equivalent uniform count for the Cost Center and Senior queues.
Confidence: **high** (static source + contract + backend semantics all align).

## Proposed Remediation

**Preferred**: Make the secondary count role-independent and current-revision
scoped on all three surfaces. The smallest safe correction is to source the
Cost Center and Senior secondary counts from the same authoritative
current-revision semantics the Finance queue already uses — i.e. project a
per-sheet "corrected transactions currently requiring this reviewer's decision"
count from the backend read model (mirroring `financeReturnedCount` /
`returnedForCorrection`) and render it in all three queue views, removing the
client-side `decisions[]`-RETURN filtering in `sheetReturnedCount()` and
`spanReturnedIndicator()`. This preserves FR-012-041/054 and SC-012-004 and
avoids any client-invented effectiveness rule (FR-005-074/FR-005-076).

**Alternatives**:
- If a backend projection cannot be added within the authorized scope, the
  interim frontend-only fallback is to count transactions whose
  `managerState`/`seniorState`/current-revision state is "awaiting this
  reviewer" AND that are corrected — but this still cannot fully reconstruct
  current-revision scoping without a server field, so it is a partial
  mitigation only and must be labelled as such.

**Files likely to change**:
- `src/views/reviews/CostCenterQueueView.vue` (`sheetReturnedCount`)
- `src/views/reviews/SeniorQueueView.vue` (`spanReturnedIndicator`)
- `src/views/reviews/FinanceQueueView.vue` (reuse shared count; likely unchanged)
- `src/types/api.ts` (if an additive per-sheet count field is introduced)
- Backend read model / payload formatter (only if the uniform count is
  projected server-side; requires separate backend authorization)

**Tests to add or update**:
- `tests/Frontend/Component/ManagementReview.spec.ts` — a mixed
  returner/eligibility fixture asserting the CC secondary count includes only
  corrected transactions currently awaiting Cost Center, independent of
  returner.
- `tests/Frontend/Component/SeniorReview.spec.ts` /
  `SeniorSheetModal.spec.ts` — same for Senior, including a superseded Senior
  return that must not be counted.
- A cross-role consistency assertion (SC-012-004): identical sheet fixture
  yields the same "currently requiring this reviewer" semantics per role.

## Risks & Considerations

- Backend projection change (if chosen) requires separate backend-change
  authorization and an additive contract amendment; out of scope for the
  assessment stage.
- Risk of double-counting or under-counting during the transition if frontend
  and backend counts disagree; the fix must remove the client-side rule, not
  layer a second one.
- No financial/settlement rule is touched (FR-012-049 preserved).

## Open Questions

- [NEEDS CLARIFICATION: whether the owner authorizes an additive backend
  per-sheet "corrected awaiting this reviewer" count for Cost Center and Senior
  queues, or prefers a frontend-only interim.]
- [NEEDS CLARIFICATION: runtime fixture confirming the exact expected counts
  per role for a mixed returner/eligibility sheet.]

---

Code intelligence: CGC=not needed (known paths/symbols; structural impact is
single-purpose per view); Serena=not needed (exact symbols read directly from
source); Context7=not needed; source=verified (CostCenterQueueView.vue,
SeniorQueueView.vue, FinanceQueueView.vue, ManagementReviewService.php,
TransactionPayloadFormatter.php, api.ts, ocs-api.yaml); tests=not run (static
inspection of FinanceSheetModal/ManagementReview/SeniorReview specs only).

---

## ADDENDUM — Assessment correction (2026-12-05, owner-approved Option B)

> **This addendum corrects the original assessment. The original text above is
> preserved verbatim as historical evidence and is NOT amended.** The original
> "Proposed Remediation" relied on a premise that source inspection disproved.

### Original assumption (now known to be wrong)

The original assessment stated that Finance already implements the
FR-012-041 count correctly and that Cost Center and Senior should "source the
secondary count from the same authoritative current-revision semantics the
Finance queue already uses — i.e. project a per-sheet 'corrected transactions
currently requiring this reviewer's decision' count from the backend read model
(mirroring `financeReturnedCount` / `returnedForCorrection`)." It treated
`financeReturnedCount` as the FR-012-041 reference.

### Verified source evidence contradicting the assumption

`financeReturnedCount` is **not** the FR-012-041 semantic. It is the opposite
set — transactions **returned by** Finance that are awaiting purchaser
correction (the sheet's `AWAITING_CORRECTION` state):

- `src/types/api.ts:460-461` — `financeReturnedCount` = "Current-revision
  transactions **returned from Finance** for correction and not yet re-decided."
- `lib/Controller/ReviewController.php:252,664` — `financeReturnedCount` is
  populated from `progress.returnedForCorrection`.
- `lib/Application/Workflow/ManagementReviewService.php:1355-1357` —
  `returnedForCorrection++` only when the current Finance decision is `Return`.
- `lib/Application/Workflow/ManagementReviewService.php:487-488,503` — Cost
  Center `RETURNED_FOR_CORRECTION` is set when *this manager* returned the
  revision.
- `lib/Domain/Workflow/ManagerTransactionState.php` —
  `ReturnedForCorrection` = "This manager returned the current revision for
  correction."
- `tests/Contract/Controller/FinanceReviewControllerTest.php:410,464` and
  `tests/Frontend/Component/FinanceQueue.spec.ts:462,501,523` pair the count
  with `AWAITING_CORRECTION`.

### `AWAITING_CORRECTION` vs corrected-awaiting-decision

- **`AWAITING_CORRECTION`** (existing `returnedForCorrection` /
  `financeReturnedCount`): a reviewer returned a transaction; it is now with the
  purchaser; it does **not** currently require that reviewer's decision.
- **Corrected-awaiting-decision** (FR-012-041/054): a corrected/resubmitted
  transaction whose **active revision** is back at the reviewer and currently
  requires that reviewer's decision.

FR-012-050 makes the distinction binding: "A corrected transaction that is not
yet eligible for a given reviewer MUST NOT be counted as requiring that
reviewer's decision." A transaction awaiting purchaser correction is not
eligible, so counting it (as `financeReturnedCount` does) is a different, and
for FR-012-041 purposes incorrect, rule.

### Approved resolution (Option B)

The owner approved Option B:

1. `financeReturnedCount` is **preserved unchanged** (name, type, meaning,
   backend calculation, Finance UI behavior, and its contract tests). It is not
   renamed, repurposed, removed, or derived from the new field.
2. A **new additive field** `correctedAwaitingDecisionCount` is introduced on
   the existing authorized Cost Center, Senior Manager and Finance Manager
   queue/sheet responses. Its meaning: the number of corrected/resubmitted
   transactions on the active revision that currently require a decision from
   the reviewer represented by the respective authorized queue.
3. One canonical server-side calculation is shared by all three roles; numeric
   values differ because reviewer eligibility is stage-specific.
4. The change is additive and backward-compatible; no new endpoint, no schema
   migration, no authorization/financial/workflow change.

### Corrected remediation (supersedes the original "Proposed Remediation")

Implement the single canonical `correctedAwaitingDecisionCount` projection in
the backend, expose it additively on all three queue/sheet responses, and change
only the count data source in the three queue views (removing the client-side
`decisions[]`-RETURN filtering). `financeReturnedCount` and its
`AWAITING_CORRECTION` behavior remain intact.

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed;
source=verified (`api.ts`, `ReviewController.php`, `ManagementReviewService.php`,
`ManagerTransactionState.php`, `FinanceReviewControllerTest.php`,
`FinanceQueue.spec.ts`, specs 009/012); tests=not run (correction recorded from
static source; runtime verification belongs to fix.md/test.md).