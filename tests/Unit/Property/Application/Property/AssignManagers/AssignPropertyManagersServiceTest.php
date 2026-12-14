<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Application\Property\AssignManagers;

use App\Property\Application\Property\AssignManagers\AssignPropertyManagersRequest;
use App\Property\Application\Property\AssignManagers\AssignPropertyManagersService;
use App\Property\Application\Property\PropertyAuthorizer;
use App\Property\Application\Property\PropertyManagerCandidates;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyManagerAssigned;
use App\Property\Domain\Model\Property\PropertyManagerUnassigned;
use App\Property\Infrastructure\Persistence\InMemory\Repository\InMemoryPropertyRepository;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Security\Domain\Model\User\UserRepositoryMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class AssignPropertyManagersServiceTest extends TestCase
{
    private InMemoryPropertyRepository $repository;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->repository = PropertyRepositoryMother::inMemory();
    }

    public function testAssign(): void
    {
        $property = $this->propertyManagedBy();

        $response = $this->createSUT()($this->request('ana', 'luis'), $this->owner());

        $this->assertSame(['ana', 'luis'], $this->managersOf($property));
        $this->assertTrue($property->id()->equals($response->propertyId));
        $this->assertEquals([new UserId('ana'), new UserId('luis')], $response->managerIds);
    }

    public function testReplaceOnlyPublishesTheDifferences(): void
    {
        $property = $this->propertyManagedBy('ana', 'luis');
        $spy = new SpyDomainEventSubscriber();

        $this->createSUT()($this->request('luis', 'marta'), $this->owner());

        $this->assertSame(['luis', 'marta'], $this->managersOf($property));

        $events = array_values($spy->events());

        $this->assertCount(2, $events);
        $this->assertInstanceOf(PropertyManagerUnassigned::class, $events[0]);
        $this->assertSame('ana', (string) $events[0]->userId());
        $this->assertInstanceOf(PropertyManagerAssigned::class, $events[1]);
        $this->assertSame('marta', (string) $events[1]->userId());
    }

    public function testEmptyListUnassignsEveryone(): void
    {
        $property = $this->propertyManagedBy('ana', 'luis');

        $this->createSUT()($this->request(), $this->owner());

        $this->assertSame([], $this->managersOf($property));
    }

    public function testDuplicatedManagersAreAssignedOnce(): void
    {
        $property = $this->propertyManagedBy();

        $this->createSUT()($this->request('ana', 'ana'), $this->owner());

        $this->assertSame(['ana'], $this->managersOf($property));
    }

    public function testPromotedManagerCanBeKept(): void
    {
        $property = $this->propertyManagedBy('owner');

        $this->createSUT()($this->request('owner', 'ana'), $this->owner());

        $this->assertSame(['owner', 'ana'], $this->managersOf($property));
    }

    /** @dataProvider notAssignableUsers */
    public function testRejectsUsersThatCannotManageThePropertyWithoutChanges(string $userId): void
    {
        $property = $this->propertyManagedBy('luis');

        try {
            $this->createSUT()($this->request('ana', $userId), $this->owner());
            $this->fail('InvalidArgumentException expected');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('The user cannot manage this property', $e->getMessage());
        }

        $this->assertSame(['luis'], $this->managersOf($property));
    }

    /** @return iterable<string, array{string}> */
    public static function notAssignableUsers(): iterable
    {
        yield 'user of another account' => ['eva'];
        yield 'owner' => ['owner'];
        yield 'unknown user' => ['nobody'];
    }

    public function testThrowsWhenPropertyDoesNotExist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Property not found');

        $this->createSUT()($this->request('ana'), $this->owner());
    }

    public function testManagerCannotAssign(): void
    {
        $property = $this->propertyManagedBy('ana');

        try {
            $this->createSUT()($this->request('ana', 'luis'), UserMother::from(new UserId('ana'), 'ana', Role::User, new AccountId('account-a')));
            $this->fail('UnauthorizedActionException expected');
        } catch (UnauthorizedActionException) {
        }

        $this->assertSame(['ana'], $this->managersOf($property));
    }

    public function testIsHandled(): void
    {
        $this->assertTrue($this->createSUT()->isHandled($this->request()));
    }

    private function propertyManagedBy(string ...$managers): Property
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', ...$this->userIds(...$managers));

        $this->repository->add($property);

        return $property;
    }

    private function request(string ...$managers): AssignPropertyManagersRequest
    {
        return new AssignPropertyManagersRequest(new PropertyId('hotel'), $this->userIds(...$managers));
    }

    /** @return list<UserId> */
    private function userIds(string ...$ids): array
    {
        return array_values(array_map(static fn(string $id): UserId => new UserId($id), $ids));
    }

    /** @return list<string> */
    private function managersOf(Property $property): array
    {
        return array_map(static fn(UserId $userId): string => (string) $userId, $property->managerIds());
    }

    private function owner(): User
    {
        return UserMother::from(new UserId('owner'), 'owner', Role::Owner, new AccountId('account-a'));
    }

    private function createSUT(): AssignPropertyManagersService
    {
        $users = UserRepositoryMother::inMemory();
        $users->add($this->owner());

        foreach (['ana' => 'account-a', 'luis' => 'account-a', 'marta' => 'account-a', 'eva' => 'account-b'] as $name => $accountId) {
            $users->add(UserMother::from(new UserId($name), $name, Role::User, new AccountId($accountId)));
        }

        return new AssignPropertyManagersService($this->repository, new PropertyAuthorizer(), new PropertyManagerCandidates($users));
    }
}
