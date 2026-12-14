<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Pdf;

use App\Security\Infrastructure\Pdf\TcpdfAuditTrailGenerator;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\LocaleSwitcher;

class TcpdfAuditTrailGeneratorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->dir = sys_get_temp_dir() . '/audit_trail_test_' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }

        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    public function testGeneratesAReadablePdfAndCreatesTheDirectory(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);
        SignatureEnvelopeMother::signAll($envelope);
        $path = $this->dir . '/audit-trail.pdf';

        $this->assertDirectoryDoesNotExist($this->dir);

        $this->createSUT()->generate($envelope, $path);

        $this->assertFileExists($path);
        $this->assertGreaterThan(0, (int) filesize($path));
        $this->assertStringStartsWith('%PDF-', (string) file_get_contents($path, false, null, 0, 5));
    }

    public function testIncludesTheSealedImprintAndTheSealedFieldsOfEverySignature(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        SignatureEnvelopeMother::signAll($envelope);
        $path = $this->dir . '/audit-trail.pdf';

        $this->createSUT()->generate($envelope, $path);

        $text = $this->pdfText($path);

        foreach ($envelope->signers() as $signer) {
            $this->assertStringContainsString($envelope->timestampImprintFor($signer), $text);
            $this->assertStringContainsString((string) $signer->signedAcceptLanguage(), $text);
            $this->assertStringContainsString((string) $signer->acceptanceTextSha256(), $text);
        }
    }

    public function testIncludesTheAcceptedTextAndItsLocale(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        SignatureEnvelopeMother::signAll($envelope);
        $path = $this->dir . '/audit-trail.pdf';

        $this->createSUT()->generate($envelope, $path);

        $text = $this->pdfText($path);

        $this->assertStringContainsString('Texto aceptado: ' . mb_convert_encoding(SignatureEnvelopeMother::acceptanceText()->text(), 'ISO-8859-1', 'UTF-8'), $text);
        $this->assertStringContainsString('Idioma del texto aceptado: es', $text);
    }

    public function testASignaturePreviousToTheAcceptedTextShowsItAsMissing(): void
    {
        $path = $this->dir . '/audit-trail.pdf';

        $this->createSUT()->generate(SignatureEnvelopeMother::withFirstSignedWithoutAcceptanceText(), $path);

        $text = $this->pdfText($path);

        $this->assertStringContainsString('Texto aceptado: ---', $text);
        $this->assertStringContainsString('Idioma del texto aceptado: ---', $text);
    }

    public function testIncludesTheEmailAndThePhoneOfEverySigner(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        SignatureEnvelopeMother::signAll($envelope);
        $path = $this->dir . '/audit-trail.pdf';

        $this->createSUT()->generate($envelope, $path);

        $text = $this->pdfText($path);

        foreach ($envelope->signers() as $signer) {
            $this->assertNotNull($signer->signer()->email());
            $this->assertNotNull($signer->signer()->phone());
            $this->assertStringContainsString($signer->signer()->email(), $text);
            $this->assertStringContainsString($signer->signer()->phone(), $text);
        }
    }

    private function pdfText(string $path): string
    {
        $contents = (string) file_get_contents($path);
        $text = '';

        preg_match_all('/stream\r?\n(.*?)\nendstream/s', $contents, $matches);

        foreach ($matches[1] as $stream) {
            $inflated = @gzuncompress($stream);
            $text .= false !== $inflated ? $inflated : $stream;
        }

        return $text;
    }

    private function createSUT(): TcpdfAuditTrailGenerator
    {
        $translator = new IdentityTranslator();
        $routes = new RouteCollection();
        $routes->add('public_signing_verify', new Route('/{_locale}/signing/verify/{signatureEnvelopeId}'));

        return new TcpdfAuditTrailGenerator(
            $translator,
            new LocaleSwitcher('es', [$translator]),
            new UrlGenerator($routes, new RequestContext()),
        );
    }
}
