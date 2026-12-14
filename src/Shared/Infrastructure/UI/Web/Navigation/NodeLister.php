<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\UI\Web\Navigation;

use App\Security\Application\Account\AccountFeaturesPolicy;
use App\Security\Application\Account\DistributorPolicy;
use App\Security\Domain\Model\Account\AccountFeature;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CurrentAccount\CurrentAccountIdProvider;
use App\Shared\Application\CurrentRoles\CurrentRolesProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Translation\TranslatableMessage;

class NodeLister
{
    /** @var list<Role>|null */
    private ?array $roles = null;

    private ?User $user = null;

    public function __construct(
        private readonly AuthorizationCheckerInterface $checker,
        private readonly RouterInterface $router,
        private readonly RequestStack $requestStack,
        private readonly bool $internalNotificationsEnabled = true,
        private readonly ?CurrentRolesProvider $currentRolesProvider = null,
        #[Autowire(param: 'app.announcements_enabled')]
        private readonly bool $announcementsEnabled = true,
        private readonly ?AccountNodeProvider $accountNodeProvider = null,
        #[Autowire(param: 'app.properties_enabled')]
        private readonly bool $propertiesEnabled = true,
        #[Autowire(param: 'app.human_resources_enabled')]
        private readonly bool $humanResourcesEnabled = true,
        private readonly ?AccountFeaturesPolicy $accountFeaturesPolicy = null,
        private readonly ?CurrentAccountIdProvider $currentAccountIdProvider = null,
        private readonly ?DistributorPolicy $distributorPolicy = null,
        #[Autowire(param: 'assistant.enabled')]
        private readonly bool $assistantEnabled = false,
        private readonly ?RoleHierarchyInterface $roleHierarchy = null,
        private readonly ?UserNodeProvider $userNodeProvider = null,
    ) {}

    /**
     * @return list<Node>
     */
    public function nodes(): array
    {
        return $this->markSelected($this->roots());
    }

    /**
     * @return list<Node>
     */
    public function nodesFor(User $user): array
    {
        $this->roles = array_values($user->roles());
        $this->user = $user;

        try {
            return $this->roots();
        } finally {
            $this->roles = null;
            $this->user = null;
        }
    }

    /**
     * @return list<Node>
     */
    protected function roots(): array
    {
        if ($this->hasRole(Role::Admin)) {
            return $this->toAdmins();
        }

        if ($this->hasRole(Role::Owner)) {
            return $this->toOwners();
        }

        return $this->toUsers();
    }

    private function featureEnabled(AccountFeature $feature): bool
    {
        if (!$this->accountFeaturesPolicy instanceof AccountFeaturesPolicy || !$this->currentAccountIdProvider instanceof CurrentAccountIdProvider) {
            return true;
        }

        return $this->accountFeaturesPolicy->isEnabled($feature, $this->currentAccountIdProvider->currentAccountId());
    }

    private function isActiveDistributor(): bool
    {
        if (!$this->distributorPolicy instanceof DistributorPolicy || !$this->currentAccountIdProvider instanceof CurrentAccountIdProvider) {
            return false;
        }

        $currentAccountId = $this->currentAccountIdProvider->currentAccountId();

        return null !== $currentAccountId && $this->distributorPolicy->isActiveDistributor($currentAccountId);
    }

    private function hasRole(Role $role): bool
    {
        if (null !== $this->roles) {
            $names = array_map(static fn(Role $userRole): string => $userRole->value, $this->roles);
            $reachable = null === $this->roleHierarchy ? $names : $this->roleHierarchy->getReachableRoleNames($names);

            return in_array($role->value, $reachable, true);
        }

        $currentRoles = $this->currentRolesProvider?->currentLoggedUserRoles();

        if (null === $currentRoles) {
            return $this->checker->isGranted($role->value);
        }

        return in_array($role, $currentRoles, true);
    }

