<?php

declare(strict_types=1);

namespace App\Balance\Infrastructure\UI\Web\AccountProject;

use App\Balance\Application\AccountProject\Deselect\DeselectProjectRequest;
use App\Balance\Application\AccountProject\Deselect\DeselectProjectService;
use App\Balance\Domain\Model\AccountProject\ProjectHasAvailableCreditsException;
use App\Balance\Domain\Model\Project\ProjectRepository;
use App\Balance\Infrastructure\UI\Web\Project\GetProjectFromIdTrait;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Symfony\Security\LoggedAccount;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CsrfProtected;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/projects/{projectId}/deselect', name: 'projects_deselect')]
#[CsrfProtected('project-deselect')]
class DeselectController extends AbstractController
{
    use GetProjectFromIdTrait;

    public function __invoke(
        string $projectId,
        ProjectRepository $projectRepository,
        DeselectProjectService $deselectProject,
        LoggedUser $loggedUser,
        LoggedAccount $loggedAccount,
        TranslatorInterface $translator,
    ): Response {
        $project = $this->getProjectFromId($projectId, $projectRepository);

        $account = $loggedAccount();

        if (null == $account) {
            throw $this->createAccessDeniedException($translator->trans('Debes pertenecer a una cuenta para poder acceder'));
        }

        try {
            $deselectProject(new DeselectProjectRequest($account->id(), $project->id()), $loggedUser());

            $this->addFlash('success', new TranslatableMessage('Se ha retirado el proyecto {project} de su cuenta', ['{project}' => $project->name()]));
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        } catch (ProjectHasAvailableCreditsException) {
            $this->addFlash('danger', new TranslatableMessage('No se puede retirar el proyecto {project}: la cuenta tiene toneladas disponibles', ['{project}' => $project->name()]));
        } catch (\Exception) {
            $this->addFlash('danger', new TranslatableMessage('No se ha podido retirar el proyecto {project}', ['{project}' => $project->name()]));
        }

        return $this->redirectToRoute('projects_view', ['projectId' => $project->id()]);
    }
}
