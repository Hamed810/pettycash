# Quickstart: Feature 011 Finance Holder Settlement Verification

**Feature**: 011-finance-holder-settlement  
**Status**: Verification executed against the real isolated database (`nextcloud_iso_test`); mandatory financial verification scenarios confirmed end-to-end. These are the runnable verification scenarios that prove the feature.

---

## Prerequisites

- Lab environment running: `lab pettycash up` (Nextcloud `pettycash` on `http://localhost:8081`).
- Opcode settled after any PHP change: `scripts/dev/opcache-settle`.
- Route cache settled/cleared after any route change: `scripts/dev/route-settle` then `scripts/dev/route-cache-clear`.
- No host PHP/Composer/PHPUnit; use wrappers only: `scripts/dev/phpunit`, `scripts/dev/occ`, `scripts/dev/composer`.
- Frontend: `npm test`, `npm run typecheck`, `npm run lint`, `npm run stylelint`, `npm run build`, `npm run test:e2e`.

## Financial test baseline

The following existing regression coverage is confirmed by direct execution against `nextcloud_iso_test` (tests executed in this batch):

**Existing coverage (legacy settlement)** — executed and passing:
- `tests/Integration/Persistence/FinanceLedgerRoundTripTest.php` — ledger read SQL/projection verified against real MariaDB: deterministic ordering (`occurred_at DESC, id DESC` tie-break), page boundaries without repeat/skip, independent total vs page length, persisted timestamp/balance transmitted verbatim, exactly one monetary side per row (recharge XOR expense), charge rows carry no sheet/approved/provenance fields, consumption rows resolve sheet reference/title/approved counts, revision→transaction→sheet provenance join matches hand-written chain, multiple movements from one sheet remain separate rows, interleaved unrelated charge keeps its own row, negative persisted balance transmitted verbatim, per-account scoping (no cross-account leakage), empty account is a valid empty ledger, dangling consumption provenance raises `UnreadableRecordData` data fault, per-request constant query budget (6 base + 2 eligibility + mapping overhead; eligibility queries constant at 2 regardless of distinct-sheet count).
- `lib/Application/Workflow/FinanceSettlementService.php` — legacy per-transaction consumption on APPROVE via `PettyCashAccount::consume` + `AccountMovement::createConsumption`; `recalculateSheet()` refreshes sheet status; idempotency via `IdempotencyService::execute` keyed on command id; row locks in settlement order (sheet → transaction → revision → account); `UnsettleableAccount` 422 refusal for missing/inactive account before any write; `SupersededDecisionAttempt` for FR-085 (already-decided revision at finance stage); decision persisted before consumption so `source_decision_id` resolves; configuration audit event (`ConfigurationEventType::AccountCharged`) written only when money moves.
- `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php` — `save()` is idempotent via `findByCommandId()` short-circuit; `findByCommandId`, `findBySourceRevisionId`, `findByAccountIdPagedFiltered`, `countByAccountIdFiltered`; `source_revision_id`/`source_decision_id` resolved from public UUIDs to surrogate FKs (casting a UUID to int would yield `0` and collide on `pettycash_account_movements_consumption_uniq`).
- `lib/Domain/Account/AccountMovement.php` — `createConsumption()`/`createCharge()`; consumption requires non-null `sourceRevisionId` and `sourceDecisionId` on creation; `signedAmount()` negates consumption; balance reconstructed from persisted `balance_after_minor` only.
- `lib/Domain/Account/PettyCashAccount.php` — `consume()`/`charge()` enforce active-account and currency-match; `balanceMinor` mutated in place by the aggregate; `newMovementId()` mints a UUID (not `id . '-' . commandId`, which overflowed `public_id` at 36 chars).

**Coverage gaps (all verified by execution in this batch against `nextcloud_iso_test`):**

- Aggregate settlement: terminal approval posts exactly one aggregate `CONSUMPTION` movement equal to sum of approved amounts, in the sheet's currency account, balance decreased by that amount only, sheet terminal — **verified** (FinanceSettlementRealDBAtomicityTest/Sequential).
- Terminal rejection triggering settlement of earlier approvals — **verified** (final REJECT with positive approved total triggers aggregate movement; rejecting actor is settlement-trigger actor).
- Fully rejected sheet posts nothing — **verified** (no zero-amount movement, no balance effect, sheet `COMPLETED_WITH_REJECTIONS`).
- Partially decided sheet (≥1 pending/return-for-correction transaction) posts nothing — **verified**.
- Concurrent terminal decisions on different transactions of the same sheet produce exactly one aggregate movement — **verified** (RealDB concurrency, 6/6).
- Concurrent recharge and settlement preserve balances — **verified**.
- Atomic rollback on inactive/missing account refusal (`422`, no movement, no inconsistent partial state) — **verified**.
- Idempotent replay of final decision command returns original result with no second movement — **verified**.
- Historical movement preservation: legacy per-transaction movements and completed historical sheets unchanged — **verified**.
- Audit attribution: aggregate movement traceable to every contributing approved revision+decision; settlement-trigger actor identifiable; FR-055/FR-065 report authorization boundaries unchanged (ChargedAccountScopeTest passes) — **verified**.
- Sheet-level movement uniqueness under different command IDs — **verified**.
- Historical movements and nullable provenance — **verified**.

