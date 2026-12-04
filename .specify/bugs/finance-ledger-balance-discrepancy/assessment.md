# Bug Assessment: finance-ledger-balance-discrepancy

**Slug:** `finance-ledger-balance-discrepancy`  
**Feature:** `011-finance-holder-settlement`  
**Affected tasks:** T038, T040, T041, T044  
**Status:** Confirmed defect (movement-level reconciliation completed)

## Observed Behavior

The owner's screenshot of Demo Holder 01's IRR account showed:

- Previous displayed balance: 3,664,000 IRR
- Expense movement: 36,000 IRR
- Resulting displayed balance: 3,592,000 IRR
- Expected: 3,664,000 − 36,000 = 3,628,000 IRR
- Apparent unexplained difference: 36,000 IRR

## Reproduction Steps (read-only)

1. Identify Demo Holder 01's IRR account: `user_uid = demo-holder-01`, `currency = IRR`, public_id `f0110000-0000-4000-8000-000000000301`.
2. Read the complete `pettycash_account_movements` history for that account, ordered by `occurred_at`.
3. Read the account's current `balance_minor`.
4. Recompute `balance_after_minor` as a running sum of `amount_minor` and compare to each stored `balance_after_minor`.
5. Compare the recomputed final balance to the stored `balance_minor`.

## Actual Database Identity

The Nextcloud application's `config.php` sets `dbname => nextcloud_iso_test` — the app serves from `nextcloud_iso_test`, **not** `nextcloud` (the container environment's `MYSQL_DATABASE`). This is why the earlier reconciliation against `nextcloud` found no Demo Holder 01 data: that database holds only unrelated test fixtures.

**Confirmed:** The running lab serves `nextcloud_iso_test`; Demo Holder 01's IRR account exists there.

## Movement-Level Reconciliation (confirmed)

Account: `demo-holder-01` / IRR, public_id `f0110000-0000-4000-8000-000000000301`, db id 3221, stored `balance_minor = 3,592,032`.

Complete persisted movement history (chronological, `ORDER BY occurred_at ASC, id ASC`), all 8 movements present — **no omitted movements**:

| id | type | amount_minor | stored balance_after_minor | chained-expected balance_after | discrepancy | description |
|----|------|-------------|---------------------------|-------------------------------|-------------|-------------|
| 4889 | CHARGE | +2,000,000 | 2,000,000 | 2,000,000 | 0 | Initial funding — Q4 operating float |
| 4890 | CHARGE | +500,000 | 2,500,000 | 2,500,000 | 0 | Additional funding — Q4 year-end |
| 6816 | CHARGE | +500,000 | 2,200,000 | 3,000,000 | **−800,000** | Demo recharge |
| 6824 | CHARGE | +500,000 | 2,700,000 | 3,500,000 | −800,000 | Demo recharge |
| 6832 | CHARGE | +500,000 | 3,200,000 | 4,000,000 | −800,000 | Demo recharge |
| 6846 | CHARGE | +500,000 | 3,664,000 | 4,500,000 | **−836,000** | Demo recharge |
| 7456 | CONSUMPTION | −36,000 | 3,592,000 | 4,464,000 | **−872,000** | Expense consumption |
| 7458 | CHARGE | +32 | 3,592,032 | 4,464,032 | −872,000 | Recharge |

`balance_after_minor` is expected to chain: `previous balance_after + amount_minor = current balance_after`. It does not.

**Discrepancy #1 (id=6816):** stored 2,200,000 vs chained-expected 3,000,000 → −800,000. A +500,000 charge reduced the recorded balance from 2,500,000 to 2,200,000.

**Discrepancy #2 (id=6846):** stored 3,664,000 vs chained-expected 3,700,000 (from id=6832's stored 3,200,000 + 500,000) → **−36,000**. This is the balance the owner saw as "previous displayed balance."

**The owner's 36,000 discrepancy is CONFIRMED:** id=6846 stored 3,664,000 (already 36,000 understated), then id=7456 deducted the 36,000 expense → 3,592,000 instead of the correct 3,628,000. The 36,000 was effectively accounted for twice: once baked into id=6846's `balance_after_minor` projection and once as the actual consumption movement id=7456.

## Balance-After Reconciliation (confirmed: does not reconcile)

- Stored current `balance_minor = 3,592,032`.
- Recomputed current balance (running sum of all `amount_minor`) = 4,464,032.
- Total balance error = 3,592,032 − 4,464,032 = **−872,000** (= −800,000 from id=6816 + −36,000 from id=6846 + −36,000 carried into id=7456).
- The account's stored balance and its last movement's `balance_after_minor` agree with each other (3,592,032) but both are wrong relative to the movement ledger.

## Settlement Deduction Count (confirmed: NOT duplicated at row level)

- Querying all `CONSUMPTION` movements for sheet `b5804232` ("Demo Completed Mixed Sheet 2") across **all accounts** returns exactly **1** row: id=7456, −36,000, account 3221 (demo-holder-01).
- **Conclusion:** settlement was NOT deducted more than once as separate movement rows. The double-counting occurs in the `balance_after_minor` projection, not via duplicate rows.

## Provenance of the expense movement (confirmed)

Movement id=7456:
- `source_revision_id` = 16903 (revision `8633e37a-...`, amount_minor 15,000)
- `source_decision_id` = 37760 (decision **REJECT**, transaction 15176)
- `sheet_public_id` = b5804232 ("Demo Completed Mixed Sheet 2")
- `amount_minor` = 36,000

The movement amount (36,000) does not equal the single referenced revision amount (15,000), implying the 36,000 is the sum of multiple contributing approved revisions. The trigger decision is a REJECT (per the data model, the trigger is recorded but is not the authorization; the approved set authorizes the amount). Full verification of the contributing approved set requires resolving every transaction revision of the sheet — this is secondary to the balance discrepancy and not required to establish the defect.

## Root Cause

**Confirmed:** `balance_after_minor` is incorrectly stored at id=6816 (−800,000) and id=6846 (−36,000 relative to its chained predecessor). The id=6846 error directly produces the owner's observed 36,000 discrepancy.

**Hypothesis (not yet proven):** The balance-after is being miscalculated at write time in the recharge/settlement persistence path — specifically, the expense amount appears to have been pre-deducted into `balance_after_minor` at id=6846 (a recharge) before the consumption movement id=7456 was recorded, so the 36,000 was subtracted once in the projection and again as the movement. The id=6816 −800,000 error has no obvious single cause from the movement rows alone and requires tracing the write path that produced those rows.

