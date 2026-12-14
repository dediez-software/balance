# Gestores de propiedades — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-14 · **Bounded Contexts:** `Property` (principal), `Security` (enum `Action`), `Shared` (menú)

## Qué hace y por qué

Antes, ver y editar propiedades exigía ser propietario de la cuenta (o administrador). Ahora se asignan **gestores** a cada propiedad: usuarios de la cuenta sin rol `Owner`, `Admin` ni `SuperAdmin` que ven y editan solo las propiedades que tienen asignadas. La relación es muchos a muchos.

La relación vive en el agregado `Property` como entidad hija `PropertyManager`, que guarda solo el `UserId`. La reconoce `PropertyAuthorizer`, por el que pasan los casos de uso de propiedades, de modo que web y API comparten la regla. La justificación de cada decisión (quién asigna, a quién, semántica de la acción masiva, por qué no está en `User`) está en la tabla *Decisiones tomadas* del plan.

No hay feature flag propio: depende de `PROPERTIES_ENABLED`.

## Mapa de piezas

Rutas relativas a la raíz del proyecto. **N** = nuevo, **M** = modificado.

### Dominio

| Fichero | Papel | |
|---|---|---|
| `src/Property/Domain/Model/Property/Property.php` | Colección `managers` y reglas de asignación y retirada | M |
| `src/Property/Domain/Model/Property/PropertyManager.php` | Entidad hija: `property`, `userId`, `assignedAt` | N |
| `src/Property/Domain/Model/Property/PropertyManagerAssigned.php` | Evento `propertyManagerAssigned` | N |
| `src/Property/Domain/Model/Property/PropertyManagerUnassigned.php` | Evento `propertyManagerUnassigned` | N |
| `src/Property/Domain/Model/Property/PropertyFilter.php` | Criterio `managerId` | M |
| `src/Property/Domain/Event/Property/UnassignPropertyManagerOnUserRemovedSubscriber.php` | Retira las asignaciones de un usuario eliminado | N |

### Aplicación

| Fichero | Papel | |
|---|---|---|
| `src/Property/Application/Property/AssignManagers/AssignPropertyManagersService.php` (+ `Request`, `Response`) | Caso de uso: fija la lista de gestores de una propiedad | N |
| `src/Property/Application/Property/PropertyManagerCandidates.php` | Quién puede ser gestor | N |
| `src/Property/Application/Property/PropertyAuthorizer.php` | Reglas de gestor y `restrictedManagerId()` | M |
| `src/Property/Application/Property/List/ListPropertiesService.php` | Impone el filtro por gestor | M |
| `src/Property/Application/Property/Update/UpdatePropertyService.php` | Cambiar de cuenta exige `Action::Remove` | M |
| `src/Property/Application/Property/ReleaseAccount/ReleasePropertyAccountService.php` | Desvincular exige `Action::Remove` | M |
| `src/Security/Application/Action.php`, `AbstractAuthorizer.php` | `Action::AssignManagers`, denegada por defecto | M |

### Infraestructura

