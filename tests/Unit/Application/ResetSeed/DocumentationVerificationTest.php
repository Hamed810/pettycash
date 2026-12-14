<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use PHPUnit\Framework\TestCase;

/**
 * T043 [P] [US6] — Documentation verification test.
 *
 * Verifies the operational guide at docs/operations/reset-and-seed.md contains
 * all required sections per US6 acceptance criteria:
 * - Supported Environments
 * - Prerequisites
 * - Exact Command Syntax
 * - Destructive Operation Warnings
 * - Existing-Database-Only Policy (OD-02)
 * - Financial Zero-State Guarantees
 * - Expected Seeded Record Counts
 * - Verification Commands
 * - Failure Handling
 * - Safe Repeated Usage
 * - Evidence Cleanup Retry Procedure
 * - Operational Isolation / Quarantine
 */
final class DocumentationVerificationTest extends TestCase
{
    private const DOC_PATH = __DIR__ . '/../../../../docs/operations/reset-and-seed.md';

    public function testDocumentationFileExists(): void
    {
        $this->assertFileExists(self::DOC_PATH, 'Operational guide must exist at docs/operations/reset-and-seed.md');
    }

    public function testDocumentationContainsAllRequiredSections(): void
    {
        $content = file_get_contents(self::DOC_PATH);
        $this->assertIsString($content);

        $requiredSections = [
            '# PettyCash Development & Test Reset and Seed — Operational Guide',
            '## Supported Environments',
            '### Required Environment',
            '## Exact Command Syntax',
            '## Destructive Operation Warnings',
            '## Existing-Database-Only Policy (OD-02)',
            '### Complete Preservation Inventory',
            '## Zero-Balance Financial Baseline',
            '## Expected Seeded Record Counts',
            '## Verification Commands',
            '## Failure Handling',
            '## Safe Repeated Usage',
            '## Evidence Cleanup Retry Procedure',
            '## Operational Isolation / Quarantine',
        ];

        foreach ($requiredSections as $section) {
            $this->assertStringContainsString($section, $content,
                "Documentation must contain section: $section");
        }
    }

    public function testDocumentationMentionsNoBackupPolicy(): void
    {
        $content = file_get_contents(self::DOC_PATH);
        $this->assertIsString($content);
        $this->assertStringContainsString('no backup', strtolower($content),
            'Documentation must mention no-backup policy (OD-01)');
        $this->assertStringContainsString('not guaranteed', strtolower($content),
            'Documentation must warn that deleted data recovery is not guaranteed');
    }

    public function testDocumentationMentionsCommandSyntax(): void
    {
        $content = file_get_contents(self::DOC_PATH);
        $this->assertIsString($content);
        $this->assertStringContainsString('pettycash:reset', $content);
        $this->assertStringContainsString('pettycash:seed', $content);
        $this->assertStringContainsString('pettycash:reset-seed', $content);
    }

    public function testDocumentationMentionsEnvironmentRequirements(): void
    {
        $content = file_get_contents(self::DOC_PATH);
        $this->assertIsString($content);
        $this->assertStringContainsString('debug', strtolower($content));
        $this->assertStringContainsString('PETTYCASH_DEV_RESET_ALLOWED', $content);
    }

    public function testDocumentationMentionsAuthorizedUsersOnly(): void
    {
        $content = file_get_contents(self::DOC_PATH);
        $this->assertIsString($content);
        $this->assertStringContainsString('PETTYCASH_PURCHASER', $content);
    }
}
