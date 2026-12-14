<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Event;

use App\Shared\Infrastructure\Symfony\Event\CsrfProtectedListener;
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
    private const string VALID_TOKEN = 'valid-token';

    public function testAValidTokenIsAllowed(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->protectedEvent(self::VALID_TOKEN));
    }

    public function testAnInvalidTokenIsDenied(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->protectedEvent('csrf-token'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function subresources(): array
    {
        return [
            'image' => ['image'],
            'iframe' => ['iframe'],
            'script' => ['script'],
        ];
    }

    /**
     * @dataProvider subresources
     */
    public function testASubresourceWithAValidTokenIsDenied(string $destination): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()($this->protectedEvent(self::VALID_TOKEN, $destination));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function navigations(): array
    {
        return [
            'document' => ['document'],
            'empty' => ['empty'],
        ];
    }

    /**
     * @dataProvider navigations
     */
    public function testANavigationOrAnAjaxRequestWithAValidTokenIsAllowed(string $destination): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->protectedEvent(self::VALID_TOKEN, $destination));
    }

    public function testAControllerWithoutTheAttributeIsIgnored(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()($this->eventFor(static fn(): Response => new Response(), '', 'image'));
    }

    private function createSUT(): CsrfProtectedListener
    {
        return new CsrfProtectedListener(new class (self::VALID_TOKEN) implements CsrfTokenManagerInterface {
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
                return 'remove' === $token->getId() && $this->validToken === $token->getValue();
            }
        });
    }

    private function protectedEvent(string $token, ?string $destination = null): ControllerEvent
    {
        $controller = new class {
            #[CsrfProtected('remove')]
            public function __invoke(): Response
            {
                return new Response();
            }
        };

        return $this->eventFor($controller, $token, $destination);
    }

    private function eventFor(callable $controller, string $token, ?string $destination): ControllerEvent
    {
        $request = Request::create('/es/admin/users/remove/1', 'GET', ['_token' => $token]);

        if (null !== $destination) {
            $request->headers->set('Sec-Fetch-Dest', $destination);
        }

        return new ControllerEvent(new class implements HttpKernelInterface {
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        }, $controller, $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
