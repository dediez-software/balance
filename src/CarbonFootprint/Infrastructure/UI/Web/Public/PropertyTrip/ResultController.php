<?php

declare(strict_types=1);

namespace App\CarbonFootprint\Infrastructure\UI\Web\Public\PropertyTrip;

use App\Balance\Application\ProjectContribution\Options\ListContributionOptionsRequest;
use App\Balance\Application\ProjectContribution\Options\ListContributionOptionsService;
use App\CarbonFootprint\Application\Trip\PerPersonTripEmissionsCalculator;
use App\CarbonFootprint\Application\Trip\TripCalculationContributionOrigin;
use App\CarbonFootprint\Application\TripCalculationLink\GetByToken\GetTripCalculationLinkByTokenRequest;
use App\CarbonFootprint\Application\TripCalculationLink\GetByToken\GetTripCalculationLinkByTokenService;
use App\CarbonFootprint\Domain\Model\TripCalculation\TripCalculationId;
use App\CarbonFootprint\Domain\Model\TripCalculation\TripCalculationRepository;
use App\CarbonFootprint\Domain\Model\TripCalculationLink\TripCalculationLinkId;
use App\CarbonFootprint\Domain\Model\TripCalculationLink\TripCalculationLinkTokenInvalidException;
use App\CarbonFootprint\Infrastructure\UI\Web\ProjectContribution\ContributionContext;
use App\CarbonFootprint\Infrastructure\UI\Web\Public\Contest\ContestPublicHandler;
use App\CarbonFootprint\Infrastructure\UI\Web\Public\PropertyTrip\Contribution\PropertyTripContributionTrait;
use App\CarbonFootprint\Infrastructure\UI\Web\Public\PublicFormRateLimiter;
use App\Security\Domain\Model\Account\AccountId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/carbon-footprint/property-trip/{token}/result/{tripCalculationId}', name: 'public_carbon_footprint_property_trip_result', methods: ['GET'])]
#[Route('/carbon-footprint/trip/{token}/result/{tripCalculationId}', name: 'public_carbon_footprint_trip_result', methods: ['GET'])]
class ResultController extends AbstractController
{
    use PropertyTripPublicControllerTrait;
    use PropertyTripContributionTrait;

    public function __construct(
        private PublicFormRateLimiter $propertyTripRateLimiter,
    ) {}

    public function __invoke(
        string $token,
        string $tripCalculationId,
        GetTripCalculationLinkByTokenService $getByToken,
        TripCalculationRepository $tripCalculationRepository,
        ListContributionOptionsService $listContributionOptions,
        PerPersonTripEmissionsCalculator $perPersonTripEmissionsCalculator,
        ContestPublicHandler $contestHandler,
        Request $request,
    ): Response {
        if ($limited = $this->propertyTripRateLimiter->check($request)) {
            return $limited;
        }

        try {
            $response = $getByToken(new GetTripCalculationLinkByTokenRequest($token));
        } catch (TripCalculationLinkTokenInvalidException) {
            return $this->propertyTripInvalidResponse($this->propertyTripRateLimiter, $request);
        }

        $this->brandFor($response->accountId);

        $tripCalculation = $tripCalculationRepository->find(new TripCalculationId($tripCalculationId));
        $linkId = $tripCalculation?->tripCalculationLinkId();

        if (!$linkId instanceof TripCalculationLinkId || !$linkId->equals($response->tripCalculationLink->id())) {
            return $this->propertyTripInvalidResponse($this->propertyTripRateLimiter, $request);
        }

        $mobilityNames = [];

        foreach ($response->mobilities as $mobility) {
            $mobilityNames[(string) $mobility->id()] = $mobility->name();
        }

        $accountId = $response->accountId;
        $hasContributionOptions = false;
        $offersContact = false;

        if ($accountId instanceof AccountId) {
            $options = $listContributionOptions(new ListContributionOptionsRequest(
                accountId: $accountId,
                co2eqKg: (float) $tripCalculation->emissions()->co2eq(),
                allowSharedCredit: true,
                propertyId: $response->property?->id(),
            ));

            $hasContributionOptions = !$options->isEmpty();
            $offersContact = $options->offersContact();
        }

        $contest = $contestHandler->activeContest(ContestPublicHandler::hostForTripCalculationLink($response->tripCalculationLink));
        $contestEntry = null !== $contest && $accountId instanceof AccountId ? $contestHandler->entryFor($contest, new ContributionContext(
            accountId: $accountId,
            co2eqKg: (float) $tripCalculation->emissions()->co2eq(),
            origin: TripCalculationContributionOrigin::for($response->tripCalculationLink),
            originId: $tripCalculationId,
            originName: $response->ownerName,
            token: $token,
        )) : null;

        return $this->render('@carbon_footprint/public/property_trip/result.html.twig', [
            'token' => $token,
            'ownerName' => $response->ownerName,
            'asksForDestination' => $response->asksForDestination,
            'routePrefix' => PublicTripRoutes::for($response->tripCalculationLink)->prefix,
            'tripCalculation' => $tripCalculation,
            'emissionsPerPerson' => $perPersonTripEmissionsCalculator->forTripCalculations([$tripCalculation]),
            'mobilityNames' => $mobilityNames,
            'hasContributionOptions' => $hasContributionOptions,
            'offersContact' => $offersContact,
            'scope' => $response->tripCalculationLink->scope(),
        ] + $contestHandler->viewParameters($contest, $contestEntry, $this->contributionRoutes($response->tripCalculationLink, $token, $tripCalculationId)));
    }
}
