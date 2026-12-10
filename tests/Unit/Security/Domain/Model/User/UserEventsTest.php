<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\User;

use App\Security\Domain\Model\User\UserId;
use App\Security\Domain\Model\User\UserReferenceLinked;
use App\Security\Domain\Model\User\UserRestored;
use PHPUnit\Framework\TestCase;

class UserEventsTest extends TestCase
{
    public function testUserReferenceLinkedPayloadRoundTrip(): void
    {
        $event = new UserReferenceLinked(
            userId: UserId::generate(),
            userRef: 'erp-user-1',
        );

        $rebuilt = UserReferenceLinked::rebuildFromPayload($event->id(), $event->occurredOn(), $event->payload());

        $this->assertTrue($event->userId()->equals($rebuilt->userId()));
        $this->assertSame('erp-user-1', $rebuilt->userRef());
    }

    public function testUserRestoredPayloadRoundTrip(): void
    {
        $event = new UserRestored(
            userId: UserId::generate(),
        );

        $rebuilt = UserRestored::rebuildFromPayload($event->id(), $event->occurredOn(), $event->payload());

        $this->assertTrue($event->userId()->equals($rebuilt->userId()));
    }
}
