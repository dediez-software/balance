<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\UI\Web\Admin\Company;

use App\Property\Application\Company\Register\RegisterCompanyService;
use App\Property\Domain\Model\Company\Company;
use App\Property\Domain\Model\Company\CompanyId;
use App\Property\Infrastructure\Symfony\Form\AdminRegisterCompanyType;
use App\Security\Application\Action as SecurityAction;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CRUD\RegisterTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

#[Route('/admin/companies/register', name: 'admin_companies_register')]
#[IsGranted('ROLE_ADMIN')]
class RegisterController extends AbstractController
{
    use RegisterTrait;

    public function __invoke(RegisterCompanyService $registerCompany, LoggedUser $loggedUser, Request $request): Response
    {
        $this->denyAccessUnlessGranted(SecurityAction::Register->value, new Company(CompanyId::generate()));

        $form = $this->createForm(AdminRegisterCompanyType::class);

        try {
            $needsRedirect = $this->register($request, $form, function ($form) use ($registerCompany, $loggedUser) {
                $registerRequest = $form->getData();

                $response = $registerCompany($registerRequest, $loggedUser());

                $this->addFlash('success', new TranslatableMessage('Empresa creada correctamente: {name}', ['{name}' => $response->name]));

                return true;
            });

            if ($needsRedirect) {
                return $this->redirectToRoute('admin_companies');
            }
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        return $this->render('@property/admin/companies/register.html.twig', [
            'form' => $form->createView(),
        ]);
    }
}
