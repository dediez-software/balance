<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Report;

use App\Security\Application\Account\AccountAuthorizer;
use App\Security\Application\Action;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountFilter;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\User;

class ListReportableAccountsService
{
    public function __construct(private readonly AccountRepository $repository, private readonly AccountAuthorizer $authorizer) {}

    public function __invoke(ListReportableAccountsRequest $request, User $user): ListReportableAccountsResponse
    {
        $this->authorizer->denyUnlessCanDoThat(new Account(AccountId::generate()), Action::List, $user);

        return new ListReportableAccountsResponse([
            ...$this->repository->findByFilter(new AccountFilter(consultant: true, limit: 0)),
            ...$this->repository->findByFilter(new AccountFilter(consultant: false, limit: 0)),
        ]);
    }
}
