<?php

declare(strict_types=1);

namespace App\CarbonFootprint\Infrastructure\UI\Web\Public\PropertyTrip\Contribution;

use App\Balance\Application\ContributionCertificate\Send\SendContributionCertificateService;
use App\Balance\Domain\Model\ContributionCertificate\ContributionCertificateRepository;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionRepository;
use App\CarbonFootprint\Application\TripCalculationLink\GetByToken\GetTripCalculationLinkByTokenService;
use App\CarbonFootprint\Domain\Model\TripCalculation\TripCalculationRepository;
use App\CarbonFootprint\Infrastructure\UI\Web\ProjectContribution\ContributionCertificateTrait;
use App\CarbonFootprint\Infrastructure\UI\Web\Public\PropertyTrip\PropertyTripPublicControllerTrait;
use App\CarbonFootprint\Infrastructure\UI\Web\Public\PropertyTrip\PublicTripRoutes;
use App\CarbonFootprint\Infrastructure\UI\Web\Public\PublicFormRateLimiter;
use App\Security\Domain\Model\Account\AccountId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

#[Route(
    '/carbon-footprint/property-trip/{token}/contribution/{contributionId}/certificate/email',
    name: 'public_carbon_footprint_property_trip_contribution_certificate_email',
    methods: ['POST'],
)]
#[Route(
    '/carbon-footprint/trip/{token}/contribution/{contributionId}/certificate/email',
    name: 'public_carbon_footprint_trip_contribution_certificate_email',
    methods: ['POST'],
)]
class CertificateEmailController extends AbstractController
{
    use PropertyTripPublicControllerTrait;
    use PropertyTripContributionTrait;
    use ContributionCertificateTrait;

    public function __construct(
        private PublicFormRateLimiter $propertyTripRateLimiter,
        private RateLimiterFactory $certificateResendLimiter,
    ) {}

    public function __invoke(
        string $token,
        string $contributionId,
        GetTripCalculationLinkByTokenService $getByToken,
        ProjectContributionRepository $projectContributionRepository,
        TripCalculationRepository $tripCalculationRepository,
        ContributionCertificateRepository $contributionCertificateRepository,
        SendContributionCertificateService $sendContributionCertificate,
        Request $request,
    ): Response {
        if ($limited = $this->propertyTripRateLimiter->check($request)) {
            return $limited;
        }

        if (!$this->isCsrfTokenValid('property_trip_' . $token, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Token CSRF no válido');
        }

        $link = $this->resolveLink($token, $getByToken);

        if (null === $link) {
            return $this->propertyTripInvalidResponse($this->propertyTripRateLimiter, $request);
        }

        $projectContribution = $this->resolveContribution($contributionId, $link, $projectContributionRepository, $tripCalculationRepository);
        $accountId = $projectContribution?->accountId();

        if (!$accountId instanceof AccountId) {
            return $this->propertyTripInvalidResponse($this->propertyTripRateLimiter, $request);
        }

        $certificate = $this->resolveCertificate(
            $accountId,
            $contributionId,
            $projectContributionRepository,
            $contributionCertificateRepository,
        );

        if (null === $certificate) {
            return $this->propertyTripInvalidResponse($this->propertyTripRateLimiter, $request);
        }

        $this->resendCertificate(
            $certificate,
            trim($request->request->getString('email')),
            $this->certificateResendLimiter,
            $sendContributionCertificate,
        );

        return $this->redirectToRoute(
            PublicTripRoutes::for($link->tripCalculationLink)->name('_contribution_return'),
            ['token' => $token, 'contributionId' => $contributionId],
        );
    }
}
