<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Shared;

use App\Shared\Application\CommandBus\CommandBusDispatcher;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Infrastructure\Symfony\Event\EmailListener;
use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\BeforeScenarioScope;
use Behat\Hook\BeforeScenario;
use Behat\Step\Then;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Mime\Email;

/**
 * This context class contains the definitions of the steps used by the demo
 * feature file. Learn how to get started with Behat and BDD on Behat's website.
 *
 * @see http://behat.org/en/latest/quick_start.html
 */
final readonly class MailContext implements Context
{
    public function __construct(private KernelInterface $kernel) {}

    #[BeforeScenario]
    public function after(BeforeScenarioScope $scope): void
    {
        $this->getEmailListener()->reset();

        DomainEventPublisher::instance()->clearPending();
        DomainEventPublisher::instance()->reset();
        CommandBusDispatcher::instance()->reset();
    }

    private function getEmailListener(): EmailListener
    {
        return $this->kernel->getContainer()->get(EmailListener::class);
    }

    #[Then('I received an email with subject :subject to :address')]
    public function iReceivedAnEmailWithSubjectTo(string $subject, string $address): void
    {
        $messages = $this->getEmailListener()->getMessages();

        Assert::assertGreaterThanOrEqual(1, count($messages));

        /** @var Email $lastMessage */
        $lastMessage = $messages[count($messages) - 1];

        Assert::assertInstanceOf(Email::class, $lastMessage, 'El mensaje no es una instancia de Symfony\Component\Mime\Email.');

        Assert::assertEquals($address, $lastMessage->getTo()[0]->getAddress());
        Assert::assertEquals($subject, $lastMessage->getSubject());
    }

    #[Then('the email with subject :subject to :address contains :text')]
    public function theEmailWithSubjectToContains(string $subject, string $address, string $text): void
    {
        Assert::assertStringContainsString($text, $this->htmlBodyOf($subject, $address));
    }

    #[Then('the email with subject :subject to :address does not contain :text')]
    public function theEmailWithSubjectToDoesNotContain(string $subject, string $address, string $text): void
    {
        Assert::assertStringNotContainsString($text, $this->htmlBodyOf($subject, $address));
    }

    #[Then(':count emails with subject :subject were sent to :address')]
    public function emailsWithSubjectWereSentTo(int $count, string $subject, string $address): void
    {
        $sent = array_filter(
            $this->getEmailListener()->getMessages(),
            static fn(mixed $message): bool => $message instanceof Email
                && $subject === $message->getSubject()
                && $address === ($message->getTo()[0] ?? null)?->getAddress(),
        );

        Assert::assertCount($count, $sent);
    }

    private function htmlBodyOf(string $subject, string $address): string
    {
        $sent = array_values(array_filter(
            $this->getEmailListener()->getMessages(),
            static fn(mixed $message): bool => $message instanceof Email
                && $subject === $message->getSubject()
                && $address === ($message->getTo()[0] ?? null)?->getAddress(),
        ));

        Assert::assertNotEmpty($sent, sprintf('No email with subject "%s" was sent to "%s"', $subject, $address));

        /** @var Email $email */
        $email = $sent[count($sent) - 1];

        return (string) $email->getHtmlBody();
    }
}
