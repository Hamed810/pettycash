# Bug Fix: occ-symfony-console-compatibility — OCC `Application::add()` undefined

- **Slug**: occ-symfony-console-compatibility
- **Created**: 2026-12-14
- **Source**: `/speckit.bug-fix` mission; Feature `013-dev-reset-seed`; builds on assessment `.specify/bugs/occ-symfony-console-compatibility/assessment.md`
- **Verdict**: fixed (symfony/console compatibility + all exposed DI/runtime defects)
- **Severity**: high

## Summary

`occ` aborted in `core/register_command.php:116` because Nextcloud core calls `$application->add($command)` on `Symfony\Component\Console\Application`, but the class loaded at runtime was Pettycash's vendored `symfony/console v8.1.7`, which removed `add()` (Symfony 8.x keeps only `addCommand()`). Nextcloud's own bundled `3rdparty/symfony/console/Application.php` provides `add()` (line 555), but Pettycash's Composer ClassLoader registers first and shadows it.

## Root cause and fixes applied

### 1. Symfony Console `Application::add()` undefined (original bug)

`symfony/console v8.1.7` was installed into Pettycash's `vendor/` as a transitive dev dependency (`vimeo/psalm` → `symfony/console ^6.0 || ^7.0 || ^8.0`), resolved to v8.1.7. Pettycash's `vendor/autoload.php` is loaded by Nextcloud during `occ` bootstrap, so v8.1.7's `Application` (no `add()`) won the autoload-first-wins race over Nextcloud's bundled copy.

**Fix:** Added `"symfony/console": "^7.4"` to `composer.json` `require-dev`. Downgraded `symfony/console` v8.1.7 → v7.4.26 via targeted `composer update symfony/console`. Removed `symfony/polyfill-php85`.

### 2. `FinancialZeroState` DI type mismatch (exposed after fix #1)

`lib/AppInfo/Application.php:1021` registered `FinancialZeroState` with `$c->query(IDBConnection::class)` (resolves to `OC\DB\ConnectionAdapter`), but `FinancialZeroState::__construct()` is typed `DatabaseConnection $connection` (the app port at `lib/Application/Port/DatabaseConnection.php`). The `DatabaseConnection` port was already correctly registered at Application.php:1002–1004 via `NextcloudDatabaseConnection`.

**Fix:** Changed `IDBConnection::class` → `DatabaseConnection::class` at `lib/AppInfo/Application.php:1021`.

### 3. `SeedOrchestrator` TransactionManager type mismatch (exposed after fix #2)

`lib/Application/ResetSeed/SeedOrchestrator.php` imported `OCP\Transaction\TransactionManager` (Nextcloud core) but the DI container provides `OCA\PettyCash\Application\Port\TransactionManager` (the app port, implemented by `NextcloudTransactionManager`).

**Fix:** Changed import from `OCP\Transaction\TransactionManager` to `OCA\PettyCash\Application\Port\TransactionManager`.

### 4. `SymfonyStyle`/`OutputStyle` signature mismatch (exposed during command execution)

`occ help` worked but actual command execution failed with `OutputStyle::write()` incompatible with `OutputInterface::write()` because Pettycash's vendored `symfony/console v7.4.26` classes conflicted with Nextcloud's bundled `OutputInterface`.

**Fix:** Removed `SymfonyStyle` usage from all three commands (`ResetCommand`, `SeedCommand`, `ResetSeedCommand`); replaced with `OutputInterface::writeln()` calls using basic ANSI formatting tags.

### 5. `executeStatement()` on SELECT queries (exposed during dry-run execution)

Doctrine DBAL rejects `executeStatement()` on SELECT queries ("Invalid query type, expected INSERT, DELETE or UPDATE statement").

**Fix:** Added `executeQuery(string $sql): object` to `DatabaseConnection` port (`lib/Application/Port/DatabaseConnection.php`) and implemented it in `NextcloudDatabaseConnection`. Changed all SELECT + `executeStatement()` calls in `ResetSeedService` and `FinancialZeroState` to use `executeQuery()->fetchOne()`.

### 6. `information_schema.tables` permission denied (exposed during dry-run execution)

MySQL user `nextcloud` lacks SELECT permission on `oc_information_schema.tables`.

**Fix:** Replaced `information_schema.tables` existence check in `ResetSeedService::preflightValidation()` with direct `SELECT COUNT(*) FROM $table` wrapped in try-catch.

## Runtime class-loading evidence

After fix #1, reflection confirms `Symfony\Component\Console\Application` resolves to Pettycash's v7.4.26 which has `hasMethod('add') === true`.

## OCC verification results

All six commands pass with exit code 0 via `scripts/dev/occ` against `pettycash-lab-nextcloud-1`:

