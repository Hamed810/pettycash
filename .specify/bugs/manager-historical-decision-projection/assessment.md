# Bug Assessment: Historical decisions incorrectly treated as effective

- **Slug**: manager-historical-decision-projection
- **Created**: 2026-12-05
- **Source**: pasted text (UX-012-03 manager-review audit candidate 2)
- **Verdict**: valid
- **Severity**: high

## Report (summarized)

The manager queue views may use the complete `decisions[]` collection — including
decisions belonging to superseded revisions — when presenting current review
decisions, so a historical approval on a superseded revision can appear as the
effective current decision. Verified against FR-012-046, FR-012-047, FR-094,
Feature 001 FR-050, and Feature 009 FR-009-043. The server-provided
`effectiveDecisions` projection is the authoritative active-revision decision
source (FR-094) and is **not** consumed by any of the three manager queue views.

## Symptom

Expected (FR-012-046 / FR-050 / FR-094 / FR-009-043): historical decisions on a
superseded revision MUST be presented as history and MUST NOT be presented as the
effective current decision; only the active revision's effective APPROVE/REJECT
decisions are current. Actual: `stageDecisionsFor()` in all three queue views
derives per-stage indicators from the full `decisions[]` array (all revisions)
with a `latestDecision` fallback, and `TransactionInlineDetail.vue` groups the
full `decisions[]` by stage with no revision scoping. A superseded-revision
approval therefore renders as the current stage decision (SC-012-005 violation:
a superseded approval shown as the current effective decision).

## Reproduction

Static source inspection only; no runtime reproduction was performed (runtime
checks are out of scope for this mission).

1. A transaction whose active revision (e.g. rev 3) has no effective decision
   but whose superseded revision (rev 2) carries a Cost Center APPROVE: the card
   indicator for Cost Center is populated from `decisions[]` (rev 2 approval)
   and reads "Approved" rather than "No decision yet" / history.
2. `TransactionInlineDetail.vue` `stageDecisionGroups` (lines ~300-320) filters
   the full `props.transaction.decisions` by stage, so the rev 2 approval appears
   in the Cost Center decision group as if current.
3. The `latestDecision` fallback (`stageDecisionsFor`, all three views) is the
   chronologically last decision and may belong to a superseded revision or a
   later stage; it is not an effectiveness signal.

[NEEDS CLARIFICATION: a runtime fixture with a superseded-revision approval and
an active revision with no effective decision, to confirm the rendered card
text in the fix/test stage.]

## Suspected Code Paths

- `src/views/reviews/CostCenterQueueView.vue:1216-1231` — `stageDecisionsFor()`
  uses `transactionDetail(id)?.decisions` (full history) + `latestDecision`
  fallback; no revision scoping, no `effectiveDecisions`.
- `src/views/reviews/SeniorQueueView.vue:1217-1234` — same pattern;
  `latestCostCenterDecision()` (`:1195-1208`) also reads full `decisions[]`.
- `src/views/reviews/FinanceQueueView.vue:724-747` — same pattern.
- `src/components/review/TransactionInlineDetail.vue:300-320` —
  `stageDecisionGroups` groups the full `decisions[]` by stage; historical and
  effective decisions are not distinguished.
- `src/types/api.ts:250-266` — `TransactionDetail.effectiveDecisions?` is the
  FR-094 authoritative active-revision projection; `decisions: Decision[]` is
  the full history.
- `src/types/api.ts:656-663` — `Decision` has no revision attribution, so
  `decisions[]` alone cannot be scoped to the active revision client-side.
- `lib/Infrastructure/Http/TransactionPayloadFormatter.php:122-181` —
  `decisions[]` = `findByTransactionId` (complete history); `effectiveDecisions`
  = active-revision scoped. Confirms the two projections differ by design.
- `src/components/transactions/TransactionSurface.vue:186-205, 547-557` — the
  **purchaser** surface already consumes `effectiveDecisions` correctly; the
  manager surfaces do not.

## Root Cause Hypothesis

