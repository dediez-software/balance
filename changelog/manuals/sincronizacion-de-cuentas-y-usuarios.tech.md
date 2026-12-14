# Sincronización de cuentas y usuarios con la plataforma fuente — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-10 · **Bounded Contexts:** `Security`, `Shared`
- **Contrato y despliegue:** `infra/rabbitmq/README.md` (catálogo de eventos, reglas del receptor y *Modo de sincronización de cuentas y usuarios*)

## Qué hace y por qué

El ERP de Bioscore es el sitio donde se gestionan las cuentas y los usuarios de todas las plataformas y publica sus cambios como eventos de integración. biohydra implementa la **contrapartida del lado plataforma**: aplica `erp.account.synchronized` y `erp.user.synchronized`, atiende las peticiones de inventario (`erp.account-snapshot.requested`, `erp.user-snapshot.requested`), responde con `platform.account.reported` / `platform.user.reported` y bloquea la gestión local de lo que manda el ERP.

Todo depende de `ACCOUNT_SYNCHRONIZATION_MODE`, porque `bioscore-erp` también hereda de biohydra:

| Modo | Quién | Handlers `erp.*` | Gestión local |
|---|---|---|---|
| `disabled` (por defecto) | biohydra y plataformas sin ERP | Inactivos (`skipped_unknown_type`) | Libre |
| `source` | `bioscore-erp` | Inactivos | Libre |
| `replica` | Plataformas que reciben del ERP | Activos | Bloqueada, salvo mientras se procesa un evento entrante |

biohydra solo implementa la réplica. `source` no activa ningún comportamiento aquí. Las decisiones y sus alternativas descartadas están en la tabla *Decisiones tomadas* del plan.

La plataforma **no emite** `platform.*.reported` ante cambios locales: solo como respuesta a un evento del ERP.

## Mapa de piezas

### Dominio (`src/Security/Domain/Model/`)

| Fichero | Rol | Estado |
|---|---|---|
| `Account/Account.php` | `accountRef`, `linkReference()` (`:196`), `restore()` (`:218`) | Modificado |
| `Account/{AccountReferenceLinked,AccountRestored}.php` | Eventos | Nuevo |
| `Account/AccountAlreadyLinkedException.php` | Conflicto de referencia (`toAnotherReference()`, `referenceTaken()`) | Nuevo |
| `User/User.php` | `userRef`, `linkReference()` (`:389`), `restore()` (`:411`) | Modificado |
| `User/{UserReferenceLinked,UserRestored,UserAlreadyLinkedException}.php` | Eventos y excepción | Nuevo |
| `Account/AccountRepository.php`, `User/UserRepository.php` | `findIncludingRemoved()`, `findByReference()` | Modificado |

### Aplicación

| Fichero | Rol | Estado |
|---|---|---|
| `src/Shared/Application/Integration/AccountSynchronizationMode.php` | Enum `disabled` / `source` / `replica` | Nuevo |
| `src/Shared/Application/Integration/AccountSynchronizationSettings.php` | Puerto: `mode()`, `source()` | Nuevo |
| `src/Shared/Application/Integration/IncomingIntegrationContext.php` | Puerto: `isProcessing()` | Nuevo |
| `src/Security/Application/Synchronization/ReplicaManagementPolicy.php` | Qué queda bloqueado en réplica | Nuevo |
| `src/Security/Application/Account/Synchronize/` | `SynchronizeAccountService` y DTOs | Nuevo |
| `src/Security/Application/Account/Report/` | `ListReportableAccountsService` y DTOs | Nuevo |
| `src/Security/Application/User/Synchronize/` | `SynchronizeUserService`, DTOs, `SynchronizeUserOutcome`, puerto `SynchronizedRoleCatalog` | Nuevo |
| `src/Security/Application/User/Report/` | `ListReportableUsersService` y DTOs | Nuevo |
| `src/Security/Application/Integration/{AccountReported,UserReported}.php` | Eventos de integración salientes | Nuevo |
| `src/Security/Application/Account/AccountAuthorizer.php`, `User/UserAuthorizer.php` | Bloqueo de alta, baja y roles | Modificado |
| `src/Security/Application/Account/{Update/UpdateAccountService,AssignConsultant/AssignConsultantService,ChangeConsultantStatus/ChangeConsultantStatusService}.php` | Bloqueo de datos sincronizados | Modificado |

