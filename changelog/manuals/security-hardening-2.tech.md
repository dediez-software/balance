# Endurecimiento de seguridad (auditoría de diciembre de 2026) — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-07 · **Revisión:** `review.md` (5 hallazgos, todos corregidos)
- **Bounded Contexts:** `Shared`, `Security`, `HumanResources`, `Property`, `Notifications`, `Library`
- **Migración:** no · **Dependencia nueva:** `symfony/html-sanitizer` `7.4.*` · **Variables de entorno nuevas:** ninguna

## Qué hace y por qué

Corrige las ocho vulnerabilidades (S1–S8) de la auditoría del 2026-12-07. Al ser biohydra la base común, los cambios llegan a todas las plataformas que la integren.

| Id | Problema | Corrección |
|----|----------|------------|
| S1 | `{% trans with %}` no escapaba sus parámetros (XSS almacenado, alcanzable sin sesión) | `NodeVisitor` de Twig que sanea cada parámetro al compilar |
| S2 | `_switch_user` con el segundo factor pendiente | El voter deniega con `TwoFactorToken` |
| S3 | `/api/login` emitía JWT con contraseña a usuarios con 2FA; `/api/login/sso` ignoraba su flag | 401 con contraseña si hay 2FA efectivo; 404 si el SSO Bioscore está apagado |
| S4 | Se podía gestionar a usuarios de rango superior | Jerarquía en `UserAuthorizer` y `ApiTokenAuthorizer` |
| S5 | Un Owner accedía a pantallas admin y movía empleados de cuenta | `IsGranted('ROLE_ADMIN')` y guarda de cambio de cuenta |
| S6 | Cuerpo de las notificaciones manuales pintado con `raw` | Markdown (`md_to_html`) para las que tienen remitente |
| S7 | El selector de archivos cambiaba la visibilidad sin permiso de edición | `Action::Edit` si cambia la visibilidad; se comprueba el tipo |
| S8 | La traza de la excepción salía en un aviso de las acciones masivas | Va al log; solo queda el aviso de fallo |

Las decisiones (sanear en vez de escapar, exigir token de API, alcance de la jerarquía) están en la tabla *Decisiones tomadas* de `plan.md`.

## Mapa de piezas

| Fichero | Rol | Estado |
|---|---|---|
| `src/Shared/Infrastructure/Symfony/Twig/EscapeTransParametersNodeVisitor.php` | S1: envuelve los parámetros de `{% trans with %}` | nuevo |
| `src/Shared/Infrastructure/Symfony/Twig/TransParameterSanitizerExtension.php` | S1: filtro `sanitize_trans_parameter` y registro del visitor | nuevo |
| `src/Shared/Infrastructure/Symfony/Twig/HtmlToTextExtension.php` | Filtro `html_to_text` para los resúmenes de notificación | nuevo |
| `config/packages/html_sanitizer.yaml` | Sanitizador `trans_parameter` | nuevo |
| `composer.json`, `composer.lock`, `config/reference.php` | Dependencia `symfony/html-sanitizer` | modificado |
| `templates/security/admin/events/detail/property.company{Registered,Updated,Removed}.html.twig` | Usaban `event.description`, que no existe | modificado |
| `src/Security/Infrastructure/Symfony/Security/UserImpersonationVoter.php` | S2 | modificado |
| `src/Security/Infrastructure/Symfony/Security/ApiToken/ApiLoginAuthenticator.php` | S3 | modificado |
| `src/Security/Infrastructure/UI/Api/LoginSso/LoginSsoController.php` | S3 | modificado |
| `src/Security/Application/User/UserAuthorizer.php` | S4 | modificado |
| `src/Security/Application/ApiToken/ApiTokenAuthorizer.php` | S4 | modificado |
| `src/HumanResources/Application/Employee/EmployeeAuthorizer.php`, `Update/UpdateEmployeeService.php` | S5 | modificado |
| `src/HumanResources/Infrastructure/UI/Web/Admin/Employee/*Controller.php` | S5: `IsGranted` | modificado |
| `src/Property/Infrastructure/UI/Web/Admin/{Brand,Category,Company,Country,Destination}/*Controller.php` | S5: `IsGranted` | modificado |
| `templates/notifications/user/show.html.twig`, `templates/notifications/email/notification.email.html.twig` | S6 | modificado |
| `src/Notifications/Application/Notification/Deliver/DeliverNotificationService.php` | S6: parámetro `sentByUser` | modificado |
| `templates/components/Topbar/Notifications.html.twig`, `templates/notifications/user/list.html.twig` | Usan `html_to_text` en lugar de `striptags` | modificado |
| `src/Library/Application/Media/Share/ShareMediaService.php`, `Infrastructure/Symfony/Form/Type/MediaPickerType.php` | S7 | modificado |
| `src/Shared/Infrastructure/UI/Web/CRUD/BulkTrait.php` | S8 | modificado |