All three manager queue views and the shared inline detail component derive
current stage decision indicators from the transaction's complete `decisions[]`
history (plus a `latestDecision` fallback) instead of the server-computed
`effectiveDecisions` projection. Because `Decision` carries no revision
attribution, a superseded-revision decision is indistinguishable from a current
one in `decisions[]`, so historical approvals present as effective. The defect
originates in **frontend projection** (all three views + the shared inline
detail); the backend already provides the correct `effectiveDecisions` field
(FR-094) and it is sufficient — no API change is required. Confidence: **high**.

## Proposed Remediation

**Preferred**: Replace the manager surfaces' current-decision source with the
server `effectiveDecisions` projection for the **effective** stage indicators,
while keeping the full `decisions[]` available for the **historical** display
(so history remains visible, per FR-012-046 "presented as history"). Concretely:
`stageDecisionsFor()` should read `transactionDetail(id)?.effectiveDecisions`
(and treat `undefined` as "not yet delivered" — never synthesize from
`decisions[]`), and `TransactionInlineDetail.vue` should render effective
decisions from `effectiveDecisions` and historical decisions from
`decisions[]` minus the effective set, clearly tagged. The `latestDecision`
fallback must not be used as an effectiveness signal.

**Alternatives**:
- Minimal change: only switch the **effective** indicator source to
  `effectiveDecisions` and leave the inline history grouping as-is but relabel
  it explicitly as "History (all revisions)" so it is not read as current. Lower
  risk, but does not fully satisfy FR-012-046's "distinguish" requirement in the
  expanded view.

**Files likely to change**:
- `src/views/reviews/CostCenterQueueView.vue` (`stageDecisionsFor`)
- `src/views/reviews/SeniorQueueView.vue` (`stageDecisionsFor`,
  `latestCostCenterDecision`)
- `src/views/reviews/FinanceQueueView.vue` (`stageDecisionsFor`)
- `src/components/review/TransactionInlineDetail.vue` (`stageDecisionGroups`)
- Tests as below.

**Tests to add or update**:
- `tests/Frontend/Component/TransactionInlineDetail.spec.ts` — a superseded
  approval + active-no-effective fixture: the effective section shows "No
  decision yet" and the approval appears only under history.
- `tests/Frontend/Component/ManagementReview.spec.ts`,
  `SeniorReview.spec.ts`, `FinanceSheetModal.spec.ts` — card indicator reflects
  `effectiveDecisions`, not a superseded `decisions[]` entry; `undefined`
  `effectiveDecisions` renders an honest unavailable/no-decision state.
- SC-012-005 assertion: 0 cases of a superseded approval presented as the
  current effective decision.

## Risks & Considerations

- Historical display must remain available where appropriate (FR-012-046,
  FR-012-064); the fix must not remove history, only stop mislabelling it as
  effective.
- `effectiveDecisions` is optional in the type; consumers must treat `undefined`
  as "not yet delivered" and MUST NOT synthesize from `decisions[]`
  (FR-094 / api.ts:258-262).
- No backend/API/schema change required; the field already exists.
- Overlaps with B03 (Finance `financeCardDecided` is a specific instance of the
  same root cause). See B03 assessment for the relationship.

## Open Questions

- [NEEDS CLARIFICATION: whether the owner wants the full historical list
  retained in the inline expansion (recommended) or only the effective set.]
- [NEEDS CLARIFICATION: runtime fixture confirming rendered card text for a
  superseded-approval / active-no-effective transaction.]

---

Code intelligence: CGC=not needed (known symbols/paths; the cross-component
relationship is verified directly in source); Serena=not needed (exact symbols
read from source); Context7=not needed; source=verified
(CostCenterQueueView.vue, SeniorQueueView.vue, FinanceQueueView.vue,
TransactionInlineDetail.vue, TransactionSurface.vue, TransactionPayloadFormatter.php,
api.ts, ocs-api.yaml, 001 spec FR-050/FR-094, 009 FR-009-043); tests=not run
(static inspection of TransactionInlineDetail/ManagementReview/FinanceSheetModal
specs only).