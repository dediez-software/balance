<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureRequest\AcceptanceText;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Model\AggregateRoot;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;

class SignatureEnvelope implements \Stringable
{
    use AggregateRoot;

    public const int MAX_SIGNERS = 10;
    public const string EXPIRATION_TIME = '+14 DAYS';
    private const int DETAIL_MAX_LENGTH = 255;

    /**
     * @param Collection<int, EnvelopeSigner>   $signers
     * @param Collection<int, EnvelopeEvidence> $evidences
     * @param DomainEvent[]                     $events
     */
    public function __construct(
        private SignatureEnvelopeId $id,
        private DocumentReference $documentToSign = new DocumentReference(),
        private ?DocumentReference $auditTrail = null,
        private ?string $auditTrailSeal = null,
        private ?string $auditTrailTimestampSha256 = null,
        private SignatureEnvelopeStatus $status = SignatureEnvelopeStatus::Pending,
        private ?AccountId $accountId = null,
        private ?UserId $requestedBy = null,
        private bool $otpRequired = true,
        private Collection $signers = new ArrayCollection(),
        private Collection $evidences = new ArrayCollection(),
        array $events = [],
        private \DateTimeImmutable $registeredAt = new \DateTimeImmutable('NOW'),
        private \DateTimeImmutable $expiresAt = new \DateTimeImmutable('NOW ' . self::EXPIRATION_TIME),
        private ?\DateTimeImmutable $updatedAt = null,
        private ?\DateTimeImmutable $completedAt = null,
        private ?\DateTimeImmutable $cancelledAt = null,
        private ?UserId $cancelledBy = null,
    ) {
        $this->events = $events;
    }

    public function id(): SignatureEnvelopeId
    {
        return $this->id;
    }

    public function documentToSign(): DocumentReference
    {
        return $this->documentToSign;
    }

    public function auditTrail(): ?DocumentReference
    {
        return $this->auditTrail;
    }

    public function auditTrailSeal(): ?string
    {
        return $this->auditTrailSeal;
    }

    public function auditTrailTimestampSha256(): ?string
    {
        return $this->auditTrailTimestampSha256;
    }

    public function status(): SignatureEnvelopeStatus
    {
        return $this->status;
    }

    public function accountId(): ?AccountId
    {
        return $this->accountId;
    }

    public function requestedBy(): ?UserId
    {
        return $this->requestedBy;
    }

    public function otpRequired(): bool
    {
        return $this->otpRequired;
    }

