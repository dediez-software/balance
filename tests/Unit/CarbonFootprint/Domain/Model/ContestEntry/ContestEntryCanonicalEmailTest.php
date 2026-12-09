<?php

declare(strict_types=1);

namespace App\Tests\Unit\CarbonFootprint\Domain\Model\ContestEntry;

use App\CarbonFootprint\Domain\Model\ContestEntry\ContestEntry;
use PHPUnit\Framework\TestCase;

class ContestEntryCanonicalEmailTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function emails(): iterable
    {
        yield 'uppercase and spaces' => [' Ana@Example.COM ', 'ana@example.com'];
        yield 'plus tag' => ['ana+promo@example.com', 'ana@example.com'];
        yield 'leading plus' => ['+ana@example.com', '+ana@example.com'];
        yield 'dots outside gmail' => ['a.na@example.com', 'a.na@example.com'];
        yield 'dots in gmail' => ['a.n.a@gmail.com', 'ana@gmail.com'];
        yield 'googlemail' => ['A.na+2@googlemail.com', 'ana@gmail.com'];
        yield 'without at sign' => ['Not An Email', 'notanemail'];
    }

    /** @dataProvider emails */
    public function testTheCanonicalEmail(string $email, string $expected): void
    {
        $this->assertSame($expected, ContestEntry::canonicalEmail($email));
    }
}
