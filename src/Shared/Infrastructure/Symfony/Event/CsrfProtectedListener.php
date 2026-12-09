<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Symfony\Event;

use App\Shared\Infrastructure\Symfony\Security\FetchMetadataGuard;
use App\Shared\Infrastructure\UI\Web\CsrfProtected;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[AsEventListener]
class CsrfProtectedListener
{
    public function __construct(
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly FetchMetadataGuard $fetchMetadataGuard,
    ) {}

    public function __invoke(ControllerEvent $event): void
    {
        $attributes = $event->getAttributes(CsrfProtected::class);
        if ([] === $attributes) {
            return;
        }

        $request = $event->getRequest();

        if (!$this->fetchMetadataGuard->isAllowed($request)) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        foreach ($attributes as $attribute) {
            $token = $request->query->getString($attribute->parameter, $request->request->getString($attribute->parameter));

            if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($attribute->tokenId, $token))) {
                throw new AccessDeniedHttpException('Invalid CSRF token.');
            }
        }
    }
}
