# IMP-014-A — Native Nextcloud Administration Infrastructure

Production source candidate for the approved Feature 014, first implementation delivery (T001–T032). This is not a prototype or the completed feature. It is based on the uploaded `pettycash-main (6).zip`, including the 129-task ledger and approved visual reference at `docs/UI/014-nextcloud-admin-settings/`.

## Contents
- `source/`: complete files for the 32 changed paths (17 new, 15 modified).
- `IMP-014-A.patch`: equivalent bounded unified patch; apply either the patch or source, not both.
- `manifest.json`: exact file list and before/after SHA-256 values; reported live HEAD is not independently verified because the uploaded archive lacks Git metadata.
- `INTEGRATION.md`: complete integration and verification mission for OpenCode.
- `VERIFICATION.md`: checks actually performed in the authoring environment and outstanding checks.

## Functional scope and temporary transition
One native Nextcloud administration entry, a distinct Vue/Vite mount, platform-only settings access, seven-section responsive shell, localization, state components, keyboard focus, dirty-state guard, and authorization-aware legacy links. The six other sections and Overview remain explicitly pending until their implementation batches, with no mock records, balance totals, or fabricated history. Existing configuration and funding remain available through existing authorized surfaces during transition; `?legacy=1` is a temporary platform-admin-only configuration fallback. Existing internal admin funding/account capabilities are preserved. No new business API, monetary or workflow logic, schema change, or new dependencies. The native settings registration uses a patch-level app version bump from 1.3.1 to 1.3.2; coordinate any registration refresh on the isolated lab. No generated assets or installed dependencies shipped.

## Delivery
Extract outside the live worktree, then hand the included `INTEGRATION.md` to OpenCode. It will integrate the source into the independent Feature 014 worktree, preserving unrelated work, and run the focused acceptance tests. The owner retains final visual/functional acceptance. The package was not installed or tested on live Nextcloud here.
