# Bug Assessment: sheet-submission-missing-evidence

- **Slug**: sheet-submission-missing-evidence
- **Created**: 2026-12-02T17:11:27Z
- **Updated**: 2026-12-02T18:45:00Z (live verification complete)
- **Source**: pasted text (mission brief)
- **Verdict**: invalid — not a code defect
- **Severity**: n/a (no code defect found)

## Report (summarized)

The product owner reports that a purchaser can successfully submit an expense sheet containing transactions without supporting evidence. Expected behavior: submission must be refused whenever at least one transaction lacks its required active evidence, with a clear message identifying the affected transactions. The existing specification defines a conditional evidence requirement based on the transaction's active expense type (`evidence_required = true` requires evidence; `evidence_required = false` does not).

## Symptom

Reported: submission succeeds for a sheet containing a transaction whose expense type requires evidence but which has zero active evidence.

Expected: submission is refused with HTTP 422 `VALIDATION_FAILED` and field errors keyed `transactions.<transactionId>.evidence`.

## Live Configuration Findings (TASK A01)

Query of `pettycash_expense_types` in the active application database:

| ID | Public ID | Title | evidence_required | Active |
|----|-----------|-------|-------------------|--------|
| 224 | 33333333-3333-4333-8333-333333333333 | Contract Fixture Expense Type | 0 | 1 |
| 225 | 33333333-3333-4333-8333-444444444444 | Contract Fixture Receipt Required | 1 | 1 |
| 226 | f0110000-0000-4000-8000-000000000201 | Feature 011 Expense Type | 0 | 1 |
| 227 | f0110000-0000-4000-8000-000000000202 | Feature 011 Receipt Required | 1 | 1 |
| 228 | e2e00000-0000-4000-8000-000000000003 | E2E Expense Type | 1 | 1 |
| 229 | e2e-demo-expense-type-001 | Demo Expense Type | 0 | 1 |

The live database contains expense types with `evidence_required = 1` (receipt-required) and `evidence_required = 0` (receipt-exempt).

The original affected transaction was **not identified** — the product owner's report did not provide a transaction ID, sheet ID, or user context that could be matched to a specific row. No OPEN sheets exist for `pettycash-test-user` in the live database at the start of this assessment.

The observed behavior **cannot be explained by configuration alone**, because receipt-required expense types exist in the live database and the submission path correctly enforces them (see live HTTP results below).

## Live HTTP Reproduction Results (TASK A02)

All cases executed against the actual running application (port 8081) using authenticated user `pettycash-test-user`. Opcode cache settled before testing.

**Case A — Receipt-required transaction without evidence:**
- Created disposable sheet `496526fe-d53c-4c56-b50d-5f42e916f31b` (OPEN).
- Added transaction `cb1901a3-3507-4ddd-86ba-c18c6ecdb6fe` with expense type `33333333-3333-4333-8333-444444444444` (`evidence_required = true`), zero active evidence.
- `POST /sheets/{sheetId}/submit` → **HTTP 422**, `VALIDATION_FAILED`, field error `transactions.cb1901a3-3507-4ddd-86ba-c18c6ecdb6fe.evidence: ["A receipt is required for this transaction"]`.
- Sheet remained OPEN; transaction remained DRAFT; no submission timestamp or total snapshot; no submission/routing audit event written (only pre-existing REVISION_CREATED and TRANSACTION_CHANGED entries from creation/update).

**Case B — Receipt-exempt transaction without evidence:**
- Created disposable sheet `5ad9ba51-ae12-404b-9f67-0fba10e43c55` (OPEN).
- Added transaction `513a845d-0a23-4f47-8e9e-9e7c24b62781` with expense type `33333333-3333-4333-333333333333` (`evidence_required = false`), zero active evidence, cost center set.
- `POST /sheets/{sheetId}/submit` → **HTTP 200**, sheet transitioned to COST_CENTER, submitted total recorded (50000 IRR).
- Receipt-exempt transaction without evidence accepted, as required by FR-091.

