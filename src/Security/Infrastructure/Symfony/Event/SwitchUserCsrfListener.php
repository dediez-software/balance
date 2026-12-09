<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Event;

use App\Shared\Infrastructure\Symfony\Security\FetchMetadataGuard;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[AsEventListener(event: KernelEvents::REQUEST, priority: 9)]
class SwitchUserCsrfListener
{
    public const string TOKEN_ID = 'switch_user';

    private const string PARAMETER = '_switch_user';
    private const string EXIT_VALUE = '_exit';
    private const string TOKEN_PARAMETER = '_token';

    public function __construct(
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly FetchMetadataGuard $fetchMetadataGuard,
    ) {}

    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        $username = $request->query->get(self::PARAMETER) ?? (!in_array($request->getMethod(), ['GET', 'HEAD'], true) ? $request->request->get(self::PARAMETER) : null);

        if (null === $username || '' === $username) {
            $username = $request->headers->get(self::PARAMETER);
        }

        if (null === $username || '' === $username || self::EXIT_VALUE === $username) {
            return;
        }

        if (!$this->fetchMetadataGuard->isAllowed($request)) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $token = $request->query->getString(self::TOKEN_PARAMETER, $request->request->getString(self::TOKEN_PARAMETER));

        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken(self::TOKEN_ID, $token))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $request->query->remove(self::TOKEN_PARAMETER);
    }
}