| Fichero | Papel | |
|---|---|---|
| `src/Property/Infrastructure/Persistence/Doctrine/Mapping/Property.PropertyManager.orm.xml` | Mapping de `property_managers` | N |
| `.../Mapping/Property.Property.orm.xml` | `one-to-many` `managers` | M |
| `.../Doctrine/Repository/DoctrinePropertyRepository.php`, `.../InMemory/Repository/InMemoryPropertyRepository.php` | Filtro por gestor | M |
| `src/Property/Infrastructure/UI/Web/Property/EditController.php` | Edición de la propiedad: guarda los datos y, con permiso, los gestores en una transacción | M |
| `src/Property/Infrastructure/UI/Web/Property/ListController.php` | Formulario masivo y «Registrar» solo con permiso de alta | M |
| `src/Property/Infrastructure/UI/Web/Property/Bulk/AssignManager.php`, `BulkManagedPropertyRequest.php` | Acción masiva `assign-manager` | N |
| `src/Property/Infrastructure/Symfony/Form/UpdatePropertyType.php`, `AdminUpdatePropertyType.php` | Campo `managerIds` según la opción `managed_property` | M |
| `src/Property/Infrastructure/Symfony/Form/BulkPropertyType.php`, `Type/PropertyManagerIdType.php` | Formulario masivo y selector de gestores | N |
| `src/Property/Infrastructure/Notification/PropertyManagerAssignedNotifier.php` | Aviso interno al gestor | N |
| `src/Property/Infrastructure/UI/Web/Navigation/ManagedPropertiesNodeProvider.php` | Entrada de menú del rol Usuario | N |
| `src/Property/Infrastructure/UI/Api/PropertyList/PropertyListController.php` | Descripción OpenAPI del listado | M |
| `src/Shared/Infrastructure/UI/Web/Navigation/UserNodeProvider.php` | Puerto de nodos del menú de usuario | N |
| `src/Shared/Infrastructure/UI/Web/Navigation/NodeLister.php` | Inserta esos nodos | M |
| `templates/property/properties/manager-assigned.notification.html.twig` | Cuerpo del aviso | N |
| `templates/property/properties/list.html.twig`, `_form.html.twig` | Columna y campo «Gestores» | M |
| `templates/property/translations/notification.html.twig` | Referencia el asunto para `make translation` | N |
| `templates/security/admin/events/detail/property.propertyManager{Assigned,Unassigned}.html.twig` | Textos del Registro | N |
| `translations/messages+intl-icu.{es,en}.xlf` | Textos | M |
| `migrations/Version20261214155820.php` | Tabla `property_managers` | N |

## Modelo de dominio

`Property` guarda `Collection<int, PropertyManager>` y expone:

- `managerIds(): list<UserId>` (`Property.php:90`), en orden de asignación.
- `isManagedBy(UserId): bool` (`Property.php:98`).
- `assignManager(UserId)` (`Property.php:183`): no hace nada si ya lo es; si no, registra `PropertyManagerAssigned`.
- `unassignManager(UserId)` (`Property.php:197`): no hace nada si no lo es; si no, registra `PropertyManagerUnassigned`.

Ambos eventos llevan `{propertyId, userId}` y su `aggregateRootId()` es el `PropertyId`.

Invariantes:

| Invariante | Dónde se garantiza |
|---|---|
| Un par (propiedad, usuario) existe como máximo una vez | Guarda de `assignManager()` e índice único `uq_property_manager_property_user` |
| Cambiar o perder la cuenta deja la propiedad sin gestores | `update()` (`Property.php:139`) y `releaseAccount()` (`Property.php:174`), con un evento de retirada por gestor |
| Un gestor nuevo es un usuario de la cuenta sin rol privilegiado | `AssignPropertyManagersService::denyUnlessAllAreCandidates()` sobre `PropertyManagerCandidates`; el agregado no lo comprueba |
| Usuario eliminado sin asignaciones | `UnassignPropertyManagerOnUserRemovedSubscriber` |

`match()` conserva la cuenta y, por tanto, los gestores.

Excepciones del caso de uso: `\InvalidArgumentException('Property not found')`, `UnauthorizedActionException` y `\InvalidArgumentException('The user cannot manage this property')`. En la última no se aplica ningún cambio: la validación precede a las modificaciones.

## Flujo de cada operación

### Fijar los gestores (edición de la propiedad)

No hay pantalla propia: los gestores son un campo más de la edición.

