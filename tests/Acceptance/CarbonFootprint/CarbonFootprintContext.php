<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\CarbonFootprint;

use App\Balance\Domain\Model\Project\ProjectId;
use App\Balance\Domain\Model\Project\ProjectRepository;
use App\Balance\Domain\Model\ProjectContribution\ProjectContribution;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionFilter;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionId;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionOrigin;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionRepository;
use App\CarbonFootprint\Application\Activity\Register\RegisterElectricityActivityRequest;
use App\CarbonFootprint\Application\Activity\Register\RegisterElectricityActivityService;
use App\CarbonFootprint\Application\Activity\Register\RegisterMobilityActivityRequest;
use App\CarbonFootprint\Application\Activity\Register\RegisterMobilityActivityService;
use App\CarbonFootprint\Application\Activity\Register\RegisterWasteActivityRequest;
use App\CarbonFootprint\Application\Activity\Register\RegisterWasteActivityService;
use App\CarbonFootprint\Application\CarbonFootprint\EmissionsBreakdownBuilder;
use App\CarbonFootprint\Application\CarbonFootprint\Materiality\MaterialityOmitCommentGenerator;
use App\CarbonFootprint\Domain\Model\Activity\Activity;
use App\CarbonFootprint\Domain\Model\Activity\ActivityId;
use App\CarbonFootprint\Domain\Model\Activity\ActivityRepository;
use App\CarbonFootprint\Domain\Model\Activity\CombustibleActivity;
use App\CarbonFootprint\Domain\Model\Activity\ElectricityActivity;
use App\CarbonFootprint\Domain\Model\Activity\PurchaseServiceActivity;
use App\CarbonFootprint\Domain\Model\Activity\ReportedEmissionsActivity;
use App\CarbonFootprint\Domain\Model\Activity\TransportActivity;
use App\CarbonFootprint\Domain\Model\AttendeeSurvey\AttendeeSurvey;
use App\CarbonFootprint\Domain\Model\AttendeeSurvey\AttendeeSurveyId;
use App\CarbonFootprint\Domain\Model\AttendeeSurvey\AttendeeSurveyRepository;
use App\CarbonFootprint\Domain\Model\AttendeeSurvey\ConfidenceLevel;
use App\CarbonFootprint\Domain\Model\AttendeeSurvey\MarginOfError;
use App\CarbonFootprint\Domain\Model\AttendeeSurveyResponse\AttendeeSurveyResponse;
use App\CarbonFootprint\Domain\Model\AttendeeSurveyResponse\AttendeeSurveyResponseId;
use App\CarbonFootprint\Domain\Model\AttendeeSurveyResponse\AttendeeSurveyResponseRepository;
use App\CarbonFootprint\Domain\Model\BaseYearDeclaration\BaseYearDeclaration;
use App\CarbonFootprint\Domain\Model\BaseYearDeclaration\BaseYearDeclarationId;
use App\CarbonFootprint\Domain\Model\BaseYearDeclaration\BaseYearDeclarationRepository;
use App\CarbonFootprint\Domain\Model\CapitalGood\CapitalGoodRepository;
use App\CarbonFootprint\Domain\Model\CarbonFootprint\ActivityPlacement;
use App\CarbonFootprint\Domain\Model\CarbonFootprint\ActivityReference;
use App\CarbonFootprint\Domain\Model\CarbonFootprint\CarbonFootprint;
use App\CarbonFootprint\Domain\Model\CarbonFootprint\ExclusionReason;
use App\CarbonFootprint\Domain\Model\CarbonFootprint\MaterialityDecisionInput;
use App\CarbonFootprint\Domain\Model\CarbonFootprint\MaterialityVerdict;
use App\CarbonFootprint\Domain\Model\CarbonFootprint\Source;
use App\CarbonFootprint\Domain\Model\CarbonFootprintReport\CarbonFootprintReport;
use App\CarbonFootprint\Domain\Model\CarbonFootprintReport\CarbonFootprintReportId;
use App\CarbonFootprint\Domain\Model\CarbonFootprintReport\CarbonFootprintReportRepository;
use App\CarbonFootprint\Domain\Model\CarbonFootprintReport\CarbonFootprintReportSectionKey;
use App\CarbonFootprint\Domain\Model\CarbonFootprintReport\CarbonFootprintReportSubjectType;
use App\CarbonFootprint\Domain\Model\CateringItem\CateringItemRepository;
use App\CarbonFootprint\Domain\Model\Combustible\CombustibleId;
use App\CarbonFootprint\Domain\Model\Combustible\CombustibleRepository;
use App\CarbonFootprint\Domain\Model\CompanyCarbonFootprint\CompanyCarbonFootprint;
use App\CarbonFootprint\Domain\Model\CompanyCarbonFootprint\CompanyCarbonFootprintId;
use App\CarbonFootprint\Domain\Model\CompanyCarbonFootprint\CompanyCarbonFootprintRepository;
use App\CarbonFootprint\Domain\Model\Contest\Contest;
use App\CarbonFootprint\Domain\Model\Contest\ContestAwardMode;
use App\CarbonFootprint\Domain\Model\Contest\ContestHostReference;
use App\CarbonFootprint\Domain\Model\Contest\ContestHostType;
use App\CarbonFootprint\Domain\Model\Contest\ContestId;
use App\CarbonFootprint\Domain\Model\Contest\ContestParticipationMode;
use App\CarbonFootprint\Domain\Model\Contest\ContestRepository;
use App\CarbonFootprint\Domain\Model\ContestEntry\ContestEntry;
use App\CarbonFootprint\Domain\Model\ContestEntry\ContestEntryId;
use App\CarbonFootprint\Domain\Model\ContestEntry\ContestEntryRepository;
use App\CarbonFootprint\Domain\Model\EconomicSector\EconomicSectorRepository;
use App\CarbonFootprint\Domain\Model\ElectricityMarketer\ElectricityMarketerId;
use App\CarbonFootprint\Domain\Model\ElectricityMarketer\ElectricityMarketerRepository;
use App\CarbonFootprint\Domain\Model\ElectricityMix\ElectricityMixRepository;
use App\CarbonFootprint\Domain\Model\EmissionFactor\EmissionFactor;
use App\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupRepository;
use App\CarbonFootprint\Domain\Model\Emissions;
use App\CarbonFootprint\Domain\Model\EmployeeContribution\EmployeeContribution;
use App\CarbonFootprint\Domain\Model\EmployeeContribution\EmployeeContributionId;
use App\CarbonFootprint\Domain\Model\EmployeeContribution\EmployeeContributionRepository;
use App\CarbonFootprint\Domain\Model\EmployeeContribution\EmployeeContributionStatus;
use App\CarbonFootprint\Domain\Model\EventCarbonFootprint\EventCarbonFootprintId;
use App\CarbonFootprint\Domain\Model\EventCarbonFootprint\EventCarbonFootprintRepository;
use App\CarbonFootprint\Domain\Model\EventCarbonFootprint\Phase;
use App\CarbonFootprint\Domain\Model\GdOFactor\GdOFactorRepository;
use App\CarbonFootprint\Domain\Model\Geo\DistanceSource;
use App\CarbonFootprint\Domain\Model\Geo\TravelMode;
use App\CarbonFootprint\Domain\Model\MachineryFuel\MachineryFuelRepository;
use App\CarbonFootprint\Domain\Model\Material\MaterialRepository;
use App\CarbonFootprint\Domain\Model\MerchandisingItem\MerchandisingItemRepository;
use App\CarbonFootprint\Domain\Model\MitigationAction\MitigationActionFilter;
use App\CarbonFootprint\Domain\Model\MitigationAction\MitigationActionId;
use App\CarbonFootprint\Domain\Model\MitigationAction\MitigationActionRepository;
use App\CarbonFootprint\Domain\Model\MitigationAction\MitigationActionTranslation;
use App\CarbonFootprint\Domain\Model\MitigationMeasure\MitigationMeasureId;
use App\CarbonFootprint\Domain\Model\MitigationMeasure\MitigationMeasureRepository;
use App\CarbonFootprint\Domain\Model\MitigationMeasureCategory\MitigationMeasureCategoryId;
use App\CarbonFootprint\Domain\Model\MitigationMeasureCategory\MitigationMeasureCategoryRepository;
use App\CarbonFootprint\Domain\Model\Mobility\Mobility;
use App\CarbonFootprint\Domain\Model\Mobility\MobilityFilter;
use App\CarbonFootprint\Domain\Model\Mobility\MobilityId;
use App\CarbonFootprint\Domain\Model\Mobility\MobilityRepository;
use App\CarbonFootprint\Domain\Model\OperatorContribution\OperatorContribution;
use App\CarbonFootprint\Domain\Model\OperatorContribution\OperatorContributionId;
use App\CarbonFootprint\Domain\Model\OperatorContribution\OperatorContributionRepository;
use App\CarbonFootprint\Domain\Model\OrganizationalCarbonFootprint\IntensityDenominators;
use App\CarbonFootprint\Domain\Model\OrganizationalCarbonFootprint\IntensityIndicator;
use App\CarbonFootprint\Domain\Model\OrganizationalCarbonFootprint\OrganizationalCarbonFootprintStatus;
use App\CarbonFootprint\Domain\Model\OrganizationalCarbonFootprint\Scope;
use App\CarbonFootprint\Domain\Model\OrganizationalEmployeeContribution\CommuteAnswer;
use App\CarbonFootprint\Domain\Model\OrganizationalEmployeeContribution\OrganizationalEmployeeContribution;
use App\CarbonFootprint\Domain\Model\OrganizationalEmployeeContribution\OrganizationalEmployeeContributionId;
use App\CarbonFootprint\Domain\Model\OrganizationalEmployeeContribution\OrganizationalEmployeeContributionRepository;
use App\CarbonFootprint\Domain\Model\OrganizationalEmployeeContribution\TripAnswer;
use App\CarbonFootprint\Domain\Model\OrganizationalProviderContribution\OrganizationalProviderContribution;
use App\CarbonFootprint\Domain\Model\OrganizationalProviderContribution\OrganizationalProviderContributionId;
use App\CarbonFootprint\Domain\Model\OrganizationalProviderContribution\OrganizationalProviderContributionRepository;
use App\CarbonFootprint\Domain\Model\OrganizationalProviderContribution\ProviderContributionMode;
use App\CarbonFootprint\Domain\Model\OvernightStay\OvernightStayRepository;
use App\CarbonFootprint\Domain\Model\Process\ProcessRepository;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprint\PropertyCarbonFootprint;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprint\PropertyCarbonFootprintId;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprint\PropertyCarbonFootprintRepository;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprintCertificate\PropertyCarbonFootprintCertificate;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprintCertificate\PropertyCarbonFootprintCertificateId;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprintCertificate\PropertyCarbonFootprintCertificateRepository;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprintCertificate\PropertyCarbonFootprintCertificateStatus;
use App\CarbonFootprint\Domain\Model\PropertyCarbonFootprintCertificate\PropertyCarbonFootprintCertificateStorage;
use App\CarbonFootprint\Domain\Model\ProviderContribution\ProviderContribution;
use App\CarbonFootprint\Domain\Model\ProviderContribution\ProviderContributionId;
use App\CarbonFootprint\Domain\Model\ProviderContribution\ProviderContributionRepository;
use App\CarbonFootprint\Domain\Model\ProviderContribution\ProviderContributionStatus;
use App\CarbonFootprint\Domain\Model\PublicLanding\PublicLanding;
use App\CarbonFootprint\Domain\Model\PublicLanding\PublicLandingId;
use App\CarbonFootprint\Domain\Model\PublicLanding\PublicLandingOwnerType;
use App\CarbonFootprint\Domain\Model\PublicLanding\PublicLandingRepository;
use App\CarbonFootprint\Domain\Model\PurchaseService\PurchaseServiceId;
use App\CarbonFootprint\Domain\Model\PurchaseService\PurchaseServiceRepository;
use App\CarbonFootprint\Domain\Model\Quantity;
use App\CarbonFootprint\Domain\Model\RefrigerantGas\RefrigerantGasRepository;
use App\CarbonFootprint\Domain\Model\SectorBenchmark\SectorBenchmark;
use App\CarbonFootprint\Domain\Model\SectorBenchmark\SectorBenchmarkId;
use App\CarbonFootprint\Domain\Model\SectorBenchmark\SectorBenchmarkRepository;
use App\CarbonFootprint\Domain\Model\SectorBenchmark\SectorBenchmarkStatistics;
use App\CarbonFootprint\Domain\Model\Transport\TransportRepository;
use App\CarbonFootprint\Domain\Model\Transport\Vehicle;
use App\CarbonFootprint\Domain\Model\Trip\LegKind;
use App\CarbonFootprint\Domain\Model\Trip\ResolvedLeg;
use App\CarbonFootprint\Domain\Model\Trip\TripWaypoint;
use App\CarbonFootprint\Domain\Model\TripCalculation\TripCalculationRepository;
use App\CarbonFootprint\Domain\Model\TripCalculationLink\TripCalculationLink;
use App\CarbonFootprint\Domain\Model\TripCalculationLink\TripCalculationLinkId;
use App\CarbonFootprint\Domain\Model\TripCalculationLink\TripCalculationLinkRepository;
use App\CarbonFootprint\Domain\Model\TripCalculationLink\TripCalculationScope;
use App\CarbonFootprint\Domain\Model\TripCalculationLink\TripDestinationMode;
use App\CarbonFootprint\Domain\Model\Unit;
use App\CarbonFootprint\Domain\Model\UseProfile\UseProfileRepository;
use App\CarbonFootprint\Domain\Model\Waste\WasteId;
use App\CarbonFootprint\Domain\Model\Waste\WasteRepository;
use App\EventOperations\Domain\Model\Event\EventId;
use App\EventOperations\Domain\Model\Event\EventRepository;
use App\EventOperations\Domain\Model\Provider\ProviderId;
use App\EventOperations\Domain\Model\Provider\ProviderRepository;
use App\HumanResources\Domain\Model\Employee\EmployeeId;
use App\Property\Domain\Model\Company\CompanyId;
use App\Property\Domain\Model\Country\CountryId;
use App\Property\Domain\Model\Country\CountryRepository;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyInfo;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Security\Domain\Model\Account\AccountFeatures;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\UserId;
use App\Security\Domain\Model\User\UserRepository;
use App\Shared\Domain\Model\Consent\ConsentProof;
use App\Shared\Domain\Model\Geo\GeoBounds;
use App\Shared\Domain\Model\Geo\PlaceFinder;
use App\Shared\Domain\Model\Locale\Locale;
use App\Tests\Acceptance\Shared\AcceptanceClient;
use App\Tests\Acceptance\Shared\CsrfTokenInSessionTrait;
use App\Tests\Unit\Balance\Domain\Model\Project\ProjectMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\CapitalGood\CapitalGoodMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\CarbonFootprintReport\CarbonFootprintReportMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\CateringItem\CateringItemMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\Combustible\CombustibleMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\CompanyCarbonFootprint\CompanyCarbonFootprintMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\EconomicSector\EconomicSectorMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\ElectricityMarketer\ElectricityMarketerMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\ElectricityMix\ElectricityMixMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\EventCarbonFootprint\EventCarbonFootprintMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\GdOFactor\GdOFactorMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\MachineryFuel\MachineryFuelMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\Material\MaterialMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\MerchandisingItem\MerchandisingItemMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\MitigationAction\MitigationActionMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\MitigationMeasure\MitigationMeasureMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\MitigationMeasureCategory\MitigationMeasureCategoryMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\Mobility\MobilityMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\OvernightStay\OvernightStayMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\Process\ProcessMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\PropertyCarbonFootprint\PropertyCarbonFootprintMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\PurchaseService\PurchaseServiceMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\RefrigerantGas\RefrigerantGasMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\Transport\TransportMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\TripCalculation\TripCalculationMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\UseProfile\UseProfileMother;
use App\Tests\Unit\CarbonFootprint\Domain\Model\Waste\WasteMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Model\Consent\ConsentProofMother;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class CarbonFootprintContext implements Context
{
    use CsrfTokenInSessionTrait;

    private AcceptanceClient $client;

    public function __construct(
        KernelBrowser $kernelBrowser,
    ) {
        $this->client = AcceptanceClient::instance($kernelBrowser);
    }

    public function getMaterialRepository(): MaterialRepository
    {
        return $this->client->getContainer()->get(MaterialRepository::class);
    }

    public function getMerchandisingItemRepository(): MerchandisingItemRepository
    {
        return $this->client->getContainer()->get(MerchandisingItemRepository::class);
    }

    public function getPurchaseServiceRepository(): PurchaseServiceRepository
    {
        return $this->client->getContainer()->get(PurchaseServiceRepository::class);
    }

    public function getCapitalGoodRepository(): CapitalGoodRepository
    {
        return $this->client->getContainer()->get(CapitalGoodRepository::class);
    }

    public function getUseProfileRepository(): UseProfileRepository
    {
        return $this->client->getContainer()->get(UseProfileRepository::class);
    }

    public function getProcessRepository(): ProcessRepository
    {
        return $this->client->getContainer()->get(ProcessRepository::class);
    }

    public function getEconomicSectorRepository(): EconomicSectorRepository
    {
        return $this->client->getContainer()->get(EconomicSectorRepository::class);
    }

    public function getCateringItemRepository(): CateringItemRepository
    {
        return $this->client->getContainer()->get(CateringItemRepository::class);
    }

    public function getCombustibleRepository(): CombustibleRepository
    {
        return $this->client->getContainer()->get(CombustibleRepository::class);
    }

    public function getTransportRepository(): TransportRepository
    {
        return $this->client->getContainer()->get(TransportRepository::class);
    }

    public function getEmissionFactorGroupRepository(): EmissionFactorGroupRepository
    {
        return $this->client->getContainer()->get(EmissionFactorGroupRepository::class);
    }

    public function getElectricityMarketerRepository(): ElectricityMarketerRepository
    {
        return $this->client->getContainer()->get(ElectricityMarketerRepository::class);
    }

    public function getElectricityMixRepository(): ElectricityMixRepository
    {
        return $this->client->getContainer()->get(ElectricityMixRepository::class);
    }

    public function getRefrigerantGasRepository(): RefrigerantGasRepository
    {
        return $this->client->getContainer()->get(RefrigerantGasRepository::class);
    }

    public function getGdOFactorRepository(): GdOFactorRepository
    {
        return $this->client->getContainer()->get(GdOFactorRepository::class);
    }

    public function getMachineryFuelRepository(): MachineryFuelRepository
    {
        return $this->client->getContainer()->get(MachineryFuelRepository::class);
    }

    public function getMobilityRepository(): MobilityRepository
    {
        return $this->client->getContainer()->get(MobilityRepository::class);
    }

    public function getWasteRepository(): WasteRepository
    {
        return $this->client->getContainer()->get(WasteRepository::class);
    }

    public function getEventCarbonFootprintRepository(): EventCarbonFootprintRepository
    {
        return $this->client->getContainer()->get(EventCarbonFootprintRepository::class);
    }

    public function getProviderContributionRepository(): ProviderContributionRepository
    {
        return $this->client->getContainer()->get(ProviderContributionRepository::class);
    }

    public function getEmployeeContributionRepository(): EmployeeContributionRepository
    {
        return $this->client->getContainer()->get(EmployeeContributionRepository::class);
    }

    public function getAttendeeSurveyRepository(): AttendeeSurveyRepository
    {
        return $this->client->getContainer()->get(AttendeeSurveyRepository::class);
    }

    public function getAttendeeSurveyResponseRepository(): AttendeeSurveyResponseRepository
    {
        return $this->client->getContainer()->get(AttendeeSurveyResponseRepository::class);
    }

    private function ensureDefaultEmissionFactorGroupExists(): void
    {
        $repository = $this->getEmissionFactorGroupRepository();

        if (null !== $repository->find(EmissionFactorGroupMother::default()->id())) {
            return;
        }

        $repository->add(EmissionFactorGroupMother::default());
    }

    #[Given('event carbon footprint for event :eventId of account :account exists')]
    public function eventCarbonFootprintForEventOfAccountExists(string $eventId, string $account): void
    {
        $eventCarbonFootprint = EventCarbonFootprintMother::fromEventIdAndAccount($eventId, $account);

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('material :name with id :id exists')]
    public function materialWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $material = MaterialMother::fromNameAndId($name, $id);

        $this->getMaterialRepository()->add($material);
    }

    #[Given('material :name with id :id and emission factor for year :year exists')]
    public function materialWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $material = MaterialMother::fromNameAndId($name, $id);

        $ef = new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        );
        $material->setEmissionFactor($ef, $ef);

        $this->getMaterialRepository()->add($material);
    }

    #[Given('merchandising item :name with id :id exists')]
    public function merchandisingItemWithIdExists(string $name, string $id): void
    {
        $merchandisingItem = MerchandisingItemMother::fromNameAndId($name, $id);

        $this->getMerchandisingItemRepository()->add($merchandisingItem);
    }

    #[Given('purchase service :name with id :id exists')]
    public function purchaseServiceWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $purchaseService = PurchaseServiceMother::fromNameAndId($name, $id);

        $this->getPurchaseServiceRepository()->add($purchaseService);
    }

    #[Given('purchase service :name with id :id and emission factor for year :year exists')]
    public function purchaseServiceWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $purchaseService = PurchaseServiceMother::fromNameAndId($name, $id);

        $purchaseService->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: $purchaseService->unit(),
            source: 'IPCC',
        ));

        $this->getPurchaseServiceRepository()->add($purchaseService);
    }

    #[Given('capital good :name with id :id exists')]
    public function capitalGoodWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $capitalGood = CapitalGoodMother::fromNameAndId($name, $id);

        $this->getCapitalGoodRepository()->add($capitalGood);
    }

    #[Given('capital good :name with id :id and emission factor for year :year exists')]
    public function capitalGoodWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $capitalGood = CapitalGoodMother::fromNameAndId($name, $id);

        $capitalGood->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: $capitalGood->unit(),
            source: 'IPCC',
        ));

        $this->getCapitalGoodRepository()->add($capitalGood);
    }

    #[Given('use profile :name with id :id exists')]
    public function useProfileWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $useProfile = UseProfileMother::fromNameAndId($name, $id);

        $this->getUseProfileRepository()->add($useProfile);
    }

    #[Given('use profile :name with id :id and emission factor for year :year exists')]
    public function useProfileWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $useProfile = UseProfileMother::fromNameAndId($name, $id);

        $useProfile->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: $useProfile->unit(),
            source: 'IPCC',
        ));

        $this->getUseProfileRepository()->add($useProfile);
    }

    #[Given('economic sector :name with id :id exists')]
    public function economicSectorWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $economicSector = EconomicSectorMother::fromNameAndId($name, $id);

        $this->getEconomicSectorRepository()->add($economicSector);
    }

    #[Given('economic sector :name with id :id and classification code :code exists')]
    public function economicSectorWithClassificationCodeExists(string $name, string $id, string $code): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $economicSector = EconomicSectorMother::from(name: $name, id: $id, classificationCode: $code);

        $this->getEconomicSectorRepository()->add($economicSector);
    }

    #[Given('economic sector :name with id :id and emission factor for year :year exists')]
    public function economicSectorWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $economicSector = EconomicSectorMother::fromNameAndId($name, $id);

        $economicSector->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: $economicSector->unit(),
            source: 'IPCC',
        ));

        $this->getEconomicSectorRepository()->add($economicSector);
    }

    #[Given('process :name with id :id exists')]
    public function processWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $process = ProcessMother::fromNameAndId($name, $id);

        $this->getProcessRepository()->add($process);
    }

    #[Given('process :name with id :id and emission factor for year :year exists')]
    public function processWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $process = ProcessMother::fromNameAndId($name, $id);

        $process->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: $process->unit(),
            source: 'IPCC',
        ));

        $this->getProcessRepository()->add($process);
    }

    #[Given('catering item :name with id :id exists')]
    public function cateringItemWithIdExists(string $name, string $id): void
    {
        $cateringItem = CateringItemMother::fromNameAndId($name, $id);

        $this->getCateringItemRepository()->add($cateringItem);
    }

    #[Given('combustible :name with id :id exists')]
    public function combustibleWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $combustible = CombustibleMother::fromNameAndId($name, $id);

        $this->getCombustibleRepository()->add($combustible);
    }

    #[Given('combustible :name with id :id and emission factor for year :year exists')]
    public function combustibleWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $combustible = CombustibleMother::fromNameAndId($name, $id);

        $combustible->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getCombustibleRepository()->add($combustible);
    }

    #[Given('combustible :name with id :id and emission factor with well-to-tank for year :year exists')]
    public function combustibleWithWellToTankEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $combustible = CombustibleMother::fromNameAndId($name, $id);

        $combustible->setEmissionFactor(
            new EmissionFactor(
                co2eq: '1.5',
                co2: '1.0',
                ch4: '0.2',
                n2o: '0.3',
                year: (int) $year,
                emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
                source: 'IPCC',
            ),
            $this->wellToTankEmissionFactor((int) $year),
        );

        $this->getCombustibleRepository()->add($combustible);
    }

    #[Given('emission factor group :name with id :id exists')]
    public function emissionFactorGroupWithIdExists(string $name, string $id): void
    {
        $emissionFactorGroup = EmissionFactorGroupMother::fromNameAndId($name, $id);

        $this->getEmissionFactorGroupRepository()->add($emissionFactorGroup);
    }

    #[Given('transport :name with id :id exists')]
    public function transportWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $transport = TransportMother::fromNameAndId($name, $id);

        $this->getTransportRepository()->add($transport);
    }

    #[Given('transport :name with id :id and emission factor for year :year exists')]
    public function transportWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $transport = TransportMother::fromNameAndId($name, $id);

        $transport->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getTransportRepository()->add($transport);
    }

    #[Given('transport :name with id :id in unit :unit with vehicle :vehicle and emission factor for year :year exists')]
    public function transportWithUnitVehicleAndEmissionFactorExists(string $name, string $id, string $unit, string $vehicle, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $transport = TransportMother::from($name, $id, Unit::from($unit), Vehicle::from($vehicle));

        $transport->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: $transport->unit(),
            source: 'IPCC',
        ));

        $this->getTransportRepository()->add($transport);
    }

    #[Given('electricity marketer :name with id :id exists')]
    public function electricityMarketerWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $electricityMarketer = ElectricityMarketerMother::fromNameAndId($name, $id);

        $this->getElectricityMarketerRepository()->add($electricityMarketer);
    }

    #[Given('electricity marketer :name with id :id and emission factor for year :year exists')]
    public function electricityMarketerWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $electricityMarketer = ElectricityMarketerMother::fromNameAndId($name, $id);

        $electricityMarketer->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getElectricityMarketerRepository()->add($electricityMarketer);
    }

    #[Given('electricity marketer :name with id :id and emission factor with well-to-tank for year :year exists')]
    public function electricityMarketerWithWellToTankEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $electricityMarketer = ElectricityMarketerMother::fromNameAndId($name, $id);

        $electricityMarketer->setEmissionFactor(
            new EmissionFactor(
                co2eq: '1.5',
                co2: '1.0',
                ch4: '0.2',
                n2o: '0.3',
                year: (int) $year,
                emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
                source: 'IPCC',
            ),
            $this->wellToTankEmissionFactor((int) $year),
        );

        $this->getElectricityMarketerRepository()->add($electricityMarketer);
    }

    #[Given('electricity mix for country :country with id :id exists')]
    public function electricityMixWithIdExists(string $country, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $electricityMix = ElectricityMixMother::fromCountryAndId($country, $id);

        $this->getElectricityMixRepository()->add($electricityMix);
    }

    #[Given('electricity mix for country :country with id :id and emission factor for year :year exists')]
    public function electricityMixWithEmissionFactorExists(string $country, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $electricityMix = ElectricityMixMother::fromCountryAndId($country, $id);

        $electricityMix->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getElectricityMixRepository()->add($electricityMix);
    }

    #[Given('electricity mix for country :country with id :id and emission factor :co2eq for year :year exists')]
    public function electricityMixWithGivenEmissionFactorExists(string $country, string $id, string $co2eq, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $electricityMix = ElectricityMixMother::fromCountryAndId($country, $id);

        $electricityMix->setEmissionFactor(new EmissionFactor(
            co2eq: $co2eq,
            co2: $co2eq,
            ch4: '0',
            n2o: '0',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getElectricityMixRepository()->add($electricityMix);
    }

    #[Given('electricity mix for country :country with id :id and emission factor with well-to-tank for year :year exists')]
    public function electricityMixWithWellToTankEmissionFactorExists(string $country, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $electricityMix = ElectricityMixMother::fromCountryAndId($country, $id);

        $electricityMix->setEmissionFactor(
            new EmissionFactor(
                co2eq: '1.5',
                co2: '1.0',
                ch4: '0.2',
                n2o: '0.3',
                year: (int) $year,
                emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
                source: 'IPCC',
            ),
            $this->wellToTankEmissionFactor((int) $year),
        );

        $this->getElectricityMixRepository()->add($electricityMix);
    }

    #[Given('refrigerant gas :name with id :id exists')]
    public function refrigerantGasWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $refrigerantGas = RefrigerantGasMother::fromNameAndId($name, $id);

        $this->getRefrigerantGasRepository()->add($refrigerantGas);
    }

    #[Given('refrigerant gas :name with id :id and emission factor for year :year exists')]
    public function refrigerantGasWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $refrigerantGas = RefrigerantGasMother::fromNameAndId($name, $id);

        $refrigerantGas->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getRefrigerantGasRepository()->add($refrigerantGas);
    }

    #[Given('gdo factor :name with id :id exists')]
    public function gdOFactorWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $gdOFactor = GdOFactorMother::fromNameAndId($name, $id);

        $this->getGdOFactorRepository()->add($gdOFactor);
    }

    #[Given('gdo factor :name with id :id and emission factor for year :year exists')]
    public function gdOFactorWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $gdOFactor = GdOFactorMother::fromNameAndId($name, $id);

        $gdOFactor->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getGdOFactorRepository()->add($gdOFactor);
    }

    #[Given('gdo factor :name with id :id and emission factor with well-to-tank for year :year exists')]
    public function gdOFactorWithWellToTankEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $gdOFactor = GdOFactorMother::fromNameAndId($name, $id);

        $gdOFactor->setEmissionFactor(
            new EmissionFactor(
                co2eq: '1.5',
                co2: '1.0',
                ch4: '0.2',
                n2o: '0.3',
                year: (int) $year,
                emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
                source: 'IPCC',
            ),
            $this->wellToTankEmissionFactor((int) $year),
        );

        $this->getGdOFactorRepository()->add($gdOFactor);
    }

    #[Given('machinery fuel :name with id :id exists')]
    public function machineryFuelWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $machineryFuel = MachineryFuelMother::fromNameAndId($name, $id);

        $this->getMachineryFuelRepository()->add($machineryFuel);
    }

    #[Given('machinery fuel :name with id :id and emission factor for year :year exists')]
    public function machineryFuelWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $machineryFuel = MachineryFuelMother::fromNameAndId($name, $id);

        $machineryFuel->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getMachineryFuelRepository()->add($machineryFuel);
    }

    #[Given('machinery fuel :name with id :id and emission factor with well-to-tank for year :year exists')]
    public function machineryFuelWithWellToTankEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $machineryFuel = MachineryFuelMother::fromNameAndId($name, $id);

        $machineryFuel->setEmissionFactor(
            new EmissionFactor(
                co2eq: '1.5',
                co2: '1.0',
                ch4: '0.2',
                n2o: '0.3',
                year: (int) $year,
                emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
                source: 'IPCC',
            ),
            $this->wellToTankEmissionFactor((int) $year),
        );

        $this->getMachineryFuelRepository()->add($machineryFuel);
    }

    #[Given('mobility :name with id :id exists')]
    public function mobilityWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $mobility = MobilityMother::fromNameAndId($name, $id);

        $this->getMobilityRepository()->add($mobility);
    }

    #[Given('mobility :name with id :id and travel mode :travelMode exists')]
    public function mobilityWithIdAndTravelModeExists(string $name, string $id, string $travelMode): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $mobility = MobilityMother::fromNameIdAndTravelMode($name, $id, TravelMode::from($travelMode));

        $this->getMobilityRepository()->add($mobility);
    }

    #[Then('mobility :id has travel mode :travelMode')]
    public function mobilityHasTravelMode(string $id, string $travelMode): void
    {
        $mobility = $this->getMobilityRepository()->find(new MobilityId($id));

        Assert::assertNotNull($mobility);
        Assert::assertSame(TravelMode::from($travelMode), $mobility->travelMode());
    }

    #[Then('mobility :id has no travel mode')]
    public function mobilityHasNoTravelMode(string $id): void
    {
        $mobility = $this->getMobilityRepository()->find(new MobilityId($id));

        Assert::assertNotNull($mobility);
        Assert::assertNull($mobility->travelMode());
    }

    #[Then('mobility named :name has travel mode :travelMode')]
    public function mobilityNamedHasTravelMode(string $name, string $travelMode): void
    {
        Assert::assertSame(TravelMode::from($travelMode), $this->findMobilityByName($name)->travelMode());
    }

    #[Then('mobility named :name has no travel mode')]
    public function mobilityNamedHasNoTravelMode(string $name): void
    {
        Assert::assertNull($this->findMobilityByName($name)->travelMode());
    }

    private function findMobilityByName(string $name): Mobility
    {
        $mobilities = $this->getMobilityRepository()->findByFilter(new MobilityFilter(name: $name));

        Assert::assertCount(1, $mobilities);

        $mobility = reset($mobilities);

        Assert::assertInstanceOf(Mobility::class, $mobility);

        return $mobility;
    }

    #[Given('mobility :name with id :id and emission factor for year :year exists')]
    public function mobilityWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $mobility = MobilityMother::fromNameAndId($name, $id);

        $mobility->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: Unit::Kilometer,
            source: 'IPCC',
        ));

        $this->getMobilityRepository()->add($mobility);
    }

    #[Given('mobility :name with id :id and emission factor for the current year exists')]
    public function mobilityWithEmissionFactorForTheCurrentYearExists(string $name, string $id): void
    {
        $this->mobilityWithEmissionFactorExists($name, $id, (new \DateTimeImmutable('NOW'))->format('Y'));
    }

    #[Given('waste :name with id :id exists')]
    public function wasteWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $waste = WasteMother::fromNameAndId($name, $id);

        $this->getWasteRepository()->add($waste);
    }

    #[Given('waste :name with id :id and emission factor for year :year exists')]
    public function wasteWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $waste = WasteMother::fromNameAndId($name, $id);

        $waste->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'IPCC',
        ));

        $this->getWasteRepository()->add($waste);
    }

    public function getOvernightStayRepository(): OvernightStayRepository
    {
        return $this->client->getContainer()->get(OvernightStayRepository::class);
    }

    #[Given('overnight stay :name with id :id exists')]
    public function overnightStayWithIdExists(string $name, string $id): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $overnightStay = OvernightStayMother::fromNameAndId($name, $id);

        $this->getOvernightStayRepository()->add($overnightStay);
    }

    #[Given('overnight stay :name with id :id and emission factor for year :year exists')]
    public function overnightStayWithEmissionFactorExists(string $name, string $id, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $overnightStay = OvernightStayMother::fromNameAndId($name, $id);

        $overnightStay->setEmissionFactor(new EmissionFactor(
            co2eq: '1.5',
            co2: '1.0',
            ch4: '0.2',
            n2o: '0.3',
            year: (int) $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            unit: Unit::Pernoctacion,
            source: 'IPCC',
        ));

        $this->getOvernightStayRepository()->add($overnightStay);
    }

    #[Given('overnight stay :name with id :id and emission factor for the current year exists')]
    public function overnightStayWithEmissionFactorForTheCurrentYearExists(string $name, string $id): void
    {
        $this->overnightStayWithEmissionFactorExists($name, $id, (new \DateTimeImmutable('NOW'))->format('Y'));
    }

    #[Given('event carbon footprint with id :id for event :eventId of account :account with materials answered exists')]
    public function eventCarbonFootprintWithIdForEventOfAccountWithMaterialsAnsweredExists(string $id, string $eventId, string $account): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $eventCarbonFootprint = EventCarbonFootprintMother::from(eventId: $eventId, id: $id, accountId: $account);
        $eventCarbonFootprint->answerPhase(Phase::Materials);

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('event carbon footprint with id :id for event :eventId of account :account with breakdown answered exists')]
    public function eventCarbonFootprintWithIdForEventOfAccountWithBreakdownAnsweredExists(string $id, string $eventId, string $account): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $eventCarbonFootprint = EventCarbonFootprintMother::from(eventId: $eventId, id: $id, accountId: $account);
        $eventCarbonFootprint->answerPhase(Phase::Materials);
        $eventCarbonFootprint->answerPhase(Phase::Assembly);
        $eventCarbonFootprint->answerPhase(Phase::Celebration);
        $eventCarbonFootprint->answerPhase(Phase::Breakdown);

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('event carbon footprint with id :id for event :eventId of account :account with providers answered exists')]
    public function eventCarbonFootprintWithIdForEventOfAccountWithProvidersAnsweredExists(string $id, string $eventId, string $account): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $eventCarbonFootprint = EventCarbonFootprintMother::from(eventId: $eventId, id: $id, accountId: $account);
        $eventCarbonFootprint->answerPhase(Phase::Materials);
        $eventCarbonFootprint->answerPhase(Phase::Assembly);
        $eventCarbonFootprint->answerPhase(Phase::Celebration);
        $eventCarbonFootprint->answerPhase(Phase::Breakdown);
        $eventCarbonFootprint->answerProviders();

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('event carbon footprint with id :id for event :eventId of account :account with employees answered exists')]
    public function eventCarbonFootprintWithIdForEventOfAccountWithEmployeesAnsweredExists(string $id, string $eventId, string $account): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $eventCarbonFootprint = EventCarbonFootprintMother::from(eventId: $eventId, id: $id, accountId: $account);
        $eventCarbonFootprint->answerPhase(Phase::Materials);
        $eventCarbonFootprint->answerPhase(Phase::Assembly);
        $eventCarbonFootprint->answerPhase(Phase::Celebration);
        $eventCarbonFootprint->answerPhase(Phase::Breakdown);
        $eventCarbonFootprint->answerProviders();
        $eventCarbonFootprint->answerEmployees();

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('event carbon footprint with id :id for event :eventId of account :account completed exists')]
    public function eventCarbonFootprintWithIdForEventOfAccountCompletedExists(string $id, string $eventId, string $account): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $eventCarbonFootprint = EventCarbonFootprintMother::from(eventId: $eventId, id: $id, accountId: $account);
        $eventCarbonFootprint->answerPhase(Phase::Materials);
        $eventCarbonFootprint->answerPhase(Phase::Assembly);
        $eventCarbonFootprint->answerPhase(Phase::Celebration);
        $eventCarbonFootprint->answerPhase(Phase::Breakdown);
        $eventCarbonFootprint->complete(totalEmissions: new Emissions(), emissionsPerAttendee: new Emissions());

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('provider contribution with id :id for event carbon footprint :eventCarbonFootprintId and provider :providerId of account :account with token :token exists')]
    public function providerContributionWithIdExists(string $id, string $eventCarbonFootprintId, string $providerId, string $account, string $token): void
    {
        $providerContribution = new ProviderContribution(new ProviderContributionId($id));
        $providerContribution->register(
            eventCarbonFootprintId: new EventCarbonFootprintId($eventCarbonFootprintId),
            accountId: new AccountId($account),
            providerId: new ProviderId($providerId),
            token: $token,
            companyName: 'Provider Company',
        );

        $this->getProviderContributionRepository()->add($providerContribution);
    }

    #[Given('employee contribution with id :id for event carbon footprint :eventCarbonFootprintId and employee :employeeId of account :account with token :token exists')]
    public function employeeContributionWithIdExists(string $id, string $eventCarbonFootprintId, string $employeeId, string $account, string $token): void
    {
        $employeeContribution = new EmployeeContribution(new EmployeeContributionId($id));
        $employeeContribution->register(
            eventCarbonFootprintId: new EventCarbonFootprintId($eventCarbonFootprintId),
            accountId: new AccountId($account),
            employeeId: new EmployeeId($employeeId),
            token: $token,
            employeeName: 'Employee Name',
        );

        $this->getEmployeeContributionRepository()->add($employeeContribution);
    }

    #[Given('provider :providerId has a linked user')]
    public function providerHasALinkedUser(string $providerId): void
    {
        $providerRepository = $this->client->getContainer()->get(ProviderRepository::class);
        $provider = $providerRepository->find(new ProviderId($providerId));

        Assert::assertNotNull($provider);

        $user = UserMother::fromUsernameAndRole('provider-' . $providerId . '@contribution.internal', Role::Provider);
        $this->client->getContainer()->get(UserRepository::class)->add($user);

        $provider->linkUser($user->id());
        $providerRepository->add($provider);
    }

    #[Given('provider contribution :id is ignored')]
    public function providerContributionIsIgnored(string $id): void
    {
        $providerContribution = $this->getProviderContributionRepository()->find(new ProviderContributionId($id));

        Assert::assertNotNull($providerContribution);

        $providerContribution->ignore();

        $this->getProviderContributionRepository()->add($providerContribution);
    }

    #[Then('provider contribution :id should have status :status')]
    public function providerContributionShouldHaveStatus(string $id, string $status): void
    {
        $providerContribution = $this->getProviderContributionRepository()->find(new ProviderContributionId($id));

        Assert::assertNotNull($providerContribution);
        Assert::assertSame($status, $providerContribution->status()->value);
    }

    #[Then('provider contribution :id should not have consent')]
    public function providerContributionShouldNotHaveConsent(string $id): void
    {
        $providerContribution = $this->getProviderContributionRepository()->find(new ProviderContributionId($id));

        Assert::assertNotNull($providerContribution);
        Assert::assertFalse($providerContribution->hasConsent());
    }

    #[Then('provider contribution :id should have company name :companyName')]
    public function providerContributionShouldHaveCompanyName(string $id, string $companyName): void
    {
        $providerContribution = $this->getProviderContributionRepository()->find(new ProviderContributionId($id));

        Assert::assertNotNull($providerContribution);
        Assert::assertSame($companyName, $providerContribution->companyName());
    }

    #[Then('employee contribution :id should not have consent')]
    public function employeeContributionShouldNotHaveConsent(string $id): void
    {
        $employeeContribution = $this->getEmployeeContributionRepository()->find(new EmployeeContributionId($id));

        Assert::assertNotNull($employeeContribution);
        Assert::assertFalse($employeeContribution->hasConsent());
    }

    #[Then('employee contribution :id should have consent')]
    public function employeeContributionShouldHaveConsent(string $id): void
    {
        $employeeContribution = $this->getEmployeeContributionRepository()->find(new EmployeeContributionId($id));

        Assert::assertNotNull($employeeContribution);
        Assert::assertTrue($employeeContribution->hasConsent());
    }

    #[Then('employee contribution :id should have status :status')]
    public function employeeContributionShouldHaveStatus(string $id, string $status): void
    {
        $employeeContribution = $this->getEmployeeContributionRepository()->find(new EmployeeContributionId($id));

        Assert::assertNotNull($employeeContribution);
        Assert::assertSame($status, $employeeContribution->status()->value);
    }

    #[Then('employee contribution :id should have :phase data with mobility :mobilityId, distance :distanceKm, occupants :occupants, days :days and hotel nights :hotelNights')]
    public function employeeContributionShouldHavePhaseData(string $id, string $phase, string $mobilityId, float $distanceKm, int $occupants, int $days, int $hotelNights): void
    {
        $employeeContribution = $this->getEmployeeContributionRepository()->find(new EmployeeContributionId($id));

        Assert::assertNotNull($employeeContribution);

        [$worked, $mobility, $distance, $vehicleOccupants, $phaseDays, $hotelNightsAnswered] = match ($phase) {
            'assembly' => [
                $employeeContribution->workedAssembly(),
                $employeeContribution->assemblyMobilityId(),
                $employeeContribution->assemblyDistanceKm(),
                $employeeContribution->assemblyVehicleOccupants(),
                $employeeContribution->assemblyDays(),
                $employeeContribution->assemblyHotelNights(),
            ],
            'celebration' => [
                $employeeContribution->workedCelebration(),
                $employeeContribution->celebrationMobilityId(),
                $employeeContribution->celebrationDistanceKm(),
                $employeeContribution->celebrationVehicleOccupants(),
                $employeeContribution->celebrationDays(),
                $employeeContribution->celebrationHotelNights(),
            ],
            'breakdown' => [
                $employeeContribution->workedBreakdown(),
                $employeeContribution->breakdownMobilityId(),
                $employeeContribution->breakdownDistanceKm(),
                $employeeContribution->breakdownVehicleOccupants(),
                $employeeContribution->breakdownDays(),
                $employeeContribution->breakdownHotelNights(),
            ],
            default => throw new \InvalidArgumentException(sprintf('Unknown phase "%s".', $phase)),
        };

        Assert::assertTrue($worked);
        Assert::assertNotNull($mobility);
        Assert::assertSame($mobilityId, $mobility->id());
        Assert::assertSame($distanceKm, $distance);
        Assert::assertSame($occupants, $vehicleOccupants);
        Assert::assertSame($days, $phaseDays);
        Assert::assertSame($hotelNights, $hotelNightsAnswered);
    }

    #[Then('employee contribution :id should have step status :status')]
    public function employeeContributionShouldHaveStepStatus(string $id, string $status): void
    {
        $employeeContribution = $this->getEmployeeContributionRepository()->find(new EmployeeContributionId($id));

        Assert::assertNotNull($employeeContribution);
        Assert::assertSame($status, $employeeContribution->stepStatus()->value);
    }

    #[Then('provider :providerId should have a linked user')]
    public function providerShouldHaveALinkedUser(string $providerId): void
    {
        $provider = $this->client->getContainer()->get(ProviderRepository::class)->find(new ProviderId($providerId));

        Assert::assertNotNull($provider);
        Assert::assertNotNull($provider->userId());
    }

    #[Given('event :id has :estimatedAttendees estimated attendees')]
    public function eventHasEstimatedAttendees(string $id, int $estimatedAttendees): void
    {
        $eventRepository = $this->client->getContainer()->get(EventRepository::class);
        $event = $eventRepository->find(new EventId($id));

        Assert::assertNotNull($event);

        $event->update(
            name: $event->name(),
            location: $event->location(),
            propertyId: $event->propertyId(),
            companyId: $event->companyId(),
            size: $event->size(),
            estimatedAttendees: $estimatedAttendees,
            sector: $event->sector(),
            typology: $event->typology(),
            assembly: $event->assembly(),
            celebration: $event->celebration(),
            breakdown: $event->breakdown(),
        );

        $eventRepository->add($event);
    }

    #[Given('attendee survey with id :id and token :token for event :eventId of account :account exists')]
    public function attendeeSurveyWithIdAndTokenForEventOfAccountExists(string $id, string $token, string $eventId, string $account): void
    {
        $attendeeSurvey = new AttendeeSurvey(new AttendeeSurveyId($id));
        $attendeeSurvey->register(
            eventId: new EventId($eventId),
            accountId: new AccountId($account),
            token: $token,
        );

        $this->getAttendeeSurveyRepository()->add($attendeeSurvey);
    }

    #[Given('attendee survey :id is closed with :realAttendees real attendees and confidence level :level')]
    public function attendeeSurveyIsClosedWithRealAttendeesAndConfidenceLevel(string $id, int $realAttendees, int $level): void
    {
        $attendeeSurvey = $this->getAttendeeSurveyRepository()->find(new AttendeeSurveyId($id));

        Assert::assertNotNull($attendeeSurvey);

        $confidenceLevel = ConfidenceLevel::from($level);
        $responsesCount = $this->getAttendeeSurveyResponseRepository()->countByAttendeeSurveyId($attendeeSurvey->id());
        $marginOfError = MarginOfError::calculate($responsesCount, $realAttendees, $confidenceLevel);

        $attendeeSurvey->close($realAttendees, $confidenceLevel, $marginOfError);

        $this->getAttendeeSurveyRepository()->add($attendeeSurvey);
    }

    #[Given('attendee survey :id has venue location :label at :latitude, :longitude')]
    public function attendeeSurveyHasVenueLocationAt(string $id, string $label, string $latitude, string $longitude): void
    {
        $attendeeSurvey = $this->getAttendeeSurveyRepository()->find(new AttendeeSurveyId($id));

        Assert::assertNotNull($attendeeSurvey);

        $eventId = $attendeeSurvey->eventId();

        Assert::assertNotNull($eventId);

        $eventRepository = $this->client->getContainer()->get(EventRepository::class);
        $event = $eventRepository->find($eventId);

        Assert::assertNotNull($event);

        $event->setVenueLocation('venue-' . $id, $label, (float) $latitude, (float) $longitude);

        $eventRepository->add($event);
    }

    #[Given('attendee survey response with id :id for attendee survey :attendeeSurveyId using mobility :mobilityId exists')]
    public function attendeeSurveyResponseWithIdForAttendeeSurveyUsingMobilityExists(string $id, string $attendeeSurveyId, string $mobilityId): void
    {
        $response = new AttendeeSurveyResponse(new AttendeeSurveyResponseId($id));
        $response->register(
            attendeeSurveyId: new AttendeeSurveyId($attendeeSurveyId),
            cameFromAnotherCity: true,
            origin: null,
            usedHotel: true,
            accommodation: null,
            hotelNights: 2,
            hotelPeople: 1,
            intercityRoundTrip: false,
            intercityTrips: 2,
            movedWithinCity: true,
            cityOrigin: null,
            cityRoundTrip: false,
            cityTrips: 2,
            legs: [
                new ResolvedLeg(
                    position: 1,
                    kind: LegKind::Intercity,
                    mobilityId: new MobilityId($mobilityId),
                    vehicleOccupants: 1,
                    origin: new TripWaypoint(),
                    destination: new TripWaypoint(),
                    distanceKm: 100.0,
                    distanceSource: DistanceSource::Manual,
                ),
                new ResolvedLeg(
                    position: 1,
                    kind: LegKind::City,
                    mobilityId: new MobilityId($mobilityId),
                    vehicleOccupants: 1,
                    origin: new TripWaypoint(),
                    destination: new TripWaypoint(),
                    distanceKm: 10.0,
                    distanceSource: DistanceSource::Manual,
                ),
            ],
        );

        $this->getAttendeeSurveyResponseRepository()->add($response);
    }

    #[Given('event carbon footprint :id has a manual attendees mobility activity using mobility :mobilityId')]
    public function eventCarbonFootprintHasAManualAttendeesMobilityActivityUsingMobility(string $id, string $mobilityId): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $accountId = $eventCarbonFootprint->accountId();
        $emissionFactorGroupId = $eventCarbonFootprint->emissionFactorGroupId();

        Assert::assertNotNull($accountId);
        Assert::assertNotNull($emissionFactorGroupId);

        $registerMobilityActivity = $this->client->getContainer()->get(RegisterMobilityActivityService::class);

        $response = $registerMobilityActivity(
            new RegisterMobilityActivityRequest(
                accountId: $accountId,
                mobilityId: new MobilityId($mobilityId),
                quantity: new Quantity(50.0, Unit::Kilometer),
                year: $eventCarbonFootprint->calculationYear(),
                emissionFactorGroupId: $emissionFactorGroupId,
            ),
            UserMother::adminUser(),
        );

        $eventCarbonFootprint->addActivity($response->activityId, new ActivityPlacement(Phase::Celebration, Source::AttendeesMobility));

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[When('I submit the attendees close form with :realAttendees real attendees and confidence level :level')]
    public function iSubmitTheAttendeesCloseFormWith(string $realAttendees, string $level): void
    {
        $crawler = $this->client->getCrawler();

        $form = $crawler->filter('form[name="attendees_close"]')->form();
        $form['realAttendees'] = $realAttendees;
        $form['confidenceLevel'] = $level;

        $this->client->submit($form);
    }

    #[Given('event carbon footprint :id has a waste activity using waste :wasteId in assembly')]
    public function eventCarbonFootprintHasAWasteActivityUsingWasteInAssembly(string $id, string $wasteId): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $accountId = $eventCarbonFootprint->accountId();
        $emissionFactorGroupId = $eventCarbonFootprint->emissionFactorGroupId();

        Assert::assertNotNull($accountId);
        Assert::assertNotNull($emissionFactorGroupId);

        $registerWasteActivity = $this->client->getContainer()->get(RegisterWasteActivityService::class);

        $response = $registerWasteActivity(
            new RegisterWasteActivityRequest(
                accountId: $accountId,
                wasteId: new WasteId($wasteId),
                quantity: new Quantity(10.0, Unit::Kilogram),
                year: $eventCarbonFootprint->calculationYear(),
                emissionFactorGroupId: $emissionFactorGroupId,
            ),
            UserMother::adminUser(),
        );

        $eventCarbonFootprint->addActivity($response->activityId, new ActivityPlacement(Phase::Assembly, Source::WasteManagement));

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('event carbon footprint :id has an electricity activity using marketer :marketerId of :quantity kWh in assembly for country :countryId')]
    public function eventCarbonFootprintHasAnElectricityActivityInAssemblyForCountry(string $id, string $marketerId, string $quantity, string $countryId): void
    {
        $this->addElectricityActivityInAssembly($id, $marketerId, $quantity, new CountryId($countryId));
    }

    #[Given('event carbon footprint :id has an electricity activity using marketer :marketerId of :quantity kWh in assembly')]
    public function eventCarbonFootprintHasAnElectricityActivityInAssembly(string $id, string $marketerId, string $quantity): void
    {
        $this->addElectricityActivityInAssembly($id, $marketerId, $quantity, null);
    }

    private function addElectricityActivityInAssembly(string $id, string $marketerId, string $quantity, ?CountryId $countryId): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $accountId = $eventCarbonFootprint->accountId();
        $emissionFactorGroupId = $eventCarbonFootprint->emissionFactorGroupId();

        Assert::assertNotNull($accountId);
        Assert::assertNotNull($emissionFactorGroupId);

        $registerElectricityActivity = $this->client->getContainer()->get(RegisterElectricityActivityService::class);

        $response = $registerElectricityActivity(
            new RegisterElectricityActivityRequest(
                accountId: $accountId,
                electricityMarketerId: new ElectricityMarketerId($marketerId),
                gdOFactorId: null,
                quantity: new Quantity((float) $quantity, Unit::KWh),
                year: $eventCarbonFootprint->calculationYear(),
                emissionFactorGroupId: $emissionFactorGroupId,
                source: null,
                countryId: $countryId,
            ),
            UserMother::adminUser(),
        );

        $eventCarbonFootprint->addActivity($response->activityId, new ActivityPlacement(Phase::Assembly, Source::BuildingElectricity));

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('event carbon footprint :id has source :source excluded in phase :phase with reason :reason')]
    public function eventCarbonFootprintHasSourceExcludedInPhaseWithReason(string $id, string $source, string $phase, string $reason): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $eventCarbonFootprint->excludeSource(Phase::from($phase), Source::from($source), ExclusionReason::from($reason));

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[Given('property carbon footprint :id is completed')]
    public function propertyCarbonFootprintIsCompleted(string $id): void
    {
        $propertyCarbonFootprint = $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id));

        Assert::assertNotNull($propertyCarbonFootprint);

        $propertyCarbonFootprint->complete(new Emissions());

        $this->getPropertyCarbonFootprintRepository()->add($propertyCarbonFootprint);
    }

    #[Given('property carbon footprint :id is precalculated')]
    public function propertyCarbonFootprintIsPrecalculated(string $id): void
    {
        $propertyCarbonFootprint = $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id));

        Assert::assertNotNull($propertyCarbonFootprint);

        $propertyCarbonFootprint->markAsPrecalculated();

        $this->getPropertyCarbonFootprintRepository()->add($propertyCarbonFootprint);
    }

    #[Given('company carbon footprint :id is precalculated')]
    public function companyCarbonFootprintIsPrecalculated(string $id): void
    {
        $companyCarbonFootprint = $this->getCompanyCarbonFootprintRepository()->find(new CompanyCarbonFootprintId($id));

        Assert::assertNotNull($companyCarbonFootprint);

        $companyCarbonFootprint->markAsPrecalculated();

        $this->getCompanyCarbonFootprintRepository()->add($companyCarbonFootprint);
    }

    #[Given('company carbon footprint :id is completed')]
    public function companyCarbonFootprintIsCompleted(string $id): void
    {
        $companyCarbonFootprint = $this->getCompanyCarbonFootprintRepository()->find(new CompanyCarbonFootprintId($id));

        Assert::assertNotNull($companyCarbonFootprint);

        $companyCarbonFootprint->complete(new Emissions());

        $this->getCompanyCarbonFootprintRepository()->add($companyCarbonFootprint);
    }

    #[Given('event carbon footprint :id is completed')]
    public function eventCarbonFootprintIsCompleted(string $id): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $eventCarbonFootprint->complete(totalEmissions: new Emissions(), emissionsPerAttendee: new Emissions());

        $this->getEventCarbonFootprintRepository()->add($eventCarbonFootprint);
    }

    #[When('I submit the :phase step form excluding source :source with reason :reason and comment :comment')]
    public function iSubmitTheStepFormExcludingSource(string $phase, string $source, string $reason, string $comment): void
    {
        $phaseEnum = Phase::from($phase);
        $sourceEnum = Source::from($source);

        $crawler = $this->client->getCrawler();
        $form = $crawler->filter('form')->form();

        foreach ($phaseEnum->sections() as $section) {
            if ($section->source !== $sourceEnum) {
                continue;
            }

            foreach (array_keys($form->all()) as $name) {
                if (str_starts_with($name, $section->key . '[')) {
                    unset($form[$name]);
                }
            }
        }

        $excludedField = $form['exclusions[' . $source . '][excluded]'];
        Assert::assertInstanceOf(ChoiceFormField::class, $excludedField);
        $excludedField->tick();

        $form['exclusions[' . $source . '][reason]'] = $reason;
        $form['exclusions[' . $source . '][comment]'] = $comment;

        $this->client->submit($form);
    }

    #[Then('event carbon footprint :id should have source :source excluded in phase :phase with reason :reason')]
    public function eventCarbonFootprintShouldHaveSourceExcludedInPhaseWithReason(string $id, string $source, string $phase, string $reason): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $exclusion = $eventCarbonFootprint->exclusions()->forPhaseAndSource(Phase::from($phase), Source::from($source));

        Assert::assertNotNull($exclusion);
        Assert::assertSame($reason, $exclusion->reason()->value);
    }

    #[Then('event carbon footprint :id should have :count activities of source :source in phase :phase')]
    public function eventCarbonFootprintShouldHaveActivitiesOfSourceInPhase(string $id, int $count, string $source, string $phase): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $activities = $eventCarbonFootprint->activities()
            ->filterByPhase(Phase::from($phase))
            ->filterBySource(Source::from($source))
            ->toArray();

        Assert::assertCount($count, $activities);
    }

    #[Then('attendee survey :id should have :count responses')]
    public function attendeeSurveyShouldHaveResponses(string $id, int $count): void
    {
        Assert::assertSame($count, $this->getAttendeeSurveyResponseRepository()->countByAttendeeSurveyId(new AttendeeSurveyId($id)));
    }

    #[When('I go to the thank-you page of the only contribution with attendee survey token :token')]
    public function iGoToTheThankYouPageOfTheOnlyContribution(string $token): void
    {
        $this->client->request(
            'GET',
            sprintf('/es/carbon-footprint/attendee-survey/%s/contribution/%s/return', $token, $this->onlyContributionId()),
        );
    }

    #[When('I download the certificate of the only contribution with attendee survey token :token')]
    public function iDownloadTheCertificateOfTheOnlyContribution(string $token): void
    {
        $this->client->request(
            'GET',
            sprintf('/es/carbon-footprint/attendee-survey/%s/contribution/%s/certificate', $token, $this->onlyContributionId()),
        );
    }

    #[When('I email the certificate of the only contribution with attendee survey token :token')]
    public function iEmailTheCertificateOfTheOnlyContribution(string $token): void
    {
        $this->client->request(
            'POST',
            sprintf('/es/carbon-footprint/attendee-survey/%s/contribution/%s/certificate/email', $token, $this->onlyContributionId()),
        );
    }

    private function onlyContributionId(): string
    {
        $projectContributionRepository = $this->client->getContainer()->get(ProjectContributionRepository::class);
        $contributions = $projectContributionRepository->findByFilter(new ProjectContributionFilter(limit: 0));

        Assert::assertCount(1, $contributions);

        return (string) $contributions[0]->id();
    }

    #[Then('attendee survey for event :eventId should be closed')]
    public function attendeeSurveyForEventShouldBeClosed(string $eventId): void
    {
        $attendeeSurvey = $this->getAttendeeSurveyRepository()->findByEventId(new EventId($eventId));

        Assert::assertNotNull($attendeeSurvey);
        Assert::assertTrue($attendeeSurvey->status()->isClosed());
    }

    #[Then('event carbon footprint :id should have :count attendees mobility activities in celebration')]
    public function eventCarbonFootprintShouldHaveAttendeesMobilityActivitiesInCelebration(string $id, int $count): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $activities = $eventCarbonFootprint->activities()
            ->filterByPhase(Phase::Celebration)
            ->filterBySource(Source::AttendeesMobility)
            ->toArray();

        Assert::assertCount($count, $activities);
    }

    #[Then('event carbon footprint :id should have :count attendees overnight stay activities in celebration')]
    public function eventCarbonFootprintShouldHaveAttendeesOvernightStayActivitiesInCelebration(string $id, int $count): void
    {
        $eventCarbonFootprint = $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id));

        Assert::assertNotNull($eventCarbonFootprint);

        $activities = $eventCarbonFootprint->activities()
            ->filterByPhase(Phase::Celebration)
            ->filterBySource(Source::AttendeesAccommodation)
            ->toArray();

        Assert::assertCount($count, $activities);
    }

    #[Given('trip calculation link with id :id and token :token for property :propertyId of account :account exists')]
    public function tripCalculationLinkWithIdAndTokenForPropertyOfAccountExists(string $id, string $token, string $propertyId, string $account): void
    {
        $tripCalculationLink = new TripCalculationLink(new TripCalculationLinkId($id));
        $tripCalculationLink->register(
            propertyId: new PropertyId($propertyId),
            accountId: new AccountId($account),
            token: $token,
        );

        $this->getTripCalculationLinkRepository()->add($tripCalculationLink);
    }

    #[Given('trip calculation :id of link :linkId exists')]
    public function tripCalculationOfLinkExists(string $id, string $linkId): void
    {
        $this->getTripCalculationRepository()->add(TripCalculationMother::from(tripCalculationLinkId: $linkId, id: $id));
    }

    #[Given('trip calculation link with id :id and token :token for property :propertyId of account :account with scope :scope exists')]
    public function tripCalculationLinkWithIdAndTokenForPropertyOfAccountWithScopeExists(string $id, string $token, string $propertyId, string $account, string $scope): void
    {
        $this->tripCalculationLinkWithIdAndTokenForPropertyOfAccountExists($id, $token, $propertyId, $account);
        $this->tripCalculationLinkHasScope($id, $scope);
    }

    #[Given('account trip calculator with id :id and token :token of account :account exists')]
    public function accountTripCalculatorWithIdAndTokenOfAccountExists(string $id, string $token, string $account): void
    {
        $tripCalculationLink = new TripCalculationLink(new TripCalculationLinkId($id));
        $tripCalculationLink->registerForAccount(
            accountId: new AccountId($account),
            token: $token,
        );

        $this->getTripCalculationLinkRepository()->add($tripCalculationLink);
    }

    #[Given('account trip calculator :id allows destinations in countries :isos')]
    public function accountTripCalculatorAllowsDestinationsInCountries(string $id, string $isos): void
    {
        $countryRepository = $this->client->getContainer()->get(CountryRepository::class);
        $countryIds = [];

        foreach (array_filter(array_map('trim', explode(',', $isos))) as $iso) {
            $country = $countryRepository->findByIso($iso);

            Assert::assertNotNull($country);

            $countryIds[] = $country->id();
        }

        $this->updateAccountTripCalculatorDestination($id, TripDestinationMode::Countries, countryIds: $countryIds);
    }

    #[Given('account trip calculator :id allows destinations in region :reference')]
    public function accountTripCalculatorAllowsDestinationsInRegion(string $id, string $reference): void
    {
        $region = $this->client->getContainer()->get(PlaceFinder::class)->resolve($reference, Locale::Spanish);

        Assert::assertNotNull($region);
        Assert::assertNotNull($region->viewport);

        $this->updateAccountTripCalculatorDestination(
            $id,
            TripDestinationMode::Region,
            regionReference: $reference,
            regionLabel: $region->name ?? $region->label,
            regionBounds: $region->viewport,
        );
    }

    #[Given('account trip calculator :id allows destinations in all properties')]
    public function accountTripCalculatorAllowsDestinationsInAllProperties(string $id): void
    {
        $this->updateAccountTripCalculatorDestination($id, TripDestinationMode::AllProperties);
    }

    #[Given('account trip calculator :id allows destinations in properties :ids')]
    public function accountTripCalculatorAllowsDestinationsInProperties(string $id, string $ids): void
    {
        $propertyIds = array_map(
            static fn(string $propertyId): PropertyId => new PropertyId($propertyId),
            array_values(array_filter(array_map('trim', explode(',', $ids)))),
        );

        $this->updateAccountTripCalculatorDestination($id, TripDestinationMode::SelectedProperties, propertyIds: $propertyIds);
    }

    #[Then('trip calculation of link :id should have destination :label')]
    public function tripCalculationOfLinkShouldHaveDestination(string $id, string $label): void
    {
        $tripCalculations = $this->getTripCalculationRepository()->findByLinkId(new TripCalculationLinkId($id));

        Assert::assertCount(1, $tripCalculations);
        Assert::assertSame($label, $tripCalculations[0]->destinationLabel());
    }

    /**
     * @param list<CountryId>  $countryIds
     * @param list<PropertyId> $propertyIds
     */
    private function updateAccountTripCalculatorDestination(
        string $id,
        TripDestinationMode $mode,
        array $countryIds = [],
        array $propertyIds = [],
        ?string $regionReference = null,
        ?string $regionLabel = null,
        ?GeoBounds $regionBounds = null,
    ): void {
        $tripCalculationLink = $this->getTripCalculationLinkRepository()->find(new TripCalculationLinkId($id));

        Assert::assertNotNull($tripCalculationLink);

        $tripCalculationLink->updateDestination(
            mode: $mode,
            placeKind: $tripCalculationLink->destinationPlaceKind(),
            countryIds: $countryIds,
            propertyIds: $propertyIds,
            regionReference: $regionReference,
            regionLabel: $regionLabel,
            regionBounds: $regionBounds,
        );

        $this->getTripCalculationLinkRepository()->add($tripCalculationLink);
    }

    #[Given('trip calculation link :id has scope :scope')]
    public function tripCalculationLinkHasScope(string $id, string $scope): void
    {
        $tripCalculationLink = $this->getTripCalculationLinkRepository()->find(new TripCalculationLinkId($id));

        Assert::assertNotNull($tripCalculationLink);

        $tripCalculationLink->updateScope(TripCalculationScope::from($scope));

        $this->getTripCalculationLinkRepository()->add($tripCalculationLink);
    }

    #[Given('property :id is located at :latitude, :longitude')]
    public function propertyIsLocatedAt(string $id, string $latitude, string $longitude): void
    {
        $propertyRepository = $this->client->getContainer()->get(PropertyRepository::class);
        $property = $propertyRepository->find(new PropertyId($id));

        Assert::assertNotNull($property);

        $property->update(
            name: $property->name(),
            accountId: $property->accountId(),
            info: new PropertyInfo(latitude: $latitude, longitude: $longitude),
        );

        $propertyRepository->add($property);
    }

    #[Given('property :id is in country :countryId')]
    public function propertyIsInCountry(string $id, string $countryId): void
    {
        $propertyRepository = $this->client->getContainer()->get(PropertyRepository::class);
        $property = $propertyRepository->find(new PropertyId($id));

        Assert::assertNotNull($property);

        $property->update(
            name: $property->name(),
            accountId: $property->accountId(),
            info: new PropertyInfo(countryId: new CountryId($countryId)),
        );

        $propertyRepository->add($property);
    }

    #[Then('trip calculation link :id should have :count trip calculations')]
    public function tripCalculationLinkShouldHaveTripCalculations(string $id, int $count): void
    {
        Assert::assertCount($count, $this->getTripCalculationRepository()->findByLinkId(new TripCalculationLinkId($id)));
    }

    #[Given('active public landing for :ownerType :ownerId of account :account with title :title exists')]
    public function activePublicLandingForOwnerOfAccountWithTitleExists(string $ownerType, string $ownerId, string $account, string $title): void
    {
        $publicLanding = new PublicLanding(PublicLandingId::generate());
        $publicLanding->register(
            ownerType: PublicLandingOwnerType::from($ownerType),
            ownerId: $ownerId,
            accountId: new AccountId($account),
        );

        $publicLanding->update(
            active: true,
            title: $title,
            subtitle: 'Antes de empezar',
            intro: 'Este proyecto mide su impacto.',
            heroImage: null,
            ctaLabel: 'Quiero calcular mi huella',
        );

        $publicLanding->setBlock(0, null, 'Por qué lo hacemos', 'Porque medir es el primer paso.');

        $this->getPublicLandingRepository()->add($publicLanding);
    }

    #[Then('public landing for :ownerType :ownerId should be active with title :title')]
    public function publicLandingForOwnerShouldBeActiveWithTitle(string $ownerType, string $ownerId, string $title): void
    {
        $publicLanding = $this->getPublicLandingRepository()->findByOwner(PublicLandingOwnerType::from($ownerType), $ownerId);

        Assert::assertNotNull($publicLanding);
        Assert::assertTrue($publicLanding->isActive());
        Assert::assertSame($title, $publicLanding->title());
    }

    #[Then('public landing for :ownerType :ownerId should have :count blocks')]
    public function publicLandingForOwnerShouldHaveBlocks(string $ownerType, string $ownerId, int $count): void
    {
        $publicLanding = $this->getPublicLandingRepository()->findByOwner(PublicLandingOwnerType::from($ownerType), $ownerId);

        Assert::assertNotNull($publicLanding);
        Assert::assertCount($count, $publicLanding->blocks());
    }

    #[Given(':subjectType carbon footprint :id has a report :status requested by :username')]
    public function carbonFootprintHasAReportRequestedBy(string $subjectType, string $id, string $status, string $username): void
    {
        $user = $this->client->getContainer()->get(UserRepository::class)->findByUsername($username);

        Assert::assertNotNull($user);

        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $accountId = $carbonFootprint->accountId();

        Assert::assertNotNull($accountId);

        $type = CarbonFootprintReportSubjectType::from($subjectType);
        $reportId = new CarbonFootprintReportId($id);

        $report = match ($status) {
            'generating_texts' => CarbonFootprintReportMother::registeredFor($type, $id, $accountId, $user->id(), $reportId),
            'draft' => CarbonFootprintReportMother::draft($type, $id, $accountId, $user->id(), $reportId),
            'pending_review' => CarbonFootprintReportMother::pendingReview($type, $id, $accountId, $user->id(), $reportId),
            'generating_pdf' => CarbonFootprintReportMother::generatingPdf($type, $id, $accountId, $user->id(), $reportId),
            'generated' => $this->generatedReport($type, $id, $accountId, $user->id()),
            'failed' => CarbonFootprintReportMother::failedBeforeApproval($type, $id, $accountId, $user->id(), $reportId),
            default => throw new \InvalidArgumentException(sprintf('Unknown report status "%s"', $status)),
        };

        $existing = $this->getCarbonFootprintReportRepository()->findBySubject($type, $id);

        if (null !== $existing) {
            $this->getCarbonFootprintReportRepository()->remove($existing);
        }

        $this->getCarbonFootprintReportRepository()->add($report);
    }

    #[Then('the report of :subjectType carbon footprint :id should be :status')]
    public function theReportOfCarbonFootprintShouldBe(string $subjectType, string $id, string $status): void
    {
        Assert::assertSame($status, $this->findReport($subjectType, $id)->status()->value);
    }

    #[Then('the report of :subjectType carbon footprint :id should be :status keeping its file path')]
    public function theReportOfCarbonFootprintShouldBeKeepingItsFilePath(string $subjectType, string $id, string $status): void
    {
        $report = $this->findReport($subjectType, $id);

        Assert::assertSame($status, $report->status()->value);
        Assert::assertSame(sprintf('%s/%s-es.pdf', $report->accountId(), $report->id()), $report->filePathFor(Locale::Spanish));
    }

    #[Then('there should be no report of :subjectType carbon footprint :id')]
    public function thereShouldBeNoReportOfCarbonFootprint(string $subjectType, string $id): void
    {
        Assert::assertNull($this->getCarbonFootprintReportRepository()->findBySubject(CarbonFootprintReportSubjectType::from($subjectType), $id));
    }

    #[Then('the report of :subjectType carbon footprint :id should have section :key with :text')]
    public function theReportOfCarbonFootprintShouldHaveSectionWith(string $subjectType, string $id, string $key, string $text): void
    {
        Assert::assertSame($text, $this->findReport($subjectType, $id)->texts()->get(CarbonFootprintReportSectionKey::from($key)));
    }

    private function generatedReport(CarbonFootprintReportSubjectType $type, string $id, AccountId $accountId, UserId $userId): CarbonFootprintReport
    {
        $report = CarbonFootprintReportMother::generatingPdf($type, $id, $accountId, $userId, new CarbonFootprintReportId($id));
        $report->translate(sprintf('%s/%s-es.pdf', $accountId, $report->id()), Locale::Spanish);
        $report->generate();

        return $report;
    }

    private function findReport(string $subjectType, string $id): CarbonFootprintReport
    {
        $report = $this->getCarbonFootprintReportRepository()->findBySubject(CarbonFootprintReportSubjectType::from($subjectType), $id);

        Assert::assertNotNull($report);

        return $report;
    }

    #[Given('account :accountId compensated :tonnes tonnes of event :eventId')]
    public function accountCompensatedTonnesOfEvent(string $accountId, float $tonnes, string $eventId): void
    {
        $projectRepository = $this->client->getContainer()->get(ProjectRepository::class);
        $project = ProjectMother::fromNameAndId('Reforestación', (string) ProjectId::generate());
        $projectRepository->add($project);

        $projectContribution = new ProjectContribution(id: ProjectContributionId::generate());
        $projectContribution->register(
            accountId: new AccountId($accountId),
            projectId: $project->id(),
            origin: ProjectContributionOrigin::EventCarbonFootprint,
            originId: $eventId,
            originName: 'Evento A',
            co2eqKg: $tonnes * 1000,
            tonnes: $tonnes,
            pricePerTonne: 20.0,
            costPerTonne: 15.0,
            freeAmount: false,
            contributionAmount: 15.0,
            managementFeeAmount: 5.0,
            taxableAmount: 20.0,
            vatRate: 0.0,
            vatAmount: 0.0,
            totalAmount: 20.0,
            vatReason: null,
            currency: 'EUR',
            contributorName: 'MyCompany',
            contributorEmail: 'owner@dediez.software',
            contributorCountry: 'ES',
            contributorIsCompany: true,
            contributorCompanyName: 'MyCompany',
            contributorVatNumber: 'B12345678',
            locale: Locale::Spanish,
            expiresAt: null,
        );
        $projectContribution->pay();

        $this->client->getContainer()->get(ProjectContributionRepository::class)->add($projectContribution);
    }

    #[When('I calculate emissions for event :eventId with type :type, item :itemId, quantity :quantity and unit :unit')]
    public function iCalculateEmissionsForEvent(string $eventId, string $type, string $itemId, string $quantity, string $unit): void
    {
        $this->client->request(
            'POST',
            sprintf('/es/events/%s/carbon-footprint/emissions/calculate', $eventId),
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            json_encode(['type' => $type, 'itemId' => $itemId, 'quantity' => $quantity, 'unit' => $unit], JSON_THROW_ON_ERROR),
        );
    }

    #[Then('the calculated co2eq emissions should be :value')]
    public function theCalculatedCo2EqEmissionsShouldBe(string $value): void
    {
        $response = $this->client->getResponse()->getContent();

        Assert::assertNotFalse($response);

        $json = json_decode($response, true);

        Assert::assertIsArray($json);
        Assert::assertArrayHasKey('emissions', $json);
        Assert::assertEqualsWithDelta((float) $value, (float) $json['emissions']['co2eq'], 0.0001);
    }

    private function getCarbonFootprintReportRepository(): CarbonFootprintReportRepository
    {
        return $this->client->getContainer()->get(CarbonFootprintReportRepository::class);
    }

    private function getPublicLandingRepository(): PublicLandingRepository
    {
        return $this->client->getContainer()->get(PublicLandingRepository::class);
    }

    private function getTripCalculationLinkRepository(): TripCalculationLinkRepository
    {
        return $this->client->getContainer()->get(TripCalculationLinkRepository::class);
    }

    private function getTripCalculationRepository(): TripCalculationRepository
    {
        return $this->client->getContainer()->get(TripCalculationRepository::class);
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year exists')]
    public function propertyCarbonFootprintExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::from($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with scope 1 answered exists')]
    public function propertyCarbonFootprintWithScope1AnsweredExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::withScope1Answered($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with scope 2 answered exists')]
    public function propertyCarbonFootprintWithScope2AnsweredExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::withScope2Answered($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year precalculated exists')]
    public function precalculatedPropertyCarbonFootprintExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::precalculated($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year precalculated exists')]
    public function precalculatedCompanyCarbonFootprintExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::precalculated($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year exists')]
    public function companyCarbonFootprintExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::from($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with scope 1 answered exists')]
    public function companyCarbonFootprintWithScope1AnsweredExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::withScope1Answered($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with scope 2 answered exists')]
    public function companyCarbonFootprintWithScope2AnsweredExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::withScope2Answered($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with materiality answered exists')]
    public function propertyCarbonFootprintWithMaterialityAnsweredExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::withMaterialityAnswered($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with materiality answered exists')]
    public function companyCarbonFootprintWithMaterialityAnsweredExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::withMaterialityAnswered($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with scope 3 answered exists')]
    public function propertyCarbonFootprintWithScope3AnsweredExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::withScope3Answered($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with scope 3 excluded exists')]
    public function propertyCarbonFootprintWithScope3ExcludedExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::withScope3Excluded($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with scope 3 answered exists')]
    public function companyCarbonFootprintWithScope3AnsweredExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::withScope3Answered($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with scope 3 answered and later excluded exists')]
    public function propertyCarbonFootprintWithScope3AnsweredAndLaterExcludedExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $propertyCarbonFootprint = PropertyCarbonFootprintMother::withScope3Answered($propertyId, $id, $account, (int) $year);
        $propertyCarbonFootprint->excludeStage(Scope::Scope3, ExclusionReason::NoDataAvailable);

        $this->getPropertyCarbonFootprintRepository()->add($propertyCarbonFootprint);
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with scope 3 answered and later excluded exists')]
    public function companyCarbonFootprintWithScope3AnsweredAndLaterExcludedExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $companyCarbonFootprint = CompanyCarbonFootprintMother::withScope3Answered($companyId, $id, $account, (int) $year);
        $companyCarbonFootprint->excludeStage(Scope::Scope3, ExclusionReason::NoDataAvailable);

        $this->getCompanyCarbonFootprintRepository()->add($companyCarbonFootprint);
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with providers answered exists')]
    public function propertyCarbonFootprintWithProvidersAnsweredExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::withProvidersAnswered($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with providers answered exists')]
    public function companyCarbonFootprintWithProvidersAnsweredExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::withProvidersAnswered($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with providers answered and later excluded exists')]
    public function propertyCarbonFootprintWithProvidersAnsweredAndLaterExcludedExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $propertyCarbonFootprint = PropertyCarbonFootprintMother::withProvidersAnswered($propertyId, $id, $account, (int) $year);
        $propertyCarbonFootprint->excludeStage(Scope::Scope3, ExclusionReason::NoDataAvailable);

        $this->getPropertyCarbonFootprintRepository()->add($propertyCarbonFootprint);
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with providers answered and later excluded exists')]
    public function companyCarbonFootprintWithProvidersAnsweredAndLaterExcludedExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $companyCarbonFootprint = CompanyCarbonFootprintMother::withProvidersAnswered($companyId, $id, $account, (int) $year);
        $companyCarbonFootprint->excludeStage(Scope::Scope3, ExclusionReason::NoDataAvailable);

        $this->getCompanyCarbonFootprintRepository()->add($companyCarbonFootprint);
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with scope 3 excluded exists')]
    public function companyCarbonFootprintWithScope3ExcludedExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::withScope3Excluded($companyId, $id, $account, (int) $year),
        );
    }

    #[Given('property carbon footprint with id :id for property :propertyId of account :account and year :year with employees answered exists')]
    public function propertyCarbonFootprintWithEmployeesAnsweredExists(string $id, string $propertyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getPropertyCarbonFootprintRepository()->add(
            PropertyCarbonFootprintMother::withEmployeesAnswered($propertyId, $id, $account, (int) $year),
        );
    }

    #[Given('company carbon footprint with id :id for company :companyId of account :account and year :year with employees answered exists')]
    public function companyCarbonFootprintWithEmployeesAnsweredExists(string $id, string $companyId, string $account, string $year): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $this->getCompanyCarbonFootprintRepository()->add(
            CompanyCarbonFootprintMother::withEmployeesAnswered($companyId, $id, $account, (int) $year),
        );
    }

    #[Given(':subjectType carbon footprint :id has a purchase service activity :itemId in scope 3')]
    #[Given(':subjectType carbon footprint :id has a purchase service activity :itemId in scope 3 for property :propertyId')]
    public function carbonFootprintHasAPurchaseServiceActivityInScope3(string $subjectType, string $id, string $itemId, ?string $propertyId = null): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $accountId = $carbonFootprint->accountId();
        Assert::assertNotNull($accountId);

        $activity = PurchaseServiceActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            purchaseServiceId: new PurchaseServiceId($itemId),
            emissionFactor: new EmissionFactor('0.5', '0.5', '0', '0', $carbonFootprint->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::Euro, 'EXIOBASE'),
            emissions: new Emissions('500', '500', '0', '0'),
            quantity: new Quantity(1000.0, Unit::Euro),
        );
        $this->getActivityRepository()->save($activity);

        $carbonFootprint->addActivity($activity->id(), new ActivityPlacement(Scope::Scope3, Source::PurchasedGoodsAndServices, propertyId: null !== $propertyId ? new PropertyId($propertyId) : null));

        match ($subjectType) {
            'property' => $this->getPropertyCarbonFootprintRepository()->add($this->propertyCarbonFootprint($id)),
            default => $this->getCompanyCarbonFootprintRepository()->add($this->companyCarbonFootprint($id)),
        };
    }

    #[Given(':subjectType carbon footprint :id has a combustible :combustibleId activity of :co2eq kg with :wellToTank kg well-to-tank')]
    public function carbonFootprintHasACombustibleActivityWithWellToTank(string $subjectType, string $id, string $combustibleId, string $co2eq, string $wellToTank): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $accountId = $carbonFootprint->accountId();
        Assert::assertNotNull($accountId);

        $activity = CombustibleActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            combustibleId: new CombustibleId($combustibleId),
            emissionFactor: new EmissionFactor('1.5', '1.0', '0.2', '0.3', $carbonFootprint->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::Liter, 'IPCC'),
            emissions: new Emissions($co2eq, $co2eq, '0', '0'),
            quantity: new Quantity(100.0, Unit::Liter),
            wellToTankEmissionFactor: new EmissionFactor('0.5', '0.5', '0', '0', $carbonFootprint->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::Liter, 'DEFRA'),
            wellToTankEmissions: new Emissions($wellToTank, $wellToTank, '0', '0'),
        );
        $this->getActivityRepository()->save($activity);

        $carbonFootprint->addActivity($activity->id(), new ActivityPlacement(Scope::Scope1, Source::FixedFacilities));

        match ($subjectType) {
            'property' => $this->getPropertyCarbonFootprintRepository()->add($this->propertyCarbonFootprint($id)),
            default => $this->getCompanyCarbonFootprintRepository()->add($this->companyCarbonFootprint($id)),
        };
    }

    #[Given(':subjectType carbon footprint :id has reported emissions of :co2eq kg in source :source')]
    public function carbonFootprintHasReportedEmissionsInSource(string $subjectType, string $id, string $co2eq, string $source): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $accountId = $carbonFootprint->accountId();
        Assert::assertNotNull($accountId);

        $sourceEnum = Source::from($source);
        $scope = Scope::ofSource($sourceEnum);
        Assert::assertNotNull($scope);

        $activity = ReportedEmissionsActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            description: 'Emisiones comunicadas',
            emissionFactor: new EmissionFactor('1', '1', '0', '0', $carbonFootprint->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::Kilogram, 'reported'),
            emissions: new Emissions($co2eq, $co2eq, '0', '0'),
            quantity: new Quantity((float) $co2eq, Unit::Kilogram),
        );
        $this->getActivityRepository()->save($activity);

        $carbonFootprint->addActivity($activity->id(), new ActivityPlacement($scope, $sourceEnum));

        match ($subjectType) {
            'property' => $this->getPropertyCarbonFootprintRepository()->add($this->propertyCarbonFootprint($id)),
            default => $this->getCompanyCarbonFootprintRepository()->add($this->companyCarbonFootprint($id)),
        };
    }

    #[Then('mitigation measure :id should reduce source :source')]
    public function mitigationMeasureShouldReduceSource(string $id, string $source): void
    {
        $measure = $this->getMitigationMeasureRepository()->find(new MitigationMeasureId($id));

        Assert::assertNotNull($measure);
        Assert::assertTrue($measure->effects()->hasForSource(Source::from($source)));
    }

    #[Then(':subjectType carbon footprint :id should have total emissions of :co2eq kg')]
    public function carbonFootprintShouldHaveTotalEmissions(string $subjectType, string $id, string $co2eq): void
    {
        $carbonFootprint = 'property' === $subjectType ? $this->propertyCarbonFootprint($id) : $this->companyCarbonFootprint($id);

        Assert::assertEqualsWithDelta((float) $co2eq, (float) $carbonFootprint->totalEmissions()->co2eq(), 0.0001);
    }

    #[When('I submit the scope 3 step form excluding the whole scope with reason :reason')]
    public function iSubmitTheScope3StepFormExcludingTheWholeScope(string $reason): void
    {
        $this->submitScopeStep(['stageExclusion' => ['excluded' => '1', 'reason' => $reason, 'comment' => '']]);
    }

    #[When('I submit the scope 3 step form with a purchase service :itemId of :quantity :unit')]
    public function iSubmitTheScope3StepFormWithAPurchaseService(string $itemId, string $quantity, string $unit): void
    {
        $this->submitScopeStepRow('purchasedGoodsAndServices', ['itemId' => $itemId, 'quantity' => $quantity, 'unit' => $unit]);
    }

    #[When('I submit the scope 3 step form with an investment :itemId of :quantity :unit')]
    public function iSubmitTheScope3StepFormWithAnInvestment(string $itemId, string $quantity, string $unit): void
    {
        $this->submitScopeStepRow('investments', ['itemId' => $itemId, 'quantity' => $quantity, 'unit' => $unit]);
    }

    #[When('I submit the scope 3 step form with a business trip :mobilityId of :km km and a stay :overnightStayId of :nights nights for :people people')]
    public function iSubmitTheScope3StepFormWithABusinessTripAndAStay(string $mobilityId, string $km, string $overnightStayId, string $nights, string $people): void
    {
        $this->submitScopeStep([
            'businessTravel' => [['itemId' => $mobilityId, 'quantity' => $km, 'unit' => Unit::Kilometer->value]],
            'businessTravelStays' => [['itemId' => $overnightStayId, 'nights' => $nights, 'people' => $people, 'unit' => Unit::Pernoctacion->value]],
        ]);
    }

    #[When('I submit the company scope 3 step form with a purchase service :itemId of :quantity :unit for property :propertyId')]
    public function iSubmitTheCompanyScope3StepFormWithAPurchaseServiceForProperty(string $itemId, string $quantity, string $unit, string $propertyId): void
    {
        $row = ['purchasedGoodsAndServices' => [['itemId' => $itemId, 'quantity' => $quantity, 'unit' => $unit]]];

        $this->submitScopeStep('none' === $propertyId ? ['unassigned' => $row] : ['properties' => [$propertyId => $row]]);
    }

    #[When('I submit the company scope 3 step form with manual emissions :co2eq for property :propertyId')]
    public function iSubmitTheCompanyScope3StepFormWithManualEmissionsForProperty(string $co2eq, string $propertyId): void
    {
        $this->submitScopeStep(['nonConsolidated' => [$propertyId => ['co2eq' => $co2eq]]]);
    }

    #[Then('company carbon footprint :id should have :co2eq kg in source :source')]
    public function companyCarbonFootprintShouldHaveEmissionsInSource(string $id, string $co2eq, string $source): void
    {
        /** @var EmissionsBreakdownBuilder $breakdownBuilder */
        $breakdownBuilder = $this->client->getContainer()->get(EmissionsBreakdownBuilder::class);

        $breakdown = $breakdownBuilder->build($this->companyCarbonFootprint($id), Scope::cases());

        Assert::assertEqualsWithDelta((float) $co2eq, (float) $breakdown->bySource[Source::from($source)->value]->co2eq(), 0.0001);
    }

    #[Then(':subjectType carbon footprint :id should have status :status')]
    public function carbonFootprintShouldHaveStatus(string $subjectType, string $id, string $status): void
    {
        $carbonFootprint = 'property' === $subjectType ? $this->propertyCarbonFootprint($id) : $this->companyCarbonFootprint($id);

        Assert::assertSame(OrganizationalCarbonFootprintStatus::from($status), $carbonFootprint->status());
    }

    #[Then(':subjectType carbon footprint :id should have materiality answered')]
    public function carbonFootprintShouldHaveMaterialityAnswered(string $subjectType, string $id): void
    {
        $carbonFootprint = 'property' === $subjectType ? $this->propertyCarbonFootprint($id) : $this->companyCarbonFootprint($id);

        Assert::assertTrue($carbonFootprint->status()->isMaterialityAnswered());
    }

    #[Then(':subjectType carbon footprint :id should have scope 3 excluded with reason :reason')]
    public function carbonFootprintShouldHaveScope3ExcludedWithReason(string $subjectType, string $id, string $reason): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);

        Assert::assertTrue($carbonFootprint->isStageExcluded(Scope::Scope3));
        Assert::assertSame(ExclusionReason::from($reason), $carbonFootprint->stageExclusionReason(Scope::Scope3));
    }

    #[Then(':subjectType carbon footprint :id should have :count activities in scope 3')]
    public function carbonFootprintShouldHaveActivitiesInScope3(string $subjectType, string $id, int $count): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);

        Assert::assertCount($count, array_filter(
            $carbonFootprint->activityReferences(),
            static fn(ActivityReference $reference): bool => Scope::Scope3->key() === $reference->placement->stage->key(),
        ));
    }

    /** @param array<string, mixed> $parameters */
    private function submitScopeStep(array $parameters): void
    {
        $token = $this->client->getCrawler()->filter('input[name="_token"]')->attr('value');
        Assert::assertNotNull($token);

        $uri = $this->client->getRequest()->getUri();

        $this->client->requestWithFiles('POST', $uri, ['_token' => $token] + $parameters, [], ['HTTP_REFERER' => $uri]);
    }

    #[When('I submit the scope :scope step form excluding source :source with reason :reason and comment :comment')]
    public function iSubmitTheScopeStepFormExcludingSource(string $scope, string $source, string $reason, string $comment): void
    {
        $scopeEnum = Scope::from($scope);
        $sourceEnum = Source::from($source);

        $form = $this->client->getCrawler()->filter('form')->form();

        foreach ($scopeEnum->sections() as $section) {
            if ($section->source !== $sourceEnum) {
                continue;
            }

            foreach (array_keys($form->all()) as $name) {
                if (str_starts_with($name, $section->key . '[')) {
                    unset($form[$name]);
                }
            }
        }

        $excludedField = $form['exclusions[' . $source . '][excluded]'];
        Assert::assertInstanceOf(ChoiceFormField::class, $excludedField);
        $excludedField->tick();

        $form['exclusions[' . $source . '][reason]'] = $reason;
        $form['exclusions[' . $source . '][comment]'] = $comment;

        $this->client->submit($form);
    }

    #[When('I submit the scope :scope step form with a combustible :itemId of :quantity :unit')]
    public function iSubmitTheScopeStepFormWithACombustible(string $scope, string $itemId, string $quantity, string $unit): void
    {
        $this->submitScopeStepRow('combustibles', ['itemId' => $itemId, 'quantity' => $quantity, 'unit' => $unit]);
    }

    #[When('I submit the scope :scope step form with an electricity marketer :itemId of :quantity :unit')]
    public function iSubmitTheScopeStepFormWithAnElectricityMarketer(string $scope, string $itemId, string $quantity, string $unit): void
    {
        $this->submitScopeStepRow('electricity', ['itemId' => $itemId, 'quantity' => $quantity, 'unit' => $unit]);
    }

    /** @param array<string, string> $row */
    private function submitScopeStepRow(string $sectionKey, array $row): void
    {
        $token = $this->client->getCrawler()->filter('input[name="_token"]')->attr('value');
        Assert::assertNotNull($token);

        $uri = $this->client->getRequest()->getUri();

        $this->client->requestWithFiles('POST', $uri, ['_token' => $token, $sectionKey => [$row]], [], ['HTTP_REFERER' => $uri]);
    }

    #[When('I submit the scope step form with reported emissions :description of :quantity :unit for source :source')]
    public function iSubmitTheScopeStepFormWithReportedEmissions(string $description, string $quantity, string $unit, string $source): void
    {
        $this->submitScopeStep([$source . '_reported' => [$this->reportedEmissionsRow($description, $quantity, $unit)]]);
    }

    #[When('I submit the scope step form with reported emissions :description of :quantity :unit for source :source for property :propertyId')]
    public function iSubmitTheScopeStepFormWithReportedEmissionsForProperty(string $description, string $quantity, string $unit, string $source, string $propertyId): void
    {
        $rows = [$source . '_reported' => [$this->reportedEmissionsRow($description, $quantity, $unit)]];

        $this->submitScopeStep('none' === $propertyId ? ['unassigned' => $rows] : ['properties' => [$propertyId => $rows]]);
    }

    #[When('I submit the scope step form with reported emissions :propertyDescription of :propertyQuantity :propertyUnit for source :source for property :propertyId and :unassignedDescription of :unassignedQuantity :unassignedUnit unassigned')]
    public function iSubmitTheScopeStepFormWithReportedEmissionsForPropertyAndUnassigned(
        string $propertyDescription,
        string $propertyQuantity,
        string $propertyUnit,
        string $source,
        string $propertyId,
        string $unassignedDescription,
        string $unassignedQuantity,
        string $unassignedUnit,
    ): void {
        $this->submitScopeStep([
            'properties' => [$propertyId => [$source . '_reported' => [$this->reportedEmissionsRow($propertyDescription, $propertyQuantity, $propertyUnit)]]],
            'unassigned' => [$source . '_reported' => [$this->reportedEmissionsRow($unassignedDescription, $unassignedQuantity, $unassignedUnit)]],
        ]);
    }

    /** @return array<string, string> */
    private function reportedEmissionsRow(string $description, string $quantity, string $unit): array
    {
        return ['description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'activityId' => ''];
    }

    #[When('I load the Bioscore consumptions of :subjectType carbon footprint :id for scope :scope')]
    public function iLoadTheBioscoreConsumptionsOfCarbonFootprint(string $subjectType, string $id, string $scope): void
    {
        $csrfToken = $this->csrfTokenInCurrentSession('bioscore_load_' . $id);

        $this->client->request('GET', sprintf('/es/%s-carbon-footprints/%s/step/%s/bioscore?_token=%s', $subjectType, $id, $scope, urlencode($csrfToken)));
    }

    #[When('I submit the company scope :scope step form with a combustible :itemId of :quantity :unit for property :propertyId')]
    public function iSubmitTheCompanyScopeStepFormWithACombustibleForProperty(string $scope, string $itemId, string $quantity, string $unit, string $propertyId): void
    {
        $crawler = $this->client->getCrawler();

        $token = $crawler->filter('input[name="_token"]')->attr('value');
        Assert::assertNotNull($token);

        $row = ['combustibles' => [['itemId' => $itemId, 'quantity' => $quantity, 'unit' => $unit]]];

        $parameters = ['_token' => $token]
            + ('none' === $propertyId ? ['unassigned' => $row] : ['properties' => [$propertyId => $row]]);

        $uri = $this->client->getRequest()->getUri();

        $this->client->requestWithFiles('POST', $uri, $parameters, [], ['HTTP_REFERER' => $uri]);
    }

    #[When('I submit the company scope :scope step form with a transport :itemId of :weight :weightUnit over :distanceKm km for property :propertyId')]
    public function iSubmitTheCompanyScopeStepFormWithATransportForProperty(string $scope, string $itemId, string $weight, string $weightUnit, string $distanceKm, string $propertyId): void
    {
        $crawler = $this->client->getCrawler();

        $token = $crawler->filter('input[name="_token"]')->attr('value');
        Assert::assertNotNull($token);

        $row = ['vehicles' => [['itemId' => $itemId, 'weight' => $weight, 'weightUnit' => $weightUnit, 'distanceKm' => $distanceKm]]];

        $parameters = ['_token' => $token]
            + ('none' === $propertyId ? ['unassigned' => $row] : ['properties' => [$propertyId => $row]]);

        $uri = $this->client->getRequest()->getUri();

        $this->client->requestWithFiles('POST', $uri, $parameters, [], ['HTTP_REFERER' => $uri]);
    }

    #[Then('company carbon footprint :id activity of transport :transportId has quantity :quantity :unit')]
    public function companyCarbonFootprintActivityOfTransportHasQuantity(string $id, string $transportId, float $quantity, string $unit): void
    {
        $footprint = $this->getCompanyCarbonFootprintRepository()->find(new CompanyCarbonFootprintId($id));

        Assert::assertNotNull($footprint);

        $activities = array_filter(
            $this->getActivityRepository()->findByIds(array_map(
                static fn(ActivityReference $reference): ActivityId => $reference->activityId,
                $footprint->activityReferences(),
            )),
            static fn(Activity $activity): bool => $activity instanceof TransportActivity && (string) $activity->transportId() === $transportId,
        );

        Assert::assertCount(1, $activities);

        $activity = array_values($activities)[0];
        Assert::assertInstanceOf(TransportActivity::class, $activity);
        Assert::assertEqualsWithDelta($quantity, $activity->quantity()->value(), 0.0001);
        Assert::assertSame(Unit::from($unit), $activity->quantity()->unit());
        Assert::assertNotNull($activity->weight());
        Assert::assertNotNull($activity->distanceKm());
    }

    #[Then('property carbon footprint :id should have source :source excluded in scope :scope')]
    public function propertyCarbonFootprintShouldHaveSourceExcludedInScope(string $id, string $source, string $scope): void
    {
        $footprint = $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id));

        Assert::assertNotNull($footprint);
        Assert::assertTrue($footprint->isSourceExcluded(Scope::from($scope), Source::from($source)));
    }

    #[Then('property carbon footprint :id should have :count activities of source :source in scope :scope')]
    public function propertyCarbonFootprintShouldHaveActivitiesOfSourceInScope(string $id, int $count, string $source, string $scope): void
    {
        $footprint = $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id));

        Assert::assertNotNull($footprint);
        Assert::assertCount($count, $footprint->activityIds(new ActivityPlacement(Scope::from($scope), Source::from($source))));
    }

    #[Then('company carbon footprint :id should have :count activities of source :source in scope :scope for property :propertyId')]
    public function companyCarbonFootprintShouldHaveActivitiesOfSourceInScopeForProperty(string $id, int $count, string $source, string $scope, string $propertyId): void
    {
        $footprint = $this->getCompanyCarbonFootprintRepository()->find(new CompanyCarbonFootprintId($id));

        Assert::assertNotNull($footprint);
        Assert::assertCount($count, $footprint->activityIds(new ActivityPlacement(
            Scope::from($scope),
            Source::from($source),
            propertyId: 'none' === $propertyId ? null : new PropertyId($propertyId),
        )));
    }

    #[Then(':subjectType carbon footprint :id should be completed')]
    public function carbonFootprintShouldBeCompleted(string $subjectType, string $id): void
    {
        Assert::assertTrue($this->findCarbonFootprint($subjectType, $id)->isCompleted());
    }

    #[Then(':subjectType carbon footprint :id should not be completed')]
    public function carbonFootprintShouldNotBeCompleted(string $subjectType, string $id): void
    {
        Assert::assertFalse($this->findCarbonFootprint($subjectType, $id)->isCompleted());
    }

    #[Then('the combustible activity of :subjectType carbon footprint :id has well-to-tank emissions of :value kg co2eq')]
    public function theCombustibleActivityHasWellToTankEmissions(string $subjectType, string $id, float $value): void
    {
        $activity = $this->singleActivityOf($subjectType, $id, CombustibleActivity::class);

        Assert::assertEqualsWithDelta($value, (float) $activity->wellToTankEmissions()->co2eq(), 0.0001);
    }

    #[Then('the electricity activity of :subjectType carbon footprint :id has well-to-tank emissions of :value kg co2eq')]
    public function theElectricityActivityHasWellToTankEmissions(string $subjectType, string $id, float $value): void
    {
        $activity = $this->singleActivityOf($subjectType, $id, ElectricityActivity::class);

        Assert::assertEqualsWithDelta($value, (float) $activity->wellToTankEmissions()->co2eq(), 0.0001);
    }

    #[Then('the electricity activity of :subjectType carbon footprint :id has location-based well-to-tank emissions of :value kg co2eq')]
    public function theElectricityActivityHasLocationBasedWellToTankEmissions(string $subjectType, string $id, float $value): void
    {
        $activity = $this->singleActivityOf($subjectType, $id, ElectricityActivity::class);

        $locationBasedWellToTankEmissions = $activity->locationBasedWellToTankEmissions();
        Assert::assertNotNull($locationBasedWellToTankEmissions);
        Assert::assertEqualsWithDelta($value, (float) $locationBasedWellToTankEmissions->co2eq(), 0.0001);
    }

    /**
     * @template T of Activity
     *
     * @param class-string<T> $activityClass
     *
     * @return T
     */
    private function singleActivityOf(string $subjectType, string $id, string $activityClass): Activity
    {
        $activities = array_values(array_filter(
            $this->getActivityRepository()->findByIds(array_map(
                static fn(ActivityReference $reference): ActivityId => $reference->activityId,
                $this->findCarbonFootprint($subjectType, $id)->activityReferences(),
            )),
            static fn(Activity $activity): bool => $activity instanceof $activityClass,
        ));

        Assert::assertCount(1, $activities);
        Assert::assertInstanceOf($activityClass, $activities[0]);

        return $activities[0];
    }

    private function wellToTankEmissionFactor(int $year): EmissionFactor
    {
        return new EmissionFactor(
            co2eq: '0.61',
            co2: '0.6',
            ch4: '0.01',
            n2o: '0.01',
            year: $year,
            emissionFactorGroupId: EmissionFactorGroupMother::default()->id(),
            source: 'DEFRA',
        );
    }

    #[Given('organizational provider contribution with id :id for :subjectType carbon footprint :footprintId and provider :providerId of account :account in mode :mode with token :token covering :sources exists')]
    public function organizationalProviderContributionExists(string $id, string $subjectType, string $footprintId, string $providerId, string $account, string $mode, string $token, string $sources): void
    {
        $this->registerOrganizationalProviderContribution($id, $subjectType, $footprintId, $providerId, $account, $mode, $token, $sources, null);
    }

    #[Given('organizational provider contribution with id :id for company carbon footprint :footprintId and provider :providerId of account :account in mode :mode with token :token covering :sources for property :propertyId exists')]
    public function organizationalProviderContributionForPropertyExists(string $id, string $footprintId, string $providerId, string $account, string $mode, string $token, string $sources, string $propertyId): void
    {
        $this->registerOrganizationalProviderContribution($id, 'company', $footprintId, $providerId, $account, $mode, $token, $sources, new PropertyId($propertyId));
    }

    #[Given('organizational provider contribution :id is ignored')]
    public function organizationalProviderContributionIsIgnored(string $id): void
    {
        $contribution = $this->getOrganizationalProviderContributionRepository()->find(new OrganizationalProviderContributionId($id));

        Assert::assertNotNull($contribution);

        $contribution->ignore();

        $this->getOrganizationalProviderContributionRepository()->add($contribution);
    }

    #[Given('organizational provider contribution :id has consent')]
    public function organizationalProviderContributionHasConsent(string $id): void
    {
        $contribution = $this->getOrganizationalProviderContributionRepository()->find(new OrganizationalProviderContributionId($id));

        Assert::assertNotNull($contribution);

        $contribution->grantConsent(ConsentProofMother::granted());

        $this->getOrganizationalProviderContributionRepository()->add($contribution);
    }

    #[When('I save the provider contribution form with reported emissions :rows in source :source')]
    public function iSaveTheProviderContributionFormWithReportedEmissions(string $rows, string $source): void
    {
        $this->saveProviderContributionForm($rows, $source, null);
    }

    #[When('I save the provider contribution form with categories :sources and reported emissions :rows in source :source')]
    public function iSaveTheProviderContributionFormWithCategoriesAndReportedEmissions(string $sources, string $rows, string $source): void
    {
        $this->saveProviderContributionForm($rows, $source, 'none' === $sources ? [] : array_map(static fn(string $value): Source => Source::from(trim($value)), explode(',', $sources)));
    }

    /** @param list<Source>|null $sources */
    private function saveProviderContributionForm(string $rows, string $source, ?array $sources): void
    {
        $form = $this->client->getCrawler()->filter('button[name$="[save]"]')->form();

        $reported = [];
        foreach (explode(',', $rows) as $row) {
            [$description, $quantity, $unit] = explode(':', $row);
            $reported[] = ['description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'activityId' => ''];
        }

        $parameters = $form->getPhpValues();
        $parameters['reported'][$source] = $reported;

        if (null !== $sources) {
            $choices = [];
            foreach (Scope::Scope3->providerSources() as $index => $choice) {
                if (in_array($choice, $sources, true)) {
                    $choices[$index] = $choice->value;
                }
            }
            $parameters['change_organizational_provider_contribution_sources']['sources'] = $choices;
        }

        $this->client->requestWithFiles($form->getMethod(), $form->getUri(), $parameters, [], ['HTTP_REFERER' => $form->getUri()]);
    }

    #[When('I submit the provider emissions form in mode :mode for source :source with rows :rows')]
    public function iSubmitTheProviderEmissionsForm(string $mode, string $source, string $rows): void
    {
        $this->submitScopeStep($this->providerEmissionsParameters($mode, $source, $rows));
    }

    #[When('I post the provider emissions of token :token in mode :mode for source :source with rows :rows')]
    public function iPostTheProviderEmissionsOfToken(string $token, string $mode, string $source, string $rows): void
    {
        $csrfToken = 'acceptance-csrf-token';
        $this->client->setSessionValue('_csrf/provider_contribution_emissions_' . $token, $csrfToken);

        $this->client->requestWithFiles(
            'POST',
            '/es/carbon-footprint/provider-contribution/' . $token . '/emissions',
            ['_token' => $csrfToken] + $this->providerEmissionsParameters($mode, $source, $rows),
        );
    }

    /** @return array<string, mixed> */
    private function providerEmissionsParameters(string $mode, string $source, string $rows): array
    {
        $sourceEnum = Source::from($source);
        $sectionKey = 'reported' === $mode
            ? Scope::Scope3->reportedSectionFor($sourceEnum)->key
            : array_values(array_filter(Scope::Scope3->sections(), static fn($section): bool => $section->source === $sourceEnum))[0]->key;

        $answers = [];
        foreach (explode(',', $rows) as $row) {
            [$field, $quantity, $unit] = explode(':', $row);
            $answers[] = ('reported' === $mode ? ['description' => $field] : ['itemId' => $field]) + ['quantity' => $quantity, 'unit' => $unit, 'activityId' => ''];
        }

        return ['mode' => [$source => $mode], $sectionKey => $answers];
    }

    #[When('I submit the provider emissions form without choosing the mode for source :source with rows :rows')]
    public function iSubmitTheProviderEmissionsFormWithoutMode(string $source, string $rows): void
    {
        $answers = [];
        foreach (explode(',', $rows) as $row) {
            [$description, $quantity, $unit] = explode(':', $row);
            $answers[] = ['description' => $description, 'quantity' => $quantity, 'unit' => $unit, 'activityId' => ''];
        }

        $this->submitScopeStep([Scope::Scope3->reportedSectionFor(Source::from($source))->key => $answers]);
    }

    #[Then('organizational provider contribution :id should have status :status')]
    public function organizationalProviderContributionShouldHaveStatus(string $id, string $status): void
    {
        $contribution = $this->getOrganizationalProviderContributionRepository()->find(new OrganizationalProviderContributionId($id));

        Assert::assertNotNull($contribution);
        Assert::assertSame($status, $contribution->status()->value);
    }

    #[Then('organizational provider contribution :id should cover :sources')]
    public function organizationalProviderContributionShouldCover(string $id, string $sources): void
    {
        $contribution = $this->getOrganizationalProviderContributionRepository()->find(new OrganizationalProviderContributionId($id));

        Assert::assertNotNull($contribution);
        Assert::assertSame(
            array_map(static fn(string $source): string => trim($source), explode(',', $sources)),
            array_map(static fn(Source $source): string => $source->value, $contribution->sources()),
        );
    }

    #[Then('the previous step link should point to :href')]
    public function thePreviousStepLinkShouldPointTo(string $href): void
    {
        $links = $this->client->getCrawler()->selectLink('Anterior');

        Assert::assertCount(1, $links);
        Assert::assertSame($href, $links->attr('href'));
    }

    #[Then('organizational provider contribution :id should be removed')]
    public function organizationalProviderContributionShouldBeRemoved(string $id): void
    {
        $contribution = $this->getOrganizationalProviderContributionRepository()->find(new OrganizationalProviderContributionId($id));

        Assert::assertTrue(null === $contribution || $contribution->isRemoved());
    }

    #[Then('there should be :count active organizational provider contributions for :subjectType carbon footprint :footprintId')]
    public function thereShouldBeActiveOrganizationalProviderContributions(string $count, string $subjectType, string $footprintId): void
    {
        Assert::assertCount((int) $count, $this->getOrganizationalProviderContributionRepository()->findActiveByFootprint(CarbonFootprintReportSubjectType::from($subjectType), $footprintId));
    }

    #[Then(':subjectType carbon footprint :id should have :count activities of provider :providerId in source :source')]
    public function carbonFootprintShouldHaveActivitiesOfProviderInSource(string $subjectType, string $id, string $count, string $providerId, string $source): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $providerIdObject = new ProviderId($providerId);

        $references = array_filter(
            $carbonFootprint->activityReferences(),
            static fn($reference): bool => Source::from($source) === $reference->placement->source
                && null !== $reference->placement->providerId
                && $providerIdObject->equals($reference->placement->providerId),
        );

        Assert::assertCount((int) $count, $references);
    }

    #[Then(':subjectType carbon footprint :id should have :count activities of provider :providerId in source :source for property :propertyId')]
    public function carbonFootprintShouldHaveActivitiesOfProviderInSourceForProperty(string $subjectType, string $id, string $count, string $providerId, string $source, string $propertyId): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $providerIdObject = new ProviderId($providerId);
        $propertyIdObject = 'unassigned' === $propertyId ? null : new PropertyId($propertyId);

        $references = array_filter(
            $carbonFootprint->activityReferences(),
            static fn($reference): bool => Source::from($source) === $reference->placement->source
                && null !== $reference->placement->providerId
                && $providerIdObject->equals($reference->placement->providerId)
                && (null === $propertyIdObject ? null === $reference->placement->propertyId : null !== $reference->placement->propertyId && $propertyIdObject->equals($reference->placement->propertyId)),
        );

        Assert::assertCount((int) $count, $references);
    }

    private function registerOrganizationalProviderContribution(
        string $id,
        string $subjectType,
        string $footprintId,
        string $providerId,
        string $account,
        string $mode,
        string $token,
        string $sources,
        ?PropertyId $propertyId,
    ): void {
        $contribution = new OrganizationalProviderContribution(new OrganizationalProviderContributionId($id));
        $contribution->register(
            subjectType: CarbonFootprintReportSubjectType::from($subjectType),
            carbonFootprintId: $footprintId,
            accountId: new AccountId($account),
            providerId: new ProviderId($providerId),
            propertyId: $propertyId,
            mode: ProviderContributionMode::from($mode),
            token: $token,
            sources: array_map(static fn(string $source): Source => Source::from(trim($source)), explode(',', $sources)),
            companyName: 'Provider Company',
        );

        $this->getOrganizationalProviderContributionRepository()->add($contribution);
    }

    #[Given('operator contribution with id :id for company carbon footprint :footprintId and property :propertyId of account :account with email :email and token :token exists')]
    public function operatorContributionExists(string $id, string $footprintId, string $propertyId, string $account, string $email, string $token): void
    {
        $companyCarbonFootprint = $this->companyCarbonFootprint($footprintId);

        $contribution = new OperatorContribution(new OperatorContributionId($id));
        $contribution->register(
            companyCarbonFootprintId: $companyCarbonFootprint->id(),
            accountId: new AccountId($account),
            propertyId: new PropertyId($propertyId),
            source: Source::Franchises,
            year: $companyCarbonFootprint->year(),
            emissionFactorGroupId: $companyCarbonFootprint->emissionFactorGroupId(),
            contactEmail: $email,
            contactName: null,
            contactLocale: Locale::Spanish,
            token: $token,
        );

        $user = UserMother::fromUsernameAndRoleAndAccount('operator-' . $id . '@contribution.internal', Role::Provider, new AccountId($account));
        $this->client->getContainer()->get(UserRepository::class)->add($user);

        $contribution->linkUser($user->id());

        $this->getOperatorContributionRepository()->add($contribution);
    }

    #[Given('operator contribution :id has consent')]
    public function operatorContributionHasConsent(string $id): void
    {
        $contribution = $this->operatorContribution($id);
        $contribution->grantConsent(ConsentProofMother::granted());

        $this->getOperatorContributionRepository()->add($contribution);
    }

    #[Given('operator contribution :id is precalculated')]
    public function operatorContributionIsPrecalculated(string $id): void
    {
        $contribution = $this->operatorContribution($id);
        $contribution->markAsPrecalculated();

        $this->getOperatorContributionRepository()->add($contribution);
    }

    #[Given('operator contribution :id is answered with a combustible :combustibleId activity of :co2eq kg')]
    public function operatorContributionIsAnsweredWithACombustibleActivity(string $id, string $combustibleId, string $co2eq): void
    {
        $contribution = $this->operatorContribution($id);
        $accountId = $contribution->accountId();
        Assert::assertNotNull($accountId);

        $activity = CombustibleActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            combustibleId: new CombustibleId($combustibleId),
            emissionFactor: new EmissionFactor('1.5', '1.0', '0.2', '0.3', $contribution->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::Liter, 'IPCC'),
            emissions: new Emissions($co2eq, $co2eq, '0', '0'),
            quantity: new Quantity(100.0, Unit::Liter),
        );
        $this->getActivityRepository()->save($activity);

        $contribution->addActivity($activity->id(), new ActivityPlacement(Scope::Scope1, Source::FixedFacilities));
        $contribution->answer();

        $this->getOperatorContributionRepository()->add($contribution);
    }

    #[Given('operator contribution :id is ignored')]
    public function operatorContributionIsIgnored(string $id): void
    {
        $contribution = $this->operatorContribution($id);
        $contribution->ignore();

        $this->getOperatorContributionRepository()->add($contribution);
    }

    #[When('I submit the operator data form with a combustible :combustibleId of :quantity :unit')]
    public function iSubmitTheOperatorDataFormWithACombustible(string $combustibleId, string $quantity, string $unit): void
    {
        $this->submitScopeStepRow('combustibles', ['itemId' => $combustibleId, 'quantity' => $quantity, 'unit' => $unit]);
    }

    #[When('I submit the operator data form with reported emissions :description of :quantity :unit for source :source')]
    public function iSubmitTheOperatorDataFormWithReportedEmissions(string $description, string $quantity, string $unit, string $source): void
    {
        $this->submitScopeStep([$source . '_reported' => [$this->reportedEmissionsRow($description, $quantity, $unit)]]);
    }

    #[When('I go to the :action action of operator contribution :id of company carbon footprint :footprintId')]
    public function iGoToTheActionOfOperatorContribution(string $action, string $id, string $footprintId): void
    {
        $csrfToken = $this->csrfTokenInCurrentSession($action);

        $this->client->request('GET', sprintf('/es/company-carbon-footprints/%s/operators/%s/%s?_token=%s', $footprintId, $id, $action, urlencode($csrfToken)));
    }

    #[Then('operator contribution :id should have status :status')]
    public function operatorContributionShouldHaveStatus(string $id, string $status): void
    {
        Assert::assertSame(ProviderContributionStatus::from($status), $this->operatorContribution($id)->status());
    }

    #[Then('operator contribution :id should have :count activities of source :source in scope :scope')]
    public function operatorContributionShouldHaveActivitiesOfSource(string $id, int $count, string $source, string $scope): void
    {
        Assert::assertCount($count, $this->operatorContribution($id)->activityIds(new ActivityPlacement(Scope::from($scope), Source::from($source))));
    }

    #[Then('there should be :count active operator contributions for company carbon footprint :footprintId')]
    public function thereShouldBeActiveOperatorContributions(int $count, string $footprintId): void
    {
        Assert::assertCount($count, $this->getOperatorContributionRepository()->findActiveByCompanyCarbonFootprint(new CompanyCarbonFootprintId($footprintId)));
    }

    #[Then('operator contribution :id should be removed')]
    public function operatorContributionShouldBeRemoved(string $id): void
    {
        Assert::assertNull($this->getOperatorContributionRepository()->find(new OperatorContributionId($id)));
    }

    private function operatorContribution(string $id): OperatorContribution
    {
        $contribution = $this->getOperatorContributionRepository()->find(new OperatorContributionId($id));

        Assert::assertNotNull($contribution);

        return $contribution;
    }

    private function getOperatorContributionRepository(): OperatorContributionRepository
    {
        return $this->client->getContainer()->get(OperatorContributionRepository::class);
    }

    private function getOrganizationalProviderContributionRepository(): OrganizationalProviderContributionRepository
    {
        return $this->client->getContainer()->get(OrganizationalProviderContributionRepository::class);
    }

    #[Given('organizational employee contribution with id :id for :subjectType carbon footprint :footprintId and employee :employeeId of account :account with token :token exists')]
    public function organizationalEmployeeContributionExists(string $id, string $subjectType, string $footprintId, string $employeeId, string $account, string $token): void
    {
        $contribution = new OrganizationalEmployeeContribution(new OrganizationalEmployeeContributionId($id));
        $contribution->register(
            subjectType: CarbonFootprintReportSubjectType::from($subjectType),
            carbonFootprintId: $footprintId,
            accountId: new AccountId($account),
            employeeId: new EmployeeId($employeeId),
            token: $token,
            employeeName: 'Employee ' . $employeeId,
        );

        $this->getOrganizationalEmployeeContributionRepository()->add($contribution);
    }

    #[Given('organizational employee contribution :id is answered with :weeks weeks, commute :commuteMobilityId :commuteKm km :days days :commuteOccupants occupants and trip :tripMobilityId :tripKm km :trips trips :tripOccupants occupants :nights nights')]
    public function organizationalEmployeeContributionIsAnswered(
        string $id,
        string $weeks,
        string $commuteMobilityId,
        string $commuteKm,
        string $days,
        string $commuteOccupants,
        string $tripMobilityId,
        string $tripKm,
        string $trips,
        string $tripOccupants,
        string $nights,
    ): void {
        $contribution = $this->organizationalEmployeeContribution($id);
        $contribution->answerCommuting(
            $contribution->workplacePropertyId(),
            (int) $weeks,
            [new CommuteAnswer(new MobilityId($commuteMobilityId), (float) $commuteKm, (int) $days, (int) $commuteOccupants)],
        );
        $contribution->answerBusinessTravel([new TripAnswer(new MobilityId($tripMobilityId), (float) $tripKm, (int) $trips, (int) $tripOccupants, (int) $nights)]);

        $this->getOrganizationalEmployeeContributionRepository()->add($contribution);
    }

    #[Given('organizational employee contribution :id has workplace :propertyId')]
    public function organizationalEmployeeContributionHasWorkplace(string $id, string $propertyId): void
    {
        $contribution = $this->organizationalEmployeeContribution($id);
        $contribution->answerCommuting(new PropertyId($propertyId), null, []);

        $this->getOrganizationalEmployeeContributionRepository()->add($contribution);
    }

    #[Given('organizational employee contribution :id is ignored')]
    public function organizationalEmployeeContributionIsIgnored(string $id): void
    {
        $contribution = $this->organizationalEmployeeContribution($id);
        $contribution->ignore();

        $this->getOrganizationalEmployeeContributionRepository()->add($contribution);
    }

    #[When('I submit the employees step form with employees :ids and total :total')]
    public function iSubmitTheEmployeesStepForm(string $ids, string $total): void
    {
        $this->iSubmitTheEmployeesStepFormWithButton('Siguiente', $ids, $total);
    }

    #[When('I submit the employees step form with button :button, employees :ids and total :total')]
    public function iSubmitTheEmployeesStepFormWithButton(string $button, string $ids, string $total): void
    {
        $selected = '' === $ids ? [] : explode(',', $ids);
        $form = $this->client->getCrawler()->selectButton($button)->form();
        $form['totalEmployees'] = $total;

        foreach ($form->all() as $name => $field) {
            if (!str_starts_with($name, 'employees[employeeIds]') || !$field instanceof ChoiceFormField) {
                continue;
            }

            if (in_array($field->availableOptionValues()[0] ?? null, $selected, true)) {
                $field->tick();
            } else {
                $field->untick();
            }
        }

        $this->client->submit($form);
    }

    #[When('I submit the providers step form with button :button and forced provider ids :ids')]
    public function iSubmitTheProvidersStepFormWithForcedProviderIds(string $button, string $ids): void
    {
        $form = $this->client->getCrawler()->selectButton($button)->form();
        $values = $form->getPhpValues();
        $values['providers']['providerIds'] = explode(',', $ids);

        $this->client->requestWithFiles($form->getMethod(), $form->getUri(), $values);
    }

    #[When('I submit the employees step form with button :button, forced employee ids :ids and total :total')]
    public function iSubmitTheEmployeesStepFormWithForcedEmployeeIds(string $button, string $ids, string $total): void
    {
        $form = $this->client->getCrawler()->selectButton($button)->form();
        $values = $form->getPhpValues();
        $values['employees']['employeeIds'] = explode(',', $ids);
        $values['totalEmployees'] = $total;

        $this->client->requestWithFiles($form->getMethod(), $form->getUri(), $values);
    }

    #[Then('event carbon footprint :id should have :count provider contributions')]
    public function eventCarbonFootprintShouldHaveProviderContributions(string $id, int $count): void
    {
        Assert::assertCount($count, $this->getProviderContributionRepository()->findByEventCarbonFootprintId(new EventCarbonFootprintId($id)));
    }

    #[Then('event carbon footprint :id should have :count employee contributions')]
    public function eventCarbonFootprintShouldHaveEmployeeContributions(string $id, int $count): void
    {
        Assert::assertCount($count, $this->getEmployeeContributionRepository()->findByEventCarbonFootprintId(new EventCarbonFootprintId($id)));
    }

    #[Then('organizational employee contribution :id should have status :status')]
    public function organizationalEmployeeContributionShouldHaveStatus(string $id, string $status): void
    {
        Assert::assertSame(EmployeeContributionStatus::from($status), $this->organizationalEmployeeContribution($id)->status());
    }

    #[Then('organizational employee contribution :id should have :commutes commutes and :trips trips')]
    public function organizationalEmployeeContributionShouldHaveCommutesAndTrips(string $id, string $commutes, string $trips): void
    {
        $contribution = $this->organizationalEmployeeContribution($id);

        Assert::assertCount((int) $commutes, $contribution->commutes());
        Assert::assertCount((int) $trips, $contribution->trips());
    }

    #[Then('organizational employee contribution :id should have commute :mobilityId :km km :days days :occupants occupants and :weeks weeks')]
    public function organizationalEmployeeContributionShouldHaveCommute(string $id, string $mobilityId, string $km, string $days, string $occupants, string $weeks): void
    {
        $contribution = $this->organizationalEmployeeContribution($id);
        $commutes = $contribution->commutes();

        Assert::assertCount(1, $commutes);
        Assert::assertSame($mobilityId, (string) $commutes[0]->mobilityId());
        Assert::assertEqualsWithDelta((float) $km, $commutes[0]->distanceKm(), 0.001);
        Assert::assertSame((int) $days, $commutes[0]->daysPerWeek());
        Assert::assertSame((int) $occupants, $commutes[0]->vehicleOccupants());
        Assert::assertSame((int) $weeks, $contribution->commutingWeeksPerYear());
    }

    #[Then('organizational employee contribution :id should have trip :mobilityId :km km :trips trips :occupants occupants :nights nights')]
    public function organizationalEmployeeContributionShouldHaveTrip(string $id, string $mobilityId, string $km, string $trips, string $occupants, string $nights): void
    {
        $contributionTrips = $this->organizationalEmployeeContribution($id)->trips();

        Assert::assertCount(1, $contributionTrips);
        Assert::assertSame($mobilityId, (string) $contributionTrips[0]->mobilityId());
        Assert::assertEqualsWithDelta((float) $km, $contributionTrips[0]->distanceKm(), 0.001);
        Assert::assertSame((int) $trips, $contributionTrips[0]->trips());
        Assert::assertSame((int) $occupants, $contributionTrips[0]->vehicleOccupants());
        Assert::assertSame((int) $nights, $contributionTrips[0]->hotelNights());
    }

    #[Then('organizational employee contribution :id should have workplace :propertyId')]
    public function organizationalEmployeeContributionShouldHaveWorkplace(string $id, string $propertyId): void
    {
        Assert::assertSame($propertyId, (string) $this->organizationalEmployeeContribution($id)->workplacePropertyId());
    }

    #[Then(':subjectType carbon footprint :id should have :count organizational employee contributions')]
    public function carbonFootprintShouldHaveOrganizationalEmployeeContributions(string $subjectType, string $id, string $count): void
    {
        Assert::assertCount((int) $count, $this->getOrganizationalEmployeeContributionRepository()->findByCarbonFootprint(CarbonFootprintReportSubjectType::from($subjectType), $id));
    }

    #[Then(':subjectType carbon footprint :id should have :count organizational employee contributions with status :status')]
    public function carbonFootprintShouldHaveOrganizationalEmployeeContributionsWithStatus(string $subjectType, string $id, string $count, string $status): void
    {
        $contributions = array_filter(
            $this->getOrganizationalEmployeeContributionRepository()->findByCarbonFootprint(CarbonFootprintReportSubjectType::from($subjectType), $id),
            static fn(OrganizationalEmployeeContribution $contribution): bool => EmployeeContributionStatus::from($status) === $contribution->status(),
        );

        Assert::assertCount((int) $count, $contributions);
    }

    #[Then(':subjectType carbon footprint :id should have :count employee activities in source :source')]
    public function carbonFootprintShouldHaveEmployeeActivitiesInSource(string $subjectType, string $id, string $count, string $source): void
    {
        $references = array_filter(
            $this->findCarbonFootprint($subjectType, $id)->activityReferences(),
            static fn($reference): bool => $reference->placement->fromEmployees && Source::from($source) === $reference->placement->source,
        );

        Assert::assertCount((int) $count, $references);
    }

    #[Then('company carbon footprint :id should have :count employee activities in source :source for property :propertyId')]
    public function companyCarbonFootprintShouldHaveEmployeeActivitiesInSourceForProperty(string $id, string $count, string $source, string $propertyId): void
    {
        $references = array_filter(
            $this->companyCarbonFootprint($id)->activityReferences(),
            static fn($reference): bool => $reference->placement->fromEmployees
                && Source::from($source) === $reference->placement->source
                && ('' === $propertyId ? null === $reference->placement->propertyId : $propertyId === (string) $reference->placement->propertyId),
        );

        Assert::assertCount((int) $count, $references);
    }

    #[Then(':subjectType carbon footprint :id should be precalculated')]
    public function carbonFootprintShouldBePrecalculated(string $subjectType, string $id): void
    {
        Assert::assertTrue($this->organizationalCarbonFootprint($subjectType, $id)->isPrecalculated());
    }

    #[Then(':subjectType carbon footprint :id should not be precalculated')]
    public function carbonFootprintShouldNotBePrecalculated(string $subjectType, string $id): void
    {
        Assert::assertFalse($this->organizationalCarbonFootprint($subjectType, $id)->isPrecalculated());
    }

    #[Then('property carbon footprint for property :propertyId and year :year should be precalculated')]
    public function propertyCarbonFootprintForPropertyAndYearShouldBePrecalculated(string $propertyId, int $year): void
    {
        $footprint = $this->getPropertyCarbonFootprintRepository()->findByPropertyIdAndYear(new PropertyId($propertyId), $year);

        Assert::assertNotNull($footprint);
        Assert::assertTrue($footprint->isPrecalculated());
    }

    #[Then('company carbon footprint for company :companyId and year :year should be precalculated')]
    public function companyCarbonFootprintForCompanyAndYearShouldBePrecalculated(string $companyId, int $year): void
    {
        $footprint = $this->getCompanyCarbonFootprintRepository()->findByCompanyIdAndYear(new CompanyId($companyId), $year);

        Assert::assertNotNull($footprint);
        Assert::assertTrue($footprint->isPrecalculated());
    }

    #[Then('property carbon footprint :id should have :co2eq kg in source :source')]
    public function propertyCarbonFootprintShouldHaveEmissionsInSource(string $id, string $co2eq, string $source): void
    {
        /** @var EmissionsBreakdownBuilder $breakdownBuilder */
        $breakdownBuilder = $this->client->getContainer()->get(EmissionsBreakdownBuilder::class);

        $breakdown = $breakdownBuilder->build($this->propertyCarbonFootprint($id), Scope::cases());

        Assert::assertEqualsWithDelta((float) $co2eq, (float) $breakdown->bySource[Source::from($source)->value]->co2eq(), 0.0001);
    }

    private function organizationalEmployeeContribution(string $id): OrganizationalEmployeeContribution
    {
        $contribution = $this->getOrganizationalEmployeeContributionRepository()->find(new OrganizationalEmployeeContributionId($id));

        Assert::assertNotNull($contribution);

        return $contribution;
    }

    private function getOrganizationalEmployeeContributionRepository(): OrganizationalEmployeeContributionRepository
    {
        return $this->client->getContainer()->get(OrganizationalEmployeeContributionRepository::class);
    }

    private function findCarbonFootprint(string $subjectType, string $id): CarbonFootprint
    {
        $carbonFootprint = match ($subjectType) {
            'event' => $this->getEventCarbonFootprintRepository()->find(new EventCarbonFootprintId($id)),
            'property' => $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id)),
            'company' => $this->getCompanyCarbonFootprintRepository()->find(new CompanyCarbonFootprintId($id)),
            default => null,
        };

        Assert::assertNotNull($carbonFootprint);

        return $carbonFootprint;
    }

    private function getPropertyCarbonFootprintRepository(): PropertyCarbonFootprintRepository
    {
        return $this->client->getContainer()->get(PropertyCarbonFootprintRepository::class);
    }

    private function getCompanyCarbonFootprintRepository(): CompanyCarbonFootprintRepository
    {
        return $this->client->getContainer()->get(CompanyCarbonFootprintRepository::class);
    }

    #[Given('mitigation measure category :name with id :id exists')]
    public function mitigationMeasureCategoryExists(string $name, string $id): void
    {
        $this->getMitigationMeasureCategoryRepository()->add(MitigationMeasureCategoryMother::fromNameAndId($name, $id));
    }

    #[Given('mitigation measure :name with id :id of category :categoryId reducing source :source between :min and :max exists')]
    public function mitigationMeasureExists(string $name, string $id, string $categoryId, string $source, string $min, string $max): void
    {
        $measure = MitigationMeasureMother::from(name: $name, id: $id, categoryId: new MitigationMeasureCategoryId($categoryId));
        $measure->setEffect(Source::from($source), (float) $min, (float) $max);

        $this->getMitigationMeasureRepository()->add($measure);
    }

    #[Given('mitigation measure :id is translated to :locale as :name')]
    public function mitigationMeasureIsTranslated(string $id, string $locale, string $name): void
    {
        $measure = $this->getMitigationMeasureRepository()->find(new MitigationMeasureId($id));
        Assert::assertNotNull($measure);

        $localeEnum = Locale::tryFrom($locale);
        Assert::assertNotNull($localeEnum);

        $measure->translate($name, $measure->defaultDescription(), $localeEnum);

        $this->getMitigationMeasureRepository()->add($measure);
    }

    #[Given('mitigation action :name with id :id for :subjectType carbon footprint :carbonFootprintId of account :account with target year :year exists')]
    public function mitigationActionExists(string $name, string $id, string $subjectType, string $carbonFootprintId, string $account, string $year): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $carbonFootprintId);

        $this->getMitigationActionRepository()->add(MitigationActionMother::from(
            id: $id,
            carbonFootprintId: $carbonFootprintId,
            name: $name,
            baseYear: $carbonFootprint->calculationYear(),
            targetYear: (int) $year,
            subjectType: CarbonFootprintReportSubjectType::from($subjectType),
            accountId: $account,
        ));
    }

    #[Given('mitigation action :id reduces source :source item :itemId by :reduction')]
    public function mitigationActionReducesSource(string $id, string $source, string $itemId, string $reduction): void
    {
        $action = $this->getMitigationActionRepository()->find(new MitigationActionId($id));
        Assert::assertNotNull($action);

        $action->setEffect(Source::from($source), $itemId, $itemId, (float) $reduction);

        $this->getMitigationActionRepository()->add($action);
    }

    #[Given(':subjectType carbon footprint :id has a combustible :combustibleId activity of :co2eq kg')]
    #[Given(':subjectType carbon footprint :id has a combustible :combustibleId activity of :co2eq kg for property :propertyId')]
    public function carbonFootprintHasACombustibleActivity(string $subjectType, string $id, string $combustibleId, string $co2eq, ?string $propertyId = null): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $accountId = $carbonFootprint->accountId();
        Assert::assertNotNull($accountId);

        $activity = CombustibleActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            combustibleId: new CombustibleId($combustibleId),
            emissionFactor: new EmissionFactor('1.5', '1.0', '0.2', '0.3', $carbonFootprint->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::Liter, 'IPCC'),
            emissions: new Emissions($co2eq, $co2eq, '0', '0'),
            quantity: new Quantity(100.0, Unit::Liter),
        );
        $this->getActivityRepository()->save($activity);

        $carbonFootprint->addActivity($activity->id(), new ActivityPlacement(Scope::Scope1, Source::FixedFacilities, propertyId: null !== $propertyId ? new PropertyId($propertyId) : null));

        match ($subjectType) {
            'property' => $this->getPropertyCarbonFootprintRepository()->add($this->propertyCarbonFootprint($id)),
            default => $this->getCompanyCarbonFootprintRepository()->add($this->companyCarbonFootprint($id)),
        };
    }

    #[Given(':subjectType carbon footprint :id has an electricity marketer :marketerId activity of :co2eq kg')]
    public function carbonFootprintHasAnElectricityActivity(string $subjectType, string $id, string $marketerId, string $co2eq): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $accountId = $carbonFootprint->accountId();
        Assert::assertNotNull($accountId);

        $activity = ElectricityActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            electricityMarketerId: new ElectricityMarketerId($marketerId),
            gdOFactorId: null,
            emissionFactor: new EmissionFactor('1.5', '1.0', '0.2', '0.3', $carbonFootprint->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::KWh, 'IPCC'),
            emissions: new Emissions($co2eq, $co2eq, '0', '0'),
            quantity: new Quantity(100.0, Unit::KWh),
        );
        $this->getActivityRepository()->save($activity);

        $carbonFootprint->addActivity($activity->id(), new ActivityPlacement(Scope::Scope2, Source::BuildingElectricity));

        match ($subjectType) {
            'property' => $this->getPropertyCarbonFootprintRepository()->add($this->propertyCarbonFootprint($id)),
            default => $this->getCompanyCarbonFootprintRepository()->add($this->companyCarbonFootprint($id)),
        };
    }

    #[Given('property carbon footprint :id has its mitigation plan started')]
    public function propertyCarbonFootprintHasItsMitigationPlanStarted(string $id): void
    {
        $propertyCarbonFootprint = $this->propertyCarbonFootprint($id);
        $propertyCarbonFootprint->answerScope(Scope::Scope3);

        $this->getPropertyCarbonFootprintRepository()->add($propertyCarbonFootprint);
    }

    #[Given('company carbon footprint :id has its mitigation plan started')]
    public function companyCarbonFootprintHasItsMitigationPlanStarted(string $id): void
    {
        $companyCarbonFootprint = $this->companyCarbonFootprint($id);
        $companyCarbonFootprint->answerScope(Scope::Scope3);

        $this->getCompanyCarbonFootprintRepository()->add($companyCarbonFootprint);
    }

    #[When('I submit the providers step form')]
    public function iSubmitTheProvidersStepForm(): void
    {
        $this->client->submit($this->client->getCrawler()->selectButton('Siguiente')->form());
    }

    #[Then('the wizard should show the step :label')]
    public function theWizardShouldShowTheStep(string $label): void
    {
        Assert::assertContains($label, $this->wizardStepLabels());
    }

    #[Then('the wizard should not show the step :label')]
    public function theWizardShouldNotShowTheStep(string $label): void
    {
        Assert::assertNotContains($label, $this->wizardStepLabels());
    }

    /** @return list<string> */
    private function wizardStepLabels(): array
    {
        return $this->client->getCrawler()->filter('.steps li span.d-none')->each(static fn($node): string => trim($node->text()));
    }

    #[When('I submit the mitigation plan step form')]
    public function iSubmitTheMitigationPlanStepForm(): void
    {
        $this->client->submit($this->client->getCrawler()->selectButton('Siguiente')->form());
    }

    #[Then(':subjectType carbon footprint :id should have :count mitigation actions')]
    public function carbonFootprintShouldHaveMitigationActions(string $subjectType, string $id, int $count): void
    {
        $actions = $this->getMitigationActionRepository()->findByFilter(new MitigationActionFilter(
            subjectType: CarbonFootprintReportSubjectType::from($subjectType),
            carbonFootprintId: $id,
            limit: 0,
        ));

        Assert::assertCount($count, $actions);
    }

    #[Then('mitigation action :id should be named :name in :locale')]
    public function mitigationActionShouldBeNamed(string $id, string $name, string $locale): void
    {
        $action = $this->getMitigationActionRepository()->find(new MitigationActionId($id));
        Assert::assertNotNull($action);

        $localeEnum = Locale::tryFrom($locale);
        Assert::assertNotNull($localeEnum);

        $translation = $action->translations()->getTranslationFor($localeEnum);
        $translatedName = $translation instanceof MitigationActionTranslation ? $translation->name() : $action->defaultName();

        Assert::assertSame($name, Locale::Spanish === $localeEnum ? $action->defaultName() : $translatedName);
    }

    #[Then('the only mitigation action of :subjectType carbon footprint :id should be named :name in :locale')]
    public function theOnlyMitigationActionShouldBeNamed(string $subjectType, string $id, string $name, string $locale): void
    {
        $actions = $this->getMitigationActionRepository()->findByFilter(new MitigationActionFilter(
            subjectType: CarbonFootprintReportSubjectType::from($subjectType),
            carbonFootprintId: $id,
            limit: 0,
        ));

        Assert::assertCount(1, $actions);

        $this->mitigationActionShouldBeNamed((string) $actions[0]->id(), $name, $locale);
    }

    #[Then('the only mitigation action of :subjectType carbon footprint :id should reduce source :source item :itemId by :reduction')]
    public function theOnlyMitigationActionShouldReduce(string $subjectType, string $id, string $source, string $itemId, string $reduction): void
    {
        $actions = $this->getMitigationActionRepository()->findByFilter(new MitigationActionFilter(
            subjectType: CarbonFootprintReportSubjectType::from($subjectType),
            carbonFootprintId: $id,
            limit: 0,
        ));

        Assert::assertCount(1, $actions);

        $effect = $actions[0]->effects()->forSourceAndItem(Source::from($source), $itemId);
        Assert::assertNotNull($effect);
        Assert::assertEqualsWithDelta((float) $reduction, $effect->reduction(), 0.0001);
    }

    #[Then('the only mitigation action of :subjectType carbon footprint :id should have no effects')]
    public function theOnlyMitigationActionShouldHaveNoEffects(string $subjectType, string $id): void
    {
        $actions = $this->getMitigationActionRepository()->findByFilter(new MitigationActionFilter(
            subjectType: CarbonFootprintReportSubjectType::from($subjectType),
            carbonFootprintId: $id,
            limit: 0,
        ));

        Assert::assertCount(1, $actions);
        Assert::assertCount(0, $actions[0]->effects());
    }

    #[Given('materiality decisions for :subjectType carbon footprint :id:')]
    public function materialityDecisionsForCarbonFootprint(string $subjectType, string $id, TableNode $table): void
    {
        $decisions = [];

        foreach ($table->getColumnsHash() as $row) {
            $topicNumber = '' === $row['topicNumber'] || '---' === $row['topicNumber'] ? null : (int) $row['topicNumber'];

            $decisions[] = new MaterialityDecisionInput(
                topicId: $row['topicId'] ?? sprintf('topic-%s', $topicNumber ?? 'custom'),
                topicNumber: $topicNumber,
                scorePercent: (float) str_replace(',', '.', $row['score']),
                thresholdPercent: (int) $row['threshold'],
                forcedByHighMagnitude: 'yes' === $row['forced'],
                verdict: MaterialityVerdict::from($row['verdict']),
            );
        }

        $carbonFootprint = $this->organizationalCarbonFootprint($subjectType, $id);
        $translator = $this->client->getContainer()->get('translator');
        Assert::assertInstanceOf(TranslatorInterface::class, $translator);
        $comments = (new MaterialityOmitCommentGenerator($translator))->forDecisions($carbonFootprint, $decisions);
        $carbonFootprint->applyMaterialityDecisions($decisions, $comments);

        match ($subjectType) {
            'property' => $this->getPropertyCarbonFootprintRepository()->add($this->propertyCarbonFootprint($id)),
            default => $this->getCompanyCarbonFootprintRepository()->add($this->companyCarbonFootprint($id)),
        };
    }

    #[Given(':subjectType carbon footprint :id has a purchase service activity :itemId in scope 3 for source :source')]
    public function carbonFootprintHasAPurchaseServiceActivityInScope3ForSource(string $subjectType, string $id, string $itemId, string $source): void
    {
        $carbonFootprint = $this->findCarbonFootprint($subjectType, $id);
        $accountId = $carbonFootprint->accountId();
        Assert::assertNotNull($accountId);

        $activity = PurchaseServiceActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            purchaseServiceId: new PurchaseServiceId($itemId),
            emissionFactor: new EmissionFactor('0.5', '0.5', '0', '0', $carbonFootprint->calculationYear(), EmissionFactorGroupMother::default()->id(), Unit::Euro, 'EXIOBASE'),
            emissions: new Emissions('500', '500', '0', '0'),
            quantity: new Quantity(1000.0, Unit::Euro),
        );
        $this->getActivityRepository()->save($activity);

        $carbonFootprint->addActivity($activity->id(), new ActivityPlacement(Scope::Scope3, Source::from($source)));

        match ($subjectType) {
            'property' => $this->getPropertyCarbonFootprintRepository()->add($this->propertyCarbonFootprint($id)),
            default => $this->getCompanyCarbonFootprintRepository()->add($this->companyCarbonFootprint($id)),
        };
    }

    #[Given('company carbon footprint :id has a non consolidated property :propertyId of source :source')]
    public function companyCarbonFootprintHasANonConsolidatedPropertyOfSource(string $id, string $propertyId, string $source): void
    {
        $companyCarbonFootprint = $this->companyCarbonFootprint($id);
        $companyCarbonFootprint->recordNonConsolidatedProperty(new PropertyId($propertyId), Source::from($source), null, null, new Emissions('100', '100', '0', '0'), null);

        $this->getCompanyCarbonFootprintRepository()->add($companyCarbonFootprint);
    }

    #[Then('company carbon footprint :id should have :count non consolidated properties')]
    public function companyCarbonFootprintShouldHaveNonConsolidatedProperties(string $id, int $count): void
    {
        Assert::assertCount($count, $this->companyCarbonFootprint($id)->nonConsolidatedPropertyLines());
    }

    #[When('I submit the scope 3 step form as it is')]
    public function iSubmitTheScope3StepFormAsItIs(): void
    {
        $this->client->submit($this->client->getCrawler()->filter('form')->form());
    }

    #[When('I submit the scope 3 step form including source :source with materiality justification :text')]
    public function iSubmitTheScope3StepFormIncludingSourceWithMaterialityJustification(string $source, string $text): void
    {
        $form = $this->client->getCrawler()->filter('form')->form();

        $excludedField = $form['exclusions[' . $source . '][excluded]'];
        Assert::assertInstanceOf(ChoiceFormField::class, $excludedField);
        $excludedField->untick();

        $form['materialityOverrides[' . $source . '][justification]'] = $text;

        $this->client->submit($form);
    }

    #[When('I submit the scope 3 step form excluding source :source with reason :reason and materiality justification :text')]
    public function iSubmitTheScope3StepFormExcludingSourceWithMaterialityJustification(string $source, string $reason, string $text): void
    {
        $form = $this->client->getCrawler()->filter('form')->form();

        $excludedField = $form['exclusions[' . $source . '][excluded]'];
        Assert::assertInstanceOf(ChoiceFormField::class, $excludedField);
        $excludedField->tick();

        $form['exclusions[' . $source . '][reason]'] = $reason;
        $form['materialityOverrides[' . $source . '][justification]'] = $text;

        $this->client->submit($form);
    }

    #[Then(':subjectType carbon footprint :id should have source :source excluded in scope :scope with reason :reason')]
    public function carbonFootprintShouldHaveSourceExcludedInScopeWithReason(string $subjectType, string $id, string $source, string $scope, string $reason): void
    {
        $exclusion = $this->organizationalCarbonFootprint($subjectType, $id)->exclusionFor(Scope::from($scope), Source::from($source));

        Assert::assertNotNull($exclusion);
        Assert::assertSame(ExclusionReason::from($reason), $exclusion->reason());
    }

    #[Then(':subjectType carbon footprint :id should not have source :source excluded in scope :scope')]
    public function carbonFootprintShouldNotHaveSourceExcludedInScope(string $subjectType, string $id, string $source, string $scope): void
    {
        Assert::assertFalse($this->organizationalCarbonFootprint($subjectType, $id)->isSourceExcluded(Scope::from($scope), Source::from($source)));
    }

    #[Then(':subjectType carbon footprint :id should have a materiality override on source :source')]
    public function carbonFootprintShouldHaveAMaterialityOverrideOnSource(string $subjectType, string $id, string $source): void
    {
        $decision = $this->organizationalCarbonFootprint($subjectType, $id)->materialityDecisionFor(Source::from($source));

        Assert::assertNotNull($decision);
        Assert::assertTrue($decision->isOverridden());
        Assert::assertNotNull($decision->overriddenByUserId());
    }

    #[Then(':subjectType carbon footprint :id should have :count materiality decisions')]
    public function carbonFootprintShouldHaveMaterialityDecisions(string $subjectType, string $id, int $count): void
    {
        Assert::assertCount($count, $this->organizationalCarbonFootprint($subjectType, $id)->materialityDecisions());
    }

    private function propertyCarbonFootprint(string $id): PropertyCarbonFootprint
    {
        $propertyCarbonFootprint = $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id));
        Assert::assertNotNull($propertyCarbonFootprint);

        return $propertyCarbonFootprint;
    }

    private function organizationalCarbonFootprint(string $subjectType, string $id): PropertyCarbonFootprint|CompanyCarbonFootprint
    {
        return 'property' === $subjectType ? $this->propertyCarbonFootprint($id) : $this->companyCarbonFootprint($id);
    }

    private function companyCarbonFootprint(string $id): CompanyCarbonFootprint
    {
        $companyCarbonFootprint = $this->getCompanyCarbonFootprintRepository()->find(new CompanyCarbonFootprintId($id));
        Assert::assertNotNull($companyCarbonFootprint);

        return $companyCarbonFootprint;
    }

    private function getMitigationMeasureCategoryRepository(): MitigationMeasureCategoryRepository
    {
        return $this->client->getContainer()->get(MitigationMeasureCategoryRepository::class);
    }

    private function getMitigationMeasureRepository(): MitigationMeasureRepository
    {
        return $this->client->getContainer()->get(MitigationMeasureRepository::class);
    }

    private function getMitigationActionRepository(): MitigationActionRepository
    {
        return $this->client->getContainer()->get(MitigationActionRepository::class);
    }

    private function getActivityRepository(): ActivityRepository
    {
        return $this->client->getContainer()->get(ActivityRepository::class);
    }

    #[Given('property carbon footprint :id is completed with :co2eq kg CO₂eq')]
    public function propertyCarbonFootprintIsCompletedWith(string $id, string $co2eq): void
    {
        $propertyCarbonFootprint = $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id));

        Assert::assertNotNull($propertyCarbonFootprint);

        $propertyCarbonFootprint->complete(new Emissions($co2eq));

        $this->getPropertyCarbonFootprintRepository()->add($propertyCarbonFootprint);
    }

    #[Given('property carbon footprint :id has a generated certificate with code :code and token :token and :stays stays')]
    public function propertyCarbonFootprintHasAGeneratedCertificate(string $id, string $code, string $token, int $stays): void
    {
        $propertyCarbonFootprint = $this->getPropertyCarbonFootprintRepository()->find(new PropertyCarbonFootprintId($id));

        Assert::assertNotNull($propertyCarbonFootprint);

        $propertyId = $propertyCarbonFootprint->propertyId();
        $accountId = $propertyCarbonFootprint->accountId();

        Assert::assertNotNull($propertyId);
        Assert::assertNotNull($accountId);

        $certificate = new PropertyCarbonFootprintCertificate(new PropertyCarbonFootprintCertificateId($id));
        $certificate->issue(
            propertyCarbonFootprintId: $propertyCarbonFootprint->id(),
            propertyId: $propertyId,
            accountId: $accountId,
            year: $propertyCarbonFootprint->year(),
            code: $code,
            verificationToken: $token,
            locale: Locale::Spanish,
            propertyName: $this->client->getContainer()->get(PropertyRepository::class)->find($propertyId)?->name() ?? '',
            accountName: $this->client->getContainer()->get(AccountRepository::class)->find($accountId)?->name() ?? '',
            stays: $stays,
            totalCo2eqKg: (float) $propertyCarbonFootprint->totalEmissions()->co2eq(),
            scope1Co2eqKg: 0.0,
            scope2Co2eqKg: 0.0,
            scope3Co2eqKg: null,
        );

        $localPath = sprintf('%s/%s.pdf', sys_get_temp_dir(), uniqid('footprint-certificate-', true));
        file_put_contents($localPath, '%PDF-1.7');

        try {
            $path = $this->getPropertyCarbonFootprintCertificateStorage()->store($certificate->id(), $accountId, Locale::Spanish, $localPath);
        } finally {
            @unlink($localPath);
        }

        $certificate->markGenerated([Locale::Spanish->value => $path]);

        $this->getPropertyCarbonFootprintCertificateRepository()->add($certificate);
    }

    #[When('I issue the certificate of property carbon footprint :id with :stays stays')]
    public function iIssueTheCertificateOfPropertyCarbonFootprint(string $id, string $stays): void
    {
        $token = $this->client->getContainer()->get(CsrfTokenManagerInterface::class)->getToken('submit')->getValue();

        $this->client->requestWithFiles(
            'POST',
            sprintf('/es/property-carbon-footprints/%s/certificate/issue', $id),
            ['issue_property_carbon_footprint_certificate' => ['stays' => $stays, '_token' => $token]],
            [],
            ['HTTP_SEC_FETCH_SITE' => 'same-origin'],
        );
    }

    #[Then('the certificate of property carbon footprint :id should be :status')]
    public function theCertificateOfPropertyCarbonFootprintShouldBe(string $id, string $status): void
    {
        $certificate = $this->latestPropertyCarbonFootprintCertificate($id);

        Assert::assertSame(PropertyCarbonFootprintCertificateStatus::from($status), $certificate->status(), (string) $certificate->failureReason());
    }

    #[Then('the certificate of property carbon footprint :id should have :value kg per stay')]
    public function theCertificateOfPropertyCarbonFootprintShouldHaveKgPerStay(string $id, string $value): void
    {
        Assert::assertSame((float) $value, $this->latestPropertyCarbonFootprintCertificate($id)->co2eqKgPerStay());
    }

    #[Then('property carbon footprint :id should have no certificate')]
    public function propertyCarbonFootprintShouldHaveNoCertificate(string $id): void
    {
        Assert::assertSame([], $this->getPropertyCarbonFootprintCertificateRepository()->findByPropertyCarbonFootprintId(new PropertyCarbonFootprintId($id)));
    }

    #[When('I go to the verification page of the certificate of property carbon footprint :id')]
    public function iGoToTheVerificationPageOfTheCertificateOfPropertyCarbonFootprint(string $id): void
    {
        $this->client->request('GET', '/es/footprint-certificate/' . $this->latestPropertyCarbonFootprintCertificate($id)->verificationToken());
    }

    #[When('I download the certificate of property carbon footprint :id')]
    public function iDownloadTheCertificateOfPropertyCarbonFootprint(string $id): void
    {
        $this->client->request('GET', sprintf('/es/property-carbon-footprint-certificates/%s/download', $this->latestPropertyCarbonFootprintCertificate($id)->id()));
    }

    private function latestPropertyCarbonFootprintCertificate(string $id): PropertyCarbonFootprintCertificate
    {
        $certificates = $this->getPropertyCarbonFootprintCertificateRepository()->findByPropertyCarbonFootprintId(new PropertyCarbonFootprintId($id));

        Assert::assertNotEmpty($certificates);

        return $certificates[0];
    }

    private function getPropertyCarbonFootprintCertificateRepository(): PropertyCarbonFootprintCertificateRepository
    {
        return $this->client->getContainer()->get(PropertyCarbonFootprintCertificateRepository::class);
    }

    private function getPropertyCarbonFootprintCertificateStorage(): PropertyCarbonFootprintCertificateStorage
    {
        return $this->client->getContainer()->get(PropertyCarbonFootprintCertificateStorage::class);
    }

    #[Given('a completed property carbon footprint of property :name for year :year with total :kg kg and stays :stays')]
    public function aCompletedPropertyCarbonFootprintOfPropertyForYearWithTotalAndStays(string $name, string $year, string $kg, string $stays): void
    {
        $this->ensureDefaultEmissionFactorGroupExists();

        $property = $this->client->getContainer()->get(PropertyRepository::class)->findByName($name);
        Assert::assertNotNull($property);
        $accountId = $property->accountId();
        Assert::assertNotNull($accountId);

        $footprint = PropertyCarbonFootprintMother::withEmployeesAnswered((string) $property->id(), sprintf('%s-%s', $property->id(), $year), (string) $accountId, (int) $year);

        $activity = CombustibleActivity::register(
            id: ActivityId::generate(),
            accountId: $accountId,
            combustibleId: CombustibleId::generate(),
            emissionFactor: new EmissionFactor('1.5', '1.5', '0', '0', (int) $year, EmissionFactorGroupMother::default()->id(), Unit::Liter, 'IPCC'),
            emissions: new Emissions($kg, $kg, '0', '0'),
            quantity: new Quantity((float) $kg / 1.5, Unit::Liter),
        );
        $this->getActivityRepository()->save($activity);

        $footprint->addActivity($activity->id(), new ActivityPlacement(Scope::Scope1, Source::FixedFacilities));

        if ('' !== $stays && '0' !== $stays) {
            $footprint->declareIntensityDenominators(new IntensityDenominators(stays: (int) $stays));
        }

        $footprint->complete(new Emissions($kg, $kg));

        $this->getPropertyCarbonFootprintRepository()->add($footprint);
    }

    #[Given('a sector benchmark for :segment :year :indicator with median :median')]
    public function aSectorBenchmarkWithMedian(string $segment, string $year, string $indicator, string $median): void
    {
        $this->client->getContainer()->get(SectorBenchmarkRepository::class)->add(SectorBenchmark::compute(
            SectorBenchmarkId::generate(),
            'company' === $segment ? CarbonFootprintReportSubjectType::Company : CarbonFootprintReportSubjectType::Property,
            $segment,
            (int) $year,
            IntensityIndicator::from($indicator),
            new SectorBenchmarkStatistics(
                sampleSize: SectorBenchmarkStatistics::MIN_SAMPLE_SIZE,
                accountCount: SectorBenchmarkStatistics::MIN_ACCOUNT_COUNT,
                median: (float) $median,
                percentile25: (float) $median * 0.5,
                percentile75: (float) $median * 1.5,
                mean: (float) $median,
            ),
        ));
    }

    #[Given('a base year declaration for property :name in :year')]
    public function aBaseYearDeclarationForPropertyIn(string $name, string $year): void
    {
        $property = $this->client->getContainer()->get(PropertyRepository::class)->findByName($name);
        Assert::assertNotNull($property);
        $accountId = $property->accountId();
        Assert::assertNotNull($accountId);

        $footprint = $this->getPropertyCarbonFootprintRepository()->findByPropertyIdAndYear($property->id(), (int) $year);
        Assert::assertNotNull($footprint);

        $this->client->getContainer()->get(BaseYearDeclarationRepository::class)->add(BaseYearDeclaration::declare(
            new BaseYearDeclarationId(sprintf('base-year-%s', $property->id())),
            CarbonFootprintReportSubjectType::Property,
            (string) $property->id(),
            $accountId,
            (int) $year,
            'Primer año con inventario completo',
            '5',
            IntensityIndicator::PerStay,
            $footprint->totalEmissions()->co2eq(),
        ));
    }

    #[Given('account :accountId has the contests feature enabled')]
    public function accountHasTheContestsFeatureEnabled(string $accountId): void
    {
        $repository = $this->client->getContainer()->get(AccountRepository::class);
        $account = $repository->find(new AccountId($accountId));
        Assert::assertNotNull($account);
        $current = $account->features();

        $account->changeFeatures(new AccountFeatures(
            accountTripCalculator: $current->accountTripCalculator(),
            propertyTripCalculators: $current->propertyTripCalculators(),
            events: $current->events(),
            compensation: $current->compensation(),
            organizationalCarbonFootprint: $current->organizationalCarbonFootprint(),
            contests: true,
        ));

        $repository->add($account);
    }

    #[Given('contest :name with id :id of account :account for :hostType :hostId exists')]
    public function contestOfAccountForHostExists(string $name, string $id, string $account, string $hostType, string $hostId): void
    {
        $this->contestWithMechanicsExists($name, $id, $account, $hostType, $hostId, 'calculation', 'draw');
    }

    #[Given('contest :name with id :id of account :account for :hostType :hostId with participation :participation and award :award exists')]
    public function contestWithMechanicsExists(string $name, string $id, string $account, string $hostType, string $hostId, string $participation, string $award): void
    {
        $awardMode = ContestAwardMode::from($award);
        $contest = new Contest(new ContestId($id));
        $contest->register(
            accountId: new AccountId($account),
            participationMode: ContestParticipationMode::from($participation),
            awardMode: $awardMode,
            winnersCount: $awardMode->needsWinnersCount() ? 1 : null,
            platformDraw: false,
            adultsOnly: false,
            name: $name,
            description: 'Descripción del concurso ' . $name,
            prizeDescription: 'Premio del concurso ' . $name,
            terms: 'Bases del concurso ' . $name,
            organizerName: 'Organizador ' . $name,
            organizerTaxId: 'B00000000',
            organizerContactEmail: 'organizador@example.com',
            privacyPolicyUrl: null,
            startsAt: new \DateTimeImmutable('-1 day'),
            endsAt: new \DateTimeImmutable('+30 days'),
            hosts: [new ContestHostReference(ContestHostType::from($hostType), $hostId)],
            allowedCountries: [],
        );

        $this->contestRepository()->add($contest);
    }

    #[Given('contest :id has :winners winners')]
    public function contestHasWinners(string $id, int $winners): void
    {
        $this->reconfigureContest($id, winnersCount: $winners);
    }

    #[Given('contest :id is drawn by the platform')]
    public function contestIsDrawnByThePlatform(string $id): void
    {
        $this->reconfigureContest($id, platformDraw: true);
    }

    #[Given('contest :id requires adults')]
    public function contestRequiresAdults(string $id): void
    {
        $this->reconfigureContest($id, adultsOnly: true);
    }

    #[Given('contest :id only admits countries :isos')]
    public function contestOnlyAdmitsCountries(string $id, string $isos): void
    {
        $this->reconfigureContest($id, allowedCountries: array_values(array_filter(array_map('trim', explode(',', $isos)))));
    }

    #[Given('contest :id runs from :startsAt to :endsAt')]
    public function contestRunsFromTo(string $id, string $startsAt, string $endsAt): void
    {
        $this->reconfigureContest($id, startsAt: new \DateTimeImmutable($startsAt), endsAt: new \DateTimeImmutable($endsAt));
    }

    #[Given('contest :id is also offered in :hostType :hostId')]
    public function contestIsAlsoOfferedIn(string $id, string $hostType, string $hostId): void
    {
        $contest = $this->contest($id);
        $this->reconfigureContest($id, hosts: [...$contest->hostReferences(), new ContestHostReference(ContestHostType::from($hostType), $hostId)]);
    }

    #[Given('contest :id is no longer offered in :hostType :hostId')]
    public function contestIsNoLongerOfferedIn(string $id, string $hostType, string $hostId): void
    {
        $removed = new ContestHostReference(ContestHostType::from($hostType), $hostId);

        $this->reconfigureContest($id, hosts: array_values(array_filter(
            $this->contest($id)->hostReferences(),
            static fn(ContestHostReference $host): bool => !$host->equals($removed),
        )));
    }

    #[When('I go back to the checkout of the latest contribution of attendee survey :token')]
    public function iGoBackToTheCheckoutOfTheLatestContributionOfAttendeeSurvey(string $token): void
    {
        $contributions = $this->client->getContainer()->get(ProjectContributionRepository::class)->findByFilter(new ProjectContributionFilter(limit: 0));
        Assert::assertNotEmpty($contributions);

        usort($contributions, static fn(ProjectContribution $a, ProjectContribution $b): int => [$a->registeredAt(), (string) $a->id()] <=> [$b->registeredAt(), (string) $b->id()]);
        $latest = end($contributions);

        $this->client->request('GET', sprintf(
            '/es/carbon-footprint/attendee-survey/%s/result/%s/compensate/%s',
            $token,
            (string) $latest->originId(),
            (string) $latest->projectId(),
        ));
    }

    #[When('I go to the payment return of the latest contribution of attendee survey :token')]
    public function iGoToThePaymentReturnOfTheLatestContributionOfAttendeeSurvey(string $token): void
    {
        $contributions = $this->client->getContainer()->get(ProjectContributionRepository::class)->findByFilter(new ProjectContributionFilter(limit: 0));
        Assert::assertNotEmpty($contributions);

        usort($contributions, static fn(ProjectContribution $a, ProjectContribution $b): int => [$a->registeredAt(), (string) $a->id()] <=> [$b->registeredAt(), (string) $b->id()]);

        $this->client->request('GET', sprintf('/es/carbon-footprint/attendee-survey/%s/contribution/%s/return', $token, (string) end($contributions)->id()));
    }

    #[Given('contest :id is published')]
    public function contestIsPublished(string $id): void
    {
        $contest = $this->contest($id);
        $contest->publish(UserId::generate(), new \DateTimeImmutable('-1 hour'));
        $this->contestRepository()->add($contest);
    }

    #[Given('contest :id is closed')]
    public function contestIsClosed(string $id): void
    {
        $contest = $this->contest($id);
        $contest->close(new \DateTimeImmutable('NOW'));
        $this->contestRepository()->add($contest);
    }

    #[Given('contest :id has :count confirmed entries')]
    public function contestHasConfirmedEntries(string $id, int $count): void
    {
        $contest = $this->contest($id);

        for ($i = 1; $i <= $count; ++$i) {
            $this->addConfirmedEntry($contest, sprintf('Apuntado %d', $contest->confirmedEntries() + 1), sprintf('apuntado%d-%s@example.com', $contest->confirmedEntries() + 1, $id));
        }
    }

    #[Given('contest :id has a confirmed entry with id :entryId named :name and email :email')]
    public function contestHasAConfirmedEntryNamed(string $id, string $entryId, string $name, string $email): void
    {
        $this->addConfirmedEntry($this->contest($id), $name, $email, $entryId);
    }

    private function addConfirmedEntry(Contest $contest, string $name, string $email, ?string $entryId = null): void
    {
        $accountId = $contest->accountId();
        Assert::assertNotNull($accountId);
        $entries = $this->contestEntryRepository();

        $entry = new ContestEntry(null === $entryId ? ContestEntryId::generate() : new ContestEntryId($entryId));
        $entry->register(
            contestId: $contest->id(),
            accountId: $accountId,
            host: $contest->hostReferences()[0],
            origin: ProjectContributionOrigin::AttendeeSurveyResponse,
            originId: 'origin-' . bin2hex(random_bytes(6)),
            projectContributionId: null,
            name: $name,
            email: $email,
            phone: null,
            country: 'ES',
            locale: Locale::Spanish,
            consentProof: new ConsentProof(new \DateTimeImmutable('NOW'), $contest->termsVersion(), 'es', '127.0.0.1'),
            at: new \DateTimeImmutable('NOW'),
        );
        $entry->confirm($contest->countConfirmedEntry(), new \DateTimeImmutable('NOW'));

        if ($contest->awardsOnConfirmation($entries->countWinners($contest->id()))) {
            $entry->award(new \DateTimeImmutable('NOW'));
        }

        $entries->add($entry);
        $this->contestRepository()->add($contest);
    }

    /**
     * @param list<string>|null               $allowedCountries
     * @param list<ContestHostReference>|null $hosts
     */
    private function reconfigureContest(
        string $id,
        ?int $winnersCount = null,
        ?bool $platformDraw = null,
        ?bool $adultsOnly = null,
        ?array $allowedCountries = null,
        ?\DateTimeImmutable $startsAt = null,
        ?\DateTimeImmutable $endsAt = null,
        ?array $hosts = null,
    ): void {
        $contest = $this->contest($id);
        $contest->update(
            participationMode: $contest->participationMode(),
            awardMode: $contest->awardMode(),
            winnersCount: $winnersCount ?? $contest->winnersCount(),
            platformDraw: $platformDraw ?? $contest->platformDraw(),
            adultsOnly: $adultsOnly ?? $contest->adultsOnly(),
            name: $contest->name(),
            description: $contest->description(),
            prizeDescription: $contest->prizeDescription(),
            terms: $contest->terms(),
            organizerName: $contest->organizerName(),
            organizerTaxId: $contest->organizerTaxId(),
            organizerContactEmail: $contest->organizerContactEmail(),
            privacyPolicyUrl: $contest->privacyPolicyUrl(),
            startsAt: $startsAt ?? $contest->startsAt(),
            endsAt: $endsAt ?? $contest->endsAt(),
            hosts: $hosts ?? $contest->hostReferences(),
            allowedCountries: $allowedCountries ?? $contest->allowedCountryIsos(),
        );

        $this->contestRepository()->add($contest);
    }

    private function contest(string $id): Contest
    {
        $contest = $this->contestRepository()->find(new ContestId($id));
        Assert::assertNotNull($contest, sprintf('Contest "%s" not found', $id));

        return $contest;
    }

    private function contestRepository(): ContestRepository
    {
        return $this->client->getContainer()->get(ContestRepository::class);
    }

    private function contestEntryRepository(): ContestEntryRepository
    {
        return $this->client->getContainer()->get(ContestEntryRepository::class);
    }
}
