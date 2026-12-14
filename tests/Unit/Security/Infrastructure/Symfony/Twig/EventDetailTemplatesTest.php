<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Symfony\Twig;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

class EventDetailTemplatesTest extends KernelTestCase
{
    private const string HTML = '<img src=x onerror=alert(1)>';
    private const string ESCAPED_HTML = '&lt;img src=x onerror=alert(1)&gt;';
    private const string ACCOUNT_ID = 'aaaaaaaa-0000-0000-0000-000000000001';

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function templates(): array
    {
        $signer = [
            'signatureEnvelopeId' => 'an-id',
            'signatureRequestId' => 'an-id',
            'signerPosition' => 1,
            'signerName' => self::HTML,
            'attemptsLeft' => 2,
            'maskedDestination' => self::HTML,
            'ip' => self::HTML,
            'signerIp' => self::HTML,
            'notificationChannel' => 'email',
        ];
        $now = new \DateTimeImmutable('2026-12-14 10:00:00');

        return [
            'actionPlanProposed' => ['assistant.actionPlanProposed', ['summary' => self::HTML, 'steps' => []]],
            'actionPlanStepExecuted' => ['assistant.actionPlanStepExecuted', ['position' => 1, 'tool' => self::HTML, 'summary' => 'ok']],
            'actionPlanStepFailed' => ['assistant.actionPlanStepFailed', ['position' => 1, 'tool' => self::HTML, 'error' => 'ko']],
            'actionPlanFailed' => ['assistant.actionPlanFailed', ['reason' => self::HTML, 'costUsd' => '0.1']],
            'announcementRegistered' => ['changelog.announcementRegistered', ['title' => self::HTML]],
            'announcementTranslated' => ['changelog.announcementTranslated', ['title' => self::HTML, 'locale' => ['value' => 'en']]],
            'announcementUpdated' => ['changelog.announcementUpdated', ['title' => self::HTML]],
            'folderRegistered' => ['library.folderRegistered', ['name' => self::HTML, 'parentId' => null]],
            'subfolderRegistered' => ['library.folderRegistered', ['name' => self::HTML, 'parentId' => 'an-id']],
            'folderRemoved' => ['library.folderRemoved', ['name' => self::HTML]],
            'folderRenamed' => ['library.folderRenamed', ['name' => self::HTML]],
            'mediaDetailsChanged' => ['library.mediaDetailsChanged', ['name' => self::HTML]],
            'mediaUploaded' => ['library.mediaUploaded', ['name' => self::HTML]],
            'systemBackupFailed' => ['library.systemBackupFailed', ['error' => self::HTML, 'filesCopied' => 1, 'filesFailed' => 1, 'failures' => []]],
            'notificationCreated' => ['notifications.notificationCreated', ['subject' => self::HTML, 'recipientId' => null, 'channel' => ['value' => 'email']]],
            'notificationDeliveryFailed' => ['notifications.notificationDeliveryFailed', ['reason' => self::HTML]],
            'accountNameChanged' => ['security.accountNameChanged', ['accountId' => self::ACCOUNT_ID, 'name' => self::HTML]],
            'accountRegistered' => ['security.accountRegistered', ['name' => self::HTML, 'active' => true]],
            'accountActivated' => ['security.accountStatusChanged', ['accountId' => new AccountId(self::ACCOUNT_ID), 'active' => true]],
            'accountDeactivated' => ['security.accountStatusChanged', ['accountId' => new AccountId(self::ACCOUNT_ID), 'active' => false]],
            'failureLoginAttempted' => ['security.failureLoginAttempted', ['username' => self::HTML]],
            'passwordRecoveryInitialized' => ['security.passwordRecoveryInitialized', ['payload' => ['username' => self::HTML]]],
            'userRegistered' => ['security.userRegistered', ['username' => self::HTML, 'accountId' => null]],
            'userRegistered with account' => ['security.userRegistered', ['username' => 'an@email.com', 'accountId' => new AccountId(self::ACCOUNT_ID)]],
            'emailLogBounced' => ['security.emailLogBounced', ['bouncedAt' => $now, 'reason' => self::HTML]],
            'emailLogDeferred' => ['security.emailLogDeferred', ['deferredAt' => $now, 'reason' => self::HTML]],
            'emailLogDropped' => ['security.emailLogDropped', ['droppedAt' => $now, 'reason' => self::HTML]],
            'emailLogRegistered' => ['security.emailLogRegistered', ['subject' => self::HTML, 'recipientEmail' => self::HTML, 'status' => ['value' => 'sent']]],
            'emailSended' => ['security.emailSended', ['subject' => self::HTML, 'recipient' => self::HTML]],
            'documentSigned' => ['security.documentSigned', ['payload' => ['signatureRequestId' => 'an-id', 'documentSignedFilename' => self::HTML, 'proofSignedAt' => 'a date']]],
            'signatureDocumentViewed' => ['security.signatureDocumentViewed', ['payload' => $signer]],
            'signatureEnvelopeOtpFailed' => ['security.signatureEnvelopeOtpFailed', ['payload' => $signer]],
            'signatureEnvelopeOtpRequested' => ['security.signatureEnvelopeOtpRequested', ['payload' => $signer]],
            'signatureEnvelopeOtpVerified' => ['security.signatureEnvelopeOtpVerified', ['payload' => $signer]],
            'signatureEnvelopeRegistered' => ['security.signatureEnvelopeRegistered', ['payload' => ['signatureEnvelopeId' => 'an-id', 'documentFilename' => self::HTML, 'signersCount' => 2]]],
            'signatureEnvelopeSignerNotified' => ['security.signatureEnvelopeSignerNotified', ['payload' => $signer]],
            'signatureEnvelopeSignerSigned' => ['security.signatureEnvelopeSignerSigned', ['payload' => $signer]],
            'signatureEnvelopeViewed' => ['security.signatureEnvelopeViewed', ['payload' => $signer]],
            'signatureOtpRequested' => ['security.signatureOtpRequested', ['payload' => $signer]],
            'signatureOtpVerified' => ['security.signatureOtpVerified', ['payload' => $signer]],
            'signatureRequestRegistered' => ['security.signatureRequestRegistered', ['payload' => $signer]],
            'exportationFailed' => ['shared.exportationFailed', ['exportationId' => 'an-id', 'errorMessage' => self::HTML]],
            'importationRegistered' => ['shared.importationRegistered', ['name' => self::HTML, 'type' => 'users', 'registeredBy' => null]],
        ];
    }

    /**
     * @dataProvider templates
     *
     * @param array<string, mixed> $event
     */
    public function testFreeTextIsShownAsText(string $template, array $event): void
    {
        $content = $this->render($template, $event);

        $this->assertStringNotContainsString('<img', $content);
        $this->assertStringContainsString(self::ESCAPED_HTML, $content);
    }

    public function testARemovedUserIsStillStruckThrough(): void
    {
        $content = $this->render('security.userLogged', ['userId' => new UserId('a-removed-user')]);

        $this->assertStringContainsString('<s>a-removed-user</s>', $content);
    }

    /** @param array<string, mixed> $event */
    private function render(string $template, array $event): string
    {
        $accounts = self::getContainer()->get(AccountRepository::class);
        $twig = self::getContainer()->get('twig');

        $this->assertInstanceOf(AccountRepository::class, $accounts);
        $this->assertInstanceOf(Environment::class, $twig);

        $accounts->add(AccountMother::fromNameAndId(self::HTML, self::ACCOUNT_ID));

        return $twig->render(sprintf('@security/admin/events/detail/%s.html.twig', $template), [
            'event' => $event,
            'element' => ['userId' => new UserId('an-actor')],
        ]);
    }
}