El modelo de dominio no cambia: no hay agregados, eventos ni excepciones nuevas. Las reglas viven en authorizers y servicios.

## S1: saneado de los parámetros de `{% trans with %}`

`TransNode` no es un `PrintNode`, así que el autoescape de Twig nunca lo envolvía. El visitor actúa al compilar la plantilla.

1. `leaveNode()` (`EscapeTransParametersNodeVisitor.php:28`) solo actúa si el nodo es un `TransNode`, su `vars` es un array literal y la estrategia de autoescape por defecto de la plantilla es `html`.
2. `wrap()` (`:64`) trata cada valor:
   - Ternarios, `?:` y `??` (`OperatorEscapeInterface`): cada rama por separado.
   - Un filtro declarado `is_safe` `html` o `all` (`user_name`, `e`, `md_to_html`, `sanitize_html`): sin cambios.
   - Cualquier otra expresión: se envuelve en `sanitize_trans_parameter`.
3. `TransParameterSanitizerExtension::sanitize()` (`:32`): `null` y tipos no representables dan cadena vacía; `TranslatableInterface` se traduce; escalares y `Stringable` se convierten a texto. Si el texto **no contiene `<`** se devuelve con `htmlspecialchars` (así `@`, `+` y `=` no se codifican); si lo contiene, pasa por el sanitizador.

El sanitizador `trans_parameter` permite los elementos seguros, enlaces `http`, `https`, `mailto` y relativos, y medios `http`, `https` y relativos. Se conservan `<b>`, `<s>` o `<a href="https://…">`; desaparecen scripts, manejadores de eventos y `javascript:`. Trunca las entradas de más de 20.000 caracteres (valor por defecto de `HtmlSanitizerConfig`).

Límites del visitor:

- Las plantillas cuya estrategia no es `html` (`.txt.twig`) no se tocan.
- No tiene en cuenta los bloques `{% autoescape %}`.
- El texto del mensaje (catálogos de traducción) no se sanea.
- **No cubre los placeholders `%var%` del cuerpo ni un `with` que no sea un array literal.** En lugar de sanearlos, se prohíben con `tests/Unit/Shared/Infrastructure/Symfony/Twig/TransTagTemplatesTest.php`, que recorre `templates/**/*.twig`.

> **Plataformas de producto:** copiad `TransTagTemplatesTest.php` en vuestro repositorio (en la misma ruta relativa, porque localiza `templates/` con `dirname(__DIR__, 6)`). El visitor llega con la integración, pero sin ese test una plantilla propia con `%var%` quedaría sin protección y nada avisaría.

### Resúmenes de notificación

Las notificaciones del sistema se guardan como HTML ya renderizado, que puede llevar entidades. La campana y el listado usan `html_to_text` (`strip_tags` + `html_entity_decode`), sin `is_safe`, para que el autoescape escape una sola vez.

## Flujo de las demás correcciones

### S2: suplantación con el segundo factor pendiente

`GET …?_switch_user=…` → `SwitchUserListener` → `CAN_SWITCH_USER` → `UserImpersonationVoter::voteOnAttribute()` devuelve `false` si el token es un `TwoFactorToken` (`UserImpersonationVoter.php:32`) → `AccessDeniedException` → `TwoFactorPendingAccessDeniedListener` redirige a `/{_locale}/login/2fa`.

### S3: API

