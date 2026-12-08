<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Security;

use App\Security\Application\User\UserAuthorizer;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\TwoFactorToken;
use App\Security\Infrastructure\Symfony\Security\UserImpersonationVoter;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchy;

class UserImpersonationVoterTest extends TestCase
{
    private InMemoryUserRepository $userRepository;

    protected function setUp(): void
    {
        $this->userRepository = new InMemoryUserRepository();
    }

    public function testAbstainsOnOtherAttributes(): void
    {
        $superAdmin = $this->persist(UserMother::superAdminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $sut->vote($this->tokenFor($superAdmin), new SecurityUser($target), ['ROLE_ALLOWED_TO_SWITCH']));
    }

    public function testAbstainsOnOtherSubjects(): void
    {
        $superAdmin = $this->persist(UserMother::superAdminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());

        $this->assertSame(VoterInterface::ACCESS_ABSTAIN, $sut->vote($this->tokenFor($superAdmin), $target, ['CAN_SWITCH_USER']));
    }

    public function testSuperAdminCanSwitchToUser(): void
    {
        $superAdmin = $this->persist(UserMother::superAdminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $sut->vote($this->tokenFor($superAdmin), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testSuperAdminCannotSwitchWhileTwoFactorIsPending(): void
    {
        $superAdmin = $this->persist(UserMother::superAdminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote(new TwoFactorToken($this->tokenFor($superAdmin), 'main', false), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testAdminCannotSwitchToUserWithDefaultPolicy(): void
    {
        $admin = $this->persist(UserMother::adminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($this->tokenFor($admin), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testConfiguredAdminCanSwitchToUser(): void
    {
        $admin = $this->persist(UserMother::adminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']));

        $this->assertSame(VoterInterface::ACCESS_GRANTED, $sut->vote($this->tokenFor($admin), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testConfiguredAdminCannotSwitchToAdmin(): void
    {
        $admin = $this->persist(UserMother::adminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('another-admin', Role::Admin));

        $sut = $this->createSUT(UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']));

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($this->tokenFor($admin), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testDeniesWhenTargetDoesNotExist(): void
    {
        $superAdmin = $this->persist(UserMother::superAdminUser());
        $target = UserMother::fromUsernameAndRole('user', Role::User);

        $sut = $this->createSUT(UserAuthorizerMother::create());

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($this->tokenFor($superAdmin), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testDeniesWithoutLoggedUser(): void
    {
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote(new NullToken(), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testSuperAdminWithPendingTwoFactorCannotSwitch(): void
    {
        $superAdmin = $this->persist(UserMother::superAdminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());
        $token = new TwoFactorToken($this->tokenFor($superAdmin), 'main', false);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($token, new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testConfiguredAdminWithPendingTwoFactorCannotSwitch(): void
    {
        $admin = $this->persist(UserMother::adminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']));
        $token = new TwoFactorToken($this->tokenFor($admin), 'main', false);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($token, new SecurityUser($target), ['CAN_SWITCH_USER']));
        $this->assertSame(VoterInterface::ACCESS_GRANTED, $sut->vote($this->tokenFor($admin), new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    public function testTokenWithoutRolesCannotSwitch(): void
    {
        $superAdmin = $this->persist(UserMother::superAdminUser());
        $target = $this->persist(UserMother::fromUsernameAndRole('user', Role::User));

        $sut = $this->createSUT(UserAuthorizerMother::create());
        $token = new UsernamePasswordToken(new SecurityUser($superAdmin), 'main', []);

        $this->assertSame(VoterInterface::ACCESS_DENIED, $sut->vote($token, new SecurityUser($target), ['CAN_SWITCH_USER']));
    }

    private function createSUT(UserAuthorizer $userAuthorizer): UserImpersonationVoter
    {
        return new UserImpersonationVoter(
            $this->userRepository,
            $userAuthorizer,
            new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_USER'], 'ROLE_SUPER_ADMIN' => ['ROLE_ADMIN']]),
        );
    }

    private function persist(User $user): User
    {
        $this->userRepository->add($user);

        return $user;
    }

    private function tokenFor(User $user): TokenInterface
    {
        $securityUser = new SecurityUser($user);

        return new UsernamePasswordToken($securityUser, 'main', $securityUser->getRoles());
    }
}
