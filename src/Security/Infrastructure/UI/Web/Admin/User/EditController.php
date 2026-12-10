<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\UI\Web\Admin\User;

use App\Security\Application\Action;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Application\User\UpdateProfile\UpdateProfileRequest;
use App\Security\Application\User\UpdateProfile\UpdateProfileService;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\UserRepository;
use App\Security\Infrastructure\Symfony\Form\AdminEditUserType;
use App\Security\Infrastructure\Symfony\Form\EditUser;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Security\Infrastructure\UI\Web\User\EditUserTrait;
use App\Security\Infrastructure\UI\Web\User\GetUserFromIdTrait;
use App\Shared\Domain\Model\Locale\Locale;
use App\Shared\Infrastructure\UI\Web\CRUD\EditTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/users/edit/{userId}', name: 'admin_users_edit')]
#[IsGranted('ROLE_ADMIN')]
class EditController extends AbstractController
{
    use GetUserFromIdTrait;
    use EditUserTrait;
    use EditTrait;

    public function __invoke(
        string $userId,
        LoggedUser $loggedUser,
        UserRepository $userRepository,
        UpdateProfileService $updateProfile,
        Request $request,
        ReplicaManagementPolicy $replicaPolicy,
    ): Response {
        $user = $this->getUserFromId($userId, $userRepository);

        $this->denyAccessUnlessGranted(Action::Edit->value, $user);

        $performBy = $loggedUser();

        $lockedRoles = $replicaPolicy->lockedRolesFor($user);

        $form = $this->createForm(AdminEditUserType::class, new EditUser($user->roles(), $user->preferredLocale()), [
            'locked_roles' => $lockedRoles,
        ]);

        /** @var Role[] $manageableRoles */
        $manageableRoles = array_values($form->get('roles')->getConfig()->getOption('choices'));

        try {
            $needsRedirect = $this->edit($request, $form, function ($form) use ($user, $performBy, $updateProfile, $manageableRoles): void {
                $this->updateRoles($user, $form->get('roles')->getData(), $manageableRoles, $performBy);

                /** @var Locale|null $preferredLocale */
                $preferredLocale = $form->get('preferredLocale')->getData() ?: null;

                if ($preferredLocale instanceof Locale) {
                    $updateProfile(new UpdateProfileRequest(userId: $user->id(), preferredLocale: $preferredLocale), $performBy);
                }
            });

            if ($needsRedirect) {
                return $this->redirectToRoute('admin_users');
            }
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('@security/admin/users/edit.html.twig', [
            'user' => $user,
            'form' => $form->createView(),
            'lockedRoles' => $lockedRoles,
        ]);
    }
}
