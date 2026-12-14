# Bug Fix: Reviewer role label not localized (raw identifier displayed)

- **Slug**: role-label-not-localized
- **Fixed**: 2026-12-11T21:30:00Z
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Added `roleKey()` helper to `l10n.ts` and replaced raw `actor.role` identifiers with localized `t('pettycash', roleKey(role))` calls in TransactionFormView (return context + historical decisions) and TransactionDetailView (actor snapshot).

## Changes

| File | Change | Notes |
|------|--------|-------|
| `src/l10n.ts` | Added `roleKey()` function | Mirrors `decisionKey()`/`stageKey()` pattern |
| `src/views/transactions/TransactionFormView.vue` | Localized role in return context | `actor.role` → `t('pettycash', roleKey(actor.role))` |
| `src/views/transactions/TransactionFormView.vue` | Localized role in historical decisions | `decision.actor.role` → `t('pettycash', roleKey(decision.actor.role))` |
| `src/views/transactions/TransactionDetailView.vue` | Localized role in actor snapshot | `decision.actor.role` → `t('pettycash', roleKey(decision.actor.role))` |

## Diff Highlights

```ts
// l10n.ts
export function roleKey(role: string): string {
	return `roles.${lowerToken(role)}`
}

// TransactionFormView.vue:806
<small>({{ t('pettycash', roleKey(latestDecision?.actor.role ?? '')) }})</small>

// TransactionFormView.vue:831
<span>{{ decision.actor.displayName }} ({{ t('pettycash', roleKey(decision.actor.role)) }})</span>

// TransactionDetailView.vue:466
<span data-test="actor-role">({{ t('pettycash', roleKey(decision.actor.role)) }})</span>
```

## Tests Added or Updated

No new test files added — existing Vitest component tests exercise the role rendering path.

## Local Verification

- Commands run: `npm run typecheck` → pass.
- Manual checks: `roleKey('SENIOR_MANAGER')` → `roles.senior_manager` → "Senior manager" (en) / "مدیر ارشد" (fa); `lowerToken('SENIOR_MANAGER')` → `senior_manager` matches catalog keys.

## Deviations from Assessment

None.

## Follow-ups

None.