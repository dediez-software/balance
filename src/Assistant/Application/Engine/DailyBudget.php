<?php

declare(strict_types=1);

namespace App\Assistant\Application\Engine;

use App\Assistant\Application\AssistantSettings;
use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryRepository;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Clock\Clock;

class DailyBudget
{
    public function __construct(
        private readonly UsageEntryRepository $entries,
        private readonly AssistantSettings $settings,
        private readonly Clock $clock,
    ) {}

    public function spentToday(User $user): string
    {
        return $this->entries->costOfUserSince($user->id(), $this->clock->now()->setTime(0, 0));
    }

    public function limit(): string
    {
        return AssistantUsage::formatCost((float) $this->settings->dailyCostLimitUsd);
    }

    public function assertAvailable(User $user): void
    {
        if ($this->settings->hasDailyLimit() && (float) $this->spentToday($user) >= (float) $this->settings->dailyCostLimitUsd) {
            throw new DailyLimitReachedException();
        }
    }
}
