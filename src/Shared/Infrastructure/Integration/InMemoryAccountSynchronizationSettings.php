<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Integration;

use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Application\Integration\AccountSynchronizationSettings;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemoryAccountSynchronizationSettings implements AccountSynchronizationSettings
{
    public const string DEFAULT_SOURCE = 'bioscore-erp';

    public function __construct(
        private AccountSynchronizationMode $mode = AccountSynchronizationMode::Disabled,
        private readonly string $source = self::DEFAULT_SOURCE,
    ) {}

    public function mode(): AccountSynchronizationMode
    {
        return $this->mode;
    }

    public function source(): string
    {
        return $this->source;
    }

    public function changeMode(AccountSynchronizationMode $mode): void
    {
        $this->mode = $mode;
    }

    public function reset(): void
    {
        $this->mode = AccountSynchronizationMode::Disabled;
    }
}