    /**
     * @param list<Node> $nodes
     *
     * @return list<Node>
     */
    private function markSelected(array $nodes): array
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request) {
            return $nodes;
        }

        $currentPath = $request->getBaseUrl() . $request->getPathInfo();
        $bestTarget = $this->bestMatchingTarget($currentPath, $nodes);

        foreach ($nodes as $node) {
            $this->select($node, $bestTarget);
        }

        return $nodes;
    }

    private function select(Node $node, ?string $bestTarget): bool
    {
        if ([] === $node->items) {
            $node->selected = $node->selected || (null !== $bestTarget && $node->target === $bestTarget);

            return $node->selected;
        }

        $selected = false;

        foreach ($node->items as $item) {
            $selected = $this->select($item, $bestTarget) || $selected;
        }

        $node->selected = $selected;

        return $node->selected;
    }

    /**
     * @param list<Node> $nodes
     */
    private function bestMatchingTarget(string $currentPath, array $nodes): ?string
    {
        $best = null;

        foreach ($this->leaves($nodes) as $leaf) {
            $target = $leaf->target;

            if (null === $target || !$this->matchesCurrentPath($currentPath, $target)) {
                continue;
            }

            if (null === $best || strlen($target) > strlen($best)) {
                $best = $target;
            }
        }

        return $best;
    }

    /**
     * @param list<Node> $nodes
     *
     * @return list<Node>
     */
    private function leaves(array $nodes): array
    {
        $leaves = [];

        foreach ($nodes as $node) {
            if ([] === $node->items) {
                $leaves[] = $node;

                continue;
            }

            $leaves = [...$leaves, ...$this->leaves($node->items)];
        }

        return $leaves;
    }

    private function matchesCurrentPath(string $currentPath, string $target): bool
    {
        return $currentPath === $target || str_starts_with($currentPath, $target . '/');
    }

    private function libraryNode(): Node
    {
        return new Node(
            label: new TranslatableMessage('Biblioteca'),
            icon: 'solar:gallery-line-duotone',
            items: [
                new Node(
                    label: new TranslatableMessage('Archivos'),
                    icon: 'solar:folder-with-files-line-duotone',
                    target: $this->router->generate('library_media'),
                ),
                new Node(
                    label: new TranslatableMessage('Subir archivo'),
                    icon: 'solar:upload-square-line-duotone',
                    target: $this->router->generate('library_media_upload'),
                ),
            ],
        );
    }

    private function announcementsNode(): Node
    {
        return new Node(
            label: new TranslatableMessage('Novedades'),
            icon: 'solar:notes-line-duotone',
            items: [
                new Node(
                    label: new TranslatableMessage('Novedades'),
                    icon: 'solar:document-text-line-duotone',
                    target: $this->router->generate('announcements'),
                ),
            ],
        );
    }

    private function mastersNode(): Node
    {
        return new Node(
            label: new TranslatableMessage('Maestros'),
            icon: 'solar:database-line-duotone',
            items: [
                new Node(
                    label: new TranslatableMessage('Grupos de coeficientes'),
                    icon: 'solar:test-tube-minimalistic-line-duotone',
                    target: $this->router->generate('admin_emission_factor_groups'),
                ),
                new Node(
                    label: new TranslatableMessage('Materiales'),
                    items: [
                        new Node(
                            label: new TranslatableMessage('Materiales'),
                            icon: 'solar:layers-line-duotone',
                            target: $this->router->generate('admin_materials'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Artículos de merchandising'),
                            icon: 'solar:bag-smile-line-duotone',
                            target: $this->router->generate('admin_merchandising_items'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Elementos de catering'),
                            icon: 'solar:cup-hot-line-duotone',
                            target: $this->router->generate('admin_catering_items'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Bienes y servicios comprados'),
                            icon: 'solar:cart-large-minimalistic-line-duotone',
                            target: $this->router->generate('admin_purchase_services'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Bienes de capital'),
                            icon: 'solar:buildings-2-line-duotone',
                            target: $this->router->generate('admin_capital_goods'),
                        ),
                    ],
                ),
                new Node(
                    label: new TranslatableMessage('Productos vendidos'),
                    items: [
                        new Node(
                            label: new TranslatableMessage('Procesos'),
                            icon: 'solar:settings-line-duotone',
                            target: $this->router->generate('admin_processes'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Perfiles de uso'),
                            icon: 'solar:tuning-3-line-duotone',
                            target: $this->router->generate('admin_use_profiles'),
                        ),
                    ],
                ),
                new Node(
                    label: new TranslatableMessage('Inversiones'),
                    items: [
                        new Node(
                            label: new TranslatableMessage('Sectores económicos'),
                            icon: 'solar:graph-up-line-duotone',
                            target: $this->router->generate('admin_economic_sectors'),
                        ),
                    ],
                ),
                new Node(
                    label: new TranslatableMessage('Instalaciones'),
                    items: [
                        new Node(
                            label: new TranslatableMessage('Combustibles'),
                            icon: 'solar:fire-line-duotone',
                            target: $this->router->generate('admin_combustibles'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Comercializadoras eléctricas'),
                            icon: 'solar:bolt-line-duotone',
                            target: $this->router->generate('admin_electricity_marketers'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Factores GdO'),
                            icon: 'solar:leaf-line-duotone',
                            target: $this->router->generate('admin_gdo_factors'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Mix eléctrico'),
                            icon: 'solar:map-point-line-duotone',
                            target: $this->router->generate('admin_electricity_mixes'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Gases refrigerantes'),
                            icon: 'solar:snowflake-line-duotone',
                            target: $this->router->generate('admin_refrigerant_gases'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Residuos'),
                            icon: 'solar:trash-bin-minimalistic-line-duotone',
                            target: $this->router->generate('admin_wastes'),
                        ),
                    ],
                ),
                new Node(
                    label: new TranslatableMessage('Transporte'),
                    items: [
                        new Node(
                            label: new TranslatableMessage('Medios de transporte'),
                            icon: 'solar:bus-line-duotone',
                            target: $this->router->generate('admin_transports'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Combustible de maquinaria'),
                            icon: 'solar:settings-minimalistic-line-duotone',
                            target: $this->router->generate('admin_machinery_fuels'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Movilidad'),
                            icon: 'solar:routing-2-line-duotone',
                            target: $this->router->generate('admin_mobilities'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Pernoctaciones'),
                            icon: 'solar:sleeping-square-line-duotone',
                            target: $this->router->generate('admin_overnight_stays'),
                        ),
                    ],
                ),
            ],
        );
    }

    /**
     * @return list<Node>
     */
    private function toAdmins(): array
    {
        $nodes =  [];

        if ($this->propertiesEnabled) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Propiedades'),
                icon: 'solar:buildings-2-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Propiedades'),
                        icon: 'solar:buildings-2-line-duotone',
                        target: $this->router->generate('admin_properties'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Empresas'),
                        icon: 'solar:case-line-duotone',
                        target: $this->router->generate('admin_companies'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Categorías'),
                        icon: 'solar:folder-favourite-star-line-duotone',
                        target: $this->router->generate('admin_categories'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Marcas'),
                        icon: 'solar:tag-line-duotone',
                        target: $this->router->generate('admin_brands'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Países'),
                        icon: 'solar:globus-line-duotone',
                        target: $this->router->generate('admin_countries'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Destinos'),
                        icon: 'solar:map-point-line-duotone',
                        target: $this->router->generate('admin_destinations'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Distribuidores'),
                        icon: 'solar:share-circle-line-duotone',
                        target: $this->router->generate('admin_distributor_assignments'),
                    ),
                ],
            );
        }

        $nodes[] = new Node(
            label: new TranslatableMessage('Proyectos'),
            icon: 'solar:hand-heart-line-duotone',
            items: [
                new Node(
                    label: new TranslatableMessage('Proyectos'),
                    icon: 'solar:hand-heart-line-duotone',
                    target: $this->router->generate('admin_projects'),
                ),
                new Node(
                    label: new TranslatableMessage('Créditos de CO2'),
                    icon: 'solar:leaf-line-duotone',
                    target: $this->router->generate('admin_credit_purchases'),
                ),
                new Node(
                    label: new TranslatableMessage('Aportaciones'),
                    icon: 'solar:hand-money-line-duotone',
                    target: $this->router->generate('admin_project_contributions'),
                ),
                new Node(
                    label: new TranslatableMessage('Solicitudes de contacto'),
                    icon: 'solar:letter-line-duotone',
                    target: $this->router->generate('admin_contact_requests'),
                ),
            ],
        );

        $nodes[] = new Node(
            label: new TranslatableMessage('Tesorería'),
            icon: 'solar:wallet-money-line-duotone',
            items: [
                new Node(
                    label: new TranslatableMessage('Panel'),
                    icon: 'solar:chart-square-line-duotone',
                    target: $this->router->generate('admin_treasury'),
                ),
                new Node(
                    label: new TranslatableMessage('Libro mayor'),
                    icon: 'solar:notebook-line-duotone',
                    target: $this->router->generate('admin_treasury_ledger'),
                ),
                new Node(
                    label: new TranslatableMessage('Beneficiarios'),
                    icon: 'solar:users-group-rounded-line-duotone',
                    target: $this->router->generate('admin_payees'),
                ),
                new Node(
                    label: new TranslatableMessage('Liquidaciones'),
                    icon: 'solar:banknote-2-line-duotone',
                    target: $this->router->generate('admin_payouts'),
                ),
            ],
        );

        $nodes[] = $this->mastersNode();

        $nodes[] = new Node(
            label: new TranslatableMessage('Huella de carbono'),
            icon: 'solar:leaf-line-duotone',
            target: '#carbon-footprint',
            items: [
                new Node(
                    label: new TranslatableMessage('Informes de huella'),
                    icon: 'solar:document-text-line-duotone',
                    target: $this->router->generate('admin_carbon_footprint_reports'),
                ),
                new Node(
                    label: new TranslatableMessage('Medidas de mitigación'),
                    icon: 'solar:leaf-line-duotone',
                    target: '#medidas-de-mitigacion',
                    items: [
                        new Node(
                            label: new TranslatableMessage('Medidas'),
                            icon: 'solar:checklist-minimalistic-line-duotone',
                            target: $this->router->generate('admin_mitigation_measures'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Categorías de medidas'),
                            icon: 'solar:folder-line-duotone',
                            target: $this->router->generate('admin_mitigation_measure_categories'),
                        ),
                    ],
                ),
                new Node(
                    label: new TranslatableMessage('Materialidad'),
                    icon: 'solar:clipboard-check-line-duotone',
                    target: '#materiality',
                    items: [
                        new Node(
                            label: new TranslatableMessage('Categorías'),
                            icon: 'solar:list-check-line-duotone',
                            target: $this->router->generate('admin_materiality_topics'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Preguntas'),
                            icon: 'solar:question-circle-line-duotone',
                            target: $this->router->generate('admin_materiality_questions'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Sectores'),
                            icon: 'solar:buildings-2-line-duotone',
                            target: $this->router->generate('admin_materiality_sectors'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Configuración'),
                            icon: 'solar:settings-line-duotone',
                            target: $this->router->generate('admin_materiality_settings'),
                        ),
                    ],
                ),
            ],
        );

        $organizationItems = [
            new Node(
                label: new TranslatableMessage('Cuentas'),
                icon: 'solar:buildings-3-line-duotone',
                target: $this->router->generate('admin_accounts'),
            ),
        ];

        if ($this->humanResourcesEnabled) {
            $organizationItems[] = new Node(
                label: new TranslatableMessage('Empleados'),
                icon: 'solar:user-id-line-duotone',
                target: $this->router->generate('admin_employees'),
            );
        }

        $organizationItems[] = new Node(
            label: new TranslatableMessage('Usuarios'),
            icon: 'solar:users-group-rounded-line-duotone',
            target: $this->router->generate('admin_users'),
        );

        $auditItems = [
            new Node(
                label: new TranslatableMessage('Firma de documentos'),
                icon: 'solar:verified-check-line-duotone',
                target: $this->router->generate('admin_signature_envelopes'),
            ),
        ];

        if ($this->hasRole(Role::SuperAdmin)) {
            $auditItems[] = new Node(
                label: new TranslatableMessage('Emails enviados'),
                icon: 'solar:letter-opened-line-duotone',
                target: $this->router->generate('admin_emails'),
            );

            $auditItems[] = new Node(
                label: new TranslatableMessage('Copias de seguridad'),
                icon: 'solar:database-line-duotone',
                target: $this->router->generate('admin_system_backups'),
            );
        }

        $auditItems[] = new Node(
            label: new TranslatableMessage('Registro'),
            icon: 'solar:record-minimalistic-line-duotone',
            target: $this->router->generate('admin_events'),
        );

        if ($this->assistantEnabled) {
            $auditItems[] = new Node(
                label: new TranslatableMessage('Consumo del asistente'),
                icon: 'solar:pie-chart-2-line-duotone',
                target: $this->router->generate('admin_assistant_usage'),
            );
        }

        $nodes[] =  new Node(
            label: new TranslatableMessage('Administración'),
            icon: 'solar:shield-user-line-duotone',
            items: [
                new Node(
                    label: new TranslatableMessage('Tipos de cambio'),
                    icon: 'solar:dollar-minimalistic-line-duotone',
                    target: $this->router->generate('admin_exchange_rates'),
                ),
                new Node(
                    label: new TranslatableMessage('Organización'),
                    items: $organizationItems,
                ),
                new Node(
                    label: new TranslatableMessage('Bioscore'),
                    icon: 'solar:link-circle-line-duotone',
                    target: '#bioscore',
                    items: [
                        new Node(
                            label: new TranslatableMessage('Combustibles de instalaciones'),
                            icon: 'solar:fire-line-duotone',
                            target: $this->router->generate('admin_bioscore_facility_fuels'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Combustibles de vehículos'),
                            icon: 'solar:bus-line-duotone',
                            target: $this->router->generate('admin_bioscore_transport_fuels'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Gases refrigerantes'),
                            icon: 'solar:snowflake-line-duotone',
                            target: $this->router->generate('admin_bioscore_refrigerant_gases'),
                        ),
                        new Node(
                            label: new TranslatableMessage('Comercializadoras eléctricas'),
                            icon: 'solar:bolt-line-duotone',
                            target: $this->router->generate('admin_bioscore_electricity_marketers'),
                        ),
                    ],
                ),
                new Node(
                    label: new TranslatableMessage('Auditoría'),
                    items: $auditItems,
                ),
            ],
        );

        $nodes[] = $this->libraryNode();

        if ($this->internalNotificationsEnabled) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Notificaciones'),
                icon: 'solar:bell-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Mis notificaciones'),
                        icon: 'solar:bell-bing-line-duotone',
                        target: $this->router->generate('notifications'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Enviar notificación'),
                        icon: 'solar:plain-line-duotone',
                        target: $this->router->generate('admin_notifications_send'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Historial de envíos'),
                        icon: 'solar:history-line-duotone',
                        target: $this->router->generate('admin_notifications'),
                    ),
                ],
            );
        }

        $nodes[] = new Node(
            label: new TranslatableMessage('Novedades'),
            icon: 'solar:notes-line-duotone',
            items: [
                new Node(
                    label: new TranslatableMessage('Novedades'),
                    icon: 'solar:notes-line-duotone',
                    target: $this->router->generate('announcements'),
                ),
                new Node(
                    label: new TranslatableMessage('Gestionar novedades'),
                    icon: 'solar:pen-new-square-line-duotone',
                    target: $this->router->generate('admin_announcements'),
                ),
                new Node(
                    label: new TranslatableMessage('Changelog'),
                    icon: 'solar:document-text-line-duotone',
                    target: $this->router->generate('admin_changelog'),
                ),
            ],
        );

        return $nodes;
    }

    /**
     * @return list<Node>
     */
    private function toOwners(): array
    {
        $nodes = $this->accountNodeProvider?->nodes() ?? [];

        $events = $this->featureEnabled(AccountFeature::Events);
        $organizationalCarbonFootprint = $this->featureEnabled(AccountFeature::OrganizationalCarbonFootprint);
        $propertyTripCalculators = $this->featureEnabled(AccountFeature::PropertyTripCalculators);

        $propertyFeatures = $events || $organizationalCarbonFootprint || $propertyTripCalculators;

        if ($this->propertiesEnabled && ($propertyFeatures || $this->isActiveDistributor())) {
            $propertyItems = [
                new Node(
                    label: new TranslatableMessage('Propiedades'),
                    icon: 'solar:buildings-2-line-duotone',
                    target: $this->router->generate('properties'),
                ),
            ];

            $companyItems = [
                new Node(
                    label: new TranslatableMessage('Empresas'),
                    icon: 'solar:case-line-duotone',
                    target: $this->router->generate('companies'),
                ),
            ];

            if ($organizationalCarbonFootprint) {
                $propertyItems[] = new Node(
                    label: new TranslatableMessage('Huellas de Carbono'),
                    icon: 'carbon:sustainability',
                    target: $this->router->generate('property_carbon_footprints'),
                );
                $propertyItems[] = new Node(
                    label: new TranslatableMessage('Indicadores'),
                    icon: 'solar:chart-square-line-duotone',
                    target: $this->router->generate('property_carbon_footprint_kpis'),
                );

                $companyItems[] = new Node(
                    label: new TranslatableMessage('Huellas de Carbono'),
                    icon: 'carbon:sustainability',
                    target: $this->router->generate('company_carbon_footprints'),
                );
                $companyItems[] = new Node(
                    label: new TranslatableMessage('Indicadores'),
                    icon: 'solar:chart-square-line-duotone',
                    target: $this->router->generate('company_carbon_footprint_kpis'),
                );
            }

            if ($this->isActiveDistributor() && !$this->featureEnabled(AccountFeature::Compensation)) {
                $propertyItems[] = new Node(
                    label: new TranslatableMessage('Aportaciones'),
                    icon: 'solar:hand-money-line-duotone',
                    target: $this->router->generate('project_contributions'),
                );
            }

            $nodes[] = new Node(
                label: new TranslatableMessage('Propiedades'),
                icon: 'solar:buildings-2-line-duotone',
                items: $propertyItems,
            );

            if ($propertyFeatures) {
                $nodes[] = new Node(
                    label: new TranslatableMessage('Empresas'),
                    icon: 'solar:case-line-duotone',
                    items: $companyItems,
                );
            }
        }

        if ($events || $organizationalCarbonFootprint) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Proveedores'),
                icon: 'solar:users-group-rounded-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Proveedores'),
                        icon: 'solar:users-group-rounded-line-duotone',
                        target: $this->router->generate('providers'),
                    ),
                ],
            );
        }

        if ($events) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Eventos'),
                icon: 'ic:twotone-event-available',
                items: [
                    new Node(
                        label: new TranslatableMessage('Eventos'),
                        icon: 'ic:twotone-event-available',
                        target: $this->router->generate('events'),
                    ),
                ],
            );
        }

        if ($this->featureEnabled(AccountFeature::AccountTripCalculator)) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Calculadora de viajes'),
                icon: 'solar:routing-2-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Configuración'),
                        icon: 'solar:settings-line-duotone',
                        target: $this->router->generate('carbon_footprint_trip_calculator'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Respuestas'),
                        icon: 'solar:chart-2-line-duotone',
                        target: $this->router->generate('carbon_footprint_trip_calculator_responses'),
                    ),
                ],
            );
        }

        if ($this->featureEnabled(AccountFeature::Contests)) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Concursos'),
                icon: 'solar:cup-star-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Concursos'),
                        icon: 'solar:cup-star-line-duotone',
                        target: $this->router->generate('contests'),
                    ),
                ],
            );
        }

        if ($this->featureEnabled(AccountFeature::Compensation)) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Proyectos'),
                icon: 'solar:hand-heart-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Proyectos'),
                        icon: 'solar:hand-heart-line-duotone',
                        target: $this->router->generate('projects'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Mis créditos'),
                        icon: 'solar:leaf-line-duotone',
                        target: $this->router->generate('credits'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Aportaciones'),
                        icon: 'solar:hand-money-line-duotone',
                        target: $this->router->generate('project_contributions'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Mi saldo'),
                        icon: 'solar:wallet-money-line-duotone',
                        target: $this->router->generate('my_balance'),
                    ),
                    new Node(
                        label: new TranslatableMessage('Mis datos de cobro'),
                        icon: 'solar:card-line-duotone',
                        target: $this->router->generate('my_payee'),
                    ),
                ],
            );
        }

        $administrationItems = [];

        if ($this->humanResourcesEnabled) {
            $administrationItems[] = new Node(
                label: new TranslatableMessage('Empleados'),
                icon: 'solar:user-id-line-duotone',
                target: $this->router->generate('employees'),
            );
        }

        $administrationItems[] = new Node(
            label: new TranslatableMessage('Usuarios'),
            icon: 'solar:users-group-rounded-line-duotone',
            target: $this->router->generate('users'),
        );

        if ($this->propertiesEnabled) {
            $administrationItems[] = new Node(
                label: new TranslatableMessage('Distribuidores'),
                icon: 'solar:share-circle-line-duotone',
                target: $this->router->generate('distributors'),
            );
        }

        $administrationItems[] = new Node(
            label: new TranslatableMessage('Marca y colores'),
            icon: 'solar:palette-round-line-duotone',
            target: $this->router->generate('branding_edit'),
        );

        $nodes[] =  new Node(
            label: new TranslatableMessage('Administración'),
            icon: 'solar:shield-user-line-duotone',
            items: $administrationItems,
        );

        $nodes[] = $this->libraryNode();

        if ($this->internalNotificationsEnabled) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Notificaciones'),
                icon: 'solar:bell-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Mis notificaciones'),
                        icon: 'solar:bell-bing-line-duotone',
                        target: $this->router->generate('notifications'),
                    ),
                ],
            );
        }

        if ($this->announcementsEnabled) {
            $nodes[] = $this->announcementsNode();
        }

        return $nodes;
    }

    /**
     * @return list<Node>
     */
    private function toUsers(): array
    {
        $nodes = [
            ...$this->accountNodeProvider?->nodes() ?? [],
            ...$this->userNodeProvider?->nodes($this->user) ?? [],
        ];

        $nodes[] = $this->libraryNode();

        if ($this->internalNotificationsEnabled) {
            $nodes[] = new Node(
                label: new TranslatableMessage('Notificaciones'),
                icon: 'solar:bell-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Mis notificaciones'),
                        icon: 'solar:bell-bing-line-duotone',
                        target: $this->router->generate('notifications'),
                    ),
                ],
            );
        }

        if ($this->announcementsEnabled) {
            $nodes[] = $this->announcementsNode();
        }

        return $nodes;
    }
}
