<?php

declare(strict_types=1);

namespace OCA\PettyCash\Controller\Settings;

use OCA\PettyCash\Infrastructure\Nextcloud\NativeSettingsAccess;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IURLGenerator;
use OCP\Settings\ISettings;

/** Native settings form, not a routable controller and not delegated settings. */
final readonly class PettyCashSettingsController implements ISettings
{
    public function __construct(private NativeSettingsAccess $access, private IURLGenerator $urls)
    {
    }

    public function getForm(): TemplateResponse
    {
        // Nextcloud's settings host enforces platform administration. This additional check
        // fails closed even when this form is invoked independently of the host.
        if (!$this->access->isAllowed()) {
            return new TemplateResponse('pettycash', 'admin-settings', ['authorized' => false], '', Http::STATUS_FORBIDDEN);
        }

        return new TemplateResponse('pettycash', 'admin-settings', [
            'authorized' => true,
            'applicationUrl' => $this->urls->linkToRoute('pettycash.page.index'),
        ], '');
    }

    public function getSection(): string
    {
        return PettyCashSettingsSection::ID;
    }

    public function getPriority(): int
    {
        return 0;
    }
}
