<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureRequest;

use App\Security\Domain\Model\SignatureRequest\AcceptanceText;
use App\Shared\Domain\Model\Locale\Locale;
use PHPUnit\Framework\TestCase;

class AcceptanceTextTest extends TestCase
{
    public function testHashesTheText(): void
    {
        $acceptanceText = new AcceptanceText('I accept', Locale::English);

        $this->assertSame('I accept', $acceptanceText->text());
        $this->assertSame(Locale::English, $acceptanceText->locale());
        $this->assertSame(hash('sha256', 'I accept'), $acceptanceText->sha256());
    }

    public function testAnEmptyTextIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new AcceptanceText("  \n", Locale::Spanish);
    }
}
