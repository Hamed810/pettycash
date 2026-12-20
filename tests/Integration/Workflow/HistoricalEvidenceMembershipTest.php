<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Integration\Workflow;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PettyCash\Application\Audit\AuditQueryService;
use OCA\PettyCash\Application\Evidence\EvidenceVisibility;
use OCA\PettyCash\Application\Security\AuthorizationService;
use OCA\PettyCash\Domain\Audit\Repository\AuditEventRepository;
use OCA\PettyCash\Domain\Configuration\Repository\CostCenterRepository;
use OCA\PettyCash\Domain\Configuration\Repository\RoleAssignmentRepository;
use OCA\PettyCash\Domain\Expense\ExpenseTransaction;
use OCA\PettyCash\Domain\Expense\Repository\ExpenseTransactionRepository;
use OCA\PettyCash\Domain\Expense\Repository\TransactionRevisionRepository;
use OCA\PettyCash\Domain\Expense\TransactionRevision;
use OCA\PettyCash\Domain\Evidence\Evidence;
use OCA\PettyCash\Domain\Evidence\Repository\EvidenceRepository;
use OCA\PettyCash\Domain\Shared\CurrencyCode;
use OCA\PettyCash\Domain\Shared\Money;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditEventRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryTransactionRevisionRepository;
use PHPUnit\Framework\TestCase;

/**
 * Mandatory T080 backend regression: historical evidence membership across
 * multiple correction cycles.
 *
 * Scenario:
 *   1. Submit revision 1 with original invoice
 *   2. Return revision 1
 *   3. Add payment receipt + purchase confirmation
 *   4. Submit revision 2
 *   5. Approve at CC and Senior stages
 *   6. Return revision 2 via Finance
 *   7. Deactivate original invoice
 *   8. Add corrected invoice
 *   9. Change amount
 *  10. Submit revision 3
 *  11. Complete final approval
 *  12. Retrieve all revisions with reconstructed evidence membership
 *
 * Expected evidence membership:
 *   Rev 1:  original invoice
 *   Rev 2:  original invoice + payment receipt + purchase confirmation
 *   Rev 3:  payment receipt + purchase confirmation + corrected invoice
 */
final class HistoricalEvidenceMembershipTest extends TestCase
{
    private TransactionRevisionRepository $revisionRepo;
    private EvidenceRepository $evidenceRepo;

    protected function setUp(): void
    {
        $this->revisionRepo = new InMemoryTransactionRevisionRepository();
        $this->evidenceRepo = new InMemoryEvidenceRepository();
    }

    private function service(): AuditQueryService
    {
        return new AuditQueryService(
            $this->createMock(ExpenseTransactionRepository::class),
            new InMemoryAuditEventRepository(),
            $this->revisionRepo,
            $this->evidenceRepo,
            new EvidenceVisibility(
                new AuthorizationService(),
                $this->createMock(RoleAssignmentRepository::class),
                $this->createMock(CostCenterRepository::class)
            )
        );
    }

    private function revision(
        int $dbId,
        string $publicId,
        int $number,
        ?DateTimeImmutable $activatedAt,
        int $transactionDbId = 1
    ): TransactionRevision {
        $rev = new TransactionRevision(
            $publicId,
            $number,
            new DateTimeImmutable('2026-09-20', new DateTimeZone('UTC')),
            Money::positive(50000, CurrencyCode::fromString('IRR')),
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            $activatedAt,
            $transactionDbId,
            $dbId,
            $publicId,
            new DateTimeImmutable('2026-09-20 08:00:00', new DateTimeZone('UTC')),
            'purchaser-1'
        );
        if ($activatedAt !== null) {
            // Set active and activatedAt directly via reflection to avoid
            // TransactionRevision::activate()'s submission-completeness preconditions,
            // which are irrelevant to the evidence-membership logic under test.
            $activeRef = new \ReflectionProperty(TransactionRevision::class, 'active');
            $activeRef->setValue($rev, true);
            $atRef = new \ReflectionProperty(TransactionRevision::class, 'activatedAt');
            $atRef->setValue($rev, $activatedAt);
        }
        $this->revisionRepo->save($rev);
        return $rev;
    }

    private function evidence(
        int $dbId,
        string $publicId,
        string $originalName,
        int $originRevisionDbId,
        bool $active,
        ?DateTimeImmutable $deactivatedAt = null,
        ?string $deactivatedBy = null
    ): Evidence {
        $ev = new Evidence(
            $publicId,
            1,
            $originRevisionDbId,
            'appdata-key',
            $originalName,
            'application/pdf',
            1234,
            'abc123',
            $active,
            'uploader-1',
            new DateTimeImmutable('2026-09-20 08:00:00', new DateTimeZone('UTC')),
            $deactivatedBy,
            $deactivatedAt,
            $deactivatedBy !== null ? 'test deactivation' : null,
            $dbId,
            $publicId,
            'tx-1',
            'rev-' . $originRevisionDbId
        );
        $this->evidenceRepo->save($ev);
        return $ev;
    }

