<?php

declare(strict_types=1);

namespace App\Assistant\Domain\Model\ActionPlan;

interface ActionPlanRepository
{
    public function find(ActionPlanId $id): ?ActionPlan;

    /** @throws ActionPlanConcurrentlyModifiedException */
    public function add(ActionPlan $plan): void;

    public function statusOf(ActionPlanId $id): ?ActionPlanStatus;

    public function remove(ActionPlan $plan): void;

    /** @return list<ActionPlan> */
    public function findByFilter(ActionPlanFilter $filter): array;

    public function totalResultsByFilter(ActionPlanFilter $filter): int;
}
