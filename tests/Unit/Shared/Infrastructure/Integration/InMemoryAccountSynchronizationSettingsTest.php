<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Integration;

use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Infrastructure\Integration\InMemoryAccountSynchronizationSettings;
use PHPUnit\Framework\TestCase;

class InMemoryAccountSynchronizationSettingsTest extends TestCase
{
    public function testIsDisabledWithTheDefaultSourceByDefault(): void
    {
        $sut = new InMemoryAccountSynchronizationSettings();

        $this->assertSame(AccountSynchronizationMode::Disabled, $sut->mode());
        $this->assertSame('bioscore-erp', $sut->source());
    }

    public function testChangeModeChangesTheMode(): void
    {
        $sut = new InMemoryAccountSynchronizationSettings();

        $sut->changeMode(AccountSynchronizationMode::Replica);

        $this->assertSame(AccountSynchronizationMode::Replica, $sut->mode());
        $this->assertTrue($sut->mode()->isReplica());
    }

    public function testResetGoesBackToDisabled(): void
    {
        $sut = new InMemoryAccountSynchronizationSettings();
        $sut->changeMode(AccountSynchronizationMode::Replica);

        $sut->reset();

        $this->assertSame(AccountSynchronizationMode::Disabled, $sut->mode());
        $this->assertFalse($sut->mode()->isReplica());
    }
}
