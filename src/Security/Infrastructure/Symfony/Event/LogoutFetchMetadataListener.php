<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Event;

use App\Shared\Infrastructure\Symfony\Security\FetchMetadataGuard;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * El logout va por GET con un token CSRF de sesión: sin esta comprobación, una
 * imagen incrustada en una página de la propia aplicación (que sí tiene el token)
 * cerraría la sesión. Se ejecuta antes que los listeners que invalidan la sesión.
 */
#[AsEventListener(event: LogoutEvent::class, priority: 128)]
class LogoutFetchMetadataListener
{
    public function __construct(
        private readonly FetchMetadataGuard $fetchMetadataGuard,
    ) {}

    public function __invoke(LogoutEvent $event): void
    {
        if (!$this->fetchMetadataGuard->isAllowed($event->getRequest())) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }
}
