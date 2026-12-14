# La calculadora de viajes de una propiedad usa la cuenta actual de la propiedad — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Revisión:** `review.md` · **Implementado:** 2026-12-14 · **Bounded Context:** `CarbonFootprint`

## Qué hace y por qué

`TripCalculationLink::accountId` solo se asigna al registrar el enlace (`TripCalculationLinkRegistered`) y ningún evento lo cambia. Cuando una propiedad cambiaba de cuenta (`Property::update()` o `Property::releaseAccount()`), su calculadora pública seguía ofreciendo los proyectos, la marca y el crédito de la cuenta anterior y registraba allí las aportaciones.

La cuenta efectiva se resuelve ahora al leer: `GetTripCalculationLinkByTokenService` ya cargaba la propiedad y expone su cuenta actual en `GetTripCalculationLinkByTokenResponse::$accountId`. No hay migración ni sincronización de datos, y los enlaces existentes quedan corregidos (ver *Decisiones tomadas* en el plan).

El mismo criterio se aplica al recuento de calculadoras y cálculos del panel: cuentan en la cuenta actual de la propiedad.

**Regla a recordar:** en un enlace de propiedad, `TripCalculationLink::accountId()` es la cuenta que tenía la propiedad al crear el enlace. No sirve para decidir nada. En un enlace de cuenta sigue siendo la cuenta propietaria.

## Mapa de piezas

Todas las rutas parten de `src/CarbonFootprint/`. Todo es modificado; no hay ficheros nuevos, plantillas, rutas ni traducciones.

| Capa | Fichero | Papel |
|---|---|---|
| Aplicación | `Application/TripCalculationLink/GetByToken/GetTripCalculationLinkByTokenResponse.php` | Nueva propiedad `?AccountId $accountId` |
| Aplicación | `Application/TripCalculationLink/GetByToken/GetTripCalculationLinkByTokenService.php` | Rellena la cuenta efectiva |
| Aplicación | `Application/Dashboard/DashboardCompensationsCalculator.php` | Selecciona los enlaces por las propiedades actuales de la cuenta |
| Dominio | `Domain/Model/TripCalculationLink/TripCalculationLinkFilter.php` | Nuevo criterio `propertyIds` |
| Persistencia | `Infrastructure/Persistence/{Doctrine,InMemory}/Repository/*TripCalculationLinkRepository.php` | Implementan `propertyIds` |
| Web pública | `Infrastructure/UI/Web/Public/PropertyTrip/{IndexController,ResultController}.php`, `Step/TripController.php` | Marca y cuenta desde la respuesta |
| Web pública | `…/PropertyTrip/Contribution/PropertyTripContributionTrait.php` | Marca, validación de aportaciones; desaparece `accountIdOf()` |
| Web pública | `…/PropertyTrip/Contribution/{Choose,Project,Checkout,Contact}Controller.php` | `$link->accountId` |
| Web pública | `…/PropertyTrip/Contest/{Enter,Thanks}Controller.php` | `$link->accountId` |
| Web pública | `…/PropertyTrip/Contribution/CancelController.php` | Validación común y destino según la cuenta |
| Web pública | `…/PropertyTrip/Contribution/{Certificate,CertificateEmail}Controller.php` | Certificado con la cuenta de la aportación |

## Resolución de la cuenta

`GetTripCalculationLinkByTokenService.php:42-87`:

| Enlace | Cuenta efectiva | Funcionalidad exigida (sobre esa cuenta) |
|---|---|---|
| De cuenta | `$tripCalculationLink->accountId()` | `AccountFeature::AccountTripCalculator` |
| De propiedad | `$property->accountId()` | `AccountFeature::PropertyTripCalculators` (`:73`) |

Si la propiedad no existe, no tiene cuenta o su cuenta actual no tiene la funcionalidad, se lanza `TripCalculationLinkTokenInvalidException` y toda la parte pública del enlace responde como enlace inválido (404), incluidas la confirmación y el certificado de aportaciones anteriores. Es una decisión confirmada por el usuario (`review.md`, Q1).

