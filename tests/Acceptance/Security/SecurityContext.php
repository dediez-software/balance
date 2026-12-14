<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Security;

use App\Library\Domain\Model\Folder\FolderId;
use App\Library\Domain\Model\Folder\FolderRegistered;
use App\Security\Application\EmailLog\Purge\PurgeEmailLogsRequest;
use App\Security\Application\EmailLog\Purge\PurgeEmailLogsService;
use App\Security\Application\User\ChangePassword\ChangePasswordRequest;
use App\Security\Application\User\ChangePassword\ChangePasswordService;
use App\Security\Domain\Model\Account\AccountFeature;
use App\Security\Domain\Model\Account\AccountFeatures;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountReportPermissions;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\ApiToken\ApiTokenId;
use App\Security\Domain\Model\ApiToken\ApiTokenRepository;
use App\Security\Domain\Model\ApiToken\ApiTokenSecret;
use App\Security\Domain\Model\Branding\Branding;
use App\Security\Domain\Model\Branding\BrandingId;
use App\Security\Domain\Model\Branding\BrandingRepository;
use App\Security\Domain\Model\Branding\FontFamilyName;
use App\Security\Domain\Model\Branding\HexColor;
use App\Security\Domain\Model\Branding\PdfFontFamily;
use App\Security\Domain\Model\EmailLog\EmailLogFilter;
use App\Security\Domain\Model\EmailLog\EmailLogId;
use App\Security\Domain\Model\EmailLog\EmailLogRepository;
use App\Security\Domain\Model\EmailLog\EmailLogStatus;
use App\Security\Domain\Model\RecordedEvent\RecordedEventFilter;
use App\Security\Domain\Model\RecordedEvent\RecordedEventRepository;
use App\Security\Domain\Model\SignatureEnvelope\EnvelopeFileStorage;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelope;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeId;
use App\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeRepository;
use App\Security\Domain\Model\SignatureRequest\DocumentReference;
use App\Security\Domain\Model\SignatureRequest\NotificationChannel;
use App\Security\Domain\Model\SignatureRequest\OtpChallenge;
use App\Security\Domain\Model\SignatureRequest\SignatureFileStorage;
use App\Security\Domain\Model\SignatureRequest\SignatureProof;
use App\Security\Domain\Model\SignatureRequest\SignatureRequest;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestId;
use App\Security\Domain\Model\SignatureRequest\SignatureRequestRepository;
use App\Security\Domain\Model\SignatureRequest\Signer;
use App\Security\Domain\Model\SignatureRequest\Token;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\TwoFactorMethod;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Security\Domain\Model\User\UserRegistered;
use App\Security\Domain\Model\User\UserRepository;
use App\Security\Infrastructure\Integration\AccountSynchronizedHandler;
use App\Security\Infrastructure\Integration\UserSynchronizedHandler;
use App\Security\Infrastructure\Sso\Bioscore\InMemory\InMemoryBioscoreClient;
use App\Security\Infrastructure\Sso\Bioscore\InMemory\InMemoryBioscoreJwtDecoder;
use App\Security\Infrastructure\Sso\InMemory\InMemorySsoProvider;
use App\Security\Infrastructure\Sso\SsoProviderRegistry;
use App\Security\Infrastructure\Symfony\Event\UserLogged;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\InMemoryTotpAuthenticator;
use App\Security\Infrastructure\Symfony\Security\TwoFactor\InMemoryTwoFactorPolicy;
use App\Security\Infrastructure\Timestamp\InMemoryTimestampAuthority;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Application\Integration\IntegrationEventHandler;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Domain\Model\Locale\Locale;
use App\Shared\Infrastructure\Integration\InMemoryAccountSynchronizationSettings;
use App\Shared\Infrastructure\Integration\IntegrationContext;
use App\Shared\Infrastructure\Symfony\Event\EmailListener;
use App\Tests\Acceptance\Shared\AcceptanceClient;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\ApiToken\ApiTokenMother;
use App\Tests\Unit\Security\Domain\Model\EmailLog\EmailLogMother;
use App\Tests\Unit\Security\Domain\Model\RecordedEvent\RecordedEventMother;
use App\Tests\Unit\Security\Domain\Model\SignatureEnvelope\SignatureEnvelopeMother;
use App\Tests\Unit\Security\Domain\Model\SignatureRequest\SignatureRequestMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Infrastructure\Integration\ReceivedIntegrationEventMother;
use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\AfterScenarioScope;
use Behat\Hook\AfterScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;

