<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Sign;

use App\Security\Application\Impersonation\ImpersonationGuard;
use App\Security\Application\Signature\AcceptanceTextProvider;
use App\Security\Domain\Model\SignatureEnvelope\AuditTrailGenerator;
use App\Security\Domain\Model\SignatureEnvelope\DocumentModifiedException;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeFileStorage;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureEnvelope\SignerAlreadySignedException;
use App\Security\Domain\Model\SignatureEnvelope\TimestampAuthority;
use App\Security\Domain\Model\SignatureEnvelope\TimestampUnavailableException;
use App\Security\Domain\Model\SignatureRequest\AcceptanceRequiredException;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Token;

class SignSignatureEnvelopeService
{
    public function __construct(
        private SignatureEnvelopeRepository $repository,
        private AuditTrailGenerator $auditTrailGenerator,
        private EnvelopeFileStorage $fileStorage,
        private TimestampAuthority $timestampAuthority,
        private ImpersonationGuard $impersonationGuard,
        private AcceptanceTextProvider $acceptanceTextProvider,
        #[\SensitiveParameter]
        private string $appSecret = '',
    ) {}

    public function __invoke(SignSignatureEnvelopeRequest $request): SignSignatureEnvelopeResponse
    {
        $this->impersonationGuard->denySigningWhileImpersonating();

        $tokenHash = Token::hashFor($request->tokenPlainValue, $this->appSecret);
        $envelope = $this->repository->findByToken($tokenHash);
        $signer = $envelope?->signerByTokenHash($tokenHash);

        if (null === $envelope || null === $signer) {
            throw new SignatureTokenInvalidException();
        }

        if ($signer->isSigned()) {
            throw new SignerAlreadySignedException($envelope->id(), $signer->position());
        }

        if (!$envelope->isActive()
            || $envelope->expiresAt() < new \DateTimeImmutable('NOW')
            || $envelope->currentSigner()?->position() !== $signer->position()) {
            throw new SignatureTokenInvalidException();
        }

        if (!$request->accepted) {
            throw new AcceptanceRequiredException();
        }

        $currentFileHash = hash_file('sha256', $envelope->documentToSign()->path() ?? '');

        if (false === $currentFileHash || !hash_equals($envelope->documentToSign()->sha256() ?? '', $currentFileHash)) {
            throw new DocumentModifiedException($envelope->id());
        }

        $nextToken = null !== $envelope->signerAt($signer->position() + 1) ? Token::generate($this->appSecret) : null;

        $envelope->sign(
            tokenHash: $tokenHash,
            context: $request->context,
            acceptanceText: $this->acceptanceTextProvider->current(),
            signedAt: new \DateTimeImmutable('NOW'),
            appSecret: $this->appSecret,
            nextToken: $nextToken,
        );

        if ($this->timestampAuthority->isEnabled()) {
            $this->timestamp(
                $envelope,
                $signer->position(),
                $envelope->timestampImprintFor($signer),
                $this->fileStorage->signatureTimestampPath($envelope->id(), $signer->position()),
            );
        }

        if ($envelope->allSigned()) {
            $this->complete($envelope);
        }

        $this->repository->add($envelope);

        return new SignSignatureEnvelopeResponse(envelope: $envelope, signer: $signer);
    }

    private function complete(SignatureEnvelope $envelope): void
    {
        $path = $this->fileStorage->auditTrailPath($envelope->id());

        $this->auditTrailGenerator->generate($envelope, $path);

        $downloadTokens = [];

        foreach ($envelope->signers() as $signer) {
            $downloadTokens[$signer->position()] = Token::generate($this->appSecret);
        }

        $auditTrail = DocumentReference::fromPath($path);

        $envelope->complete($auditTrail, $downloadTokens, $this->appSecret);

        if ($this->timestampAuthority->isEnabled()) {
            $this->timestamp(
                $envelope,
                null,
                $auditTrail->sha256() ?? '',
                $this->fileStorage->auditTrailTimestampPath($envelope->id()),
            );
        }
    }

    private function timestamp(SignatureEnvelope $envelope, ?int $position, string $imprint, string $path): void
    {
        try {
            $response = $this->timestampAuthority->stamp($imprint);
        } catch (TimestampUnavailableException $e) {
            $envelope->recordTimestampFailure($position, $e->getMessage());

            return;
        }

        $this->fileStorage->write($path, $response);

        $envelope->recordTimestamp($position, hash('sha256', $response));
    }
}
