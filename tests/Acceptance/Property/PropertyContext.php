<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Property;

use App\Property\Domain\Model\Brand\BrandRepository;
use App\Property\Domain\Model\Category\CategoryRepository;
use App\Property\Domain\Model\Company\CompanyId;
use App\Property\Domain\Model\Company\CompanyRepository;
use App\Property\Domain\Model\Country\CountryRepository;
use App\Property\Domain\Model\Destination\DestinationRepository;
use App\Property\Domain\Model\DistributorAssignment\DistributorAssignmentRepository;
use App\Property\Domain\Model\Property\ExternalId;
use App\Property\Domain\Model\Property\ExternalSource;
use App\Property\Domain\Model\Property\OperatingRegime;
use App\Property\Domain\Model\Property\OperatorContact;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyFilter;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyInfo;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Property\Domain\Model\Property\PropertyType;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Acceptance\Shared\AcceptanceClient;
use App\Tests\Unit\Property\Domain\Model\Brand\BrandMother;
use App\Tests\Unit\Property\Domain\Model\Category\CategoryMother;
use App\Tests\Unit\Property\Domain\Model\Company\CompanyMother;
use App\Tests\Unit\Property\Domain\Model\Country\CountryMother;
use App\Tests\Unit\Property\Domain\Model\Destination\DestinationMother;
use App\Tests\Unit\Property\Domain\Model\DistributorAssignment\DistributorAssignmentMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

