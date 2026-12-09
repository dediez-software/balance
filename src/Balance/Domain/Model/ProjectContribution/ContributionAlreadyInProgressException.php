<?php

declare(strict_types=1);

namespace App\Balance\Domain\Model\ProjectContribution;

class ContributionAlreadyInProgressException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('A contribution for this origin is already in progress.', 409);
    }
}
