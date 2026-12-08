<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Security;

use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Infrastructure\Symfony\Security\AuthorizerFactory;
use App\Security\Infrastructure\Symfony\Security\AuthorizerVoter;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\TwoFactorToken;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class AuthorizerVoterTest extends TestCase
{
    public function testDeniesWithPendingTwoFactor(): void
    {
        $superAdmin = UserMother::superAdminUser();
        $subject = UserMother::fromUsernameAndRole('user', Role::User);

        $sut = $this->createSUT($superAdmin);
        $token = new TwoFactorToken($this->tokenFor($superAdmin), 'main', false);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($token, $subject, ['view']));
    }

    public function testGrantsWithAuthenticatedToken(): void
    {
        $superAdmin = UserMother::superAdminUser();
        $subject = UserMother::fromUsernameAndRole('user', Role::User);

        $sut = $this->createSUT($superAdmin);

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $sut->vote($this->tokenFor($superAdmin), $subject, ['view']));
    }

    private function createSUT(User $loggedUser): AuthorizerVoter
    {
        return new AuthorizerVoter(new FakeLoggedUser($loggedUser), new AuthorizerFactory([UserAuthorizerMother::create()]));
    }

    private function tokenFor(User $user): TokenInterface
    {
        $securityUser = new SecurityUser($user);

        return new UsernamePasswordToken($securityUser, 'main', $securityUser->getRoles());
    }
}
