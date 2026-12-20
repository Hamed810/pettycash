# Bug Assessment: occ-symfony-console-compatibility — Symfony Console dual-install incompatibility

- **Slug**: occ-symfony-console-compatibility
- **Created**: 2026-12-14
- **Source**: Feature `013-dev-reset-seed` mission; investigation only (read-only), independent of the verified `console-command-inheritance` defect
- **Verdict**: valid — root cause confirmed
- **Severity**: high

## Related existing reports (preserved, not modified)

- `.specify/bugs/occ-symfony-console-compatibility/assessment.md` — prior assessment of the same root cause manifesting as `Application::add()` undefined with `symfony/console v8.1.7`.
- `.specify/bugs/occ-symfony-console-compatibility/fix.md`, `test.md` — prior proposed correction and regression tests.
- `.specify/bugs/console-command-inheritance/` — verified defect that command classes did not extend `Symfony\Component\Console\Command\Command`.

This assessment covers the **current** confirmed runtime error:

```
Declaration of Symfony\Component\Console\Style\OutputStyle::write(Traversable|array|string $messages, bool $newline = false, int $type = self::OUTPUT_NORMAL)
must be compatible with Symfony\Component\Console\Output\OutputInterface::write(Traversable|array|string $messages, bool $newline = false, int $options = 0): void
```
Reported source: `/var/www/html/3rdparty/symfony/console/Style/OutputStyle.php:49`

## 1. Exact installed Symfony versions

- Nextcloud 34 bundles Symfony Console **v6.4.41** in `/var/www/html/3rdparty/symfony/console/` (per `3rdparty/composer/installed.json`: `"version": "v6.4.41"`; `3rdparty/composer.json` requires `"symfony/console": "^6.4.41"`).
- Pettycash vendors Symfony Console **v7.4.26** in `vendor/symfony/console/` (per `composer.lock` line 6614 and `vendor/composer/installed.json` line 5575: `"version": "v7.4.26"`; `composer.json` require-dev `"symfony/console": "^7.4"`).
- Pettycash also vendors other Symfony components at v8.x (`symfony/clock v8.1.0`, `symfony/translation v8.1.5`, `symfony/polyfill-mbstring v1.38.2`), but only `symfony/console` is relevant to the OCC conflict.

## 2. Runtime class-to-file mapping

Using the actual Nextcloud OCC bootstrap (`console.php` → `lib/base.php` → `lib/composer/autoload.php`, then `3rdparty/autoload.php`), reflection confirms all five classes resolve to Nextcloud's bundled copy:

| Class | Resolved file | Version |
|---|---|---|
| `Symfony\Component\Console\Application` | `/var/www/html/3rdparty/symfony/console/Application.php` | NC bundled v6.4.41 |
| `Symfony\Component\Console\Command\Command` | `/var/www/html/3rdparty/symfony/console/Command/Command.php` | NC bundled v6.4.41 |
| `Symfony\Component\Console\Output\OutputInterface` | `/var/www/html/3rdparty/symfony/console/Output/OutputInterface.php` | NC bundled v6.4.41 |
| `Symfony\Component\Console\Style\OutputStyle` | `/var/www/html/3rdparty/symfony/console/Style/OutputStyle.php` | NC bundled v6.4.41 |
| `Symfony\Component\Console\Input\InputInterface` | `/var/www/html/3rdparty/symfony/console/Input/InputInterface.php` | NC bundled v6.4.41 |

Pettycash's `vendor/symfony/console/` (v7.4.26) is **not** loaded during the NC bootstrap because pettycash does not register its `vendor/autoload.php` in its app bootstrap (`appinfo/app.php`, `appinfo/commands.php`, `lib/AppInfo/Application.php` contain no `require vendor/autoload.php`). Both autoloaders, however, map the identical PSR-4 prefix `Symfony\Component\Console\` to different directories (verified via `autoload_psr4.php`), so the conflict is latent and autoload-registration-order dependent.

## 3. Confirmed root cause

