<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\Verify;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureEnvelope\Sign\SignSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Sign\SignSignatureEnvelopeService;
use App\Security\Application\SignatureEnvelope\Verify\VerifySignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Verify\VerifySignatureEnvelopeService;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeVerification;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Infrastructure\FileStorage\LocalEnvelopeFileStorage;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;
use App\Security\Infrastructure\Timestamp\InMemoryTimestampAuthority;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Application\Signature\StubAcceptanceTextProvider;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SpyAuditTrailGenerator;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class VerifySignatureEnvelopeServiceTest extends TestCase
{
    private InMemorySignatureEnvelopeRepository $repository;
    private LocalEnvelopeFileStorage $fileStorage;
    private InMemoryTimestampAuthority $timestampAuthority;
    private string $dir;
    private string $documentPath;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->repository = SignatureEnvelopeRepositoryMother::inMemory();
        $this->dir = sys_get_temp_dir() . '/envelope_verify_test_' . uniqid();
        mkdir($this->dir);
        $this->fileStorage = new LocalEnvelopeFileStorage($this->dir);
        $this->timestampAuthority = new InMemoryTimestampAuthority();
        $this->documentPath = $this->dir . '/document.pdf';
        file_put_contents($this->documentPath, '%PDF-1.4 document to sign');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
    }

    public function testCompletedEnvelopeWithoutAuthorityIsValidWithoutTimestamps(): void
    {
        $envelope = $this->completedEnvelope();

        $verification = $this->verify($envelope);

        $this->assertTrue($verification->documentValid());
        $this->assertSame([1 => true], $verification->signatureResults());
        $this->assertTrue($verification->auditTrailValid());
        $this->assertSame([1 => null], $verification->signatureTimestamps());
        $this->assertNull($verification->auditTrailTimestamp());
        $this->assertTrue($verification->isValid());
        $this->assertFalse($verification->hasAllTimestamps());
    }

    public function testIntactTimestampsAreValid(): void
    {
        $this->timestampAuthority->enable();
        $envelope = $this->completedEnvelope();

        $verification = $this->verify($envelope);

        $this->assertSame([1 => true], $verification->signatureTimestamps());
        $this->assertTrue($verification->auditTrailTimestamp());
        $this->assertTrue($verification->hasAllTimestamps());
        $this->assertTrue($verification->isValid());
    }

    public function testRemovedTimestampIsNotValid(): void
    {
        $this->timestampAuthority->enable();
        $envelope = $this->completedEnvelope();
        unlink($this->fileStorage->signatureTimestampPath($envelope->id(), 1));

        $verification = $this->verify($envelope);

        $this->assertSame([1 => false], $verification->signatureTimestamps());
        $this->assertFalse($verification->isValid());
    }

    public function testAlteredTimestampIsNotValid(): void
    {
        $this->timestampAuthority->enable();
        $envelope = $this->completedEnvelope();
        file_put_contents($this->fileStorage->auditTrailTimestampPath($envelope->id()), 'altered');

        $verification = $this->verify($envelope);

        $this->assertFalse($verification->auditTrailTimestamp());
        $this->assertFalse($verification->isValid());
    }

    public function testAlteredDocumentIsNotValid(): void
    {
        $envelope = $this->completedEnvelope();
        file_put_contents($this->documentPath, 'tampered');

        $verification = $this->verify($envelope);

        $this->assertFalse($verification->documentValid());
        $this->assertFalse($verification->isValid());
    }

    public function testAlteredAuditTrailIsNotValid(): void
    {
        $envelope = $this->completedEnvelope();
        file_put_contents($this->fileStorage->auditTrailPath($envelope->id()), 'tampered');

        $verification = $this->verify($envelope);

        $this->assertFalse($verification->auditTrailValid());
        $this->assertFalse($verification->isValid());
    }

    public function testHalfSignedEnvelopeHasNoAuditTrail(): void
    {
        $envelope = $this->envelope(2);
        $this->sign(SignatureEnvelopeMother::tokenFor($envelope));

        $verification = $this->verify($envelope);

        $this->assertTrue($verification->documentValid());
        $this->assertSame([1 => true], $verification->signatureResults());
        $this->assertNull($verification->auditTrailValid());
        $this->assertTrue($verification->isValid());
    }

    public function testASignaturePreviousToTheAcceptedTextIsValid(): void
    {
        $envelope = SignatureEnvelopeMother::withFirstSignedWithoutAcceptanceText(DocumentReference::fromPath($this->documentPath));
        $this->repository->add($envelope);

        $verification = $this->verify($envelope);

        $this->assertSame([1 => true], $verification->signatureResults());
        $this->assertTrue($verification->isValid());
    }

    public function testNotFoundThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new VerifySignatureEnvelopeService($this->repository, $this->fileStorage, SignatureEnvelopeMother::APP_SECRET))(
            new VerifySignatureEnvelopeRequest(SignatureEnvelopeId::generate()),
        );
    }

    private function completedEnvelope(): SignatureEnvelope
    {
        $envelope = $this->envelope(1);
        $this->sign(SignatureEnvelopeMother::tokenFor($envelope));
        $this->assertTrue($envelope->isSigned());

        return $envelope;
    }

    private function envelope(int $signers): SignatureEnvelope
    {
        $envelope = SignatureEnvelopeMother::from(
            id: (string) SignatureEnvelopeId::generate(),
            signers: $signers,
            documentToSign: DocumentReference::fromPath($this->documentPath),
        );

        $this->repository->add($envelope);

        return $envelope;
    }

    private function sign(string $token): void
    {
        (new SignSignatureEnvelopeService(
            $this->repository,
            new SpyAuditTrailGenerator(),
            $this->fileStorage,
            $this->timestampAuthority,
            new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()),
            new StubAcceptanceTextProvider(),
            SignatureEnvelopeMother::APP_SECRET,
        ))(new SignSignatureEnvelopeRequest($token, true, SignatureEnvelopeMother::context()));
    }

    private function verify(SignatureEnvelope $envelope): EnvelopeVerification
    {
        return (new VerifySignatureEnvelopeService($this->repository, $this->fileStorage, SignatureEnvelopeMother::APP_SECRET))(
            new VerifySignatureEnvelopeRequest($envelope->id()),
        )->verification;
    }
}
