<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Infrastructure\UI\Web\Navigation;

use App\Property\Domain\Model\Property\PropertyRepository;
use App\Property\Infrastructure\UI\Web\Navigation\ManagedPropertiesNodeProvider;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Security\Infrastructure\Symfony\Security\FakeLoggedUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

class ManagedPropertiesNodeProviderTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testLoggedManagerReceivesThePropertiesNode(): void
    {
        $nodes = $this->createSUT($this->user('ana'))->nodes();

        $this->assertCount(1, $nodes);
        $this->assertCount(1, $nodes[0]->items);
        $this->assertSame('/es/properties', $nodes[0]->items[0]->target);
    }

    public function testGivenUserPrevailsOverTheLoggedOne(): void
    {
        $sut = $this->createSUT($this->user('ana'));

        $this->assertSame([], $sut->nodes($this->user('luis')));
        $this->assertCount(1, $this->createSUT($this->user('luis'))->nodes($this->user('ana')));
    }

    public function testUserWithoutAssignmentsReceivesNothing(): void
    {
        $this->assertSame([], $this->createSUT($this->user('luis'))->nodes());
    }

    public function testNobodyReceivesNodesWithTheContextDisabled(): void
    {
        $this->assertSame([], $this->createSUT($this->user('ana'), propertiesEnabled: false)->nodes());
    }

    public function testReturnsNothingWithoutUser(): void
    {
        $this->assertSame([], $this->createSUT(null)->nodes());
    }

    private function user(string $id): User
    {
        return UserMother::fromUsernameAndRoleAndId($id, Role::User, new UserId($id));
    }

    private function repository(): PropertyRepository
    {
        $repository = PropertyRepositoryMother::inMemory();
        $repository->add(PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana')));

        return $repository;
    }

    private function createSUT(?User $loggedUser, bool $propertiesEnabled = true): ManagedPropertiesNodeProvider
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('generate')->willReturn('/es/properties');

        return new ManagedPropertiesNodeProvider($this->repository(), new FakeLoggedUser($loggedUser), $router, $propertiesEnabled);
    }
}
