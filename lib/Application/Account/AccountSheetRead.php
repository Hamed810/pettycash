<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\Account;

/**
 * Purchaser-scoped batched sheet read: resolves the Cost Sheet behind each
 * consumption movement's revision in one bounded query.
 *
 * The chain is `movement.source_revision_id` → revision → transaction → sheet.
 * Sheet visibility is enforced by the caller's own `user_uid`: a sheet the
 * purchaser is not authorized to view is absent from the map, and the purchaser
 * cannot tell an unauthorized sheet from an unresolvable one.
 *
 * Empty input returns an empty map without issuing a query.
 */
interface AccountSheetRead
{
    /**
     * The Cost Sheet behind each consumption movement's revision, in one batched read.
     *
     * Keys are revision public UUIDs; values contain only the authorized sheet's
     * `sheetId`, `sheetReference`, and `sheetTitle`. A revision whose chain is
     * broken or whose sheet is not authorized to this viewer is absent.
     *
     * @param list<string> $sourceRevisionPublicIds
     * @return array<string, array{sheetId: string, sheetReference: string, sheetTitle: string}> keyed by revision public UUID
     */
    public function contextsFor(string $viewerUid, array $sourceRevisionPublicIds): array;
}
