# Bug Fix: FinancialZeroState missing table prefix

- **Slug**: financial-zero-state-table-prefix
- **Fixed**: 2026-12-14
- **Assessment**: ./assessment.md
- **Status**: applied

## Summary

Replaced the un-prefixed raw SQL table name `pettycash_accounts` in `FinancialZeroState::resetAllBalances()` with a Nextcloud prefix-resolved identifier using `IQueryBuilder::prefixTableName()`. This prevents the "Table 'nextcloud.pettycash_accounts' doesn't exist" error on MariaDB where the physical table is `oc_pettycash_accounts`.

## Changes

| File | Change | Notes |
|------|--------|-------|
| `lib/Application/ResetSeed/FinancialZeroState.php` | Modified | `resetAllBalances()` now resolves `pettycash_accounts` via `$qb->prefixTableName()` before interpolating into raw SQL |
| `tests/Unit/Application/ResetSeed/FinancialZeroStateTest.php` | Modified | Test double updated to capture SQL and params; tests verify prefixed table name, parameter binding, lock version increment, and nonzero-balance targeting |

## Diff Highlights

### `lib/Application/ResetSeed/FinancialZeroState.php`

```php
private function resetAllBalances(): int
{
    $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    $qb = $this->connection->getQueryBuilder();
    $tableName = $qb->prefixTableName('pettycash_accounts');
    $result = $this->connection->executeQuery(
        "UPDATE $tableName
         SET balance_minor = ?, lock_version = lock_version + 1, updated_at = ?, updated_by = ?
         WHERE balance_minor != ?",
        [0, $now, 'system:reset', 0],
    );

    if (method_exists($result, 'rowCount')) {
        return (int) $result->rowCount();
    }

    return 0;
}
```

`prefixTableName()` returns a safely quoted, prefixed identifier (e.g. `` `oc_pettycash_accounts` ``). All SQL values remain parameterized.

## Tests Added or Updated

- `tests/Unit/Application/ResetSeed/FinancialZeroStateTest.php` — 6 tests (was 3). New tests verify:
  - `testBalanceResetUsesPrefixedTableName` — SQL references `pettycash_accounts` (resolved via `prefixTableName()`)
  - `testBalanceResetPassesCorrectParameters` — params `[0, $now, 'system:reset', 0]` passed correctly
  - `testBalanceResetLockVersionIncrements` — SQL contains `lock_version = lock_version + 1`
  - `testBalanceResetTargetsOnlyNonzeroBalances` — SQL contains `WHERE balance_minor != ?`
  - `testDryRunUsesCountNonZeroBalancesNotCountAll` — dry-run returns count, no writes
  - `testVerificationFailsWhenBalancesRemain` — post-reset verification throws on remaining balances

## Local Verification

- Commands run: `scripts/dev/phpunit tests/Unit/Application/ResetSeed/FinancialZeroStateTest.php` → OK (6 tests, 18 assertions)
- Commands run: `scripts/dev/phpunit tests/Unit/Application/ResetSeed/` → OK (107 tests, 522 assertions)
- Commands run: `scripts/dev/phpunit tests/Integration/ResetSeed/` → OK (18 tests, 54 assertions)

## Deviations from Assessment

None — the fix follows the proposed remediation exactly.

## Follow-ups

None.
