# Bug Fix: returns-queue-correction-authorization-projection

- **Slug**: returns-queue-correction-authorization-projection
- **Assessment**: `.specify/bugs/returns-queue-correction-authorization-projection/assessment.md` (valid, high severity)
- **Owner authorization**: Product owner explicitly authorized on 2026-12-29 to add an optional server-computed `allowedActions` projection to `GET /returns`.

## Root cause

`GET /returns` → `ReviewController::returns()` → `formatSummary()` → `TransactionPayloadFormatter::summary()` omitted `allowedActions` from `TransactionSummary` items. The frontend correctly gates the Correct action on `allowedActions.canCorrect === true` and `status === 'AWAITING_PURCHASER_CORRECTION'`, but since `allowedActions` was never present on returns-queue items, `canCorrect` was always missing/false and the Correct action was permanently hidden.

The server-side `allowedActions()` calculation already existed (used by `TransactionDetail`) and correctly computes `canCorrect` from `$isOwner && $transaction->status->value === 'AWAITING_PURCHASER_CORRECTION'`. The gap was purely that `summary()` did not project it and the contract did not authorize it on `TransactionSummary`.

## Changes

### `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`

Added optional `allowedActions: { $ref: '#/components/schemas/CapabilitySet' }` to the `TransactionSummary` schema properties (after `isCorrectedAndResubmitted`). It remains optional and is NOT added to the `required` list, preserving backward compatibility.

### `lib/Infrastructure/Http/TransactionPayloadFormatter.php`

**`summaryArray()`** (`:120`): Added `'allowedActions' => $this->allowedActions($transaction)` to the `TransactionSummary` return array. This reuses the existing server-side `allowedActions()` calculation — no new database lookup, no N+1, no new endpoint, no new permission or role. Authorization remains server-authoritative.

Because `detail()` calls `summary()` and then merges `allowedActions` via `array_merge`, the `detail()` path is unaffected (the same value overwrites itself).

### `specs/012-returned-transaction-management/spec.md`

Recorded an additional owner-approved additive exception to FR-012-083 (2026-12-29): one optional, additive, backward-compatible `allowedActions: CapabilitySet` property is permitted on the existing `TransactionSummary` response object served by `GET /returns`, populated from the existing server-side `allowedActions()` calculation, with no new lookups/endpoints/permissions/roles. The frontend's existing defensive gate is unchanged.

## Tests

Added to `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterCapabilitiesTest.php`:

- `testSummaryEmitsCanCorrectForOwnerOnAwaitingPurchaserCorrection` — `summary()` emits `allowedActions.canCorrect === true` for the owner of a returned transaction.
- `testSummaryOmitsCanCorrectForNonOwnerOnAwaitingPurchaserCorrection` — `summary()` emits `allowedActions.canCorrect === false` for a non-owner.
- `testSummaryOmitsCanCorrectForWrongStatus` — `summary()` emits `allowedActions.canCorrect === false` for a non-returned transaction.

Added to `tests/Contract/Controller/ManagementReviewControllerTest.php`:

- `testReturnsQueueItemsCarryAllowedActions` — `GET /returns` items carry `allowedActions` as an array with `canCorrect` as a boolean key.

## Verification

Run `scripts/dev/phpunit tests/Unit/Infrastructure/Http/TransactionPayloadFormatterCapabilitiesTest.php` and `scripts/dev/phpunit tests/Contract/Controller/ManagementReviewControllerTest.php`. All pre-existing tests continue to pass; the new tests pass with the fix in place.

## Authorization and scope

- No workflow transitions, financial rules, settlement, database schema, evidence rules, or role/permission checks changed.
- No new endpoint, no broadened role-based visibility.
- `allowedActions` remains server-computed; no authorization derived in the Vue layer.
- The frontend's existing gate (`allowedActions.canCorrect === true` && `status === 'AWAITING_PURCHASER_CORRECTION'`) is unchanged — missing or `false` never enables correction (FR-005-041 / FR-012-083).
- No Git operations performed.

## Git state

Working tree modified: `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`, `lib/Infrastructure/Http/TransactionPayloadFormatter.php`, `specs/012-returned-transaction-management/spec.md`, `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterCapabilitiesTest.php`, `tests/Contract/Controller/ManagementReviewControllerTest.php`, `.specify/bugs/returns-queue-correction-authorization-projection/fix.md`. No commit/stage/push performed.