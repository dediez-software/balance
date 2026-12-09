# Corrección de los hallazgos de la auditoría de seguridad del 2026-12-09 — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Revisión:** `review.md` (5 revisiones, 0 hallazgos abiertos) · **Implementado:** 2026-12-09 · **Bounded Contexts:** `CarbonFootprint`, `Balance`, `Payments`, `Shared`, `DataExchange`, `Security` (solo en tests)
- **Migración:** ninguna. No cambia ningún mapping.

## Qué hace y por qué

La auditoría `security-reviewer` del 2026-12-09 confirmó ocho vulnerabilidades (S1–S8). El plan corrige seis; S4 (SSO sin segundo factor, viene de la rama `biohydra`) y S5 (sin cotas en las respuestas públicas) se dejan fuera por decisión del usuario. Los identificadores se conservan para cruzarlos con la auditoría.

| ID | Qué se cierra | Dónde |
|---|---|---|
| S1 / S1b | Un Owner asignaba a la huella de su evento proveedores o empleados de otra cuenta, y la ficha de una aportación mostraba el nombre de un evento ajeno | `CarbonFootprint` |
| S2 | Un anónimo con el token de una encuesta o calculadora de viaje podía reservar 12 h todo el crédito de un proyecto | `CarbonFootprint`, `Balance` |
| S3 | SSRF y lectura de ficheros al generar el PDF por imágenes Markdown | `Shared` |
| S6 | Siete acciones con efectos por GET sin token CSRF | `Payments`, `CarbonFootprint`, `Balance`, `DataExchange` |
| S7 | Inyección de fórmulas en el CSV de remesas | `Payments`, `Shared` |
| S8 | Acaparar premios de un concurso con variantes del mismo email | `CarbonFootprint` |

Decisiones de diseño (tabla *Decisiones tomadas* de `plan.md`):

- **Defensa donde se escribe, no donde se llama (S1).** La regla de cuenta vive en los servicios de registro, igual que en `RegisterOrganizationalProviderContributionService`, y los servicios de asignación validan **antes de persistir nada** para no dejar cambios parciales.
- **Reserva corta y única solo en lo público (S2).** El flujo de Owner no cambia; se activa con campos opcionales de la petición que solo rellenan los dos `CheckoutController` públicos.
- **Un solo embudo para las imágenes (S3).** `markdownToStyledHtml` es el único paso Markdown → TCPDF.
- **CSRF por sesión, no stateless (S6).** El plan prescribía `stateless_token_ids`; la revisión (C1, A1) lo corrigió: ver «Autorización y ámbito».

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Dominio | `src/Balance/Domain/Model/ProjectContribution/ContributionAlreadyInProgressException.php` | Excepción (código 409) cuando ya hay una reserva viva del mismo origen | Nuevo |
| Dominio | `src/Balance/Domain/Model/ProjectContribution/ProjectContributionRepository.php:55` | Método `hasLivePendingForOrigin` | Modificado |
| Dominio | `src/CarbonFootprint/Domain/Model/ContestEntry/ContestEntry.php:424` | `canonicalEmail()` | Modificado |
| Aplicación | `src/CarbonFootprint/Application/ProviderContribution/Register/RegisterProviderContributionService.php:50` | Regla de cuenta del proveedor | Modificado |
| Aplicación | `src/CarbonFootprint/Application/EmployeeContribution/Register/RegisterEmployeeContributionService.php:50` | Regla de cuenta del empleado | Modificado |
| Aplicación | `.../ProviderContribution/AssignProviders/AssignProvidersService.php` y `.../EmployeeContribution/AssignEmployees/AssignEmployeesService.php` | Validación previa (`ensureAssignable`) | Modificado |
| Aplicación | `.../ProviderContribution/Show/GetProviderContributionDetail{Service,Response}.php` y `.../EmployeeContribution/Show/GetEmployeeContributionDetail{Service,Response}.php` | Devuelven el `eventId` de la huella | Modificado |
| Aplicación | `src/Balance/Application/ProjectContribution/Register/RegisterProjectContributionRequest.php:37-38`, `RegisterProjectContributionService.php:45,109` | `reservationHours`, `onePendingPerOrigin` | Modificado |
| Aplicación | `src/CarbonFootprint/Application/ContestEntry/CheckEligibility/CheckContestEntryEligibilityService.php` | Comparación por email canónico | Modificado |
| Persistencia | `DoctrineProjectContributionRepository.php:253`, `InMemoryProjectContributionRepository.php:148` | `hasLivePendingForOrigin` | Modificado |
| Infra web | `Public/PublicFormRateLimiter.php` (`checkPayment`), `Public/AttendeeSurvey/Contribution/CheckoutController.php`, `Public/PropertyTrip/Contribution/CheckoutController.php`, `ProjectContribution/ContributionContext.php`, `ProjectContribution/ContributionCheckoutHandler.php:231,244` | Limitador de pago, contexto y aviso | Modificado |
| Infra web | `EventCarbonFootprint/{Provider,Employee}Contribution/ShowController.php` | 404 si el evento de la URL no es el de la huella | Modificado |
| Infra web | `Shared/Infrastructure/Symfony/Event/CsrfProtectedListener.php` | Filtros `Sec-Fetch-Dest` y `Sec-Fetch-Site` | Modificado |
| Infra web | Siete controladores con `#[CsrfProtected]` (ver tabla en «Autorización») | | Modificado |
| Infra web | `DataExchange/.../Import/AssignValuesController.php`, `templates/data_exchange/import/assign-values.html.twig` | Ya no auto-redirige a `import_finish` | Modificado |
| Infra | `src/Shared/Infrastructure/Spreadsheet/SpreadsheetFormulaGuard.php` | Neutralización de fórmulas compartida | Nuevo |
| Infra | `src/DataExchange/Infrastructure/Persistence/Writer/SpreadsheetWriter.php`, `src/Payments/Infrastructure/Remittance/CsvRemittanceGenerator.php:43,48` | Usan el guard | Modificado |
| Infra | `src/Shared/Infrastructure/Tcpdf/GenericGenerator.php:431` | `<img>` → texto alternativo | Modificado |
| Config | `config/packages/csrf.yaml`, `config/packages/rate_limiter.yaml:79,167`, `config/services.yaml:20`, `src/CarbonFootprint/Infrastructure/Symfony/DependencyInjection/services.yaml:14,28,36` | Ver «Configuración» | Modificado |
| Plantillas | `templates/{payments/admin/payee,carbon_footprint/admin/emission_factor_groups,balance/projects,balance/credits,event_operations/events}/*.twig` | `_token` en los enlaces | Modificado |
| Traducciones | `translations/messages+intl-icu.{es,en}.xlf` | Aviso de pago en curso y aviso de «Continuar» | Modificado |

