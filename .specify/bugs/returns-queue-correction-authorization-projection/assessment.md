# Bug Assessment: Returns Queue Correct action never visible in production

- **Slug**: returns-queue-correction-authorization-projection
- **Created**: 2026-12-08T23:20:00Z
- **Source**: Feature 012 Batch 03 report (US1 Purchaser Returns Queue); no URL supplied
- **Verdict**: valid
- **Severity**: high

## Report (verbatim / summarized)

Feature 012 Batch 03 (T011–T019) implemented the purchaser Returns Queue frontend
(`src/views/reviews/ReturnsQueueView.vue`). The Correct action visibility is gated on:

- `item.allowedActions?.canCorrect === true`
- `item.status === 'AWAITING_PURCHASER_CORRECTION'`

Missing or false `canCorrect` must never enable correction (FR-005-041 / FR-012-083).

The frontend type was extended with `allowedActions?: AllowedActions` on `TransactionSummary`
(`src/types/api.ts`), but `TransactionPayloadFormatter::summary()` — the projection served by
`GET /returns` — does not emit `allowedActions`. The `detail()` projection does emit it
(`TransactionPayloadFormatter.php:130`), so the server-side capability calculation already
exists and is reused for `TransactionDetail`. Because `GET /returns` uses `summary()` (via
`ReviewController::formatSummary()` → `summary()`), `allowedActions` is never present on
returns-queue items, so `canCorrect` is always missing/false and the Correct action can
never appear in production. The frontend's defensive gating (missing/false never enables)
means Correct is permanently hidden.

## Symptom

The purchaser's Returns Queue renders the View action for every authorized row but never
renders the Correct action, even for transactions the server would authorize for correction
(owner + `AWAITING_PURCHASER_CORRECTION`). Expected: Correct appears exactly when
`allowedActions.canCorrect === true` and status is `AWAITING_PURCHASER_CORRECTION`.

## Reproduction

1. Open the lab (`http://localhost:8081`) as a purchaser with returned transactions in
   `AWAITING_PURCHASER_CORRECTION` status.
2. Open `/apps/pettycash/#/reviews/returns`.
3. Inspect a returned transaction row: the `View` button is present; the `Correct` button
   is absent (or the "Correction not authorized" note is shown) even though the server's
   `allowedActions()` would compute `canCorrect === true` for this actor/transaction.
4. Confirm via the network trace that `GET /returns` items carry no `allowedActions` key.

## Suspected Code Paths

- `lib/Infrastructure/Http/TransactionPayloadFormatter.php:57-94` — `summary()` does not emit
  `allowedActions` (root cause).
- `lib/Infrastructure/Http/TransactionPayloadFormatter.php:120-131` — `detail()` DOES emit
  `allowedActions` via `array_merge($this->summary(...), ['allowedActions' => ...])`.
- `lib/Infrastructure/Http/TransactionPayloadFormatter.php:368-421` — `allowedActions()`
  already computes `canCorrect` from `$isOwner && $transaction->status->value === 'AWAITING_PURCHASER_CORRECTION'`;
  server-side, authoritative, reused by `detail()`, unit-tested in
  `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterCapabilitiesTest.php`.
- `lib/Controller/ReviewController.php:308-339` — `returns()` (GET /returns) calls
  `formatSummary()` (line 326) → `summary()` (line 601), so `allowedActions` never reaches
  `GET /returns` items.
- `lib/Controller/ReviewController.php:598-602` — `formatSummary()` delegates to
  `$this->payloadFormatter->summary($transaction)`.
- `src/views/reviews/ReturnsQueueView.vue` — Correct gating:
  `item.allowedActions?.canCorrect === true && item.status === 'AWAITING_PURCHASER_CORRECTION'`.
- `specs/001-pettycash-v1-core/contracts/ocs-api.yaml:2314-2351` — `TransactionSummary` schema
  does not declare `allowedActions`; it appears only on `TransactionDetail` (line 2360).
- `specs/012-returned-transaction-management/spec.md:303,341` — FR-012-083 limits additive API
  fields to `correctedAwaitingDecisionCount` (B01), `Decision.revisionId`/`AuditEvent.revisionId`
  (Option A, future planned work), and `TransactionSummary.sheetTitle` (Option A, future planned
  work). `allowedActions` on `TransactionSummary` is NOT among them.

## Root Cause Hypothesis

**Confirmed (high confidence):** `GET /returns` → `ReviewController::returns()` →
`formatSummary()` → `TransactionPayloadFormatter::summary()` omits `allowedActions`. The
contract schema does not declare `allowedActions` on `TransactionSummary` (only on
`TransactionDetail`), and FR-012-083 does not approve adding it as an additive field. The
server-side capability calculation (`allowedActions()`) already exists and is correct; the
gap is purely that `summary()` does not project it and the contract does not authorize it on
`TransactionSummary`.

## Contract Authorization Gate (FR-012-083)

**NOT MET.** The approved additive API fields are exclusively:
1. `correctedAwaitingDecisionCount` (B01, owner-approved 2026-12-06, delivered and verified)
2. `Decision.revisionId` / `AuditEvent.revisionId` (Option A, owner-approved 2026-12-06, but
   "future planned work" — contract change, backend population, and tests NOT authorized by
   this specification batch)
