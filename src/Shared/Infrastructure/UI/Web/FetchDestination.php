<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\UI\Web;

use Symfony\Component\HttpFoundation\Request;

final class FetchDestination
{
    private const string HEADER = 'Sec-Fetch-Dest';
    private const array ALLOWED = ['document', 'empty'];

    public static function isSubresource(Request $request): bool
    {
        $destination = $request->headers->get(self::HEADER);

        return null !== $destination && !in_array($destination, self::ALLOWED, true);
    }
}
