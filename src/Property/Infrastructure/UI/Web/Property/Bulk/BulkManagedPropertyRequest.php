<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\UI\Web\Property\Bulk;

use App\Security\Domain\Model\User\UserId;
use App\Shared\Infrastructure\UI\Web\Bulk\BulkRequest;

final class BulkManagedPropertyRequest extends BulkRequest
{
    public ?UserId $managerId = null;
}