- `POST /api/login`: con contraseña válida se consulta `EffectiveTwoFactorMethod::resolve()` (`ApiLoginAuthenticator.php:70`). Si hay método, responde 401:

  ```json
  {"code": 401, "message": "Two-factor authentication is enabled for this user: use an API token."}
  ```

  El token de API, enviado en el campo `password`, sigue devolviendo el JWT.
- «Método efectivo» incluye a los usuarios sin método propio cuando `TWO_FACTOR_REQUIRED=true`: en ese modo **ningún usuario** obtiene un JWT con contraseña.
- Los tokens de API solo están disponibles para usuarios sin cuenta o de cuentas con «Permitir tokens de API» (`ApiTokenPolicy::userCanHaveTokens()`). Un usuario con 2FA de una cuenta que no los permite se queda sin acceso a `/api/login`.
- `POST /api/login/sso`: 404 con `{"error": "SSO disabled."}` si `SSO_BIOSCORE_ENABLED=false` (`LoginSsoController.php:41`).

### S6: cuerpo de las notificaciones

La distinción es `Notification::sentBy()`:

| Origen | `sentBy` | Detalle y correo |
|---|---|---|
| Envío manual de un administrador | usuario | `md_to_html`: Markdown; del HTML solo `br`, `strong`, `b`, `em`, `i`, `u`, `s`, `del`, `strike`, `sub`, `sup` |
| Sistema (`DispatchingSystemNotifier`) | `null` | `raw`: HTML de la plantilla, protegido por S1 |

El detalle lo decide la plantilla; el correo recibe `sentByUser` desde `DeliverNotificationService.php:97`. El cuerpo se guarda sin transformar, así que los envíos manuales anteriores también se pintan como Markdown, y la campana y el listado muestran la marca de formato tal cual (`**hola**`).

### S7: selector de archivos

`MediaPickerType` registra ahora el listener `POST_SUBMIT` si el campo declara `visibility` **o** `types`. `shareSubmittedMedia()` (`MediaPickerType.php:89`):

1. Si el archivo no es de un tipo permitido, añade el error «No puedes usar ese archivo en este campo» y no lo comparte.
2. Si el campo exige visibilidad, llama a `ShareMediaService`, que pide `Action::Edit` cuando la visibilidad va a cambiar y `Action::View` cuando ya la satisface (`ShareMediaService.php:35`). La excepción de autorización se convierte en el mismo error.

`MediaAuthorizer::canEdit()`: archivo de la cuenta actual y, además, Admin, Owner o quien lo subió.

### S8: acciones masivas

`BulkTrait` registra la excepción con `error('Bulk action failed', ['exception' => $e])` (`BulkTrait.php:51`); el logger llega por `#[Required] setBulkLogger()`. El usuario solo ve el aviso de fallo de la acción.

## Autorización y ámbito

### Jerarquía de usuarios (S4)

`UserAuthorizer::canManage()` (`:124`) rige `View`, `Edit` y `Remove` (y, a través de `Edit`, el restablecimiento del segundo factor):

| Actor | Puede gestionar |
|---|---|
| Cualquiera | Su propia ficha |
| SuperAdmin | A todos |
| Admin | A todos menos a los SuperAdmin |
| Owner | A los usuarios de su cuenta actual que no sean Admin ni SuperAdmin |
| User | Solo su ficha |

- Los roles del actor se resuelven con `userHasRole()`: un Admin que impersona una cuenta actúa como Owner.
- Un Owner ante un usuario sin cuenta recibe una denegación (antes, `TypeError`).
- Un consultor que impersona sigue sin poder editar a otros usuarios.
- `canChangeRole()` (`:95`) aplica **la misma jerarquía** al destino. `plan.md` dice que este método no cambia: manda el código (hallazgo B1 de `review.md`). Afecta a la acción masiva de roles y a los endpoints `grant-role` / `ungrant-role`.
- `ApiTokenAuthorizer::isManagedBy()` (`:64`): un Owner ya no gestiona los tokens de un Admin o SuperAdmin de su cuenta.
- `canImpersonate()` no cambia.

### Pantallas de administración y empleados (S5)

