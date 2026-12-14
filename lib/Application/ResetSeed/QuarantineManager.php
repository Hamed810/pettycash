<?php

declare(strict_types=1);

namespace OCA\PettyCash\Application\ResetSeed;

use OCA\PettyCash\Application\Port\ConfigReader;
use OCA\PettyCash\Application\Port\ConfigWriter;

final class QuarantineManager
{
    private const QUARANTINE_KEY = 'pettycash.reset.in_progress';
    private const STALE_THRESHOLD_SECONDS = 3600;

    /**
     * @var bool true while the authorized reset/seed operation is internally
     * calling application write services. Quarantine is observability-only:
     * this flag does not block or permit mutations. Atomic isolation is
     * enforced solely by the shared advisory lock (SharedAdvisoryLock).
     */
    private bool $internalAuthorized = false;

    public function __construct(
        private SharedAdvisoryLock $sharedAdvisoryLock,
        private ConfigReader $configReader,
        private ConfigWriter $configWriter,
    ) {
    }

    public function setQuarantine(): void
    {
        $this->configWriter->setSystemValue(
            self::QUARANTINE_KEY,
            (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format(\DateTimeInterface::ATOM)
        );
    }

    public function clearQuarantine(): void
    {
        $this->configWriter->deleteSystemValue(self::QUARANTINE_KEY);
    }

    public function isQuarantined(): bool
    {
        return $this->configReader->getSystemValueBool(self::QUARANTINE_KEY, false);
    }

    /**
     * Observability-only: does not block or permit mutations.
     * Atomic isolation is enforced solely by the shared advisory lock.
     */
    public function assertNotQuarantined(): void
    {
        // Intentionally no-op: quarantine is observability-only.
    }

    public function authorizeInternal(bool $authorized = true): void
    {
        $this->internalAuthorized = $authorized;
    }

    public function clearStaleQuarantineIfNoActiveLock(): void
    {
        if (!$this->isQuarantined()) {
            return;
        }

        try {
            $acquired = $this->sharedAdvisoryLock->acquireExclusive();
        } catch (\Throwable $e) {
            // Cannot establish the locking filesystem: fail-closed, do not
            // clear the quarantine flag while locking is unavailable.
            return;
        }

        if ($acquired) {
            $this->sharedAdvisoryLock->release();
            $this->configWriter->deleteSystemValue(self::QUARANTINE_KEY);
        }
    }
}
