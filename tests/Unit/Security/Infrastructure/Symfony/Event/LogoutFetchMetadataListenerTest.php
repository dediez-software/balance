<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Event;

use App\Security\Infrastructure\Symfony\Event\LogoutFetchMetadataListener;
use App\Shared\Infrastructure\Symfony\Security\FetchMetadataGuard;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Http\Event\LogoutEvent;

class LogoutFetchMetadataListenerTest extends TestCase
{
    public function testALogoutFromAnImageIsDenied(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()(new LogoutEvent($this->request('image', 'same-origin'), null));
    }

    public function testALogoutFromAnotherSiteIsDenied(): void
    {
        $this->expectException(AccessDeniedHttpException::class);

        $this->createSUT()(new LogoutEvent($this->request('document', 'cross-site'), null));
    }

    public function testALogoutFromANavigationIsAllowed(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()(new LogoutEvent($this->request('document', 'same-origin'), null));
    }

    public function testALogoutWithoutFetchMetadataIsAllowed(): void
    {
        $this->expectNotToPerformAssertions();

        $this->createSUT()(new LogoutEvent(Request::create('/es/logout'), null));
    }

    private function request(string $destination, string $site): Request
    {
        $request = Request::create('/es/logout');
        $request->headers->set('Sec-Fetch-Dest', $destination);
        $request->headers->set('Sec-Fetch-Site', $site);

        return $request;
    }

    private function createSUT(): LogoutFetchMetadataListener
    {
        return new LogoutFetchMetadataListener(new FetchMetadataGuard());
    }
}
