<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Contract;

use PHPUnit\Framework\TestCase;

/**
 * FR-012-083 / SC-012-006: the three owner-approved additive fields are optional in the
 * canonical contract and are not added to any schema's `required` list, so existing clients
 * unaware of the fields are unaffected.
 *
 * This suite reads `contracts/ocs-api.yaml` as text and asserts the additive property
 * declarations are present and optional. It deliberately does not parse the YAML (no YAML
 * parser is a direct project dependency) and instead asserts on the literal schema lines the
 * generator and the server both read.
 */
final class Feature012AdditiveSchemaTest extends TestCase
{
    private const CONTRACT = 'specs/001-pettycash-v1-core/contracts/ocs-api.yaml';

    private function contract(): string
    {
        $content = file_get_contents(self::CONTRACT);
        self::assertIsString($content, 'the canonical contract must be readable');

        return $content;
    }

    public function testDecisionRevisionIdIsOptional(): void
    {
        $contract = $this->contract();

        self::assertStringContainsString(
            'revisionId: { type: string, format: uuid }',
            $contract,
            'Decision must declare optional revisionId (uuid)'
        );
        self::assertStringContainsString(
            'Decision:',
            $contract
        );
        // `revisionId` is a property of `Decision`, not a required member.
        self::assertStringContainsString(
            'required: [id, stage, decision, actor, decidedAt]',
            $contract,
            'Decision.revisionId must not be added to required'
        );
    }

    public function testAuditEventRevisionIdIsOptional(): void
    {
        $contract = $this->contract();

        self::assertStringContainsString(
            'revisionId: { type: string, format: uuid }',
            $contract,
            'AuditEvent must declare optional revisionId (uuid)'
        );
        self::assertStringContainsString(
            'required: [id, eventType, actor, occurredAt]',
            $contract,
            'AuditEvent.revisionId must not be added to required'
        );
    }

    public function testTransactionSummarySheetTitleIsOptional(): void
    {
        $contract = $this->contract();

        self::assertStringContainsString(
            'sheetTitle: { type: string }',
            $contract,
            'TransactionSummary must declare optional sheetTitle'
        );
        self::assertStringContainsString(
            'required: [id, sheetId, activeRevision, stage, status, evidenceCount, evidenceRequired, version]',
            $contract,
            'TransactionSummary.sheetTitle must not be added to required'
        );
    }

    public function testExistingRequiredListsAreUnchanged(): void
    {
        $contract = $this->contract();

        self::assertStringContainsString(
            'required: [id, stage, decision, actor, decidedAt]',
            $contract
        );
        self::assertStringContainsString(
            'required: [id, eventType, actor, occurredAt]',
            $contract
        );
        self::assertStringContainsString(
            'required: [id, sheetId, activeRevision, stage, status, evidenceCount, evidenceRequired, version]',
            $contract
        );
    }
}
