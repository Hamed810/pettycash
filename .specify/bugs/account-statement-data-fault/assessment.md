# Bug Assessment: Account statement data fault

- **Slug**: account-statement-data-fault
- **Created**: 2026-12-01
- **Source**: pasted report (product owner observation: "This record set cannot be produced because one or more stored records are incomplete and cannot be read (a record references data that no longer exists, such as a currency).")
- **Verdict**: valid
- **Severity**: high

## Report (summarised)

The Accounts page (purchaser account statement) fails to produce a record set with the message: "This record set cannot be produced because one or more stored records are incomplete and cannot be read (a record references data that no longer exists, such as a currency)."

## Symptom

The Accounts page renders an error state matching `OcsErrorMapper::DATA_FAULT_MESSAGE` exactly. This message is the canonical text for HTTP 422 `DATA_FAULT` (`lib/Infrastructure/Http/OcsErrorMapper.php:49-53,171-184`). The message names neither the endpoint nor the specific record, per FR-083.

## Reproduction

1. Open the application as a purchaser who has at least one account.
2. Navigate to the Accounts page (`/accounts`).
3. Select an account whose ledger contains a consumption movement referencing a transaction revision that no longer resolves.
4. Observe: the movements/statement for that account fail with the data-fault message instead of rendering the ledger.

[NEEDS CLARIFICATION: which specific account and movement trigger the fault. Whether the fault is in the account list (`GET /accounts`) or the movements read (`GET /accounts/{id}/movements`).]

## Affected routes and components

- **Route (movements)**: `GET /api/v1/accounts/{accountId}/movements` (`appinfo/routes.php`, `account#movements`)
- **Route (accounts list)**: `GET /api/v1/accounts` (`appinfo/routes.php`, `account#index`)
- **Controller**: `lib/Controller/AccountController.php:314-361` (`movements()`), `:43-67` (`index()`)
- **Service**: `lib/Application/Account/AccountService.php` (`listMovements()`)
- **Repository**: `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php:458-503` (`mapRow()`)
- **Frontend view**: `src/views/accounts/AccountView.vue`
- **Frontend store**: `src/stores/accounts.ts` (`loadMovements()`, `movementsError`)

## Relevant API endpoints

- `GET /api/v1/accounts` — returns the caller's accounts
- `GET /api/v1/accounts/{accountId}/movements` — returns a `MovementPage` for one account

## Suspected code paths

1. `AccountController::movements()` (`lib/Controller/AccountController.php:314`)
   - Calls `AccountService::listMovements($uid, $accountId, $page, $pageSize, $filters)`
   - Catches `UnreadableRecordData` → `$this->ocsErrorMapper->map($e, ..., ['publicId' => $accountId])` (line 343)
   - Catches `\LogicException` → 403 `forbidden()` (line 349) — note: `UnreadableRecordData extends LogicException`, so the explicit `UnreadableRecordData` arm must stay above it

2. `DbAccountMovementRepository::mapRow()` (`lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php:458`)
   - Line 467-478: For a `CONSUMPTION` movement with a non-null `source_revision_id` but a null `source_revision_public_id`, throws `UnreadableRecordData`:
     ```
     'Consumption movement %s references revision id %d, which matches no row in pettycash_transaction_revisions.'
     ```
   - This is the **account-reference variant**? No — `new UnreadableRecordData(...)` without `accountReference: true`, so `isAccountReference()` returns `false` (general variant, the currency/sheet-reference fault shape).
   - The thrown message names the movement's public id and the dangling revision surrogate id — these are logged, not disclosed to the caller.

3. `OcsErrorMapper::map()` (`lib/Infrastructure/Http/OcsErrorMapper.php:65-164`)
   - `UnreadableRecordData` → 422 `DATA_FAULT` with `DATA_FAULT_MESSAGE` (line 133, 171-184)
   - The message is logged in full via `TechnicalLogger::unexpected()` (line 183) but withheld from the caller body

## Confirmed root cause

The symptom text matches `OcsErrorMapper::DATA_FAULT_MESSAGE` verbatim. The code path that produces this fault is confirmed:

**`DbAccountMovementRepository::mapRow()` at `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php:472`** throws `UnreadableRecordData` when a consumption movement's `source_revision_id` names a row that does not exist in `pettycash_transaction_revisions` (the `source_revision_public_id` column is null while `source_revision_id` is not).