1. `GET|POST /{_locale}/properties/edit/{propertyId}` → `EditController`, que exige `Action::Edit`.
2. Si además `isGranted(Action::AssignManagers)`, pasa la propiedad en la opción `managed_property` de `UpdatePropertyType`. Sin ella (un gestor, un administrador sin impersonar o `/admin`) el campo no existe, y enviarlo a mano invalida el formulario por campo extra.
3. `managerIds` no está mapeado (`mapped: false`) y se precarga con `Property::managerIds()`. `UpdatePropertyRequest` no contiene gestores: quien llame a `UpdatePropertyService` sin conocerlos no puede borrarlos.
4. `PropertyManagerIdType` ofrece `PropertyManagerCandidates::forProperty()`: candidatos de la cuenta más los gestores actuales de la propiedad aunque hoy sean propietarios. Una propiedad sin cuenta no ofrece a nadie.
5. `AssignPropertyManagersService` (`AssignPropertyManagersService.php:26`): busca, autoriza, valida candidatos, retira los que sobran, asigna los pedidos y persiste. **La lista recibida es el estado final**; vacía retira a todos.
6. `EditController` llama a `UpdatePropertyService` y después a `AssignPropertyManagersService` dentro de `Connection::transactional()`: si falla la asignación, tampoco se guardan los datos. La asignación va la última para que el aviso al gestor solo se emita con los datos ya aceptados.
7. Hay un único aviso, «Propiedad actualizada con éxito». «Guardar y salir» vuelve a `properties`.

`EditTrait` convierte cualquier excepción del servicio en el aviso genérico «Error inesperado. No se ha podido actualizar correctamente.».

### Acción masiva «Asignar gestor»

1. `ListController` crea `BulkPropertyType` solo si `isGranted(Action::Register)` para la cuenta actual (`ListController.php:55`). Sin ese permiso no hay casillas, ni fila masiva, ni «Registrar».
2. El selector `managerId` usa `forAccount()` y solo se muestra con la acción `assign-manager` (controlador Stimulus `showable`).
3. Una restricción `Callback` de `BulkPropertyType` invalida el formulario si la acción es `AssignManager` y no hay gestor.
4. `AssignManager::commands()` genera un `AssignPropertyManagersRequest` por propiedad con `[...managerIds(), managerId]`: **añade, no sustituye**.
5. `BulkTrait` despacha cada comando por separado: un fallo no deshace los demás y cada uno tiene su aviso.

### Listado (web y API)

`ListPropertiesService` autoriza `Action::List` con una `Property` vacía de la cuenta pedida y consulta con un **clon** del filtro:

```php
$filter = clone $request;
$filter->managerId = $this->authorizer->restrictedManagerId($user) ?? $request->managerId;
```

El clon evita que la restricción quede en el filtro que `FilterTrait` guarda en sesión con clave por ruta y cuenta, no por usuario. La restricción prevalece sobre lo que pida el llamador. `GET /api/{_locale}/properties` pasa por el mismo servicio: un gestor recibe las suyas y un usuario sin asignaciones, `[]`.

### Aviso al gestor

`PropertyManagerAssignedNotifier` escucha `PropertyManagerAssigned`, carga la propiedad y envía una `SystemNotification` por canal `Internal` con asunto «Ahora gestionas la propiedad {property}» y enlace a `properties_edit`. Una por propiedad asignada; no hay aviso al retirar ni email. Con `INTERNAL_NOTIFICATIONS_ENABLED` apagado no se envía nada.

### Menú

`NodeLister::toUsers()` (`NodeLister.php:471`) antepone a «Biblioteca» los nodos de `AccountNodeProvider` y después los de `UserNodeProvider`. `ManagedPropertiesNodeProvider` devuelve «Propiedades → Propiedades» si el contexto está activo y el usuario gestiona al menos una propiedad. `nodesFor($user)` propaga ese usuario al proveedor. Lleva `#[AsAlias(UserNodeProvider::class)]` porque implementa un puerto de otro contexto.

## Autorización y ámbito

Todas las comparaciones de cuenta usan la **cuenta actual** (`belongsToCurrentAccount()`, `PropertyAuthorizer.php:74`) y los **roles efectivos**: quien impersona una cuenta actúa como `Owner` de ella. «Gestor» significa propiedad de la cuenta actual y `isManagedBy(usuario)`.

