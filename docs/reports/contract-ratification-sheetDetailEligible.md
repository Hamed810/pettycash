# Contract Ratification — `FinanceLedgerRow.sheetDetailEligible`

**Status:** RATIFIED — explicit product-owner approval dated December 1, 2026.

**Related task:** T022 (Feature 011, Canonical API contract alignment) — the owner decision resolves the previously pending ratification; T022 is complete for this field.

**Canonical contract:** `specs/001-pettycash-v1-core/contracts/ocs-api.yaml`  
**Generated types:** `src/generated/api.ts` (regenerated via `npm run openapi:write`; not hand-edited)  
**Payload formatter:** `lib/Infrastructure/Http/FinancePayloadFormatter.php`

---

## 1. Owner decision (December 1, 2026)

The product owner explicitly approved the required, non-nullable `sheetDetailEligible: boolean` field on `FinanceLedgerRow` (`GET /api/v1/finance/accounts/{accountId}/ledger`). This authorization resolves the previously outstanding contract decision and supersedes the conflicting P2 "no schema change required" statement.

## 2. Exact ratified contract diff

`specs/001-pettycash-v1-core/contracts/ocs-api.yaml`:

```yaml
components:
  schemas:
    FinanceLedgerRow:
      type: object
      required: [id, type, occurredAt, description, sheet, sheetDetailEligible, approved, recharge, expense, balanceAfter, sourceRevisionId]
      properties:
        ...
        sheet:
          nullable: true
          allOf:
            - $ref: '#/components/schemas/FinanceSheetRef'
          description: The originating Cost Sheet; null for a charge
        sheetDetailEligible:
          type: boolean
          description: >-
            Whether the current caller is eligible to open the completed sheet
            detail associated with this ledger row.
        approved:
          ...
```

`sheetDetailEligible` is:
- always present (listed in `FinanceLedgerRow.required`);
- always a boolean (`type: boolean`);
- never null;
- default `false` when eligibility cannot be established;
- `true` only for an authorized, eligible completed-sheet detail.

## 3. Generated API consistency

`npm run openapi:write` regenerated `src/generated/api.ts` from the ratified contract; the field is emitted as `sheetDetailEligible: boolean` (required, no `?`). `npm run check:openapi` exits 0 — generated types match the contract. No manual edits to generated types.

## 4. Required versus optional semantics

Resolved as **required** per the owner decision. The contract, generated type, and payload formatter now agree: the field is always present and always a boolean.

## 5. Authorization implications

The field is a **UI navigation hint**, not an authorization boundary. Actual authorization for read-only completed-sheet detail is enforced server-side by `CompletedSheetScope` / `CompletedSheetHistoryService` (terminal-transaction + terminal-sheet scope) and independently by the detail endpoint for unauthorized requests. Adding the field does not widen authorization, expose private storage, or create a new permission surface.

## 6. Backward compatibility

Additive field only. Existing clients that ignore unknown fields are unaffected. Purchaser movement schemas and unrelated endpoints are unchanged. No existing field is removed or repurposed.

## 7. Query-efficiency implications

`sheetDetailEligible` is computed once per unique (deduplicated) sheet on a ledger page through `CompletedSheetScope`, reusing the existing completed-history lifecycle semantics — no per-row N+1, no divergent eligibility definition. Filtering occurs before pagination; ordering is deterministic (`occurredAt DESC, id DESC`). The production wiring injects `CompletedSheetScope` into `FinanceLedgerService` (Application.php), so eligibility is no longer silently always `false`.

## 8. Relevant acceptance tests

- `tests/Contract/Controller/FinanceManagementControllerTest::testFinanceCallerReceivesTheLedgerPage` — exact-field assertion updated to include `sheetDetailEligible` and assert it is a boolean.
- T028 (Authorization and query-efficiency verification) — no N+1; no unauthorized sheet information leakage.
- T042 (Finance review regression) — completed-sheet history/detail unchanged; evidence content authorization unchanged.
- T046 (Browser verification) — sheet-detail read-only dialog verified on official Chrome; evidence retrieval verified.

## 9. Disposition

| Action | Status |
|--------|--------|
| Add `sheetDetailEligible: boolean` to `FinanceLedgerRow` + `required` | Done (ratified 2026-12-01) |
| Regenerate `src/generated/api.ts` via `npm run openapi:write` | Done |
| `npm run check:openapi` exit code | 0 |
| Preserve existing working implementation | Preserved |
| Silently remove the field | Not done |
| Widen authorization or alter schemas beyond the approved addition | Not done |