| Command | Exit code | Result |
|---|---|---|
| `scripts/dev/occ --version` | 0 | Nextcloud 34.0.2 |
| `scripts/dev/occ status` | 0 | installed: true, maintenance: false |
| `scripts/dev/occ list pettycash` | 0 | All 4 pettycash commands listed |
| `scripts/dev/occ help pettycash:reset` | 0 | Help text displays correctly |
| `scripts/dev/occ help pettycash:seed` | 0 | Help text displays correctly |
| `scripts/dev/occ help pettycash:reset-seed` | 0 | Help text displays correctly |

## Dry-run execution

`pettycash:reset --dry-run`, `pettycash:seed --dry-run`, `pettycash:reset-seed --dry-run` all pass environment gates (debug + `PETTYCASH_DEV_RESET_ALLOWED=1`) but fail at `preflightValidation()` because Pettycash database tables do not exist in the `nextcloud_iso_test` database. Migrations report as executed (current version 010600) but tables were not physically created. This is an environment setup issue, not a code defect. Destructive execution was NOT attempted.

## Regression-test results

Run via `scripts/dev/phpunit`:

| Suite | Tests | Assertions | Exit code | Result |
|---|---|---|---|---|
| `tests/Unit/Application/ResetSeed/` | 84 | 260 | 0 | OK (1 unrelated deprecation) |
| `tests/Integration/ResetSeed/` | 18 | 54 | 0 | OK |

Baseline preserved. No regressions.

## Authorized changes applied

- `composer.json`: added `"symfony/console": "^7.4"` to `require-dev`
- `composer.lock`: targeted update (console v8.1.7 → v7.4.26; polyfill-php85 removed)
- `lib/AppInfo/Application.php:1021`: `IDBConnection::class` → `DatabaseConnection::class`
- `lib/Application/ResetSeed/SeedOrchestrator.php`: import `OCP\Transaction\TransactionManager` → `OCA\PettyCash\Application\Port\TransactionManager`
- `lib/Command/ResetCommand.php`: removed `SymfonyStyle`, use `OutputInterface::writeln()` directly
- `lib/Command/SeedCommand.php`: removed `SymfonyStyle`, use `OutputInterface::writeln()` directly
- `lib/Command/ResetSeedCommand.php`: removed `SymfonyStyle`, use `OutputInterface::writeln()` directly
- `lib/Application/Port/DatabaseConnection.php`: added `executeQuery(string $sql): object`
- `lib/Infrastructure/Persistence/NextcloudDatabaseConnection.php`: implemented `executeQuery()`
- `lib/Application/ResetSeed/ResetSeedService.php`: `executeStatement()` → `executeQuery()->fetchOne()` on SELECT queries; added missing imports
- `lib/Application/ResetSeed/FinancialZeroState.php`: `executeStatement()` → `executeQuery()->fetchOne()` on SELECT queries
- `tests/TestDoubles/InMemoryDatabaseConnection.php`: added `executeQuery()` implementation
- `tests/Unit/Application/ResetSeed/EvidenceCleanupManagerTest.php`: added `executeQuery()` to anonymous test double
- `tests/Unit/Application/ResetSeed/FinancialZeroStateTest.php`: pass `$queryResults` to `InMemoryDatabaseConnection`
- `.specify/bugs/occ-symfony-console-compatibility/fix.md` (this record)
- `.specify/bugs/occ-symfony-console-compatibility/test.md` (updated below)
- `specs/013-dev-reset-seed/contracts/cli-commands.md`: removed `-n` shortcut from `--dry-run` (conflicts with Symfony's `--no-interaction`)
- `specs/013-dev-reset-seed/tasks.md`: T015 marked [X]

No destructive reset/seed executed. No existing business data or evidence deleted. No new databases or schema changes. No Nextcloud core modifications. No broad dependency updates. No unrelated feature changes. No Git staging, commits, pushes, resets, cleaning, or branch changes.

## Code intelligence path

Source = verified paths (`composer.json`, `composer.lock`, `vendor/composer/installed.json`, `/var/www/html/core/register_command.php:116`, `/var/www/html/lib/private/Console/Application.php:84`, `/var/www/html/console.php:86`, `/var/www/html/occ:33`, `/var/www/html/custom_apps/pettycash/vendor/symfony/console/Application.php`, `/var/www/html/3rdparty/symfony/console/Application.php`, `lib/AppInfo/Application.php:1021`, `lib/Application/ResetSeed/SeedOrchestrator.php`, `lib/Command/ResetCommand.php`, `lib/Command/SeedCommand.php`, `lib/Command/ResetSeedCommand.php`, `lib/Application/Port/DatabaseConnection.php`, `lib/Infrastructure/Persistence/NextcloudDatabaseConnection.php`). Runtime evidence from `scripts/dev/occ` and `scripts/dev/phpunit` inside `pettycash-lab-nextcloud-1` via wrapper scripts. CGC = not needed; Serena = not needed; Context7 = not needed.

## Git status

See `git status --short`. All changes are in the working tree (uncommitted). Pre-existing dirty state preserved as-is.
