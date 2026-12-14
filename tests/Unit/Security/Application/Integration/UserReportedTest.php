<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Integration;

use App\Security\Application\Integration\UserReported;
use App\Security\Domain\Model\User\Role;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class UserReportedTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testPayloadMatchesTheContract(): void
    {
        $event = new UserReported(
            userId: '48211',
            userRef: '5b0f6a52-7f0e-4d8e-9a43-6c2a3d1f9e10',
            accountId: '1532',
            accountRef: '8de87304-f72e-4a62-bca9-313b27d068f3',
            username: 'ana@hotelesejemplo.com',
            roles: ['ROLE_OWNER', 'ROLE_CONSUMPTION_MANAGER'],
            active: true,
        );

        $this->assertSame('platform.user.reported', UserReported::type());
        $this->assertSame(1, UserReported::version());
        $this->assertSame('48211', $event->aggregateId());
        $this->assertSame('8de87304-f72e-4a62-bca9-313b27d068f3', $event->accountRef());
        $this->assertSame($this->fixture(), $event->payload());
    }

    public function testFromUserReportsOnlyCatalogRolesInCatalogOrder(): void
    {
        $account = AccountMother::linkedTo('Hoteles Ejemplo', 'erp-account-1');
        $user = UserMother::linkedTo('ana@hotelesejemplo.com', $account->id(), 'erp-user-1', Role::SuperAdmin, Role::Admin, Role::Owner);

        $event = UserReported::fromUser($user, $account, [Role::Owner, Role::Admin]);

        $this->assertSame((string) $user->id(), $event->aggregateId());
        $this->assertSame('erp-account-1', $event->accountRef());
        $this->assertSame('erp-user-1', $event->userRef);
        $this->assertSame((string) $account->id(), $event->accountId);
        $this->assertSame(['ROLE_OWNER', 'ROLE_ADMIN'], $event->roles);
        $this->assertTrue($event->active);
    }

    public function testARemovedUserIsNotActive(): void
    {
        $account = AccountMother::fromName('Hoteles Ejemplo');
        $user = UserMother::linkedTo('ana@hotelesejemplo.com', $account->id(), 'erp-user-1');
        $user->remove();

        $event = UserReported::fromUser($user, $account, [Role::Owner, Role::Admin]);

        $this->assertFalse($event->active);
        $this->assertNull($event->accountRef());
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/fixtures/platform-user-reported-v1.json'), true, 512, JSON_THROW_ON_ERROR);
    }
}
