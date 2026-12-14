<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\SignatureRequest\Sign;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\SignatureRequest\Sign\SignDocumentRequest;
use App\Security\Application\SignatureRequest\Sign\SignDocumentService;
use App\Security\Domain\Model\SignatureRequest\AcceptanceRequiredException;
use App\Security\Domain\Model\SignatureRequest\AcceptanceText;
use App\Security\Domain\Model\SignatureRequest\DocumentModifiedException;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\DocumentSigned;
use App\Security\Domain\Model\SignatureRequest\PdfSigner;
use App\Security\Domain\Model\SignatureRequest\SignatureAlreadySignedException;
use App\Security\Domain\Model\SignatureRequest\SignatureFileStorage;
use App\Security\Domain\Model\SignatureRequest\SignatureProof;
use App\Security\Domain\Model\SignatureRequest\SignatureRequest;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestId;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestNotPendingException;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestRepository;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestStatus;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\SigningWhileImpersonatingException;
use App\Security\Domain\Model\SignatureRequest\VerificationResult;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Application\Signature\StubAcceptanceTextProvider;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestMother;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestRepositoryMother;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentSessionImpersonationProvider;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class SignDocumentServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testSignsDocumentSuccessfully(): void
    {
        $tmpPdf = tempnam(sys_get_temp_dir(), 'test_') . '.pdf';
        file_put_contents($tmpPdf, 'test-document-content'); // must match sha256 used in SignatureRequestMother::from()

        $tmpDest = tempnam(sys_get_temp_dir(), 'signed_') . '.pdf';

        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(
            id: (string) SignatureRequestId::generate(),
            documentPath: $tmpPdf,
        );
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);

        $pdfSigner = new class implements PdfSigner {
            public function sign(DocumentReference $source, string $destinationPath, SignatureRequest $request, \DateTimeImmutable $signedAt, AcceptanceText $acceptanceText): string
            {
                $path = $source->path();
                assert(null !== $path);
                copy($path, $destinationPath);

                return 'test-hmac-proof';
            }

            public function verify(string $signedPdfPath, SignatureProof $proof): VerificationResult
            {
                return new VerificationResult(valid: true);
            }

            public function driverName(): string
            {
                return 'test';
            }
        };

        $fileStorage = new class ($tmpDest) implements SignatureFileStorage {
            public function __construct(private string $path) {}

            public function getSignedDocumentPath(SignatureRequestId $id): string
            {
                return $this->path;
            }
        };

        $sut = new SignDocumentService(
            repository: $repository,
            pdfSigner: $pdfSigner,
            fileStorage: $fileStorage,
            impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()),
            acceptanceTextProvider: new StubAcceptanceTextProvider(),
            appSecret: 'test-app-secret',
        );

        $response = $sut(new SignDocumentRequest(
            tokenPlainValue: $token->plainValue(),
            accepted: true,
            signerIp: '127.0.0.1',
            signerUserAgent: 'TestBrowser',
        ));

        $this->assertEquals(SignatureRequestStatus::Signed, $response->signatureRequest->status());
        $this->assertNotNull($response->signatureRequest->signatureProof());
        $this->assertSame(hash('sha256', StubAcceptanceTextProvider::TEXT), $response->signatureRequest->signatureProof()->acceptanceTextSha256());
        $this->assertInstanceOf(DocumentSigned::class, $this->spy->lastEvent());

        @unlink($tmpPdf);
        @unlink($tmpDest);
    }

    public function testThrowsWhenTokenNotFound(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $repository = SignatureRequestRepositoryMother::inMemory();

        $pdfSigner = $this->createMock(PdfSigner::class);
        $fileStorage = $this->createMock(SignatureFileStorage::class);

        $sut = new SignDocumentService(
            repository: $repository,
            pdfSigner: $pdfSigner,
            fileStorage: $fileStorage,
            impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()),
            acceptanceTextProvider: new StubAcceptanceTextProvider(),
            appSecret: 'test-app-secret',
        );

        $sut(new SignDocumentRequest(tokenPlainValue: 'nonexistent', accepted: true));
    }

    public function testThrowsWhenDocumentHashMismatch(): void
    {
        $this->expectException(DocumentModifiedException::class);

        $tmpPdf = tempnam(sys_get_temp_dir(), 'tampered_') . '.pdf';
        file_put_contents($tmpPdf, 'tampered content that does not match registered hash');

        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(
            id: (string) SignatureRequestId::generate(),
            documentPath: $tmpPdf,
        );
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);

        $pdfSigner = $this->createMock(PdfSigner::class);
        $fileStorage = $this->createMock(SignatureFileStorage::class);

        $sut = new SignDocumentService(
            repository: $repository,
            pdfSigner: $pdfSigner,
            fileStorage: $fileStorage,
            impersonationGuard: new ImpersonationGuard(new StubCurrentSessionImpersonationProvider()),
            acceptanceTextProvider: new StubAcceptanceTextProvider(),
            appSecret: 'test-app-secret',
        );

        try {
            $sut(new SignDocumentRequest(tokenPlainValue: $token->plainValue(), accepted: true));
        } finally {
            @unlink($tmpPdf);
        }
    }

    public function testDoesNotRewriteTheSignedDocumentOfASignedRequest(): void
    {
        $this->expectException(SignatureAlreadySignedException::class);

        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(id: (string) SignatureRequestId::generate());
        $signatureRequest->sign(
            SignatureProof::create(
                signedAt: new \DateTimeImmutable('NOW'),
                documentHashAtSigning: hash('sha256', 'test-document-content'),
                signedDocumentSha256: hash('sha256', 'signed'),
                driver: 'test',
                proofPayload: 'proof',
            ),
            new DocumentReference(sha256: hash('sha256', 'signed'), size: 6, filename: 'signed.pdf', path: '/tmp/signed.pdf'),
        );
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);

        $this->sutWithoutSigning($repository)(new SignDocumentRequest(tokenPlainValue: $token->plainValue(), accepted: true));
    }

    public function testDoesNotSignAnExpiredRequest(): void
    {
        $this->expectException(SignatureRequestNotPendingException::class);

        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(id: (string) SignatureRequestId::generate());
        $signatureRequest->expire();
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);

        $this->sutWithoutSigning($repository)(new SignDocumentRequest(tokenPlainValue: $token->plainValue(), accepted: true));
    }

    public function testDoesNotSignWithoutAcceptingTheDocument(): void
    {
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(id: (string) SignatureRequestId::generate());
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);
        $events = count($this->spy->events());

        try {
            $this->sutWithoutSigning($repository)(new SignDocumentRequest(tokenPlainValue: $token->plainValue()));
            $this->fail('AcceptanceRequiredException was not thrown');
        } catch (AcceptanceRequiredException) {
        }

        $this->assertCount($events, $this->spy->events());
        $this->assertEquals(SignatureRequestStatus::Pending, $signatureRequest->status());
        $this->assertNull($signatureRequest->signatureProof());
    }

    public function testAnUnknownTokenIsReportedBeforeTheMissingAcceptance(): void
    {
        $this->expectException(SignatureTokenInvalidException::class);

        $this->sutWithoutSigning(SignatureRequestRepositoryMother::inMemory())(new SignDocumentRequest(tokenPlainValue: 'nonexistent'));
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
        $repository = SignatureRequestRepositoryMother::inMemory();
        $signatureRequest = SignatureRequestMother::from(id: (string) SignatureRequestId::generate());
        $token = $signatureRequest->token();
        $repository->add($signatureRequest);

        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();

        try {
            $this->sutWithoutSigning($repository, $sessionImpersonation)(new SignDocumentRequest(
                tokenPlainValue: $token->plainValue(),
                accepted: true,
                signerIp: '127.0.0.1',
                signerUserAgent: 'TestBrowser',
            ));
            $this->fail('SigningWhileImpersonatingException was not thrown');
        } catch (SigningWhileImpersonatingException) {
        }

        $this->assertSame([], $this->spy->events());
        $this->assertEquals(SignatureRequestStatus::Pending, $signatureRequest->status());
        $this->assertNull($signatureRequest->signatureProof());
    }

    private function sutWithoutSigning(
        SignatureRequestRepository $repository,
        StubCurrentSessionImpersonationProvider $sessionImpersonation = new StubCurrentSessionImpersonationProvider(),
    ): SignDocumentService {
        $pdfSigner = $this->createMock(PdfSigner::class);
        $pdfSigner->expects($this->never())->method('sign');

        $fileStorage = $this->createMock(SignatureFileStorage::class);
        $fileStorage->expects($this->never())->method('getSignedDocumentPath');

        return new SignDocumentService(
            repository: $repository,
            pdfSigner: $pdfSigner,
            fileStorage: $fileStorage,
            impersonationGuard: new ImpersonationGuard($sessionImpersonation),
            acceptanceTextProvider: new StubAcceptanceTextProvider(),
            appSecret: 'test-app-secret',
        );
    }
}