This is a **persistence/data-integrity defect**: a stored consumption movement references a transaction revision that no longer exists. The movement record itself is readable, but its foreign-key reference to the revision is dangling.

The responsible read path is `GET /api/v1/accounts/{accountId}/movements` → `AccountController::movements()` → `AccountService::listMovements()` → `DbAccountMovementRepository::findByAccountIdPaged()` → `mapRow()`.

**Root-cause confidence**: high (message text matches verbatim; throw site identified; catch-and-map path verified)

## Severity and rationale

**High**. The affected account's ledger cannot be read at all — not even partially — because `mapRow()` throws on the first unreadable row and aborts the entire movement set. A purchaser cannot reconcile spending on that account. FR-083 intentionally answers 422 rather than 500 so the caller recognizes this as a data fault, not a transient server fault.

## Proposed remediation

This is a **data-integrity fault**, not a code defect requiring a source change. The read path already behaves correctly per FR-083: it refuses to produce a partial or wrong answer and answers 422 `DATA_FAULT`.

Possible remediations (owner decision required; none are in scope for this assessment batch):

1. **Data repair**: restore or remove the dangling consumption movement so the ledger can be read. This is a database write outside the scope of this batch (prohibited: database writes or data corrections).
2. **Per-row tolerance**: change `mapRow()` to skip unreadable movements and set a `movementsTruncated`-style flag on the page. This would change the contract behavior and require specification approval.
3. **Operator tooling**: provide an administrator-facing surface to identify and repair dangling references.

**Files likely to change** (if the owner authorizes a code change): `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php` (per-row tolerance), `lib/Application/Account/AccountService.php`, `src/stores/accounts.ts` (partial-render support).

**Tests to add or update**:
- Integration test asserting `GET /accounts/{id}/movements` answers 422 `DATA_FAULT` when a consumption movement references a missing revision (extends the existing `RepositoryRoundTripTest` pattern at line 700-734).
- Contract test asserting the response body does not disclose surrogate ids or the internal exception message.

## Risks

- **Financial**: high on the affected account — the ledger is unreadable, so balances and movements cannot be verified or reconciled. No funds are lost, but visibility is lost.
- **Authorization**: none — the endpoint is already owner-scoped.
- **Data integrity**: the dangling reference is the fault itself. No code change in this batch repairs it. The `mapRow()` refusal is correct behavior — it prevents presenting a partial ledger as complete.
- **Observability**: the fault is logged in full (surrogate ids, message) via `TechnicalLogger::unexpected()`; the caller receives only the canonical `DATA_FAULT_MESSAGE`.

## Evidence addendum (confirmed from lab logs and source)

### Reproduction status: confirmed

`GET /api/v1/accounts/{accountId}/movements` returns HTTP 422 `DATA_FAULT` for the affected account. The fault was observed in the lab logs for user `pettycash-e2e` on account `e2e00000-0000-4000-8000-000000000004`. My own `pettycash-test-user` has no dangling-revision movements on either of their two accounts (both return 200), confirming the fault is data-specific.

### Exact failing request and response

Request: `GET /ocs/v2.php/apps/pettycash/api/v1/accounts/e2e00000-0000-4000-8000-000000000004/movements?page=1&pageSize=25` as `pettycash-e2e`

Response: HTTP 422
```xml
<ocs>
 <meta>
  <status>failure</status>
  <statuscode>422</statuscode>
  <message></message>
 </meta>
 <data>
  <error>
   <code>DATA_FAULT</code>
   <message>This record set cannot be produced because one or more stored records are incomplete and cannot be read (a record references data that no longer exists, such as a currency). This is a data fault, not a permission or filter problem, so neither retrying nor narrowing the request will change the answer. An administrator can identify the affected records from the application log.</message>
  </error>
 </data>
</ocs>
```

### Confirmed root cause

**Data-integrity defect.** `DbAccountMovementRepository::mapRow()` at `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php:472` throws `UnreadableRecordData` when a consumption movement's `source_revision_id` names a row that does not exist in `pettycash_transaction_revisions` (the `source_revision_public_id` column is null while `source_revision_id` is not).

This is confirmed by the Nextcloud application log (`/var/www/html/data/nextcloud.log`):

