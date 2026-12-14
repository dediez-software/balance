<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeEvidenceType;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeSignerStatus;
use App\Security\Domain\Model\SignatureEnvelope\InvalidSignersException;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCancelled;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeCompleted;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeExpired;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeNotActiveException;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRegistered;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerNotified;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerSigned;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeStatus;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeViewed;
use App\Security\Domain\Model\SignatureEnvelope\SignerAlreadySignedException;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\SignatureTokenInvalidException;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Domain\Model\Locale\Locale;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class SignatureEnvelopeTest extends TestCase
{
    private const string SECRET = SignatureEnvelopeMother::APP_SECRET;

    private SpyDomainEventSubscriber $spy;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
        $this->spy = new SpyDomainEventSubscriber();
    }

    public function testRegisterWithThreeSignersNotifiesOnlyTheFirst(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);

        $this->assertSame(SignatureEnvelopeStatus::Pending, $envelope->status());
        $this->assertSame(3, $envelope->signersCount());

        $signers = $envelope->signers();
        $this->assertSame(EnvelopeSignerStatus::Pending, $signers[0]->status());
        $this->assertNotNull($signers[0]->tokenHash());
        $this->assertSame(EnvelopeSignerStatus::Waiting, $signers[1]->status());
        $this->assertNull($signers[1]->tokenHash());
        $this->assertSame(EnvelopeSignerStatus::Waiting, $signers[2]->status());
        $this->assertSame([1, 2, 3], array_map(static fn($signer): int => $signer->position(), $signers));

        $events = $this->spy->events();
        $this->assertCount(2, $events);
        $this->assertInstanceOf(SignatureEnvelopeRegistered::class, $events[0]);
        $this->assertInstanceOf(SignatureEnvelopeSignerNotified::class, $events[1]);
        $this->assertSame(1, $events[1]->signerPosition());

        $this->assertSame(
            [EnvelopeEvidenceType::Registered, EnvelopeEvidenceType::LinkSent],
            array_map(static fn($evidence): EnvelopeEvidenceType => $evidence->type(), $envelope->evidences()),
        );
    }

    public function testRegisterWithoutSignersThrows(): void
    {
        $this->expectException(InvalidSignersException::class);

        $this->register([]);
    }

    public function testRegisterWithTooManySignersThrows(): void
    {
        $this->expectException(InvalidSignersException::class);

        $this->register(SignatureEnvelopeMother::signers(SignatureEnvelope::MAX_SIGNERS + 1));
    }

    public function testRegisterWithDuplicatedContactThrows(): void
    {
        $this->expectException(InvalidSignersException::class);

        $this->register([
            new Signer(name: 'Ana', locale: Locale::Spanish, email: 'same@example.com'),
            new Signer(name: 'Luis', locale: Locale::Spanish, email: 'Same@example.com'),
        ]);
    }

    public function testRegisterWithSamePhoneOnSmsThrows(): void
    {
        $this->expectException(InvalidSignersException::class);

        $this->register([
            new Signer(name: 'Ana', locale: Locale::Spanish, phone: '+34600000000', notificationChannel: NotificationChannel::Sms),
            new Signer(name: 'Luis', locale: Locale::Spanish, phone: '+34600000000', notificationChannel: NotificationChannel::Whatsapp),
        ]);
    }

    public function testRecordViewMovesFromPendingToViewedAndDoesNotRegress(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        $tokenHash = $this->currentTokenHash($envelope);

        $envelope->recordView($tokenHash, SignatureEnvelopeMother::context());

        $this->assertSame(SignatureEnvelopeStatus::Viewed, $envelope->status());
        $this->assertSame(EnvelopeSignerStatus::Viewed, $envelope->signerAt(1)?->status());
        $this->assertInstanceOf(SignatureEnvelopeViewed::class, $this->spy->lastEvent());

        $envelope->recordView($tokenHash, SignatureEnvelopeMother::context());

        $this->assertSame(SignatureEnvelopeStatus::Viewed, $envelope->status());
    }

    public function testSigningTheFirstOfThreeNotifiesTheSecond(): void
    {
        $envelope = SignatureEnvelopeMother::registered(3);
        $previousExpiresAt = $envelope->expiresAt();

        usleep(1000);
        SignatureEnvelopeMother::signCurrent($envelope);

        $this->assertSame(SignatureEnvelopeStatus::PartiallySigned, $envelope->status());
        $this->assertSame(EnvelopeSignerStatus::Signed, $envelope->signerAt(1)?->status());
        $this->assertNotNull($envelope->signerAt(1)->seal());
        $this->assertSame(EnvelopeSignerStatus::Pending, $envelope->signerAt(2)?->status());
        $this->assertNotNull($envelope->signerAt(2)->tokenHash());
        $this->assertSame(EnvelopeSignerStatus::Waiting, $envelope->signerAt(3)?->status());
        $this->assertSame(2, $envelope->currentSigner()?->position());
        $this->assertGreaterThan($previousExpiresAt, $envelope->expiresAt());

        $events = $this->spy->events();
        $this->assertInstanceOf(SignatureEnvelopeSignerSigned::class, $events[2]);
        $this->assertInstanceOf(SignatureEnvelopeSignerNotified::class, $events[3]);
        $this->assertSame(2, $events[3]->signerPosition());
    }

    public function testSigningTheLastKeepsPartiallySignedUntilComplete(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);

        SignatureEnvelopeMother::signAll($envelope);

        $this->assertTrue($envelope->allSigned());
        $this->assertSame(SignatureEnvelopeStatus::PartiallySigned, $envelope->status());
        $this->assertNull($envelope->currentSigner());

        SignatureEnvelopeMother::complete($envelope);

        $this->assertSame(SignatureEnvelopeStatus::Signed, $envelope->status());
        $this->assertNotNull($envelope->auditTrailSeal());
        $this->assertNotNull($envelope->completedAt());
        $this->assertInstanceOf(SignatureEnvelopeCompleted::class, $this->spy->lastEvent());
    }

    public function testSingleSignerGoesFromPendingToSigned(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $this->assertSame(SignatureEnvelopeStatus::Pending, $envelope->status());

        SignatureEnvelopeMother::signCurrent($envelope);
        $this->assertSame(SignatureEnvelopeStatus::PartiallySigned, $envelope->status());

        SignatureEnvelopeMother::complete($envelope);
        $this->assertSame(SignatureEnvelopeStatus::Signed, $envelope->status());
    }

    public function testSigningKeepsTheAcceptedText(): void
    {
        $envelope = SignatureEnvelopeMother::withFirstSigned(1);
        $signer = $envelope->signerAt(1);

        $this->assertSame(SignatureEnvelopeMother::acceptanceText()->text(), $signer?->acceptanceText());
        $this->assertSame(Locale::Spanish, $signer->acceptanceLocale());
        $this->assertSame(SignatureEnvelopeMother::acceptanceText()->sha256(), $signer->acceptanceTextSha256());
    }

    public function testASignaturePreviousToTheAcceptedTextKeepsItsSealValid(): void
    {
        $envelope = SignatureEnvelopeMother::withFirstSignedWithoutAcceptanceText();
        $signer = $envelope->signerAt(1);

        $this->assertTrue($signer?->isSigned());
        $this->assertNull($signer->acceptanceText());
        $this->assertNull($signer->acceptanceLocale());
        $this->assertNotNull($signer->acceptanceTextSha256());
        $this->assertSame([1 => true], $envelope->verifySeals(self::SECRET));
    }

    public function testTokenOfWaitingTurnIsInvalid(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);

        $this->expectException(SignatureTokenInvalidException::class);

        $envelope->recordView(Token::hashFor('unknown-token', self::SECRET), SignatureEnvelopeMother::context());
    }

    public function testUsedTokenThrowsAlreadySigned(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        $firstTokenHash = $this->currentTokenHash($envelope);

        SignatureEnvelopeMother::signCurrent($envelope);

        $this->expectException(SignerAlreadySignedException::class);

        $envelope->sign($firstTokenHash, SignatureEnvelopeMother::context(), SignatureEnvelopeMother::acceptanceText(), new \DateTimeImmutable(), self::SECRET, Token::generate(self::SECRET));
    }

    public function testSigningACancelledEnvelopeThrows(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $envelope->cancel(UserId::generate());

        $this->expectException(SignatureEnvelopeNotActiveException::class);

        SignatureEnvelopeMother::signCurrent($envelope);
    }

    public function testSigningAnExpiredEnvelopeThrows(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $envelope->expire();

        $this->expectException(SignatureEnvelopeNotActiveException::class);

        SignatureEnvelopeMother::signCurrent($envelope);
    }

    public function testSigningWithoutNextTokenWhenTurnsRemainThrows(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);

        $this->expectException(\LogicException::class);

        $envelope->sign($this->currentTokenHash($envelope), SignatureEnvelopeMother::context(), SignatureEnvelopeMother::acceptanceText(), new \DateTimeImmutable(), self::SECRET);
    }

    public function testCompleteWithoutAllSignaturesThrows(): void
    {
        $envelope = SignatureEnvelopeMother::withFirstSigned(2);

        $this->expectException(\LogicException::class);

        SignatureEnvelopeMother::complete($envelope);
    }

    public function testCancelPendingEnvelope(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        $userId = UserId::generate();

        $envelope->cancel($userId);

        $this->assertSame(SignatureEnvelopeStatus::Cancelled, $envelope->status());
        $this->assertTrue($envelope->isCancelled());
        $this->assertEquals($userId, $envelope->cancelledBy());
        $this->assertNotNull($envelope->cancelledAt());
        $this->assertInstanceOf(SignatureEnvelopeCancelled::class, $this->spy->lastEvent());
    }

    public function testCancelViewedEnvelope(): void
    {
        $envelope = SignatureEnvelopeMother::registered(2);
        $envelope->recordView($this->currentTokenHash($envelope), SignatureEnvelopeMother::context());

        $envelope->cancel(UserId::generate());

        $this->assertSame(SignatureEnvelopeStatus::Cancelled, $envelope->status());
    }

    public function testCancelPartiallySignedEnvelope(): void
    {
        $envelope = SignatureEnvelopeMother::withFirstSigned(2);

        $envelope->cancel(UserId::generate());

        $this->assertSame(SignatureEnvelopeStatus::Cancelled, $envelope->status());
    }

    public function testCancelSignedEnvelopeThrows(): void
    {
        $envelope = SignatureEnvelopeMother::completed(1);

        $this->expectException(SignatureEnvelopeNotActiveException::class);

        $envelope->cancel(UserId::generate());
    }

    public function testCancelExpiredEnvelopeThrows(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $envelope->expire();

        $this->expectException(SignatureEnvelopeNotActiveException::class);

        $envelope->cancel(UserId::generate());
    }

    public function testCancelCancelledEnvelopeThrows(): void
    {
        $envelope = SignatureEnvelopeMother::registered(1);
        $envelope->cancel(UserId::generate());

        $this->expectException(SignatureEnvelopeNotActiveException::class);

        $envelope->cancel(UserId::generate());
    }

    public function testExpireOnlyAffectsActiveEnvelopes(): void
    {
        $active = SignatureEnvelopeMother::withFirstSigned(2);
        $active->expire();

        $this->assertSame(SignatureEnvelopeStatus::Expired, $active->status());
        $this->assertInstanceOf(SignatureEnvelopeExpired::class, $this->spy->lastEvent());

        $signed = SignatureEnvelopeMother::completed(1);
        $eventsBefore = count($this->spy->events());
        $signed->expire();

        $this->assertSame(SignatureEnvelopeStatus::Signed, $signed->status());
        $this->assertCount($eventsBefore, $this->spy->events());

        $cancelled = SignatureEnvelopeMother::registered(1);
        $cancelled->cancel(UserId::generate());
        $cancelled->expire();

        $this->assertSame(SignatureEnvelopeStatus::Cancelled, $cancelled->status());
    }

    /** @param list<Signer> $signers */
    private function register(array $signers): void
    {
        $envelope = new SignatureEnvelope(SignatureEnvelopeId::generate());
        $envelope->register(
            token: Token::generate(self::SECRET),
            documentToSign: new DocumentReference(sha256: hash('sha256', 'doc'), size: 3, filename: 'doc.pdf', path: '/tmp/doc.pdf'),
            signers: $signers,
            accountId: AccountId::generate(),
            otpRequired: true,
            requestedBy: UserId::generate(),
        );
    }

    private function currentTokenHash(SignatureEnvelope $envelope): string
    {
        return Token::hashFor(SignatureEnvelopeMother::tokenFor($envelope), self::SECRET);
    }
}
