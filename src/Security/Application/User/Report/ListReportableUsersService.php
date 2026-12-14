<?php

declare(strict_types=1);

namespace App\Security\Application\User\Report;

use App\Security\Application\Action;
use App\Security\Application\User\UserAuthorizer;
use App\Security\Domain\Model\Account\AccountFilter;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Security\Domain\Model\User\UserRepository;

class ListReportableUsersService
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly AccountRepository $accountRepository,
        private readonly UserAuthorizer $authorizer,
    ) {}

    public function __invoke(ListReportableUsersRequest $request, User $performBy): ListReportableUsersResponse
    {
        $this->authorizer->denyUnlessCanDoThat(new User(UserId::generate()), Action::List, $performBy);

        $users = [];

        foreach ($this->accountRepository->findByFilter(new AccountFilter(limit: 0)) as $account) {
            foreach ($this->userRepository->findByAccountId($account->id()) as $user) {
                $users[] = ['user' => $user, 'account' => $account];
            }
        }

        return new ListReportableUsersResponse($users);
    }
}
