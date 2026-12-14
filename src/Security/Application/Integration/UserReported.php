<?php

declare(strict_types=1);

namespace App\Security\Application\Integration;

use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Integration\IntegrationEvent;

final readonly class UserReported implements IntegrationEvent
{
    /**
     * @param list<string> $roles
     */
    public function __construct(
        public string $userId,
        public ?string $userRef,
        public string $accountId,
        public ?string $accountRef,
        public string $username,
        public array $roles,
        public bool $active,
    ) {}

    /**
     * @param list<Role> $catalog
     */
    public static function fromUser(User $user, Account $account, array $catalog): self
    {
        $roles = [];

        foreach ($catalog as $role) {
            if ($user->hasRole($role)) {
                $roles[] = $role->value;
            }
        }

        return new self(
            userId: (string) $user->id(),
            userRef: $user->userRef(),
            accountId: (string) $account->id(),
            accountRef: $account->accountRef(),
            username: $user->username(),
            roles: $roles,
            active: !$user->isRemoved(),
        );
    }

    public static function type(): string
    {
        return 'platform.user.reported';
    }

    public static function version(): int
    {
        return 1;
    }

    public function aggregateId(): string
    {
        return $this->userId;
    }

    public function accountRef(): ?string
    {
        return $this->accountRef;
    }

    public function payload(): array
    {
        return [
            'userId' => $this->userId,
            'userRef' => $this->userRef,
            'accountId' => $this->accountId,
            'username' => $this->username,
            'roles' => $this->roles,
            'active' => $this->active,
        ];
    }
}
