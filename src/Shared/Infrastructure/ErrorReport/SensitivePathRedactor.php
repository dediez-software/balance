<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\ErrorReport;

use Symfony\Component\Routing\RouterInterface;

class SensitivePathRedactor
{
    private const string REDACTED = '***';

    private const string UNKNOWN_PATH = '/***';

    /** @var list<array{regex: string, variables: list<string>}>|null */
    private ?array $sensitiveRoutes = null;

    public function __construct(
        private readonly RouterInterface $router,
    ) {}

    public function redact(string $path): string
    {
        try {
            $sensitiveRoutes = $this->sensitiveRoutes();
        } catch (\Throwable) {
            return self::UNKNOWN_PATH;
        }

        foreach ($sensitiveRoutes as $route) {
            if (1 !== preg_match($route['regex'], $path, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $captures = [];

            foreach ($route['variables'] as $variable) {
                if (!isset($matches[$variable])) {
                    continue;
                }

                [$value, $offset] = $matches[$variable];

                if ('' === $value || $offset < 0) {
                    continue;
                }

                $captures[$offset] = strlen($value);
            }

            krsort($captures);

            foreach ($captures as $offset => $length) {
                $path = substr_replace($path, self::REDACTED, $offset, $length);
            }

            return $path;
        }

        return $path;
    }

    /**
     * @return list<array{regex: string, variables: list<string>}>
     */
    private function sensitiveRoutes(): array
    {
        if (null !== $this->sensitiveRoutes) {
            return $this->sensitiveRoutes;
        }

        $sensitiveRoutes = [];

        foreach ($this->router->getRouteCollection() as $route) {
            $compiled = $route->compile();

            $variables = array_values(array_filter(
                $compiled->getPathVariables(),
                $this->isSensitive(...),
            ));

            if ([] === $variables) {
                continue;
            }

            $sensitiveRoutes[] = ['regex' => $compiled->getRegex(), 'variables' => $variables];
        }

        return $this->sensitiveRoutes = $sensitiveRoutes;
    }

    private function isSensitive(string $variable): bool
    {
        $variable = strtolower($variable);

        foreach (ErrorReportFactory::SENSITIVE_KEYS as $sensitive) {
            if (str_contains($variable, $sensitive)) {
                return true;
            }
        }

        return false;
    }
}
