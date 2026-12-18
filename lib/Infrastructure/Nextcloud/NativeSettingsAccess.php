<?php

declare(strict_types=1);

namespace OCA\PettyCash\Infrastructure\Nextcloud;

use OCA\PettyCash\Application\Port\AdministratorCheck;
use OCP\IUserSession;

/** Platform-only access. Application role assignments are deliberately not consulted. */
final readonly class NativeSettingsAccess
{
    public function __construct(
        private IUserSession $session,
        private AdministratorCheck $administrators,
    ) {
    }

    public function isAllowed(): bool
    {
        $uid = $this->session->getUser()?->getUID();

        return $uid !== null && $uid !== '' && $this->administrators->isAdministrator($uid);
    }
}
