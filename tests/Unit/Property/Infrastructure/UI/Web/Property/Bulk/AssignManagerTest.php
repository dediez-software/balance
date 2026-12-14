<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Infrastructure\UI\Web\Property\Bulk;

use App\Property\Application\Property\AssignManagers\AssignPropertyManagersRequest;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Infrastructure\UI\Web\Property\Bulk\AssignManager;
use App\Property\Infrastructure\UI\Web\Property\Bulk\BulkManagedPropertyRequest;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use PHPUnit\Framework\TestCase;

class AssignManagerTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testCommandsAreEmptyWithoutElements(): void
    {
        $this->assertSame([], (new AssignManager())->commands($this->bulkRequest([], new UserId('ana'))));
    }

    public function testCommandsAreEmptyWithoutManager(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel');

        $this->assertSame([], (new AssignManager())->commands($this->bulkRequest([$property], null)));
    }

    public function testManagerIsAddedToTheCurrentOnesOfEachProperty(): void
    {
        $commands = (new AssignManager())->commands($this->bulkRequest([
            PropertyMother::managedBy('Hotel 1', 'account-a', 'hotel-1', new UserId('luis')),
            PropertyMother::managedBy('Hotel 2', 'account-a', 'hotel-2'),
        ], new UserId('ana')));

        $this->assertEquals([
            new AssignPropertyManagersRequest(new PropertyId('hotel-1'), [new UserId('luis'), new UserId('ana')]),
            new AssignPropertyManagersRequest(new PropertyId('hotel-2'), [new UserId('ana')]),
        ], $commands);
    }

    public function testAlreadyAssignedManagerKeepsTheCurrentOnes(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana'), new UserId('luis'));

        $commands = (new AssignManager())->commands($this->bulkRequest([$property], new UserId('ana')));

        $this->assertCount(1, $commands);
        $this->assertInstanceOf(AssignPropertyManagersRequest::class, $commands[0]);
        $this->assertEquals(
            [new UserId('ana'), new UserId('luis')],
            array_values(array_unique($commands[0]->managerIds)),
        );
    }

    /** @param list<Property> $elements */
    private function bulkRequest(array $elements, ?UserId $managerId): BulkManagedPropertyRequest
    {
        $request = new BulkManagedPropertyRequest();
        $request->elements = $elements;
        $request->managerId = $managerId;

        return $request;
    }
}