### Infraestructura

| Fichero | Rol | Estado |
|---|---|---|
| `src/Security/Infrastructure/Integration/SynchronizationGuard.php` | Modo, emisor aceptado y entrada de esta plataforma | Nuevo |
| `src/Security/Infrastructure/Integration/{AccountSynchronized,AccountSnapshotRequested,UserSynchronized,UserSnapshotRequested}Handler.php` | Handlers `IntegrationEventHandler` | Nuevo |
| `src/Security/Infrastructure/Integration/DefaultSynchronizedRoleCatalog.php` | `[Role::Owner, Role::Admin]` | Nuevo |
| `src/Shared/Infrastructure/Integration/{EnvAccountSynchronizationSettings,InMemoryAccountSynchronizationSettings}.php` | Adaptadores del puerto (dev/prod y test) | Nuevo |
| `src/Shared/Infrastructure/Integration/IntegrationContext.php` | Implementa `IncomingIntegrationContext` | Modificado |
| `src/{Shared,Security}/Infrastructure/Symfony/DependencyInjection/services.yaml` | Parámetros y alias | Modificado |
| `src/Security/Infrastructure/Persistence/` | Mappings y repositorios Doctrine/InMemory | Modificado |
| `src/Security/Infrastructure/UI/Web/Admin/Account/{ListController,EditController}.php` | Sin alta ni acciones masivas; formulario sincronizado | Modificado |
| `src/Security/Infrastructure/UI/Web/{Admin/User/RegisterController,Admin/User/EditController,User/EditController}.php` | Alta sin cuenta; roles bloqueados | Modificado |
| `src/Security/Infrastructure/Symfony/Form/{UpdateAccountType,AdminRegisterUserType,AdminEditUserType,EditUserType}.php` | Opciones `synchronized`, `allow_account`, `locked_roles` | Modificado |
| `templates/security/admin/accounts/{list,edit}.html.twig`, `templates/security/admin/users/{register,edit}.html.twig`, `templates/security/users/edit.html.twig` | Avisos, campo «Roles del ERP», botón condicionado | Modificado |
| `migrations/Version20261210123547.php` | Columnas de referencia | Nuevo |

## Modelo de dominio

`Account::$accountRef` y `User::$userRef` guardan el id de la cuenta o del usuario en el ERP (cadena, `null` si no está vinculado).

| Evento | Nombre | Payload |
|---|---|---|
| `AccountReferenceLinked` | `accountReferenceLinked` | `accountId`, `accountRef` |
| `AccountRestored` | `accountRestored` | `accountId` |
| `UserReferenceLinked` | `userReferenceLinked` | `userId`, `userRef` |
| `UserRestored` | `userRestored` | `userId` |

Reglas del agregado:

- `linkReference()` con la misma referencia no emite nada; vacía lanza `\InvalidArgumentException`; distinta de la ya guardada lanza `AccountAlreadyLinkedException` / `UserAlreadyLinkedException`.
- `restore()` sobre un agregado no eliminado no emite nada.
- `accountRef` es único entre cuentas y `userRef` entre usuarios. Además del índice único, los servicios lo comprueban antes de vincular: `SynchronizeAccountService::denyUnlessReferenceAvailable()` (`:116`) y `SynchronizeUserService::referenceConflictOf()` (`:170`).

## Flujo de una operación

```mermaid
sequenceDiagram
    participant ERP
    participant C as IncomingIntegrationMessageHandler
    participant H as Handler erp.*
    participant S as Synchronize*Service
    participant O as Outbox
    ERP->>C: erp.*.synchronized
    C->>C: inbox, saltos, orden, usuario de integración
    C->>C: IntegrationContext::enter()
    C->>H: handle(evento, usuario)
    H->>H: emisor aceptado y entrada de esta plataforma
    H->>S: __invoke(request, usuario)
    S-->>H: agregado resultante
    H->>O: publish(platform.*.reported)
    C->>ERP: respuesta vía relay
```