| Acción | Propietario efectivo de la cuenta | `Admin` sin impersonar | Gestor de la propiedad | Usuario sin asignación |
|---|---|---|---|---|
| `List` | Sí | Sí | Sí (solo las suyas) | Sí (vacío) |
| `View`, `Edit` | Sí | Sí | Sí | No |
| `Register`, `Remove`, `Export` | Sí | Sí | No | No |
| `AssignManagers` | Sí | **No** | No | No |

- `Action::Edit` ya no basta para cambiar o soltar la cuenta: `UpdatePropertyService.php:43` y `ReleasePropertyAccountService.php:31` exigen además `Action::Remove`, así que un gestor no puede sacar la propiedad de la cuenta (tampoco con `DELETE /api/{_locale}/properties/{id}/account`).
- `canExport` pasa de delegar en `canList` a `canRegister`.
- Un administrador con cuenta que abra `/properties` sin impersonar ve la acción «Asignar gestor», pero el authorizer la rechaza y obtiene el aviso de fallo.
- El gestor edita la ficha completa, incluida la empresa (de entre las de la cuenta); el formulario no expone la cuenta ni los identificadores externos (`admin: false`).
- En plataformas réplica no se consulta `ReplicaManagementPolicy`: la asignación no toca cuentas, usuarios ni roles.

## Persistencia y migración

Tabla `property_managers`:

| Columna | Tipo | Notas |
|---|---|---|
| `id` | `INT AUTO_INCREMENT` | Clave primaria |
| `property_id` | `VARCHAR(36)` | Clave foránea a `properties.id`, `ON DELETE CASCADE` |
| `user_id` | `VARCHAR(36)` (`user_id`) | Sin clave foránea: es otro contexto |
| `assigned_at` | `DATETIME` (`datetime_immutable`) | |

Índices: único `(property_id, user_id)`, `idx_property_manager_user (user_id)` e `IDX_F7CED442549213EC (property_id)`.

La migración es `migrations/Version20261214155820.php` (sin commitear). `migration.sql` de esta carpeta no incluye el tercer índice: manda la migración. No requiere backfill y debe aplicarse antes o a la vez que el código.

`PropertyFilter::$managerId` es una propiedad no promocionada con valor `null` por defecto, para que los filtros serializados en sesiones anteriores al despliegue se recuperen sin error. En Doctrine el filtro es un `innerJoin('p.managers', 'm')`.

## Configuración y operación

- Sin variables de entorno, colas, comandos ni tareas programadas nuevas.
- Con `PROPERTIES_ENABLED=false` las rutas no se cargan (`config/routes.yaml:70`, `:82`) y el proveedor de menú devuelve `[]`.
- `UnassignPropertyManagerOnUserRemovedSubscriber` consulta la tabla al eliminar cualquier usuario, también con el contexto apagado: la migración es necesaria en todo caso.
- Los eventos llegan al Registro como cualquier evento de dominio, con los textos «{actor} ha asignado a {manager} como gestor de la propiedad {property}» y «{actor} ha retirado a {manager} como gestor de la propiedad {property}».

## Cómo extenderlo

- **Otro formulario que edite los gestores:** usar `UpdatePropertyType` con `managed_property`, solo tras comprobar `Action::AssignManagers`, y enviar el valor a `AssignPropertyManagersService`.
- **Otra vía de asignación** (importación, API, ficha de usuario): despachar `AssignPropertyManagersRequest`; no llamar a `assignManager()` desde fuera, porque las reglas de candidato y de permiso están en el servicio. La lista es el estado final: para añadir, pasar la unión con `managerIds()`.
- **Otra pantalla o API que liste propiedades para usuarios finales:** usar `ListPropertiesService`. Si se consulta el repositorio directamente, aplicar `restrictedManagerId()`.
- **Algo que un gestor deba poder hacer:** abrirlo en el método `canX` de `PropertyAuthorizer` con `isManager()`. Si la operación cambia la cuenta o el ciclo de vida de la propiedad, exigir `Action::Remove`.
- **Más nodos en el menú de usuario:** `UserNodeProvider` admite hoy una sola implementación (alias); un segundo contexto obligaría a componerlas.
- **Cambiar quién puede ser gestor:** `PropertyManagerCandidates::canBeAssigned()`, que usa los roles propios del candidato (`hasRole()`), no los efectivos de quien actúa.

