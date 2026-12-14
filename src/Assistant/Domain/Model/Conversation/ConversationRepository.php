<?php

declare(strict_types=1);

namespace App\Assistant\Domain\Model\Conversation;

interface ConversationRepository
{
    public function find(ConversationId $id): ?Conversation;

    /** @throws ConversationBusyException */
    public function add(Conversation $conversation): void;

    public function messageStatusOf(MessageId $id): ?MessageStatus;

    public function remove(Conversation $conversation): void;

    /** @return list<Conversation> */
    public function findByFilter(ConversationFilter $filter): array;

    public function totalResultsByFilter(ConversationFilter $filter): int;
}
