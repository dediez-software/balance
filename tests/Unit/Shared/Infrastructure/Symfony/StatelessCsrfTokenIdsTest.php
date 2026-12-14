<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony;

use App\Security\Infrastructure\Symfony\Event\SwitchUserCsrfListener;
use App\Shared\Infrastructure\UI\Web\CsrfProtected;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

class StatelessCsrfTokenIdsTest extends KernelTestCase
{
    public function testTheActionsReachableByGetUseASessionToken(): void
    {
        $tokenIds = $this->tokenIdsReachableByGet();

        $this->assertContains('remove', $tokenIds);
        $this->assertContains('two-factor-disable', $tokenIds);
        $this->assertSame([], array_values(array_intersect($tokenIds, $this->statelessTokenIds())));
    }

    public function testTheLogoutAndTheUserSwitchUseASessionToken(): void
    {
        $this->assertNotContains('logout', $this->statelessTokenIds());
        $this->assertNotContains(SwitchUserCsrfListener::TOKEN_ID, $this->statelessTokenIds());
    }

    /**
     * @return list<string>
     */
    private function statelessTokenIds(): array
    {
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');

        $config = Yaml::parseFile($projectDir . '/config/packages/csrf.yaml');

        return $config['framework']['csrf_protection']['stateless_token_ids'];
    }

    /**
     * @return list<string>
     */
    private function tokenIdsReachableByGet(): array
    {
        $router = self::getContainer()->get(RouterInterface::class);

        $this->assertInstanceOf(RouterInterface::class, $router);

        $tokenIds = [];

        foreach ($router->getRouteCollection() as $route) {
            if ([] !== $route->getMethods() && !in_array('GET', $route->getMethods(), true)) {
                continue;
            }

            $tokenIds = [...$tokenIds, ...$this->tokenIdsOf($route)];
        }

        return array_values(array_unique($tokenIds));
    }

    /**
     * @return list<string>
     */
    private function tokenIdsOf(Route $route): array
    {
        $controller = $route->getDefault('_controller');

        if (!is_string($controller)) {
            return [];
        }

        [$class, $method] = [...explode('::', $controller, 2), '__invoke'];

        if (!class_exists($class) || !method_exists($class, $method)) {
            return [];
        }

        $attributes = [
            ...(new \ReflectionClass($class))->getAttributes(CsrfProtected::class),
            ...(new \ReflectionMethod($class, $method))->getAttributes(CsrfProtected::class),
        ];

        return array_map(static fn(\ReflectionAttribute $attribute): string => $attribute->newInstance()->tokenId, $attributes);
    }
}
