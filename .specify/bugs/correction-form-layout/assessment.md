# Bug Assessment: Correction form layout — return context and revision history before editable fields

- **Slug**: correction-form-layout
- **Created**: 2026-12-11T21:55:00Z
- **Source**: pasted text (product owner second live inspection)
- **Verdict**: valid
- **Severity**: medium

## Report (verbatim)

The current return context and expanded revision history occupy excessive vertical space before the editable fields in the correction form.

## Symptom

`src/views/transactions/TransactionFormView.vue` renders return context (line 798), historical decisions (line 815), and revision history (line 840) — all before the editable transaction fields (line 849+). For a returned transaction awaiting correction, the purchaser must scroll past several expanded sections before reaching the editable fields.

## Reproduction

1. Open a correction form for a returned transaction awaiting purchaser correction.
2. Observe that return context, historical decisions, and revision history occupy the top of the form.
3. Observe that editable fields (date, amount, cost center, expense type, description, evidence) appear only after scrolling past those sections.

## Suspected Code Paths

- `src/views/transactions/TransactionFormView.vue:798-843` — return context, historical decisions, revision history render before editable fields.
- `src/views/transactions/TransactionFormView.vue:849-968` — editable fields and evidence management.
- `src/views/transactions/TransactionFormView.vue:1010-1061` — form actions.

## Root Cause Hypothesis

Confidence: high. The template orders informational/history sections (return context, prior decisions, revision history) before the editable input fields, forcing the purchaser to scroll past non-editable content to reach the correction form.

## Proposed Remediation

**Preferred**:
1. Keep return context compact at the top (already first).
2. Reorder template so editable fields come immediately after return context.
3. Move evidence management after editable fields.
4. Wrap historical decisions and revision history in collapsible sections (default collapsed) after evidence.
5. Keep form actions at the bottom.
6. Do not change correction workflow, field permissions, evidence behavior, validation, or the `decision-revision-predicate` fix.

**Files likely to change**:
- `src/views/transactions/TransactionFormView.vue`

**Tests to add or update**:
- `tests/Frontend/Component/TransactionCorrection.spec.ts`: assert editable fields render before historical decisions/revision history in the DOM order.

## Risks & Considerations

- Collapsible sections must default to collapsed to reduce vertical space.
- Return reason must remain prominent (no change to return context content).
- Revision history must remain accessible (one click to expand).
- No API, database, authorization, or financial-rule changes.

## Open Questions

- None.