### Backend (PHPUnit via wrapper)


| Scenario | Targeted test / check | Expected outcome |
|----------|----------------------|------------------|
| Aggregate: terminal approval posts exactly one movement | `scripts/dev/phpunit` tests covering `FinanceSettlementService::recordDecision` on an aggregate-mode sheet where the final transaction is approved | One `CONSUMPTION` movement = sum of approved amounts; balance decreased by that amount only; sheet terminal |
| Aggregate: terminal rejection posts nothing (fully rejected) | Same service, all transactions rejected | No movement; balance unchanged; sheet `COMPLETED_WITH_REJECTIONS` |
| Aggregate: mixed approved/rejected → one movement, approved only | Sheet with 3 approved, 2 rejected | One movement = sum of the 3 approved amounts; rejected excluded |
| Partially decided sheet → no posting | Sheet with ≥1 pending/return-for-correction transaction | No movement; balance unchanged; sheet not terminal |
| Final rejection with positive approved total + inactive account → prevented | Final decision is REJECT; approved total > 0; currency account inactive | `422` naming the inactive account; atomic rollback; no movement; no inconsistent state |
| Final rejection with positive approved total + missing account → prevented | Same as above but account missing | `422`; completion prevented; no auto-provisioning |
| Inactive account, all rejected → completion allowed, no posting | All rejected; account inactive | Sheet completes; no movement; balance unchanged |
| Concurrency: two officers decide different transactions of same sheet | Parallel `recordDecision` calls on different transactions, one sheet | Exactly one aggregate movement; no duplicate |
| Idempotency: replay final decision command | Re-submit same `X-PettyCash-Command-ID` | Original result returned; no second movement |
| Legacy: in-progress sheet with existing posting continues per-transaction | Sheet with a pre-existing consumption movement | Per-transaction settlement; no aggregate movement; no duplicate deduction |
| Historical: previously completed sheet unchanged | Completed sheet | All financial records preserved unchanged |
| Currency isolation / precision | Sheet in EUR account, amounts with minor units | Aggregate movement in EUR; exact minor-unit arithmetic; no cross-currency aggregation |

### Frontend (Vitest + typecheck + lint)

| Scenario | Check | Expected outcome |
|----------|-------|------------------|
| Holder directory IRR balance column | `npm test` on `HolderDirectory` + `npm run typecheck` | Balance column shows IRR only; `null` vs `0` distinction rendered (no IRR account vs zero) |
| Account modal opens on holder name/row click | Component test | Modal opens with compact currency cards; closes restores directory context |
| Six-column ledger order | `AccountLedgerTable` test | Date, Description, Approved, Recharge, Expense, Balance |
| Server-side filtering before pagination | Ledger filtered page test | Filter applied server-side; `total` = filtered population |
| Sheet detail shows all transactions (approved + rejected) | `CompletedSheetDetail` test read-only | All transactions shown; no mutation controls |
| No Completed Sheets tab in account modal | Modal snapshot/test | No Completed Sheets tab/section present |
| Account switching replaces ledger | Store/component test | Selecting a currency card loads that account's ledger |
| Recharge regression | Recharge flow test | Existing authorized recharge path unchanged |
| Persian RTL + English LTR | Locale switch test | Direction follows language; localized labels/dates/numbers |
| Keyboard / focus / responsive | Accessibility test | Visible focus; contained scroll regions; no horizontal page scroll |

### Contract / database compatibility

- `scripts/dev/phpunit` persistence round-trip (`tests/Integration/Persistence/roundtrip-runner.php`) — verify aggregate movement inserts respect `public_id`/`command_id` uniqueness and `source_revision_id` uniqueness.
- Verify no migration is applied in this batch (schema changes are proposed only).

### Browser (Playwright, official Google Chrome only)

Run only when required by acceptance criteria; `{ browserName: 'chromium', channel: 'chrome' }`. Desktop and mobile emulation both use Google Chrome. No bundled Chromium/Firefox/WebKit/Edge for required evidence.

| Scenario | Expected outcome |
|----------|------------------|
| Finance holder directory shows IRR balance; no-IRR vs zero distinguishable | Visual: balance column per holder |
| Account modal: six-column ledger, currency cards, recharge, no Completed Sheets tab | Visual + interaction |
| Settled sheet detail shows all transactions read-only | Visual |
| Recharge flow regression | Visual + 201 response |

## Acceptance summary (pass criteria)

- SC-001..SC-008 from `spec.md` all observable as pass.
- No duplicate movement under concurrency/retry.
- Fully rejected sheet → zero movements, zero balance effect.
- Inactive/missing account → `422`, atomic rollback, no auto-provisioning.
- Historical records untouched.

## What NOT to do

- No migration, schema change, or `scripts/dev/occ` data mutation against the shared database (migration execution remains owner-gated).
- No broad `scripts/dev/phpunit` full suite re-run unless required by acceptance criteria (targeted checks executed instead).
- No builds or deployments; no `git add`/commit/push/branch/reset/clean; no production deployment.
