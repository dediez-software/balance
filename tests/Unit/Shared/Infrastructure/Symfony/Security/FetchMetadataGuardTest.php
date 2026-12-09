<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Security;

use App\Shared\Infrastructure\Symfony\Security\FetchMetadataGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

class FetchMetadataGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string, bool}>
     */
    public static function requests(): iterable
    {
        yield 'without fetch metadata' => [null, null, true];
        yield 'navigation from the same origin' => ['document', 'same-origin', true];
        yield 'navigation typed by the user' => ['document', 'none', true];
        yield 'fetch from the same origin' => ['empty', 'same-origin', true];
        yield 'only destination document' => ['document', null, true];
        yield 'image' => ['image', 'same-origin', false];
        yield 'style' => ['style', 'same-origin', false];
        yield 'script' => ['script', 'same-origin', false];
        yield 'iframe' => ['iframe', 'same-origin', false];
        yield 'navigation from another site' => ['document', 'cross-site', false];
        yield 'navigation from a subdomain' => ['document', 'same-site', false];
        yield 'only site cross-site' => [null, 'cross-site', false];
    }

    /**
     * @dataProvider requests
     */
    public function testItDecidesFromTheFetchMetadata(?string $destination, ?string $site, bool $allowed): void
    {
        $request = Request::create('/es/logout');

        if (null !== $destination) {
            $request->headers->set('Sec-Fetch-Dest', $destination);
        }

        if (null !== $site) {
            $request->headers->set('Sec-Fetch-Site', $site);
        }

        $this->assertSame($allowed, new FetchMetadataGuard()->isAllowed($request));
    }
}
