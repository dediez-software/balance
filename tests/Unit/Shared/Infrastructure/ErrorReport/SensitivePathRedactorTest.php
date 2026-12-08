<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\ErrorReport;

use PHPUnit\Framework\TestCase;

class SensitivePathRedactorTest extends TestCase
{
    public function testItRedactsTheTokenOfASigningPath(): void
    {
        $this->assertSame('/es/signing/***', SensitivePathRedactorMother::withTestRoutes()->redact('/es/signing/abc123'));
    }

    public function testItRedactsTheTokenOfASignOtpPath(): void
    {
        $this->assertSame('/es/sign/***/otp', SensitivePathRedactorMother::withTestRoutes()->redact('/es/sign/abc123/otp'));
    }

    public function testItRedactsTheTokenOfARecoverPasswordPath(): void
    {
        $this->assertSame('/es/recover-password/***', SensitivePathRedactorMother::withTestRoutes()->redact('/es/recover-password/abc123'));
    }

    public function testItOnlyRedactsTheTokenSegment(): void
    {
        $this->assertSame('/es/signing/***', SensitivePathRedactorMother::withTestRoutes()->redact('/es/signing/es'));
    }

    public function testItLeavesOtherPathsUntouched(): void
    {
        $path = '/es/library/media/0190f3a4-1b2c-7d3e-8f40-0000000000a1/show';

        $this->assertSame($path, SensitivePathRedactorMother::withTestRoutes()->redact($path));
    }

    public function testItHidesThePathWhenTheRoutesCannotBeLoaded(): void
    {
        $this->assertSame('/***', SensitivePathRedactorMother::failing()->redact('/es/signing/abc123'));
    }
}
