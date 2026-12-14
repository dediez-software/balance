<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Integration;

use App\Shared\Infrastructure\Integration\IntegrationContext;
use PHPUnit\Framework\TestCase;

class IntegrationContextTest extends TestCase
{
    public function testIsNotProcessingByDefault(): void
    {
        $this->assertFalse((new IntegrationContext())->isProcessing());
    }

    public function testIsProcessingAfterEnteringAnEvent(): void
    {
        $sut = new IntegrationContext();

        $sut->enter(ReceivedIntegrationEventMother::platformPinged());

        $this->assertTrue($sut->isProcessing());
    }

    public function testIsNotProcessingAfterLeaving(): void
    {
        $sut = new IntegrationContext();
        $sut->enter(ReceivedIntegrationEventMother::platformPinged());

        $sut->leave();

        $this->assertFalse($sut->isProcessing());
    }

    public function testIsNotProcessingAfterReset(): void
    {
        $sut = new IntegrationContext();
        $sut->enter(ReceivedIntegrationEventMother::platformPinged());

        $sut->reset();

        $this->assertFalse($sut->isProcessing());
    }
}