- Los controladores de `Admin/{Brand,Category,Company,Country,Destination}` y `Admin/Employee` llevan `#[IsGranted('ROLE_ADMIN')]`. Los Owners conservan `employees` y `companies`.
- `EmployeeAuthorizer::canMoveToAccount()` (`:65`): sin cambio de cuenta equivale a `canEdit`; con cambio exige Admin o SuperAdmin. `UpdateEmployeeService.php:37` lanza `UnauthorizedActionException`.

## Configuración y operación

- **Despliegue:** `composer install` y limpieza de caché (las plantillas se recompilan con el visitor).
- **Antes de desplegar:** revisar qué integraciones usan `/api/login` con contraseña de usuarios con 2FA y pasarlas a token de API.
- Sin migraciones, colas, comandos ni tareas programadas nuevas.
- No se revisan ni limpian los datos ya guardados: los eventos antiguos se pintan saneados.

## Cómo extenderlo

- **Plantilla nueva con texto traducido y datos:** usar `{% trans with {'{x}': valor} %}`. Nunca `%var%` ni `with variable`.
- **Parámetro con HTML intencionado:** si usa elementos seguros, no hay que hacer nada. Si necesita atributos o elementos que el sanitizador elimina, generarlo con un filtro `is_safe html` que escape él mismo los datos (modelo: `user_name` en `UserExtension`). Declarar `is_safe` sin escapar reabre el XSS.
- **Pintar como texto un HTML guardado:** `| html_to_text`, sin añadir `raw`.
- **Acción nueva sobre usuarios:** autorizar con `View`, `Edit` o `Remove` de `UserAuthorizer` para heredar la jerarquía.
- **Controlador admin nuevo:** `#[IsGranted('ROLE_ADMIN')]` además del authorizer; los authorizers de `Company` y `Employee` conceden acceso a los Owners.
- **Campo `MediaPickerType` nuevo:** declarar `types`; con `visibility`, quien no pueda editar el archivo no podrá ampliar su visibilidad.

## Tests

Unitarios:

- `tests/Unit/Shared/Infrastructure/Symfony/Twig/`: `EscapeTransParametersNodeVisitorTest`, `HtmlToTextExtensionTest`, `TransTagTemplatesTest`.
- `UserAuthorizerTest`, `ApiTokenAuthorizerTest`, `UserImpersonationVoterTest`, `ApiLoginAuthenticatorTest`, `tests/Unit/Security/Infrastructure/UI/Api/LoginSso/LoginSsoControllerTest.php`.
- `RemoveUserServiceTest`, `DisableTwoFactorServiceTest`, `RevokeApiTokenServiceTest`, `EmployeeAuthorizerTest`, `UpdateEmployeeServiceTest`, `ShareMediaServiceTest`, `DeliverNotificationServiceTest`.

Aceptación: `Security/{recorded-event-list,login,login-two-factor,user-edit,user-remove,user-two-factor-reset,user-bulk-remove,profile}.feature`, `HumanResources/employee-edit.feature`, `Property/company-list.feature`, `Notifications/{notification-show,notification-list}.feature`, `Library/media-picker.feature`.

```bash
make test-unit options="--filter EscapeTransParametersNodeVisitorTest"
make test-acceptance options="tests/Acceptance/Notifications/notification-show.feature"
make test-parallel
```

El 404 de `/api/login/sso` solo se cubre en unitario: en Behat la flag está siempre activa.

## Desviaciones y deuda

- Desviaciones de la implementación: sección *Implementación* de `plan.md`.
- `canChangeRole` aplica la jerarquía, contra lo que dice `plan.md` (`review.md`, B1).
- `%var%` y `with` no literales se prohíben por test, no se sanean (`review.md`, M1).
- El aviso «Se ha eliminado la empresa» del Registro usa `company_name`, y `DoctrineCompanyRepository::find()` excluye las empresas eliminadas (borrado lógico): el nombre sale vacío. El alta y la actualización sí lo muestran.
- Fuera de alcance: CSP con `script-src`, validación de audiencia y emisor del JWT de Bioscore y las comprobaciones de servidor de *Puntos no concluyentes* de `plan.md`.
