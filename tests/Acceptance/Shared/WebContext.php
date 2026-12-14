<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Shared;

use App\Security\Domain\Model\User\UserRepository;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Shared\Infrastructure\Timezone\CookieTimezoneProvider;
use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\BeforeScenario;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\LogoutException;

/**
 * This context class contains the definitions of the steps used by the demo
 * feature file. Learn how to get started with Behat and BDD on Behat's website.
 *
 * @see http://behat.org/en/latest/quick_start.html
 */
final readonly class WebContext implements Context
{
    private AcceptanceClient $client;

    public function __construct(KernelBrowser $client)
    {
        $this->client = AcceptanceClient::instance($client);
    }

    #[BeforeScenario]
    public function configureAdminPrefix(BeforeScenarioScope $scope): void
    {
        $tags = array_merge($scope->getFeature()->getTags(), $scope->getScenario()->getTags());

        $this->client->resolveAdminPrefix(!in_array('public', $tags, true));
    }

    private function getUserRepository(): UserRepository
    {
        return $this->client->getContainer()->get(UserRepository::class);
    }

    #[When('I am logged as :username')]
    public function iAmLoggedAs(string $username): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user, 'Usuario no encontrado');

        $this->client->loginUser(
            new SecurityUser($user),
        );
    }

    #[When('my browser timezone is :timezone')]
    public function myBrowserTimezoneIs(string $timezone): void
    {
        $this->client->setCookie(CookieTimezoneProvider::COOKIE, $timezone);
    }

    #[When('I go to :path')]
    public function iGoTo(string $path): void
    {
        $this->client->request('GET', $path);
    }

    #[When('I go to :path as an ajax request')]
    public function iGoToAsAnAjaxRequest(string $path): void
    {
        $this->client->request('GET', $path, ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    #[When('I go to :path with csrf token :tokenId')]
    #[When('I go to :path with csrf token :tokenId as :parameter')]
    public function iGoToWithCsrfToken(string $path, string $tokenId, string $parameter = '_token'): void
    {
        $token = $this->client->csrfToken($tokenId);
        $separator = str_contains($path, '?') ? '&' : '?';

        $this->client->request('GET', $path . $separator . $parameter . '=' . urlencode($token), ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    #[When('I request :path by ajax with csrf token :tokenId')]
    public function iRequestByAjaxWithCsrfToken(string $path, string $tokenId): void
    {
        $token = $this->client->csrfToken($tokenId);
        $separator = str_contains($path, '?') ? '&' : '?';

        $this->client->request('GET', $path . $separator . '_token=' . urlencode($token), [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ]);
    }

    #[When('I follow the forged link :path')]
    public function iFollowTheForgedLink(string $path): void
    {
        $this->client->request('GET', $path, [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_SEC_FETCH_DEST' => 'document',
        ]);
    }

    #[When('my browser loads the image :path with csrf token :tokenId')]
    public function myBrowserLoadsTheImageWithCsrfToken(string $path, string $tokenId): void
    {
        $token = $this->client->csrfToken($tokenId);
        $separator = str_contains($path, '?') ? '&' : '?';

        $this->client->request('GET', $path . $separator . '_token=' . urlencode($token), [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_SEC_FETCH_DEST' => 'image',
        ]);
    }

    #[When('I press :text')]
    public function iPress(string $text): void
    {
        $this->client->submit($this->client->getCrawler()->selectButton($text)->form());
    }

    #[When('I follow redirect')]
    public function iFollowredirect(): void
    {
        $this->client->followRedirect();
    }

    #[When('I submit a form with :data and button :text')]
    public function iSubmitAFormWith(string $data, string $text): void
    {
        $crawler = $this->client->getCrawler();

        $buttonCrawlerNode = $crawler->selectButton($text);
        $formData = $buttonCrawlerNode->form();

        $formName = $formData->getFormNode()->getAttribute('name');

        $arguments = explode('|', $data);

        foreach ($arguments as $argument) {
            [$name, $value] = explode(':', $argument);

            $key = '[' == $name[0] ? sprintf('%s%s', $formName, $name) : sprintf('%s[%s]', $formName, $name);

            if ('' !== $value && '[' == $value[0]) {
                $value = explode(',', substr($value, 1, -1));
            }

            $formData[$key] = $value;
        }

        $this->client->submit($formData);
    }

    #[When('I filter by :field with :value')]
    public function iFilterByWith(string $field, string $value): void
    {
        $crawler = $this->client->getCrawler();

        $fieldNode = $crawler->filter(sprintf('form [name$="[%s]"]', $field));

        Assert::assertGreaterThan(0, $fieldNode->count(), sprintf('No filter field named "%s" was found', $field));

        $name = (string) $fieldNode->attr('name');

        $formData = $crawler->filterXPath(sprintf('//form[.//*[@name="%s"]]', $name))->form();

        $formData[$name] = $value;

        $this->client->submit($formData);
    }

    #[Then('the response status should be :code')]
    public function theResponseStatusShouldBe(int $expectedCode): void
    {
        $exception = $this->client->getException();

        if (null == $exception) {
            $code = $this->client->getResponse()->getStatusCode();
        } else {
            $code = match (true) {
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                $exception instanceof LogoutException => 403,
                default => $exception->getCode(),
            };
        }

        Assert::assertEquals($expectedCode, $code, $exception instanceof \Exception ? $exception->getMessage() : 'Sin excepcion');
    }

    #[Then('I am redirected to :path')]
    public function iAmRedirectedTo(string $path): void
    {
        $this->client->followRedirect();

        Assert::assertEquals($this->client->resolvePath($path), $this->client->getRequest()->getPathInfo());
    }

    #[Then('the response redirects to :path')]
    public function theResponseRedirectsTo(string $path): void
    {
        $response = $this->client->getResponse();

        Assert::assertTrue($response->isRedirect(), sprintf('La respuesta no es una redirección (%d)', $response->getStatusCode()));
        Assert::assertEquals($this->client->resolvePath($path), parse_url((string) $response->headers->get('Location'), PHP_URL_PATH));
    }

    #[Then('the path :path resolves to the administration')]
    public function thePathResolvesToTheAdministration(string $path): void
    {
        Assert::assertSame($this->client->adminPrefix() . $path, $this->client->resolvePath($path));
    }

    #[Then('the path :path is used as written')]
    public function thePathIsUsedAsWritten(string $path): void
    {
        Assert::assertSame($path, $this->client->resolvePath($path));
    }

    #[Then('I see a form')]
    public function iSeeAForm(): void
    {
        $crawler = $this->client->getCrawler();

        $forms = $crawler->filter('form');

        Assert::assertCount(1, $forms);
    }

    #[Then('I see a button with name :name')]
    public function iSeeAButtonWithName(string $name): void
    {
        $crawler = $this->client->getCrawler();

        $button = $crawler->selectButton($name);

        Assert::assertCount(1, $button);
    }

    #[Then('I see a link with name :name')]
    public function iSeeALinkWithName(string $name): void
    {
        $crawler = $this->client->getCrawler();

        $button = $crawler->selectLink($name);

        Assert::assertCount(1, $button);
    }

    #[Then('I see a link :name to :path')]
    public function iSeeALinkTo(string $name, string $path): void
    {
        $links = $this->client->getCrawler()->selectLink($name);

        Assert::assertCount(1, $links);
        Assert::assertSame($this->client->resolvePath($path), $links->attr('href'));
    }

    #[Then('I see a link to :path')]
    public function iSeeALinkToPath(string $path): void
    {
        Assert::assertGreaterThan(0, $this->client->getCrawler()->filter('a[href="' . $this->client->resolvePath($path) . '"]')->count());
    }

    #[Then('I do not see a link to :path')]
    public function iDoNotSeeALinkToPath(string $path): void
    {
        Assert::assertCount(0, $this->client->getCrawler()->filter('a[href="' . $this->client->resolvePath($path) . '"]'));
    }

    #[Then('I do not see a link with name :name')]
    public function iDoNotSeeALinkWithName(string $name): void
    {
        Assert::assertCount(0, $this->client->getCrawler()->selectLink($name));
    }

    #[Then('I see a link with title :title')]
    public function iSeeALinkWithTitle(string $title): void
    {
        Assert::assertCount(1, $this->client->getCrawler()->filterXPath($this->visibleLinkWithTitleXPath($title)));
    }

    #[Then('I see :count links with title :title')]
    public function iSeeLinksWithTitle(int $count, string $title): void
    {
        Assert::assertCount($count, $this->client->getCrawler()->filterXPath($this->visibleLinkWithTitleXPath($title)));
    }

    #[Then('I do not see a link with title :title')]
    public function iDoNotSeeALinkWithTitle(string $title): void
    {
        Assert::assertCount(0, $this->client->getCrawler()->filterXPath($this->visibleLinkWithTitleXPath($title)));
    }

    #[Then('I see a table with :rows rows')]
    public function iSeeATableWithRows(int $rows): void
    {
        $crawler = $this->client->getCrawler();

        $nodes = $crawler->filter('table:not(.keyboard-shortcuts__table) tr');

        Assert::assertCount($rows, $nodes);
    }

    #[Then('I see a JSON that should be equal to:')]
    public function iSeeAJsonThatShouldBeEqualTo(PyStringNode $content): void
    {
        $expected = json_encode(json_decode((string) $content), JSON_PRETTY_PRINT);

        $response = $this->client->getResponse()->getContent();

        Assert::assertNotFalse($response);

        $jsonResponse = json_decode($response, true);

        Assert::assertNotFalse($jsonResponse);

        $actual = json_encode($jsonResponse, JSON_PRETTY_PRINT);

        Assert::assertEquals($expected, $actual);
    }

    #[Then('I see a JSON that should be similar to:')]
    public function iSeeAJsonThatShouldBeSimilarTo(PyStringNode $content): void
    {
        $expected = json_decode((string) $content);
        $response = $this->client->getResponse()->getContent();

        Assert::assertNotFalse($response);

        $actual = json_decode($response, true);

        foreach ($expected as $attr => $value) {
            Assert::assertTrue(isset($actual->$attr) || isset($actual[$attr]));
        }
    }

    #[Then('I see a text :text')]
    public function iSeeAText(string $text): void
    {
        $response = $this->client->getResponse()->getContent();

        Assert::assertNotFalse($response);

        Assert::assertStringContainsString($text, $response);
    }

    #[Then('I do not see a text :text')]
    public function iDoNotSeeAText(string $text): void
    {
        $response = $this->client->getResponse()->getContent();

        Assert::assertNotFalse($response);

        Assert::assertStringNotContainsString($text, $response);
    }

    #[Then('I see a text :first before a text :second')]
    public function iSeeATextBeforeAText(string $first, string $second): void
    {
        $response = $this->client->getResponse()->getContent();

        Assert::assertNotFalse($response);

        $firstPosition = strpos($response, $first);
        $secondPosition = strpos($response, $second);

        Assert::assertNotFalse($firstPosition, sprintf('Text "%s" not found', $first));
        Assert::assertNotFalse($secondPosition, sprintf('Text "%s" not found', $second));
        Assert::assertLessThan($secondPosition, $firstPosition);
    }

    #[Then('I see :count times the text :text')]
    public function iSeeTimesTheText(int $count, string $text): void
    {
        $response = $this->client->getResponse()->getContent();

        Assert::assertNotFalse($response);

        Assert::assertSame($count, substr_count($response, $text));
    }

    private function visibleLinkWithTitleXPath(string $title): string
    {
        return sprintf(
            "//a[@title=%s and not(contains(concat(' ', normalize-space(@class), ' '), ' d-none '))]",
            Crawler::xpathLiteral($title),
        );
    }
}