## Modelo de dominio

- **`ContestEntry::canonicalEmail(string): string`** (`ContestEntry.php:424`). Parte de `normalizedEmail` (minúsculas, sin espacios), separa por el último `@`, corta la parte local desde el primer `+` (si queda vacía conserva la original) y, para `gmail.com`/`googlemail.com`, quita los puntos y unifica el dominio a `gmail.com`. `normalizedEmail` no cambia: es lo que se guarda y lo que usa la restricción única `uq_contest_entry_email`.
- **`ProjectContributionRepository::hasLivePendingForOrigin(origin, originId, now)`**: verdadero si hay una aportación `Pending` de ese origen con `expiresAt > now`.
- **`ContributionAlreadyInProgressException`**: `RuntimeException` con código 409 y mensaje fijo.

## Flujo de una operación

### S1 — asignar proveedores o empleados a la huella de un evento

`ProvidersController` / `EmployeesController` → `AssignProvidersService` / `AssignEmployeesService`:

1. Autoriza `Edit` sobre la huella y carga las aportaciones existentes.
2. Obtiene `accountId` de la huella (lanza `EventCarbonFootprint has no accountId` si es null).
3. **Antes del primer `add()`** recorre los ids solicitados y, para los que **no** tienen aportación, llama a `ensureAssignable` (`AssignEmployeesService.php:144-151`): `null`, dado de baja o de otra cuenta → `\InvalidArgumentException('Provider not found' | 'Employee not found')`. Los ya asignados no se validan, para que dar de baja después a un proveedor no impida volver a guardar el paso.
4. Ignora/reactiva existentes y registra las nuevas llamando a `RegisterProviderContributionService` / `RegisterEmployeeContributionService`, que repiten la regla (`RegisterProviderContributionService.php:50`, `RegisterEmployeeContributionService.php:50`) para proteger a cualquier otro llamante.
5. Los controladores capturan `\InvalidArgumentException` y muestran «No se han podido asignar los proveedores: {error}» (o empleados) con el mensaje traducido («Proveedor no encontrado» / «Empleado no encontrado»). No se distingue inexistente de ajeno.

