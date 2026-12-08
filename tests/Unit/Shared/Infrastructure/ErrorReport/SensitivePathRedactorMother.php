<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\ErrorReport;

use App\Shared\Infrastructure\ErrorReport\SensitivePathRedactor;
use Symfony\Component\Routing\Loader\ClosureLoader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\Router;

class SensitivePathRedactorMother
{
    public static function withTestRoutes(): SensitivePathRedactor
    {
        return new SensitivePathRedactor(new Router(new ClosureLoader(), static function (): RouteCollection {
            $routes = new RouteCollection();
            $routes->add('public_signing_view', new Route('/{_locale}/signing/{token}'));
            $routes->add('public_sign_otp', new Route('/{_locale}/sign/{token}/otp'));
            $routes->add('public_sign_view', new Route('/{_locale}/sign/{token}'));
            $routes->add('app_modify_password', new Route('/{_locale}/recover-password/{token}'));
            $routes->add('library_media_show', new Route('/{_locale}/library/media/{mediaId}/show'));

            return $routes;
        }));
    }

    public static function failing(): SensitivePathRedactor
    {
        return new SensitivePathRedactor(new Router(new ClosureLoader(), static function (): never {
            throw new \RuntimeException('routes unavailable');
        }));
    }
}
