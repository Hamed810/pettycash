<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Contract\Controller;

use OCA\PettyCash\Application\Port\AdministratorCheck;
use OCA\PettyCash\Controller\Settings\PettyCashSettingsController;
use OCA\PettyCash\Controller\Settings\PettyCashSettingsSection;
use OCA\PettyCash\Infrastructure\Nextcloud\NativeSettingsAccess;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Settings\IIconSection;
use OCP\Settings\ISettings;
use PHPUnit\Framework\TestCase;

/** Registration and form-response contract. Actual Nextcloud rendering is covered in E2E. */
final class PettyCashSettingsControllerTest extends TestCase
{
    public function testOneNonDelegatedAdminSectionAndFormAreRegistered(): void
    {
        $root = dirname(__DIR__, 3);
        $xml = simplexml_load_file($root . '/appinfo/info.xml');
        self::assertNotFalse($xml);
        self::assertCount(1, $xml->settings->admin);
        self::assertCount(1, $xml->settings->{'admin-section'});
        self::assertSame(PettyCashSettingsController::class, (string) $xml->settings->admin);
        self::assertSame(PettyCashSettingsSection::class, (string) $xml->settings->{'admin-section'});
        self::assertCount(0, $xml->settings->{'admin-delegation'});
        self::assertCount(0, $xml->settings->{'admin-delegation-section'});
        self::assertFileExists($root . '/templates/admin-settings.php');
        self::assertTrue(is_subclass_of(PettyCashSettingsController::class, ISettings::class));
        self::assertTrue(is_subclass_of(PettyCashSettingsSection::class, IIconSection::class));
    }

    public function testAuthorizedFormUsesTheNativeHostAndMainAppLinks(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('platform-admin');
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $administrators = $this->createMock(AdministratorCheck::class);
        $administrators->expects(self::once())->method('isAdministrator')->with('platform-admin')->willReturn(true);
        $urls = $this->createMock(IURLGenerator::class);
        $urls->expects(self::once())->method('linkToRoute')->with('pettycash.page.index')->willReturn('/cloud/index.php/apps/pettycash/');
        $form = new PettyCashSettingsController(new NativeSettingsAccess($session, $administrators), $urls);
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->with('settingsAdmin.title')->willReturn('Petty Cash');
        $section = new PettyCashSettingsSection($l10n, $urls);
        self::assertSame($section->getID(), $form->getSection());
        self::assertSame('pettycash', $form->getSection());
        $response = $form->getForm();
        self::assertSame(200, $response->getStatus());
        self::assertSame('admin-settings', $response->getTemplateName());
        self::assertSame('', $response->getRenderAs());
        self::assertSame([
            'authorized' => true,
            'applicationUrl' => '/cloud/index.php/apps/pettycash/',
        ], $response->getParams());
    }
}
