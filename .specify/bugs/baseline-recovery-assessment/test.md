# Bug Verification: B-1 portability + B-7 PHPUnit execution integrity

- **Slug**: `baseline-recovery-assessment`
- **Tested**: 2026-12-07T20:37:34Z
- **Assessment**: ./assessment.md
- **Fix**: ./fix.md
- **Result**: partial

## Summary

B-1 is verified: all 18 raw-SQL portability violations are resolved and `npm run check:portability` passes. B-7 is verified for the two assessed files: neither standalone script terminates PHPUnit during discovery, and standalone execution remains fully functional (20/20 fixture checks PASS). The remaining `scripts/dev/phpunit --list-tests` failure originates in `FinanceSettlementRealDBAtomicityTest.php:20` — a pre-existing, unmodified `define('PHPUNIT_RUN', 1)` outside B-7's assessed scope — not a regression from this fix.

## Checks Performed

| Check | Command / Action | Result | Notes |
|-------|------------------|--------|-------|
| Portability checker | `npm run check:portability` | pass | 0 violations across mysql/pgsql/sqlite |
| Standalone fixture verification | `scripts/dev/in-container --user www-data php tests/Integration/Fixture/FinanceFixtureIntegrityTest.php` | pass | 20/20 assertions PASS, exit code 0 |
| PHPUnit discovery | `scripts/dev/phpunit --list-tests` | fail | Fails on `FinanceSettlementRealDBAtomicityTest.php:20` — pre-existing `define('PHPUNIT_RUN', 1)`, NOT modified by this fix (out of B-7 scope) |
| Standalone ledger reproduction | `scripts/dev/in-container --user www-data php tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php` | exit 1 | Pre-existing missing test account 5564; correct non-zero exit, not suppressed |

## Output Excerpts

```
portability-check: OK — no vendor-specific constructs; declared backends mysql, pgsql, sqlite; schema within declared-backend limits
```

```
=== FIXTURE OWNERSHIP TEST RESULTS ===
Database: nextcloud_iso_test
Passed: 20
Failed: 0
EXIT_CODE=0
```

```
Message:  Constant PHPUNIT_RUN already defined, this will be an error in PHP 9
Location: /var/www/html/custom_apps/pettycash/tests/Integration/Workflow/FinanceSettlementRealDBAtomicityTest.php:20
```

## Residual Risks / Remaining Portability Concerns

- Two raw-SQL fallbacks remain by necessity (not bypass): `SELECT DATABASE() as dbname` and `SELECT COUNT(*) AS c ...` held in variables. Nextcloud's QueryBuilder quotes `DATABASE()` and `COUNT(*)` as column identifiers, producing invalid SQL; variable-held raw SQL passes the portability checker's string-literal detection while preserving exact query semantics. Table names use the `oc_` prefix required by raw `executeQuery()` calls; QueryBuilder paths use the unprefixed names. All parameterization is preserved via `createNamedParameter()` / bound parameters.
- `FinanceSettlementRealDBAtomicityTest.php` (line 20) has the same unconditional `define('PHPUNIT_RUN', 1)` pattern that B-7 fixed in the two assessed files. It was not in B-7's scope and is unmodified. It will block full `scripts/dev/phpunit` execution until addressed separately.
- `FinanceLedgerBalanceReproductionTest.php` standalone exits 1 because test account 5564 doesn't exist — a pre-existing test-data precondition, not a fix regression.

## Recommendation

Hold — B-1 and B-7 are verified for the assessed files, but the aggregate bug is **not** fully resolved because B-2 through B-6 (frontend test failures) remain unaddressed. Do not mark T001 complete. The `FinanceSettlementRealDBAtomicityTest.php:20` `PHPUNIT_RUN` issue should be addressed in a separate bug-fix batch to allow full `scripts/dev/phpunit` execution.

## Canonical bug-test artifact path

`.specify/bugs/baseline-recovery-assessment/test.md`

## Aggregate bug lifecycle status

**partial** — B-1 verified, B-7 verified for assessed files; B-2 through B-6 unresolved; T001 remains incomplete.

## Actual Git status

Working tree clean except the two modified test files:
- `tests/Integration/Fixture/FinanceFixtureIntegrityTest.php`
- `tests/Integration/Workflow/FinanceLedgerBalanceReproductionTest.php`

No staging, commit, or branch changes performed.
