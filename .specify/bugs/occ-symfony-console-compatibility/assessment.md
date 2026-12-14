# Bug Assessment: occ-symfony-console-compatibility — OCC `Application::add()` undefined

- **Slug**: occ-symfony-console-compatibility
- **Created**: 2026-12-14
- **Source**: `/speckit.bug-assess` mission; Feature `013-dev-reset-seed` (independent of the verified `console-command-inheritance` defect)
- **Verdict**: valid
- **Severity**: high

## Report

`occ` fails during Nextcloud core command registration with a fatal error before any Pettycash command runs:

```
Error: Call to undefined method Symfony\Component\Console\Application::add() in /var/www/html/core/register_command.php:116
Stack trace:
#0 /var/www/html/lib/private/Console/Application.php(84): require_once()
#1 /var/www/html/console.php(86): OC\Console\Application->loadCommands(Object(Symfony\Component\Console\Input\ArgvInput), Object(Symfony\Component\Console\Output\ConsoleOutput))
#2 /var/www/html/occ(33): require_once('/var/www/html/occ')
#3 {main}
```

Reproduced non-destructively via `scripts/dev/occ list` (and `scripts/dev/occ --version` hits the same bootstrap failure). No database mutation, container rebuild, or dependency installation was performed.

## Symptom

Invoking any `occ` subcommand aborts in `core/register_command.php:116` where Nextcloud core calls `$application->add($command)`. The `Symfony\Component\Console\Application` instance that is loaded has no `add()` method, so command registration (including Pettycash's `pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed`) never completes.

## Actual loaded class (verified by reflection during the real `occ` bootstrap)

Requiring `/var/www/html/lib/base.php` (what `console.php` requires) and reflecting `Symfony\Component\Console\Application`:

- **File:** `/var/www/html/custom_apps/pettycash/vendor/symfony/console/Application.php` (Pettycash's own vendor tree)
- **Version:** `symfony/console v8.1.7` (per `vendor/composer/installed.json`)
- **`hasMethod('add')`:** `false`
- **`hasMethod('addCommands')`:** `true`

## Expected compatible version

Nextcloud bundles its own Symfony Console in `/var/www/html/3rdparty/symfony/console/Application.php`, which provides `public function add(Command $command)` at line 555. That is the `Application::add()` Nextcloud core's `register_command.php:116` expects. Nextcloud version: 34 (per AGENTS.md and `appinfo/info.xml` `<nextcloud min-version="34"/>`).

## Verified autoload conflict (root cause)

Nextcloud root has **no `vendor/` directory**; it vendors Symfony Console in `3rdparty/symfony/console/` (has `add()`). Pettycash vendors its own dependencies in `custom_apps/pettycash/vendor/`, including `symfony/console v8.1.7` (no `add()`).

During the `occ` bootstrap, multiple `Composer\Autoload\ClassLoader` instances are registered (indices #0–#16) before `NextcloudLabCoreAutoload` (#17). Composer ClassLoader is first-wins. Pettycash's ClassLoader maps `Symfony\Component\Console\` → `custom_apps/pettycash/vendor/symfony/console` (v8.1.7) and wins over Nextcloud's bundled copy. Reflection confirms the class actually loaded at runtime is Pettycash's v8.1.7 (`/var/www/html/custom_apps/pettycash/vendor/symfony/console/Application.php`), not Nextcloud's bundled `3rdparty/symfony/console/Application.php`.

## Does Pettycash's Composer setup cause the conflict?

**Yes.** `symfony/console v8.1.7` is **not** a direct dependency of Pettycash (`composer.json` `require`/`require-dev` do not list it). It is installed as a **transitive dev dependency**: `vimeo/psalm 6.18.0` (require-dev) → `symfony/console ^6.0 || ^7.0 || ^8.0`, resolved to v8.1.7. Because dev dependencies are installed into Pettycash's `vendor/`, Pettycash's `vendor/autoload.php` registers a ClassLoader that makes v8.1.7's `Application` (no `add()`) available and, by registration order, shadow Nextcloud's bundled Symfony Console (which has `add()`). Pettycash's Composer installation and autoload initialization are therefore the cause of the runtime conflict.

Pettycash does not need `symfony/console` at runtime: its command classes extend `Symfony\Component\Console\Command\Command`, which Nextcloud provides at runtime through its bundled Symfony Console. `symfony/console` is only required by `psalm` (a static-analysis dev tool).

## Minimal proposed correction

Prevent `symfony/console` from being installed into (and autoloaded from) Pettycash's runtime vendor so Nextcloud's bundled Symfony Console (`3rdparty/symfony/console/Application.php`, with `add()`) is the `Application` that loads. Concretely: install Pettycash runtime dependencies without dev (`composer install --no-dev`), or otherwise exclude `symfony/console` from Pettycash's runtime vendor/autoloading.

This preserves:
- Application compatibility: Pettycash's command classes resolve `Symfony\Component\Console\Command\Command` from Nextcloud's bundled Symfony Console at runtime.
- Nextcloud core integrity: no change to `core/register_command.php` or any Nextcloud core file; Nextcloud's own bundled `Application::add()` is used as designed.

No application code, Composer constraints, lock files, vendor files, Nextcloud core, container configuration, or feature task markers were modified as part of this assessment (assessment only). The proposed correction requires a separate authorization and implementation step.

## Required regression tests

- `scripts/dev/occ list` (and `scripts/dev/occ --version`) must bootstrap without the `Application::add()` fatal error.
- `scripts/dev/occ pettycash:reset`, `pettycash:seed`, `pettycash:reset-seed` must be recognized commands (ties to the already-fixed `console-command-inheritance` defect).
- Reflection check: `Symfony\Component\Console\Application` must resolve to `/var/www/html/3rdparty/symfony/console/Application.php` (has `add()`), not to Pettycash's `vendor/symfony/console/Application.php`.
- Existing suites: `scripts/dev/phpunit` (84 unit tests / 260 assertions) and `scripts/dev/phpunit --testsuite integration` (18 integration tests / 54 assertions) must still pass.

## Code intelligence path

Source = verified paths (`/var/www/html/core/register_command.php:116`, `/var/www/html/lib/private/Console/Application.php:84`, `/var/www/html/console.php:86`, `/var/www/html/occ:33`, `/var/www/html/custom_apps/pettycash/vendor/symfony/console/Application.php`, `/var/www/html/3rdparty/symfony/console/Application.php`, `/var/www/html/custom_apps/pettycash/vendor/composer/installed.json`, `/var/www/html/custom_apps/pettycash/composer.json`, `/var/www/html/custom_apps/pettycash/composer.lock`). Reflection executed via `lib/base.php` bootstrap inside the running `pettycash-lab-nextcloud-1` container using `scripts/dev/in-container php`. CGC = not needed; Serena = not needed; Context7 = not needed.