Los handlers no se activan fuera de réplica (`supports()` devuelve `false`) e ignoran con `warning` cualquier `source` distinto de `ACCOUNT_SYNCHRONIZATION_SOURCE` (`SynchronizationGuard::acceptsSource()`). La plataforma se localiza comparando `platforms[].platform` con `INTEGRATION_PLATFORM`; sin entrada solo hay un `debug`.

### Cuenta (`erp.account.synchronized`)

`AccountSynchronizedHandler::handle()` calcula `shouldBeActive = granted && active && !removed`. Si es cierto y falta un `name` o un `type` válidos, avisa y termina. `SynchronizeAccountService` autoriza `Action::Admin` y:

1. Busca la cuenta vinculada por id local (incluidas eliminadas) y, si no, por referencia (`findLinked()`, `:52`).
2. **Activar** (`:61`): cuenta vinculada → cuenta sin vincular con el **mismo nombre exacto** → alta con `RegisterAccountService`. Después comprueba la referencia, vincula, restaura, aplica el nombre, activa y ajusta tipo y consultora.
3. La consultora se resuelve por `consultantAccountRef`; si no existe, está eliminada o no es consultora, la cuenta queda **sin consultora** (`:149`).
4. Tipo y consultora se aplican en el orden que permite el cambio (`:84-86`). Si una regla lo impide (consultora con cuentas asignadas, cuenta no asignable) se conserva el valor actual y se devuelve un aviso que el handler registra como `warning`.
5. **Desactivar** (`:93`): sin cuenta vinculada no hace nada. Si la hay, vincula, desactiva y aplica el nombre si viene. No toca tipo ni consultora y nunca elimina.

Si hay cuenta tras aplicar, se publica `AccountReported`. `AccountAlreadyLinkedException` se registra como `warning` y no se relanza.

### Usuario (`erp.user.synchronized`)

`UserSynchronizedHandler::handle()` calcula `shouldBeActive = granted && !removed`, descarta los roles desconocidos o fuera del catálogo y llama a `SynchronizeUserService` (autoriza `Action::Admin`, `:47`):

1. Resuelve la cuenta por id local y, si no, por referencia no eliminada (`:66`). Sin cuenta → `Ignored`.
2. Busca el usuario por id local y, si no, por referencia (incluidos eliminados).
3. **Activar** (`:90`): si no hay vinculado, busca por `username` entre los que no tienen referencia; si no existe, lo crea con `RegisterUserService` y una contraseña aleatoria de 64 caracteres hexadecimales. Vincula, restaura e iguala los roles del catálogo (`equalizeRoles()`, `:204`).
4. **Desactivar** (`:119`): vincula y elimina lógicamente.
5. Solo guarda si se han registrado eventos nuevos (`saveIfChanged()`).

| Motivo de `Conflict` | Cuándo |
|---|---|
| `REASON_INTEGRATION_USER` | El usuario resuelto es el de integración |
| `REASON_OTHER_ACCOUNT` | Es de otra cuenta o no tiene cuenta |
| `REASON_REFERENCE_TAKEN` | Otro usuario ya tiene esa referencia |
| `REASON_USERNAME_TAKEN` | El `username` está ocupado al crear o restaurar |

`Conflict` e `Ignored` no generan respuesta. Solo `Applied` publica `UserReported`.

Como el alta pasa por `RegisterUserService`, se publica `UserRegistered` y actúan sus suscriptores: `WelcomeUserNotifier` (notificación interna y correo con enlace para generar contraseña) y, con `HUMAN_RESOURCES_ENABLED`, la vinculación del empleado. Restaurar o vincular un usuario existente no envía correo.

### Inventarios

- `AccountSnapshotRequestedHandler`: si la lista `platforms` está vacía o incluye la plataforma, publica un informe por cuenta no eliminada, **primero las consultoras** (`ListReportableAccountsService`).
- `UserSnapshotRequestedHandler`: un informe por usuario no eliminado de cada cuenta no eliminada (`ListReportableUsersService`).

