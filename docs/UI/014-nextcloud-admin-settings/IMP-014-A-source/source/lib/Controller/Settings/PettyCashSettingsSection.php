<?php

declare(strict_types=1);

namespace OCA\PettyCash\Controller\Settings;

use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

/** A single entry in Nextcloud's native administration navigation. */
final readonly class PettyCashSettingsSection implements IIconSection
{
    public const ID = 'pettycash';

    public function __construct(private IL10N $l10n, private IURLGenerator $urls)
    {
    }

    public function getID(): string
    {
        return self::ID;
    }

    public function getName(): string
    {
        return $this->l10n->t('settingsAdmin.title');
    }

    public function getPriority(): int
    {
        return 80;
    }

    public function getIcon(): string
    {
        return $this->urls->imagePath('pettycash', 'settings.svg');
    }
}