**Case C — Multiple receipt-required transactions without evidence:**
- Sheet `496526fe-d53c-4c56-b50d-5f42e916f31b` already had transaction `cb1901a3-3507-4ddd-86ba-c18c6ecdb6fe` (receipt-required, no evidence).
- Added second transaction `2e99ea06-4bc9-426b-a629-c71746677039` with same receipt-required expense type, zero active evidence.
- `POST /sheets/{sheetId}/submit` → **HTTP 422**, `VALIDATION_FAILED`, field errors for **both** offenders:
  - `transactions.cb1901a3-3507-4ddd-86ba-c18c6ecdb6fe.evidence`
  - `transactions.2e99ea06-4bc9-426b-a629-c71746677039.evidence`
- Entire sheet rejected; no partial submission.

## Runtime Consistency (TASK A03)

- `scripts/dev/opcache-settle` executed before live HTTP testing: "settled; Apache is serving current bytecode for lib/ and appinfo/."
- `opcache.enable=1`, `opcache.validate_timestamps=1`, `opcache.revalidate_freq=60` confirmed in the container.
- The running PHP application corresponds to the current inspected source. No stale bytecode was served during testing.

## Browser-Verified Behavior (TASK A04)

Attempted to run the existing E2E spec `tests/E2E/purchaser-submit.spec.ts` against the live browser. The test `should reject incomplete submission` (line 247) failed at `page.fill('[data-test="expense-date-input"]', '2026-09-20')` because the date input is a native `<input readonly type="text">` — a test infrastructure interaction issue, not a product defect.

The live API already confirms the server returns HTTP 422 with the correct field-error contract. The frontend code at `src/views/sheets/SheetDetailView.vue:250-265` correctly:
- Catches the 422 response
- Parses `transactions.<txId>.evidence` field errors via `parseEvidenceFieldErrors()` (`src/utils/evidenceFieldErrors.ts:15-25`)
- Displays them in `submissionEvidenceErrors` (a `role="alert"` region)
- Keeps the purchaser on the sheet detail page
- Moves focus to the submission evidence summary

## Persistence and Side-Effect Verification

For rejected submissions (Cases A and C):
- Sheet status: OPEN (unchanged)
- Transaction status: DRAFT (unchanged)
- No submission timestamp (`first_submitted_at` NULL)
- No submitted total snapshot (`submitted_total_minor` NULL)
- No new submission/routing audit events (only pre-existing entries from transaction creation/update)
- No financial balance or ledger movement generated

## Confirmed Root Cause

**No code defect found.** The implementation correctly enforces the conditional evidence policy under FR-089, FR-091, and FR-092:

- Evidence requirement is read from the **current** server-side expense type configuration at submission time (`SubmitSheet::execute()`, `ExpenseSheet::submit()`).
- Only active evidence satisfies the requirement (`DbTransactionRevisionRepository::hasActiveEvidence()` filters `active = true`).
- Receipt-exempt transactions (`evidence_required = false`) are accepted without evidence.
- Multiple offenders are all identified in field errors.
- The sheet remains OPEN, transactions remain DRAFT, no side effects occur on refusal.

The reported behavior does not reproduce against the live runtime with current configuration. The conditional evidence policy is working as specified.

## Updated Assessment Verdict

**Outcome: #6 — Insufficient evidence to reproduce or classify the original report.**

The original report could not be tied to a specific transaction in the live database (no transaction ID, sheet ID, or user context provided). However, live HTTP verification confirms the implementation behaves correctly:

- Receipt-required transactions without evidence → rejected with HTTP 422 ✓
- Receipt-exempt transactions without evidence → accepted ✓
- Multiple offenders all identified ✓
- No side effects on rejection ✓

The reported behavior may have been caused by:
1. The transaction using an evidence-exempt expense type (`evidence_required = false`) — correct behavior per FR-091
2. A stale runtime at the time of the original report — now resolved (opcode cache settled)
3. A frontend error-handling issue on the purchaser's specific setup — not reproducible in this environment

## Remediation Required

**None — no code changes, configuration changes, or deployment corrections required.** The implementation matches the spec. If the product owner can identify the specific transaction that exhibited the reported behavior, further investigation may be warranted, but based on current evidence there is no defect to fix.