final readonly class PropertyContext implements Context
{
    private AcceptanceClient $client;

    public function __construct(
        KernelBrowser $kernelBrowser,
    ) {
        $this->client = AcceptanceClient::instance($kernelBrowser);
    }

    private function getPropertyRepository(): PropertyRepository
    {
        return $this->client->getContainer()->get(PropertyRepository::class);
    }

    private function getAccountRepository(): AccountRepository
    {
        return $this->client->getContainer()->get(AccountRepository::class);
    }

    private function getDistributorAssignmentRepository(): DistributorAssignmentRepository
    {
        return $this->client->getContainer()->get(DistributorAssignmentRepository::class);
    }

    private function getDestinationRepository(): DestinationRepository
    {
        return $this->client->getContainer()->get(DestinationRepository::class);
    }

    private function getCountryRepository(): CountryRepository
    {
        return $this->client->getContainer()->get(CountryRepository::class);
    }

    private function getCategoryRepository(): CategoryRepository
    {
        return $this->client->getContainer()->get(CategoryRepository::class);
    }

    private function getBrandRepository(): BrandRepository
    {
        return $this->client->getContainer()->get(BrandRepository::class);
    }

    private function getCompanyRepository(): CompanyRepository
    {
        return $this->client->getContainer()->get(CompanyRepository::class);
    }

    #[Given('property :name with id :id exists')]
    public function propertyWithIdExists(string $name, string $id): void
    {
        $property = PropertyMother::fromNameAndId($name, $id);

        $this->getPropertyRepository()->add($property);
    }

    #[Given('property :name with id :id of account :account exists')]
    public function propertyWithIdOfAccountExists(string $name, string $id, string $account): void
    {
        $property = PropertyMother::fromNameAndAccountAndId($name, $account, $id);

        $this->getPropertyRepository()->add($property);
    }

    #[Given('property :name with id :id of account :account and bioscore id :bioscoreId exists')]
    public function propertyWithIdOfAccountAndBioscoreIdExists(string $name, string $id, string $account, string $bioscoreId): void
    {
        $property = PropertyMother::from(
            propertyId: new PropertyId($id),
            name: $name,
            accountId: new AccountId($account),
            externalId: ExternalId::fromSourceAndId(ExternalSource::Bioscore, $bioscoreId),
        );

        $this->getPropertyRepository()->add($property);
    }

    #[Given('property :id has type :type')]
    public function propertyHasType(string $id, string $type): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($id));

        Assert::assertNotNull($property);

        $info = $property->info();

        $property->update(
            name: $property->name(),
            accountId: $property->accountId(),
            info: new PropertyInfo(
                propertyType: PropertyType::from($type),
                categoryId: $info->categoryId(),
                brandId: $info->brandId(),
                address: $info->address(),
                postalCode: $info->postalCode(),
                longitude: $info->longitude(),
                latitude: $info->latitude(),
                rooms: $info->rooms(),
                zone: $info->zone(),
                web: $info->web(),
                destinationId: $info->destinationId(),
                countryId: $info->countryId(),
                placeReference: $info->placeReference(),
                placeLabel: $info->placeLabel(),
            ),
            externalId: $property->externalId(),
            companyId: $property->companyId(),
            numberOfEmployees: $property->numberOfEmployees(),
            dailyClients: $property->dailyClients(),
            operatingRegime: $property->operatingRegime(),
            operatorContact: $property->operatorContact(),
        );

        $this->getPropertyRepository()->add($property);
    }

    #[Then('distributor :distributorId should be assigned to property :propertyId')]
    public function distributorShouldBeAssignedToProperty(string $distributorId, string $propertyId): void
    {
        Assert::assertNotNull(
            $this->getDistributorAssignmentRepository()->findForProperty(new AccountId($distributorId), new PropertyId($propertyId)),
            sprintf('Distributor "%s" is not assigned to property "%s"', $distributorId, $propertyId),
        );
    }

    #[Then('distributor :distributorId should not be assigned to property :propertyId')]
    public function distributorShouldNotBeAssignedToProperty(string $distributorId, string $propertyId): void
    {
        Assert::assertNull(
            $this->getDistributorAssignmentRepository()->findForProperty(new AccountId($distributorId), new PropertyId($propertyId)),
            sprintf('Distributor "%s" is assigned to property "%s"', $distributorId, $propertyId),
        );
    }

    #[Given('account :id is a distributor')]
    public function accountIsADistributor(string $id): void
    {
        $account = $this->getAccountRepository()->find(new AccountId($id));
        Assert::assertNotNull($account, sprintf('Account "%s" not found', $id));

        $account->changeDistributorStatus(true);

        $this->getAccountRepository()->add($account);
    }

    #[Given('distributor :distributorId is assigned to account :accountId')]
    public function distributorIsAssignedToAccount(string $distributorId, string $accountId): void
    {
        $this->getDistributorAssignmentRepository()->add(
            DistributorAssignmentMother::forAccount(new AccountId($distributorId), new AccountId($accountId)),
        );
    }

    #[Given('distributor :distributorId is assigned to property :propertyId')]
    public function distributorIsAssignedToProperty(string $distributorId, string $propertyId): void
    {
        $this->getDistributorAssignmentRepository()->add(
            DistributorAssignmentMother::forProperty(new AccountId($distributorId), new PropertyId($propertyId)),
        );
    }

    #[Given('country :name with id :id exists')]
    public function countryWithIdExists(string $name, string $id): void
    {
        $country = CountryMother::fromNameAndId($name, $id);

        $this->getCountryRepository()->add($country);
    }

    #[Given('country :name with iso :iso and id :id exists')]
    public function countryWithIsoAndIdExists(string $name, string $iso, string $id): void
    {
        $country = CountryMother::fromNameAndIsoAndId($name, $iso, $id);

        $this->getCountryRepository()->add($country);
    }

    #[Given('european union country :name with iso :iso and vat :vatRate and id :id exists')]
    public function europeanUnionCountryWithIsoAndVatAndIdExists(string $name, string $iso, string $vatRate, string $id): void
    {
        $country = CountryMother::fromNameAndIsoAndId($name, $iso, $id, (float) $vatRate, true);

        $this->getCountryRepository()->add($country);
    }

    #[Given('destination :name with id :id exists')]
    public function destinationWithIdExists(string $name, string $id): void
    {
        $destination = DestinationMother::fromNameAndId($name, $id);

        $this->getDestinationRepository()->add($destination);
    }

    #[Given('destination :name of country :country with id :id exists')]
    public function destinationOfCountryWithIdExists(string $name, string $country, string $id): void
    {
        $destination = DestinationMother::fromNameAndCountryAndId($name, $country, $id);

        $this->getDestinationRepository()->add($destination);
    }

    #[Given('category :name with id :id exists')]
    public function categoryWithIdExists(string $name, string $id): void
    {
        $category = CategoryMother::fromNameAndId($name, $id);

        $this->getCategoryRepository()->add($category);
    }

    #[Given('brand :name with id :id exists')]
    public function brandWithIdExists(string $name, string $id): void
    {
        $brand = BrandMother::fromNameAndId($name, $id);

        $this->getBrandRepository()->add($brand);
    }

    #[Given('company :name with id :id exists')]
    public function companyWithIdExists(string $name, string $id): void
    {
        $company = CompanyMother::fromNameAndId($name, $id);

        $this->getCompanyRepository()->add($company);
    }

    #[Given('company :name with id :id of account :account exists')]
    public function companyWithIdOfAccountExists(string $name, string $id, string $account): void
    {
        $company = CompanyMother::fromNameAndAccountAndId($name, $account, $id);

        $this->getCompanyRepository()->add($company);
    }

    #[Given('property :property is managed by user :user')]
    public function propertyIsManagedByUser(string $property, string $user): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($property));

        assert(null !== $property);

        $property->assignManager(new UserId($user));

        $this->getPropertyRepository()->add($property);
    }

    #[Given('property :property has company :company assigned')]
    public function propertyHasCompanyAssigned(string $property, string $company): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($property));
        $company = $this->getCompanyRepository()->find(new CompanyId($company));

        assert(null !== $property && null !== $company);

        $property->update(
            name: $property->name(),
            accountId: $property->accountId(),
            info: $property->info(),
            externalId: $property->externalId(),
            companyId: $company->id(),
            numberOfEmployees: $property->numberOfEmployees(),
            dailyClients: $property->dailyClients(),
            operatingRegime: $property->operatingRegime(),
        );

        $this->getPropertyRepository()->add($property);
    }

    #[Given('property :property has :employees employees and :clients daily clients')]
    public function propertyHasEmployeesAndDailyClients(string $property, string $employees, string $clients): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($property));

        assert(null !== $property);

        $property->update(
            name: $property->name(),
            accountId: $property->accountId(),
            info: $property->info(),
            externalId: $property->externalId(),
            companyId: $property->companyId(),
            numberOfEmployees: (int) $employees,
            dailyClients: (int) $clients,
        );

        $this->getPropertyRepository()->add($property);
    }

    #[Then('property :id should have :employees employees and :clients daily clients')]
    public function propertyShouldHaveEmployeesAndDailyClients(string $id, string $employees, string $clients): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($id));

        Assert::assertNotNull($property);
        Assert::assertSame((int) $employees, $property->numberOfEmployees());
        Assert::assertSame((int) $clients, $property->dailyClients());
    }

    #[Then('property :id should be managed by users :users')]
    public function propertyShouldBeManagedByUsers(string $id, string $users): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($id));

        Assert::assertNotNull($property);
        Assert::assertSame($users, implode(',', $property->managerIds()));
    }

    #[Then('property :id should not have a company')]
    public function propertyShouldNotHaveACompany(string $id): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($id));

        Assert::assertNotNull($property);
        Assert::assertNull($property->companyId());
    }

    #[Given('property :property has operating regime :regime')]
    public function propertyHasOperatingRegime(string $property, string $regime): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($property));

        assert(null !== $property);

        $property->update(
            name: $property->name(),
            accountId: $property->accountId(),
            info: $property->info(),
            externalId: $property->externalId(),
            companyId: $property->companyId(),
            numberOfEmployees: $property->numberOfEmployees(),
            dailyClients: $property->dailyClients(),
            operatingRegime: OperatingRegime::from($regime),
        );

        $this->getPropertyRepository()->add($property);
    }

    #[Then('property :id should have operating regime :regime')]
    public function propertyShouldHaveOperatingRegime(string $id, string $regime): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($id));

        Assert::assertNotNull($property);
        Assert::assertSame(OperatingRegime::from($regime), $property->operatingRegime());
    }

    #[Then('property :id has place location :label at :latitude, :longitude')]
    public function propertyHasPlaceLocation(string $id, string $label, string $latitude, string $longitude): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($id));

        Assert::assertNotNull($property);
        $this->assertPlaceLocation($property, $label, $latitude, $longitude);
    }

    #[Then('property named :name has place location :label at :latitude, :longitude')]
    public function propertyNamedHasPlaceLocation(string $name, string $label, string $latitude, string $longitude): void
    {
        $properties = $this->getPropertyRepository()->findByFilter(new PropertyFilter(name: $name));

        Assert::assertCount(1, $properties);

        $property = reset($properties);

        Assert::assertInstanceOf(Property::class, $property);
        $this->assertPlaceLocation($property, $label, $latitude, $longitude);
    }

    #[Given('property :property has operator contact :email')]
    public function propertyHasOperatorContact(string $property, string $email): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($property));

        assert(null !== $property);

        $property->updateOperatorContact(OperatorContact::from($email, null, null));

        $this->getPropertyRepository()->add($property);
    }

    #[Then('property :property should have operator contact :email')]
    public function propertyShouldHaveOperatorContact(string $property, string $email): void
    {
        $property = $this->getPropertyRepository()->find(new PropertyId($property));

        Assert::assertNotNull($property);
        Assert::assertSame('' === $email ? null : $email, $property->operatorContact()->email());
    }

    #[Then('property named :name should have operator contact :email')]
    public function propertyNamedShouldHaveOperatorContact(string $name, string $email): void
    {
        $properties = $this->getPropertyRepository()->findByFilter(new PropertyFilter(name: $name));

        Assert::assertCount(1, $properties);

        $property = reset($properties);

        Assert::assertInstanceOf(Property::class, $property);
        Assert::assertSame($email, $property->operatorContact()->email());
    }

    private function assertPlaceLocation(Property $property, string $label, string $latitude, string $longitude): void
    {
        Assert::assertSame($label, $property->info()->placeLabel());
        Assert::assertSame((float) $latitude, (float) $property->info()->latitude());
        Assert::assertSame((float) $longitude, (float) $property->info()->longitude());
    }
}