Los payloads salientes están en `Security/Application/Integration/`; sus fixtures, en `tests/Unit/Security/Application/Integration/fixtures/`. En `platform.user.reported`, `accountRef` viaja solo en el sobre y `roles` contiene únicamente roles del catálogo.

## Autorización y ámbito

`ReplicaManagementPolicy`:

- `locksAccounts()` (`:22`): modo réplica **y** no se está procesando un evento entrante.
- `locksUser($subject)` (`:31`): además, el usuario afectado tiene cuenta.
- `lockedRolesFor($subject)` (`:37`): el catálogo sincronizable si el usuario está bloqueado.

Sin ajustes inyectados la política es permisiva: `new ReplicaManagementPolicy()` es el valor por defecto en authorizers, servicios y tests.

| Operación en réplica | Resultado | Dónde |
|---|---|---|
| Registrar o eliminar una cuenta | Denegado | `AccountAuthorizer::canRegister` / `canRemove` |
| Cambiar nombre, estado, tipo o consultora | `UnauthorizedActionException` | `UpdateAccountService:43`, `AssignConsultantService:41`, `ChangeConsultantStatusService:41` |
| Cambiar el permiso de tokens de API | Permitido | — |
| Registrar o eliminar un usuario con cuenta | Denegado | `UserAuthorizer::canRegister` / `canRemove` |
| Dar o quitar un rol del catálogo a un usuario con cuenta | Denegado | `UserAuthorizer::canChangeRole` |
| Usuarios sin cuenta | Permitido | — |
| Contraseña, idioma, foto, segundo factor, tokens de API, roles fuera del catálogo | Permitido | — |

El bloqueo vale para todos los roles, `SuperAdmin` incluido, y para web, API, consola, asistente y acciones masivas, porque todos pasan por esos servicios. La interfaz además:

- oculta «Registrar» y las acciones masivas en el listado de cuentas;
- deshabilita cuatro campos de la edición de cuenta;
- quita el campo «Cuenta» del alta de usuario de administración;
- quita los roles del catálogo del desplegable en la edición de usuario (así `EditUserTrait` tampoco los retira).

Las acciones masivas de usuarios **no** se ocultan: fallan elemento a elemento en los usuarios con cuenta.

## Persistencia y migración

| Tabla | Columna | Índice único |
|---|---|---|
| `account` | `account_ref VARCHAR(64) NULL` | `UNIQ_account_account_ref` |
| `user` | `user_ref VARCHAR(64) NULL` | `UNIQ_user_user_ref` |

Migración: `migrations/Version20261210123547.php` (coincide con `migration.sql`; sin backfill). Los vínculos se rellenan con los eventos del ERP. `DoctrineUserRepository::add()` copia `userRef` cuando reconstruye el agregado para asociarle la cuenta.

`findIncludingRemoved()` y `findByReference()` usan consultas propias sin el filtro `removed`.

## Configuración y operación

| Variable | Por defecto | Uso |
|---|---|---|
| `ACCOUNT_SYNCHRONIZATION_MODE` | `disabled` | `disabled`, `source` o `replica`; un valor distinto falla al resolver el parámetro (`env(enum:...)`) |
| `ACCOUNT_SYNCHRONIZATION_SOURCE` | `bioscore-erp` | Único emisor aceptado |

Para activar una réplica:

1. Aplicar la migración (`make migrate`).
2. Configurar `ACCOUNT_SYNCHRONIZATION_MODE=replica`, `INTEGRATION_EVENTS_ENABLED=true`, `INTEGRATION_PLATFORM` con el valor que usa el ERP e `INTEGRATION_USERNAME` con un administrador **sin cuenta**.
3. Mantener en marcha el consumidor y el relay (`make integration-consume`, `make integration-relay`).
4. Lanzar desde el ERP el inventario de cuentas y después el de usuarios.

**El bloqueo se aplica en cuanto se activa el modo**, haya llegado o no la carga inicial.