### S1b — ficha de una aportación

`GetProviderContributionDetailService` devuelve `eventId` desde `$eventCarbonFootprint->eventId()`; `GetEmployeeContributionDetailService` carga ahora la huella (dependencia nueva `EventCarbonFootprintRepository`) y, si no hay huella, `eventId` queda null. `ShowController` responde 404 si `$response->eventId` es null o distinto del de la URL, y carga el evento con ese id, no con el de la URL (`ProviderContribution/ShowController.php:41,52`).

### S2 — pagar una compensación desde un flujo público

```mermaid
sequenceDiagram
    participant V as Visitante
    participant C as CheckoutController (público)
    participant H as ContributionCheckoutHandler
    participant S as RegisterProjectContributionService
    V->>C: POST contribution[pay]
    C->>C: CSRF del formulario
    C->>C: PublicFormRateLimiter::checkPayment (5/h/IP) -> 429
    C->>H: ContributionContext(reservationHours=1, onePendingPerOrigin=true)
    H->>S: RegisterProjectContributionRequest
    S->>S: withLock(crédito) -> reserve()
    S-->>S: hasLivePendingForOrigin -> ContributionAlreadyInProgressException
    S->>H: reserva Pending (caduca a la hora) + sesión de pago
    H-->>V: redirección a la pasarela, o aviso danger
```

- El limitador solo cuenta los POST con `contribution[pay]` (`AttendeeSurvey/Contribution/CheckoutController.php:67`); encuesta y calculadora de viaje comparten el limitador `public_contribution_checkout`.
- La regla «una reserva viva por origen» está dentro de `reserve()` (`RegisterProjectContributionService.php:109-111`), bajo `CreditReservationLock::withLock`, tras cotizar y antes de validar importe y crédito.
- `expiresAt = now + ($request->reservationHours ?? $this->reservationHours)` (`:45`); la sesión de pago y el comando diferido de caducidad usan ese mismo instante. Sin los campos nuevos (flujo de Owner) todo sigue igual: 12 h y sin límite por origen.
- El handler captura `ContributionAlreadyInProgressException` y muestra el aviso `danger` «Ya tienes un pago en curso para este resultado. Termínalo o espera una hora para empezar otro.» (`ContributionCheckoutHandler.php:244-247`).
- No se libera la reserva al cancelar en la pasarela (`PaymentGateway` no puede caducar sesiones): el visitante espera a que caduque. Es el coste aceptado en el plan.

### S3 — PDF del informe

`GenericGenerator::markdownToStyledHtml` (`:428-431`) sustituye cada `<img …>` del HTML por el contenido de su atributo `alt` justo después de `mdToHtml`. CommonMark ya escapa el `alt`. Un barrido de `writeHTML(` en `src/` confirmó que el resto del HTML con datos va con `htmlspecialchars`, así que este embudo cierra el vector en todos los generadores.

### S6 — acciones GET con efectos

`CsrfProtectedListener` (`ControllerEvent`) aplica, en este orden, a todo controlador con `#[CsrfProtected]`:

1. `Sec-Fetch-Dest` presente y distinto de `document`/`empty` → 403 (bloquea `<img>`, `<iframe>`, etc.).
2. `Sec-Fetch-Site` presente y distinto de `same-origin`/`none` → 403 (bloquea navegaciones desde otro sitio).
3. Token `_token` (query o body) inválido para el `tokenId` → 403 `Invalid CSRF token.`

### S7 y S8

- S7: `SpreadsheetFormulaGuard::neutralize` antepone `'` a los valores que empiezan por `= + - @ \t \r`; `CsvRemittanceGenerator` lo aplica a `creditorName` y `concept`. `SpreadsheetWriter` usa `isFormula`/`neutralize` con el mismo comportamiento que antes.
- S8: `CheckContestEntryEligibilityService` conserva la comparación exacta y añade, si el email no está vacío, un recorrido de `findByFilter(new ContestEntryFilter($contest->id(), limit: 0))` comparando `canonicalEmail`; se saltan las entradas con email purgado (`null`) y la `$pendingEntry` que se está retomando. Bloquean todos los estados.

## Autorización y ámbito

