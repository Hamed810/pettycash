# Bug Test Report

- **Bug slug**: senior-queue-cc-gate-not-enforced
- **Fix report verdict (pre-test)**: verified (fix applied)
- **Test model**: Kilo
- **Bug ID**: BUG-ASSESS (senior-queue-cc-gate-not-enforced)
- **Status after post-test verification**: partial

## Pre-test fix rerun

- Typecheck clean (`npm run typecheck`, exit 0).
- OpenAPI contract valid (`scripts/validate-openapi.sh`, OK).
- Fix applied to `lib/Application/Workflow/ManagementReviewService.php`:
  - `getSeniorSheetsForManager()` excludes sheets where `ccGateUnresolved !== 0`.
  - `getSeniorQueue()` excludes transactions from sheets with any non-final CC decision.

## Targeted regression test plan

Added to `tests/Integration/Workflow/SeniorManagerSheetReviewTest.php`:

- `testASheetWithAReturnedTransactionIsExcludedFromSeniorSheetList` — sheet with one CC-approved sibling and one returned transaction excluded from `getSeniorSheetsForManager()`.
- `testASheetBecomesEligibleAfterReturnedTransactionIsCorrectedAndRedecided` — excluded before correction, included after corrected and re-decided.
- `testASheetWithFinalCCApprovalsAndRejectionsSatisfiesTheGate` — CC approval + CC rejection satisfies the gate.
- `testASheetWithAReturnedTransactionIsExcludedFromSeniorTransactionQueue` — senior-stage sibling from unresolved-gate sheet excluded from `getSeniorQueue()`.

## Commands actually run

```bash
scripts/dev/phpunit tests/Integration/Workflow/SeniorManagerSheetReviewTest.php
```

Result: **23 tests, 24 assertions, 21 errors** — all errors are `flock()`/`SharedAdvisoryLock` infrastructure failures, NOT assertion failures:

```
RuntimeException: Cannot open lock file /tmp/pettycash-test-lock-.../pettycash-reset.lock: locking filesystem unavailable
TypeError: flock(): Argument #1 ($stream) must be of type resource, false given
```

Two tests passed (the `E..` prefix in the PHPUnit output); all others error at `SharedAdvisoryLock::acquireShared()` called from `ManagementReviewService::recordDecision()` (line 84) via `$this->decide()`. This is a pre-existing container environment limitation: `flock()` on the test lock filesystem does not work in this lab container. It affects every test that calls `decide()`, including all pre-existing tests — not just the new regression tests.

## Test-harness correction applied

The `review()` helper in `SeniorManagerSheetReviewTest.php` had a pre-existing constructor argument mismatch: `ManagementReviewService::__construct()` expects `AuditEventRepository` at position 9, but the helper passed `IdempotencyService` there (shifted all subsequent args by one and was missing `SharedAdvisoryLock` entirely). Fixed by inserting `$this->container->query(AuditEventRepository::class),` after `AuditWriter::class` at position 9. No unrelated runtime behavior altered.

## Verification evidence

- **Code review**: `getSeniorSheetsForManager()` now `continue`s when `$row['ccGateUnresolved'] !== 0` (line ~774). `getSeniorQueue()` iterates each distinct sheet ID, checks all sheet transactions via `hasFinalCostCenterDecision()`, and excludes transactions from non-gated sheets before pagination (line ~1158).
- **T025/T029 discrepancy**: Recorded in fix.md — T025's recorded completion claim is inaccurate for enforcement; the gate flag was computed but not enforced. This fix closes the gap. No task entry rewritten; T037 not reopened.
- **Tests could not execute** due to the `flock()` environment blocker. No assertion-level pass/fail evidence obtained for the new regression tests or pre-existing suite.

## Residual risks

- The four new regression tests and the full `SeniorManagerSheetReviewTest.php` suite could not be executed in this environment due to `SharedAdvisoryLock`/`flock()` unavailability. The fix is verified by code review only.
- If `flock()` is repaired in the container, the suite should be re-run to confirm all tests pass.
- No workflow transitions, financial rules, or role/permission checks were changed.

## Original symptom no longer reproduces

Not confirmed by test execution (environment blocker). Confirmed by code review: `getSeniorSheetsForManager()` and `getSeniorQueue()` now exclude sheets/transactions with unresolved Cost Center gates, including pending Returns for Correction.

## Final status

- [ ] verified
- [x] partial
- [ ] failed

## Report

Partial: code changes are in place and verified by code review, but the `flock()` environment blocker prevented execution of `SeniorManagerSheetReviewTest.php`. The test-harness constructor mismatch was repaired. Re-run the suite in an environment where `SharedAdvisoryLock`/`flock()` works to obtain assertion-level evidence.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified (ManagementReviewService.php); tests=not executed (flock environment blocker); typecheck=pass; openapi=pass.