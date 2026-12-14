<?php

declare(strict_types=1);

namespace App\Assistant\Application\Usage\Record;

use App\Assistant\Application\Conversation\ConversationAuthorizer;
use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\Conversation\Conversation;
use App\Assistant\Domain\Model\Conversation\ConversationId;
use App\Assistant\Domain\Model\UsageEntry\UsageEntry;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryId;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryRepository;
use App\Security\Application\Action;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Clock\Clock;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class RecordUsageService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(
        private UsageEntryRepository $entries,
        private ConversationAuthorizer $authorizer,
        private Clock $clock,
    ) {}

    public function __invoke(RecordUsageRequest $request, User $user): RecordUsageResponse
    {
        $this->authorizer->denyUnlessCanDoThat(new Conversation(ConversationId::generate()), Action::Register, $user);

        if ($this->isEmpty($request->usage)) {
            return new RecordUsageResponse(null);
        }

        $entry = new UsageEntry(UsageEntryId::generate(), $user->id(), $request->source, $request->sourceId, $request->usage, $this->clock->now());

        $this->entries->add($entry);

        return new RecordUsageResponse($entry->id());
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof RecordUsageRequest;
    }

    private function isEmpty(AssistantUsage $usage): bool
    {
        return 0 === $usage->inputTokens() + $usage->outputTokens() + $usage->cacheReadTokens() + $usage->cacheCreationTokens()
            && (float) $usage->costUsd() <= 0.0;
    }
}
