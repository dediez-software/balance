<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCancelled;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCompleted;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeExpired;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpFailed;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpRequested;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeOtpVerified;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRegistered;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerNotified;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerSigned;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeTimestamped;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeTimestampFailed;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeViewed;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Model\Locale\Locale;
use PHPUnit\Framework\TestCase;

class SignatureEnvelopeEventsPayloadTest extends TestCase
{
    /** @dataProvider events */
    public function testPayloadRoundTrip(DomainEvent $event): void
    {
        $rebuilt = $event::rebuildFromPayload($event->id(), $event->occurredOn(), $event->payload());

        $this->assertSame($event->payload(), $rebuilt->payload());
        $this->assertEquals($event->aggregateRootId(), $rebuilt->aggregateRootId());
        $this->assertEquals($event->id(), $rebuilt->id());
    }

    public function testSignerNotifiedPayloadDoesNotContainThePlainToken(): void
    {
        $token = Token::generate(SignatureEnvelopeMother::APP_SECRET);
        $event = new SignatureEnvelopeSignerNotified(
            signatureEnvelopeId: SignatureEnvelopeId::generate(),
            signerPosition: 1,
            signer: SignatureEnvelopeMother::signers(1)[0],
            token: $token,
            expiresAt: new \DateTimeImmutable('+14 days'),
        );

        $this->assertStringNotContainsString($token->plainValue(), (string) json_encode($event->payload()));
        $this->assertSame($token->hash(), $event->payload()['tokenHash']);
    }

    /** @return iterable<string, array{DomainEvent}> */
    public static function events(): iterable
    {
        $id = SignatureEnvelopeId::generate();
        $now = new \DateTimeImmutable('2026-11-20T10:00:00+00:00');

        yield 'registered' => [new SignatureEnvelopeRegistered(
            signatureEnvelopeId: $id,
            documentToSign: new DocumentReference(sha256: hash('sha256', 'doc'), size: 10, filename: 'doc.pdf', path: '/tmp/doc.pdf'),
            signers: SignatureEnvelopeMother::signers(3, NotificationChannel::Sms),
            expiresAt: $now,
            accountId: AccountId::generate(),
            otpRequired: false,
            requestedBy: UserId::generate(),
        )];
        yield 'signer notified' => [new SignatureEnvelopeSignerNotified($id, 2, SignatureEnvelopeMother::signers(2)[1], Token::generate('secret'), $now)];
        yield 'viewed' => [new SignatureEnvelopeViewed($id, 1, 'Signer 1', '127.0.0.1', 'UA')];
        yield 'otp requested' => [new SignatureEnvelopeOtpRequested($id, 1, 'Signer 1', NotificationChannel::Whatsapp, '****123', $now, '127.0.0.1', OtpChallenge::generate('secret'), '+34600000123')];
        yield 'otp failed' => [new SignatureEnvelopeOtpFailed($id, 1, 'Signer 1', 2, '127.0.0.1')];
        yield 'otp verified' => [new SignatureEnvelopeOtpVerified($id, 1, 'Signer 1', $now, '127.0.0.1')];
        yield 'signer signed' => [new SignatureEnvelopeSignerSigned($id, 1, 'Signer 1', $now, '127.0.0.1', 'UA', 'es', hash('sha256', 'text'), 'text', Locale::Spanish, hash('sha256', 'seal'))];
        yield 'timestamped signature' => [new SignatureEnvelopeTimestamped($id, 1, hash('sha256', 'tsr'))];
        yield 'timestamped audit trail' => [new SignatureEnvelopeTimestamped($id, null, hash('sha256', 'tsr'))];
        yield 'timestamp failed' => [new SignatureEnvelopeTimestampFailed($id, null, 'timeout')];
        yield 'completed' => [new SignatureEnvelopeCompleted(
            signatureEnvelopeId: $id,
            completedAt: $now,
            auditTrail: new DocumentReference(sha256: hash('sha256', 'audit'), size: 20, filename: 'audit-trail.pdf', path: '/tmp/audit-trail.pdf'),
            auditTrailSeal: hash('sha256', 'seal'),
        )];
        yield 'cancelled' => [new SignatureEnvelopeCancelled($id, UserId::generate(), 1)];
        yield 'expired' => [new SignatureEnvelopeExpired($id, 0)];
    }
}
