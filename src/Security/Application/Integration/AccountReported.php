<?php

declare(strict_types=1);

namespace App\Security\Application\Integration;

use App\Security\Domain\Model\Account\Account;
use App\Shared\Application\Integration\IntegrationEvent;

final readonly class AccountReported implements IntegrationEvent
{
    public function __construct(
        public string $accountId,
        public ?string $accountRef,
        public string $name,
        public bool $active,
        public string $type,
        public ?string $consultantAccountId,
    ) {}

    public static function fromAccount(Account $account): self
    {
        $consultantAccountId = $account->consultantAccountId();

        return new self(
            accountId: (string) $account->id(),
            accountRef: $account->accountRef(),
            name: $account->name(),
            active: $account->isActive() && !$account->isRemoved(),
            type: $account->type()->value,
            consultantAccountId: null === $consultantAccountId ? null : (string) $consultantAccountId,
        );
    }

    public static function type(): string
    {
        return 'platform.account.reported';
    }

    public static function version(): int
    {
        return 1;
    }

    public function aggregateId(): string
    {
        return $this->accountId;
    }

    public function accountRef(): ?string
    {
        return $this->accountRef;
    }

    public function payload(): array
    {
        return [
            'accountId' => $this->accountId,
            'accountRef' => $this->accountRef,
            'name' => $this->name,
            'active' => $this->active,
            'type' => $this->type,
            'consultantAccountId' => $this->consultantAccountId,
        ];
    }
}
