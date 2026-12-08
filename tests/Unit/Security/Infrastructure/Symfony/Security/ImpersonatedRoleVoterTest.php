<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Security;

use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Symfony\Security\ImpersonatedRoleVoter;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\TwoFactorToken;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentRoles\StubCurrentRolesProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

class ImpersonatedRoleVoterTest extends TestCase
{
    public function testDeniesWithPendingTwoFactor(): void
    {
        $sut = new ImpersonatedRoleVoter(new StubCurrentRolesProvider([Role::Owner]));
        $token = new TwoFactorToken($this->token(), 'main', false);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($token, null, ['ROLE_OWNER']));
    }

    public function testGrantsWithAuthenticatedToken(): void
    {
        $sut = new ImpersonatedRoleVoter(new StubCurrentRolesProvider([Role::Owner]));

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $sut->vote($this->token(), null, ['ROLE_OWNER']));
    }

    private function token(): TokenInterface
    {
        $securityUser = new SecurityUser(UserMother::fromUsernameAndRole('owner', Role::Owner));

        return new UsernamePasswordToken($securityUser, 'main', $securityUser->getRoles());
    }
}
