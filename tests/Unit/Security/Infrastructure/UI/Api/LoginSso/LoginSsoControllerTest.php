<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\UI\Api\LoginSso;

use App\Security\Infrastructure\Sso\Bioscore\BioscoreJwtDecoder;
use App\Security\Infrastructure\Sso\Bioscore\BioscoreSsoProvider;
use App\Security\Infrastructure\Sso\Bioscore\InMemory\InMemoryBioscoreClient;
use App\Security\Infrastructure\Symfony\Security\UserProvider;
use App\Security\Infrastructure\UI\Api\LoginSso\LoginSsoController;
use App\Security\Infrastructure\UI\Api\LoginSso\LoginSsoRequest;
use App\Tests\Unit\Security\Domain\Model\User\UserRepositoryMother;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;

class LoginSsoControllerTest extends TestCase
{
    public function testRespondsNotFoundWhenTheBioscoreSsoIsDisabled(): void
    {
        $decoder = $this->createMock(BioscoreJwtDecoder::class);
        $decoder->expects($this->never())->method('decode');

        $jwtManager = $this->createMock(JWTTokenManagerInterface::class);
        $jwtManager->expects($this->never())->method('create');

        $sut = new LoginSsoController();
        $sut->setContainer(new Container());

        $response = $sut(
            new LoginSsoRequest('user@dediez.software', 'a-token'),
            new BioscoreSsoProvider(new InMemoryBioscoreClient(), $decoder, new RequestStack(), false),
            new UserProvider(UserRepositoryMother::inMemory()),
            $jwtManager,
        );

        $this->assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        $this->assertSame(['error' => 'SSO disabled.'], json_decode((string) $response->getContent(), true));
    }
}
