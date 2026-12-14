<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Infrastructure\Persistence\Doctrine\Repository;

use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyFilter;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Property\Domain\Model\Property\PropertyScope;
use App\Property\Infrastructure\Persistence\Doctrine\Repository\DoctrinePropertyRepository;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyRepositoryTest;
use Doctrine\ORM\EntityManagerInterface;

class DoctrinePropertyRepositoryTest extends PropertyRepositoryTest
{
    public function testFindByFilterOrdersByNameByDefault(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();

        $repository->add(PropertyMother::from(PropertyId::generate(), 'Hotel Sierra', $accountId));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Apartamentos Mar', $accountId));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Sede Greenhost', $accountId));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Hotel Playa', $accountId));

        $result = $repository->findByFilter(new PropertyFilter(scope: PropertyScope::forAccount($accountId), limit: 0));

        $this->assertSame(
            ['Apartamentos Mar', 'Hotel Playa', 'Hotel Sierra', 'Sede Greenhost'],
            array_map(static fn(Property $property): string => $property->name(), $result),
        );
    }

    public function testManagersArePersistedAndRemoved(): void
    {
        $repository = $this->createSUT();
        $manager = $this->getContainer()->get(EntityManagerInterface::class);

        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('luis'), new UserId('ana'));

        $repository->add($property);
        $manager->clear();

        $persisted = $repository->find($property->id());

        $this->assertNotNull($persisted);
        $this->assertEquals([new UserId('luis'), new UserId('ana')], $persisted->managerIds());

        $persisted->unassignManager(new UserId('luis'));

        $repository->add($persisted);
        $manager->clear();

        $persisted = $repository->find($property->id());

        $this->assertNotNull($persisted);
        $this->assertEquals([new UserId('ana')], $persisted->managerIds());
        $this->assertSame(0, $repository->totalResultsByFilter(new PropertyFilter(managerId: new UserId('luis'))));
    }

    public function createSUT(): PropertyRepository
    {
        $manager = $this->getContainer()->get(EntityManagerInterface::class);

        return new DoctrinePropertyRepository($manager);
    }
}
