<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\UI\Web\Navigation;

use App\Security\Domain\Model\User\User;

interface UserNodeProvider
{
    /** @return list<Node> */
    public function nodes(?User $user = null): array;
}
