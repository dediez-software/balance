<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Application\Property\List;

use App\Property\Application\Property\List\ListPropertiesRequest;
use App\Property\Application\Property\List\ListPropertiesResponse;
use App\Property\Application\Property\List\ListPropertiesService;
use App\Property\Application\Property\PropertyAuthorizer;
use App\Property\Domain\Model\Property\Property;
use App\Property\Infrastructure\Persistence\InMemory\Repository\InMemoryPropertyRepository;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ListPropertiesServiceTest extends TestCase
{
    protected function setUp(): void {}

    public function testInvoke(): void
    {
        $repository = PropertyRepositoryMother::inMemory();

        $user = UserMother::fromUsernameAndRole('user', Role::Admin);

        $sut = $this->createSUT($repository);

        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());

        $request = new ListPropertiesRequest();

        $result = $sut($request, $user);

        $this->assertCount(4, $result->properties);
        $this->assertEquals(4, $result->totalResults);
    }

    public function testManagerOnlyReceivesManagedPropertiesWhateverTheRequestAsks(): void
    {
        $repository = $this->repositoryWithManagedProperties();
        $request = new ListPropertiesRequest(accountId: new AccountId('account-a'), managerId: new UserId('luis'));

        $result = $this->createSUT($repository)($request, $this->accountUser('ana', Role::User));

        $this->assertSame(['Hotel 1'], $this->names($result));
        $this->assertSame(1, $result->totalResults);
        $this->assertEquals(new UserId('luis'), $request->managerId);
    }

    public function testUserWithoutAssignmentsReceivesNothing(): void
    {
        $request = new ListPropertiesRequest(accountId: new AccountId('account-a'));

        $result = $this->createSUT($this->repositoryWithManagedProperties())($request, $this->accountUser('eva', Role::User));

        $this->assertSame([], $result->properties);
        $this->assertSame(0, $result->totalResults);
        $this->assertNull($request->managerId);
    }

    public function testOwnerReceivesEveryPropertyOfTheAccount(): void
    {
        $request = new ListPropertiesRequest(accountId: new AccountId('account-a'));

        $result = $this->createSUT($this->repositoryWithManagedProperties())($request, $this->accountUser('owner', Role::Owner));

        $this->assertSame(['Hotel 1', 'Hotel 2', 'Hotel 3'], $this->names($result));
    }

    private function repositoryWithManagedProperties(): InMemoryPropertyRepository
    {
        $repository = PropertyRepositoryMother::inMemory();

        $repository->add(PropertyMother::managedBy('Hotel 1', 'account-a', 'hotel-1', new UserId('ana')));
        $repository->add(PropertyMother::managedBy('Hotel 2', 'account-a', 'hotel-2', new UserId('luis')));
        $repository->add(PropertyMother::managedBy('Hotel 3', 'account-a', 'hotel-3'));
        $repository->add(PropertyMother::managedBy('Hotel 4', 'account-b', 'hotel-4'));

        return $repository;
    }

    private function accountUser(string $id, Role $role): User
    {
        return UserMother::from(new UserId($id), $id, $role, new AccountId('account-a'));
    }

    /** @return list<string> */
    private function names(ListPropertiesResponse $response): array
    {
        return array_values(array_map(static fn(Property $property): string => $property->name(), $response->properties));
    }

    private function createSUT(InMemoryPropertyRepository $repository): ListPropertiesService
    {
        return new ListPropertiesService($repository, new PropertyAuthorizer());
    }
}