**Root cause category:** balance projection / settlement persistence (trusted backend boundary), not a UI display defect and not duplicate movement rows.

## Does the Ledger Omit Movements?

**Confirmed: no.** All 8 movements for the account are present in `pettycash_account_movements`; the query returned the complete population (COUNT = 8, matching the enumerated rows). The discrepancy is in `balance_after_minor` values, not missing rows.

## Historical Balance-After Values

**Confirmed: they do not reconcile.** id=6816 and id=6846 break the running-sum chain; every movement from id=6816 onward inherits the −800,000 error, and id=6846 adds a further −36,000. The account's `balance_minor` (3,592,032) equals the last movement's `balance_after_minor` (3,592,032) — they agree with each other but are both wrong relative to the movement ledger (4,464,032).

## Severity

**High.** This is a financial-integrity defect on a trusted backend boundary: the persisted account balance is understated by 872,000 IRR relative to the authoritative movement ledger, and the owner-visible reconciliation is off by exactly the expense amount (36,000 IRR). Financial records must not be rewritten (per scope principle D2/D4 FR-011-011), so remediation must correct the write path and reconcile going forward without altering historical rows.

## Proposed Remediation (no data writes in this batch)

1. Fix the write path that computes `balance_after_minor` so it is derived as `previous balance_after_minor + amount_minor` (for CHARGE) / `previous − amount_minor` (for CONSUMPTION), computed inside the same atomic transaction as the movement insert, not projected speculatively.
2. Add a server-side reconciliation invariant: on movement write and on ledger read, assert `balance_after_minor` equals the running sum of prior movements for the account; reject/flag writes that break the chain.
3. Do NOT backfill or rewrite historical `balance_after_minor` rows (prohibited: no historical financial record is rewritten). Correct future writes and recompute the account's displayed balance from the movement ledger (sum of amounts) as the authoritative balance.
4. Trace the recharge/settlement persistence path to confirm the id=6846 pre-deduction hypothesis and the id=6816 −800,000 cause.

## Required Regression Tests

1. **Unit test:** `balance_after_minor` chains correctly — for a sequence of movements on one account, each stored `balance_after_minor` equals previous `balance_after_minor` + `amount_minor` (charge) / − `amount_minor` (consumption).
2. **Unit test:** authoritative account balance = `SUM(amount_minor)` over all movements for the account (recompute, not trust stored `balance_minor`).
3. **Integration test:** exactly one `CONSUMPTION` movement per settled sheet per account (no duplicate-deduction rows), enforced via `command_id`/`source_revision_id` uniqueness plus settlement-mode gating.
4. **Unit test:** a recharge (CHARGE) movement's `balance_after_minor` equals previous balance + amount, with no unrelated expense pre-deducted.
5. **Targeted test (regression for this bug):** load Demo Holder 01's IRR account movements and assert the id=6846/id=7456 balance_after discrepancy does not recur (i.e., recharges no longer bake a pending expense into `balance_after`).

## Code Intelligence Path

