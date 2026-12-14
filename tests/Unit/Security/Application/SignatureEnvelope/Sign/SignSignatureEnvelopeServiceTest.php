<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureEnvelope\Sign;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureEnvelope\Sign\SignSignatureEnvelopeRequest;
use App\Security\Application\SignatureEnvelope\Sign\SignSignatureEnvelopeResponse;
use App\Security\Application\SignatureEnvelope\Sign\SignSignatureEnvelopeService;
use App\Security\Domain\Model\SignatureEnvelope\DocumentModifiedException;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeEvidenceType;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSignerStatus;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerNotified;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Security\Domain\Model\SignatureEnvelope\SignerAlreadySignedException;
use App\Security\Domain\Model\SignatureRequest\AcceptanceRequiredException;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use App\Security\Infrastructure\FileStorage\LocalEnvelopeFileStorage;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemorySignatureEnvelopeRepository;
use App\Security\Infrastructure\Timestamp\InMemoryTimestampAuthority;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Domain\Model\Locale\Locale;
use App\Tests\Unit\Security\Application\Signature\StubAcceptanceTextProvider;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepositoryMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SpyAuditTrailGenerator;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

class SignSignatureEnvelopeServiceTest extends TestCase
{
    private InMemorySignatureEnvelopeRepository $repository;
    private SpyAuditTrailGenerator $generator;
    private LocalEnvelopeFileStorage $fileStorage;
    private InMemoryTimestampAuthority $timestampAuthority;
    private string $dir;
    private string $documentPath;
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
        $this->repository = SignatureEnvelopeRepositoryMother::inMemory();
        $this->generator = new SpyAuditTrailGenerator();
        $this->dir = sys_get_temp_dir() . '/envelope_sign_test_' . uniqid();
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

    public function testIntermediateSignatureNotifiesTheNextSignerWithoutAuditTrail(): void
    {
        $envelope = $this->envelope(2);

        $response = $this->sign(SignatureEnvelopeMother::tokenFor($envelope));

        $this->assertSame(1, $response->signer->position());
        $this->assertSame(SignatureEnvelopeStatus::PartiallySigned, $envelope->status());
        $this->assertSame(EnvelopeSignerStatus::Pending, $envelope->signerAt(2)?->status());
        $this->assertNotNull($envelope->signerAt(2)->tokenHash());
        $this->assertSame([], $this->generator->generated());
        $this->assertNull($envelope->auditTrailSeal());
    }

    public function testLastSignatureGeneratesTheAuditTrail(): void
    {
        $envelope = $this->envelope(2);
        $this->sign(SignatureEnvelopeMother::tokenFor($envelope));

        $this->sign($this->tokenOfSecondTurn($envelope));

        $this->assertSame(SignatureEnvelopeStatus::Signed, $envelope->status());
        $this->assertSame([$this->fileStorage->auditTrailPath($envelope->id())], $this->generator->generated());
        $this->assertSame(hash_file('sha256', $this->fileStorage->auditTrailPath($envelope->id())), $envelope->auditTrail()?->sha256());
        $this->assertSame([1 => true, 2 => true], $envelope->verifySeals(SignatureEnvelopeMother::APP_SECRET));

        foreach ($envelope->signers() as $signer) {
            $this->assertNotNull($signer->downloadTokenHash());
        }
    }

    public function testModifiedDocumentThrows(): void
    {
        $envelope = $this->envelope(1);
        file_put_contents($this->documentPath, 'tampered');

        $this->expectException(DocumentModifiedException::class);

        $this->sign(SignatureEnvelopeMother::tokenFor($envelope));
    }

    public function testUnknownTokenThrows(): void
    {
        $this->envelope(2);

        $this->expectException(SignatureTokenInvalidException::class);

        $this->sign('token-of-a-waiting-turn');
    }

    public function testSigningWithoutAcceptingThrows(): void
    {
        $envelope = $this->envelope(2);
        $events = count($this->spy->events());

        try {
            $this->sign(SignatureEnvelopeMother::tokenFor($envelope), accepted: false);
            $this->fail('AcceptanceRequiredException was not thrown');
        } catch (AcceptanceRequiredException) {
        }

        $this->assertCount($events, $this->spy->events());
        $this->assertFalse($envelope->signerAt(1)?->isSigned());
        $this->assertSame(SignatureEnvelopeStatus::Pending, $envelope->status());
    }

    public function testSigningKeepsTheAcceptedTextWithItsLocaleAndHash(): void
    {
        $envelope = $this->envelope(1);

        $signer = $this->sign(SignatureEnvelopeMother::tokenFor($envelope))->signer;

        $this->assertSame(StubAcceptanceTextProvider::TEXT, $signer->acceptanceText());
        $this->assertSame(Locale::Spanish, $signer->acceptanceLocale());
        $this->assertSame(hash('sha256', StubAcceptanceTextProvider::TEXT), $signer->acceptanceTextSha256());
    }

