<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Twig;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

class EmailTemplatesEscapingTest extends KernelTestCase
{
    private const string HTML = '<img src=x onerror=alert(1)>';
    private const string ESCAPED_HTML = '&lt;img src=x onerror=alert(1)&gt;';
    private const string ACCOUNT_ID = 'aaaaaaaa-0000-0000-0000-000000000001';

    /**
     * @return array<string, array{string, array<string, mixed>, int}>
     */
    public static function templates(): array
    {
        $accountId = new AccountId(self::ACCOUNT_ID);

        return [
            'signature request' => ['@security/public/sign/request.email.html.twig', ['signerName' => self::HTML, 'signingUrl' => 'https://localhost', 'expiresAt' => new \DateTimeImmutable()], 1],
            'signature completed' => ['@security/public/signing/completed.email.html.twig', ['signerName' => self::HTML, 'documentFilename' => self::HTML, 'documentsUrl' => 'https://localhost'], 2],
            'importation executed' => ['@data_exchange/notification/executed.email.html.twig', ['importation' => ['name' => self::HTML, 'type' => 'users', 'id' => 'an-id']], 1],
            'welcome email' => ['@security/users/welcome.email.html.twig', ['username' => self::HTML, 'account' => $accountId], 3],
            'welcome email without account' => ['@security/users/welcome.email.html.twig', ['username' => self::HTML, 'account' => null], 2],
            'welcome notification' => ['@security/users/welcome.notification.html.twig', ['username' => self::HTML, 'account' => $accountId], 2],
            'welcome notification without account' => ['@security/users/welcome.notification.html.twig', ['username' => self::HTML, 'account' => null], 1],
            'password recovery' => ['@security/password/recover-token.email.html.twig', ['username' => self::HTML, 'token' => 'a-token'], 1],
        ];
    }

    /**
     * @dataProvider templates
     *
     * @param array<string, mixed> $params
     */
    public function testFreeTextIsShownAsText(string $template, array $params, int $occurrences): void
    {
        $accounts = self::getContainer()->get(AccountRepository::class);
        $twig = self::getContainer()->get('twig');

        $this->assertInstanceOf(AccountRepository::class, $accounts);
        $this->assertInstanceOf(Environment::class, $twig);

        $accounts->add(AccountMother::fromNameAndId(self::HTML, self::ACCOUNT_ID));

        $content = $twig->render($template, $params);

        $this->assertStringNotContainsString('<img src=x', $content);
        $this->assertStringNotContainsString('<img src="x"', $content);
        $this->assertSame($occurrences, substr_count($content, self::ESCAPED_HTML));
    }
}
