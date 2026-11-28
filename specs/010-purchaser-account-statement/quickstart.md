# Quickstart: Purchaser Account Statement Redesign

**Feature**: 010-purchaser-account-statement  
**Created**: 2026-11-25  
**Scope**: Verification procedure and commands only. No implementation.

## 1. Verification Commands (per AGENTS.md §5.2)

Run on the Ubuntu host. Prefer existing scripts.

| Command | Purpose |
|---------|---------|
| `npm test` | Full frontend suite (Vitest) |
| `npm run typecheck` | TypeScript (`vue-tsc`) |
| `npm run lint` | ESLint |
| `npm run stylelint` | Stylelint |
| `npm run build` | Vite production build |
| `npm run test:e2e` | Playwright browser tests |
| `npm run check` | Frontend gates (lint + typecheck + stylelint + test) |
| `scripts/dev/phpunit <test>` | Targeted PHP test (never host PHP directly) |
| `scripts/dev/occ <args>` | Nextcloud console wrapper |
| `scripts/dev/composer <args>` | Composer wrapper |
| `scripts/dev/opcache-settle` | Settle PHP opcache after `lib/`/`appinfo/` edits |
| `scripts/dev/route-settle` | Settle route cache after `routes.php` changes |
| `scripts/dev/route-cache-clear` | Clear route cache |

`npm run check` covers frontend gates only; it does not run PHP tests.

## 2. Targeted Verification (affected-area checks)

### Backend (PHPUnit via wrapper)

```bash
# Account ownership and isolation
scripts/dev/phpunit tests/Contract/Controller/AccountControllerTest.php

# Inactive account history and active-only behavior
scripts/dev/phpunit tests/Integration/Account/AccountServiceTest.php

# List available PHP tests
scripts/dev/phpunit --list-tests
```

### Frontend (Vitest)

```bash
# Existing purchaser Accounts component tests (reference pattern)
npx vitest run tests/Frontend/Component/FinanceReview.spec.ts

# Finance ledger table (ordering pattern)
npx vitest run tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts
```

### Frontend gates

```bash
npm run check
```

### Browser acceptance (Playwright, official Google Chrome channel only)

```bash
npx playwright test --project=chrome-desktop --grep "@accounts"
npx playwright test --project=chrome-mobile --grep "@accounts"
```

Per AGENTS.md §9.1: required browser evidence must run in Chrome (`{ browserName: 'chromium', channel: 'chrome' }`). Desktop and mobile emulation both use Google Chrome.

## 3. Browser Acceptance Matrix

| Scenario | Language | Direction | Viewport | Theme |
|----------|----------|-----------|----------|-------|
| Desktop English | en | LTR | desktop | light |
| Desktop Persian | fa | RTL | desktop | dark |
| Narrow-screen English | en | LTR | 390px | light |
| Narrow-screen Persian | fa | RTL | 390px | dark |
| Multi-account navigation | en/fa | LTR/RTL | desktop | light/dark |
| Sheet-detail round trip | en/fa | LTR/RTL | desktop | light/dark |

Visual evidence stored under `artifacts/visual-review/<task-id>/<iteration>/` (excluded from Git).

### Browser state matrix (SC-010-013)

Browser acceptance enumerates every specified state, in both Persian RTL and English LTR, across desktop and narrow-screen viewports and light and dark themes:

| State category | Required states |
|---|---|
| Empty states | (a) no account at all; (b) selected account has no recorded movement; (c) active filters match no movement |
| Error states | Account list failure; statement failure; each with manual Retry and no automatic retry |
| Manual retry journeys | Retry after account-list failure; retry after statement failure; refresh failure |
| Loading states | Statement load, account switch, filter change, page change, refresh |
| Viewports/themes | Desktop and narrow-screen (390px); light and dark themes; Persian RTL and English LTR |

No new product states are invented; the exact state definitions from the specification are used.

## 4. Regression Coverage (must not regress)

- `tests/Contract/Controller/AccountControllerTest.php`
- `tests/Integration/Account/AccountServiceTest.php`
- `tests/Frontend/Component/FinanceReview.spec.ts`
- `tests/Frontend/Component/Finance/AccountLedgerTable.spec.ts`
- `tests/Frontend/Component/PurchaserFlow.spec.ts`

## 5. Lab Runtime

- Lab command: `/home/ubuntu/projects/nextcloud-lab/bin/lab pettycash <command>`
- Runtime URL: `http://localhost:8081`
- Containers: `pettycash-lab-nextcloud-1`, `pettycash-lab-db-1`

Never run host PHP/Composer/PHPUnit directly. Use wrappers only (AGENTS.md §5.3).
