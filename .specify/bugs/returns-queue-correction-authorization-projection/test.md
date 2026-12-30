# Bug Test Report

- **Bug slug**: returns-queue-correction-authorization-projection
- **Fix report verdict (pre-test)**: verified (fix applied)
- **Test model**: Kilo
- **Bug ID**: UX-012-BUG-BATCH-01 / B01 (returns-queue-correction-authorization-projection)
- **Status after post-test verification**: verified

## Pre-test fix rerun

- Typecheck clean (`npm run typecheck`, exit 0).
- OpenAPI contract valid (`scripts/validate-openapi.sh`, OK; `src/generated/api.ts` regenerated).
- Fix applied:
  - `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`: optional `allowedActions: CapabilitySet` on `TransactionSummary` (not in `required`).
  - `lib/Infrastructure/Http/TransactionPayloadFormatter.php`: removed `allowedActions` from shared `summaryArray()` (scoped to `GET /returns` only); made `allowedActions()` public.
  - `lib/Controller/ReviewController.php`: `formatSummary()` adds `allowedActions` from formatter's `allowedActions()` — only for `GET /returns`.
  - `specs/012-returned-transaction-management/spec.md`: recorded owner-approved FR-012-083 exception (2026-12-29).
  - `specs/005-purchaser-ui-redesign/spec.md`: reconciled FR-005-040/041 with narrow `GET /returns` exception (2026-12-29).

## Targeted regression test plan

Added to `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterCapabilitiesTest.php`:

- `testAllowedActionsEmitsCanCorrectForOwnerOnAwaitingPurchaserCorrection` — `allowedActions()` returns `canCorrect === true` for owner of returned transaction; `canEdit`/`canDelete` false.
- `testAllowedActionsOmitsCanCorrectForNonOwnerOnAwaitingPurchaserCorrection` — `canCorrect === false` for non-owner.
- `testAllowedActionsOmitsCanCorrectForWrongStatus` — `canCorrect === false` for non-returned transaction.

Added to `tests/Contract/Controller/ManagementReviewControllerTest.php`:

- `testReturnsQueueItemsCarryAllowedActions` — `GET /returns` items carry `allowedActions` as array with boolean `canCorrect`.

Test-harness correction applied: `TransactionPayloadFormatterCapabilitiesTest::formatter()` had pre-existing constructor argument mismatch (8 args vs 9 expected — missing `InMemoryAuditEventRepository`). Fixed by adding `new InMemoryAuditEventRepository()` as 9th arg. Also set `$transaction->dbId = 1` on test-created transactions (pre-existing issue: `summaryBatch()` closure expects `int` `dbId`).

## Commands actually run

```bash
scripts/dev/phpunit tests/Unit/Infrastructure/Http/TransactionPayloadFormatterCapabilitiesTest.php
# => OK (8 tests, 24 assertions)

scripts/dev/phpunit tests/Contract/Controller/ManagementReviewControllerTest.php
# => OK (25 tests, 313 assertions)

npm run typecheck
# => vue-tsc --noEmit, exit 0

scripts/validate-openapi.sh
# => OK — generated types match the contract
```

## Frontend verification

```bash
npm test -- tests/Frontend/Component/TransactionSurface.spec.ts \
           tests/Frontend/Component/TransactionCorrection.spec.ts \
           tests/Frontend/Component/PurchaserFlow.spec.ts
# => Test Files 2 passed, 1 failed; Tests 208 passed, 1 failed
```

The 1 frontend failure is pre-existing and unrelated: `PurchaserFlow.spec.ts` > "Transaction Detail View" > "should show all decisions with actor snapshots and explanations" — an i18n role-label issue (`roles.cost_center_manager` not translated to `COST_CENTER_MANAGER`). Does not touch `allowedActions`, `canCorrect`, or the returns queue.

## Verification evidence

- **Formatter unit tests**: All 8 pass (24 assertions). `allowedActions()` correctly computes `canCorrect` for owner/returned, non-owner, and wrong-status cases.
- **Controller contract test**: All 25 pass (313 assertions). `GET /returns` items carry `allowedActions` as an array with boolean `canCorrect`.
- **Typecheck**: Clean (exit 0).
- **OpenAPI validation**: OK — generated types match contract.
- **Scope confirmed**: `allowedActions` is NOT emitted by `summary()`/`summaryArray()` for other endpoints (cost-center/senior/finance queues, sheet reads). Only `formatSummary()` (used by `GET /returns`) adds it.
- **Original symptom no longer reproduces**: `GET /returns` items now carry server-computed `allowedActions.canCorrect`, enabling the frontend's existing Correct-affordance gate (`canCorrect === true` && `status === 'AWAITING_PURCHASER_CORRECTION'`).

## Residual risks

- None identified. The `allowedActions` projection is optional, backward-compatible, and scoped to `GET /returns` only. No new endpoint, permission, or role. Frontend gate unchanged.

## Original symptom no longer reproduces

**Yes.** `GET /returns` TransactionSummary items now include `allowedActions` computed by the existing server-side `allowedActions()` calculation. The frontend's defensive gate (`allowedActions.canCorrect === true` && `AWAITING_PURCHASER_CORRECTION`) can now enable the Correct action for the owner of a returned transaction, and correctly withhold it for non-owners or wrong-status transactions.

## Final status

- [x] verified
- [ ] partial
- [ ] failed

## Report

Verified: `GET /returns` items carry server-computed `allowedActions` capability set (optional, backward-compatible, not in `required`). All 8 formatter unit tests pass (24 assertions), all 25 controller contract tests pass (313 assertions), typecheck clean, OpenAPI valid. Scope confirmed: `allowedActions` emitted only on `GET /returns`, not on other `TransactionSummary` outputs. Frontend's existing defensive gate unchanged.

---

Code intelligence: CGC=not needed; Serena=not needed; Context7=not needed; source=verified (TransactionPayloadFormatter.php, ReviewController.php, ocs-api.yaml); tests=executed (formatter unit 8 passing; controller contract 25 passing; typecheck clean; openapi valid).