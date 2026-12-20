# Bug Assessment: financial-zero-state-table-prefix

## Bug Symptom

`pettycash:reset --confirm` fails with:
```
Call to undefined method OC\DB\QueryBuilder\ExpressionBuilder\MySqlExpressionBuilder::add()
```

The live checkout already corrected `expr()->add()` to parameterized raw SQL, but the raw SQL references `pettycash_accounts` without applying Nextcloud's database table prefix (`oc_`). The physical table is `oc_pettycash_accounts`.

## Root Cause

`lib/Application/ResetSeed/FinancialZeroState.php:resetAllBalances()` uses raw SQL:

```php
'UPDATE pettycash_accounts
 SET balance_minor = ?, lock_version = lock_version + 1, updated_at = ?, updated_by = ?
 WHERE balance_minor != ?'
```

`IDBConnection::executeQuery()` does not automatically apply Nextcloud's table prefix — it passes raw SQL through to the database driver. The physical table name is `oc_pettycash_accounts`, so the query will fail with `Table 'nextcloud.pettycash_accounts' doesn't exist`.

## Verified Evidence

| Property | Value | Source |
|----------|-------|--------|
| Database name | `nextcloud` | `env/pettycash.env` `MARIADB_DATABASE` |
| Table prefix | `oc_` | `occ config:system:get dbtableprefix` |
| Physical accounts table | `oc_pettycash_accounts` | `SHOW TABLES LIKE '%pettycash%'` in MariaDB |
| Database engine | MariaDB 11.4 | `env/pettycash.env` `MARIADB_IMAGE_TAG` |
| `executeQuery()` prefix behavior | No automatic prefix | `OCP\IDBConnection::executeQuery()` docblock |
| `IQueryBuilder::prefixTableName()` | Available (since 30.0.0) | `OCP\DB\QueryBuilder\IQueryBuilder:1059` |
| `IQueryBuilder::getTableName()` | Available (since 9.0.0) | `OCP\DB\QueryBuilder\IQueryBuilder:1050` |

## Affected Code

`lib/Application/ResetSeed/FinancialZeroState.php:resetAllBalances()` — line 63

The raw SQL uses `pettycash_accounts` instead of the prefixed `oc_pettycash_accounts`.

## Remediation

Replace the un-prefixed table name with a prefix-resolved identifier using `IQueryBuilder::prefixTableName()`:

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

`prefixTableName()` returns a safely quoted, prefixed table identifier safe for SQL interpolation. All values remain parameterized.

## Financial Invariants Preserved

- `balance_minor = 0` for accounts with nonzero balances
- `lock_version = lock_version + 1` (increments exactly once)
- `updated_at` receives current UTC timestamp
- `updated_by = 'system:reset'`
- Only accounts with `balance_minor != 0` are updated (WHERE clause)
- Account definitions and currencies untouched
- No compensating movements created

## Test Requirements

Update `tests/Unit/Application/ResetSeed/FinancialZeroStateTest.php` to verify:
1. Correct prefixed physical table name is used
2. SQL parameters are passed correctly
3. Lock version increments exactly once
4. Only nonzero balances are targeted
5. Dry-run performs no writes
6. Post-reset verification still detects remaining balances

Tests must inspect the generated SQL and parameters, not merely assert that a method was called.
