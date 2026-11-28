<?php

declare(strict_types=1);

namespace OCA\PettyCash\Infrastructure\Persistence\Account;

use OCA\PettyCash\Application\Account\AccountSheetRead;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Purchaser-scoped batched sheet read over the existing revision → transaction →
 * sheet chain, with `s.owner_uid = viewerUid` enforced in SQL.
 *
 * One parameterized `IN` query resolves all requested revisions in a single
 * round trip; no per-movement query, no N+1, no full-history load.
 */
final readonly class DbAccountSheetRead implements AccountSheetRead
{
    public function __construct(private IDBConnection $connection) {}

    /**
     * The authorized Cost Sheet behind each consumption movement's revision.
     *
     * INNER JOINs mean a revision whose chain is broken, or whose sheet is not
     * owned by `$viewerUid`, is simply absent from the map — the caller cannot
     * distinguish the two cases, which is the G-SHEET requirement.
     *
     * @param list<string> $sourceRevisionPublicIds
     * @return array<string, array{sheetId: string, sheetReference: string, sheetTitle: string}> keyed by revision public UUID
     */
    public function contextsFor(string $viewerUid, array $sourceRevisionPublicIds): array
    {
        $sourceRevisionPublicIds = array_values(array_unique(array_filter(
            $sourceRevisionPublicIds,
            static fn (?string $id): bool => $id !== null && trim($id) !== ''
        )));

        if ($sourceRevisionPublicIds === []) {
            return [];
        }

        $qb = $this->connection->getQueryBuilder();
        $qb->selectAlias('r.public_id', 'revision_public_id')
            ->selectAlias('s.public_id', 'sheet_public_id')
            ->selectAlias('s.title', 'sheet_title')
            ->from('pettycash_transaction_revisions', 'r')
            ->join(
                'r',
                'pettycash_transactions',
                't',
                $qb->expr()->eq('r.transaction_id', 't.id')
            )
            ->join(
                't',
                'pettycash_sheets',
                's',
                $qb->expr()->eq('t.sheet_id', 's.id')
            )
            ->where($qb->expr()->eq('s.owner_uid', $qb->createNamedParameter($viewerUid)))
            ->andWhere($qb->expr()->in(
                'r.public_id',
                $qb->createNamedParameter($sourceRevisionPublicIds, IQueryBuilder::PARAM_STR_ARRAY)
            ));

        $contexts = [];
        foreach ($qb->executeQuery()->fetchAllAssociative() as $row) {
            $sheetPublicId = (string) $row['sheet_public_id'];
            $contexts[(string) $row['revision_public_id']] = [
                'sheetId' => $sheetPublicId,
                'sheetReference' => $sheetPublicId,
                'sheetTitle' => (string) $row['sheet_title'],
            ];
        }

        return $contexts;
    }
}
