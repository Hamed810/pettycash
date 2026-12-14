<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Application\Port\ConfigReader;
use OCA\PettyCash\Application\ResetSeed\Exception\EnvironmentGateException;

final class EnvironmentGate
{
    public function __construct(private ConfigReader $configReader)
    {
    }

    public function validateOrThrow(): void
    {
        if (!$this->configReader->getSystemValueBool('debug', false)) {
            throw new EnvironmentGateException(
                'This command requires Nextcloud debug mode. Enable \'debug\' in config.php and set PETTYCASH_DEV_RESET_ALLOWED=1.'
            );
        }

        $marker = getenv('PETTYCASH_DEV_RESET_ALLOWED');
        if ($marker !== '1' && $marker !== 'true') {
            throw new EnvironmentGateException(
                'Development reset not allowed. Set PETTYCASH_DEV_RESET_ALLOWED=1 in the environment.'
            );
        }
    }
}