## Flujo de una operación

### Calcular y aportar

1. `IndexController.php:48`, `Step/TripController.php:55`, `ResultController.php:58` y `PropertyTripContributionTrait.php:66` (`resolveLink`) aplican `brandFor()` con la cuenta efectiva.
2. `ResultController.php:73-87` pide las opciones con esa cuenta (`ListContributionOptionsRequest`, `allowSharedCredit: true`, `propertyId`). El botón «Compensar mi huella» lleva a la elección de proyecto o, sin opciones y con compensación activa (`ListContributionOptionsResponse::offersContact()`), al formulario de contacto.
3. Los controladores de elección, proyecto, pago, contacto y concurso usan `$link->accountId` y exigen `instanceof AccountId`. La aportación se registra en la cuenta actual y el crédito propio o compartido se busca a partir de ella.

### Acceder a una aportación ya hecha

`PropertyTripContributionTrait::resolveContribution()` (`:86-105`) acepta la aportación si:

- existe,
- su origen es el que corresponde al enlace (`TripCalculationContributionOrigin::for()`),
- tiene `originId`,
- el cálculo de ese `originId` pertenece a **este** enlace (`resolveTripCalculation()`, `:71-84`).

Ya no compara cuentas. La pertenencia del cálculo al enlace es la única barrera entre enlaces: no la relajes sin sustituirla.

Lo usan `ReturnController.php:66`, `CancelController.php:56`, `CertificateController.php:65` y `CertificateEmailController.php:68`. Los dos últimos pasan a `ContributionCertificateTrait::resolveCertificate()` la cuenta **de la aportación**, no la del enlace. El trait no cambia (lo comparten encuestas y compensación del Propietario); en este flujo su comparación de cuentas se cumple siempre, así que el control de acceso es `resolveContribution()`.

### Cancelar el pago

`CancelController.php:56-80`:

| Cuenta de la aportación | Destino |
|---|---|
| Igual a la efectiva del enlace | `_contribution_checkout` del mismo proyecto |
| Distinta (la propiedad cambió de cuenta) | `_result` del cálculo |

En ambos casos se añade el aviso «Has cancelado el pago. Puedes volver a intentarlo cuando quieras.». El desvío al resultado evita un 404 cuando la cuenta actual no ofrece el proyecto (`review.md`, B1) y **sustituye a lo escrito en el plan**, que decía checkout.

Cancelar no libera la reserva pendiente. `RegisterProjectContributionService.php:109` la busca por origen y cálculo, sin cuenta, así que un nuevo pago del mismo cálculo mientras siga viva recibe «Ya tienes un pago en curso para este resultado. Termínalo o espera una hora para empezar otro.».

## Panel de compensaciones

`DashboardCompensationsCalculator::tripCalculationLinks()` (`:166-180`):

- Cuenta nula (panel de administración): todos los enlaces, como antes.
- Con cuenta: el enlace de cuenta (`findForAccount()`), si existe, más los enlaces de las propiedades actuales de la cuenta (`PropertyRepository::findByFilter(new PropertyFilter(accountId: …))` y `TripCalculationLinkFilter(propertyIds: …)`).

Consecuencias:

- El histórico de cálculos de una propiedad pasa entero a la cuenta nueva.
- Las propiedades eliminadas dejan de contar, porque `findByFilter` las excluye.
- El contador `tripCalculationLinks`, que la interfaz rotula «alojamientos con calculadora», sigue incluyendo el enlace de cuenta.
- Las aportaciones se quedan en su cuenta original, así que la participación voluntaria de ambas cuentas mezcla periodos.

## Autorización y ámbito

