<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\User;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class UserReferenceLinked extends DomainEvent
{
    protected static string $eventName = 'userReferenceLinked';

    public function __construct(
        private readonly UserId $userId,
        private readonly string $userRef,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function userRef(): string
    {
        return $this->userRef;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->userId;
    }

    /**
     * @return array{userId: string, userRef: string}
     */
    public function payload(): array
    {
        return [
            'userId' => (string) $this->userId,
            'userRef' => $this->userRef,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new UserReferenceLinked(
            userId: new UserId($payload['userId'] ?? ''),
            userRef: $payload['userRef'] ?? '',
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
