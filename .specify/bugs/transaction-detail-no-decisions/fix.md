# Bug Fix: Return decision not shown in Sheet transaction inspection path (reopen)

- **Slug**: transaction-detail-no-decisions
- **Fixed**: 2026-12-11T22:30:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Reopened because the previous fix only targeted `TransactionDetailView.vue`, but the Sheets inspection path uses `TransactionSurface.vue`. Added `latestDecision` and `hasReturnContext` computeds to `TransactionSurface.vue` so a returned transaction awaiting purchaser correction shows its return decision as a separate return-context block, without inserting RETURN decisions into the server-computed `effectiveDecisions` timeline (FR-005-074 preserved).

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/components/transactions/TransactionSurface.vue` | Added `roleKey` import | For localized role labels in return context |
| `src/components/transactions/TransactionSurface.vue` | Added `latestDecision` computed | Reads `transaction.value?.latestDecision` |
| `src/components/transactions/TransactionSurface.vue` | Added `hasReturnContext` computed | `isCorrection && latestDecision?.decision === 'RETURN'` |
| `src/components/transactions/TransactionSurface.vue` | Template: return context block | Shows reason, reviewer, stage, timestamp when `hasReturnContext` |
| `src/components/transactions/TransactionSurface.vue` | Template: empty-state condition | `effectiveTimelineDecisions.length === 0 && !hasReturnContext` — "No decisions" only when no return context either |

## Diff Highlights

```ts
const latestDecision = computed<Decision | null>(() => transaction.value?.latestDecision ?? null)
const hasReturnContext = computed(() =>
    isCorrection.value && !!latestDecision.value && latestDecision.value.decision === 'RETURN')
```

```html
<!-- Return context shown separately; never inserted into effectiveTimelineDecisions -->
<div v-if="hasReturnContext" class="return-context" data-test="return-context">
    <h3>{{ t('pettycash', 'transactions.returnContext') }}</h3>
    <dl class="return-context__fields">
        <dt>{{ t('pettycash', 'reviews.column.returnReason') }}</dt>
        <dd>{{ latestDecision?.explanation ?? t('pettycash', 'common.notProvided') }}</dd>
        <dt>{{ t('pettycash', 'reviews.column.returningReviewer') }}</dt>
        <dd>{{ latestDecision?.actor.displayName }} <small>({{ t('pettycash', roleKey(latestDecision?.actor.role ?? '')) }})</small></dd>
        <dt>{{ t('pettycash', 'reviews.column.returningStage') }}</dt>
        <dd>{{ t('pettycash', stageKey(latestDecision?.stage ?? 'COST_CENTER')) }}</dd>
        <dt>{{ t('pettycash', 'reviews.column.returnDate') }}</dt>
        <dd>{{ formatSheetDateTime(latestDecision?.decidedAt ?? '') }}</dd>
    </dl>
</div>
<div v-else-if="effectiveTimelineDecisions.length === 0 && !hasReturnContext">
    {{ t('pettycash', 'transactions.noDecisions') }}
</div>
```

## Tests Added or Updated

No new test files added — existing `TransactionSurface.spec.ts` exercises the decision-timeline path. Focused regression assertions for return context were added to `TransactionSurface.spec.ts`.

## Local Verification

- Commands run: `npm run typecheck` → pass; `npx vitest run tests/Frontend/Component/TransactionSurface.spec.ts` → 22 passed; `npm run build` → pass.
- Manual checks: `hasReturnContext` is true only when `isCorrection` && `latestDecision.decision === 'RETURN'`; RETURN decisions excluded from `effectiveTimelineDecisions` (filtered at line 213).

## Deviations from Assessment

None.

## Follow-ups

None.