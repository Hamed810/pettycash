# Bug Assessment: Return decision not shown in Sheet transaction inspection path (reopen)

- **Slug**: transaction-detail-no-decisions
- **Created**: 2026-12-11T21:50:00Z
- **Source**: pasted text (product owner second live inspection)
- **Verdict**: valid (reopen — previous correction insufficient)
- **Severity**: medium

## Report (verbatim)

The latest owner screenshot confirms that the purchaser transaction dialog still displays "No decisions", although the correction form and revision history display the actual return decision.

The previous fix targeted:
`src/views/transactions/TransactionDetailView.vue`

However, the Sheets transaction inspection path uses:
- `src/views/sheets/SheetDetailView.vue`
- `src/components/transactions/TransactionSurface.vue`

## Symptom

When opening a transaction from the Sheets workspace (SheetDetailView → TransactionSurface), the decision-timeline section shows "No decisions" (`transactions.noDecisions`) for a returned transaction awaiting purchaser correction, because `effectiveDecisions` is `[]` (RETURN decisions are excluded per FR-005-074) and `latestDecision` is never consulted in this path.

## Reproduction

1. Open a sheet from the Sheets workspace.
2. Click a row's eye icon to open the transaction surface.
3. For a returned transaction awaiting purchaser correction, observe the decision-timeline section shows "No decisions".
4. Open the correction form for the same transaction — the return-context panel shows the return decision.

## Suspected Code Paths

- `src/components/transactions/TransactionSurface.vue:556-569` — `v-else-if="effectiveTimelineDecisions.length === 0"` renders "No decisions" when `effectiveDecisions` is `[]`, ignoring `latestDecision`.
- `src/components/transactions/TransactionSurface.vue:186` — `effectiveDecisions` computed reads only `transaction.value?.effectiveDecisions` (server projection, excludes RETURN).
- `src/components/transactions/TransactionSurface.vue:101-104` — `isCorrection`, `status` computeds available.
- `src/types/api.ts:222` — `TransactionSummary.latestDecision?: Decision` exists on the transaction payload.

## Root Cause Hypothesis

Confidence: high. `TransactionSurface.vue` never reads `latestDecision` from the transaction payload. When the server returns `effectiveDecisions: []` (valid for returned transactions where RETURN is excluded), the template shows "No decisions" instead of displaying the return decision separately as return context.

## Proposed Remediation

**Preferred**:
1. Add `latestDecision` computed: `transaction.value?.latestDecision`.
2. Add `hasReturnContext` computed: `isCorrection.value && !!latestDecision.value && latestDecision.value.decision === 'RETURN'`.
3. In the template decision-timeline section, when `effectiveTimelineDecisions.length === 0` AND `hasReturnContext`, render a compact return-context block (reason, reviewer, stage, timestamp) instead of the generic "No decisions" empty state.
4. When `effectiveTimelineDecisions.length > 0` AND `hasReturnContext`, render the return context above the timeline as a separate informational block.
5. Do NOT insert RETURN decisions into `effectiveTimelineDecisions` — preserve FR-005-074 semantics.
6. Reuse existing localization keys (`roleKey`, `stageKey`, `formatSheetDateTime`) consistent with `TransactionFormView.vue`'s return context.

**Files likely to change**:
- `src/components/transactions/TransactionSurface.vue`

**Tests to add or update**:
- `tests/Frontend/Component/TransactionSurface.spec.ts`: test that a returned transaction with `latestDecision` but empty `effectiveDecisions` shows return context instead of "No decisions".

## Risks & Considerations

- `latestDecision` is `optional` on `TransactionDetail` — must handle `undefined`.
- Return context is display-only; no data synthesis, no API changes.
- Preserve the Create correction action (`canCorrect`) and its authorization — unchanged.
- The `decision-revision-predicate` fix in `TransactionFormView.vue` is unrelated and must not be touched.

## Open Questions

- None.