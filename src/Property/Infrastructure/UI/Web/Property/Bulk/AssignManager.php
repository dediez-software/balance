<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\UI\Web\Property\Bulk;

use App\Property\Application\Property\AssignManagers\AssignPropertyManagersRequest;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Infrastructure\UI\Web\Bulk\BulkAction;
use App\Shared\Infrastructure\UI\Web\Bulk\BulkRequest;
use Symfony\Component\Translation\TranslatableMessage;

class AssignManager implements BulkAction
{
    public function id(): string
    {
        return 'assign-manager';
    }

    public function name(): string|TranslatableMessage
    {
        return new TranslatableMessage('Asignar gestor');
    }

    public function commands(BulkRequest $request): array
    {
        if (0 === count($request->elements)) {
            return [];
        }

        if (!$request instanceof BulkManagedPropertyRequest) {
            throw new \RuntimeException('Invalid BulkRequest sent!');
        }

        if (!$request->managerId instanceof UserId) {
            return [];
        }

        $commands = [];

        foreach ($request->elements as $property) {
            if (null === $property) {
                continue;
            }

            $commands[] = new AssignPropertyManagersRequest(
                propertyId: $property->id(),
                managerIds: [...$property->managerIds(), $request->managerId],
            );
        }

        return $commands;
    }

    public function success(Command $command): TranslatableMessage
    {
        assert($command instanceof AssignPropertyManagersRequest);

        return new TranslatableMessage('Se ha asignado el gestor a la propiedad {id}', ['{id}' => $command->propertyId]);
    }

    public function failure(Command $command): TranslatableMessage
    {
        assert($command instanceof AssignPropertyManagersRequest);

        return new TranslatableMessage('No se ha podido asignar el gestor a la propiedad {id}', ['{id}' => $command->propertyId]);
    }
}
