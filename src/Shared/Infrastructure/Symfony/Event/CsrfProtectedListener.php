<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Symfony\Event;

use App\Shared\Infrastructure\UI\Web\CsrfProtected;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[AsEventListener]
class CsrfProtectedListener
{
    private const array ALLOWED_FETCH_DESTINATIONS = ['document', 'empty'];
    private const array ALLOWED_FETCH_SITES = ['same-origin', 'none'];

    public function __construct(
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {}

    public function __invoke(ControllerEvent $event): void
    {
        $attributes = $event->getAttributes(CsrfProtected::class);
        if ([] === $attributes) {
            return;
        }

        $request = $event->getRequest();

        $destination = $request->headers->get('Sec-Fetch-Dest');
        if (null !== $destination && !\in_array($destination, self::ALLOWED_FETCH_DESTINATIONS, true)) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }

        $site = $request->headers->get('Sec-Fetch-Site');
        if (null !== $site && !\in_array($site, self::ALLOWED_FETCH_SITES, true)) {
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
