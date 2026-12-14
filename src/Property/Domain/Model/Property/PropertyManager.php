<?php

declare(strict_types=1);

namespace App\Property\Domain\Model\Property;

use App\Security\Domain\Model\User\UserId;

class PropertyManager
{
    public function __construct(
        private Property $property,
        private UserId $userId,
        private \DateTimeImmutable $assignedAt,
        private ?int $id = null,
    ) {}

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function assignedAt(): \DateTimeImmutable
    {
        return $this->assignedAt;
    }
}
