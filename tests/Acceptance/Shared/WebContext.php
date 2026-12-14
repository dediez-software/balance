<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Shared;

use App\Security\Domain\Model\User\UserRepository;
use App\Security\Infrastructure\Symfony\Security\SecurityUser;
use App\Shared\Domain\Model\Geo\GeoBounds;
use App\Shared\Domain\Model\Geo\GeoPoint;
use App\Shared\Infrastructure\Timezone\CookieTimezoneProvider;
use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\LogoutException;

final class WebContext implements Context
{
    private readonly AcceptanceClient $client;

    /** @var array<string, string> */
    private array $files = [];

    /** @var list<string> */
    private array $checkboxes = [];

    /** @var list<string> */
    private array $uncheckedBoxes = [];

    /** @var array<string, string> */
    private array $unprefixedFields = [];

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

    private function getPlaceFinder(): AcceptancePlaceFinder
    {
        return $this->client->getContainer()->get(AcceptancePlaceFinder::class);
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

    #[Given('place :reference named :label at :latitude, :longitude exists')]
    public function placeNamedAtExists(string $reference, string $label, string $latitude, string $longitude): void
    {
        $this->getPlaceFinder()->add($reference, $label, (float) $latitude, (float) $longitude);
    }

    #[Given('place :reference named :label at :latitude, :longitude in country :iso and areas :areas exists')]
    public function placeNamedAtInCountryAndAreasExists(string $reference, string $label, string $latitude, string $longitude, string $iso, string $areas): void
    {
        $this->getPlaceFinder()->add(
            $reference,
            $label,
            (float) $latitude,
            (float) $longitude,
            areaNames: array_values(array_filter(array_map('trim', explode(',', $areas)))),
            countryCode: $iso,
        );
    }

    #[Given('region :reference named :name with bounds :south, :west, :north, :east exists')]
    public function regionNamedWithBoundsExists(string $reference, string $name, string $south, string $west, string $north, string $east): void
    {
        $this->getPlaceFinder()->add(
            $reference,
            $name,
            ((float) $south + (float) $north) / 2,
            ((float) $west + (float) $east) / 2,
            name: $name,
            viewport: new GeoBounds(new GeoPoint((float) $south, (float) $west), new GeoPoint((float) $north, (float) $east)),
            areaNames: [$name],
        );
    }

    #[Given('the places provider is disabled')]
    public function thePlacesProviderIsDisabled(): void
    {
        $this->getPlaceFinder()->disable();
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

    #[When('I go to :path with csrf token :tokenId as :parameter and header :name :value')]
    public function iGoToWithCsrfTokenAndHeader(string $path, string $tokenId, string $parameter, string $name, string $value): void
    {
        $token = $this->client->csrfToken($tokenId);
        $separator = str_contains($path, '?') ? '&' : '?';

        $this->client->request('GET', $path . $separator . $parameter . '=' . urlencode($token), [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_' . strtoupper(str_replace('-', '_', $name)) => $value,
        ]);
    }

    #[When('I go to :path from the same origin')]
    public function iGoToFromTheSameOrigin(string $path): void
    {
        $this->client->request('GET', $path, ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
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

    #[When('I click the link :name')]
    public function iClickTheLink(string $name): void
    {
        $link = $this->client->getCrawler()->selectLink($name);

        Assert::assertGreaterThan(0, $link->count());

        $this->client->request('GET', (string) $link->first()->attr('href'));
    }

    #[When('I make a POST request to :path')]
    public function iMakeAPostRequestTo(string $path): void
    {
        $this->client->request('POST', $path);
    }

    #[When('I click on link :text')]
    public function iClickOnLink(string $text): void
    {
        $crawler = $this->client->getCrawler();

        $link = $crawler->selectLink($text)->link();

        $this->client->click($link);
    }

    #[When('I click on the action :title')]
    public function iClickOnTheAction(string $title): void
    {
        $crawler = $this->client->getCrawler();

        $link = $crawler->filter(sprintf('a[title="%s"]', $title))->link();

        $this->client->click($link);
    }

    #[When('I follow redirect')]
    public function iFollowredirect(): void
    {
        $this->client->followRedirect();
    }

    #[When('I submit a form with :data and button :text')]
    public function iSubmitAFormWith(string $data, string $text): void
    {
        $this->submitForm($data, $text);
    }

    #[When('I submit a form with :data and button :text as an ajax request')]
    public function iSubmitAFormWithAsAnAjaxRequest(string $data, string $text): void
    {
        $this->submitForm($data, $text, ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    #[When('I submit a form with the forged field :name with values :values')]
    public function iSubmitAFormWithTheForgedField(string $name, string $values): void
    {
        $form = $this->client->getCrawler()->selectButton('Guardar')->form();

        $data = $form->getPhpValues();
        $data[$form->getNode()->getAttribute('name')][$name] = explode(',', $values);

        $this->client->request($form->getMethod(), $form->getUri(), $data);
    }

    /** @param array<string, string> $serverParameters */
    private function submitForm(string $data, string $text, array $serverParameters = []): void
    {
        $crawler = $this->client->getCrawler();

        $buttonCrawlerNode = $crawler->selectButton($text);
        $formData = $buttonCrawlerNode->form();
        $formName = $formData->getNode()->getAttribute('name');

        $arguments = explode('|', $data);

        foreach ($arguments as $argument) {
            if ('' === $argument) {
                continue;
            }

            [$name, $value] = explode(':', $argument);

            $key = '[' == $name[0] ? sprintf('%s%s', $formName, $name) : sprintf('%s[%s]', $formName, $name);

            if ('' !== $value && '[' == $value[0]) {
                $value = '[]' === $value ? [] : explode(',', substr($value, 1, -1));
            }

            $compoundField = $formData[$key];
            try {
                $formData[$key] = $value;
            } catch (\InvalidArgumentException $e) {
                if (!str_contains($e->getMessage(), 'compound field')) {
                    throw $e;
                }
                $values = is_array($value) ? $value : [$value];
                array_walk_recursive($compoundField, static function (mixed $field) use ($values): void {
                    if ($field instanceof ChoiceFormField && [] !== array_intersect($field->availableOptionValues(), $values)) {
                        $field->tick();
                    }
                });
            }
        }

        foreach ($this->unprefixedFields as $name => $value) {
            $formData[$name] = $value;
        }

        foreach ($this->checkboxes as $checkbox) {
            $field = $formData[$checkbox];
            assert($field instanceof ChoiceFormField);

            $field->tick();
        }

        foreach ($this->uncheckedBoxes as $checkbox) {
            $field = $formData[$checkbox];
            assert($field instanceof ChoiceFormField);

            $field->untick();
        }

        foreach ($this->files as $field => $path) {
            $key = '[' === $field[0] ? sprintf('%s%s', $formName, $field) : sprintf('%s[%s]', $formName, $field);

            $fileField = $formData[$key];
            assert($fileField instanceof FileFormField);

            $fileField->upload($path);
        }

        $this->client->submit($formData, $serverParameters);

        $this->files = [];
        $this->checkboxes = [];
        $this->uncheckedBoxes = [];
        $this->unprefixedFields = [];
    }

    #[When('I pick :value in the autocomplete :field')]
    public function iPickInTheAutocomplete(string $value, string $field): void
    {
        $select = $this->client->getCrawler()->filter(sprintf('select[name$="[%s]"]', $field))->getNode(0);

        Assert::assertNotNull($select);
        Assert::assertNotNull($select->ownerDocument);

        $option = $select->ownerDocument->createElement('option', $value);
        $option->setAttribute('value', $value);

        $select->appendChild($option);
    }

    #[When('I fill the unprefixed field :name with :value')]
    public function iFillTheUnprefixedField(string $name, string $value): void
    {
        $this->unprefixedFields[$name] = $value;
    }

    #[When('I tick the checkbox :name')]
    public function iTickTheCheckbox(string $name): void
    {
        $this->checkboxes[] = $name;
    }

    #[When('I untick the checkbox :name')]
    public function iUntickTheCheckbox(string $name): void
    {
        $this->uncheckedBoxes[] = $name;
    }

    #[When('I attach the file :path to :field')]
    public function iAttachTheFileTo(string $path, string $field): void
    {
        $this->files[$field] = $path;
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

    #[Then('I am redirected to route :name')]
    public function iAmRedirectedToRoute(string $name): void
    {
        $this->client->followRedirect();

        Assert::assertEquals($name, $this->client->getRequest()->attributes->get('_route'));
    }

    #[Then('the current route should be :name')]
    public function theCurrentRouteShouldBe(string $name): void
    {
        Assert::assertEquals($name, $this->client->getRequest()->attributes->get('_route'));
    }

    #[Then('I see a form')]
    public function iSeeAForm(): void
    {
        $crawler = $this->client->getCrawler();

        $forms = $crawler->filter('form')->reduce(
            static fn(Crawler $form): bool => null === $form->closest('.cookie-consent'),
        );

        Assert::assertCount(1, $forms);
    }

    #[Then('I see a form field :name')]
    public function iSeeAFormField(string $name): void
    {
        $crawler = $this->client->getCrawler();

        $field = $crawler->filter(sprintf('[name*="%s"]', $name));

        Assert::assertGreaterThan(0, $field->count(), sprintf('Form field "%s" not found in the page', $name));
    }

    #[Then('I do not see a form field :name')]
    public function iDoNotSeeAFormField(string $name): void
    {
        $crawler = $this->client->getCrawler();

        $field = $crawler->filter(sprintf('[name*="%s"]', $name));

        Assert::assertSame(0, $field->count(), sprintf('Form field "%s" found in the page', $name));
    }

    #[Then('I see a form field :name with value :value')]
    public function iSeeAFormFieldWithValue(string $name, string $value): void
    {
        $crawler = $this->client->getCrawler();

        $field = $crawler->filter(sprintf('[name*="%s"]', $name));

        Assert::assertGreaterThan(0, $field->count(), sprintf('Form field "%s" not found in the page', $name));

        $hasValue = 'select' === $field->nodeName()
            ? $field->filter(sprintf('option[selected][value="%s"]', $value))->count() > 0
            : $field->attr('value') === $value;

        Assert::assertTrue($hasValue, sprintf('Form field "%s" does not have value "%s"', $name, $value));
    }

    #[Then('I see an option :value in form field :name')]
    public function iSeeAnOptionInFormField(string $value, string $name): void
    {
        Assert::assertGreaterThan(0, $this->countOptionsWithValueOrText($name, $value), sprintf('Option "%s" not found in form field "%s"', $value, $name));
    }

    #[Then('I do not see an option :value in form field :name')]
    public function iDoNotSeeAnOptionInFormField(string $value, string $name): void
    {
        Assert::assertSame(0, $this->countOptionsWithValueOrText($name, $value), sprintf('Option "%s" found in form field "%s"', $value, $name));
    }

    #[Then('I see an option :value in form field :name with attribute :attribute :attributeValue')]
    public function iSeeAnOptionInFormFieldWithAttribute(string $value, string $name, string $attribute, string $attributeValue): void
    {
        $crawler = $this->client->getCrawler();

        $option = $crawler->filter(sprintf('[name*="%s"] option[value="%s"]', $name, $value));

        Assert::assertGreaterThan(0, $option->count(), sprintf('Option "%s" not found in form field "%s"', $value, $name));
        Assert::assertSame($attributeValue, $option->attr($attribute), sprintf('Option "%s" of form field "%s" does not have attribute "%s" with value "%s"', $value, $name, $attribute, $attributeValue));
    }

    #[Then('I see an option :value in form field :name without attribute :attribute')]
    public function iSeeAnOptionInFormFieldWithoutAttribute(string $value, string $name, string $attribute): void
    {
        $crawler = $this->client->getCrawler();

        $option = $crawler->filter(sprintf('[name*="%s"] option[value="%s"]', $name, $value));

        Assert::assertGreaterThan(0, $option->count(), sprintf('Option "%s" not found in form field "%s"', $value, $name));
        Assert::assertNull($option->attr($attribute), sprintf('Option "%s" of form field "%s" has attribute "%s"', $value, $name, $attribute));
    }

    #[Then('I see a button with name :name')]
    public function iSeeAButtonWithName(string $name): void
    {
        $crawler = $this->client->getCrawler();

        $button = $crawler->selectButton($name);

        Assert::assertCount(1, $button);
    }

    #[Then('I do not see a button with name :name')]
    public function iDoNotSeeAButtonWithName(string $name): void
    {
        Assert::assertCount(0, $this->client->getCrawler()->selectButton($name));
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

    #[Then('I see :first before :second')]
    public function iSeeBefore(string $first, string $second): void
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

    private function countOptionsWithValueOrText(string $name, string $value): int
    {
        return $this->client->getCrawler()
            ->filter(sprintf('[name*="%s"] option', $name))
            ->reduce(fn(Crawler $option): bool => $option->attr('value') === $value || trim($option->text()) === $value)
            ->count();
    }

    private function visibleLinkWithTitleXPath(string $title): string
    {
        return sprintf(
            "//a[@title=%s and not(contains(concat(' ', normalize-space(@class), ' '), ' d-none '))]",
            Crawler::xpathLiteral($title),
        );
    }
}
