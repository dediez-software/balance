<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Domain\Model\Locale\Locale;

final class SignatureEnvelopeSignerSigned extends DomainEvent
{
    protected static string $eventName = 'signatureEnvelopeSignerSigned';

    public function __construct(
        private SignatureEnvelopeId $signatureEnvelopeId,
        private int $signerPosition,
        private string $signerName,
        private \DateTimeImmutable $signedAt,
        private string $ip,
        private string $userAgent,
        private string $acceptLanguage,
        private ?string $acceptanceTextSha256,
        private ?string $acceptanceText,
        private ?Locale $acceptanceLocale,
        private string $seal,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function signatureEnvelopeId(): SignatureEnvelopeId
    {
        return $this->signatureEnvelopeId;
    }

    public function signerPosition(): int
    {
        return $this->signerPosition;
    }

    public function signerName(): string
    {
        return $this->signerName;
    }

    public function signedAt(): \DateTimeImmutable
    {
        return $this->signedAt;
    }

    public function ip(): string
    {
        return $this->ip;
    }

    public function userAgent(): string
    {
        return $this->userAgent;
    }

    public function acceptLanguage(): string
    {
        return $this->acceptLanguage;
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

    public function seal(): string
    {
        return $this->seal;
    }

    public function signingContext(): SigningContext
    {
        return new SigningContext($this->ip, $this->userAgent, $this->acceptLanguage);
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->signatureEnvelopeId();
    }

    public function payload(): array
    {
        return [
            'signatureEnvelopeId' => (string) $this->signatureEnvelopeId,
            'signerPosition' => $this->signerPosition,
            'signerName' => $this->signerName,
            'signedAt' => $this->signedAt->format(\DateTimeInterface::ATOM),
            'ip' => $this->ip,
            'userAgent' => $this->userAgent,
            'acceptLanguage' => $this->acceptLanguage,
            'acceptanceTextSha256' => $this->acceptanceTextSha256,
            'acceptanceText' => $this->acceptanceText,
            'acceptanceLocale' => $this->acceptanceLocale?->value,
            'seal' => $this->seal,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new SignatureEnvelopeSignerSigned(
            signatureEnvelopeId: new SignatureEnvelopeId($payload['signatureEnvelopeId']),
            signerPosition: (int) $payload['signerPosition'],
            signerName: $payload['signerName'] ?? '',
            signedAt: new \DateTimeImmutable($payload['signedAt']),
            ip: $payload['ip'] ?? '',
            userAgent: $payload['userAgent'] ?? '',
            acceptLanguage: $payload['acceptLanguage'] ?? '',
            acceptanceTextSha256: $payload['acceptanceTextSha256'] ?? null,
            acceptanceText: $payload['acceptanceText'] ?? null,
            acceptanceLocale: Locale::tryFrom($payload['acceptanceLocale'] ?? ''),
            seal: $payload['seal'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
