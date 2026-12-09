<?php

declare(strict_types=1);

namespace App\CarbonFootprint\Infrastructure\UI\Web\ProjectContribution;

use App\Balance\Domain\Model\ProjectContribution\ProjectContributionOrigin;
use App\Property\Domain\Model\Property\PropertyId;
use App\Security\Domain\Model\Account\AccountId;

final readonly class ContributionContext
{
    public function __construct(
        public AccountId $accountId,
        public float $co2eqKg,
        public ProjectContributionOrigin $origin,
        public string $originId,
        public string $originName,
        public string $token,
        public bool $allowSharedCredit = false,
        public ?PropertyId $propertyId = null,
        public ?int $reservationHours = null,
        public bool $onePendingPerOrigin = false,
    ) {}
}
