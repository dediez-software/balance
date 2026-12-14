<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\SignatureEnvelope;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeSignerSigned;
use App\Security\Domain\Model\SignatureEnvelope\SigningContext;
use App\Security\Domain\Model\SignatureRequest\AcceptanceText;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Model\Locale\Locale;

class SignatureEnvelopeMother
{
    public const string APP_SECRET = 'test-app-secret';

    /** @var array<string, string> */
    private static array $currentTokens = [];

    /** @var array<string, array<int, string>> */
    private static array $downloadTokens = [];

    public static function registered(int $signers = 1): SignatureEnvelope
    {
        return self::from(id: (string) SignatureEnvelopeId::generate(), signers: $signers);
    }

    public static function fromIdAccountAndSigners(string $id, string $accountId, int $signers): SignatureEnvelope
    {
        return self::from(id: $id, accountId: $accountId, signers: $signers);
    }

    public static function withFirstSigned(int $signers): SignatureEnvelope
    {
        $envelope = self::registered($signers);

        self::signCurrent($envelope);

        return $envelope;
    }

    public static function completed(int $signers): SignatureEnvelope
    {
        $envelope = self::registered($signers);

        self::signAll($envelope);
        self::complete($envelope);

        return $envelope;
    }

    public static function withFirstSignedWithoutAcceptanceText(?DocumentReference $documentToSign = null): SignatureEnvelope
    {
        $id = (string) SignatureEnvelopeId::generate();
        $signed = self::from(id: $id, documentToSign: $documentToSign);
        self::signCurrent($signed);

        $envelope = self::from(id: $id, documentToSign: $documentToSign);

        foreach ($signed->recordedEvents() as $event) {
            if (!$event instanceof SignatureEnvelopeSignerSigned) {
                continue;
            }

            $payload = $event->payload();
            unset($payload['acceptanceText'], $payload['acceptanceLocale']);

            $envelope->applySignatureEnvelopeSignerSigned(
                SignatureEnvelopeSignerSigned::rebuildFromPayload($event->id(), $event->occurredOn(), $payload),
            );
        }

        return $envelope;
    }

    public static function random(): SignatureEnvelope
    {
        return self::from(
            id: (string) SignatureEnvelopeId::generate(),
            accountId: 'account-' . random_int(100, 999),
            signers: random_int(1, 3),
        );
    }

    public static function from(
        string $id,
        string $accountId = 'account-id-test',
        int $signers = 1,
        ?string $tokenPlainValue = null,
        string $appSecret = self::APP_SECRET,
        ?DocumentReference $documentToSign = null,
        bool $otpRequired = true,
        ?NotificationChannel $channel = null,
        ?string $requestedBy = null,
    ): SignatureEnvelope {
        $envelope = new SignatureEnvelope(id: new SignatureEnvelopeId($id));
        $token = self::token($tokenPlainValue, $appSecret);

        $envelope->register(
            token: $token,
            documentToSign: $documentToSign ?? new DocumentReference(
                sha256: hash('sha256', 'test-document-content'),
                size: 1024,
                filename: 'test.pdf',
                path: '/tmp/test.pdf',
            ),
            signers: self::signers($signers, $channel ?? NotificationChannel::Email),
            accountId: new AccountId($accountId),
            otpRequired: $otpRequired,
            requestedBy: new UserId($requestedBy ?? (string) UserId::generate()),
        );

        self::$currentTokens[(string) $envelope->id()] = $token->plainValue();

        return $envelope;
    }

    /** @return list<Signer> */
    public static function signers(int $count, NotificationChannel $channel = NotificationChannel::Email): array
    {
        $signers = [];

        for ($position = 1; $position <= $count; ++$position) {
            $signers[] = new Signer(
                name: 'Signer ' . $position,
                locale: Locale::Spanish,
                email: 'signer' . $position . '@example.com',
                phone: '+3460000000' . $position,
                notificationChannel: $channel,
            );
        }

        return $signers;
    }

    public static function signCurrent(
        SignatureEnvelope $envelope,
        string $appSecret = self::APP_SECRET,
        ?string $nextTokenPlainValue = null,
    ): void {
        $current = $envelope->currentSigner();

        if (null === $current) {
            return;
        }

        $nextToken = null !== $envelope->signerAt($current->position() + 1) ? self::token($nextTokenPlainValue, $appSecret) : null;

        $envelope->sign(
            tokenHash: Token::hashFor(self::tokenFor($envelope), $appSecret),
            context: self::context(),
            acceptanceText: self::acceptanceText(),
            signedAt: new \DateTimeImmutable('NOW'),
            appSecret: $appSecret,
            nextToken: $nextToken,
        );

        if (null !== $nextToken) {
            self::$currentTokens[(string) $envelope->id()] = $nextToken->plainValue();
        }
    }

    public static function signAll(SignatureEnvelope $envelope, string $appSecret = self::APP_SECRET): void
    {
        while (null !== $envelope->currentSigner()) {
            self::signCurrent($envelope, $appSecret);
        }
    }

    /** @param array<int, string> $downloadTokenPlainValues */
    public static function complete(
        SignatureEnvelope $envelope,
        string $appSecret = self::APP_SECRET,
        array $downloadTokenPlainValues = [],
        ?DocumentReference $auditTrail = null,
    ): void {
        $tokens = [];

        foreach ($envelope->signers() as $signer) {
            $tokens[$signer->position()] = self::token($downloadTokenPlainValues[$signer->position()] ?? null, $appSecret);
            self::$downloadTokens[(string) $envelope->id()][$signer->position()] = $tokens[$signer->position()]->plainValue();
        }

        $envelope->complete(
            auditTrail: $auditTrail ?? new DocumentReference(
                sha256: hash('sha256', 'audit-trail-content'),
                size: 2048,
                filename: 'audit-trail.pdf',
                path: '/tmp/audit-trail.pdf',
            ),
            downloadTokens: $tokens,
            appSecret: $appSecret,
        );
    }

    public static function tokenFor(SignatureEnvelope $envelope): string
    {
        return self::$currentTokens[(string) $envelope->id()] ?? '';
    }

    public static function downloadTokenFor(SignatureEnvelope $envelope, int $position): string
    {
        return self::$downloadTokens[(string) $envelope->id()][$position] ?? '';
    }

    public static function token(?string $plainValue = null, string $appSecret = self::APP_SECRET): Token
    {
        if (null === $plainValue) {
            return Token::generate($appSecret);
        }

        return new Token(hash: Token::hashFor($plainValue, $appSecret), plainValue: $plainValue);
    }

    public static function acceptanceText(): AcceptanceText
    {
        return new AcceptanceText('He leído y acepto el contenido del documento.', Locale::Spanish);
    }

    public static function context(): SigningContext
    {
        return new SigningContext('127.0.0.1', 'TestAgent/1.0', 'es-ES');
    }
}
