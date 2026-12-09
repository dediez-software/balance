<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Symfony\Security;

use Symfony\Component\HttpFoundation\Request;

/**
 * Rechaza las peticiones que el navegador no lanza como una navegación o una
 * llamada propia de la aplicación: subrecursos (imagen, estilo, script, frame…)
 * y peticiones originadas en otro sitio. Sin cabeceras Fetch Metadata (clientes
 * antiguos o no navegadores) la petición se acepta y decide el token CSRF.
 */
final class FetchMetadataGuard
{
    private const array ALLOWED_DESTINATIONS = ['document', 'empty'];
    private const array ALLOWED_SITES = ['same-origin', 'none'];

    public function isAllowed(Request $request): bool
    {
        $destination = $request->headers->get('Sec-Fetch-Dest');
        if (null !== $destination && !\in_array($destination, self::ALLOWED_DESTINATIONS, true)) {
            return false;
        }

        $site = $request->headers->get('Sec-Fetch-Site');

        return null === $site || \in_array($site, self::ALLOWED_SITES, true);
    }
}