Prueba sin broker: `make sf c="integration:inject fichero.json"` con un sobre de `erp.account.synchronized`; la respuesta queda en el outbox (`make sf c="integration:outbox:list"`).

## Cómo extenderlo

**Catálogo de roles de una plataforma:** implementa `SynchronizedRoleCatalog` y sustituye el alias en el `services.yaml` de la plataforma:

```yaml
App\Security\Application\User\Synchronize\SynchronizedRoleCatalog: '@App\Certification\…\CertificationSynchronizedRoleCatalog'
```

El catálogo gobierna a la vez qué roles se igualan, cuáles se informan y cuáles quedan bloqueados. Debe coincidir con el que declara el ERP.

**Sincronizar un dato más de la cuenta o del usuario:**

1. Acordar el campo en el contrato (README y ERP).
2. Leerlo en el handler y añadirlo al `Synchronize*Request`.
3. Aplicarlo en el servicio con un método del agregado, también en el camino de baja si corresponde.
4. Añadirlo a `AccountReported` / `UserReported` si la plataforma debe confirmarlo.
5. Bloquear su edición local: `changesSynchronizedData()` en `UpdateAccountService` o el authorizer, más el formulario y el aviso de la pantalla.

**Un caso de uso nuevo que cambie datos sincronizados** debe consultar `ReplicaManagementPolicy`: no hay un bloqueo central en el repositorio ni en el agregado.

Trampas:

- La excepción del bloqueo depende de `IntegrationContext::enter()`. Llamar a un handler fuera del consumidor sin entrar en el contexto hace que las altas fallen con `UnauthorizedActionException`.
- `InMemoryUserRepository::add()` no vuelve a comprobar el `username` de un usuario ya guardado, a diferencia de Doctrine: la lógica de conflictos no puede apoyarse en que `add()` lance.
- `InMemoryAccountSynchronizationSettings` no implementa `ResetInterface` a propósito (el modo se perdería entre peticiones de un escenario Behat); lo restablece el `@AfterScenario` de `SecurityContext`.
- Ninguno de los repositorios InMemory impone la unicidad de la referencia.

## Tests

| Ámbito | Ficheros |
|---|---|
| Política y bloqueo | `tests/Unit/Security/Application/Synchronization/`, tests de authorizers y de servicios de cuenta y usuario |
| Sincronización e inventarios | `tests/Unit/Security/Application/{Account,User}/{Synchronize,Report}/` |
| Eventos salientes | `tests/Unit/Security/Application/Integration/` |
| Handlers y catálogo | `tests/Unit/Security/Infrastructure/Integration/` |
| Dominio y repositorios | `tests/Unit/Security/Domain/Model/{Account,User}/` |
| Aceptación | `tests/Acceptance/Security/{account-synchronization,replica-account-management}.feature` |

```bash
make test-unit options="--filter Synchron"
make test-acceptance options="tests/Acceptance/Security/account-synchronization.feature"
make test-acceptance options="tests/Acceptance/Security/replica-account-management.feature"
make test-parallel
```

El paso `Given this platform is a synchronization replica` activa el modo solo en ese escenario.

Última verificación registrada en `review.md` (revisión 3): `make phpstan`, `make cs` y `make test-parallel` sin errores.

## Desviaciones y deuda

Las desviaciones respecto al plan están en `plan.md`, sección *Implementación*. `review.md` no tiene hallazgos abiertos.

Deuda conocida:

- `DoctrineUserRepository::add()`: si el usuario trae `accountId` sin `account` (cuenta inexistente), persiste una copia del agregado y un segundo `add()` lanza `EntityIdentityCollisionException`.
- `InMemoryUserRepository::add()` difiere de Doctrine en la comprobación del `username`.
- `EditUserTrait::ungrantRoles()` no hace nada si se envían los roles vacíos, así que desde la edición no se pueden quitar todos los roles.
- `HumanResources` desvincula el empleado al recibir `UserRemoved`, pero no tiene suscriptor para `UserRestored`: restaurar un usuario no vuelve a vincular su empleado en ese momento.
