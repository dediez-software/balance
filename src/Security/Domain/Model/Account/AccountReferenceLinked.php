<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\Account;

use App\Security\Domain\DomainEvent;
use App\Shared\Domain\Event\DomainEventId;
use App\Shared\Domain\Model\AggregateRootId;

final class AccountReferenceLinked extends DomainEvent
{
    protected static string $eventName = 'accountReferenceLinked';

    public function __construct(
        private readonly AccountId $accountId,
        private readonly string $accountRef,
        ?DomainEventId $id = null,
        ?\DateTimeImmutable $occurredOn = null,
    ) {
        parent::__construct($id, $occurredOn);
    }

    public function accountId(): AccountId
    {
        return $this->accountId;
    }

    public function accountRef(): string
    {
        return $this->accountRef;
    }

    public function aggregateRootId(): AggregateRootId
    {
        return $this->accountId;
    }

    public function payload(): array
    {
        return [
            'accountId' => (string) $this->accountId,
            'accountRef' => $this->accountRef,
        ];
    }

    public static function rebuildFromPayload(
        DomainEventId $id,
        \DateTimeImmutable $occurredOn,
        array $payload = [],
    ): static {
        return new AccountReferenceLinked(
            accountId: new AccountId($payload['accountId']),
            accountRef: $payload['accountRef'],
            id: $id,
            occurredOn: $occurredOn,
        );
    }
}
