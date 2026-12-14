<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant\Domain\Model\Conversation;

use App\Assistant\Domain\Model\Conversation\Conversation;
use App\Assistant\Domain\Model\Conversation\ConversationFilter;
use App\Assistant\Domain\Model\Conversation\ConversationRepository;
use App\Assistant\Domain\Model\Conversation\MessageId;
use App\Assistant\Domain\Model\Conversation\MessageStatus;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class ConversationRepositoryTest extends KernelTestCase
{
    public function testAddsFindsAndRemovesAConversation(): void
    {
        $repository = $this->createSUT();
        $messageId = MessageId::generate();
        $conversation = ConversationMother::waitingForAnswer(UserMother::adminUser()->id(), $messageId);

        $this->assertNull($repository->find($conversation->id()));

        $repository->add($conversation);
        $this->clear();

        $this->assertNotNull($repository->find($conversation->id()));
        $this->assertSame(MessageStatus::Pending, $repository->messageStatusOf($messageId));
        $this->assertNull($repository->messageStatusOf(MessageId::generate()));

        $repository->remove($conversation);
        $this->clear();

        $this->assertNull($repository->find($conversation->id()));
    }

    public function testFiltersTheConversationsWithAPendingMessageOlderThanALimit(): void
    {
        $repository = $this->createSUT();
        $userId = UserMother::adminUser()->id();
        $stale = ConversationMother::waitingForAnswer($userId, now: new \DateTimeImmutable('2026-11-11 09:00:00'));
        $fresh = ConversationMother::waitingForAnswer($userId, now: new \DateTimeImmutable('2026-11-11 09:58:00'));
        $answered = ConversationMother::answered($userId, now: new \DateTimeImmutable('2026-11-11 09:00:00'));

        foreach ([$stale, $fresh, $answered] as $conversation) {
            $repository->add($conversation);
        }
        $this->clear();

        $found = $repository->findByFilter(new ConversationFilter(pendingMessageBefore: new \DateTimeImmutable('2026-11-11 09:50:00'), limit: 0));

        $this->assertSame([(string) $stale->id()], array_map(static fn(Conversation $conversation): string => (string) $conversation->id(), $found));
    }

    protected function clear(): void {}

    abstract protected function createSUT(): ConversationRepository;
}
