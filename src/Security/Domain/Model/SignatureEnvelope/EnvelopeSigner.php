<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Shared\Domain\Model\Locale\Locale;

class EnvelopeSigner
{
    public function __construct(
        private SignatureEnvelope $envelope,
        private int $position,
        private Signer $signer,
        private EnvelopeSignerStatus $status = EnvelopeSignerStatus::Waiting,
        private ?string $tokenHash = null,
        private ?OtpChallenge $otpChallenge = null,
        private ?\DateTimeImmutable $notifiedAt = null,
        private ?\DateTimeImmutable $viewedAt = null,
        private ?\DateTimeImmutable $signedAt = null,
        private ?string $signedIp = null,
        private ?string $signedUserAgent = null,
        private ?string $signedAcceptLanguage = null,
        private ?string $acceptanceTextSha256 = null,
        private ?string $seal = null,
        private ?string $timestampSha256 = null,
        private ?string $downloadTokenHash = null,
        private ?string $acceptanceText = null,
        private ?Locale $acceptanceLocale = null,
        private ?int $id = null,
    ) {}

    public static function buildSealPayload(
        SignatureEnvelopeId $envelopeId,
        int $position,
        string $documentSha256,
        Signer $signer,
        \DateTimeImmutable $signedAt,
        ?string $ip,
        ?string $userAgent,
        ?string $acceptLanguage,
        ?string $acceptanceTextSha256,
        string $previousSeal,
    ): string {
        return implode('|', [
            (string) $envelopeId,
            (string) $position,
            $documentSha256,
            $signer->name(),
            $signer->email() ?? '',
            $signer->phone() ?? '',
            $signedAt->setTimezone(new \DateTimeZone('UTC'))->format(\DateTimeInterface::ATOM),
            $ip ?? '',
            $userAgent ?? '',
            $acceptLanguage ?? '',
            $acceptanceTextSha256 ?? '',
            $previousSeal,
        ]);
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function envelope(): SignatureEnvelope
    {
        return $this->envelope;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function signer(): Signer
    {
        return $this->signer;
    }

    public function status(): EnvelopeSignerStatus
    {
        return $this->status;
    }

    public function tokenHash(): ?string
    {
        return $this->tokenHash;
    }

    public function otpChallenge(): ?OtpChallenge
    {
        return $this->otpChallenge;
    }

    public function notifiedAt(): ?\DateTimeImmutable
    {
        return $this->notifiedAt;
    }

    public function viewedAt(): ?\DateTimeImmutable
    {
        return $this->viewedAt;
    }

    public function signedAt(): ?\DateTimeImmutable
    {
        return $this->signedAt;
    }

    public function signedIp(): ?string
    {
        return $this->signedIp;
    }

    public function signedUserAgent(): ?string
    {
        return $this->signedUserAgent;
    }

    public function signedAcceptLanguage(): ?string
    {
        return $this->signedAcceptLanguage;
    }

    public function acceptanceTextSha256(): ?string
    {
        return $this->acceptanceTextSha256;
    }

    public function acceptanceText(): ?string
    {
        return $this->acceptanceText;
    }

    public function acceptanceLocale(): ?Locale
    {
        return $this->acceptanceLocale;
    }

    public function seal(): ?string
    {
        return $this->seal;
    }

    public function timestampSha256(): ?string
    {
        return $this->timestampSha256;
    }

    public function downloadTokenHash(): ?string
    {
        return $this->downloadTokenHash;
    }

    public function isWaiting(): bool
    {
        return EnvelopeSignerStatus::Waiting === $this->status;
    }

    public function isActive(): bool
    {
        return EnvelopeSignerStatus::Pending === $this->status || EnvelopeSignerStatus::Viewed === $this->status;
    }

    public function isSigned(): bool
    {
        return EnvelopeSignerStatus::Signed === $this->status;
    }

    public function isOtpVerified(): bool
    {
        return $this->otpChallenge?->isVerified() ?? false;
    }

    public function hasTokenHash(string $tokenHash): bool
    {
        return null !== $this->tokenHash && hash_equals($this->tokenHash, $tokenHash);
    }

    public function hasDownloadTokenHash(string $tokenHash): bool
    {
        return null !== $this->downloadTokenHash && hash_equals($this->downloadTokenHash, $tokenHash);
    }

    public function sealPayload(string $previousSeal): string
    {
        return self::buildSealPayload(
            envelopeId: $this->envelope->id(),
            position: $this->position,
            documentSha256: $this->envelope->documentToSign()->sha256() ?? '',
            signer: $this->signer,
            signedAt: $this->signedAt ?? new \DateTimeImmutable('@0'),
            ip: $this->signedIp,
            userAgent: $this->signedUserAgent,
            acceptLanguage: $this->signedAcceptLanguage,
            acceptanceTextSha256: $this->acceptanceTextSha256,
            previousSeal: $previousSeal,
        );
    }

    public function sealPayloadSha256(string $previousSeal): string
    {
        return hash('sha256', $this->sealPayload($previousSeal));
    }

    public function notify(string $tokenHash, \DateTimeImmutable $at): void
    {
        $this->tokenHash = $tokenHash;
        $this->notifiedAt = $at;
        $this->status = EnvelopeSignerStatus::Pending;
    }

    public function markViewed(\DateTimeImmutable $at): void
    {
        if (EnvelopeSignerStatus::Pending === $this->status) {
            $this->status = EnvelopeSignerStatus::Viewed;
        }

        $this->viewedAt ??= $at;
    }

    public function requestOtp(OtpChallenge $challenge): void
    {
        $this->otpChallenge = $challenge;
    }

    public function failOtpAttempt(): void
    {
        $this->otpChallenge = $this->otpChallenge?->withFailedAttempt();
    }

    public function confirmOtp(\DateTimeImmutable $at): void
    {
        $this->otpChallenge = $this->otpChallenge?->withVerified($at);
    }

    public function sign(\DateTimeImmutable $at, SigningContext $context, ?string $acceptanceTextSha256, ?string $acceptanceText, ?Locale $acceptanceLocale, string $seal): void
    {
        $this->status = EnvelopeSignerStatus::Signed;
        $this->signedAt = $at;
        $this->signedIp = '' !== $context->ip() ? $context->ip() : null;
        $this->signedUserAgent = '' !== $context->userAgent() ? $context->userAgent() : null;
        $this->signedAcceptLanguage = '' !== $context->acceptLanguage() ? $context->acceptLanguage() : null;
        $this->acceptanceTextSha256 = $acceptanceTextSha256;
        $this->acceptanceText = $acceptanceText;
        $this->acceptanceLocale = $acceptanceLocale;
        $this->seal = $seal;
    }

    public function timestamp(string $tokenSha256): void
    {
        $this->timestampSha256 = $tokenSha256;
    }

    public function grantDownload(string $downloadTokenHash): void
    {
        $this->downloadTokenHash = $downloadTokenHash;
    }
}
