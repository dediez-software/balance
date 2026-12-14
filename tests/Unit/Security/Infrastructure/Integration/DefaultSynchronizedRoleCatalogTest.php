<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Integration;

use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Integration\DefaultSynchronizedRoleCatalog;
use PHPUnit\Framework\TestCase;

class DefaultSynchronizedRoleCatalogTest extends TestCase
{
    public function testCatalogIsOwnerAndAdmin(): void
    {
        $this->assertSame([Role::Owner, Role::Admin], (new DefaultSynchronizedRoleCatalog())->roles());
    }
}
