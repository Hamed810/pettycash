<?php

declare(strict_types=1);

namespace OCA\PettyCash\Tests\Unit\Application\Configuration;

use OCA\PettyCash\Controller\PageController;
use OCA\PettyCash\Controller\Settings\PettyCashSettingsController;
use OCA\PettyCash\Infrastructure\Nextcloud\NativeSettingsAccess;
use OCA\PettyCash\Infrastructure\Nextcloud\NextcloudAdministratorCheck;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NativeSettingsAuthorizationTest extends TestCase
{
    public static function deniedUsers(): array
    {
        return [
            'internal administrator without platform administrator status' => ['internal-admin'],
            'finance manager' => ['finance-only'],
            'purchaser' => ['purchaser'],
            'no session' => [null],
        ];
    }

    #[DataProvider('deniedUsers')]
    public function testNativeFormDeniesNonPlatformAdministratorsWithoutData(?string $uid): void
    {
        $user = $uid === null ? null : $this->createMock(IUser::class);
        if ($user !== null) {
            $user->method('getUID')->willReturn($uid);
        }
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $groups = $this->createMock(IGroupManager::class);
        if ($uid === null) {
            $groups->expects(self::never())->method('isAdmin');
        } else {
            $groups->expects(self::once())->method('isAdmin')->with($uid)->willReturn(false);
        }
        $urls = $this->createMock(IURLGenerator::class);
        $urls->expects(self::never())->method('linkToRoute');
        $access = new NativeSettingsAccess($session, new NextcloudAdministratorCheck($groups));
        $response = (new PettyCashSettingsController($access, $urls))->getForm();
        self::assertSame(403, $response->getStatus());
        self::assertSame(['authorized' => false], $response->getParams());
    }

    public function testMainPageOnlyAdvertisesNativeSettingsForPlatformAdministrators(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('actor');
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        foreach ([false, true] as $isAdmin) {
            $groups = $this->createMock(IGroupManager::class);
            $groups->method('isAdmin')->with('actor')->willReturn($isAdmin);
            $urls = $this->createMock(IURLGenerator::class);
            $url = '/cloud/index.php/settings/admin/pettycash';
            $urls->expects($isAdmin ? self::once() : self::never())
                ->method('linkToRoute')->with('settings.AdminSettings.index', ['section' => 'pettycash'])->willReturn($url);
            $access = new NativeSettingsAccess($session, new NextcloudAdministratorCheck($groups));
            $page = new PageController($this->createMock(IRequest::class), $access, $urls);
            self::assertSame(['nativeSettingsUrl' => $isAdmin ? $url : ''], $page->index()->getParams());
        }
    }
}