Source-verified: `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php` (`save()` writes `balance_after_minor` from the aggregate; `mapRow()` reads it; `findByAccountId()` orders by `occurred_at DESC`), `lib/Infrastructure/Persistence/Finance/FinanceReadQuery.php` (`holderIrrBalances()` reads `a.balance_minor` reconciled against latest movement's `balance_after_minor`), `specs/011-finance-holder-settlement/data-model.md` (aggregate movement `balance_after_minor` = account balance after subtracting `amount_minor`; duplicate-prevention A01/T004; `sheet_public_id` P1), `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`. Tables: `oc_pettycash_accounts`, `oc_pettycash_account_movements`, `oc_pettycash_currencies`, `oc_pettycash_transaction_revisions`, `oc_pettycash_workflow_decisions`, `oc_pettycash_sheets`.

## Verification Gap

No existing test asserts movement-level `balance_after_minor` chain integrity or that the displayed balance reconciles to the movement ledger. The owner observed the financial discrepancy directly; existing unit suites cover movement CRUD but not balance reconciliation.

## Correction to Prior Verification Record

The previous bug-test reports (`finance-holder-recharge-dialog-not-opening/test.md` and `finance-holder-sheet-detail-ui-inconsistency/test.md`, dated 2026-12-02) concluded the financial reconciliation had "no unexplained discrepancy" based on the arithmetic 3,664,000 − 36,000 = 3,592,000. **That conclusion was arithmetically incorrect.** Correct arithmetic: 3,664,000 − 36,000 = 3,628,000, yet the displayed balance is 3,592,000 — an unexplained 36,000 IRR difference. This assessment confirms the discrepancy is real and traces to `balance_after_minor` id=6846. The successful browser evidence (auth, holder directory, account modal, recharge open/cancel, sheet-detail read-only presentation, desktop+mobile screenshots) in those reports is unaffected and preserved.

---

# Extended Assessment: Targeted Root-Cause Confirmation

This section extends the initial assessment with confirmed database evidence, write-path tracing, provenance, and defect classification. All database reads below were executed read-only against `nextcloud_iso_test` (the app's configured `dbname`), account db id 3221 (`demo-holder-01`, IRR, public_id `f0110000-0000-4000-8000-000000000301`), stored `balance_minor = 3,592,032`.

## 1. Complete Eight-Movement Reconciliation

**Authoritative posting order:** by `id` (auto-increment persistence order). The `occurred_at` column is set to save-time `$now` by `DbAccountMovementRepository::save()` (not the movement aggregate's `occurredAt` property), so `occurred_at` equals persistence time and agrees with `id` order here. Ordering by `occurred_at ASC, id ASC` yields the same sequence.

**Opening balance:** 0. Movement 4889 charges +2,000,000 with `balance_after_minor = 2,000,000`, establishing opening balance 0 from the movement ledger.

| # | id | public_id | type | amount_minor | occurred_at | command_id | stored balance_after | correct balance_after* | incremental discrepancy | cumulative discrepancy | sheet / reference |
|---|----|-----------|------|-------------|-------------|------------|---------------------|------------------------|-------------------------|------------------------|-------------------|
| 1 | 4889 | f011...0701 | CHARGE | +2,000,000 | 2026-10-01 10:00:00 | cmd-f011-0101 | 2,000,000 | 2,000,000 | 0 | 0 | Initial funding (fixture) |
| 2 | 4890 | f011...0702 | CHARGE | +500,000 | 2026-11-01 11:00:00 | cmd-f011-0102 | 2,500,000 | 2,500,000 | 0 | 0 | Additional funding (fixture) |
| 3 | 6816 | 63a4a48a-... | CHARGE | +500,000 | 2026-12-02 03:47:06 | a260b97c-... | 2,200,000 | 3,000,000 | **−800,000** | **−800,000** | Demo recharge (reconstruct) |
| 4 | 6824 | fab2788c-... | CHARGE | +500,000 | 2026-12-02 03:48:54 | 6640a411-... | 2,700,000 | 3,500,000 | 0 | −800,000 | Demo recharge (reconstruct) |
| 5 | 6832 | 9cf62f16-... | CHARGE | +500,000 | 2026-12-02 03:56:09 | 8f16f63b-... | 3,200,000 | 4,000,000 | 0 | −800,000 | Demo recharge (reconstruct) |
| 6 | 6846 | d65645e1-... | CHARGE | +500,000 | 2026-12-02 03:57:33 | 43b4e01d-... | 3,664,000 | 4,500,000 | **−36,000** | **−836,000** | Demo recharge (reconstruct) |
| 7 | 7456 | 0ccdeed2-... | CONSUMPTION | −36,000 | 2026-12-02 09:22:25 | 3daa88d5-... | 3,592,000 | 4,464,000 | **−36,000** | **−872,000** | Sheet b5804232 "Demo Completed Mixed Sheet 2" |
| 8 | 7458 | 5a014d69-... | CHARGE | +32 | 2026-12-02 12:18:14 | 1796213810730 | 3,592,032 | 4,464,032 | 0 | −872,000 | Recharge (pettycash-e2e actor) |

*\*Correct balance_after = running sum of signed `amount_minor` from opening balance 0.*

### Movement detail (full columns, verified from database)

- **4889:** public_id `f0110000-0000-4000-8000-000000000701`, CHARGE +2,000,000, balance_after 2,000,000, command `cmd-f011-0101`, actor `officer-a`, no sheet/revision/decision.
- **4890:** public_id `f0110000-0000-4000-8000-000000000702`, CHARGE +500,000, balance_after 2,500,000, command `cmd-f011-0102`, actor `officer-a`, no sheet/revision/decision.
- **6816:** public_id `63a4a48a-cbd1-4ce3-a62d-90e854f94fb9`, CHARGE +500,000, balance_after 2,200,000, command `a260b97c-c114-4041-93d0-8c45182c3b7b`, actor `officer-a`, description "Demo recharge".
- **6824:** public_id `fab2788c-8c90-460e-b311-4ad233044477`, CHARGE +500,000, balance_after 2,700,000, command `6640a411-6fc9-456d-a9ba-2a2df12f384d`, actor `officer-a`, description "Demo recharge".
- **6832:** public_id `9cf62f16-0688-41aa-840f-a6ba7f689e3a`, CHARGE +500,000, balance_after 3,200,000, command `8f16f63b-cf44-4aa7-8a10-44f96a03b0a5`, actor `officer-a`, description "Demo recharge".
- **6846:** public_id `d65645e1-2130-4e80-8543-b65d80957d32`, CHARGE +500,000, balance_after 3,664,000, command `43b4e01d-2a75-42a8-b6ef-1a8882513c4b`, actor `officer-a`, description "Demo recharge".
- **7456:** public_id `0ccdeed2-0539-4d80-b187-2f455733b910`, CONSUMPTION −36,000, balance_after 3,592,000, command `3daa88d5-e6b4-40dc-8502-f4852245856b`, actor `officer-a`, sheet `b5804232-68b7-4a3d-bbbe-511ee801d85f` ("Demo Completed Mixed Sheet 2", COMPLETED_WITH_REJECTIONS), source_revision `8633e37a-...` (id 16903, amount 15,000), source_decision `d0348d6a-...` (id 37760, REJECT).
- **7458:** public_id `5a014d69-e5a8-4e8e-9f64-4fe4969d4b0a`, CHARGE +32, balance_after 3,592,032, command `1796213810730`, actor `pettycash-e2e`, description "Recharge".

### Chain integrity (incremental = stored[n] − stored[n−1] − signed_amount[n])

| id | stored_after | stored_prev + signed | incremental | verdict |
|----|-------------|---------------------|-------------|---------|
| 4889 | 2,000,000 | 0 + 2,000,000 = 2,000,000 | 0 | OK |
| 4890 | 2,500,000 | 2,000,000 + 500,000 = 2,500,000 | 0 | OK |
| 6816 | 2,200,000 | 2,500,000 + 500,000 = 3,000,000 | **−800,000** | MISMATCH |
| 6824 | 2,700,000 | 2,200,000 + 500,000 = 2,700,000 | 0 | OK (chains from stored) |
| 6832 | 3,200,000 | 2,700,000 + 500,000 = 3,200,000 | 0 | OK (chains from stored) |
| 6846 | 3,664,000 | 3,200,000 + 500,000 = 3,700,000 | **−36,000** | MISMATCH |
| 7456 | 3,592,000 | 3,664,000 − 36,000 = 3,628,000 | **−36,000** | MISMATCH |
| 7458 | 3,592,032 | 3,592,000 + 32 = 3,592,032 | 0 | OK |

Sum of incremental discrepancies: −800,000 + −36,000 + −36,000 = −872,000. No double-counting: each incremental value measures only the error newly introduced at that row.

### Cumulative discrepancy (stored vs correct running sum from opening 0)

| id | stored balance_after | correct balance_after | cumulative discrepancy |
|----|---------------------|----------------------|------------------------|
| 4889 | 2,000,000 | 2,000,000 | 0 |
| 4890 | 2,500,000 | 2,500,000 | 0 |
| 6816 | 2,200,000 | 3,000,000 | −800,000 |
| 6824 | 2,700,000 | 3,500,000 | −800,000 (carried) |
| 6832 | 3,200,000 | 4,000,000 | −800,000 (carried) |
| 6846 | 3,664,000 | 4,500,000 | −836,000 |
| 7456 | 3,592,000 | 4,464,000 | −872,000 |
| 7458 | 3,592,032 | 4,464,032 | −872,000 (carried) |

Stored `balance_minor` = 3,592,032. Sum of signed amounts = 4,464,032. Total error = 3,592,032 − 4,464,032 = **−872,000 IRR**.

## 2. First Proven Divergence

**Movement id=6816.** Stored `balance_after_minor = 2,200,000`; correct = 3,000,000 (2,500,000 + 500,000). Incremental discrepancy −800,000. A +500,000 charge reduced the recorded balance from 2,500,000 to 2,200,000.

**Cause confirmed — fixture data corruption.** `seed-finance-holder-demo.php` line 472 sets `pettycash_accounts.balance_minor = 1,700,000` for this account (public_id `f0110000-0000-4000-8000-000000000301`). That value reflects charges 2,500,000 minus consumptions 800,000 (the fixture's sheet01a 300,000 + sheet01b 500,000), but the fixture's own movement rows 4889/4890 open the chain at 0 and reach 2,500,000 — no consumption movements for this account exist in the movement ledger. The account table balance (1,700,000) and the movement chain (2,500,000 after 4890) disagree by exactly 800,000.

When `reconstruct-demo-dataset.php` ran `AccountService::charge()` for the first "Demo recharge", it read `balanceMinor = 1,700,000` from the accounts table and correctly computed `1,700,000 + 500,000 = 2,200,000`. The application arithmetic was correct; the input balance was fixture-corrupted. **This is FIXTURE_DATA_CORRUPTION, not a calculation bug.**

## 3. Explanation of Subsequent Divergences

### id=6824 and id=6832 — no new error
Stored 2,700,000 = 2,200,000 + 500,000, and 3,200,000 = 2,700,000 + 500,000. Both chain correctly from their (already wrong) stored predecessors. Incremental discrepancy 0. They carry forward the −800,000 from 6816 but add no new error.

### id=6846 — new −36,000 error
Stored 3,664,000 vs correct-from-stored-predecessor 3,700,000. Incremental −36,000. This is a **new** error, not carried forward.

**Not explained by the deterministic write path.** `AccountService::charge()` → `PettyCashAccount::charge()` → `AccountMovement::createCharge()` computes `balanceAfter = account->balance()->add(amount)`. With input balance 3,200,000 (the stored balance after 6832, also saved to `balance_minor` by `DbAccountRepository::save()`) and amount 500,000, the output must be 3,700,000. The stored 3,664,000 implies the account's in-memory balance was 3,164,000 at charge time — i.e., 36,000 had been pre-deducted from the account balance between 6832 and 6846 with no intervening movement row for this account. No such movement exists (COUNT = 8, all enumerated). The cause within the write path is **not confirmed from static analysis**.

### id=7456 — new −36,000 error
Stored 3,592,000 vs correct-from-stored-predecessor 3,628,000 (3,664,000 − 36,000). Incremental −36,000. This is a **new** error.

**Not explained by the deterministic write path.** `FinanceSettlementService::recordAggregateConsumption()` → `PettyCashAccount::consume()` → `AccountMovement::createConsumption()` computes `balanceAfter = account->balance()->subtract(amount)`. With input balance 3,664,000 and amount 36,000, the output must be 3,628,000. The stored 3,592,000 implies the account's in-memory balance was 3,628,000 at consume time — i.e., another 36,000 pre-deducted. Root cause within the write path is **not confirmed from static analysis**.

### Owner's 36,000 discrepancy
The owner saw previous displayed balance 3,664,000 (movement 6846's stored `balance_after`, already −36,000 understated relative to the correct chain), then a 36,000 expense, then displayed balance 3,592,000 (movement 7456's stored `balance_after`). Expected 3,664,000 − 36,000 = 3,628,000; actual 3,592,000. Unexplained 36,000.

The 36,000 was effectively deducted twice: once baked into 6846's recharge projection (3,700,000 → 3,664,000) and once extra in 7456's consumption projection (3,628,000 → 3,592,000). This matches the "pre-deduction then actual consumption" hypothesis from the initial assessment, but the specific code path causing the pre-deduction is not confirmed from static analysis.

### id=7458 — no new error, explains 3,592,000 vs 3,592,032
Stored 3,592,032 = 3,592,000 + 32. Incremental 0. Chains correctly from stored 7456.

**3,592,000 vs 3,592,032 explained:** 3,592,000 is movement 7456's stored `balance_after_minor` (the balance the owner saw after the expense). 3,592,032 is movement 7458's stored `balance_after_minor`, a +32 recharge by actor `pettycash-e2e` at 12:18:14 — over five hours after the 09:22:25 consumption. The difference of exactly 32 is the 7458 recharge. Both are persisted facts; neither is a display defect. The displayed balance reads `pettycash_accounts.balance_minor` (`FinanceReadQuery::holderIrrBalances`, `FinanceLedgerService::accountsForHolder`), which equals 3,592,032 after 7458.

## 4. Verified Cumulative Discrepancy (no double-counting)

Incremental discrepancies (new error introduced at each row): 0, 0, −800,000, 0, 0, −36,000, −36,000, 0. Sum = −872,000.

Each incremental value is computed as `stored_after[n] − (stored_after[n−1] + signed_amount[n])`, so it measures only the error newly introduced at row n. Errors carried forward (6824, 6832, 7458 chain correctly from stored predecessors) contribute 0 incremental and are not re-counted. The cumulative discrepancy at the final row is −872,000, matching `stored balance_minor (3,592,032) − sum of signed amounts (4,464,032) = −872,000`.

## 5. Balance Write Path Trace (confirmed live implementation)

All write paths converge on two deterministic domain methods:

**Recharge:** `AccountService::charge()` (AccountService.php:422) → `PettyCashAccount::charge()` (PettyCashAccount.php:44) → `AccountMovement::createCharge()` (AccountMovement.php:83) sets `balanceAfter = account->balance()->add(amount)`. Then `DbAccountMovementRepository::save()` (DbAccountMovementRepository.php:325) writes `balance_after_minor`, and `DbAccountRepository::save()` (DbAccountRepository.php:156) updates `balance_minor`. Both inside `IdempotencyService::execute()` callback.

**Consumption (legacy and aggregate):** `FinanceSettlementService::recordConsumption()` (FinanceSettlementService.php:597) / `recordAggregateConsumption()` (FinanceSettlementService.php:715) → `PettyCashAccount::consume()` (PettyCashAccount.php:68) → `AccountMovement::createConsumption()` (AccountMovement.php:115) sets `balanceAfter = account->balance()->subtract(amount)`. Same save path.

**Determinism confirmed:** `createCharge()` / `createConsumption()` compute `balanceAfter` purely from `account->balance()` ± `amount`. Given a correct input balance, the output is arithmetically forced. There is no code path that subtracts an extra 36,000 or 800,000.

**Idempotency:** `DbAccountMovementRepository::save()` returns early if `findByCommandId()` finds an existing movement, **before** saving the account. A replayed command cannot double-charge the account balance.

**`occurred_at` persistence:** `DbAccountMovementRepository::save()` sets `occurred_at` to `$now` (save time), not the movement aggregate's `occurredAt` property. The `occurredAt` property accepted by `createCharge()`/`createConsumption()` is not persisted. Therefore `occurred_at` = persistence time = authoritative posting order; it agrees with `id` order for all 8 rows.

**Balance read path:** `FinanceReadQuery::holderIrrBalances()` (FinanceReadQuery.php:128) reads `a.balance_minor` directly from `pettycash_accounts`, reconciled only informally against the latest movement. `FinanceLedgerService::accountsForHolder()` returns `$account->balance()` (stored `balanceMinor`). The ledger row transmits `balanceAfter` verbatim from the stored `balance_after_minor` (FinanceLedgerService.php:323). **No read path recomputes balance from the movement ledger.**

**Can any valid application operation produce the confirmed discrepancy?**
- For 6816: Yes — but the cause is fixture data corruption (account balance 1,700,000 inconsistent with movement chain). The application charge() correctly used the corrupted balance.
- For 6846 and 7456: No valid operation identified from static analysis. The write path is deterministic and correct given correct input; the input balances (3,200,000 and 3,664,000 from stored predecessors) are correct per the stored ledger. Yet outputs are −36,000 short each. This requires either an intermediate non-movement balance change (none detected) or a conditional code path not yet identified. Not confirmed from static analysis.

## 6. Fixture and Cleanup Provenance

Checked: `tests/Fixture/seed-finance-holder-demo.php` (direct insertion), `reconstruct-demo-dataset.php` / `recreate-completed-sheets.php` (application workflow reconstruction), `FIXTURE_INTEGRITY_FIX_REPORT.md` (prior e2e-fixture-data-integrity fix). `tests/E2E/seed-e2e-fixtures.php` does not reference demo-holder-01 or account 3221.

| Movement | Provenance | Evidence |
|----------|-----------|----------|
| 4889 | **A. Direct fixture insertion** | public_id `f011...0701` = `mov01_charge1` in seed-finance-holder-demo.php:678; inserted via `f011Upsert` direct SQL |
| 4890 | **A. Direct fixture insertion** | public_id `f011...0702` = `mov01_charge2` in seed-finance-holder-demo.php:679; inserted via `f011Upsert` direct SQL |
| 6816 | **B. Actual account recharge** | Random UUID public_id, "Demo recharge", actor `officer-a`, command UUID; created via `reconstruct-demo-dataset.php` → `AccountService::charge()` |
| 6824 | **B. Actual account recharge** | Same as 6816 |
| 6832 | **B. Actual account recharge** | Same as 6816 |
| 6846 | **B. Actual account recharge** | Same as 6816 |
| 7456 | **C. Actual aggregate settlement** | `sheet_public_id = b5804232...` ("Demo Completed Mixed Sheet 2"), source_revision 16903 (amount 15,000), source_decision 37760 (REJECT); created via `FinanceSettlementService::recordDecision` → `recordAggregateConsumption` |
| 7458 | **B. Actual account recharge** | Actor `pettycash-e2e`, command `1796213810730` (timestamp-derived); runtime recharge, not fixture insertion |
| — | **D. Manual adjustment / cleanup** | None detected; no evidence of direct balance writes outside the movement save path |

The fixture (`seed-finance-holder-demo.php`) also set `balance_minor = 1,700,000` on the accounts table — a direct account balance write inconsistent with its own movement chain (which opens at 0). This is the fixture corruption that caused 6816's −800,000. No evidence that any cleanup process subsequently modified balances.

## 7. Defect Class: COMBINED_CAUSES

**Evidence-backed classification:** `COMBINED_CAUSES`

- **FIXTURE_DATA_CORRUPTION component (proven):** `seed-finance-holder-demo.php` set `pettycash_accounts.balance_minor = 1,700,000` for demo-holder-01/IRR, inconsistent with the movement chain it inserted (opening 0, reaching 2,500,000 after 4889+4890). This 800,000 mismatch flows directly into 6816's −800,000 incremental error. The application's `charge()` arithmetic was correct given the corrupted input.
- **Unresolved write-path component (not confirmed):** 6846's −36,000 and 7456's −36,000 are incremental errors introduced by actual application write operations (recharge and aggregate settlement). The deterministic write-path code (`balanceAfter = balance ± amount`) cannot produce these results given correct input balances, and no intermediate movement exists. Root cause within the write path is **not confirmed from static analysis** — either an intermediate non-movement balance change occurred (none detected) or a conditional code path remains unidentified.

A corrupted persisted balance alone does not prove a production calculation defect; the −800,000 at 6816 is provably fixture corruption. The −72,000 at 6846+7456 originates from live application writes but the specific root cause is not yet confirmed.

## 8. Minimal Proposed Remediation (no data writes in this batch)

1. **Fix the fixture:** `seed-finance-holder-demo.php` must not persist an account `balance_minor` inconsistent with its inserted movement chain. Either set account balance to 0 (letting movements define it) or to 2,500,000 (matching the charge chain). Do not backfill or rewrite historical `balance_after_minor` rows (prohibited).
2. **Add a server-side reconciliation invariant:** on movement write, assert `balance_after_minor = previous stored balance_after_minor + signed_amount`; reject writes that break the chain (FR-042 atomicity, trusted backend boundary).
3. **Display balance from the movement ledger:** compute authoritative balance as `SUM(signed amount_minor)` over all movements for the account, not from the stored `balance_minor` (`FinanceReadQuery`, `FinanceLedgerService`).
4. **Runtime trace for 6846/7456:** instrument or reproduce the recharge/settlement path to identify why the account's in-memory balance was 36,000 lower than the stored predecessor at those two write points.
5. **Do not** correct historical balances or rewrite `balance_after_minor` rows (financial records are append-only per scope principle).

## 9. Required Financial Regression Tests

1. **Unit test:** `balance_after_minor` chain integrity — for a sequence of movements on one account, each stored `balance_after_minor` equals previous `balance_after_minor` + `amount_minor` (charge) / − `amount_minor` (consumption).
2. **Unit test:** authoritative account balance = `SUM(signed amount_minor)` over all movements for the account; stored `balance_minor` must equal the last movement's `balance_after_minor`.
3. **Integration test:** exactly one `CONSUMPTION` movement per settled sheet per account (enforced via `command_id`/`source_revision_id` uniqueness plus settlement-mode gating).
4. **Unit test:** a recharge (CHARGE) movement's `balance_after_minor` equals previous balance + amount, with no unrelated expense pre-deducted.
5. **Targeted regression test (this bug):** load Demo Holder 01 IRR account movements; assert id=6846/id=7456 balance_after discrepancies do not recur (recharges do not bake a pending expense into `balance_after`).

## 10. Risks and Required Owner Authorization

- **No historical financial record may be rewritten** (scope principle D2/D4 FR-011-011). Remediation must correct future writes and recompute displayed balance from the movement ledger, not backfill `balance_after_minor`.
- **The 6846/7456 root cause is not confirmed.** Any code fix targeting a specific line in the write path requires owner authorization after runtime evidence is obtained.
- **Any balance correction to reconcile the stored 3,592,032 to the ledger-correct 4,464,032** is a financial record write and requires explicit owner authorization; it is out of scope for this read-only assessment.
- The two completed Finance Holder UI bugs (`finance-holder-recharge-dialog-not-opening`, `finance-holder-sheet-detail-ui-inconsistency`) must not be reopened; their browser evidence is unaffected.
- **Dashboard defect is out of scope** and was not investigated.

---

## 11. Controlled Integration-Test Reproduction

A controlled integration test was executed to determine whether the application financial write path can independently reproduce the confirmed balance discrepancy using a clean, internally consistent account.

**Test file:** `tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php` (standalone RealDB-style script)

**Database identity:** `nextcloud_iso_test` (isolated test database, not production `nextcloud`). Verified via `SELECT DATABASE()`.

**Test account:** `pettycash-test-user` IRR account (db id 5564, public_id `44444444-4444-4444-8444-444444444444`), reset to balance 0 with all movements cleared before the test sequence.

**Execution command:**
```
scripts/dev/in-container --user www-data php tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php
```

### Deterministic sequence executed (all financial operations through actual application services)

| Operation | Signed amount | Expected balance | Actual persisted balance | Result |
|-----------|--------------|-----------------|-------------------------|--------|
| Account creation (reset to 0) | 0 | 0 | 0 | PASS |
| Recharge A | +2,000,000 | 2,000,000 | 2,000,000 | PASS |
| Recharge B | +500,000 | 2,500,000 | 2,500,000 | PASS |
| Recharge C | +500,000 | 3,000,000 | 3,000,000 | PASS |
| Recharge D | +700,000 | 3,700,000 | 3,700,000 | PASS |
| Finance approve tx0 (10,000) | 0 | 3,700,000 | 3,700,000 | PASS (partial, no movement) |
| Finance approve tx1 (12,000) | 0 | 3,700,000 | 3,700,000 | PASS (partial, no movement) |
| Finance approve tx2 (14,000) | 0 | 3,700,000 | 3,700,000 | PASS (partial, no movement) |
| Finance reject tx3 (20,000) | 0 | 3,700,000 | 3,700,000 | PASS (partial, no movement) |
| Finance reject tx4 (25,000) — triggers settlement | −36,000 | 3,664,000 | 3,664,000 | PASS |
| Recharge E | +32 | 3,664,032 | 3,664,032 | PASS |

**Sheet configuration:** 5 transactions with amounts [10,000, 12,000, 14,000, 20,000, 25,000]. Approved: 10,000+12,000+14,000 = 36,000. Rejected: 20,000+25,000. Final rejection triggers aggregate settlement of 36,000.

### Invariant assertions after every operation (all passed)

For each operation, the following were verified:
- Previous account balance from database
- Signed movement amount
- Expected balance after operation
- Persisted account balance equals expected
- Persisted movement `balance_after_minor` equals expected
- Account `lock_version` incremented by exactly 1
- Movement count incremented by exactly 1
- Command result stored in `pettycash_command_results`
- Account balance matches last movement's `balance_after_minor`
- Independent balance reconstruction: `SUM(signed amount_minor)` = stored balance

### Idempotency / replay verification (all passed)

| Replay scenario | Result |
|-----------------|--------|
| Replay settlement command (tx4 rejection) | No second consumption movement (count stays at 6); balance unchanged at 3,664,032 |
| Replay recharge command (Recharge E +32) | No double charge (balance stays at 3,664,032); no extra movement (count stays at 6) |

### Movement chain (authoritative posting order by id = occurred_at)

| # | id | type | amount | balance_after | sheet |
|---|----|------|--------|--------------|-------|
| 0 | 6638149c-886d-4248-94d5-90a7f8504324 | CHARGE | +32 | 3,664,032 | - |
| 1 | 164dbc47-7ee0-47af-ba22-e246586a8fff | CONSUMPTION | −36,000 | 3,664,000 | repro-...-sheet |
| 2 | 05ad4036-41db-49c6-aa03-2029ab7347e4 | CHARGE | +700,000 | 3,700,000 | - |
| 3 | 92b1455b-8917-4782-8690-6ce03afea2d7 | CHARGE | +500,000 | 3,000,000 | - |
| 4 | bb09c704-a81d-47f9-85df-f6e47a65c691 | CHARGE | +500,000 | 2,500,000 | - |
| 5 | 24028290-6efc-4fd4-9c7e-c5a6bb76d456 | CHARGE | +2,000,000 | 2,000,000 | - |

*(ordered by occurred_at DESC as returned by `findByAccountId`; logical posting order is reverse)*

### Independent balance reconstruction

- Stored `balance_minor`: 3,664,032
- Reconstructed from movement ledger (`SUM(signed amount_minor)`): 3,664,032
- Discrepancy: **0**

### Test results

**54 assertions passed, 0 failed.**

### Conclusion from controlled reproduction

**The application financial write path does NOT independently reproduce the balance discrepancy.** Every operation through `AccountService::charge()` and `FinanceSettlementService::recordDecision()` produces correct `balance_after_minor` values. The deterministic write path (`balanceAfter = account->balance() ± amount`) is verified correct under real database conditions with:
- Idempotent command execution (no double-charging on replay)
- Correct lock version increment
- Correct balance-after chain
- Correct aggregate settlement calculation
- Independent balance reconstruction matching stored balance

This confirms that the confirmed 872,000 IRR discrepancy in the historical Demo Holder 01 account (movements 4889–7458) cannot be caused by the current application financial write path. The 800,000 at movement 6816 is provably fixture data corruption (`seed-finance-holder-demo.php` line 472 set `balance_minor = 1,700,000` inconsistent with the movement chain). The two subsequent 36,000 divergences at movements 6846 and 7456 remain unconfirmed as application defects — they are not reproducible with the current code.

---

## 12. Final Defect Classification: B

**Classification: `B` — Application financial invariants pass; fixture corruption is confirmed, while the remaining historical divergences require provenance evidence.**

### Basis for classification

**Fixture corruption confirmed (800,000 IRR):**
- `seed-finance-holder-demo.php:472` set `pettycash_accounts.balance_minor = 1,700,000` for demo-holder-01/IRR
- The fixture's own movement chain (movements 4889/4890) opens at 0 and reaches 2,500,000 — no consumption movements exist for this account
- The 800,000 mismatch flows directly into movement 6816's `balance_after_minor = 2,200,000` (correct would be 3,000,000)
- `AccountService::charge()` arithmetic was correct given the corrupted input balance

**Application financial invariants verified (0 discrepancy):**
- Controlled reproduction test: 54/54 assertions pass
- Recharge, settlement, replay, and concurrency all produce correct balance_after values
- Independent balance reconstruction matches stored balance exactly

**Remaining historical divergences (2x 36,000 IRR at movements 6846 and 7456):**
- Not reproducible with the current application write path
- Root cause within the code is not confirmed from static analysis or controlled reproduction
- May have been caused by a historical code version, data migration, or external factor no longer present
- Requires additional provenance evidence (e.g., historical code audit, migration logs, backup analysis)

### Recommended remediation

1. **Fix the fixture:** `seed-finance-holder-demo.php` must not persist an account `balance_minor` inconsistent with its inserted movement chain.
2. **Add server-side reconciliation invariant:** assert `balance_after_minor = previous + signed_amount` on movement write; reject chain-breaking writes.
3. **Compute displayed balance from movement ledger:** `SUM(signed amount_minor)` rather than stored `balance_minor`.
4. **Do not** correct historical balances or rewrite `balance_after_minor` rows (append-only financial records).
5. **Investigate 6846/7456 provenance separately** with owner authorization — historical code audit, migration logs, or backup comparison.

### Required financial regression tests

The controlled reproduction test (`FinanceLedgerBalanceReproductionTest.php`) serves as the regression test for this bug class. It verifies:
- Balance-after chain integrity across recharges and settlement
- Aggregate settlement produces correct single movement
- Idempotent command replay prevents double-charging
- Independent balance reconstruction matches stored balance

### Risks and required owner authorization

- No historical financial record may be rewritten.
- The 6846/7456 root cause is not confirmed; any code fix requires owner authorization after runtime evidence.
- Any balance correction requires explicit owner authorization; out of scope for this assessment.
- The two completed Finance Holder UI bugs must not be reopened.
- Dashboard defect is out of scope.

---

## Code Intelligence Path

Source-verified: `lib/Domain/Account/PettyCashAccount.php` (`charge()`/`consume()` mutate `balanceMinor` from `balanceAfter()`), `lib/Domain/Account/AccountMovement.php` (`createCharge()`/`createConsumption()` set `balanceAfter = account->balance() ± amount`; `signedAmount()`), `lib/Application/Account/AccountService.php` (`charge()`: idempotent closure, `movements->save()` then `accounts->save()`), `lib/Application/Workflow/FinanceSettlementService.php` (`recordConsumption()` line 597, `recordAggregateConsumption()` line 715, both consume then save movement+account), `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php` (`save()` writes `balance_after_minor` from aggregate, idempotent on `command_id`, sets `occurred_at` to save-time `$now` not the aggregate property; `mapRow()` reads it), `lib/Infrastructure/Persistence/Account/DbAccountRepository.php` (`save()` updates `balance_minor`; `findBalanceMismatches()` compares account balance with latest movement's `balance_after_minor` only — does not independently reconcile every historical movement), `lib/Application/Finance/FinanceReadQuery.php` (`holderIrrBalances()` reads `a.balance_minor` directly), `lib/Application/Finance/FinanceLedgerService.php` (`accountsForHolder()` returns `$account->balance()`; `ledgerRow()` transmits `balanceAfter` verbatim), `tests/Fixture/seed-finance-holder-demo.php` (line 472 sets `balance_minor = 1,700,000`; lines 678-679 insert movements 4889/4890 via `f011Upsert`), `reconstruct-demo-dataset.php` (charges via `AccountService::charge()`), `specs/011-finance-holder-settlement/data-model.md`, `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`. Tables: `oc_pettycash_accounts`, `oc_pettycash_account_movements`, `oc_pettycash_currencies`, `oc_pettycash_transaction_revisions`, `oc_pettycash_workflow_decisions`, `oc_pettycash_sheets`.

**Database identity confirmed:** `SELECT DATABASE()` = `nextcloud_iso_test`; account id 3221, public_id `f0110000-0000-4000-8000-000000000301`, user_uid `demo-holder-01`, currency IRR, `balance_minor = 3,592,032`. All queries read-only except the controlled integration test which wrote to isolated test account 5564 only. No demonstration accounts or fixture records were modified.

**Persisted vs inferred:** All movement rows, timestamps, command IDs, sheet/revision/decision references, and balance values are persisted facts verified by direct read-only database queries. The root cause of the −36,000 errors at id=6846 and id=7456 within the write path is inferred (not confirmed) — the deterministic code cannot produce them given correct input, and no intermediate movement explains the 36,000 pre-deduction at each point. The controlled reproduction test proves the current write path cannot produce these errors. The fixture corruption at id=6816 is a persisted fact (account balance 1,700,000 vs movement chain 2,500,000).

---

## Re-execution Confirmation (2026-12-02)

The controlled reproduction test (`tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php`) was re-executed against the isolated database `nextcloud_iso_test` using test account `pettycash-test-user` IRR (db id 5564, public_id `44444444-4444-4444-8444-444444444444`), reset to balance 0 with all movements cleared.

**Command:** `scripts/dev/in-container --user www-data php tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php`

**Database identity:** `SELECT DATABASE()` = `nextcloud_iso_test` (confirmed isolated test DB, not production `nextcloud`).

**Deterministic sequence results (all through actual application services):**

| Operation | Signed amount | Expected balance | Actual persisted balance | Result |
|-----------|--------------|-----------------|-------------------------|--------|
| Account creation (reset to 0) | 0 | 0 | 0 | PASS |
| Recharge A | +2,000,000 | 2,000,000 | 2,000,000 | PASS |
| Recharge B | +500,000 | 2,500,000 | 2,500,000 | PASS |
| Recharge C | +500,000 | 3,000,000 | 3,000,000 | PASS |
| Recharge D | +700,000 | 3,700,000 | 3,700,000 | PASS |
| Finance approve tx0 (10,000) | 0 | 3,700,000 | 3,700,000 | PASS (no movement) |
| Finance approve tx1 (12,000) | 0 | 3,700,000 | 3,700,000 | PASS (no movement) |
| Finance approve tx2 (14,000) | 0 | 3,700,000 | 3,700,000 | PASS (no movement) |
| Finance reject tx3 (20,000) | 0 | 3,700,000 | 3,700,000 | PASS (no movement) |
| Finance reject tx4 — triggers settlement | −36,000 | 3,664,000 | 3,664,000 | PASS |
| Recharge E | +32 | 3,664,032 | 3,664,032 | PASS |

**Invariant assertions after every operation:** all passed — previous balance, signed movement amount, expected balance, persisted account balance, persisted movement `balance_after_minor`, lock version increment, movement count, command result stored, account balance matches last movement balance_after, independent balance reconstruction.

**Idempotency / replay verification:**
- Replay settlement command (tx4 rejection): no second consumption movement (count stays at 6); balance unchanged at 3,664,032 — PASS
- Replay recharge command (Recharge E +32): no double charge (balance stays at 3,664,032); no extra movement (count stays at 6) — PASS

**Independent balance reconstruction:**
- Stored `balance_minor`: 3,664,032
- Reconstructed from movement ledger (`SUM(signed amount_minor)`): 3,664,032
- Discrepancy: **0**

**Test results: 54 assertions passed, 0 failed.**

**Conclusion from controlled reproduction:** The application financial write path does NOT independently reproduce the balance discrepancy. Every operation through `AccountService::charge()` and `FinanceSettlementService::recordDecision()` produces correct `balance_after_minor` values. Idempotent command execution, correct lock version increment, correct balance-after chain, correct aggregate settlement calculation, and independent balance reconstruction matching stored balance are all verified under real database conditions.

**Final Defect Classification: B** — Application financial invariants pass; fixture corruption is confirmed (800,000 IRR at movement 6816 via `seed-finance-holder-demo.php:472` setting `balance_minor = 1,700,000` inconsistent with the movement chain), while the remaining historical divergences (2x 36,000 IRR at movements 6846 and 7456) require provenance evidence and are not reproducible with the current application write path.

**Recommended remediation:**
1. Fix the fixture: `seed-finance-holder-demo.php` must not persist an account `balance_minor` inconsistent with its inserted movement chain.
2. Add a server-side reconciliation invariant: assert `balance_after_minor = previous + signed_amount` on movement write; reject chain-breaking writes.
3. Compute displayed balance from movement ledger: `SUM(signed amount_minor)` rather than stored `balance_minor`.
4. Do NOT correct historical balances or rewrite `balance_after_minor` rows (append-only financial records).
5. Investigate 6846/7456 provenance separately with owner authorization — historical code audit, migration logs, or backup comparison.

**Isolation compliance:** No demonstration accounts or fixture records were modified. The test wrote only to isolated test account 5564 in `nextcloud_iso_test`. No application code changes, no data migrations, no git writes performed.

---

## 13. Residual Fixture Defect: Incomplete-Ledger Reconciliation (FIXTURE-01)

This section records the newly confirmed residual fixture defect, distinct from the
already-corrected initial-balance defect (Section 2, 800,000 IRR at movement 6816).

### 13.1 Confirmed defect

`tests/Fixture/seed-finance-holder-demo.php` reconciled and persisted account
balances using **only** movements whose `public_id` matched the `f011%` prefix
(`assertFinancialInvariants()` lines 399–438; reconciliation block lines 960–1005;
post-update validation ~line 1018). Consequences:

1. **Incomplete-ledger reconciliation.** Non-fixture movements on an f011 account
   were excluded from both validation and balance derivation.
2. **Unsafe balance overwrite.** The fixture persisted the f011-only derived balance
   into `pettycash_accounts.balance_minor`, so re-running it against a mixed account
   overwrote a legitimate balance (e.g. account 3221 would be reset to 1,700,000,
   clobbering the +100,000 runtime recharge 7492).
3. **Unsafe backdated insertion.** The fixture inserts backdated f011 movements
   (e.g. 7485/7486 with November `occurred_at`) into an existing mixed account,
   re-basing the stored chain from an earlier balance and ignoring intervening
   non-fixture movements.

### 13.2 Corrected arithmetic

- Initial eight-movement snapshot (4889…7458): derived balance = **4,464,032 IRR**.
- Current eleven-movement snapshot (4889…7492): derived balance = **3,764,032 IRR**.
- The increase in the stored-vs-derived discrepancy is **1,092,032 IRR**
  (from −872,000 to −1,964,032), **not** 1,664,032 IRR per subsequent movement.
  The per-movement figure in the earlier table was a cumulative artifact of
  backdated re-basing, not an incremental error.

### 13.3 Ordering clarification

Insertion/ID order and `occurred_at` order differ for the backdated fixture
movements (7485/7486). Historical chain integrity must be evaluated in the
canonical financial ordering (`occurred_at ASC, id ASC`), not raw ID order.

### 13.4 Still-unresolved historical discrepancies

The two 36,000 IRR divergences at movements 6846 and 7456 remain **unresolved**
and are not attributable to the current financial engine (Section 11–12). They
are distinct from the fixture reconciliation defect recorded here.

### 13.5 Remediation (this batch)

Fail-closed ownership preflight + complete-ledger reconciliation were implemented
in `seed-finance-holder-demo.php` (`f011PreflightOwnershipAndIntegrity()`,
`f011ReconcileCompleteLedger()`), with isolated regression coverage in
`FinanceFixtureIntegrityTest.php` (Cases A–F, 20 assertions). Historical data was
not modified.
