<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Event;

use App\Shared\Infrastructure\Symfony\Event\CsrfProtectedListener;
use App\Shared\Infrastructure\Symfony\Security\FetchMetadataGuard;
use App\Shared\Infrastructure\UI\Web\CsrfProtected;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

class CsrfProtectedListenerTest extends TestCase
{
    private const string TOKEN_ID = 'remove';
    private const string VALID_TOKEN = 'session-token';

    public function testAnImageRequestIsRefusedEvenWithAValidToken(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'image')));
    }

    public function testAnIframeRequestIsRefusedEvenWithAValidToken(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'iframe')));
    }

    public function testAScriptRequestIsRefusedEvenWithAValidToken(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'script')));
    }

    public function testACrossSiteRequestIsRefusedEvenWithAValidToken(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'document', 'cross-site')));
    }

    public function testASameSiteRequestIsRefusedEvenWithAValidToken(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'document', 'same-site')));
    }

    public function testANavigationWithAValidTokenIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'document', 'same-origin')));
    }

    public function testADirectNavigationWithAValidTokenIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'document', 'none')));
    }

    public function testAFetchRequestWithAValidTokenIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN, 'empty')));
    }

    public function testWithoutFetchMetadataAValidTokenIsAccepted(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->eventFor($this->request(self::VALID_TOKEN)));
    }

    public function testWithoutFetchMetadataAnInvalidTokenIsRefused(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->eventFor($this->request('csrf-token')));
    }

    public function testAControllerWithoutTheAttributeIsNotChecked(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->eventFor($this->request('', 'image'), false));
    }

    private function request(string $token, ?string $fetchDestination = null, ?string $fetchSite = null): Request
    {
        $request = Request::create('/es/admin/users/remove/1', 'GET', ['_token' => $token]);

        if (null !== $fetchDestination) {
            $request->headers->set('Sec-Fetch-Dest', $fetchDestination);
        }

        if (null !== $fetchSite) {
            $request->headers->set('Sec-Fetch-Site', $fetchSite);
        }

        return $request;
    }

    private function createSUT(): CsrfProtectedListener
    {
        return new CsrfProtectedListener(new class (self::TOKEN_ID, self::VALID_TOKEN) implements CsrfTokenManagerInterface {
            public function __construct(
                private readonly string $tokenId,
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
                return $this->tokenId === $token->getId() && $this->validToken === $token->getValue();
            }
        }, new FetchMetadataGuard());
    }

    private function eventFor(Request $request, bool $protected = true): ControllerEvent
    {
        $kernel = $this->createMock(HttpKernelInterface::class);
        $controller = $protected ? new class {
            #[CsrfProtected('remove')]
            public function __invoke(): Response
            {
                return new Response();
            }
        } : static fn(): Response => new Response();

        return new ControllerEvent($kernel, $controller, $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
