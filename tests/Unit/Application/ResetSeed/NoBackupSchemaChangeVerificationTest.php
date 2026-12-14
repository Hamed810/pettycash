<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\ResetSeed;

use OCA\PettyCash\Application\ResetSeed\ResetSeedService;
use OCA\PettyCash\Application\ResetSeed\ResetSeedServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * T039 [P] [US5] — Add no-backup/schema-change verification.
 *
 * Verifies that reset/seed operations do not create backup files or modify
 * the database schema. These checks are performed at the application level:
 * no backup-related code paths exist in ResetSeedService, and no DDL
 * statements are issued against the database.
 */
final class NoBackupSchemaChangeVerificationTest extends TestCase
{
    public function testNoBackupCodePathsInResetSeedService(): void
    {
        $reflection = new \ReflectionClass(ResetSeedService::class);
        $methods = $reflection->getMethods(\ReflectionMethod::IS_PUBLIC);

        foreach ($methods as $method) {
            $source = file_get_contents($reflection->getFileName());
            $lines = explode("\n", $source);
            $methodLines = array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);
            $methodSource = implode("\n", $methodLines);

            $this->assertStringNotContainsString('backup', strtolower($methodSource),
                'Method ' . $method->getName() . ' contains backup reference');
            $this->assertStringNotContainsString('ALTER TABLE', $methodSource,
                'Method ' . $method->getName() . ' contains ALTER TABLE');
            $this->assertStringNotContainsString('CREATE TABLE', strtoupper($methodSource),
                'Method ' . $method->getName() . ' contains CREATE TABLE');
            $this->assertStringNotContainsString('DROP TABLE', strtoupper($methodSource),
                'Method ' . $method->getName() . ' contains DROP TABLE');
        }
    }

    public function testResetSeedServiceOnlyUsesDMLStatements(): void
    {
        $reflection = new \ReflectionClass(ResetSeedService::class);
        $source = file_get_contents($reflection->getFileName());

        // DDL statements that modify schema
        $ddlPatterns = ['CREATE TABLE', 'ALTER TABLE', 'DROP TABLE', 'TRUNCATE TABLE', 'RENAME TABLE'];
        foreach ($ddlPatterns as $pattern) {
            $this->assertStringNotContainsString($pattern, strtoupper($source),
                'ResetSeedService contains DDL statement: ' . $pattern);
        }
    }
}
