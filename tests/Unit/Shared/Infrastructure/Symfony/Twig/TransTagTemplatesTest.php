<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Twig;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class TransTagTemplatesTest extends TestCase
{
    private const string TRANS_TAG = '/\{%-?\s*trans\b(?<arguments>.*?)-?%\}(?<body>.*?)\{%-?\s*endtrans\s*-?%\}/s';
    private const string PERCENT_PLACEHOLDER = '/(?<!%)%([^%]+)%/';
    private const string NON_LITERAL_WITH = '/\bwith\s+(?!\{)/';

    public function testTransTagsDoNotUsePercentPlaceholders(): void
    {
        $this->assertSame([], $this->violations(static fn(array $tag): bool => 1 === preg_match(self::PERCENT_PLACEHOLDER, $tag['body'])));
    }

    public function testTransTagsOnlyUseLiteralHashesInWith(): void
    {
        $this->assertSame([], $this->violations(static fn(array $tag): bool => 1 === preg_match(self::NON_LITERAL_WITH, $tag['arguments'])));
    }

    /**
     * @param callable(array{arguments: string, body: string}): bool $isViolation
     *
     * @return string[]
     */
    private function violations(callable $isViolation): array
    {
        $finder = (new Finder())->files()->in(\dirname(__DIR__, 6) . '/templates')->name('*.twig');
        $this->assertTrue($finder->hasResults());

        $violations = [];
        foreach ($finder as $file) {
            preg_match_all(self::TRANS_TAG, $file->getContents(), $matches, \PREG_SET_ORDER);
            foreach ($matches as $match) {
                if ($isViolation(['arguments' => $match['arguments'], 'body' => $match['body']])) {
                    $violations[] = $file->getRelativePathname() . ': ' . trim($match[0]);
                }
            }
        }

        return $violations;
    }
}