    public function registeredAt(): \DateTimeImmutable
    {
        return $this->registeredAt;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function updatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function completedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function cancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function cancelledBy(): ?UserId
    {
        return $this->cancelledBy;
    }

    /** @return list<EnvelopeSigner> */
    public function signers(): array
    {
        $signers = array_values($this->signers->toArray());

        usort($signers, static fn(EnvelopeSigner $a, EnvelopeSigner $b): int => $a->position() <=> $b->position());

        return $signers;
    }

    /** @return list<EnvelopeEvidence> */
    public function evidences(): array
    {
        $evidences = array_values($this->evidences->toArray());

        usort(
            $evidences,
            static fn(EnvelopeEvidence $a, EnvelopeEvidence $b): int => [$a->occurredAt(), $a->id() ?? PHP_INT_MAX] <=> [$b->occurredAt(), $b->id() ?? PHP_INT_MAX],
        );

        return $evidences;
    }

    public function signersCount(): int
    {
        return $this->signers->count();
    }

    public function signedCount(): int
    {
        return count(array_filter($this->signers(), static fn(EnvelopeSigner $signer): bool => $signer->isSigned()));
    }

    public function currentSigner(): ?EnvelopeSigner
    {
        foreach ($this->signers() as $signer) {
            if (!$signer->isSigned()) {
                return $signer;
            }
        }

        return null;
    }

    public function signerByTokenHash(string $tokenHash): ?EnvelopeSigner
    {
        foreach ($this->signers() as $signer) {
            if ($signer->hasTokenHash($tokenHash)) {
                return $signer;
            }
        }

        return null;
    }

    public function signerAt(int $position): ?EnvelopeSigner
    {
        foreach ($this->signers() as $signer) {
            if ($position === $signer->position()) {
                return $signer;
            }
        }

        return null;
    }

    public function signerByDownloadTokenHash(string $tokenHash): ?EnvelopeSigner
    {
        foreach ($this->signers() as $signer) {
            if ($signer->hasDownloadTokenHash($tokenHash)) {
                return $signer;
            }
        }

        return null;
    }

    public function timestampImprintFor(EnvelopeSigner $signer): string
    {
        return $signer->sealPayloadSha256($this->previousSeal($signer->position()));
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isSigned(): bool
    {
        return SignatureEnvelopeStatus::Signed === $this->status;
    }

    public function isCancelled(): bool
    {
        return SignatureEnvelopeStatus::Cancelled === $this->status;
    }

    public function isExpired(): bool
    {
        return SignatureEnvelopeStatus::Expired === $this->status;
    }

    public function isCancellable(): bool
    {
        return $this->isActive();
    }

    public function allSigned(): bool
    {
        return $this->signersCount() > 0 && $this->signedCount() === $this->signersCount();
    }

    /** @return array<int, bool> */
    public function verifySeals(#[\SensitiveParameter] string $appSecret): array
    {
        $results = [];
        $chainValid = true;
        $previousSeal = '';

        foreach ($this->signers() as $signer) {
            if (!$signer->isSigned()) {
                continue;
            }

            $seal = $signer->seal();
            $valid = $chainValid
                && null !== $seal
                && (new Seal($seal))->matches($signer->sealPayload($previousSeal), $appSecret);

            $results[$signer->position()] = $valid;
            $chainValid = $valid;
            $previousSeal = $seal ?? '';
        }

        return $results;
    }

    public function auditTrailSealPayload(string $auditTrailSha256): string
    {
        $lastSigner = $this->signerAt($this->signersCount());

        return implode('|', [
            (string) $this->id,
            $this->documentToSign->sha256() ?? '',
            $auditTrailSha256,
            $lastSigner?->seal() ?? '',
        ]);
    }

    /** @param list<Signer> $signers */
    public function register(
        Token $token,
        DocumentReference $documentToSign,
        array $signers,
        ?AccountId $accountId,
        bool $otpRequired,
        ?UserId $requestedBy,
    ): void {
        if ([] === $signers) {
            throw InvalidSignersException::empty();
        }

        if (count($signers) > self::MAX_SIGNERS) {
            throw InvalidSignersException::tooMany(self::MAX_SIGNERS);
        }

        $contacts = [];

        foreach ($signers as $signer) {
            $contact = $this->contactOf($signer);

            if (null === $contact) {
                continue;
            }

            if (in_array(mb_strtolower($contact), $contacts, true)) {
                throw InvalidSignersException::duplicated($contact);
            }

            $contacts[] = mb_strtolower($contact);
        }

        $expiresAt = new \DateTimeImmutable('NOW ' . self::EXPIRATION_TIME);

        $this->recordApplyAndPublish(
            new SignatureEnvelopeRegistered(
                signatureEnvelopeId: $this->id,
                documentToSign: $documentToSign,
                signers: $signers,
                expiresAt: $expiresAt,
                accountId: $accountId,
                otpRequired: $otpRequired,
                requestedBy: $requestedBy,
            ),
        );

        $this->recordApplyAndPublish(
            new SignatureEnvelopeSignerNotified(
                signatureEnvelopeId: $this->id,
                signerPosition: 1,
                signer: $signers[0],
                token: $token,
                expiresAt: $expiresAt,
            ),
        );
    }

    public function recordView(string $tokenHash, SigningContext $context): void
    {
        $signer = $this->activeSigner($tokenHash);

        $this->recordApplyAndPublish(
            new SignatureEnvelopeViewed(
                signatureEnvelopeId: $this->id,
                signerPosition: $signer->position(),
                signerName: $signer->signer()->name(),
                ip: $context->ip(),
                userAgent: $context->userAgent(),
            ),
        );
    }

    public function sendOtp(string $tokenHash, OtpChallenge $challenge, NotificationChannel $channel, SigningContext $context): void
    {
        $signer = $this->activeSigner($tokenHash);
        $isPhone = NotificationChannel::Sms === $channel || NotificationChannel::Whatsapp === $channel;
        $actualDestination = $isPhone ? ($signer->signer()->phone() ?? '') : ($signer->signer()->email() ?? '');

        $this->recordApplyAndPublish(
            new SignatureEnvelopeOtpRequested(
                signatureEnvelopeId: $this->id,
                signerPosition: $signer->position(),
                signerName: $signer->signer()->name(),
                notificationChannel: $channel,
                maskedDestination: $isPhone ? ContactMasker::maskPhone($actualDestination) : ContactMasker::maskEmail($actualDestination),
                expiresAt: $challenge->expiresAt() ?? new \DateTimeImmutable('+15 minutes'),
                ip: $context->ip(),
                otpChallenge: $challenge,
                actualDestination: $actualDestination,
            ),
        );
    }

    public function verifyOtp(string $tokenHash, string $code, #[\SensitiveParameter] string $appSecret, SigningContext $context): bool
    {
        $signer = $this->activeSigner($tokenHash);
        $challenge = $signer->otpChallenge();

        if (null === $challenge || null === $challenge->codeHash()) {
            return false;
        }

        if ($challenge->verify($code, $appSecret)) {
            $this->recordApplyAndPublish(
                new SignatureEnvelopeOtpVerified(
                    signatureEnvelopeId: $this->id,
                    signerPosition: $signer->position(),
                    signerName: $signer->signer()->name(),
                    verifiedAt: new \DateTimeImmutable('NOW'),
                    ip: $context->ip(),
                ),
            );

            return true;
        }

        $this->recordApplyAndPublish(
            new SignatureEnvelopeOtpFailed(
                signatureEnvelopeId: $this->id,
                signerPosition: $signer->position(),
                signerName: $signer->signer()->name(),
                attemptsLeft: max(0, $challenge->attemptsLeft() - 1),
                ip: $context->ip(),
            ),
        );

        return false;
    }

    public function sign(
        string $tokenHash,
        SigningContext $context,
        AcceptanceText $acceptanceText,
        \DateTimeImmutable $signedAt,
        #[\SensitiveParameter]
        string $appSecret,
        ?Token $nextToken = null,
    ): void {
        $signer = $this->activeSigner($tokenHash);
        $nextSigner = $this->signerAt($signer->position() + 1);

        if (null !== $nextSigner && null === $nextToken) {
            throw new \LogicException(sprintf('Signature envelope %s needs a token for the signer %d', $this->id, $nextSigner->position()));
        }

        $payload = EnvelopeSigner::buildSealPayload(
            envelopeId: $this->id,
            position: $signer->position(),
            documentSha256: $this->documentToSign->sha256() ?? '',
            signer: $signer->signer(),
            signedAt: $signedAt,
            ip: '' !== $context->ip() ? $context->ip() : null,
            userAgent: '' !== $context->userAgent() ? $context->userAgent() : null,
            acceptLanguage: '' !== $context->acceptLanguage() ? $context->acceptLanguage() : null,
            acceptanceTextSha256: $acceptanceText->sha256(),
            previousSeal: $this->previousSeal($signer->position()),
        );

        $this->recordApplyAndPublish(
            new SignatureEnvelopeSignerSigned(
                signatureEnvelopeId: $this->id,
                signerPosition: $signer->position(),
                signerName: $signer->signer()->name(),
                signedAt: $signedAt,
                ip: $context->ip(),
                userAgent: $context->userAgent(),
                acceptLanguage: $context->acceptLanguage(),
                acceptanceTextSha256: $acceptanceText->sha256(),
                acceptanceText: $acceptanceText->text(),
                acceptanceLocale: $acceptanceText->locale(),
                seal: Seal::of($payload, $appSecret)->value(),
            ),
        );

        if (null === $nextSigner) {
            return;
        }

        $this->recordApplyAndPublish(
            new SignatureEnvelopeSignerNotified(
                signatureEnvelopeId: $this->id,
                signerPosition: $nextSigner->position(),
                signer: $nextSigner->signer(),
                token: $nextToken,
                expiresAt: new \DateTimeImmutable('NOW ' . self::EXPIRATION_TIME),
            ),
        );
    }

    public function recordTimestamp(?int $signerPosition, string $tokenSha256): void
    {
        $this->recordApplyAndPublish(
            new SignatureEnvelopeTimestamped(
                signatureEnvelopeId: $this->id,
                signerPosition: $signerPosition,
                tokenSha256: $tokenSha256,
            ),
        );
    }

    public function recordTimestampFailure(?int $signerPosition, string $reason): void
    {
        $this->recordApplyAndPublish(
            new SignatureEnvelopeTimestampFailed(
                signatureEnvelopeId: $this->id,
                signerPosition: $signerPosition,
                reason: $reason,
            ),
        );
    }

    /** @param array<int, Token> $downloadTokens */
    public function complete(DocumentReference $auditTrail, array $downloadTokens, #[\SensitiveParameter] string $appSecret): void
    {
        if (!$this->allSigned() || SignatureEnvelopeStatus::PartiallySigned !== $this->status) {
            throw new \LogicException(sprintf('Signature envelope %s is not fully signed', $this->id));
        }

        $recipients = [];

        foreach ($this->signers() as $signer) {
            if (!isset($downloadTokens[$signer->position()])) {
                throw new \LogicException(sprintf('Signature envelope %s needs a download token for the signer %d', $this->id, $signer->position()));
            }

            $recipients[$signer->position()] = [
                'signer' => $signer->signer(),
                'token' => $downloadTokens[$signer->position()],
            ];
        }

        $this->recordApplyAndPublish(
            new SignatureEnvelopeCompleted(
                signatureEnvelopeId: $this->id,
                completedAt: new \DateTimeImmutable('NOW'),
                auditTrail: $auditTrail,
                auditTrailSeal: Seal::of($this->auditTrailSealPayload($auditTrail->sha256() ?? ''), $appSecret)->value(),
                documentFilename: $this->documentToSign->filename() ?? '',
                recipients: $recipients,
            ),
        );
    }

    public function cancel(UserId $cancelledBy): void
    {
        if (!$this->isCancellable()) {
            throw new SignatureEnvelopeNotActiveException($this->id);
        }

        $this->recordApplyAndPublish(
            new SignatureEnvelopeCancelled(
                signatureEnvelopeId: $this->id,
                cancelledBy: $cancelledBy,
                signedCount: $this->signedCount(),
            ),
        );
    }

    public function expire(): void
    {
        if (!$this->isActive()) {
            return;
        }

        $this->recordApplyAndPublish(
            new SignatureEnvelopeExpired(
                signatureEnvelopeId: $this->id,
                signedCount: $this->signedCount(),
            ),
        );
    }

    public function applySignatureEnvelopeRegistered(SignatureEnvelopeRegistered $event): void
    {
        $this->documentToSign = $event->documentToSign();
        $this->accountId = $event->accountId();
        $this->requestedBy = $event->requestedBy();
        $this->otpRequired = $event->otpRequired();
        $this->expiresAt = $event->expiresAt();
        $this->registeredAt = $event->occurredOn();
        $this->status = SignatureEnvelopeStatus::Pending;
        $this->signers->clear();

        foreach ($event->signers() as $index => $signer) {
            $this->signers->add(new EnvelopeSigner(envelope: $this, position: $index + 1, signer: $signer));
        }

        $this->addEvidence(null, EnvelopeEvidenceType::Registered, $event->occurredOn(), detail: $this->documentToSign->filename());
    }

    public function applySignatureEnvelopeSignerNotified(SignatureEnvelopeSignerNotified $event): void
    {
        $this->signerAt($event->signerPosition())?->notify($event->token()->hash(), $event->occurredOn());
        $this->expiresAt = $event->expiresAt();
        $this->updatedAt = $event->occurredOn();

        $signer = $event->signer();
        $isPhone = NotificationChannel::Sms === $signer->notificationChannel() || NotificationChannel::Whatsapp === $signer->notificationChannel();
        $destination = $isPhone ? ContactMasker::maskPhone($signer->phone() ?? '') : ContactMasker::maskEmail($signer->email() ?? '');

        $this->addEvidence(
            $event->signerPosition(),
            EnvelopeEvidenceType::LinkSent,
            $event->occurredOn(),
            detail: $signer->notificationChannel()->value . ': ' . $destination,
        );
    }

    public function applySignatureEnvelopeViewed(SignatureEnvelopeViewed $event): void
    {
        $this->signerAt($event->signerPosition())?->markViewed($event->occurredOn());

        if (SignatureEnvelopeStatus::Pending === $this->status) {
            $this->status = SignatureEnvelopeStatus::Viewed;
        }

        $this->updatedAt = $event->occurredOn();

        $this->addEvidence($event->signerPosition(), EnvelopeEvidenceType::Viewed, $event->occurredOn(), $event->ip(), $event->userAgent());
    }

    public function applySignatureEnvelopeOtpRequested(SignatureEnvelopeOtpRequested $event): void
    {
        $this->signerAt($event->signerPosition())?->requestOtp($event->otpChallenge());
        $this->updatedAt = $event->occurredOn();

        $this->addEvidence(
            $event->signerPosition(),
            EnvelopeEvidenceType::OtpSent,
            $event->occurredOn(),
            $event->ip(),
            detail: $event->notificationChannel()->value . ': ' . $event->maskedDestination(),
        );
    }

    public function applySignatureEnvelopeOtpFailed(SignatureEnvelopeOtpFailed $event): void
    {
        $this->signerAt($event->signerPosition())?->failOtpAttempt();
        $this->updatedAt = $event->occurredOn();

        $this->addEvidence($event->signerPosition(), EnvelopeEvidenceType::OtpFailed, $event->occurredOn(), $event->ip(), detail: (string) $event->attemptsLeft());
    }

    public function applySignatureEnvelopeOtpVerified(SignatureEnvelopeOtpVerified $event): void
    {
        $this->signerAt($event->signerPosition())?->confirmOtp($event->verifiedAt());
        $this->updatedAt = $event->occurredOn();

        $this->addEvidence($event->signerPosition(), EnvelopeEvidenceType::OtpVerified, $event->occurredOn(), $event->ip());
    }

    public function applySignatureEnvelopeSignerSigned(SignatureEnvelopeSignerSigned $event): void
    {
        $this->signerAt($event->signerPosition())?->sign(
            $event->signedAt(),
            $event->signingContext(),
            $event->acceptanceTextSha256(),
            $event->acceptanceText(),
            $event->acceptanceLocale(),
            $event->seal(),
        );
        $this->status = SignatureEnvelopeStatus::PartiallySigned;
        $this->updatedAt = $event->occurredOn();

        $this->addEvidence(
            $event->signerPosition(),
            EnvelopeEvidenceType::Signed,
            $event->signedAt(),
            $event->ip(),
            $event->userAgent(),
            $event->seal(),
        );
    }

    public function applySignatureEnvelopeTimestamped(SignatureEnvelopeTimestamped $event): void
    {
        if (null === $event->signerPosition()) {
            $this->auditTrailTimestampSha256 = $event->tokenSha256();
        } else {
            $this->signerAt($event->signerPosition())?->timestamp($event->tokenSha256());
        }

        $this->updatedAt = $event->occurredOn();

        $this->addEvidence($event->signerPosition(), EnvelopeEvidenceType::Timestamped, $event->occurredOn(), detail: $event->tokenSha256());
    }

    public function applySignatureEnvelopeTimestampFailed(SignatureEnvelopeTimestampFailed $event): void
    {
        $this->updatedAt = $event->occurredOn();

        $this->addEvidence($event->signerPosition(), EnvelopeEvidenceType::TimestampFailed, $event->occurredOn(), detail: $event->reason());
    }

    public function applySignatureEnvelopeCompleted(SignatureEnvelopeCompleted $event): void
    {
        $this->status = SignatureEnvelopeStatus::Signed;
        $this->auditTrail = $event->auditTrail();
        $this->auditTrailSeal = $event->auditTrailSeal();
        $this->completedAt = $event->completedAt();
        $this->updatedAt = $event->occurredOn();

        foreach ($event->recipients() as $position => $recipient) {
            $this->signerAt($position)?->grantDownload($recipient['token']->hash());
        }

        $this->addEvidence(null, EnvelopeEvidenceType::Completed, $event->occurredOn(), detail: $event->auditTrail()->sha256());
    }

    public function applySignatureEnvelopeCancelled(SignatureEnvelopeCancelled $event): void
    {
        $this->status = SignatureEnvelopeStatus::Cancelled;
        $this->cancelledAt = $event->occurredOn();
        $this->cancelledBy = $event->cancelledBy();
        $this->updatedAt = $event->occurredOn();

        $this->addEvidence(null, EnvelopeEvidenceType::Cancelled, $event->occurredOn(), detail: (string) $event->cancelledBy());
    }

    public function applySignatureEnvelopeExpired(SignatureEnvelopeExpired $event): void
    {
        $this->status = SignatureEnvelopeStatus::Expired;
        $this->updatedAt = $event->occurredOn();

        $this->addEvidence(null, EnvelopeEvidenceType::Expired, $event->occurredOn());
    }

    public function __toString(): string
    {
        return (string) $this->id;
    }

    private function activeSigner(string $tokenHash): EnvelopeSigner
    {
        $signer = $this->signerByTokenHash($tokenHash);

        if (null === $signer) {
            throw new SignatureTokenInvalidException();
        }

        if ($signer->isSigned()) {
            throw new SignerAlreadySignedException($this->id, $signer->position());
        }

        if (!$this->isActive()) {
            throw new SignatureEnvelopeNotActiveException($this->id);
        }

        if ($this->currentSigner()?->position() !== $signer->position()) {
            throw new SignatureTokenInvalidException();
        }

        return $signer;
    }

    private function previousSeal(int $position): string
    {
        return $this->signerAt($position - 1)?->seal() ?? '';
    }

    private function contactOf(Signer $signer): ?string
    {
        if (NotificationChannel::Email === $signer->notificationChannel()) {
            return $signer->email();
        }

        return $signer->phone();
    }

    private function addEvidence(
        ?int $signerPosition,
        EnvelopeEvidenceType $type,
        \DateTimeImmutable $occurredAt,
        ?string $ip = null,
        ?string $userAgent = null,
        ?string $detail = null,
    ): void {
        $this->evidences->add(new EnvelopeEvidence(
            envelope: $this,
            signerPosition: $signerPosition,
            type: $type,
            occurredAt: $occurredAt,
            ip: null !== $ip && '' !== $ip ? $ip : null,
            userAgent: null !== $userAgent && '' !== $userAgent ? $userAgent : null,
            detail: null !== $detail && '' !== $detail ? mb_substr($detail, 0, self::DETAIL_MAX_LENGTH) : null,
        ));
    }
}