3. `TransactionSummary.sheetTitle` (Option A, owner-approved 2026-12-07, but "future planned
   work" — contract change, backend population, and tests NOT authorized by this batch)

`allowedActions` on `TransactionSummary` is not in this list. Per spec §6/§9:
- "no API, database, or permission change is required or authorized; any further API
  expansion requires separate owner approval"
- "Do not assume that declaring a TypeScript property authorizes a backend contract change."
- "If the existing API cannot satisfy an acceptance criterion, report the exact missing data
  and stop rather than expanding the API contract."

Therefore production code MUST NOT be modified for this bug until the product owner
authorizes adding `allowedActions` to `TransactionSummary` on `GET /returns`.

## Proposed Remediation (NOT yet implemented — awaiting owner authorization)

**Preferred:** Add an optional, additive, backward-compatible `allowedActions: CapabilitySet`
property to the `TransactionSummary` schema in `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`
(remain optional, not added to any `required` list), populate it in
`TransactionPayloadFormatter::summary()` by reusing the existing `allowedActions()`
calculation (no new lookups, no N+1), and emit it from `GET /returns` via `ReviewController`.
This keeps authorization server-authoritative; the frontend already gates correctly and needs
no change.

**Files likely to change (after authorization):**
- `specs/001-pettycash-v1-core/contracts/ocs-api.yaml` — add optional `allowedActions` to
  `TransactionSummary`
- `lib/Infrastructure/Http/TransactionPayloadFormatter.php` — emit `allowedActions` in `summary()`
- `tests/Unit/Infrastructure/Http/TransactionPayloadFormatterCapabilitiesTest.php` — add
  `summary()`-level `canCorrect` scenarios
- `tests/Contract/Controller/ManagementReviewControllerTest.php` — contract-level assertion
- `tests/Frontend/Component/ReturnsQueueView.spec.ts` — already covers missing/false/true
  `canCorrect` gating (no change needed)

**Tests to add or update:**
- Unit: `summary()` emits `allowedActions.canCorrect === true` for owner +
  `AWAITING_PURCHASER_CORRECTION`; `false` for wrong status / non-owner / missing capability.
- Contract: `GET /returns` items carry optional `allowedActions`; missing/false/true gating
  preserved.

**Risks & Considerations:**
- FR-012-083 prohibits unapproved API expansion; this fix requires separate owner approval.
- Do NOT derive authorization in the Vue layer; `allowedActions` must remain
  server-computed.
- Do NOT introduce per-row database lookups; reuse `allowedActions()` which is already
  computed from in-memory transaction state + the same `AuthorizationService` the command path
  uses.
- Preserve existing `GET /returns` visibility restrictions and role-based visibility.

## Open Questions

- [NEEDS CLARIFICATION: Product owner approval to add `allowedActions: CapabilitySet` as an
  optional additive property on `TransactionSummary` in the `GET /returns` contract (FR-012-083
  gate).]

## Implementation defect vs requirement gap

This is a **requirement/contract gap**, not a pure implementation defect. The frontend gating
is correct; the server-side `allowedActions()` calculation already exists and is correct; but
`summary()` does not project it and the contract/schema does not authorize `allowedActions` on
`TransactionSummary`. Until the product owner authorizes this additive contract field, the
Correct action cannot function in production (it will always be hidden by the frontend's
defensive missing/false gating).

## Diagnostic artifacts

- Source verified: `TransactionPayloadFormatter.php:57-94` (summary omits `allowedActions`),
  `:120-131` (detail includes it), `:368-421` (allowedActions calculation); `ReviewController.php:308-339`
  (returns uses formatSummary→summary), `:598-602` (formatSummary delegates to summary);
  `ocs-api.yaml:2314-2351` (TransactionSummary schema lacks `allowedActions`); `spec.md:303,341`
  (FR-012-083 approved additive fields list excludes `allowedActions`).
- Tests: `TransactionPayloadFormatterCapabilitiesTest.php` covers `allowedActions()` on
  `detail()` but not on `summary()`; `ReturnsQueueView.spec.ts` covers frontend gating
  (missing/false/true `canCorrect`).

## Git state

Working tree contains pre-existing uncommitted changes (deleted/rebuilt `css/`/`js/` build
assets from the earlier `npm run build`, plus prior Batch 03 frontend source changes) that are
**not** part of this task and were left untouched. This assessment writes only
`.specify/bugs/returns-queue-correction-authorization-projection/assessment.md`; no application
source was modified. No commit/stage/push performed. Branch: `main`.

## Code intelligence

CGC=not needed; Serena=not needed; Context7=not needed; source=verified
(`TransactionPayloadFormatter.php`, `ReviewController.php`, `ocs-api.yaml`, `spec.md`);
tests=executed (`TransactionPayloadFormatterCapabilitiesTest.php` covers `detail()`-level
`allowedActions`; `ReturnsQueueView.spec.ts` covers frontend gating).

## Next step

Owner clarification required: authorize adding optional `allowedActions: CapabilitySet` to
`TransactionSummary` on `GET /returns` (FR-012-083 gate). Once authorized,
`/speckit.bug.fix slug=returns-queue-correction-authorization-projection` then
`/speckit.bug.test slug=returns-queue-correction-authorization-projection`.
