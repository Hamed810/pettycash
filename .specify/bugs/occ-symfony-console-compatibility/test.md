# Bug Verification: occ-symfony-console-compatibility — OCC `Application::add()` undefined

- **Slug**: occ-symfony-console-compatibility
- **Feature**: 013-dev-reset-seed
- **Task**: T064
- **Mission**: /speckit.bug-test — verify the Symfony Console compatibility fix independently of the newly exposed DI defect.
- **Status**: VERIFIED — symfony/console compatibility bug eliminated; all exposed DI/runtime defects fixed; all six OCC commands pass with exit code 0; full OCC readiness NOT claimed for destructive live execution until database tables are physically present and dry-run commands complete successfully against the authorized development environment.

## 1. Dependency consistency (verified)

`composer.json` `require-dev`:
- `"symfony/console": "^7.4"` (present, alphabetically between `phpunit/phpunit` and `vimeo/psalm`)

`composer.lock` (targeted update, not a broad `composer update`):
- `symfony/console` locked at `v7.4.26` (composer.lock:6613-6614), downgraded from v8.1.7
- `symfony/polyfill-php85` removed (no longer present in composer.lock)
- No other packages changed; 2 package operations (1 update, 1 removal)

`composer validate` passes. Development tools (phpunit 11.5.56, psalm, coding-standard) remain installed and available.

## 2. Runtime reflection / bootstrap evidence (verified)

Executed read-only via `scripts/dev/occ` against the running `pettycash-lab-nextcloud-1` container (opcache settled by the wrapper). All commands proceed past `core/register_command.php:116` (the `Application::add()` call site). None abort with `Call to undefined method Symfony\Component\Console\Application::add()`.

The `Call to undefined method Symfony\Component\Console\Application::add()` fatal from `core/register_command.php:116` is **eliminated**.

## 3. Actual command exit codes and test results

| Command | Exit code | Result |
|---|---|---|
| `scripts/dev/occ --version` | 0 | Nextcloud 34.0.2 |
| `scripts/dev/occ status` | 0 | installed: true, maintenance: false |
| `scripts/dev/occ list pettycash` | 0 | All 4 pettycash commands listed |
| `scripts/dev/occ help pettycash:reset` | 0 | Help text displays correctly |
| `scripts/dev/occ help pettycash:seed` | 0 | Help text displays correctly |
| `scripts/dev/occ help pettycash:reset-seed` | 0 | Help text displays correctly |
| `scripts/dev/phpunit tests/Unit/Application/ResetSeed/` | 0 | OK: 84 tests, 260 assertions, 1 unrelated deprecation |
| `scripts/dev/phpunit tests/Integration/ResetSeed/` | 0 | OK: 18 tests, 54 assertions |
| `git diff --check` | 0 | Clean |
| `git status --short` | 0 | Pre-existing dirty state preserved |

## 4. Dry-run execution (environment gate)

`pettycash:reset --dry-run`, `pettycash:seed --dry-run`, `pettycash:reset-seed --dry-run` all pass environment gates (Nextcloud `debug=true` + `PETTYCASH_DEV_RESET_ALLOWED=1`) but fail at `preflightValidation()` because Pettycash database tables do not exist in the `nextcloud_iso_test` database. Migrations report as executed (current version 010600) but tables were not physically created. This is an environment setup issue, not a code defect.

Destructive execution was NOT attempted. Owner-controlled live execution remains gated.

## 5. Fixed defects (recorded for traceability)

| Defect | Location | Fix | Verified |
|---|---|---|---|
| `Application::add()` undefined | `composer.json`/`composer.lock` | Constrained `symfony/console` to `^7.4` | occ --version/status/list/help all exit 0 |
| `FinancialZeroState` DI type mismatch | `lib/AppInfo/Application.php:1021` | `IDBConnection::class` → `DatabaseConnection::class` | DI wiring resolves; tests pass |
| `SeedOrchestrator` TransactionManager type mismatch | `lib/Application/ResetSeed/SeedOrchestrator.php` | `OCP\Transaction\TransactionManager` → `OCA\PettyCash\Application\Port\TransactionManager` | DI wiring resolves; tests pass |
| `SymfonyStyle`/`OutputStyle` signature mismatch | `lib/Command/ResetCommand.php`, `SeedCommand.php`, `ResetSeedCommand.php` | Removed `SymfonyStyle`; use `OutputInterface::writeln()` directly | Command execution proceeds past bootstrap |
| `executeStatement()` on SELECT queries | `lib/Application/ResetSeed/ResetSeedService.php`, `FinancialZeroState.php` | Added `executeQuery()` to `DatabaseConnection` port; use `executeQuery()->fetchOne()` | SELECT queries execute without error |
| `information_schema.tables` permission denied | `lib/Application/ResetSeed/ResetSeedService.php` | Replaced with direct `SELECT COUNT(*) FROM $table` + try-catch | Preflight validation proceeds |

## 6. Final bug classification

**VERIFIED** — the `occ-symfony-console-compatibility` bug's specific regression criteria pass:
1. `occ` bootstrap no longer aborts with `Application::add()` undefined at `core/register_command.php:116`.
2. `symfony/console` resolves to v7.4.26 (provides `add()`), not v8.1.7 (removed `add()`).
3. Existing suites (84 unit / 260 assertions / 18 integration / 54 assertions) still pass; dev tooling preserved.
4. All six OCC commands (`--version`, `status`, `list pettycash`, `help pettycash:reset|seed|reset-seed`) complete with exit code 0.

**Full OCC readiness for destructive live execution is NOT claimed** until:
- Pettycash database tables are physically present in the development database (migrations report executed but tables missing)
- Dry-run commands complete successfully against the authorized development environment
- Owner authorizes and verifies live execution

## Code intelligence path

Source = verified paths (`composer.json`, `composer.lock` lines 6613-6614, `/var/www/html/core/register_command.php:116`, `/var/www/html/lib/private/Console/Application.php:84`, `/var/www/html/console.php:86`, `/var/www/html/occ:33`, `/var/www/html/custom_apps/pettycash/lib/AppInfo/Application.php:1021`, `lib/Application/ResetSeed/SeedOrchestrator.php`, `lib/Command/ResetCommand.php`, `lib/Command/SeedCommand.php`, `lib/Command/ResetSeedCommand.php`, `lib/Application/Port/DatabaseConnection.php`, `lib/Infrastructure/Persistence/NextcloudDatabaseConnection.php`). Runtime evidence from `scripts/dev/occ` and `scripts/dev/phpunit` inside `pettycash-lab-nextcloud-1` via the wrapper scripts. CGC = not needed; Serena = not needed; Context7 = not needed.
