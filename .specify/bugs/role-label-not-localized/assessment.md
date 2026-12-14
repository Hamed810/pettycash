# Bug Assessment: Reviewer role label not localized (raw identifier displayed)

- **Slug**: role-label-not-localized
- **Created**: 2026-12-11T21:25:00Z
- **Source**: pasted text (product owner live inspection)
- **Verdict**: valid
- **Severity**: medium

## Report (verbatim)

The correction form displays the raw role identifier `SENIOR_MANAGER` instead of a localized role label (e.g. "Senior manager").

## Symptom

Role identifiers (`SENIOR_MANAGER`, `COST_CENTER_MANAGER`, etc.) are rendered raw in parentheses next to reviewer display names in:
1. TransactionFormView return-context panel (`latestDecision?.actor.role`)
2. TransactionFormView historical decisions (`decision.actor.role`)
3. TransactionDetailView decision list actor snapshot (`decision.actor.role`)

Localized role labels already exist in the catalog under `roles.*` keys (`roles.senior_manager`, `roles.cost_center_manager`, etc.) for both en and fa. A `roleKey()` helper is missing from `l10n.ts`.

## Reproduction

1. Open a correction form for a transaction awaiting purchaser correction.
2. Observe the return-context panel: reviewer shown as "Name (SENIOR_MANAGER)" instead of "Name (Senior manager)".
3. Open the transaction detail dialog: actor snapshot shows "(SENIOR_MANAGER)" instead of "(Senior manager)".

## Suspected Code Paths

- `src/views/transactions/TransactionFormView.vue:806` — `{{ latestDecision?.actor.role }}` raw role in return context.
- `src/views/transactions/TransactionFormView.vue:831` — `{{ decision.actor.role }}` raw role in historical decisions.
- `src/views/transactions/TransactionDetailView.vue:466` — `{{ decision.actor.role }}` raw role in actor snapshot.
- `src/l10n.ts` — has `decisionKey()` and `stageKey()` but no `roleKey()`.
- `l10n/en.json:624-628` — `roles.*` keys present ("Senior manager", "Cost center manager", etc.).
- `l10n/fa.json:711-715` — `roles.*` keys present (localized).

## Root Cause Hypothesis

Confidence: high. `l10n.ts` provides `decisionKey()` and `stageKey()` helpers for translating enum values, but no equivalent `roleKey()` for role identifiers. Views fall back to rendering the raw `actor.role` string. The `roles.` dynamic key family is already registered in `DYNAMIC_KEY_FAMILIES` (l10n.ts:44), so adding `roleKey()` and using it in the three call sites completes the localization chain.

## Proposed Remediation

**Preferred**:
1. Add `roleKey(role: string): string` to `l10n.ts` returning `roles.${lowerToken(role)}` (mirrors `decisionKey()`/`stageKey()` pattern).
2. `TransactionFormView.vue:806` — replace `{{ latestDecision?.actor.role }}` with `{{ t('pettycash', roleKey(latestDecision?.actor.role ?? '')) }}` with empty-string fallback.
3. `TransactionFormView.vue:831` — replace `{{ decision.actor.role }}` with `{{ t('pettycash', roleKey(decision.actor.role)) }}`.
4. `TransactionDetailView.vue:466` — replace `{{ decision.actor.role }}` with `{{ t('pettycash', roleKey(decision.actor.role)) }}`.

**Files likely to change**:
- `src/l10n.ts`
- `src/views/transactions/TransactionFormView.vue`
- `src/views/transactions/TransactionDetailView.vue`

**Tests to add or update**:
- Vitest component tests asserting rendered role text is localized ("Senior manager" en / "مدیر ارشد" fa) not raw ("SENIOR_MANAGER").

## Risks & Considerations

- `roleKey()` uses `lowerToken()` which lowercases and replaces hyphens with underscores — `SENIOR_MANAGER` → `senior_manager`, matching catalog keys.
- Unknown/unmapped roles fall back to raw value via `t()` returning the key when translation missing (acceptable honest degradation).
- No API, database, authorization, or financial-rule changes.

## Open Questions

- None.