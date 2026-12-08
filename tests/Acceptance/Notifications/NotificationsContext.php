<?php

declare(strict_types=1);

namespace App\Tests\Acceptance\Notifications;

use App\Notifications\Domain\Model\Notification\Notification;
use App\Notifications\Domain\Model\Notification\NotificationFilter;
use App\Notifications\Domain\Model\Notification\NotificationId;
use App\Notifications\Domain\Model\Notification\NotificationRepository;
use App\Security\Domain\Model\User\UserRepository;
use App\Shared\Infrastructure\Messenger\DeferredMessage;
use App\Shared\Infrastructure\Messenger\DeferredMessageHandler;
use App\Shared\Infrastructure\Symfony\Event\KernelRequestListener;
use App\Tests\Acceptance\Shared\AcceptanceClient;
use App\Tests\Unit\Notifications\Domain\Model\Notification\NotificationMother;
use Behat\Behat\Context\Context;
use Behat\Behat\Hook\Scope\AfterScenarioScope;
use Behat\Hook\AfterScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class NotificationsContext implements Context
{
    private AcceptanceClient $client;

    public function __construct(KernelBrowser $kernelBrowser)
    {
        $this->client = AcceptanceClient::instance($kernelBrowser);
    }

    #[AfterScenario]
    public function after(AfterScenarioScope $scope): void
    {
        $this->client->reset();
    }

    private function getNotificationRepository(): NotificationRepository
    {
        return $this->client->getContainer()->get(NotificationRepository::class);
    }

    private function getUserRepository(): UserRepository
    {
        return $this->client->getContainer()->get(UserRepository::class);
    }

    #[When('the queued notification deliveries are processed')]
    public function theQueuedNotificationDeliveriesAreProcessed(): void
    {
        $container = $this->client->getContainer();
        $container->get(KernelRequestListener::class);
        $handler = $container->get(DeferredMessageHandler::class);

        /** @var InMemoryTransport[] $transports */
        $transports = [$container->get('messenger.transport.async'), $container->get('messenger.transport.async_low')];
        foreach ($transports as $transport) {
            Assert::assertInstanceOf(InMemoryTransport::class, $transport);
        }

        $processed = 0;

        do {
            $envelopes = [];
            foreach ($transports as $transport) {
                $envelopes = [...$envelopes, ...$transport->getSent()];
                $transport->reset();
            }

            foreach ($envelopes as $envelope) {
                $message = $envelope->getMessage();

                if ($message instanceof DeferredMessage) {
                    $handler($message);
                }
            }

            $processed += count($envelopes);
        } while ([] !== $envelopes && $processed < 50);
    }

    #[Given('notification with id :notificationId for user :username exists')]
    public function notificationWithIdForUserExists(string $notificationId, string $username): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user, sprintf('User "%s" not found', $username));

        $notification = NotificationMother::fromIdAndRecipient($notificationId, $user->id());

        $this->getNotificationRepository()->add($notification);
    }

    #[Given('notification with id :notificationId for user :username linking to :target exists')]
    public function notificationWithIdForUserLinkingToExists(string $notificationId, string $username, string $target): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user, sprintf('User "%s" not found', $username));

        $notification = NotificationMother::from(
            recipientId: $user->id(),
            body: sprintf('<p>Cuerpo <a href="%s">Ver</a></p>', $target),
            id: new NotificationId($notificationId),
        );

        $this->getNotificationRepository()->add($notification);
    }

    #[Given('notification with id :notificationId for user :username sent by :sender with body :body exists')]
    public function notificationWithIdForUserSentByWithBodyExists(string $notificationId, string $username, string $sender, string $body): void
    {
        $user = $this->getUserRepository()->findByUsername($username);
        $sentBy = $this->getUserRepository()->findByUsername($sender);

        Assert::assertNotNull($user, sprintf('User "%s" not found', $username));
        Assert::assertNotNull($sentBy, sprintf('User "%s" not found', $sender));

        $notification = NotificationMother::from(
            recipientId: $user->id(),
            body: $body,
            sentBy: $sentBy->id(),
            id: new NotificationId($notificationId),
        );

        $this->getNotificationRepository()->add($notification);
    }

    #[Given('notification with id :notificationId for user :username with body :body exists')]
    public function notificationWithIdForUserWithBodyExists(string $notificationId, string $username, string $body): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user, sprintf('User "%s" not found', $username));

        $notification = NotificationMother::from(
            recipientId: $user->id(),
            body: $body,
            id: new NotificationId($notificationId),
        );

        $this->getNotificationRepository()->add($notification);
    }

    #[Given('notification with id :notificationId for user :username is read')]
    public function notificationWithIdForUserIsRead(string $notificationId, string $username): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user, sprintf('User "%s" not found', $username));

        $notification = NotificationMother::fromIdAndRecipient($notificationId, $user->id());
        $notification->markAsRead();

        $this->getNotificationRepository()->add($notification);
    }

    #[When('I send the bulk form with elements :elements and action :action')]
    public function iSendTheBulkFormWithElementsAndAction(string $elements, string $action): void
    {
        $form = $this->client->getCrawler()->selectButton('Realizar')->form();

        $values = $form->getPhpValues();
        $values['bulk']['elements'] = explode(',', $elements);
        $values['bulk']['action'] = $action;

        $this->client->requestWithFiles('POST', $form->getUri(), $values);
    }

    #[Then('notification with id :notificationId is read')]
    public function notificationWithIdIsRead(string $notificationId): void
    {
        $notification = $this->getNotificationRepository()->find(NotificationId::fromString($notificationId));

        Assert::assertNotNull($notification, sprintf('Notification "%s" not found', $notificationId));
        Assert::assertTrue($notification->isRead());
    }

    #[Then('notification with id :notificationId is not read')]
    public function notificationWithIdIsNotRead(string $notificationId): void
    {
        $notification = $this->getNotificationRepository()->find(NotificationId::fromString($notificationId));

        Assert::assertNotNull($notification, sprintf('Notification "%s" not found', $notificationId));
        Assert::assertFalse($notification->isRead());
    }

    #[Then('notification with id :notificationId does not exist')]
    public function notificationWithIdDoesNotExist(string $notificationId): void
    {
        Assert::assertNull($this->getNotificationRepository()->find(NotificationId::fromString($notificationId)));
    }

    #[Then('notification with id :notificationId exists')]
    public function notificationWithIdExists(string $notificationId): void
    {
        Assert::assertNotNull($this->getNotificationRepository()->find(NotificationId::fromString($notificationId)));
    }

    #[Then('user :username has :count notifications with subject :subject')]
    public function userHasNotificationsWithSubject(string $username, int $count, string $subject): void
    {
        $user = $this->getUserRepository()->findByUsername($username);

        Assert::assertNotNull($user, sprintf('User "%s" not found', $username));

        $notifications = array_filter(
            $this->getNotificationRepository()->findByFilter(new NotificationFilter(recipientId: $user->id(), limit: 0)),
            static fn(Notification $notification): bool => $notification->subject() === $subject,
        );

        Assert::assertCount($count, $notifications);
    }
}
