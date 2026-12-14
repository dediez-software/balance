<?php

declare(strict_types=1);

namespace App\Property\Application\Property;

use App\Property\Domain\Model\Property\Property;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserRepository;

class PropertyManagerCandidates
{
    public function __construct(private readonly UserRepository $userRepository) {}

    /** @return list<User> */
    public function forAccount(AccountId $accountId): array
    {
        return $this->candidates($accountId, $this->canBeAssigned(...));
    }

    /** @return list<User> */
    public function forProperty(Property $property): array
    {
        $accountId = $property->accountId();

        if (!$accountId instanceof AccountId) {
            return [];
        }

        return $this->candidates(
            $accountId,
            fn(User $user): bool => $this->canBeAssigned($user) || $property->isManagedBy($user->id()),
        );
    }

    /**
     * @param \Closure(User): bool $isCandidate
     *
     * @return list<User>
     */
    private function candidates(AccountId $accountId, \Closure $isCandidate): array
    {
        $users = array_filter($this->userRepository->findByAccountId($accountId), $isCandidate);

        usort($users, static fn(User $a, User $b): int => strcasecmp($a->username(), $b->username()));

        return $users;
    }

    private function canBeAssigned(User $user): bool
    {
        return !$user->hasRole(Role::Owner)
            && !$user->hasRole(Role::Admin)
            && !$user->hasRole(Role::SuperAdmin);
    }
}
