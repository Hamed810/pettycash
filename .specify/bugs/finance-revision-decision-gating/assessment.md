# Bug Assessment: Finance decision incorrectly treated as current

- **Slug**: finance-revision-decision-gating
- **Created**: 2026-12-05
- **Source**: pasted text (UX-012-03 manager-review audit candidate 3)
- **Verdict**: valid
- **Severity**: high

## Report (summarized)

`FinanceQueueView.vue::financeCardDecided()` may treat any FINANCE decision in
the full `decisions[]` collection as evidence that the current transaction has
already received a Finance decision, so a Finance decision from a superseded
revision can incorrectly suppress the decide bar / alter review of the active
revision. Verified against FR-012-046, FR-012-047, and Feature 009 FR-009-043.

## Symptom

Expected (FR-009-043 / FR-012-047): a Finance decision belonging to a superseded
revision MUST NOT satisfy the current revision's Finance decision requirement and
MUST NOT suppress `Awaiting your decision` for a Finance-eligible current
revision. Actual: `financeCardDecided()` returns `true` if the full `decisions[]`
contains **any** `FINANCE` decision (line 753) or if `latestDecision.stage ===
'FINANCE'` (line 752), regardless of revision. A superseded-revision Finance
decision therefore marks the card decided, hides its decide bar
(`:show-actions="!financeCardDecided(entry)"`, line 225), and short-circuits the
decide handler (line 990) and detail open (line 849).

## Reproduction

Static source inspection only; no runtime reproduction was performed (runtime
checks are out of scope for this mission).

1. A transaction whose active revision is Finance-eligible (senior-approved at
   the Finance stage) but whose superseded revision carries a FINANCE APPROVE:
   `financeCardDecided()` returns `true` via
   `transactionDetail(id)?.decisions?.some(d => d.stage === 'FINANCE')`, so the
   decide bar is withheld and the active revision cannot be decided from the
   card.
2. The server's own `financeStatus` / `financeReturnedCount` are computed on
   current-revision semantics (`currentFinanceDecision()`,
   `ManagementReviewService.php:912-932`), so the sheet may legitimately read
   `AWAITING_DECISION` while the card is incorrectly treated as decided — a
   frontend/backend mismatch.
3. `decidedTransactionIds` (session patch set, line 686/751) and
   `patchedTransactions` (post-decision server result, line 684) are correct
   current-session signals; the defect is the `decisions[]`/`latestDecision`
   fallback in the same function.

[NEEDS CLARIFICATION: a runtime fixture with a superseded Finance decision and a
Finance-eligible active revision, to confirm the withheld decide bar in the
fix/test stage.]

## Suspected Code Paths

- `src/views/reviews/FinanceQueueView.vue:750-754` — `financeCardDecided()`:
  `decidedTransactionIds` (correct) OR `latestDecision.stage === 'FINANCE'`
  (revision-ambiguous) OR `decisions?.some(stage === 'FINANCE')` (full history).
- `src/views/reviews/FinanceQueueView.vue:225` — `:show-actions="!financeCardDecided(entry)"`
  (gating).
- `src/views/reviews/FinanceQueueView.vue:849, 990` — decide/detail
  short-circuits on `financeCardDecided`.
- `src/views/reviews/FinanceQueueView.vue:684-686` — `patchedTransactions` /
  `decidedTransactionIds` (correct current-session signals).
- `lib/Application/Workflow/ManagementReviewService.php:912-932` —
  `currentFinanceDecision()` is active-revision scoped; backend is correct.
- `src/types/api.ts:250-266` — `effectiveDecisions?` (FR-094) is the
  authoritative current-revision projection; `decisions` is full history.
- `src/types/api.ts:656-663` — `Decision` has no revision attribution.

## Root Cause Hypothesis

`financeCardDecided()` conflates "Finance decided this transaction at some
point" (full `decisions[]` / `latestDecision`) with "Finance decided the
**active** revision". Because `Decision` has no revision field, the client
cannot scope to the active revision from `decisions[]`; only
`effectiveDecisions` (or the server's `financeStatus`) can. The defect is
**frontend decision-gating**; the backend already gates correctly via
`currentFinanceDecision()`. Confidence: **high**.

## Relationship to B02

B03 is a **specific instance of the same root cause** as B02
(`manager-historical-decision-projection`): both stem from manager surfaces
consuming the full `decisions[]` history (and `latestDecision`) instead of the
active-revision `effectiveDecisions` projection. B02 covers the per-stage
**indicator** projection (`stageDecisionsFor` + inline detail grouping); B03
covers the **action-gating** consequence in `financeCardDecided()`. A single fix
that routes both the indicators and the gating through `effectiveDecisions`
resolves both. They are reported separately because they have distinct
user-visible impacts (mislabelled decision vs. withheld/altered review action)
and distinct test surfaces.

## Proposed Remediation

**Preferred**: In `financeCardDecided()`, replace the
`latestDecision`/`decisions[]` fallbacks with the server-authoritative
current-revision signal: treat the card as decided only when
`effectiveDecisions` contains a FINANCE entry, or when the session
`decidedTransactionIds`/`patchedTransactions` says Finance decided the active
revision this session. Treat `effectiveDecisions === undefined` as "not yet
delivered" and fall back to the server `financeStatus`/sheet read (never
synthesize from `decisions[]`). This preserves FR-009-043 and the Finance
retention / awaiting-correction behavior (FR-009-038/040, FR-012-049).

**Alternatives**:
- Rely on the sheet's server `financeStatus` for gating (already
  current-revision scoped) and drop the per-card `decisions[]` check entirely;
  keep `decidedTransactionIds` for the in-session optimistic patch. Slightly
  larger behavioral change but removes the client-invented rule fully.

**Files likely to change**:
- `src/views/reviews/FinanceQueueView.vue` (`financeCardDecided`)
- Tests as below.

**Tests to add or update**:
- `tests/Frontend/Component/FinanceSheetModal.spec.ts` — a superseded Finance
  decision + Finance-eligible active revision: decide bar is shown and the card
  is not marked decided; `effectiveDecisions` with no FINANCE entry does not
  suppress actions.
- A retention/awaiting-correction case (FR-009-040) ensuring the fix does not
  regress `AWAITING_CORRECTION` discoverability.
- SC-012-005 / FR-009-043 assertion: 0 cases of a superseded Finance decision
  suppressing the current revision's eligibility.

## Risks & Considerations

- Must preserve Finance retention (FR-009-038) and awaiting-correction
  visibility (FR-009-040); the fix changes gating only, not discoverability.
- `effectiveDecisions` optional; `undefined` must not be read as "decided".
- No financial/settlement rule change (FR-011-004/007, FR-012-049 preserved).
- Overlaps B02; coordinate the fix so both indicator and gating use the same
  current-revision source.

## Open Questions

- [NEEDS CLARIFICATION: whether gating should prefer `effectiveDecisions` or
  the sheet `financeStatus` as the primary signal (both are current-revision
  scoped).]
- [NEEDS CLARIFICATION: runtime fixture confirming the withheld decide bar for a
  superseded Finance decision.]

---

Code intelligence: CGC=not needed (known symbol/path; the gating call sites are
verified directly in source); Serena=not needed (exact symbol read from source);
Context7=not needed; source=verified (FinanceQueueView.vue,
ManagementReviewService.php, api.ts, ocs-api.yaml, 009 FR-009-043, 012
FR-012-046/047); tests=not run (static inspection of FinanceSheetModal spec
only).