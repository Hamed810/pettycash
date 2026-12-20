<?php

declare(strict_types=1);

namespace OCA\PettyCash\Controller;

use OCA\PettyCash\Application\Audit\AuditQueryService;
use OCA\PettyCash\Application\Port\CurrentUser;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Audit\AuditEvent;
use OCA\PettyCash\Domain\Evidence\Evidence;
use OCA\PettyCash\Domain\Shared\PageBounds;
use OCA\PettyCash\Infrastructure\Http\OcsErrorMapper;
use OCA\PettyCash\Infrastructure\Http\TransactionPayloadFormatter;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * T096: the revision-history and transaction-audit reads.
 *
 * Thin by direction: both actions resolve visibility and paging through
 * `AuditQueryService` and formatting through `TransactionPayloadFormatter`, so
 * this class carries no rule of its own. It exists because these two reads
 * lived on `TransactionController` only for want of a home — a write-oriented
 * controller answering history reads is how the owner-only gate survived
 * unnoticed, with reviewers answered 404 for history they were entitled to.
 *
 * The URLs are unchanged from the `transaction#*` routes this replaces; only
 * the route names move, and those are internal.
 */
class AuditController extends OCSController
{
    public function __construct(
        IRequest $request,
        private AuditQueryService $auditQueries,
        private CurrentUser $currentUser,
        private OcsErrorMapper $ocsErrorMapper,
        private TransactionPayloadFormatter $payloadFormatter
    ) {
        parent::__construct('pettycash', $request);
    }

    /**
     * List a transaction's immutable revisions, oldest first, with reconstructed
     * historical evidence membership per revision.
     */
    #[NoAdminRequired]
    public function revisions(string $transactionId): DataResponse
    {
        try {
            // Role-scoped like audit below: the owner, an in-scope reviewer,
            // finance at its stage, or an administrator. Anything else hides.
            $transaction = $this->auditQueries->visibleTransaction($this->currentUser->uid(), $transactionId);
            if ($transaction === null) {
                return $this->ocsErrorMapper->notFound('Transaction not found');
            }

            $revisions = $this->auditQueries->readRevisionsWithEvidence($transaction);
            $formatted = array_map(
                fn (array $entry): array => $this->formatRevisionWithEvidence($entry),
                $revisions
            );
            return new DataResponse($formatted);
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e, null, ['publicId' => $transactionId]);
        }
    }

    /**
     * The contract's `AuditPage` for one transaction.
     *
     * `contracts/ocs-api.yaml:581` declares this operation's `200` as an
     * `AuditPage`: `PageMeta` — `page`, `pageSize`, `total`, all `required` —
     * plus `items`. `page`/`pageSize` stay nullable in the signature because of
     * T225 (an absent query parameter coerces to `null`, and an `int` signature
     * would throw before this body runs); `PageBounds` applies the defaults.
     */
    #[NoAdminRequired]
    public function timeline(string $transactionId, ?int $page = null, ?int $pageSize = null): DataResponse
    {
        try {
            $bounds = new PageBounds($page, $pageSize);

            // Role-scoped (FR-051/FR-055): the owner, an in-scope reviewer,
            // finance at its stage, or an administrator. An out-of-scope
            // caller gets the same 404 as for a missing record, so the
            // endpoint cannot confirm a record they may not see.
            $transaction = $this->auditQueries->visibleTransaction($this->currentUser->uid(), $transactionId);
            if ($transaction === null) {
                return $this->ocsErrorMapper->notFound('Transaction not found');
            }

            $read = $this->auditQueries->readTransactionAudit($transaction, $bounds->offset, $bounds->pageSize);
            $auditEvents = $read['items'];

            // The stored audit row carries the revision's internal integer id, while the
            // contract declares `AuditEvent.revisionId` as the revision's public uuid. Resolve
            // the page against the transaction's own revisions rather than emitting the
            // surrogate key into a uuid field (FR-012-065). An event whose revision cannot be
            // resolved omits the field, which is the honest-unavailable case.
            $revisionPublicIds = [];
            foreach ($this->auditQueries->readRevisions($transaction) as $revision) {
                if ($revision->dbId !== null) {
                    $revisionPublicIds[$revision->dbId] = $revision->id();
                }
            }

            return new DataResponse(
                $bounds->pageMeta($read['total']) + [
                    'items' => array_map(
                        fn (AuditEvent $event): array => $this->formatAuditEvent($event, $revisionPublicIds),
                        $auditEvents
                    ),
                ]
            );
        } catch (\Throwable $e) {
            return $this->ocsErrorMapper->map($e, null, ['publicId' => $transactionId]);
        }
    }

    /** The contract's `Revision`, formatted by the single emitter. */
    private function formatRevision(TransactionRevision $rev): array
    {
        return $this->payloadFormatter->revision($rev);
    }

    /**
     * Format a revision with its reconstructed historical evidence membership.
     *
     * Evidence is the per-revision historical membership reconstructed server-side —
     * not the transaction's current evidence list. Each item carries its own
     * active/inactive status and deactivation metadata, with `active` reflecting the
     * state at the revision's submission time (not the current state).
     *
     * `evidence` is `null` when membership is unavailable (legacy revision without a
     * submission timestamp), `[]` when confirmed empty, and non-empty when evidence
     * existed at submission.
     *
     * @param array{revision: TransactionRevision, evidence: list<array{evidence: Evidence, activeAtSubmission: bool}>|null} $entry
     */
    private function formatRevisionWithEvidence(array $entry): array
    {
        $formatted = $this->formatRevision($entry['revision']);
        if ($entry['evidence'] === null) {
            $formatted['evidence'] = null;
            return $formatted;
        }
        $formatted['evidence'] = array_map(
            fn (array $item): array => array_merge(
                $this->payloadFormatter->evidence($item['evidence']),
                ['active' => $item['activeAtSubmission']]
            ),
            $entry['evidence']
        );
        return $formatted;
    }

    /** @param array<int, string> $revisionPublicIds */
    private function formatAuditEvent(AuditEvent $event, array $revisionPublicIds): array
    {
        $result = [
            'id' => $event->id,
            'eventType' => $event->eventType,
            'stage' => $event->stage,
            'decision' => $event->decisionId ? 'DECISION' : null,
            'explanation' => $event->explanation,
            'actor' => [
                'userId' => $event->actorUid,
                'displayName' => $event->actorName,
                'role' => $event->actorRole,
            ],
            'before' => json_decode($event->beforeJson, true),
            'after' => json_decode($event->afterJson, true),
            'occurredAt' => $event->occurredAt->format(\DateTimeInterface::ATOM),
        ];
        // FR-012-065: the immutable transaction revision this event belongs to, emitted as the
        // revision's public uuid -- never inferred from ordering or timestamps. Omitted when the
        // event carries none, or when its stored revision cannot be resolved.
        if ($event->revisionId !== null) {
            $publicRevisionId = $revisionPublicIds[$event->revisionId] ?? null;
            if ($publicRevisionId !== null) {
                $result['revisionId'] = $publicRevisionId;
            }
        }

        return $result;
    }
}
