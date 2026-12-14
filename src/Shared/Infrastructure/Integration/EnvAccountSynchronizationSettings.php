<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Integration;

use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Application\Integration\AccountSynchronizationSettings;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\When;

#[AsAlias(AccountSynchronizationSettings::class)]
#[When(env: 'dev')]
#[When(env: 'prod')]
final readonly class EnvAccountSynchronizationSettings implements AccountSynchronizationSettings
{
    public function __construct(
        #[Autowire(param: 'shared.integration.account_synchronization_mode')]
        private AccountSynchronizationMode $mode,
        #[Autowire(param: 'shared.integration.account_synchronization_source')]
        private string $source,
    ) {}

    public function mode(): AccountSynchronizationMode
    {
        return $this->mode;
    }

    public function source(): string
    {
        return $this->source;
    }
}