- La parte pública es anónima; el acceso se limita por token, por `PublicFormRateLimiter` y por las comprobaciones anteriores.
- Las pantallas privadas de la calculadora de una propiedad (`/carbon-footprint/property-trip-calculations/{propertyId}`) ya autorizaban sobre la propiedad y por tanto sobre su cuenta actual; no cambian.
- El cambio de cuenta lo hace un Administrador: `Admin/Property/EditController` exige `Action::Admin`, o la acción masiva «Asignar cuenta» (`Property/…/Bulk/AssignAccount.php`).

## Persistencia y migración

Sin migración ni cambios de esquema. `TripCalculationLinkFilter::$propertyIds` (`list<PropertyId>|null`): `null` no filtra y una lista vacía no devuelve nada (`1 = 0` en Doctrine, `DoctrineTripCalculationLinkRepository.php:139-148`).

## Configuración y operación

No hay variables, colas, comandos ni correos nuevos.

Antes de desplegar conviene listar las propiedades cuyo comportamiento visible va a cambiar:

```sql
SELECT p.id, p.name, p.account_id AS cuenta_actual, l.account_id AS cuenta_calculadora
FROM properties p
JOIN trip_calculation_links l ON l.property_id = p.id
WHERE p.account_id IS NULL OR p.account_id <> l.account_id;
```

Las que aparezcan dejarán de ofrecer los proyectos de la cuenta anterior. La causa del caso que originó el plan no está confirmada con datos.

## Cómo extenderlo

Para añadir una pantalla pública a la calculadora de viajes:

1. Resuelve el enlace con `resolveLink()` (aplica ya la marca) o con `GetTripCalculationLinkByTokenService`.
2. Usa `$link->accountId`, nunca `$link->tripCalculationLink->accountId()`.
3. Si la URL recibe un id de cálculo, valídalo con `resolveTripCalculation()`; si recibe un id de aportación, con `resolveContribution()`.
4. Si la operación actúa sobre una aportación ya registrada, usa `$projectContribution->accountId()`; si crea algo nuevo, la cuenta del enlace.

Para una consulta privada por cuenta sobre calculadoras de propiedad, parte de las propiedades actuales de la cuenta y filtra con `propertyIds`. `TripCalculationLinkFilter(accountId: …)` devuelve los enlaces por su cuenta de creación.

## Tests

- **Unitarios:** `GetTripCalculationLinkByTokenServiceTest` (cuenta actual y funcionalidad evaluada sobre ella), `TripCalculationLinkRepositoryTest` (filtro `propertyIds`, ejecutado por las variantes Doctrine e InMemory), `DashboardCompensationsCalculatorTest` (propiedad que cambia de cuenta) y las construcciones actualizadas en `GetAdminDashboardServiceTest` y `GetOwnerDashboardServiceTest`.
- **Aceptación:** `tests/Acceptance/CarbonFootprint/property-trip-public.feature` (proyectos, aportación y crédito, las dos cancelaciones, 404 entre enlaces y marca) y `tests/Acceptance/Balance/contribution-certificates.feature` (confirmación, descarga y reenvío tras el cambio, con sus 404). El paso de reenvío está en `BalanceContext.php`.

```bash
make test-unit options="--filter 'GetTripCalculationLinkByToken|TripCalculationLinkRepository|DashboardCompensationsCalculator'"
make test-acceptance options="tests/Acceptance/CarbonFootprint/property-trip-public.feature"
make test-acceptance options="tests/Acceptance/Balance/contribution-certificates.feature"
```

## Desviaciones y deuda

- `plan.md` (`## Implementación`) no declara desviaciones ni deuda.
- La corrección B1 posterior cambió el destino de la cancelación de una aportación de la cuenta anterior (resultado en lugar de checkout); el texto del plan no se actualizó.
- `review.md` no tiene hallazgos abiertos (revisión 3).
- Fuera de alcance: ofrecer los proyectos sociales del distribuidor a sus adheridos, reasignar aportaciones ya registradas, encuestas de asistentes y calculadora de viajes de la cuenta.