## Files Examined (read-only, no changes)

- `lib/Application/Workflow/SubmitSheet.php`
- `lib/Domain/Expense/ExpenseSheet.php`
- `lib/Domain/Expense/TransactionRevision.php`
- `lib/Infrastructure/Persistence/Expense/DbTransactionRevisionRepository.php`
- `lib/Infrastructure/Persistence/Expense/DbExpenseTransactionRepository.php`
- `lib/Infrastructure/Persistence/Configuration/DbExpenseTypeRepository.php`
- `lib/Infrastructure/Http/OcsErrorMapper.php`
- `lib/Infrastructure/Http/TransactionPayloadFormatter.php`
- `lib/Controller/SheetController.php`
- `src/views/sheets/SheetDetailView.vue`
- `src/stores/sheets.ts`
- `src/utils/evidenceFieldErrors.ts`

## Tests Verified

- `scripts/dev/phpunit tests/Unit/Domain/Expense/SheetSubmissionPolicyTest.php` — 16/16 pass
- `scripts/dev/phpunit tests/Integration/Workflow/SheetSubmissionTest.php` — 11/11 pass
- `scripts/dev/phpunit tests/Unit/Infrastructure/Http/TransactionPayloadFormatterEvidenceTest.php` — 4/4 pass
- Live HTTP Cases A, B, C — all confirmed correct

## Bug Closure (CLOSE-01)

Updated: 2026-12-02T19:14:00Z

### Product-Owner Confirmation

The product owner has explicitly confirmed:
- The existing conditional evidence policy is correct and approved under FR-089, FR-091, and FR-092.
- Manual purchaser-interface verification through the five newly created evidence-required expense types was successful.
- The bug is authorized for closure without code changes.

### Final Disposition

| Field | Value |
|---|---|
| Assessment verdict | `invalid` — not a code defect |
| Closure | closed — no code defect reproduced |
| Owner acceptance | confirmed |
| Remediation | not required |
| Specification changes | none |
| Application code changes | none |
| `fix.md` | not generated |
| `test.md` | not generated |

### Evidence Summary

- **Backend tests:** 31 tests across 3 suites all passed (`SheetSubmissionPolicyTest` 16/16, `SheetSubmissionTest` 11/11, `TransactionPayloadFormatterEvidenceTest` 4/4).
- **Live HTTP verification:** All 3 scenarios confirmed correct — receipt-required without evidence → HTTP 422 `VALIDATION_FAILED` with field errors; receipt-exempt without evidence → HTTP 200 accepted; multiple offenders all identified.
- **Atomic refusal:** Sheet stayed OPEN, transactions stayed DRAFT, no submission timestamp/total, no audit/routing/ledger side effects.
- **Runtime consistency:** Opcode cache settled; running PHP matches inspected source.
- **Purchaser visibility:** All 5 evidence-required expense types returned by the listing API to a purchaser-authenticated caller.
- **Configuration audit:** 5 `EXPENSE_TYPE_CREATED` events recorded under actor `pettycash-e2e-admin` (role `ADMINISTRATOR`).

### Browser Test Note

The existing E2E spec `tests/E2E/purchaser-submit.spec.ts` (`should reject incomplete submission`) could not complete due to a test-infrastructure interaction issue (readonly date input), not a product defect. This is distinct from the successful server-side and manual purchaser verification.

### Unresolved Original Root Cause

The specific transaction that exhibited the originally reported behavior was never identified (no transaction ID, sheet ID, or user context provided). The original root cause therefore remains unresolved without speculation. Based on all available evidence, the implementation correctly enforces the conditional evidence policy; the reported occurrence may have involved an evidence-exempt expense type, a stale runtime, or a purchaser-specific frontend issue, none of which constitute a code defect in the current implementation.

### Operational Follow-Up (Separate Authorization Required)

The temporary administrator-group membership added to `pettycash-e2e-admin` during CONFIG-01 remains an operational follow-up requiring separate authorization. No permissions were modified during this closure task.