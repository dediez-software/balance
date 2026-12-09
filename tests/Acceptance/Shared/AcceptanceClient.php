<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Shared;

use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\BrowserKit\CookieJar;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\DomCrawler\Link;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Profiler\Profile;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class AcceptanceClient
{
    private static ?AcceptanceClient $instance = null;

    private ?Crawler $crawler = null;

    /** @var array<string, string> */
    private array $server = [];

    private ?SecurityUser $user = null;

    private ?\Exception $exception = null;

    private bool $resolveAdminPrefix = true;

    private function __construct(private readonly KernelBrowser $client)
    {
        $this->client->catchExceptions(false);
        $this->client->disableReboot();
    }

    public static function instance(KernelBrowser $client): AcceptanceClient
    {
        if (!self::$instance instanceof AcceptanceClient) {
            self::$instance = new self($client);
        }

        return self::$instance;
    }

    /** @param array<string, string> $server  */
    public function request(string $method, string $path, ?array $server = null, ?string $body = null): void
    {
        $server = null == $server ? ($this->server) : array_merge($server, $this->server);

        try {
            $this->crawler = $this->client->request($method, $this->resolvePath($path, $method), [], [], $server, $body);

            $this->exception = null;
        } catch (\Exception $e) {
            $this->exception = $e;
        }
    }

    /**
     * @param array<string, mixed>  $parameters
     * @param array<string, mixed>  $files
     * @param array<string, string> $server
     */
    public function requestWithFiles(string $method, string $path, array $parameters = [], array $files = [], array $server = []): void
    {
        try {
            $this->crawler = $this->client->request($method, $this->resolvePath($path, $method), $parameters, $files, array_merge($server, $this->server));

            $this->exception = null;
        } catch (\Exception $e) {
            $this->exception = $e;
        }
    }

    /** @param array<string, string> $server */
    public function submit(Form $formData, array $server = []): void
    {
        try {
            $this->crawler = $this->client->submit($formData, [], array_merge($server, $this->server));

            $this->exception = null;
        } catch (\Exception $e) {
            $this->exception = $e;
        }
    }

    public function click(Link $link): void
    {
        try {
            $this->crawler = $this->client->click($link);

            $this->exception = null;
        } catch (\Exception $e) {
            $this->exception = $e;
        }
    }

    public function catchExceptions(bool $catchExceptions): void
    {
        $this->client->catchExceptions($catchExceptions);
    }

    public function followRedirect(): void
    {
        $this->crawler = $this->client->followRedirect();
    }

    public function getRequest(): Request
    {
        return $this->client->getRequest();
    }

    public function getResponse(): Response
    {
        return $this->client->getResponse();
    }

    public function getResponseBody(): string
    {
        return $this->client->getInternalResponse()->getContent();
    }

    public function getCrawler(): Crawler
    {
        $response = $this->client->getResponse()->getContent();

        return $this->crawler ?? new Crawler(false !== $response ? $response : '');
    }

    public function getException(): ?\Exception
    {
        return $this->exception;
    }

    public function getProfile(): Profile|false|null
    {
        return $this->client->getProfile();
    }

    public function getContainer(): ContainerInterface
    {
        return $this->client->getContainer();
    }

    public function getCookieJar(): CookieJar
    {
        return $this->client->getCookieJar();
    }

    public function loginUser(SecurityUser $user): void
    {
        $this->user = $user;

        $this->client->loginUser($this->user);
    }

    public function loginUserInApi(SecurityUser $user): void
    {
        $this->user = $user;

        $encoder = $this->getContainer()->get(JWTEncoderInterface::class);

        $this->setBearerToken($encoder->encode([
            'username' => $user->username(),
            'roles' => $user->getRoles(),
        ]));
    }

    public function setSessionValue(string $key, mixed $value): void
    {
        $sessionFactory = $this->getContainer()->get('session.factory');

        $session = $sessionFactory->createSession();
        $session->set($key, $value);
        $session->save();

        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    public function csrfToken(string $tokenId): string
    {
        $session = $this->client->getSession();

        if (null === $session) {
            throw new \LogicException('The test client has no session.');
        }

        $request = new Request();
        $request->setSession($session);

        $requestStack = $this->getContainer()->get('request_stack');
        $requestStack->push($request);

        try {
            $token = $this->getContainer()->get(CsrfTokenManagerInterface::class)->getToken($tokenId)->getValue();
        } finally {
            $requestStack->pop();
        }

        $session->save();

        return $token;
    }

    public function setCookie(string $name, string $value): void
    {
        $this->client->getCookieJar()->set(new Cookie($name, $value));
    }

    public function cookieValue(string $name): ?string
    {
        foreach ($this->client->getCookieJar()->all() as $cookie) {
            if ($name === $cookie->getName()) {
                return $cookie->getValue();
            }
        }

        return null;
    }

    public function clearCookiesExcept(string $name): void
    {
        $cookieJar = $this->client->getCookieJar();
        $kept = array_filter($cookieJar->all(), static fn(Cookie $cookie): bool => $name === $cookie->getName());

        $cookieJar->clear();

        foreach ($kept as $cookie) {
            $cookieJar->set($cookie);
        }
    }

    public function setBearerToken(string $token): void
    {
        $this->server['HTTP_AUTHORIZATION'] = sprintf('Bearer %s', $token);
    }

    public function getKernelBrowser(): KernelBrowser
    {
        return $this->client;
    }

    public function clearBearerToken(): void
    {
        unset($this->server['HTTP_AUTHORIZATION']);
    }

    public function resolveAdminPrefix(bool $enabled): void
    {
        $this->resolveAdminPrefix = $enabled;
    }

    public function adminPrefix(): string
    {
        return (string) $this->getContainer()->getParameter('app.admin_prefix');
    }

    public function resolvePath(string $path, string $method = 'GET'): string
    {
        $prefix = $this->adminPrefix();

        if (
            !$this->resolveAdminPrefix
            || '' === $prefix
            || !str_starts_with($path, '/')
            || $path === $prefix
            || str_starts_with($path, $prefix . '/')
        ) {
            return $path;
        }

        if ($this->routeExists($prefix . (string) parse_url($path, PHP_URL_PATH), $method)) {
            return $prefix . $path;
        }

        return $path;
    }

    private function routeExists(string $path, string $method): bool
    {
        try {
            $this->getContainer()->get(RouterInterface::class)->matchRequest(Request::create($path, $method));
        } catch (ResourceNotFoundException) {
            return false;
        } catch (MethodNotAllowedException) {
            return true;
        }

        return true;
    }

    public function reset(): void
    {
        $this->server = [];
        $this->user = null;

        $this->client->getCookieJar()->clear();
        $this->client->getHistory()->clear();
    }
}
