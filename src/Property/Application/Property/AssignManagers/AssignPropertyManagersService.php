<?php

declare(strict_types=1);

namespace App\Property\Application\Property\AssignManagers;

use App\Property\Application\Property\PropertyAuthorizer;
use App\Property\Application\Property\PropertyManagerCandidates;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Security\Application\Action;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class AssignPropertyManagersService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(private PropertyRepository $repository, private PropertyAuthorizer $authorizer, private PropertyManagerCandidates $candidates) {}

    public function __invoke(AssignPropertyManagersRequest $request, User $user): AssignPropertyManagersResponse
    {
        $property = $this->repository->find($request->propertyId);

        if (null == $property) {
            throw new \InvalidArgumentException('Property not found');
        }

        $this->authorizer->denyUnlessCanDoThat($property, Action::AssignManagers, $user);

        $this->denyUnlessAllAreCandidates($property, $request->managerIds);

        foreach ($property->managerIds() as $managerId) {
            if (!$this->contains($request->managerIds, $managerId)) {
                $property->unassignManager($managerId);
            }
        }

        foreach ($request->managerIds as $managerId) {
            $property->assignManager($managerId);
        }

        $this->repository->add($property);

        return new AssignPropertyManagersResponse(
            propertyId: $property->id(),
            managerIds: $property->managerIds(),
        );
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof AssignPropertyManagersRequest;
    }

    /** @param UserId[] $managerIds */
    private function denyUnlessAllAreCandidates(Property $property, array $managerIds): void
    {
        $candidateIds = array_map(
            static fn(User $candidate): UserId => $candidate->id(),
            $this->candidates->forProperty($property),
        );

        foreach ($managerIds as $managerId) {
            if (!$this->contains($candidateIds, $managerId)) {
                throw new \InvalidArgumentException('The user cannot manage this property');
            }
        }
    }

    /** @param UserId[] $userIds */
    private function contains(array $userIds, UserId $userId): bool
    {
        foreach ($userIds as $candidateId) {
            if ($candidateId->equals($userId)) {
                return true;
            }
        }

        return false;
    }
}