Los permisos de las acciones no cambian; lo que cambia es el ámbito de los datos (S1) y la protección de las peticiones (S6).

| Ruta (nombre) | Controlador | `tokenId` | Plantilla que pinta el enlace |
|---|---|---|---|
| `/admin/payees/block/{payeeId}` (`admin_payees_block`) | `Payments/.../Admin/Payee/BlockController` | `payee-block` | `payments/admin/payee/list.html.twig:46` |
| `/admin/emission-factor-groups/set-default/{id}` | `CarbonFootprint/.../Admin/EmissionFactorGroup/SetDefaultController` | `emission-factor-group-default` | `carbon_footprint/admin/emission_factor_groups/list.html.twig:42` |
| `/projects/{projectId}/select` | `Balance/.../AccountProject/SelectController` | `project-select` | `balance/projects/list.html.twig:36`, `view.html.twig:18` |
| `/projects/{projectId}/deselect` | `.../AccountProject/DeselectController` | `project-deselect` | `balance/projects/list.html.twig:34`, `view.html.twig:9` |
| `/credits/purchases/{id}/cancel` | `Balance/.../CreditPurchase/CancelController` | `cancel` | `balance/credits/list.html.twig:108`, `balance/projects/view.html.twig:112` |
| `/{code}/import/{id}/finish` (`import_finish`) | `DataExchange/.../Import/FinishController` | `import-finish` | solo `AssignValuesController.php:71` (redirección tras POST válido) |
| `/events/{eventId}/carbon-footprint/register` | `CarbonFootprint/.../EventCarbonFootprint/RegisterController` | `event-carbon-footprint-register` | `event_operations/events/list.html.twig:47` |

Diferencias con el plan, impuestas por la revisión:

- **Los ids de acciones GET ya no son stateless** (C1). Un id en `stateless_token_ids` hace que `csrf_token()` devuelva el literal público `csrf-token`, válido para cualquiera con `Sec-Fetch-Site: same-origin`. `config/packages/csrf.yaml` solo conserva `submit`, `authenticate` y los ids de rutas únicamente POST (`two-factor`, `execute-plan`, `discard-plan`, `stop-assistant`, `rename-conversation`, `remove-conversation`). Todos los demás (`remove`, `cancel`, `revoke`, `switch_user`, `logout`, `mark_as_read`…) usan token ligado a la sesión. Regla para el futuro: **nunca añadir a `stateless_token_ids` el id de una acción GET**.
- **`AssignValuesController` ya no redirige en GET** (A1). Antes, si todos los campos estaban emparejados, un GET emitía un token de sesión válido y redirigía a `import_finish`, saltándose la protección. Ahora siempre renderiza el formulario (con un aviso «Todos los campos están configurados. Pulse Continuar para iniciar la importación.» si no queda ningún campo) y solo tras un POST válido redirige a `import_finish` con `_token`.
- `Select`, `Deselect` y `Cancel` ya no redirigen al `Referer`: van siempre a `projects_view` (`SelectController.php:53`) o `credits` (`CancelController.php:42`).

Impersonación: S1 usa el `accountId` de la huella, no el del usuario, por lo que es independiente de la cuenta que se esté impersonando.

## Persistencia y migración

Sin cambios de esquema ni migración. `hasLivePendingForOrigin` usa el índice existente `idx_project_contribution_origin (origin, origin_id)`; la comparación de S8 se hace en memoria sobre las entradas del concurso.

## Configuración y operación

| Elemento | Valor | Dónde |
|---|---|---|
| Parámetro `app.contribution.public_reservation_hours` | `1` (el de Owner, `app.contribution.reservation_hours`, sigue en `12`) | `config/services.yaml:19-20` |
| Bind `int $publicReservationHours` | Inyectado a los dos `CheckoutController` públicos | `CarbonFootprint/.../services.yaml:14` |
| Limitador `public_contribution_checkout` | `sliding_window`, 5 por hora, por IP | `config/packages/rate_limiter.yaml:79`; en `when@test` (`:167`) con `cache_pool: rate_limiter_test.cache`, que se limpia por escenario |
| `PublicFormRateLimiter` | Cuarto argumento `$paymentLimiter` en sus dos definiciones | `CarbonFootprint/.../services.yaml:28,36` |

Operación: tras desplegar, los enlaces ya pintados con el token antiguo dejan de valer (403) hasta recargar la página. Las reservas vivas anteriores caducan solas a las 12 h; los informes y aportaciones ya creados no se tocan (decisión P9). No se limpian aportaciones ya creadas con proveedores o empleados de otra cuenta (P1).