```
Exception: OCA\PettyCash\Application\DataIntegrity\UnreadableRecordData
Message: Consumption movement e2e00000-0000-4000-8000-000000000011 references revision id 16117, which matches no row in pettycash_transaction_revisions.
File: /var/www/html/custom_apps/pettycash/lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php:472
```

`UnreadableRecordData` extends `LogicException`, and `AccountController::movements()` catches it explicitly before the `\LogicException` arm (`lib/Controller/AccountController.php:343-349`), mapping it to `OcsErrorMapper::map()` → `UnreadableRecordData` → 422 `DATA_FAULT` at `OcsErrorMapper.php:133`. The exception's full message (naming surrogate ids) is logged via `TechnicalLogger::unexpected()` but withheld from the caller body, which receives only the canonical `DATA_FAULT_MESSAGE`.

### Relevant source location

- Throw site: `lib/Infrastructure/Persistence/Account/DbAccountMovementRepository.php:472` (`mapRow()`)
- Call path: `AccountController::movements()` (`lib/Controller/AccountController.php:314-361`) → `AccountService::listMovements()` → `DbAccountMovementRepository::findByAccountIdPagedFiltered()` → `mapRow()`
- Catch-and-map: `lib/Controller/AccountController.php:343-349` (explicit `UnreadableRecordData` arm before `\LogicException`)
- Error mapping: `lib/Infrastructure/Http/OcsErrorMapper.php:133` (`UnreadableRecordData` → 422 `DATA_FAULT`)

### Affected data

- **Movement**: public_id `e2e00000-0000-4000-8000-000000000011`, `source_revision_id` = 16117, `source_revision_public_id` = NULL, `movement_type` = CONSUMPTION
- **Account**: public_id `e2e00000-0000-4000-8000-000000000004`, user `pettycash-e2e`
- **Referenced revision**: id 16117 — does not exist in `pettycash_transaction_revisions` (dangling foreign-key-like reference)

No other dangling references were checked (read-only database inspection was not performed beyond the log evidence). The fault may be isolated to this one movement or may be more widespread.

### Isolated or systemic

**Likely isolated (one confirmed dangling reference).** The log shows exactly one movement with a dangling `source_revision_id`. However, without a full database scan (read-only), we cannot rule out additional affected movements. The fault is a data-integrity problem, not a code defect: `mapRow()` behaves correctly per FR-083 by refusing to produce a partial ledger.

### Recommended minimal remediation

No code fix is needed — the read path already behaves correctly per FR-083 (422 `DATA_FAULT`, message withheld, full detail logged). Remediation is owner-controlled:

1. **Data repair**: Restore or remove the dangling consumption movement (`e2e00000-0000-4000-8000-000000000011`) so the ledger can be read. This is a database write outside this batch's scope.
2. **Per-row tolerance**: Change `mapRow()` to skip unreadable movements and set a truncation flag on the page. This changes contract behavior and requires specification approval.
3. **Operator tooling**: Provide an administrator-facing surface to identify and repair dangling references.

No source modification is authorized in this batch.

### Required regression tests

- Integration test: `GET /accounts/{id}/movements` answers 422 `DATA_FAULT` when a consumption movement references a missing revision (extends the existing `RepositoryRoundTripTest` pattern).
- Contract test: The response body does not disclose surrogate ids or the internal exception message (FR-083 / T029).
- Contract test: The response body contains the canonical `DATA_FAULT_MESSAGE` (not the exception's own message).

### Remaining owner decisions

- Whether to repair the dangling movement in the database (database write, outside this batch).
- Whether to add per-row tolerance to `mapRow()` (contract change, requires specification approval).
- Whether to scan for additional dangling `source_revision_id` references across all accounts.

## Code intelligence used

CGC=not needed; Serena=not needed; Context7=not needed; source=verified (`AccountController.php`, `DbAccountMovementRepository.php`, `OcsErrorMapper.php`, `UnreadableRecordData.php`); tests=not run (PHPUnit suite timed out in lab); runtime=verified (HTTP 422 DATA_FAULT confirmed via lab logs; exact movement, account, and revision id captured from `nextcloud.log`).

---
**Next suggested step**: `bug-fix slug=account-statement-data-fault` (pending owner review of this assessment).