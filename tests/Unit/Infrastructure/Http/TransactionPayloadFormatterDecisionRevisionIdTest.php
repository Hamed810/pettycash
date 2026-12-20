<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use OCA\PettyCash\Domain\Workflow\Decision;
use OCA\PettyCash\Domain\Workflow\WorkflowDecision;
use OCA\PettyCash\Domain\Workflow\WorkflowStage;
use OCA\PettyCash\Infrastructure\Http\TransactionPayloadFormatter;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCostCenterRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrencyRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryCurrentUser;
use OCA\PettyCash\Tests\TestDoubles\InMemoryEvidenceRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseSheetRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryExpenseTypeRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryAuditEventRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryRoleAssignmentRepository;
use OCA\PettyCash\Tests\TestDoubles\InMemoryWorkflowDecisionRepository;
use PHPUnit\Framework\TestCase;

/**
 * FR-012-064: `TransactionPayloadFormatter::decision()` projects the decision's own
 * `WorkflowDecision.revisionId` as the contract's optional `Decision.revisionId`.
 */
final class TransactionPayloadFormatterDecisionRevisionIdTest extends TestCase
{
    public function testDecisionEmitsRevisionIdFromTheDomainIdentifier(): void
    {
        $revisionId = '99999999-9999-4999-8999-999999999999';

        $decision = WorkflowDecision::create(
            'd-1',
            'tx-1',
            $revisionId,
            WorkflowStage::CostCenter,
            Decision::Approve,
            null,
            'cmd-1'
        );
        $decision->decidedAt = new DateTimeImmutable('2026-11-20 08:00:00', new DateTimeZone('UTC'));
        $decision->actorUid = 'manager-1';
        $decision->actorName = 'Reviewer';
        $decision->actorRole = 'MANAGER';
        $decision->publicId = 'd-1';

        $payload = $this->formatter()->decision($decision);

        self::assertArrayHasKey('revisionId', $payload, 'decision() must project revisionId');
        self::assertSame($revisionId, $payload['revisionId']);
        self::assertIsString($payload['revisionId']);
        self::assertSame('d-1', $payload['id']);
        self::assertSame('COST_CENTER', $payload['stage']);
        self::assertSame('APPROVE', $payload['decision']);
    }

    private function formatter(): TransactionPayloadFormatter
    {
        return new TransactionPayloadFormatter(
            new InMemoryWorkflowDecisionRepository(),
            new InMemoryEvidenceRepository(),
            new InMemoryCostCenterRepository(),
            new InMemoryCurrencyRepository(),
            new InMemoryRoleAssignmentRepository(),
            new InMemoryExpenseSheetRepository(),
            new InMemoryCurrentUser('purchaser-1'),
            new InMemoryExpenseTypeRepository(),
            new InMemoryAuditEventRepository()
        );
    }
}