Trampas conocidas:

- `PropertyIdType` sigue listando todas las propiedades de la cuenta; no usarlo en formularios a los que llegue un gestor.
- En plataformas derivadas, revisar el código que interprete `Action::Edit` o `Action::List` sobre `Property` como «es propietario», y añadir la rama `AssignManagers` a cualquier otro `match` sobre `Action`.
- Una plataforma que fusione o borre propiedades físicamente perderá las asignaciones por la cascada sin registrar la retirada (ver *Notas sobre el plan* en `review.md`).
- La columna «Gestores» carga una colección por fila; si se amplía el tamaño de página, precargar con `addSelect`.

## Tests

| Ámbito | Ficheros |
|---|---|
| Dominio | `tests/Unit/Property/Domain/Model/Property/PropertyTest.php`, `PropertyRepositoryTest.php`, `PropertyFilterTest.php`, `tests/Unit/Property/Domain/Event/Property/UnassignPropertyManagerOnUserRemovedSubscriberTest.php` |
| Persistencia | `tests/Unit/Property/Infrastructure/Persistence/Doctrine/Repository/DoctrinePropertyRepositoryTest.php` |
| Aplicación | `PropertyAuthorizerTest.php`, `PropertyManagerCandidatesTest.php`, `AssignManagers/AssignPropertyManagersServiceTest.php`, y los de `List`, `Update` y `ReleaseAccount` (en `tests/Unit/Property/Application/Property/`) |
| Infraestructura | `ManagedPropertiesNodeProviderTest.php`, `AssignManagerTest.php`, `PropertyManagerAssignedNotifierTest.php`, `tests/Unit/Shared/Infrastructure/UI/Web/Navigation/NodeListerTest.php` |
| Aceptación | `tests/Acceptance/Property/property-managers.feature`, `property-bulk-managers.feature` y los escenarios de gestor de `property-list`, `-edit`, `-register`, `-remove` y `-unlink-account` |

Pasos Behat nuevos en `PropertyContext`: `property :property is managed by user :user` y `property :id should be managed by users :users`. En `WebContext`, `campo:[]` envía una lista vacía.

```bash
make test-unit options="--filter Property"
make test-acceptance options="tests/Acceptance/Property/property-managers.feature"
make test-acceptance options="tests/Acceptance/Property/property-bulk-managers.feature"
make test-parallel
```

## Desviaciones y deuda

Posterior al plan y a la revisión (2026-12-14): `plan.md` y `review.md` describen una pantalla «Gestores» (`ManagersController`, ruta `properties_managers`, `AssignPropertyManagersType`) que se eliminó; la asignación se integró en la edición de la propiedad. El caso de uso, los permisos y la acción masiva no cambiaron. No hay un test que fuerce el fallo de la asignación para comprobar que se deshacen los datos.

Declarado en `## Implementación` de [`plan.md`](plan.md):

- Los textos del Registro usan `?:` en lugar de `??`.
- `ManagedPropertiesNodeProvider` necesita `#[AsAlias]`.
- Plantilla no prevista `templates/property/translations/notification.html.twig`.
- **Deuda:** `PropertyAuthorizer::canRegister` solo comprueba `Role::Admin`, no `SuperAdmin`; un usuario con `ROLE_SUPER_ADMIN` sin `ROLE_ADMIN` no podría gestionar propiedades.
- **Deuda:** `WebContext::submitForm` con «Guardar» encuentra antes «Guardar y salir», así que esos escenarios prueban el segundo botón.

[`review.md`](review.md) no tiene hallazgos abiertos (el único, B1, se corrigió en la descripción OpenAPI del listado).
