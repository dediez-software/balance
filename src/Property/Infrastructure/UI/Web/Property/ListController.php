<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\UI\Web\Property;

use App\Property\Application\Property\List\ListPropertiesRequest;
use App\Property\Application\Property\List\ListPropertiesService;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Infrastructure\DataExchange\PropertiesExportationType;
use App\Property\Infrastructure\Symfony\Form\BulkPropertyType;
use App\Property\Infrastructure\Symfony\Form\ListPropertiesType;
use App\Property\Infrastructure\UI\Web\Property\Bulk\BulkManagedPropertyRequest;
use App\Security\Application\Account\DistributorPolicy;
use App\Security\Application\Action;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Symfony\Security\LoggedAccount;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\CRUD\BulkTrait;
use App\Shared\Infrastructure\UI\Web\CRUD\FilterTrait;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/properties', name: 'properties')]
class ListController extends AbstractController
{
    use FilterTrait;
    use BulkTrait;

    public function __invoke(
        LoggedUser $loggedUser,
        LoggedAccount $loggedAccount,
        ListPropertiesService $listProperties,
        DistributorPolicy $distributorPolicy,
        PropertiesExportationType $propertiesExportation,
        TranslatorInterface $translator,
        Request $request,
    ): Response {
        $account = $loggedAccount();

        if (null == $account) {
            throw $this->createAccessDeniedException($translator->trans('Debes pertenecer a una cuenta para poder acceder'));
        }

        try {
            [$filter, $form] = $this->filter($request, fn(): ListPropertiesRequest => new ListPropertiesRequest(
                accountId: $account->id(),
            ), ListPropertiesType::class);

            $response = $listProperties($filter, $loggedUser());
        } catch (UnauthorizedActionException $e) {
            throw $this->createAccessDeniedException($e->getMessage());
        }

        $canRegister = $this->isGranted(Action::Register->value, new Property(
            id: PropertyId::generate(),
            accountId: $account->id(),
        ));

        $bulkForm = null;

        if ($canRegister) {
            $bulkForm = $this->createForm(BulkPropertyType::class, new BulkManagedPropertyRequest(), [
                'elements' => $response->properties,
                'account_id' => $account->id(),
            ]);

            $needsRedirect = $this->bulkActions($request, $bulkForm, $loggedUser());

            if ($needsRedirect) {
                return $this->redirect($request->getRequestUri());
            }
        }

        return $this->render('@property/properties/list.html.twig', [
            'bulkForm' => $bulkForm?->createView(),
            'canRegister' => $canRegister,
            'canExport' => $propertiesExportation->isAuthorized($loggedUser()),
            'properties' => $response->properties,
            'totalResults' => $response->totalResults,
            'form' => $form->createView(),
            'isDistributor' => $distributorPolicy->isActiveDistributor($account->id()),
            'exportParameters' => $this->exportParameters($filter),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function exportParameters(ListPropertiesRequest $filter): array
    {
        $parameters = [
            'name' => $filter->name,
            'destinationId' => null === $filter->destinationId ? null : (string) $filter->destinationId,
            'countryId' => null === $filter->countryId ? null : (string) $filter->countryId,
            'operatingRegime' => $filter->operatingRegime?->value,
            'orderBy' => $filter->orderBy,
            'orderWay' => $filter->orderWay,
        ];

        return array_filter($parameters, static fn(?string $value): bool => null !== $value && '' !== $value);
    }
}