## Cómo extenderlo

- **Proteger una nueva acción GET con efectos:** 1) `#[CsrfProtected('<id>')]` en la clase; 2) `'_token': csrf_token('<id>')` en el `path()` del enlace; 3) **no** añadir el id a `stateless_token_ids`; 4) en Behat, `When I go to "…" with csrf token "<id>"` y un escenario con `?_token=csrf-token` desde el mismo origen (`I go to :path from the same origin`) que espere 403; 5) no emitir el token desde otro GET (ver A1).
- **Reserva única por origen en otro flujo público:** construir el `ContributionContext` con `reservationHours` y `onePendingPerOrigin: true` y llamar a `checkPayment()` del limitador del flujo.
- **Nuevo escritor de ficheros tabulares:** pasar los textos libres por `SpreadsheetFormulaGuard::neutralize`.
- **Nuevo generador PDF:** todo texto de usuario con Markdown debe pasar por `markdownToStyledHtml`; el resto de HTML, por `htmlspecialchars`.
- **Trampas:** `AssignProvidersService`/`AssignEmployeesService` deben seguir validando antes del primer `add()`; el flujo de Owner no debe activar `onePendingPerOrigin`; el limitador cuenta solo los «Pagar», no las visitas.

## Tests

Unitarios nuevos o ampliados: `RegisterProviderContributionServiceTest`, `RegisterEmployeeContributionServiceTest`, `AssignProvidersServiceTest`, `AssignEmployeesServiceTest`, `GetProviderContributionDetailServiceTest`, `GetEmployeeContributionDetailServiceTest`, `RegisterProjectContributionServiceTest`, `ProjectContributionRepositoryTest` (heredado por InMemory y Doctrine), `PublicFormRateLimiterTest`, `GenericGeneratorTest`, `SpreadsheetFormulaGuardTest`, `CsvRemittanceGeneratorTest`, `CheckContestEntryEligibilityServiceTest`, `ContestEntryCanonicalEmailTest` y `CsrfProtectedListenerTest` (`Sec-Fetch-Dest` e `image`/`iframe`, `Sec-Fetch-Site`).

Aceptación (Behat): `provider-contribution-owner-step`, `event-carbon-footprint-employees-step`, `provider-contribution-show`, `attendee-survey-contributions`, `contest-public-compensation` (reintento tras caducar el pago), `contest-public-calculation`, y un escenario sin token (403) y otro con `?_token=csrf-token` (403) por cada ruta de S6 (`payee_edit`, `emission-factor-group-set-default`, `account-project-select`, `account-project-deselect`, `credit_purchase_cancel`, `mobility-import`, `event-carbon-footprint-register`); los 18 `*-import.feature` usan el paso con token. `mobility-import.feature` incluye el escenario de A1. Pasos nuevos: `I go to :path from the same origin`, los pasos forzados de `CarbonFootprintContext` y los de `DataExchangeContext`; `AcceptanceClient::csrfToken()` toma el token de la sesión del cliente.

Ejecución: `make test-this test=tests/Unit/Shared/Infrastructure/Symfony/Event/CsrfProtectedListenerTest.php`, `make test-this test=tests/Acceptance/CarbonFootprint/mobility-import.feature`, o todo con `make test-parallel`.

## Desviaciones y deuda

- Desviaciones y deuda declaradas en `## Implementación` de `plan.md` (pasos Behat extra, avisos de S1 traducidos, `@dataProvider` por PHPUnit 9.6, catálogo `tr` atrasado, parámetro `Request $request` sin usar en `FinishController.php:28`).
- `review.md`: sin hallazgos abiertos. C1 (ids stateless) y A1 (redirección en GET) contradicen el plan y están corregidos en el código; `plan.md` queda desfasado en esos puntos. Riesgo residual aceptado (Q1): una sola petición anónima puede reservar durante 1 h todo el crédito disponible de un proyecto, porque S5 no se corrige y el limitador y la regla de una reserva por respuesta solo frenan la repetición desde una IP.
- Fuera de alcance: S4 (SSO sin segundo factor) y S5 (sin cotas ni límite de tramos en las respuestas públicas; sigue habiendo consultas a Google Places por tramo, contenidas solo por el limitador `*_places`).
