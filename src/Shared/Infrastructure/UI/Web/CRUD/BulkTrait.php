<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\UI\Web\CRUD;

use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\CommandBusDispatcher;
use Psr\Log\LoggerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Service\Attribute\Required;

trait BulkTrait
{
    private ?LoggerInterface $bulkLogger = null;

    #[Required]
    public function setBulkLogger(LoggerInterface $logger): void
    {
        $this->bulkLogger = $logger;
    }

    /**
     * @param FormInterface<mixed> $bulkForm
     */
    public function bulkActions(Request $request, FormInterface $bulkForm, User $user): bool
    {
        $bulkForm->handleRequest($request);

        if ($bulkForm->isSubmitted() && $bulkForm->isValid()) {
            $bulkRequest = $bulkForm->getData();

            $commands = $bulkRequest->commands();

            if (0 === count($commands)) {
                $this->addFlash('danger', new TranslatableMessage('Debes seleccionar algún elemento sobre el que poder realizar la acción'));

                return true;
            }

            foreach ($commands as $command) {
                try {
                    CommandBusDispatcher::instance()
                        ->dispatch($command, $user)
                    ;

                    $this->addFlash('success', $bulkRequest->action->success($command));
                } catch (\Exception $e) {
                    $this->bulkLogger?->error('Bulk action failed', ['exception' => $e]);
                    $this->addFlash('danger', $bulkRequest->action->failure($command));
                }
            }

            return true;
        }

        if ($bulkForm->isSubmitted()) {
            if (!$bulkForm->get('elements')->isValid()) {
                $this->addFlash('danger', new TranslatableMessage('La selección ha cambiado; revisa los elementos y vuelve a intentarlo'));

                return true;
            }

            $this->addFlash('danger', new TranslatableMessage('No se ha podido realizar la acción; revisa el formulario y vuelve a intentarlo'));

            return true;
        }

        return false;
    }
}
