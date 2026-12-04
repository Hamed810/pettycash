# Bug Fix: finance-holder-recharge-dialog-not-opening

**Slug:** `finance-holder-recharge-dialog-not-opening`  
**Feature:** `011-finance-holder-settlement`  
**Status:** Fix implemented (browser verification blocked — see report)

## Root cause

`RechargeDialog` renders `<NcDialog>` → `<NcModal>`, which `<Teleport to="body">` (node_modules/@nextcloud/vue/dist/chunks/NcModal.mjs). NcModal's `.modal-mask` paints at `z-index: 9998` (node_modules/@nextcloud/vue/dist/assets/NcModal.css:21).

The holder modal `.holder-account-modal` paints at `z-index: var(--z-index-dialog, 10000)` = **10000** (`position: fixed`, src/components/finance/HolderAccountList.vue:309). Both teleport to `body` and are siblings in the same stacking context. Since `10000 > 9998`, the holder modal — including its full-screen scrim (`.holder-account-modal__scrim`, `@click="closeModal"`) — paints **on top of** the recharge dialog.

So `beginRecharge()` did mount `RechargeDialog` (`rechargeOpen = true`, `rechargingAccount` set), but the dialog and its mask were hidden behind the holder modal, and the holder scrim intercepted every pointer event over the modal area. Hence "nothing visibly happens."

The desktop stylesheet had no rule for `.holder-account-modal__recharge-layer` (only the `width <= 680px` media query set it, at `z-index: 3000`, still below 10000, and moot because NcModal teleports to `body` bypassing the layer entirely).

## Fix

Two coordinated changes so the recharge dialog paints above the holder modal:

1. `src/components/finance/RechargeDialog.vue` — pass `container=".holder-account-modal__recharge-layer"` to `<NcDialog>`, so NcModal's mask/dialog teleport into the recharge layer instead of directly into `body` at `z-index: 9998`.

2. `src/components/finance/HolderAccountList.vue` — add a desktop rule for `.holder-account-modal__recharge-layer`:
   `position: fixed; inset: 0; z-index: calc(var(--z-index-dialog, 10000) + 1); display: flex; align-items: center; justify-content: center; pointer-events: auto;`
   This places the layer (and the NcModal content teleported into it) above the holder modal (`10001 > 10000`). Removed the conflicting `z-index: 3000` rule from the `width <= 680px` media query so the single desktop rule governs all widths.

## Files changed

- `src/components/finance/RechargeDialog.vue` — added `container` prop to `<NcDialog>`.
- `src/components/finance/HolderAccountList.vue` — added desktop stacking rule for `.holder-account-modal__recharge-layer`; removed conflicting mobile rule.

## Shared review components reused

None (presentation-only stacking fix; no financial or review component touched).

## Financial / authorization preservation

- No change to `chargeAccount()`, the recharge state machine, idempotency, version guards, unknown-result retry, or `store.cancelRecharge()`.
- No change to authorization, API contracts, or the holder/account/ledger design.
- Inactive-account restrictions unchanged.
- The `can-close`/`rechargeStatus !== 'submitting'` gating and Escape/focus restoration behavior are untouched.

## Regression tests added

`tests/Frontend/Component/Finance/RechargeDialog.spec.ts` — `finance-holder-recharge-dialog-not-opening: the recharge dialog layer mounts on Recharge and unmounts on cancel while the holder stays`:
- dialog absent initially, present (and interactive: amount step + input present) after Recharge click;
- cancel closes only the recharge dialog; account cards and the recharge button remain (holder modal intact).

## Verification actually executed

- `npx vitest run tests/Frontend/Component/Finance/RechargeDialog.spec.ts` — 16 passed.
- Full finance component suite: 85 passed across 8 files.
- `npx vue-tsc --noEmit` — clean.
- `npx eslint src tests/Frontend` — exit 0 (0 errors).
- `npx stylelint` on changed `.vue` files — clean.
- `npm run build` — `✓ built in 8.53s`.

## Browser verification (blocked)

Journeys A (open → amount → review → cancel) and B (successful confirmation → refreshed balance) require a signed-in Chrome session against the live lab (`http://localhost:8081`, `channel: 'chrome'`). The `pettycash-e2e` credentials do not authenticate against the running lab instance (sign-in remains on `/login`); the user appears pre-existing with a non-matching password or not fully provisioned in this instance. Resetting/provisioning credentials would require `occ` (restricted) and would modify lab data. No browser journey could be executed and no screenshots captured under `artifacts/visual-review/finance-holder-regression-fixes/`.

## Spec Kit status

`fixed` — implementation and unit/static verification complete. Not marked `verified` because the mandatory browser reproduction (recharge dialog visibly opening above the holder modal in Chrome) could not be executed due to the environment sign-in blocker above.
