<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Domain\Model\Property;

use App\Property\Domain\Model\Property\PropertyFilter;
use PHPUnit\Framework\TestCase;

class PropertyFilterTest extends TestCase
{
    public function testFilterSerializedWithoutManagerIsRecoveredWithNullManager(): void
    {
        $serialized = serialize(new PropertyFilter(name: 'Hotel'));
        $fields = count((array) new PropertyFilter());

        $legacy = str_replace(
            [sprintf('PropertyFilter":%d:', $fields), 's:9:"managerId";N;'],
            [sprintf('PropertyFilter":%d:', $fields - 1), ''],
            $serialized,
        );

        $this->assertStringNotContainsString('managerId', $legacy);

        $filter = unserialize($legacy);

        $this->assertInstanceOf(PropertyFilter::class, $filter);
        $this->assertSame('Hotel', $filter->name);
        $this->assertNull($filter->managerId);
    }
}
