<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant\Infrastructure\Symfony\Twig;

use App\Assistant\Infrastructure\Symfony\Twig\AssistantLinkResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

class AssistantLinkResolverTest extends TestCase
{
    public const string ACCOUNT_ID = '0190f3a4-1b2c-7d3e-8f40-000000000001';

    public static function createSUT(): AssistantLinkResolver
    {
        $routes = new RouteCollection();
        $routes->add('admin_users', new Route('/{_locale}/admin/users'));
        $routes->add('admin_accounts_edit', new Route('/{_locale}/admin/accounts/edit/{accountId}', requirements: ['accountId' => '[0-9a-f-]{36}']));
        $routes->add('guide_article', new Route('/{_locale}/guide/{path}', requirements: ['path' => '.+']));
        $routes->add('_profiler', new Route('/_profiler'));

        $context = new RequestContext(host: 'hydra.test', scheme: 'https');
        $context->setParameter('_locale', 'es');

        return new AssistantLinkResolver(new UrlGenerator($routes, $context), ['guide_article']);
    }

    public function testRecognisesReferences(): void
    {
        $resolver = self::createSUT();

        $this->assertTrue($resolver->isReference('route:admin_users'));
        $this->assertFalse($resolver->isReference('/es/admin/users'));
    }

    public function testRecognisesDocumentReferences(): void
    {
        $resolver = self::createSUT();

        $this->assertTrue($resolver->isDocument('route:guide_article'));
        $this->assertTrue($resolver->isDocument('route:guide_article?path=a%2Fb'));
        $this->assertFalse($resolver->isDocument('route:admin_users'));
        $this->assertFalse($resolver->isDocument('/es/guide/a'));
    }

    public function testResolvesWithParameters(): void
    {
        $this->assertSame(
            '/es/admin/accounts/edit/' . self::ACCOUNT_ID,
            self::createSUT()->resolve('route:admin_accounts_edit?accountId=' . self::ACCOUNT_ID),
        );
    }

    public function testAnUnknownRouteIsNotResolved(): void
    {
        $this->assertNull(self::createSUT()->resolve('route:no_existe'));
    }

    public function testAMissingMandatoryParameterIsNotResolved(): void
    {
        $this->assertNull(self::createSUT()->resolve('route:admin_accounts_edit'));
    }

    public function testAParameterThatBreaksTheRequirementsIsNotResolved(): void
    {
        $this->assertNull(self::createSUT()->resolve('route:admin_accounts_edit?accountId=x'));
    }

    public function testAnExtraParameterIsNotAddedAsQueryString(): void
    {
        $this->assertSame('/es/admin/users', self::createSUT()->resolve('route:admin_users?_token=abc&page=2'));
    }

    public function testAnInternalRouteIsNotResolved(): void
    {
        $this->assertNull(self::createSUT()->resolve('route:_profiler'));
    }

    public function testAnArrayValueIsNotResolved(): void
    {
        $this->assertNull(self::createSUT()->resolve('route:admin_users?a[]=1'));
    }

    public function testResolvesAnAbsoluteUrl(): void
    {
        $this->assertSame('https://hydra.test/es/admin/users', self::createSUT()->resolve('route:admin_users', true));
    }

    /**
     * @dataProvider externalUrls
     */
    public function testAnUrlOfAnotherHostIsExternal(string $url): void
    {
        $this->assertTrue(self::createSUT()->isExternal($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function externalUrls(): iterable
    {
        yield 'https' => ['https://example.com/es/admin/users'];
        yield 'http' => ['http://example.com'];
        yield 'uppercase scheme' => ['HTTPS://example.com/page?a=1#b'];
        yield 'port' => ['https://example.com:8443/page'];
        yield 'subdomain of the own host' => ['https://www.hydra.test/es'];
    }

    /**
     * @dataProvider notExternalUrls
     */
    public function testAnUrlThatIsNotProvablyExternalIsRejected(string $url): void
    {
        $this->assertFalse(self::createSUT()->isExternal($url));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notExternalUrls(): iterable
    {
        yield 'own host' => ['https://HYDRA.test/es/admin/users'];
        yield 'own host with final dot' => ['https://hydra.test./es'];
        yield 'own host with port' => ['https://hydra.test:8443/es'];
        yield 'own host percent encoded' => ['https://hydra%2Etest/es'];
        yield 'own host before a backslash' => ['https://hydra.test\\@evil.example/es'];
        yield 'own host as credentials' => ['https://hydra.test@evil.example/es'];
        yield 'one slash' => ['https:/es/profile'];
        yield 'no slashes' => ['https:es/profile'];
        yield 'three slashes' => ['https:///es/profile'];
        yield 'non ascii host' => ['https://hydra。test/es'];
        yield 'line break' => ["https://example.com/\nes"];
        yield 'relative' => ['/es/profile'];
        yield 'protocol relative' => ['//example.com/es'];
        yield 'mailto' => ['mailto:info@example.com'];
        yield 'empty' => [''];
    }
}
