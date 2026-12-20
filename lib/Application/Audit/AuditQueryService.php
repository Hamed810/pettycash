<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\Audit;

use OCA\PettyCash\Application\Evidence\EvidenceVisibility;
use OCA\PettyCash\Application\Port\CurrentUser;
use OCA\PettyCash\Domain\Audit\Repository\AuditEventRepository;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Expense\Repository\TransactionRevisionRepository;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Evidence\Repository\EvidenceRepository;
use OCA\PettyCash\Domain\Evidence\Evidence;

/**
 * Role-scoped reads over one transaction's history (FR-051, FR-055, FR-056).
 *
 * Formal audit follows transaction visibility: the owner, an in-scope reviewer,
 * finance at its stage, and an administrator may read a transaction's audit and
 * revisions; anyone outside that scope gets nothing (the caller answers 404, so
 * the endpoint cannot confirm a record the caller may not see).
 *
 * ## Why the visibility predicate lives elsewhere
 *
 * The rule is `EvidenceVisibility::mayRead()`, and it is reused rather than
 * restated here on purpose: FR-060 keys evidence off transaction visibility and
 * FR-051/FR-055 key audit off the same rule, so "may I see this receipt" and
 * "may I see this history" cannot drift apart. A second copy would be a second
 * definition of a security rule, where a divergence is a disclosure bug rather
 * than a cosmetic one — which is exactly what `EvidenceVisibility`'s own
 * docblock forbids. The dependency direction (audit queries read the shared
 * transaction-visibility rule) is deliberate and stated, not incidental.
 *
 * ## What this deliberately does not own
 *
 * Configuration audit keeps its own scope (`ReportScope` /
 * `ChargedAccountScope`: administrators see all, finance see charged accounts,
 * managers see assigned cost centres) and is read through the report and export
 * paths, not here. Folding it into this service would duplicate that rule.
 */
final readonly class AuditQueryService
{
    public function __construct(
        private ExpenseTransactionRepository $transactions,
        private AuditEventRepository $audit,
        private TransactionRevisionRepository $revisions,
        private EvidenceRepository $evidence,
        private EvidenceVisibility $visibility,
    ) {}

    /**
     * Whether the actor may read this transaction's history.
     */
    public function mayRead(string $actorUid, ExpenseTransaction $transaction): bool
    {
        return $this->visibility->mayRead($actorUid, $transaction);
    }

    /**
     * The transaction when the actor may read its history, or null when the
     * transaction does not exist or the actor is outside its scope.
     *
     * Null covers both cases on purpose: distinguishing them would let a caller
     * without scope confirm that a record exists.
     */
    public function visibleTransaction(string $actorUid, string $transactionPublicId): ?ExpenseTransaction
    {
        $transaction = $this->transactions->findByPublicId($transactionPublicId);
        if ($transaction === null || !$this->mayRead($actorUid, $transaction)) {
            return null;
        }

        return $transaction;
    }

    /**
     * One page of the transaction's audit events, newest scope-read first.
     *
     * @return array{total: int, items: list<object>}
     */
    public function readTransactionAudit(ExpenseTransaction $transaction, int $offset, int $pageSize): array
    {
        $dbId = $transaction->dbId ?? 0;

        return [
            'total' => $this->audit->countByTransactionId($dbId),
            'items' => $this->audit->findByTransactionId($dbId, $offset, $pageSize),
        ];
    }

    /**
     * The transaction's immutable revisions, in stored order.
     *
     * @return list<TransactionRevision>
     */
    public function readRevisions(ExpenseTransaction $transaction): array
    {
        return $this->revisions->findByTransactionId($transaction->dbId ?? 0);
    }

    /**
     * Reconstruct the evidence membership of each submitted revision.
     *
     * For revision N, evidence is included when:
     *   - It was uploaded against revision N or an earlier revision (originRevisionId maps to a
     *     revision with number <= N's number), AND
     *   - It was not deactivated before revision N's submission time (activatedAt).
     *
     * Evidence deactivated after revision N's submission is included but marked inactive.
     * Evidence deactivated before revision N's submission is excluded.
     * Evidence uploaded against a later revision is excluded.
     *
     * Revisions without a recoverable submission timestamp (activatedAt === null) report
     * evidence membership as null (unavailable), not [] (empty).
     *
     * @return array{revision: TransactionRevision, evidence: list<array{evidence: Evidence, activeAtSubmission: bool}>|null}
     *   One entry per revision, oldest first. `activeAtSubmission` records whether the evidence
     *   was active at that revision's submission time (distinct from its current active state).
     *   `null` evidence = membership unavailable (cannot be reliably reconstructed). `[]`
     *   evidence = confirmed absence of evidence. Non-empty = confirmed historical membership.
     *   Evidence is the reconstructed historical membership for that revision, not the
     *   transaction's current evidence list.
     */
    public function readRevisionsWithEvidence(ExpenseTransaction $transaction): array
    {
        $dbId = $transaction->dbId ?? 0;
        $revisions = $this->revisions->findByTransactionId($dbId);

        if ($revisions === []) {
            return [];
        }

        $revisionByDbId = [];
        foreach ($revisions as $revision) {
            if ($revision->dbId !== null) {
                $revisionByDbId[$revision->dbId] = $revision;
            }
        }

        $allEvidence = $this->evidence->findByTransactionId($dbId);

        $result = [];
        foreach ($revisions as $revision) {
            $revisionDbId = $revision->dbId;

            // No recoverable submission timestamp — historical membership cannot be
            // reliably reconstructed; report null (unavailable), not [] (empty).
            if ($revisionDbId === null || $revision->activatedAt === null) {
                $result[] = ['revision' => $revision, 'evidence' => null];
                continue;
            }

            $submissionTime = $revision->activatedAt;
            $revisionNumber = $revision->number();
            $membership = [];

            foreach ($allEvidence as $ev) {
                $originRevision = $revisionByDbId[$ev->originRevisionId] ?? null;

                // Evidence uploaded against a later revision was not available at this
                // revision's submission.
                if ($originRevision !== null && $originRevision->number() > $revisionNumber) {
                    continue;
                }

                // Dangling origin reference — cannot establish membership; exclude.
                if ($originRevision === null) {
                    continue;
                }

                $wasActiveAtSubmission = $ev->active
                    || ($ev->deactivatedAt !== null && $ev->deactivatedAt >= $submissionTime);

                if (!$wasActiveAtSubmission) {
                    // Deactivated before this revision's submission — exclude.
                    continue;
                }

                $membership[] = ['evidence' => $ev, 'activeAtSubmission' => $wasActiveAtSubmission];
            }

            $result[] = ['revision' => $revision, 'evidence' => $membership];
        }

        return $result;
    }
}