use function PHPUnit\Framework\assertNotEmpty;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Mime\Email;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class SecurityContext implements Context
{
    private AcceptanceClient $client;

    private string $lastOtpCode = '';

    public function __construct(
        KernelBrowser $kernelBrowser,
    ) {
        $this->client = AcceptanceClient::instance($kernelBrowser);
    }

    #[AfterScenario]
    public function after(AfterScenarioScope $scope): void
    {
        $this->client->reset();

        foreach ($this->getSsoProviderRegistry()->all() as $provider) {
            if ($provider instanceof InMemorySsoProvider) {
                $provider->reset();
            }
        }

        $this->getBioscoreClient()->reset();
        $this->getBioscoreJwtDecoder()->reset();

        $this->getTwoFactorPolicy()->reset();

        $this->getSynchronizationSettings()->reset();
    }

    private function getUserRepository(): UserRepository
    {
        return $this->client->getContainer()->get(UserRepository::class);
    }

    private function getAccountRepository(): AccountRepository
    {
        return $this->client->getContainer()->get(AccountRepository::class);
    }

    private function getBrandingRepository(): BrandingRepository
    {
        return $this->client->getContainer()->get(BrandingRepository::class);
    }

    private function getSignatureRequestRepository(): SignatureRequestRepository
    {
        return $this->client->getContainer()->get(SignatureRequestRepository::class);
    }

    private function getSignatureEnvelopeRepository(): SignatureEnvelopeRepository
    {
        return $this->client->getContainer()->get(SignatureEnvelopeRepository::class);
    }

    private function getRecordedEventRepository(): RecordedEventRepository
    {
        return $this->client->getContainer()->get(RecordedEventRepository::class);
    }

    private function getApiTokenRepository(): ApiTokenRepository
    {
        return $this->client->getContainer()->get(ApiTokenRepository::class);
    }

    private function getUserByUsername(string $username): User
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user);

        return $user;
    }

    private function getEmailLogRepository(): EmailLogRepository
    {
        return $this->client->getContainer()->get(EmailLogRepository::class);
    }

    private function getSsoProviderRegistry(): SsoProviderRegistry
    {
        $registry = $this->client->getContainer()->get(SsoProviderRegistry::class);

        Assert::assertInstanceOf(SsoProviderRegistry::class, $registry);

        return $registry;
    }

    private function getInMemorySsoProvider(string $key): InMemorySsoProvider
    {
        $provider = $this->getSsoProviderRegistry()->get($key);

        Assert::assertInstanceOf(InMemorySsoProvider::class, $provider);

        return $provider;
    }

    private function getBioscoreClient(): InMemoryBioscoreClient
    {
        return $this->client->getContainer()->get(InMemoryBioscoreClient::class);
    }

    private function getBioscoreJwtDecoder(): InMemoryBioscoreJwtDecoder
    {
        return $this->client->getContainer()->get(InMemoryBioscoreJwtDecoder::class);
    }

    private function getTwoFactorPolicy(): InMemoryTwoFactorPolicy
    {
        $policy = $this->client->getContainer()->get(InMemoryTwoFactorPolicy::class);

        Assert::assertInstanceOf(InMemoryTwoFactorPolicy::class, $policy);

        return $policy;
    }

    private function getSynchronizationSettings(): InMemoryAccountSynchronizationSettings
    {
        $settings = $this->client->getContainer()->get(InMemoryAccountSynchronizationSettings::class);

        Assert::assertInstanceOf(InMemoryAccountSynchronizationSettings::class, $settings);

        return $settings;
    }

    private function currentCrawler(): Crawler
    {
        return new Crawler((string) $this->client->getResponse()->getContent(), $this->client->getRequest()->getUri());
    }

    private function twoFactorForm(string $action): Form
    {
        $button = $this->currentCrawler()->filterXPath(sprintf('//form[.//input[@name="action" and @value="%s"]]//button', $action));

        Assert::assertGreaterThan(0, $button->count(), sprintf('No se encontró el formulario "%s" del segundo factor', $action));

        return $button->first()->form();
    }

    private function submitTwoFactorCode(string $code): void
    {
        $form = $this->twoFactorForm('verify');
        $form['code'] = $code;

        $this->client->submit($form);
    }

    #[Given('two factor authentication is required')]
    public function twoFactorAuthenticationIsRequired(): void
    {
        $this->getTwoFactorPolicy()->require();
    }

    #[Given('two factor authentication is optional')]
    public function twoFactorAuthenticationIsOptional(): void
    {
        $this->getTwoFactorPolicy()->makeOptional();
    }

    #[Given('two factor authentication for SSO is enabled')]
    public function twoFactorAuthenticationForSsoIsEnabled(): void
    {
        $this->getTwoFactorPolicy()->enableSso();
    }

    #[Given('user :username with two factor method :method exists')]
    public function userWithTwoFactorMethodExists(string $username, string $method): void
    {
        $this->getUserRepository()->add(UserMother::withTwoFactorMethod($username, TwoFactorMethod::from($method), InMemoryTotpAuthenticator::SECRET));
    }

    #[Given('user :username with an unreadable authenticator secret exists')]
    public function userWithAnUnreadableAuthenticatorSecretExists(string $username): void
    {
        $this->getUserRepository()->add(UserMother::withTwoFactorMethod($username, TwoFactorMethod::Totp, InMemoryTotpAuthenticator::UNREADABLE_SECRET));
    }

    #[Given('user :username with id :id and two factor method :method exists')]
    public function userWithIdAndTwoFactorMethodExists(string $username, string $id, string $method): void
    {
        $this->addUserWithTwoFactorMethod($username, new UserId($id), null, TwoFactorMethod::from($method));
    }

    #[Given('user :username with id :id of account :account with two factor method :method exists')]
    public function userWithIdOfAccountWithTwoFactorMethodExists(string $username, string $id, string $account, string $method): void
    {
        $this->addUserWithTwoFactorMethod($username, new UserId($id), new AccountId($account), TwoFactorMethod::from($method));
    }

    #[Given('user :username with role :role and two factor method :method exists')]
    public function userWithRoleAndTwoFactorMethodExists(string $username, string $role, string $method): void
    {
        $this->addUserWithTwoFactorMethod($username, UserId::generate(), null, TwoFactorMethod::from($method), Role::from($role));
    }

    #[Given('user :username with role :role, id :id and two factor method :method exists')]
    public function userWithRoleIdAndTwoFactorMethodExists(string $username, string $role, string $id, string $method): void
    {
        $this->addUserWithTwoFactorMethod($username, new UserId($id), null, TwoFactorMethod::from($method), Role::from($role));
    }

    #[Given('user :username with role :role, id :id of account :account and two factor method :method exists')]
    public function userWithRoleIdOfAccountAndTwoFactorMethodExists(string $username, string $role, string $id, string $account, string $method): void
    {
        $this->addUserWithTwoFactorMethod($username, new UserId($id), new AccountId($account), TwoFactorMethod::from($method), Role::from($role));
    }

    private function addUserWithTwoFactorMethod(string $username, UserId $userId, ?AccountId $accountId, TwoFactorMethod $method, Role $role = Role::User): void
    {
        $user = UserMother::from(
            userId: $userId,
            username: $username,
            role: $role,
            accountId: $accountId,
            twoFactorMethod: $method,
            totpSecret: TwoFactorMethod::Totp === $method ? InMemoryTotpAuthenticator::SECRET : null,
        );

        $this->getUserRepository()->add($user);
    }

    #[When('I sign in with :username and :password')]
    public function iSignInWith(string $username, string $password, bool $rememberMe = false): void
    {
        $this->client->request('GET', '/es/login');

        $form = $this->currentCrawler()->filter('input[name="_csrf_token"]')->closest('form')?->form();

        Assert::assertInstanceOf(Form::class, $form);

        $form['_username'] = $username;
        $form['_password'] = $password;

        if ($rememberMe) {
            $form['_remember_me'] = 'on';
        }

        $this->client->submit($form);
    }

    #[When('I sign in with :username and :password remembering me')]
    public function iSignInWithRememberingMe(string $username, string $password): void
    {
        $this->iSignInWith($username, $password, true);
    }

    #[Given('the password of :username is changed to :password')]
    public function thePasswordOfIsChangedTo(string $username, string $password): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user);

        $this->client->getContainer()->get(ChangePasswordService::class)(
            new ChangePasswordRequest(userId: $user->id(), password: $password),
            $user,
        );
    }

    #[When('my session expires')]
    public function mySessionExpires(): void
    {
        $this->client->clearCookiesExcept('REMEMBERME');
    }

    #[When('I submit the two factor code from the last email')]
    public function iSubmitTheTwoFactorCodeFromTheLastEmail(): void
    {
        $emailListener = $this->client->getContainer()->get(EmailListener::class);

        Assert::assertInstanceOf(EmailListener::class, $emailListener);

        $messages = $emailListener->getMessages();

        Assert::assertNotEmpty($messages, 'No se ha enviado ningún email');

        $lastMessage = $messages[count($messages) - 1];

        Assert::assertInstanceOf(Email::class, $lastMessage);

        $body = (string) ($lastMessage->getHtmlBody() ?? $lastMessage->getTextBody());

        if (1 !== preg_match('/(?<![#\w])(\d{6})(?!\w)/', $body, $matches)) {
            Assert::fail('El email no contiene un código de 6 dígitos');
        }

        $this->submitTwoFactorCode($matches[1]);
    }

    #[When('I submit the valid authenticator code')]
    public function iSubmitTheValidAuthenticatorCode(): void
    {
        $this->submitTwoFactorCode(InMemoryTotpAuthenticator::VALID_CODE);
    }

    #[When('I submit a wrong two factor code')]
    public function iSubmitAWrongTwoFactorCode(): void
    {
        $this->submitTwoFactorCode('000000');
    }

    #[When('I submit a two factor code with an invalid csrf token')]
    public function iSubmitATwoFactorCodeWithAnInvalidCsrfToken(): void
    {
        $form = $this->twoFactorForm('verify');
        $form['code'] = '000000';
        $form['_token'] = 'invalid';

        $this->client->submit($form);
    }

    #[When('I resend the two factor code')]
    public function iResendTheTwoFactorCode(): void
    {
        $this->client->submit($this->twoFactorForm('resend'));
    }

    #[Then('going to :path redirects to :target')]
    public function goingToRedirectsTo(string $path, string $target): void
    {
        $this->client->catchExceptions(true);

        try {
            $this->client->request('GET', $path);
        } finally {
            $this->client->catchExceptions(false);
        }

        $response = $this->client->getResponse();

        Assert::assertTrue($response->isRedirect(), sprintf('La respuesta a "%s" no es una redirección (%d)', $path, $response->getStatusCode()));
        Assert::assertEquals($this->client->resolvePath($target), parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    #[Then('user :username does not exist')]
    public function userDoesNotExist(string $username): void
    {
        Assert::assertNull($this->getUserRepository()->findByUsername($username));
    }

    #[Then('going to :path with csrf token :tokenId redirects to :target')]
    public function goingToWithCsrfTokenRedirectsTo(string $path, string $tokenId, string $target): void
    {
        $token = $this->client->csrfToken($tokenId);
        $separator = str_contains($path, '?') ? '&' : '?';

        $this->client->catchExceptions(true);

        try {
            $this->client->request('GET', $path . $separator . '_token=' . urlencode($token), ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        } finally {
            $this->client->catchExceptions(false);
        }

        $response = $this->client->getResponse();

        Assert::assertTrue($response->isRedirect(), sprintf('La respuesta a "%s" no es una redirección (%d)', $path, $response->getStatusCode()));
        Assert::assertEquals($this->client->resolvePath($target), parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    #[Then('the redirection does not contain :text')]
    public function theRedirectionDoesNotContain(string $text): void
    {
        $response = $this->client->getResponse();

        Assert::assertTrue($response->isRedirect(), sprintf('La respuesta no es una redirección (%d)', $response->getStatusCode()));
        Assert::assertStringNotContainsString($text, (string) $response->headers->get('Location'));
    }

    #[Then('user :username has two factor method :method')]
    public function userHasTwoFactorMethod(string $username, string $method): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user);
        Assert::assertEquals(TwoFactorMethod::from($method), $user->twoFactorMethod());
    }

    #[Then('user :username has no two factor method')]
    public function userHasNoTwoFactorMethod(string $username): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user);
        Assert::assertNull($user->twoFactorMethod());
    }

    #[Then('the response has a remember me cookie')]
    public function theResponseHasARememberMeCookie(): void
    {
        Assert::assertTrue($this->responseHasRememberMeCookie(), 'La respuesta no emite la cookie REMEMBERME');
    }

    #[Then('the response has no remember me cookie')]
    public function theResponseHasNoRememberMeCookie(): void
    {
        Assert::assertFalse($this->responseHasRememberMeCookie(), 'La respuesta emite la cookie REMEMBERME');
    }

    private function responseHasRememberMeCookie(): bool
    {
        foreach ($this->client->getResponse()->headers->getCookies() as $cookie) {
            if ('REMEMBERME' === $cookie->getName() && !$cookie->isCleared() && '' !== (string) $cookie->getValue()) {
                return true;
            }
        }

        return false;
    }

    #[Given('user :username with role :role exists')]
    public function userWithRoleExists(string $username, string $role): void
    {
        assertNotEmpty(Role::tryFrom($role));

        $user = UserMother::fromUsernameAndRole($username, Role::tryFrom($role));

        $this->getUserRepository()->add($user);
    }

    #[Given('user :username with id :id exists')]
    public function userWithIdExists(string $username, string $id): void
    {
        $user = UserMother::fromUsernameAndRoleAndId($username, Role::User, new UserId($id));

        $this->getUserRepository()->add($user);
    }

    #[Given('user with id :id has logged in')]
    public function userWithIdHasLoggedIn(string $id): void
    {
        $this->getRecordedEventRepository()->add(RecordedEventMother::from(
            userId: new UserId($id),
            event: new UserLogged(new UserId($id), 'main'),
        ));
    }

    #[Given('user with id :id has registered folder :name')]
    public function userWithIdHasRegisteredFolder(string $id, string $name): void
    {
        $this->getRecordedEventRepository()->add(RecordedEventMother::from(
            userId: new UserId($id),
            event: new FolderRegistered(FolderId::generate(), $name),
        ));
    }

    #[Given('the registration of user :username with id :id has been recorded')]
    public function theRegistrationOfUserWithIdHasBeenRecorded(string $username, string $id): void
    {
        $this->getRecordedEventRepository()->add(RecordedEventMother::from(
            userId: new UserId($id),
            event: new UserRegistered(new UserId($id), $username, 'password'),
        ));
    }

    #[Given('my remember me cookie identifies :identifier')]
    public function myRememberMeCookieIdentifies(string $identifier): void
    {
        $this->client->setCookie('REMEMBERME', implode(':', [
            str_replace('\\', '.', SecurityUser::class),
            base64_encode($identifier),
            (string) (time() + 3600),
            'forged-signature',
        ]));
    }

    #[Given('user with id :id has been removed by the assistant execution :executionId')]
    public function userWithIdHasBeenRemovedByTheAssistantExecution(string $id, string $executionId): void
    {
        $this->getRecordedEventRepository()->add(RecordedEventMother::byAssistant($executionId, new UserId($id)));
    }

    #[Given('user :username with role :role with id :id exists')]
    public function userWithRoleWithIdExists(string $username, string $role, string $id): void
    {
        assertNotEmpty(Role::tryFrom($role));

        $user = UserMother::fromUsernameAndRoleAndId($username, Role::tryFrom($role), new UserId($id));

        $this->getUserRepository()->add($user);
    }

    #[Given('account :name with id :id exists')]
    public function accountWithIdExists(string $username, string $id): void
    {
        $account = AccountMother::fromNameAndId($username, $id);

        $this->getAccountRepository()->add($account);
    }

    #[Given('inactive account :name with id :id exists')]
    public function inactiveAccountWithIdExists(string $name, string $id): void
    {
        $account = AccountMother::fromNameAndId($name, $id);
        $account->changeStatus(false);

        $this->getAccountRepository()->add($account);
    }

    #[Given('account :name with id :id allows api tokens')]
    public function accountWithIdAllowsApiTokens(string $name, string $id): void
    {
        $this->getAccountRepository()->add(AccountMother::withApiTokensEnabled($name, $id));
    }

    #[Given('user :username has an api token :plainValue named :name')]
    public function userHasAnApiTokenNamed(string $username, string $plainValue, string $name): void
    {
        $user = $this->getUserByUsername($username);

        $this->getApiTokenRepository()->add(
            ApiTokenMother::withSecret(ApiTokenSecret::fromPlainValue($plainValue), $user->id(), $user->accountId(), $name),
        );
    }

    #[Given('user :username has an api token :plainValue named :name with id :id')]
    public function userHasAnApiTokenNamedWithId(string $username, string $plainValue, string $name, string $id): void
    {
        $user = $this->getUserByUsername($username);

        $this->getApiTokenRepository()->add(
            ApiTokenMother::from(new ApiTokenId($id), $user->id(), $user->accountId(), $name, ApiTokenSecret::fromPlainValue($plainValue)),
        );
    }

    #[Given('user :username has an expired api token :plainValue named :name')]
    public function userHasAnExpiredApiTokenNamed(string $username, string $plainValue, string $name): void
    {
        $user = $this->getUserByUsername($username);

        $this->getApiTokenRepository()->add(
            ApiTokenMother::expired($user->id(), $user->accountId(), $name, ApiTokenSecret::fromPlainValue($plainValue)),
        );
    }

    #[Given('user :username has a revoked api token :plainValue named :name')]
    public function userHasARevokedApiTokenNamed(string $username, string $plainValue, string $name): void
    {
        $user = $this->getUserByUsername($username);

        $this->getApiTokenRepository()->add(
            ApiTokenMother::revoked($user->id(), $user->accountId(), $name, ApiTokenSecret::fromPlainValue($plainValue)),
        );
    }

    #[Given('user :username has :count active api tokens')]
    public function userHasActiveApiTokens(string $username, int $count): void
    {
        $user = $this->getUserByUsername($username);

        for ($i = 1; $i <= $count; ++$i) {
            $this->getApiTokenRepository()->add(ApiTokenMother::active($user->id(), $user->accountId(), 'Token ' . $i));
        }
    }

    #[Given('the api token :plainValue is revoked')]
    public function theApiTokenIsRevoked(string $plainValue): void
    {
        $apiToken = $this->getApiTokenRepository()->findByTokenHash(ApiTokenSecret::hashFor($plainValue));

        Assert::assertNotNull($apiToken);
        Assert::assertNotNull($apiToken->userId());

        $apiToken->revoke($apiToken->userId(), new \DateTimeImmutable('NOW'));

        $this->getApiTokenRepository()->add($apiToken);
    }

    #[Then('the api token :plainValue should be revoked')]
    public function theApiTokenShouldBeRevoked(string $plainValue): void
    {
        $apiToken = $this->getApiTokenRepository()->findByTokenHash(ApiTokenSecret::hashFor($plainValue));

        Assert::assertNotNull($apiToken);
        Assert::assertTrue($apiToken->isRevoked());
    }

    #[Then('user :username should have :count active api tokens')]
    public function userHasActiveApiTokensCount(string $username, int $count): void
    {
        $user = $this->getUserByUsername($username);

        Assert::assertSame($count, $this->getApiTokenRepository()->countActiveByUserId($user->id(), new \DateTimeImmutable('NOW')));
    }

    #[Given('the SSO provider :key identifies the user as :email')]
    public function theSsoProviderIdentifiesTheUserAs(string $key, string $email): void
    {
        $this->getInMemorySsoProvider($key)->identifyAs($email);
    }

    #[Given('the page :path was requested before signing in')]
    public function thePageWasRequestedBeforeSigningIn(string $path): void
    {
        $this->client->setSessionValue('_security.main.target_path', $this->client->resolvePath($path));
    }

    #[Given('the SSO provider :key fails')]
    public function theSsoProviderFails(string $key): void
    {
        $this->getInMemorySsoProvider($key)->fail();
    }

    #[Given('the SSO provider :key is disabled')]
    public function theSsoProviderIsDisabled(string $key): void
    {
        $this->getInMemorySsoProvider($key)->disable();
    }

    #[Given('account :name with id :id is a consultant')]
    public function accountWithIdIsAConsultant(string $name, string $id): void
    {
        $account = AccountMother::fromNameAndId($name, $id);
        $account->changeConsultantStatus(true);

        $this->getAccountRepository()->add($account);
    }

    #[Given('account :id has report permissions can edit texts :canEdit and auto review :autoReview')]
    public function accountHasReportPermissions(string $id, string $canEdit, string $autoReview): void
    {
        $account = $this->getAccountRepository()->find(new AccountId($id));
        Assert::assertNotNull($account, sprintf('Account "%s" not found', $id));

        $account->changeReportPermissions(new AccountReportPermissions('1' === $canEdit, '1' === $autoReview));

        $this->getAccountRepository()->add($account);
    }

    #[Given('account :id has feature :feature disabled')]
    public function accountHasFeatureDisabled(string $id, string $feature): void
    {
        $account = $this->getAccountRepository()->find(new AccountId($id));
        Assert::assertNotNull($account, sprintf('Account "%s" not found', $id));

        $disabled = AccountFeature::from($feature);
        $current = $account->features();

        $account->changeFeatures(new AccountFeatures(
            accountTripCalculator: AccountFeature::AccountTripCalculator !== $disabled && $current->accountTripCalculator(),
            propertyTripCalculators: AccountFeature::PropertyTripCalculators !== $disabled && $current->propertyTripCalculators(),
            events: AccountFeature::Events !== $disabled && $current->events(),
            compensation: AccountFeature::Compensation !== $disabled && $current->compensation(),
            organizationalCarbonFootprint: AccountFeature::OrganizationalCarbonFootprint !== $disabled && $current->organizationalCarbonFootprint(),
            contests: AccountFeature::Contests !== $disabled && $current->contests(),
        ));

        $this->getAccountRepository()->add($account);
    }

    #[Given('account :accountId has consultant :consultantId')]
    public function accountHasConsultant(string $accountId, string $consultantId): void
    {
        $account = $this->getAccountRepository()->find(new AccountId($accountId));
        Assert::assertNotNull($account, sprintf('Account "%s" not found', $accountId));

        $account->changeConsultant(new AccountId($consultantId));

        $this->getAccountRepository()->add($account);
    }

    #[Given('account :accountId has branding with primary colour :primary')]
    public function accountHasBrandingWithPrimaryColour(string $accountId, string $primary): void
    {
        $branding = new Branding(BrandingId::generate(), new AccountId($accountId));
        $branding->register();
        $branding->change(
            logoMediaId: null,
            primary: new HexColor($primary),
            secondary: null,
            success: null,
            info: null,
            warning: null,
            danger: null,
            light: null,
            dark: null,
            bodyColor: null,
            bodyBg: null,
            primaryHover: null,
            primarySubtle: null,
            secondaryHover: null,
            secondarySubtle: null,
            webFontFamily: new FontFamilyName('Poppins'),
            webFontWeights: '400;700',
            pdfFontFamily: PdfFontFamily::Rubik,
        );

        $this->getBrandingRepository()->add($branding);
    }

    #[Given('account :accountId has branding with theme :themeSlug')]
    public function accountHasBrandingWithTheme(string $accountId, string $themeSlug): void
    {
        $branding = new Branding(BrandingId::generate(), new AccountId($accountId));
        $branding->register();
        $branding->changeTheme($themeSlug);

        $this->getBrandingRepository()->add($branding);
    }

    #[When('I go to the branding preview of account :accountId')]
    public function iGoToTheBrandingPreviewOfAccount(string $accountId): void
    {
        $branding = $this->getBrandingRepository()->findByAccountId(new AccountId($accountId));

        Assert::assertNotNull($branding);

        $this->client->request('GET', sprintf('/es/branding/preview/%s', $branding->id()));
    }

    #[Then('account :accountId branding primary colour should be :colour')]
    public function accountBrandingPrimaryColourShouldBe(string $accountId, string $colour): void
    {
        $branding = $this->getBrandingRepository()->findByAccountId(new AccountId($accountId));

        Assert::assertNotNull($branding);
        Assert::assertNotNull($branding->primary());
        Assert::assertSame($colour, $branding->primary()->value);
    }

    #[Then('account :accountId should have no branding primary colour')]
    public function accountShouldHaveNoBrandingPrimaryColour(string $accountId): void
    {
        $branding = $this->getBrandingRepository()->findByAccountId(new AccountId($accountId));

        Assert::assertTrue(null === $branding || null === $branding->primary());
    }

    #[Given('user :username with role :role of account :account exists')]
    public function userWithRoleOfAccountExists(string $username, string $role, string $account): void
    {
        assertNotEmpty(Role::tryFrom($role));

        $accountId = new AccountId($account);

        $user = UserMother::fromUsernameAndRoleAndAccount(
            $username,
            Role::tryFrom($role),
            $accountId,
            $this->getAccountRepository()->find($accountId),
        );

        $this->getUserRepository()->add($user);
    }

    #[Given('user :username with id :id of account :account exists')]
    public function userWithIdOfAccountExists(string $username, string $id, string $account): void
    {
        $user = UserMother::from(
            userId: new UserId($id),
            username: $username,
            role: Role::User,
            accountId: new AccountId($account),
        );

        $this->getUserRepository()->add($user);
    }

    #[Given('user :username with role :role with id :id of account :account exists')]
    public function userWithRoleWithIdOfAccountExists(string $username, string $id, string $role, string $account): void
    {
        assertNotEmpty(Role::tryFrom($role));

        $user = UserMother::from(
            userId: new UserId($id),
            username: $username,
            role: Role::tryFrom($role),
            accountId: new AccountId($account),
        );

        $this->getUserRepository()->add($user);
    }

    #[Given('user :username with recover token :token exists')]
    public function userWithRecoverTokenExists(string $username, string $token): void
    {
        $user = UserMother::fromUsernameAndRecoverToken($username, $token);

        $this->getUserRepository()->add($user);
    }

    #[Given('signature request with id :id and account :accountId exists')]
    public function signatureRequestWithIdAndAccountExists(string $id, string $accountId): void
    {
        $signatureRequest = SignatureRequestMother::fromIdAndAccountId($id, $accountId);

        $this->getSignatureRequestRepository()->add($signatureRequest);
    }

    #[Given('a readable temp pdf file exists at :path')]
    public function aReadableTempPdfFileExistsAt(string $path): void
    {
        file_put_contents($path, '%PDF-1.4 test content');
    }

    #[Given('signature request with id :id and account :accountId and token :plainValue exists')]
    public function signatureRequestWithTokenExists(string $id, string $accountId, string $plainValue): void
    {
        /** @var string $appSecret */
        $appSecret = $this->client->getContainer()->getParameter('app.signature_hmac_secret');

        $token = new Token(
            hash: Token::hashFor($plainValue, $appSecret),
            plainValue: $plainValue,
        );

        $signatureRequest = new SignatureRequest(id: new SignatureRequestId($id));
        $signatureRequest->register(
            token: $token,
            documentToSign: new DocumentReference(
                sha256: hash('sha256', 'test-content'),
                size: 100,
                filename: 'test.pdf',
                path: '/tmp/test.pdf',
            ),
            signer: new Signer(name: 'Test Signer', locale: Locale::Spanish, email: 'signer@example.com'),
            accountId: new AccountId($accountId),
        );

        $this->getSignatureRequestRepository()->add($signatureRequest);

        $this->setOtpVerifiedInSession($plainValue);
    }

    #[Given('signature request with id :id and account :accountId and token :plainValue and a readable document exists')]
    public function signatureRequestWithTokenAndReadableDocumentExists(string $id, string $accountId, string $plainValue): void
    {
        $path = sprintf('%s/signature-request-%s.pdf', sys_get_temp_dir(), $id);

        $pdf = new \TCPDF();
        $pdf->AddPage();
        $pdf->Output($path, 'F');

        $signatureRequest = new SignatureRequest(id: new SignatureRequestId($id));
        $signatureRequest->register(
            token: new Token(hash: Token::hashFor($plainValue, $this->signatureAppSecret()), plainValue: $plainValue),
            documentToSign: DocumentReference::fromPath($path),
            signer: new Signer(name: 'Test Signer', locale: Locale::Spanish, email: 'signer@example.com'),
            accountId: new AccountId($accountId),
        );

        $this->getSignatureRequestRepository()->add($signatureRequest);

        $this->setOtpVerifiedInSession($plainValue);
    }

    #[Given('signed signature request with id :id and account :accountId and token :plainValue exists')]
    public function signedSignatureRequestWithTokenExists(string $id, string $accountId, string $plainValue): void
    {
        /** @var string $appSecret */
        $appSecret = $this->client->getContainer()->getParameter('app.signature_hmac_secret');

        $token = new Token(
            hash: Token::hashFor($plainValue, $appSecret),
            plainValue: $plainValue,
        );

        $signatureRequest = new SignatureRequest(id: new SignatureRequestId($id));
        $signatureRequest->register(
            token: $token,
            documentToSign: new DocumentReference(
                sha256: hash('sha256', 'test-content'),
                size: 100,
                filename: 'test.pdf',
                path: '/tmp/test.pdf',
            ),
            signer: new Signer(name: 'Test Signer', locale: Locale::Spanish, email: 'signer@example.com'),
            accountId: new AccountId($accountId),
        );

        $proof = SignatureProof::create(
            signedAt: new \DateTimeImmutable(),
            documentHashAtSigning: hash('sha256', 'original'),
            signedDocumentSha256: hash('sha256', 'signed'),
            driver: 'hmac',
            proofPayload: 'test-proof',
            signerIp: '127.0.0.1',
        );
        $signatureRequest->sign($proof, new DocumentReference(
            sha256: hash('sha256', 'signed'),
            size: 100,
            filename: 'signed.pdf',
            path: '/tmp/signed.pdf',
        ));

        $this->getSignatureRequestRepository()->add($signatureRequest);

        $this->setOtpVerifiedInSession($plainValue);
    }

    #[Given('signature request :id is signed')]
    public function signatureRequestIsSigned(string $id): void
    {
        $signatureRequest = $this->getSignatureRequestRepository()->find(new SignatureRequestId($id));

        Assert::assertNotNull($signatureRequest);

        $path = $this->client->getContainer()->get(SignatureFileStorage::class)->getSignedDocumentPath($signatureRequest->id());
        file_put_contents($path, '%PDF-1.4 signed content');

        $sha256 = (string) hash_file('sha256', $path);

        $signatureRequest->sign(
            SignatureProof::create(
                signedAt: new \DateTimeImmutable(),
                documentHashAtSigning: hash('sha256', 'test-content'),
                signedDocumentSha256: $sha256,
                driver: 'hmac',
                proofPayload: 'test-proof',
            ),
            new DocumentReference(sha256: $sha256, size: (int) filesize($path), filename: 'signed.pdf', path: $path),
        );

        $this->getSignatureRequestRepository()->add($signatureRequest);
    }

    #[When('I accept the document and sign it')]
    public function iAcceptTheDocumentAndSignIt(): void
    {
        $this->submitTheSignature(['accepted' => '1']);
    }

    #[When('I accept the document with the manipulated text :text and sign it')]
    public function iAcceptTheDocumentWithTheManipulatedTextAndSignIt(string $text): void
    {
        $this->submitTheSignature(['accepted' => '1', 'acceptance_text' => $text]);
    }

    /** @param array<string, string> $values */
    private function submitTheSignature(array $values): void
    {
        $form = $this->client->getCrawler()->filter('form')->form();

        $this->client->requestWithFiles($form->getMethod(), $form->getUri(), [...$form->getPhpValues(), ...$values]);
    }

    #[Then('the signer :position of signature envelope :id has accepted the text :text in :locale')]
    public function theSignerOfSignatureEnvelopeHasAcceptedTheText(int $position, string $id, string $text, string $locale): void
    {
        $signer = $this->getSignatureEnvelopeRepository()->find(new SignatureEnvelopeId($id))?->signerAt($position);

        Assert::assertTrue($signer?->isSigned());
        Assert::assertSame($text, $signer->acceptanceText());
        Assert::assertSame($locale, $signer->acceptanceLocale()?->value);
        Assert::assertSame(hash('sha256', $text), $signer->acceptanceTextSha256());
    }

    #[Then('the signature request :id has been signed accepting the text :text')]
    public function theSignatureRequestHasBeenSignedAcceptingTheText(string $id, string $text): void
    {
        $signatureRequest = $this->getSignatureRequestRepository()->find(new SignatureRequestId($id));

        Assert::assertTrue($signatureRequest?->isSigned());
        Assert::assertSame(hash('sha256', $text), $signatureRequest->signatureProof()?->acceptanceTextSha256());
    }

    #[Then('the signed document of signature request :id is unchanged')]
    public function theSignedDocumentOfSignatureRequestIsUnchanged(string $id): void
    {
        $signatureRequest = $this->getSignatureRequestRepository()->find(new SignatureRequestId($id));

        Assert::assertNotNull($signatureRequest);

        $documentSigned = $signatureRequest->documentSigned();

        Assert::assertNotNull($documentSigned);
        Assert::assertSame($documentSigned->sha256(), hash_file('sha256', (string) $documentSigned->path()));
    }

    #[Given('signed signature request with id :id and account :accountId exists')]
    public function signedSignatureRequestWithIdAndAccountExists(string $id, string $accountId): void
    {
        $signatureRequest = SignatureRequestMother::fromIdAndAccountId($id, $accountId);

        $proof = SignatureProof::create(
            signedAt: new \DateTimeImmutable(),
            documentHashAtSigning: hash('sha256', 'original'),
            signedDocumentSha256: hash('sha256', 'signed'),
            driver: 'hmac',
            proofPayload: 'test-proof',
            signerIp: '127.0.0.1',
            signerUserAgent: 'TestAgent',
        );

        $documentSigned = new DocumentReference(
            sha256: hash('sha256', 'signed'),
            size: 100,
            filename: 'signed.pdf',
            path: '/tmp/signed.pdf',
        );

        $signatureRequest->sign($proof, $documentSigned);

        $this->getSignatureRequestRepository()->add($signatureRequest);
    }

    #[Given('signature request with id :id and account :accountId and token :plainValue and SMS channel exists')]
    public function signatureRequestWithSmsChannelExists(string $id, string $accountId, string $plainValue): void
    {
        /** @var string $appSecret */
        $appSecret = $this->client->getContainer()->getParameter('app.signature_hmac_secret');

        $token = new Token(
            hash: Token::hashFor($plainValue, $appSecret),
            plainValue: $plainValue,
        );

        $signatureRequest = new SignatureRequest(id: new SignatureRequestId($id));
        $signatureRequest->register(
            token: $token,
            documentToSign: new DocumentReference(
                sha256: hash('sha256', 'test-content'),
                size: 100,
                filename: 'test.pdf',
                path: '/tmp/test.pdf',
            ),
            signer: new Signer(
                name: 'SMS Signer',
                locale: Locale::Spanish,
                email: 'signer@example.com',
                phone: '+34600000000',
                notificationChannel: NotificationChannel::Sms,
            ),
            accountId: new AccountId($accountId),
        );

        $challenge = OtpChallenge::generate($appSecret);
        $this->lastOtpCode = $challenge->plainCode();
        $signatureRequest->sendOtp($challenge);

        $this->getSignatureRequestRepository()->add($signatureRequest);
    }

    #[Given('signature envelope with id :id and account :accountId and :count signers and token :plainValue exists')]
    public function signatureEnvelopeWithTokenExists(string $id, string $accountId, int $count, string $plainValue): void
    {
        $envelope = $this->registerSignatureEnvelope($id, $accountId, $count, $plainValue);

        $this->verifyCurrentSignerOtp($envelope, $plainValue);

        $this->getSignatureEnvelopeRepository()->add($envelope);
    }

    #[Given('signature envelope with id :id and account :accountId and token :plainValue and a pending code exists')]
    public function signatureEnvelopeWithPendingCodeExists(string $id, string $accountId, string $plainValue): void
    {
        $envelope = $this->registerSignatureEnvelope($id, $accountId, 1, $plainValue);

        $challenge = OtpChallenge::generate($this->signatureAppSecret());
        $this->lastOtpCode = $challenge->plainCode();
        $envelope->sendOtp(Token::hashFor($plainValue, $this->signatureAppSecret()), $challenge, NotificationChannel::Email, SignatureEnvelopeMother::context());

        $this->getSignatureEnvelopeRepository()->add($envelope);
    }

    #[Given('signature envelope with id :id and account :accountId and token :plainValue and a pending code by WhatsApp exists')]
    public function signatureEnvelopeWithPendingWhatsappCodeExists(string $id, string $accountId, string $plainValue): void
    {
        $envelope = $this->registerSignatureEnvelope($id, $accountId, 1, $plainValue, NotificationChannel::Whatsapp);

        $challenge = OtpChallenge::generate($this->signatureAppSecret());
        $this->lastOtpCode = $challenge->plainCode();
        $envelope->sendOtp(Token::hashFor($plainValue, $this->signatureAppSecret()), $challenge, NotificationChannel::Whatsapp, SignatureEnvelopeMother::context());

        $this->getSignatureEnvelopeRepository()->add($envelope);
    }

    #[Given('signature envelope with id :id and account :accountId where the first of :count signers has signed and the second has token :plainValue exists')]
    public function signatureEnvelopeWithFirstSignedExists(string $id, string $accountId, int $count, string $plainValue): void
    {
        $envelope = $this->registerSignatureEnvelope($id, $accountId, $count, null);

        SignatureEnvelopeMother::signCurrent($envelope, $this->signatureAppSecret(), $plainValue);

        $this->verifyCurrentSignerOtp($envelope, $plainValue);

        $this->getSignatureEnvelopeRepository()->add($envelope);
    }

    #[Given('the document of signature envelope :id has been modified')]
    public function theDocumentOfSignatureEnvelopeHasBeenModified(string $id): void
    {
        file_put_contents(sys_get_temp_dir() . '/signature-envelope-' . $id . '.pdf', '%PDF-1.4 tampered ' . $id);
    }

    #[Given('completed signature envelope with id :id and account :accountId exists')]
    public function completedSignatureEnvelopeExists(string $id, string $accountId): void
    {
        $this->getSignatureEnvelopeRepository()->add($this->completeSignatureEnvelope($id, $accountId, []));
    }

    #[Given('completed signature envelope with id :id and account :accountId and download token :plainValue exists')]
    public function completedSignatureEnvelopeWithDownloadTokenExists(string $id, string $accountId, string $plainValue): void
    {
        $this->getSignatureEnvelopeRepository()->add($this->completeSignatureEnvelope($id, $accountId, [1 => $plainValue]));
    }

    #[Given('completed signature envelope with id :id and account :accountId and download token :plainValue and signature timestamps exists')]
    public function completedSignatureEnvelopeWithSignatureTimestampsExists(string $id, string $accountId, string $plainValue): void
    {
        $envelope = $this->completeSignatureEnvelope($id, $accountId, [1 => $plainValue]);
        $timestampAuthority = $this->client->getContainer()->get(InMemoryTimestampAuthority::class);
        $fileStorage = $this->client->getContainer()->get(EnvelopeFileStorage::class);

        Assert::assertInstanceOf(InMemoryTimestampAuthority::class, $timestampAuthority);
        Assert::assertInstanceOf(EnvelopeFileStorage::class, $fileStorage);

        foreach ($envelope->signers() as $signer) {
            $response = $timestampAuthority->stamp($envelope->timestampImprintFor($signer));
            $fileStorage->write($fileStorage->signatureTimestampPath($envelope->id(), $signer->position()), $response);
            $envelope->recordTimestamp($signer->position(), hash('sha256', $response));
        }

        $this->getSignatureEnvelopeRepository()->add($envelope);
    }

    #[Given('cancelled signature envelope with id :id and account :accountId exists')]
    public function cancelledSignatureEnvelopeExists(string $id, string $accountId): void
    {
        $envelope = $this->registerSignatureEnvelope($id, $accountId, 2, null);
        $envelope->cancel(UserId::generate());

        $this->getSignatureEnvelopeRepository()->add($envelope);
    }

    private function registerSignatureEnvelope(string $id, string $accountId, int $count, ?string $plainValue, ?NotificationChannel $channel = null): SignatureEnvelope
    {
        $path = sys_get_temp_dir() . '/signature-envelope-' . $id . '.pdf';
        file_put_contents($path, '%PDF-1.4 signature envelope ' . $id);

        return SignatureEnvelopeMother::from(
            id: $id,
            accountId: $accountId,
            signers: $count,
            tokenPlainValue: $plainValue,
            appSecret: $this->signatureAppSecret(),
            documentToSign: DocumentReference::fromPath($path),
            channel: $channel,
        );
    }

    /** @param array<int, string> $downloadTokens */
    private function completeSignatureEnvelope(string $id, string $accountId, array $downloadTokens): SignatureEnvelope
    {
        $envelope = $this->registerSignatureEnvelope($id, $accountId, 2, null);

        SignatureEnvelopeMother::signAll($envelope, $this->signatureAppSecret());

        $auditTrailPath = sys_get_temp_dir() . '/signature-envelope-' . $id . '-audit-trail.pdf';
        file_put_contents($auditTrailPath, '%PDF-1.4 audit trail ' . $id);

        SignatureEnvelopeMother::complete($envelope, $this->signatureAppSecret(), $downloadTokens, DocumentReference::fromPath($auditTrailPath));

        return $envelope;
    }

    private function verifyCurrentSignerOtp(SignatureEnvelope $envelope, string $plainValue): void
    {
        $appSecret = $this->signatureAppSecret();
        $tokenHash = Token::hashFor($plainValue, $appSecret);
        $challenge = OtpChallenge::generate($appSecret);

        $envelope->sendOtp($tokenHash, $challenge, NotificationChannel::Email, SignatureEnvelopeMother::context());
        $envelope->verifyOtp($tokenHash, $challenge->plainCode(), $appSecret, SignatureEnvelopeMother::context());

        $this->client->setSessionValue('signing_otp_verified_' . hash('sha256', $plainValue), true);
    }

    private function signatureAppSecret(): string
    {
        /** @var string $appSecret */
        $appSecret = $this->client->getContainer()->getParameter('app.signature_hmac_secret');

        return $appSecret;
    }

    #[When('I submit the OTP from the last SMS to :path')]
    public function iSubmitTheOtpFromTheLastSmsTo(string $path): void
    {
        Assert::assertNotEmpty($this->lastOtpCode, 'No se generó ningún OTP en el paso Given');

        $form = $this->client->getCrawler()->filter('form')->first()->form();
        $form['otp_code'] = $this->lastOtpCode;
        $this->client->submit($form);
    }

    #[When('I submit the signature request form with the file :fileName and the signers :signers')]
    public function iSubmitTheSignatureRequestFormWithTheFileAndTheSigners(string $fileName, string $signers): void
    {
        $this->submitSignatureRequestForm($fileName, $signers);
    }

    #[When('I submit the signature request form without file and the signers :signers')]
    public function iSubmitTheSignatureRequestFormWithoutFileAndTheSigners(string $signers): void
    {
        $this->submitSignatureRequestForm(null, $signers);
    }

    private function submitSignatureRequestForm(?string $fileName, string $signers): void
    {
        $form = $this->client->getCrawler()->selectButton('Registrar')->form();
        $formName = $form->getFormNode()->getAttribute('name');
        $values = $form->getPhpValues();

        Assert::assertIsArray($values[$formName]);
        Assert::assertIsArray($values[$formName]['signers']);

        $template = $values[$formName]['signers'][0];

        Assert::assertIsArray($template);

        $values[$formName]['signers'] = [];

        foreach (explode('|', $signers) as $signer) {
            [$index, $name, $email] = explode(':', $signer);

            $values[$formName]['signers'][(int) $index] = array_merge($template, ['name' => $name, 'email' => $email]);
        }

        $files = [];

        if (null !== $fileName) {
            $path = sprintf('%s/%s', sys_get_temp_dir(), uniqid('behat-signature-', true));
            file_put_contents($path, 'pdf' === pathinfo($fileName, PATHINFO_EXTENSION) ? "%PDF-1.4\n%behat\n" : sprintf('contents of %s', $fileName));
            $files = [$formName => ['documentToSignFile' => new UploadedFile($path, $fileName, null, null, true)]];
        }

        $this->client->requestWithFiles($form->getMethod(), $form->getUri(), $values, $files);
    }

    #[When('I submit a wrong OTP to :path')]
    public function iSubmitAWrongOtpTo(string $path): void
    {
        $form = $this->client->getCrawler()->filter('form')->first()->form();
        $form['otp_code'] = '000000';
        $this->client->submit($form);
    }

    #[When('I resend the OTP to :path')]
    public function iResendTheOtpTo(string $path): void
    {
        $forms = $this->client->getCrawler()->filter('form')->reduce(
            static fn(Crawler $form): bool => null === $form->closest('.cookie-consent'),
        );
        $resendForm = $forms->count() > 1 ? $forms->last()->form() : $forms->first()->form();
        $this->client->submit($resendForm);
    }

    #[When('I impersonate account :name')]
    public function iImpersonateAccount(string $name): void
    {
        $account = $this->getAccountRepository()->findByName($name);
        Assert::assertNotNull($account, sprintf('Account "%s" not found', $name));

        $this->client->request('GET', '/es/profile');
        $token = $this->extractImpersonationToken() ?? $this->generateImpersonationToken();

        $this->client->requestWithFiles('POST', '/es/admin/accounts/impersonate', [
            'accountId' => (string) $account->id(),
            '_token' => $token,
        ], []);
    }

    #[When('I exit account impersonation')]
    public function iExitAccountImpersonation(): void
    {
        $this->client->request('GET', '/es/profile');
        $token = $this->extractImpersonationToken() ?? $this->generateImpersonationToken();

        $this->client->requestWithFiles('POST', '/es/admin/accounts/impersonate/exit', [
            '_token' => $token,
        ], []);
    }

    private function extractImpersonationToken(): ?string
    {
        try {
            $wrapper = $this->client->getCrawler()->filter('[data-account-switch-token-value]');
        } catch (\Throwable) {
            return null;
        }

        if (0 === $wrapper->count()) {
            return null;
        }

        return $wrapper->first()->attr('data-account-switch-token-value');
    }

    private function generateImpersonationToken(): string
    {
        try {
            $csrfManager = $this->client->getContainer()->get('security.csrf.token_manager');

            Assert::assertInstanceOf(CsrfTokenManagerInterface::class, $csrfManager);

            return $csrfManager->getToken('account_impersonate')->getValue();
        } catch (\Throwable) {
            return '';
        }
    }

    #[Then('the recorded events of :username are impersonated by :impersonator')]
    public function theRecordedEventsOfAreImpersonatedBy(string $username, string $impersonator): void
    {
        $user = $this->getUserRepository()->findByUsername($username);
        $impersonatorUser = $this->getUserRepository()->findByUsername($impersonator);

        Assert::assertNotNull($user);
        Assert::assertNotNull($impersonatorUser);

        $events = $this->getRecordedEventRepository()->findByFilter(new RecordedEventFilter(
            userId: $user->id(),
            impersonatorId: $impersonatorUser->id(),
            limit: 0,
        ));

        Assert::assertNotEmpty($events, 'No se registró ningún evento suplantado');

        foreach ($events as $event) {
            Assert::assertTrue($event->isImpersonated());
            Assert::assertEquals($impersonatorUser->id(), $event->impersonatorId());
        }
    }

    #[Then('no recorded event is impersonated')]
    public function noRecordedEventIsImpersonated(): void
    {
        $events = $this->getRecordedEventRepository()->findByFilter(new RecordedEventFilter(limit: 0));

        foreach ($events as $event) {
            Assert::assertFalse($event->isImpersonated());
        }
    }

    #[Then('an event :eventName is recorded for user :username')]
    public function anEventIsRecordedForUser(string $eventName, string $username): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user);

        $events = $this->getRecordedEventRepository()->findByFilter(new RecordedEventFilter(
            eventName: $eventName,
            aggregateRootId: (string) $user->id(),
        ));

        Assert::assertNotEmpty($events, sprintf('No se registró ningún evento "%s" de "%s"', $eventName, $username));
    }

    #[Then('the event :eventName of user :username is recorded by :author without impersonation')]
    public function theEventOfUserIsRecordedByWithoutImpersonation(string $eventName, string $username, string $author): void
    {
        $user = $this->getUserRepository()->findByUsername($username);
        $authorUser = $this->getUserRepository()->findByUsername($author);

        Assert::assertNotNull($user);
        Assert::assertNotNull($authorUser);

        $events = $this->getRecordedEventRepository()->findByFilter(new RecordedEventFilter(
            eventName: $eventName,
            aggregateRootId: (string) $user->id(),
        ));

        Assert::assertNotEmpty($events, sprintf('No se registró ningún evento "%s" de "%s"', $eventName, $username));

        foreach ($events as $event) {
            Assert::assertEquals($authorUser->id(), $event->userId());
            Assert::assertFalse($event->isImpersonated());
        }
    }

    #[When('I send a POST request to :path with :data')]
    public function iSendAPostRequestToWith(string $path, string $data): void
    {
        $parameters = [];

        foreach (explode(',', $data) as $pair) {
            [$key, $value] = explode(':', $pair, 2);
            $parameters[trim($key)] = trim($value);
        }

        $this->client->requestWithFiles('POST', $path, $parameters);
    }

    #[Given('email log with id :id to :email exists')]
    public function emailLogWithIdToExists(string $id, string $email): void
    {
        $this->getEmailLogRepository()->add(EmailLogMother::fromId($id, $email));
    }

    #[Given('email log with id :id to :email exists with status :status')]
    public function emailLogWithIdToExistsWithStatus(string $id, string $email, string $status): void
    {
        $emailLogStatus = EmailLogStatus::tryFrom($status);

        Assert::assertInstanceOf(EmailLogStatus::class, $emailLogStatus);

        $now = new \DateTimeImmutable('NOW');

        $emailLog = EmailLogStatus::Failed === $emailLogStatus
            ? EmailLogMother::from(id: new EmailLogId($id), recipientEmail: $email, providerMessageId: null, status: EmailLogStatus::Failed, statusReason: 'transport down')
            : EmailLogMother::fromId($id, $email);

        match ($emailLogStatus) {
            EmailLogStatus::Delivered => $emailLog->markAsDelivered($now),
            EmailLogStatus::Deferred => $emailLog->markAsDeferred('deferred', $now),
            EmailLogStatus::Bounced => $emailLog->markAsBounced('bounced', $now),
            EmailLogStatus::Dropped => $emailLog->markAsDropped('dropped', $now),
            EmailLogStatus::Sent, EmailLogStatus::Failed => null,
        };

        $this->getEmailLogRepository()->add($emailLog);
    }

    #[Given('email log with id :id to :email sent :days days ago exists')]
    public function emailLogWithIdToSentDaysAgoExists(string $id, string $email, int $days): void
    {
        $this->getEmailLogRepository()->add(EmailLogMother::from(
            id: new EmailLogId($id),
            recipientEmail: $email,
            sentAt: new \DateTimeImmutable(sprintf('-%d days', $days)),
        ));
    }

    #[When('email logs are purged')]
    public function emailLogsArePurged(): void
    {
        $purgeEmailLogs = $this->client->getContainer()->get(PurgeEmailLogsService::class);

        $purgeEmailLogs(new PurgeEmailLogsRequest(new \DateTimeImmutable('NOW')), UserMother::systemUser());
    }

    #[Then('email log :id has status :status')]
    public function emailLogHasStatus(string $id, string $status): void
    {
        $emailLog = $this->getEmailLogRepository()->find(new EmailLogId($id));

        Assert::assertNotNull($emailLog, sprintf('No existe el email log "%s"', $id));
        Assert::assertSame($status, $emailLog->status()->value);
    }

    #[Then('email log :id has been opened :count times')]
    public function emailLogHasBeenOpenedTimes(string $id, int $count): void
    {
        $emailLog = $this->getEmailLogRepository()->find(new EmailLogId($id));

        Assert::assertNotNull($emailLog, sprintf('No existe el email log "%s"', $id));
        Assert::assertSame($count, $emailLog->openCount());
    }

    #[Then('there are :count email logs to :email')]
    #[Then('there is :count email log to :email')]
    public function thereAreEmailLogsTo(int $count, string $email): void
    {
        $emailLogs = $this->getEmailLogRepository()->findByFilter(new EmailLogFilter(recipient: $email, limit: 0));

        Assert::assertCount($count, $emailLogs);
    }

    #[Then('there is :count email log to :email with status :status')]
    public function thereIsEmailLogToWithStatus(int $count, string $email, string $status): void
    {
        $emailLogStatus = EmailLogStatus::tryFrom($status);

        Assert::assertInstanceOf(EmailLogStatus::class, $emailLogStatus);

        $emailLogs = $this->getEmailLogRepository()->findByFilter(new EmailLogFilter(recipient: $email, status: $emailLogStatus, limit: 0));

        Assert::assertCount($count, $emailLogs);
    }

    #[Then('email log :id does not exist')]
    public function emailLogDoesNotExist(string $id): void
    {
        Assert::assertNull($this->getEmailLogRepository()->find(new EmailLogId($id)));
    }

    private function setOtpVerifiedInSession(string $plainToken): void
    {
        /** @var string $appSecret */
        $appSecret = $this->client->getContainer()->getParameter('app.signature_hmac_secret');
        $tokenHash = Token::hashFor($plainToken, $appSecret);
        $signatureRequest = $this->getSignatureRequestRepository()->findByToken($tokenHash);

        if (null === $signatureRequest) {
            return;
        }

        $challenge = OtpChallenge::generate($appSecret);
        $signatureRequest->sendOtp($challenge);
        $signatureRequest->verifyOtp($challenge->plainCode(), $appSecret);
        $this->getSignatureRequestRepository()->add($signatureRequest);

        $this->client->setSessionValue('signature_otp_verified_' . hash('sha256', $plainToken), true);
    }

    #[Given('Bioscore rejects all SSO tokens')]
    public function bioscoreRejectsAllSsoTokens(): void
    {
        $this->getBioscoreClient()->setValidToken(false);
    }

    #[Given('the Bioscore SSO token decodes to email :email')]
    public function theBioscoreSsoTokenDecodesToEmail(string $email): void
    {
        $this->getBioscoreJwtDecoder()->setEmail($email);
    }

    #[Given('this platform is a synchronization replica')]
    public function thisPlatformIsASynchronizationReplica(): void
    {
        $this->getSynchronizationSettings()->changeMode(AccountSynchronizationMode::Replica);
    }

    #[When('the source synchronizes account :name with ref :ref granted :granted and active :active')]
    public function theSourceSynchronizesAccount(string $name, string $ref, string $granted, string $active): void
    {
        $this->handleIncomingEvent(
            $this->client->getContainer()->get(AccountSynchronizedHandler::class),
            $this->synchronizationEvent(AccountSynchronizedHandler::TYPE, $ref, $ref, [
                'accountRef' => $ref,
                'name' => $name,
                'active' => 'true' === $active,
                'removed' => false,
                'type' => 'Standard',
                'consultantAccountRef' => null,
                'platforms' => [
                    ['platform' => $this->platform(), 'granted' => 'true' === $granted, 'accountId' => null],
                ],
            ]),
        );
    }

    #[When('the source synchronizes user :username of account ref :accountRef with ref :ref granted :granted and roles :roles')]
    public function theSourceSynchronizesUser(string $username, string $accountRef, string $ref, string $granted, string $roles): void
    {
        $this->handleIncomingEvent(
            $this->client->getContainer()->get(UserSynchronizedHandler::class),
            $this->synchronizationEvent(UserSynchronizedHandler::TYPE, $ref, $accountRef, [
                'userRef' => $ref,
                'accountRef' => $accountRef,
                'username' => $username,
                'removed' => false,
                'platforms' => [
                    [
                        'platform' => $this->platform(),
                        'granted' => 'true' === $granted,
                        'roles' => array_values(array_filter(array_map('trim', explode(',', $roles)))),
                        'accountId' => null,
                        'userId' => null,
                    ],
                ],
            ]),
        );
    }

    #[Then('the account :name is linked to ref :ref')]
    public function theAccountIsLinkedToRef(string $name, string $ref): void
    {
        $account = $this->getAccountRepository()->findByReference($ref);

        Assert::assertNotNull($account);
        Assert::assertSame($name, $account->name());
    }

    #[Then('the user :username is linked to ref :ref')]
    public function theUserIsLinkedToRef(string $username, string $ref): void
    {
        $user = $this->getUserRepository()->findByReference($ref);

        Assert::assertNotNull($user);
        Assert::assertSame($username, $user->username());
    }

    #[Then('the form field :name is disabled')]
    public function theFormFieldIsDisabled(string $name): void
    {
        $field = $this->client->getCrawler()->filter(sprintf('[name*="%s"]', $name));

        Assert::assertGreaterThan(0, $field->count(), sprintf('Form field "%s" not found in the page', $name));
        Assert::assertNotNull($field->attr('disabled'), sprintf('Form field "%s" is not disabled', $name));
    }

    #[Then('the form field :name does not offer :label')]
    public function theFormFieldDoesNotOffer(string $name, string $label): void
    {
        $field = $this->client->getCrawler()->filter(sprintf('[name*="%s"]', $name));

        Assert::assertGreaterThan(0, $field->count(), sprintf('Form field "%s" not found in the page', $name));
        Assert::assertNotContains($label, $field->filter('option')->each(static fn(Crawler $option): string => trim($option->text())));
    }

    private function platform(): string
    {
        return $this->client->getContainer()->getParameter('shared.integration.platform');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function synchronizationEvent(string $type, string $aggregateId, string $accountRef, array $payload): ReceivedIntegrationEvent
    {
        return ReceivedIntegrationEventMother::from(
            type: $type,
            source: $this->getSynchronizationSettings()->source(),
            sequence: random_int(1, PHP_INT_MAX),
            aggregateId: $aggregateId,
            accountRef: $accountRef,
            payload: $payload,
        );
    }

    private function handleIncomingEvent(mixed $handler, ReceivedIntegrationEvent $event): void
    {
        Assert::assertInstanceOf(IntegrationEventHandler::class, $handler);

        $context = $this->client->getContainer()->get(IntegrationContext::class);
        Assert::assertInstanceOf(IntegrationContext::class, $context);

        $context->enter($event);
        DomainEventPublisher::instance()->lock();

        try {
            $handler->handle($event, $this->getUserByUsername('admin@dediez.software'));

            DomainEventPublisher::instance()->unlock();
        } catch (\Throwable $exception) {
            DomainEventPublisher::instance()->clearPending();

            throw $exception;
        } finally {
            $context->leave();
        }
    }
}