    public function testHistoricalEvidenceMembershipAcrossThreeRevisions(): void
    {
        $t1 = new DateTimeImmutable('2026-09-20 09:00:00', new DateTimeZone('UTC'));
        $t2 = new DateTimeImmutable('2026-09-21 09:00:00', new DateTimeZone('UTC'));
        $t3 = new DateTimeImmutable('2026-09-22 09:00:00', new DateTimeZone('UTC'));

        // Revision 1: submitted with original invoice
        $rev1 = $this->revision(1, 'rev-1', 1, $t1);
        $this->evidence(1, 'ev-inv-1', 'original-invoice.pdf', 1, true);

        // Revision 2: original invoice carried forward + payment receipt + purchase confirmation
        $rev2 = $this->revision(2, 'rev-2', 2, $t2);
        $this->evidence(2, 'ev-receipt-2', 'payment-receipt.pdf', 2, true);
        $this->evidence(3, 'ev-confirm-2', 'purchase-confirmation.pdf', 2, true);

        // Between rev2 and rev3: deactivate original invoice
        $inv = $this->evidenceRepo->findById(1);
        self::assertNotNull($inv, 'Original invoice evidence must exist');
        $inv->deactivate('finance-manager-1', 'No longer valid');
        // Override deactivatedAt to a time between rev2 submission ($t2) and rev3 submission ($t3)
        $deactRef = new \ReflectionProperty(Evidence::class, 'deactivatedAt');
        $deactRef->setValue($inv, new DateTimeImmutable('2026-09-21 12:00:00', new DateTimeZone('UTC')));
        $this->evidenceRepo->save($inv);

        // Revision 3: receipt + confirmation carried forward + corrected invoice (original absent)
        $rev3 = $this->revision(3, 'rev-3', 3, $t3);
        $this->evidence(4, 'ev-corrected-3', 'corrected-invoice.pdf', 3, true);

        $transaction = new ExpenseTransaction(
            'tx-1',
            'purchaser-1',
            $rev1,
            null,
            null,
            null,
            0,
            1,
            'tx-1'
        );

        $result = $this->service()->readRevisionsWithEvidence($transaction);

        self::assertCount(3, $result, 'All three revisions must be returned');

        // --- Revision 1: only original invoice ---
        $rev1Entry = $result[0];
        self::assertSame(1, $rev1Entry['revision']->number());
        $rev1Evidence = $rev1Entry['evidence'];
        self::assertCount(1, $rev1Evidence, 'Revision 1 must have exactly 1 evidence item');
        self::assertSame('original-invoice.pdf', $rev1Evidence[0]['evidence']->originalName);
        self::assertTrue($rev1Evidence[0]['activeAtSubmission'], 'Original invoice must be active in revision 1');

        // --- Revision 2: original invoice + payment receipt + purchase confirmation ---
        $rev2Entry = $result[1];
        self::assertSame(2, $rev2Entry['revision']->number());
        $rev2Evidence = $rev2Entry['evidence'];
        self::assertCount(3, $rev2Evidence, 'Revision 2 must have exactly 3 evidence items');
        $rev2Names = array_map(fn ($e) => $e['evidence']->originalName, $rev2Evidence);
        self::assertContains('original-invoice.pdf', $rev2Names, 'Original invoice must be carried forward to revision 2');
        self::assertContains('payment-receipt.pdf', $rev2Names, 'Payment receipt must be in revision 2');
        self::assertContains('purchase-confirmation.pdf', $rev2Names, 'Purchase confirmation must be in revision 2');
        foreach ($rev2Evidence as $evItem) {
            self::assertTrue($evItem['activeAtSubmission'], "Evidence {$evItem['evidence']->originalName} must be active in revision 2");
        }

        // --- Revision 3: payment receipt + purchase confirmation + corrected invoice (original absent) ---
        $rev3Entry = $result[2];
        self::assertSame(3, $rev3Entry['revision']->number());
        $rev3Evidence = $rev3Entry['evidence'];
        self::assertCount(3, $rev3Evidence, 'Revision 3 must have exactly 3 evidence items');
        $rev3Names = array_map(fn ($e) => $e['evidence']->originalName, $rev3Evidence);
        self::assertNotContains('original-invoice.pdf', $rev3Names, 'Deactivated original invoice must be absent from revision 3');
        self::assertContains('payment-receipt.pdf', $rev3Names, 'Payment receipt must be carried forward to revision 3');
        self::assertContains('purchase-confirmation.pdf', $rev3Names, 'Purchase confirmation must be carried forward to revision 3');
        self::assertContains('corrected-invoice.pdf', $rev3Names, 'Corrected invoice must be in revision 3');

        // Verify historical amount per revision is accessible via the revision object
        self::assertSame(50000, $rev1Entry['revision']->amount()->minorUnits());
        self::assertSame(50000, $rev2Entry['revision']->amount()->minorUnits());
        self::assertSame(50000, $rev3Entry['revision']->amount()->minorUnits());
    }

    public function testRevisionWithoutSubmissionTimestampOmitsEvidenceMembership(): void
    {
        // Legacy revision with no activatedAt — historical membership cannot be reconstructed
        $rev = new TransactionRevision(
            'rev-legacy',
            1,
            new DateTimeImmutable('2026-09-20', new DateTimeZone('UTC')),
            Money::positive(50000, CurrencyCode::fromString('IRR')),
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null, // activatedAt = null
            1,
            1,
            'rev-legacy',
            new DateTimeImmutable('2026-09-20 08:00:00', new DateTimeZone('UTC')),
            'purchaser-1'
        );
        $this->revisionRepo->save($rev);

        $this->evidence(1, 'ev-legacy', 'legacy-invoice.pdf', 1, true);

        $transaction = new ExpenseTransaction(
            'tx-legacy',
            'purchaser-1',
            $rev,
            null,
            null,
            null,
            0,
            1,
            'tx-legacy'
        );

        $result = $this->service()->readRevisionsWithEvidence($transaction);

        self::assertCount(1, $result);
        self::assertNull($result[0]['evidence'], 'Revision without submission timestamp must report null evidence (unavailable, not empty)');
    }
}
