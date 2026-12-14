<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Event;

use App\Security\Infrastructure\Symfony\Event\SwitchUserCsrfListener;
use App\Shared\Infrastructure\Symfony\Security\FetchMetadataGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class SwitchUserCsrfListenerTest extends TestCase
{
    private const string VALID_TOKEN = 'valid-token';

    public function testAGetWithTheUserInTheQueryAndWithoutTokenIsDenied(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor(Request::create('/es/users', 'GET', ['_switch_user' => 'user'])));
    }

    public function testAPostWithTheUserInTheBodyAndWithoutTokenIsDenied(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor(Request::create('/es/users', 'POST', ['_switch_user' => 'user'])));
    }

    public function testAHeaderWithTheUserAndWithoutTokenIsDenied(): void
    {
        $request = Request::create('/es/users');
        $request->headers->set('_switch_user', 'user');

        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($request));
    }

    public function testAnEmptyQueryWithTheUserInTheHeaderAndWithoutTokenIsDenied(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => '']);
        $request->headers->set('_switch_user', 'user');

        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($request));
    }

    public function testAnInvalidTokenIsDenied(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor(Request::create('/es/users', 'GET', ['_switch_user' => 'user', '_token' => 'invalid'])));
    }

    public function testAnImageRequestIsDeniedEvenWithAValidToken(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => 'user', '_token' => self::VALID_TOKEN]);
        $request->headers->set('Sec-Fetch-Dest', 'image');

        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($request));
    }

    public function testACrossSiteRequestIsDeniedEvenWithAValidToken(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => 'user', '_token' => self::VALID_TOKEN]);
        $request->headers->set('Sec-Fetch-Dest', 'document');
        $request->headers->set('Sec-Fetch-Site', 'cross-site');

        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($request));
    }

    public function testANavigationFromTheSameOriginWithAValidTokenIsAllowed(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => 'user', '_token' => self::VALID_TOKEN]);
        $request->headers->set('Sec-Fetch-Dest', 'document');
        $request->headers->set('Sec-Fetch-Site', 'same-origin');

        $this->createSUT()($this->eventFor($request));

        $this->assertSame('user', $request->query->get('_switch_user'));
    }

    public function testExitingWithoutTokenIsAllowed(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => '_exit']);

        $this->createSUT()($this->eventFor($request));

        $this->assertSame('_exit', $request->query->get('_switch_user'));
    }

    public function testAValidTokenIsAllowedAndRemovedFromTheQuery(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => 'user', '_token' => self::VALID_TOKEN]);

        $this->createSUT()($this->eventFor($request));

        $this->assertFalse($request->query->has('_token'));
        $this->assertSame('user', $request->query->get('_switch_user'));
    }

    public function testAnImageWithAValidTokenIsDenied(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => 'user', '_token' => self::VALID_TOKEN]);
        $request->headers->set('Sec-Fetch-Dest', 'image');

        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($request));
    }

    public function testAnImageThatExitsIsAllowed(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => '_exit']);
        $request->headers->set('Sec-Fetch-Dest', 'image');

        $this->createSUT()($this->eventFor($request));

        $this->assertSame('_exit', $request->query->get('_switch_user'));
    }

    public function testAValidTokenInThePostBodyIsAllowed(): void
    {
        $request = Request::create('/es/users', 'POST', ['_switch_user' => 'user', '_token' => self::VALID_TOKEN]);

        $this->createSUT()($this->eventFor($request));

        $this->assertSame('user', $request->request->get('_switch_user'));
    }

    public function testASubRequestIsIgnored(): void
    {
        $request = Request::create('/es/users', 'GET', ['_switch_user' => 'user']);

        $this->createSUT()($this->eventFor($request, HttpKernelInterface::SUB_REQUEST));

        $this->assertSame('user', $request->query->get('_switch_user'));
    }

    public function testARequestWithoutSwitchUserIsIgnored(): void
    {
        $request = Request::create('/es/users', 'GET', ['_token' => 'invalid']);

        $this->createSUT()($this->eventFor($request));

        $this->assertSame('invalid', $request->query->get('_token'));
    }

    private function createSUT(): SwitchUserCsrfListener
    {
        return new SwitchUserCsrfListener(new class (self::VALID_TOKEN) implements CsrfTokenManagerInterface {
            public function __construct(
                private readonly string $validToken,
            ) {}

            public function getToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, $this->validToken);
            }

            public function refreshToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, $this->validToken);
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function isTokenValid(CsrfToken $token): bool
            {
                return SwitchUserCsrfListener::TOKEN_ID === $token->getId() && $this->validToken === $token->getValue();
            }
        }, new FetchMetadataGuard());
    }

    private function eventFor(Request $request, int $requestType = HttpKernelInterface::MAIN_REQUEST): RequestEvent
    {
        return new RequestEvent(new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        }, $request, $requestType);
    }
}