    public function testAnUnknownTokenIsReportedBeforeTheMissingAcceptance(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $this->sign('unknown-token', accepted: false);
    }

    public function testDoubleSignatureThrows(): void
    {
        $envelope = $this->envelope(2);
        $token = SignatureEnvelopeMother::tokenFor($envelope);
        $this->sign($token);

        $this->expectException(SignerAlreadySignedException::class);

        $this->sign($token);
    }

    public function testDisabledAuthorityDoesNotTimestamp(): void
    {
        $envelope = $this->envelope(1);

        $this->sign(SignatureEnvelopeMother::tokenFor($envelope));

        $this->assertSame([], $this->timestampAuthority->stamped());
        $this->assertSame([], glob($this->dir . '/signature-envelopes/*/*.tsr'));
        $this->assertNotContains(EnvelopeEvidenceType::Timestamped, $this->evidenceTypes($envelope));
        $this->assertNotContains(EnvelopeEvidenceType::TimestampFailed, $this->evidenceTypes($envelope));
    }

    public function testEnabledAuthorityTimestampsEverySignatureAndTheAuditTrail(): void
    {
        $this->timestampAuthority->enable();
        $envelope = $this->envelope(2);

        $this->sign(SignatureEnvelopeMother::tokenFor($envelope));
        $this->sign($this->tokenOfSecondTurn($envelope));

        $this->assertCount(3, $this->timestampAuthority->stamped());

        foreach ([1, 2] as $position) {
            $path = $this->fileStorage->signatureTimestampPath($envelope->id(), $position);
            $this->assertFileExists($path);
            $this->assertSame(hash_file('sha256', $path), $envelope->signerAt($position)?->timestampSha256());
        }

        $auditTrailTsr = $this->fileStorage->auditTrailTimestampPath($envelope->id());
        $this->assertFileExists($auditTrailTsr);
        $this->assertSame(hash_file('sha256', $auditTrailTsr), $envelope->auditTrailTimestampSha256());
    }

    public function testFailingAuthorityCompletesTheSignatureWithoutTimestamp(): void
    {
        $this->timestampAuthority->enable();
        $this->timestampAuthority->fail();
        $envelope = $this->envelope(1);

        $this->sign(SignatureEnvelopeMother::tokenFor($envelope));

        $this->assertSame(SignatureEnvelopeStatus::Signed, $envelope->status());
        $this->assertNull($envelope->signerAt(1)?->timestampSha256());
        $this->assertNull($envelope->auditTrailTimestampSha256());
        $this->assertContains(EnvelopeEvidenceType::TimestampFailed, $this->evidenceTypes($envelope));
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

    public function testThrowsWhenImpersonatingUser(): void
    {
        $this->assertDeniedWhileImpersonating(new StubCurrentSessionImpersonationProvider(impersonatingUser: true));
    }

    public function testThrowsWhenImpersonatingAccount(): void
    {
        $this->assertDeniedWhileImpersonating(new StubCurrentSessionImpersonationProvider(accountImpersonation: true));
    }

    private function assertDeniedWhileImpersonating(StubCurrentSessionImpersonationProvider $sessionImpersonation): void
    {
        $envelope = $this->envelope(2);
        $events = count($this->spy->events());

        try {
            $this->sign(SignatureEnvelopeMother::tokenFor($envelope), $sessionImpersonation);
            $this->fail('SigningWhileImpersonatingException was not thrown');
        } catch (SigningWhileImpersonatingException) {
        }

        $this->assertCount($events, $this->spy->events());
        $this->assertSame(SignatureEnvelopeStatus::Pending, $envelope->status());
        $this->assertFalse($envelope->signerAt(1)?->isSigned());
        $this->assertSame([], $this->generator->generated());
    }

    private function tokenOfSecondTurn(SignatureEnvelope $envelope): string
    {
        $notified = array_values(array_filter(
            $this->spy->events(),
            static fn($event): bool => $event instanceof SignatureEnvelopeSignerNotified && 2 === $event->signerPosition() && $event->signatureEnvelopeId()->equals($envelope->id()),
        ));

        $this->assertCount(1, $notified);
        $this->assertInstanceOf(SignatureEnvelopeSignerNotified::class, $notified[0]);

        return $notified[0]->token()->plainValue();
    }

    private function sign(
        string $token,
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
        bool $accepted = true,
    ): SignSignatureEnvelopeResponse {
        return (new SignSignatureEnvelopeService(
            $this->repository,
            $this->generator,
            $this->fileStorage,
            $this->timestampAuthority,
            new ImpersonationGuard($sessionImpersonation),
            new StubAcceptanceTextProvider(),
            SignatureEnvelopeMother::APP_SECRET,
        ))(new SignSignatureEnvelopeRequest($token, $accepted, SignatureEnvelopeMother::context()));
    }

    /** @return list<EnvelopeEvidenceType> */
    private function evidenceTypes(SignatureEnvelope $envelope): array
    {
        return array_map(static fn($evidence): EnvelopeEvidenceType => $evidence->type(), $envelope->evidences());
    }
}
