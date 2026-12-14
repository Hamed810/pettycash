<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

interface ResetSeedServiceInterface
{
    public function executeReset(bool $dryRun, bool $confirm): ResetSeedResult;

    public function executeSeed(bool $dryRun): ResetSeedResult;

    public function executeResetSeed(bool $dryRun, bool $confirm): ResetSeedResult;
}