Two incompatible releases of `symfony/console` are installed under the same `Symfony\Component\Console\` namespace:
- Nextcloud 34's bundled **v6.4.41** (`3rdparty/`)
- Pettycash's **v7.4.26** (`vendor/`, require-dev)

They are mutually incompatible at the `OutputStyle::write` / `OutputInterface::write` inheritance boundary:

| Member | v6.4.41 (NC 3rdparty) | v7.4.26 (pettycash vendor) |
|---|---|---|
| `OutputInterface::write` | no `: void`, `$options = 0` | **`: void`**, `$options = 0` |
| `OutputStyle::write` | **no `: void`** (line 49), `$type` | **`: void`**, `$type` |

v6 is internally consistent (both no `: void`); v7 is internally consistent (both `: void`). A **cross-version mix** — v7 `OutputInterface` (`: void`) loaded while v6 `OutputStyle` (no `: void`, line 49) is declared — is fatal:

`Declaration of ...OutputStyle::write(...) must be compatible with ...OutputInterface::write(...): void`

This is exactly the reported error at `3rdparty/symfony/console/Style/OutputStyle.php:49`. It is the same root-cause family as the previously documented `Application::add()` conflict (v8.1.7 had no `add()`); with v7.4.26 `add()` exists but the `OutputStyle` return-type mismatch now surfaces instead. Both stem from pettycash shipping a `symfony/console` in `vendor/` that shadows or mixes with Nextcloud's bundled copy.

## 4. Evidence of autoload conflicts

- `3rdparty/composer/autoload_psr4.php` maps `Symfony\Component\Console\` → `3rdparty/vendorDir/symfony/console` (v6.4.41).
- `vendor/composer/autoload_psr4.php` maps `Symfony\Component\Console\` → `vendor/symfony/console` (v7.4.26).
- Both `Composer\Autoload\ClassLoader` instances claim the identical prefix; whichever is registered/checked first wins for classes in its classmap. Whole-loader registration yields a consistent version (all-v6 or all-v7, both internally compatible), but a split resolution (e.g. v7 `OutputInterface` + v6 `OutputStyle`, or vice versa) produces the fatal.
- `occ list` / `occ help pettycash:seed` succeed in this lab only because pettycash's vendor autoloader is not registered at runtime, so only NC's v6.4.41 loads — masking the conflict rather than resolving it.

## 5. Minimal recommended correction

Do **not** upgrade or downgrade Nextcloud's bundled dependency. Prevent `symfony/console` from being installed into (or autoloaded from) Pettycash's runtime vendor so Nextcloud's bundled `3rdparty/symfony/console` (v6.4.41) is the `Application`/`OutputStyle`/`OutputInterface` that loads:
- Remove `symfony/console` from Pettycash's `composer.json` `require-dev` (it is dev-only tooling; pettycash's command classes resolve `Command` from Nextcloud's bundled console at runtime), **or**
- Install Pettycash runtime dependencies without dev (`composer install --no-dev`) so `vendor/` contains no `symfony/console` at runtime.

This preserves Nextcloud core integrity (no changes to `core/`, `lib/`, routes, or container) and application compatibility. Requires separate authorization and implementation; not applied in this read-only batch.

## 6. Compatibility implications for Nextcloud 34

Nextcloud 34 pins `symfony/console ^6.4.41` in its `3rdparty/` Composer project and expects its bundled `Application::add()` and `OutputStyle::write` (no `: void` in v6) to be the ones loaded. Pettycash must not ship a conflicting `symfony/console` in `vendor/` that is autoloaded in the Nextcloud runtime. Any pettycash `require-dev` console version (v7.4.26 now, previously v8.1.7) is a latent incompatibility with Nextcloud 34's v6.4.41.

## 7. Safe command verification results

All allowed commands run against the running `pettycash-lab-nextcloud-1` container (Nextcloud 34.0.2), read-only; no Seed / Reset / Reset-Seed execution:

- `occ --version` → `Nextcloud 34.0.2`, EXIT 0
- `occ list` → bootstrapped and listed commands, EXIT 0 (exit 141 observed is SIGPIPE from `head`, not an error)
- `occ help pettycash:seed` → EXIT 0, command recognized
- `occ help pettycash:reset-seed` → EXIT 0, command recognized

Note: commands succeed here because pettycash's vendor autoloader is not registered at runtime (only NC v6.4.41 loads). The fatal is triggered by the version mix, which is latent in this checkout but confirmed at the signature level above.

## 8. Git status and pre-existing changes

Working tree is dirty with pre-existing (user-owned) changes, preserved untouched:
- Modified: `lib/Application/Port/DatabaseConnection.php`, `lib/Application/ResetSeed/FinancialZeroState.php`, `lib/Infrastructure/Nextcloud/AppDataEvidenceStore.php`, `lib/Infrastructure/Persistence/NextcloudDatabaseConnection.php`, `tests/TestDoubles/InMemoryDatabaseConnection.php`, `tests/TestDoubles/InMemoryEvidenceRepository.php`, `tests/TestDoubles/OcpInterfaceStubs.php`, `tests/Unit/Application/ResetSeed/EvidenceCleanupManagerTest.php`, `tests/Unit/Application/ResetSeed/FinancialZeroStateTest.php`, `tests/Unit/Application/ResetSeed/ResetSeedServiceCombinedExecutionTest.php`, `tests/Unit/Application/ResetSeed/ResetSeedServiceTest.php`
- Untracked: `.specify/bugs/financial-zero-state-table-prefix/`
- No staging, commits, pushes, resets, or cleanup were performed.

Code intelligence: CGC = not needed; Serena = not needed; Context7 = not needed; source = verified paths (`composer.json`, `composer.lock`, `vendor/composer/installed.json`, `/var/www/html/3rdparty/composer/installed.json`, `/var/www/html/3rdparty/composer/autoload_psr4.php`, `vendor/composer/autoload_psr4.php`, `/var/www/html/lib/base.php`, `/var/www/html/console.php`, container reflection via `pettycash-lab-nextcloud-1`).
