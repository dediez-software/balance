<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Security;

use App\Security\Application\Action;
use App\Security\Application\User\UserAuthorizer;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserRepository;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\TwoFactorToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, SecurityUser>
 */
class UserImpersonationVoter extends Voter
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly UserAuthorizer $userAuthorizer,
    ) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return 'CAN_SWITCH_USER' === $attribute && $subject instanceof SecurityUser;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        if ($token instanceof TwoFactorToken) {
            return false;
        }

        $tokenUser = $token->getUser();

        if (!$tokenUser instanceof SecurityUser) {
            return false;
        }

        $current = $this->userRepository->find($tokenUser->id());
        $target = $this->userRepository->find($subject->id());

        if (!$current instanceof User || !$target instanceof User) {
            return false;
        }

        return $this->userAuthorizer->canDoThat($target, Action::Impersonate, $current);
    }
}
