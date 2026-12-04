# Bug Assessment: finance-holder-recharge-dialog-not-opening

**Slug:** `finance-holder-recharge-dialog-not-opening`  
**Feature:** `011-finance-holder-settlement`  
**Affected tasks:** T035 (Existing recharge behavior), T043 (Recharge regression)  
**Status:** Confirmed defect

## Observed Behavior

1. Open Finance Holders.
2. Select Demo Holder 01.
3. Select the active IRR account.
4. Click Recharge.
5. Nothing visibly happens — no recharge dialog appears.

## Expected Behavior

Clicking Recharge on an active account opens the existing recharge dialog immediately, above the holder modal, with holder/account/currency/balance shown and the amount input focused. Cancel closes only the recharge dialog and leaves the holder modal and ledger available.

## Root Cause

`src/components/finance/HolderAccountList.vue` renders `RechargeDialog` inside `.holder-account-modal__recharge-layer`, a sibling of `.holder-account-modal` within the shared `<Teleport to="body">`.

`RechargeDialog.vue` uses `<NcDialog>` → `<NcModal>`, which `<Teleport to="body">` (NcModal.mjs:240). NcModal's `.modal-mask` is painted at `z-index: 9998` (node_modules/@nextcloud/vue/dist/assets/NcModal.css:21).

The holder modal `.holder-account-modal` is painted at `z-index: var(--z-index-dialog, 10000)` = **10000** (HolderAccountList.vue:309), `position: fixed`.

Both the holder modal and NcModal's mask are direct children of `body` (same stacking context). Since `10000 > 9998`, the holder modal — including its full-screen scrim (`.holder-account-modal__scrim`, `@click="closeModal"`) — paints **on top of** the recharge dialog. The recharge dialog mounts (`rechargeOpen = true`, `rechargingAccount` set) but is hidden behind the holder modal, and the holder scrim intercepts all pointer events over the modal area. Hence "nothing visibly happens."

The desktop stylesheet has **no rule** for `.holder-account-modal__recharge-layer` (only the `width <= 680px` media query sets it, at `z-index: 3000`, which is still below 10000 and moot because NcModal teleports to `body` bypassing the layer entirely).

## Investigation Targets Ruled Out

- Not a conditional-mounting problem: `beginRecharge()` sets `rechargingAccount` and `rechargeOpen = true`, so `RechargeDialog` mounts.
- Not an `open` initial-state problem: `rechargeOpen` starts `false` and is flipped to `true` on click.
- Not a frontend exception: the store's `startRecharge()` runs and the dialog mounts; the failure is purely visual/stacking.
- Not a financial-semantics problem: `chargeAccount()` and the recharge state machine are untouched.

## Affected Dismissal Mechanisms

All RechargeDialog dismissal (close button, Escape, `close()` → `update:open(false)`) operates on the hidden dialog; none is visible to the user.

## Safety Boundaries

The fix is confined to presentation/stacking:

- `src/components/finance/RechargeDialog.vue` — teleport target of `NcDialog`.
- `src/components/finance/HolderAccountList.vue` — desktop stacking rule for `.holder-account-modal__recharge-layer`.

No changes to:
- Financial recharge implementation, store state machine, idempotency, version guards, unknown-result retry.
- Authorization, API contracts, or the holder/account/ledger design.
- `NcDialog`/`NcModal` library code.
- Unrelated screens.

## Verification Gap

Previous automated tests mount `HolderAccountList` with a mocked `NcDialog` that renders in place (no real teleport/stacking), so they assert the dialog content exists but cannot detect that it is painted behind the holder modal in a real browser. The product owner observed the failure via normal pointer interaction in Chrome.

## Code Intelligence Path

Source-verified: `HolderAccountList.vue` (template + scoped style), `RechargeDialog.vue` (NcDialog usage), `NcModal.mjs` (Teleport to body), `NcModal.css` (`.modal-mask z-index: 9998`), `HolderAccountList.vue` scoped style (`.holder-account-modal z-index: var(--z-index-dialog, 10000)`; `.holder-account-modal__recharge-layer` only styled inside `width <= 680px`).
