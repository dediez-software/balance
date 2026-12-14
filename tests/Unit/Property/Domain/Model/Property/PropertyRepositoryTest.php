<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Domain\Model\Property;

use App\Property\Domain\Model\Company\CompanyId;
use App\Property\Domain\Model\Property\OperatingRegime;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyFilter;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Property\Domain\Model\Property\PropertyScope;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\UserId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class PropertyRepositoryTest extends KernelTestCase
{
    public function testAddPropertyToRepository(): void
    {
        $repository = $this->createSUT();

        $property = PropertyMother::registeredProperty();

        $this->assertNull($repository->find($property->id()));

        $repository->add($property);

        $recoverProperty = $repository->find($property->id());

        $this->assertNotNull($recoverProperty);
        $this->assertEquals($property->id(), $recoverProperty->id());
    }

    public function testRemovePropertyToRepository(): void
    {
        $repository = $this->createSUT();

        $property = PropertyMother::registeredProperty();

        $repository->add($property);

        $recoverProperty = $repository->find($property->id());

        $this->assertNotNull($recoverProperty);
        $this->assertEquals($property->id(), $recoverProperty->id());

        $repository->remove($property);

        $this->assertNull($repository->find($property->id()));
    }

    public function testFindByName(): void
    {
        $repository = $this->createSUT();

        $property = PropertyMother::registeredProperty();

        $this->assertNull($repository->findByName($property->name()));

        $repository->add($property);

        $recoverProperty = $repository->findByName($property->name());

        $this->assertNotNull($recoverProperty);
        $this->assertEquals($property->id(), $recoverProperty->id());
    }

    public function testFindByFilter(): void
    {
        $repository = $this->createSUT();

        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::fromName('Hotel'));

        $filter = new PropertyFilter();

        $resultUnfiltered = $repository->findByFilter($filter);

        $this->assertCount(6, $resultUnfiltered);

        $filter = new PropertyFilter(
            name: 'Hotel',
        );

        $result = $repository->findByFilter($filter);

        $this->assertCount(1, $result);
    }

    public function testFindByFilterWithOperatingRegime(): void
    {
        $repository = $this->createSUT();

        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::fromNameAndCompanyIdAndIdAndRegime('Franquicia', CompanyId::generate(), PropertyId::generate(), OperatingRegime::Franchised));

        $result = $repository->findByFilter(new PropertyFilter(operatingRegime: OperatingRegime::Franchised));

        $this->assertCount(1, $result);
        $this->assertSame('Franquicia', $result[0]->name());
    }

    public function testFindByFilterWithSeveralAccounts(): void
    {
        $repository = $this->createSUT();

        $firstAccountId = AccountId::generate();
        $secondAccountId = AccountId::generate();

        $repository->add(PropertyMother::from(PropertyId::generate(), 'First', $firstAccountId));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Second', $secondAccountId));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Other', AccountId::generate()));

        $result = $repository->findByFilter(new PropertyFilter(accountIds: [$firstAccountId, $secondAccountId], limit: 0));

        $names = array_map(static fn($property): string => (string) $property->name(), $result);
        sort($names);

        $this->assertSame(['First', 'Second'], $names);
        $this->assertSame(2, $repository->totalResultsByFilter(new PropertyFilter(accountIds: [$firstAccountId, $secondAccountId])));
    }

    public function testFindByFilterWithAnEmptyListOfAccountsReturnsNothing(): void
    {
        $repository = $this->createSUT();

        $repository->add(PropertyMother::from(PropertyId::generate(), 'First', AccountId::generate()));

        $this->assertSame([], $repository->findByFilter(new PropertyFilter(accountIds: [], limit: 0)));
        $this->assertSame(0, $repository->totalResultsByFilter(new PropertyFilter(accountIds: [])));
    }

    public function testFindByFilterByScopeAccounts(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();

        $repository->add(PropertyMother::from(PropertyId::generate(), 'First', $accountId));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Second', $accountId));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Other', AccountId::generate()));

        $filter = new PropertyFilter(scope: PropertyScope::forAccount($accountId), limit: 0);

        $this->assertSame(['First', 'Second'], $this->sortedNames($repository->findByFilter($filter)));
        $this->assertSame(2, $repository->totalResultsByFilter($filter));
    }

    public function testFindByFilterByScopeProperties(): void
    {
        $repository = $this->createSUT();

        $propertyId = PropertyId::generate();

        $repository->add(PropertyMother::from($propertyId, 'Chosen', AccountId::generate()));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Other', AccountId::generate()));

        $filter = new PropertyFilter(scope: new PropertyScope(propertyIds: [$propertyId]), limit: 0);

        $this->assertSame(['Chosen'], $this->sortedNames($repository->findByFilter($filter)));
    }

    public function testFindByFilterByScopeBoth(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $ownPropertyId = PropertyId::generate();
        $foreignPropertyId = PropertyId::generate();

        $repository->add(PropertyMother::from($ownPropertyId, 'Own', $accountId));
        $repository->add(PropertyMother::from($foreignPropertyId, 'Foreign', AccountId::generate()));
        $repository->add(PropertyMother::from(PropertyId::generate(), 'Other', AccountId::generate()));

        $filter = new PropertyFilter(scope: new PropertyScope(accountIds: [$accountId], propertyIds: [$ownPropertyId, $foreignPropertyId]), limit: 0);

        $this->assertSame(['Foreign', 'Own'], $this->sortedNames($repository->findByFilter($filter)));
        $this->assertSame(2, $repository->totalResultsByFilter($filter));
    }

    public function testFindByFilterWithEmptyScopeReturnsNothing(): void
    {
        $repository = $this->createSUT();

        $repository->add(PropertyMother::from(PropertyId::generate(), 'First', AccountId::generate()));

        $this->assertSame([], $repository->findByFilter(new PropertyFilter(scope: new PropertyScope(), limit: 0)));
        $this->assertSame(0, $repository->totalResultsByFilter(new PropertyFilter(scope: new PropertyScope())));
    }

    public function testFindByFilterWithLimitZeroReturnAllElements(): void
    {
        $repository = $this->createSUT();

        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::fromName('Hotel'));

        $filter = new PropertyFilter();

        $resultUnfiltered = $repository->findByFilter($filter);

        $this->assertCount(6, $resultUnfiltered);

        $filter = new PropertyFilter(
            limit: 0,
        );

        $result = $repository->findByFilter($filter);

        $this->assertCount(6, $result);
    }

    public function testFindNotRecoverRemoved(): void
    {
        $repository = $this->createSUT();

        $property = PropertyMother::registeredProperty();

        $repository->add($property);

        $recoverProperty = $repository->find($property->id());

        $this->assertNotNull($recoverProperty);

        $recoverProperty->remove();

        $repository->add($property);

        $this->assertNull($repository->find($property->id()));
    }

    public function testTotalResultsByFilterIgnoresPagination(): void
    {
        $repository = $this->createSUT();

        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());
        $repository->add(PropertyMother::random());

        $filter = new PropertyFilter(
            limit: 2,
        );

        $this->assertCount(2, $repository->findByFilter($filter));

        $this->assertEquals(6, $repository->totalResultsByFilter($filter));
    }

    public function testFindByFilterWithManager(): void
    {
        $repository = $this->createSUT();

        $ana = new UserId('ana');
        $luis = new UserId('luis');

        $repository->add(PropertyMother::managedBy('Hotel 1', 'account-a', 'hotel-1', $ana));
        $repository->add(PropertyMother::managedBy('Hotel 2', 'account-a', 'hotel-2', $ana, $luis));
        $repository->add(PropertyMother::managedBy('Hotel 3', 'account-a', 'hotel-3'));

        $this->assertSame(['Hotel 1', 'Hotel 2'], $this->namesManagedBy($repository, $ana));
        $this->assertSame(['Hotel 2'], $this->namesManagedBy($repository, $luis));
        $this->assertSame([], $this->namesManagedBy($repository, new UserId('eva')));

        $this->assertSame(2, $repository->totalResultsByFilter(new PropertyFilter(managerId: $ana)));
        $this->assertSame(1, $repository->totalResultsByFilter(new PropertyFilter(managerId: $luis)));
        $this->assertSame(3, $repository->totalResultsByFilter(new PropertyFilter()));
    }

    /** @return list<string> */
    private function namesManagedBy(PropertyRepository $repository, UserId $managerId): array
    {
        return $this->sortedNames($repository->findByFilter(new PropertyFilter(managerId: $managerId)));
    }

    /**
     * @param array<Property> $properties
     *
     * @return list<string>
     */
    private function sortedNames(array $properties): array
    {
        $names = array_map(static fn(Property $property): string => $property->name(), $properties);
        sort($names);

        return $names;
    }

    abstract protected function createSUT(): PropertyRepository;
}
