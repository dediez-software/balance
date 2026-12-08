# Correcciones de la auditoría de seguridad del 2026-12-05 — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-08 · **Bounded Contexts:** `Security`, `Notifications`, `Library`, `Shared`

## Qué hace y por qué

Cierra cinco de los seis hallazgos de la auditoría del 2026-12-05. No añade pantallas, agregados, eventos ni cambios de esquema: endurece puntos de decisión y de salida que ya existían.

| Hallazgo | Severidad | Corrección |
|---|---|---|
| S1 · salto del 2FA con `_switch_user` | Alta | Los tres voters propios deniegan mientras el segundo factor está pendiente |
| S2 · XSS almacenado en el cuerpo de las notificaciones | Media | Saneado con lista blanca (`symfony/html-sanitizer`), a la entrada y a la salida |
| S3 · el selector de medios revelaba archivos de otra cuenta | Baja | `MediaPickerType` autoriza lo que pinta y no distingue inexistente de ajeno |
| S4 · `_switch_user` por GET sin CSRF | Baja | Token `switch_user` validado por un listener anterior al firewall |
| S5 · tokens y códigos en los informes de error | Baja | URI y `referer` redactados y sin query; `code`, `otp` y `otp_code` ocultos |
| S6 · firma concurrente sin bloqueo | Baja | **Riesgo aceptado**: sin cambios |

La justificación de cada elección está en la tabla «Decisiones tomadas» del plan. Dos puntos del código final van más allá de ella (decisiones de la revisión, `review.md`): las clases admitidas en los enlaces y la clave `otp_code`.

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Security / Infra | `src/Security/Infrastructure/Symfony/Security/UserImpersonationVoter.php` | Deniega `TwoFactorToken` y tokens sin `ROLE_USER` alcanzable | Modificado |
| Security / Infra | `src/Security/Infrastructure/Symfony/Security/AuthorizerVoter.php` | Deniega `TwoFactorToken` | Modificado |
| Security / Infra | `src/Security/Infrastructure/Symfony/Security/ImpersonatedRoleVoter.php` | Deniega `TwoFactorToken` | Modificado |
| Security / Infra | `src/Security/Infrastructure/Symfony/Event/SwitchUserCsrfListener.php` | CSRF del cambio de usuario | Nuevo |
| Config | `config/packages/csrf.yaml` | `switch_user` en `stateless_token_ids` | Modificado |
| Twig | `templates/security/admin/users/list.html.twig` | `_token` en el enlace «Suplantar» | Modificado |
| Notifications / App | `src/Notifications/Application/Notification/NotificationBodySanitizer.php` | Puerto de saneado | Nuevo |
| Notifications / App | `src/Notifications/Application/Notification/Send/SendNotificationService.php` | Saneado de entrada para `Internal` y `Email` | Modificado |
| Notifications / Infra | `src/Notifications/Infrastructure/Sanitizer/HtmlNotificationBodySanitizer.php` | Adaptador con la lista blanca | Nuevo |
| Notifications / Infra | `src/Notifications/Infrastructure/Sanitizer/LinkClassAttributeSanitizer.php` | Filtra las clases de `a[class]` | Nuevo |
| Notifications / Infra | `src/Notifications/Infrastructure/Symfony/Twig/NotificationExtension.php` | Filtro `notification_body` | Modificado |
| Notifications / Infra | `src/Notifications/Infrastructure/Symfony/DependencyInjection/services.yaml` | Alias del puerto | Modificado |
| Twig | `templates/notifications/user/show.html.twig`, `templates/notifications/email/notification.email.html.twig` | `notification_body` en lugar de `raw` | Modificados |
| Library / Infra | `src/Library/Infrastructure/Symfony/Form/Type/MediaPickerType.php` | Autoriza la selección y unifica el error | Modificado |
| Shared / Infra | `src/Shared/Infrastructure/ErrorReport/SensitivePathRedactor.php` | Redacta variables de ruta sensibles | Nuevo |
| Shared / Infra | `src/Shared/Infrastructure/ErrorReport/ErrorReportFactory.php` | URI, `referer` y claves exactas | Modificado |
| Dependencias | `composer.json`, `composer.lock` | `symfony/html-sanitizer:7.4.*` (arrastra `league/uri`, `league/uri-interfaces`; `masterminds/html5` pasa a `require`) | Modificados |
| Generado | `config/reference.php` | Regenerado por Symfony al instalar el paquete | Modificado |

## Flujo de cada corrección

### S1 · Voters con el segundo factor pendiente

Tras validar la contraseña de un usuario con 2FA, la sesión lleva un `TwoFactorToken`: sin roles, pero con `getUser()` devolviendo el usuario real. Un voter que solo mire el usuario concede como si el 2FA estuviera superado. `switch_user` se evalúa en el firewall, antes de `access_control`.

- `UserImpersonationVoter.php:35-41`: dos barreras, el tipo de token y que `RoleHierarchyInterface::getReachableRoleNames($token->getRoleNames())` incluya `ROLE_USER`. Se usan roles *alcanzables* porque un Admin puede no tener `ROLE_USER` guardado (le llega por `role_hierarchy`).
- `AuthorizerVoter.php:39` e `ImpersonatedRoleVoter.php:31`: deniegan con `TwoFactorToken`.
- La denegación la convierte `TwoFactorPendingAccessDeniedListener` en una redirección a `/{_locale}/login/2fa`.
- `LoggedUser` **no** cambia a propósito: `TwoFactorLoginController` necesita el usuario con el token parcial. Por eso la defensa vive en los voters.

### S2 · Cuerpo de las notificaciones

```mermaid
flowchart LR
    F[Formulario de envío] --> S[SendNotificationService]
    S -->|Internal / Email: saneado| D[DeliverNotificationRequest]
    S -->|Sms / Whatsapp: texto original| D
    N[Notificaciones del sistema] -->|sin sanear| DB[(notification.body)]
    D --> DB
    DB --> V[show.html.twig: notification_body]
    DB --> E[notification.email.html.twig: notification_body]
```

- Entrada: `SendNotificationService.php:41` autoriza primero; `:44` sanea una vez y `:48` elige el cuerpo por canal. SMS y WhatsApp no se sanean porque el sanitizador codifica entidades.
- Salida: el filtro `notification_body` (`is_safe: html`) cubre lo ya guardado y las notificaciones del sistema, que no pasan por `SendNotificationService`. Por eso el saneado es idempotente (hay test).
- El listado y la campana siguen con `striptags` (`templates/notifications/user/list.html.twig:39`, `templates/components/Topbar/Notifications.html.twig:39`).

Lista blanca (`HtmlNotificationBodySanitizer.php:17-28`):

| Aspecto | Valor |
|---|---|
| Elementos | `p`, `br`, `strong`, `b`, `em`, `i`, `u`, `ul`, `ol`, `li`, `h3`, `small`, `a` |
| Atributos | solo `href` y `class` en `a` |
| Clases de `a` | `btn`, `btn-primary`, `btn-secondary`, `btn-link`; si no queda ninguna se quita el atributo (`LinkClassAttributeSanitizer.php:13-38`) |
| Enlaces | `http`, `https`, `mailto` y relativos |
| Longitud máxima de entrada | 65 535 |

**Un elemento fuera de la lista se elimina con todo su contenido**, no solo la etiqueta: la acción por defecto de `HtmlSanitizerConfig` es `Drop` (`vendor/symfony/html-sanitizer/HtmlSanitizerConfig.php:22`, `Visitor/DomVisitor.php`) y la configuración no la cambia ni usa `blockElement()`. `<div><p>Texto</p></div>` queda vacío. Afecta también a las notificaciones ya guardadas al mostrarlas. Las plantillas de notificación del sistema solo usan `p`, `a`, `h3` y `small`.

### S4 · CSRF del cambio de usuario

`SwitchUserCsrfListener` escucha `kernel.request` con prioridad 9, por encima del firewall (8).

1. Ignora subpeticiones (`:29`).
2. Lee `_switch_user` replicando `SwitchUserListener::supports()`: query, cuerpo si no es `GET`/`HEAD` y, si está vacío, cabecera (`:35-39`). **No simplificar a una cadena de `??`**: `?_switch_user=` vacío más la cabecera saltaría la comprobación.
3. Sin valor o con `_exit`, no hace nada (`:41`).
4. Valida `_token` (query o cuerpo) con el id `switch_user`; si falla, `AccessDeniedHttpException` → 403 (`:45-49`).
5. Quita `_token` de la query (`:51`), para que la redirección de Symfony tras el cambio no lo deje en la barra de direcciones.

El id es stateless: la validación se apoya en el origen de la petición (`Sec-Fetch-Site` / `Origin` / `Referer`), igual que `remove`.

### S3 · Selector de archivos

- `selectedMedia()` (`MediaPickerType.php:189`) devuelve `[]` sin usuario y omite lo que `MediaAuthorizer` no permite ver (`:208`, `Action::View`). Los archivos con visibilidad distinta de `Account` se ven desde cualquier cuenta; los compartidos adquieren esa visibilidad.
- `shareSubmittedMedia()` (`:88-108`): `MediaNotFoundException` y `UnauthorizedActionException` producen el mismo `FormError`, «No puedes usar ese archivo en este campo». Antes un id inexistente se ignoraba en silencio.
- En un selector simple el campo oculto se rellena desde `selected` (`templates/shared/form/custom_types.html.twig`, bloque `media_picker_widget`): un archivo omitido deja el campo vacío al repintar el formulario.
- En el formulario de novedades, un manual inexistente suma además «El manual debe ser un PDF» (`src/Changelog/Infrastructure/Symfony/Form/AddsManualFieldTrait.php`).

### S5 · Informes de error

Afecta a lo que reciben el correo de errores y el ticket del ERP.

- `uri` = esquema + host + base + path redactado, sin query (`ErrorReportFactory.php:223`).
- `referer()` (`:236-259`): reconstruye `scheme://host[:port]` + path redactado, sin query ni fragmento; un `referer` relativo devuelve solo el path. `referer` ya no está en `ALLOWED_HEADERS`.
- `SensitivePathRedactor` toma de `RouterInterface::getRouteCollection()` las rutas cuyas variables contienen alguna de `ErrorReportFactory::SENSITIVE_KEYS` (ahora `public`, una sola definición), aplica su regex y sustituye cada captura por `***` por desplazamiento, en orden inverso. Cachea la lista en la instancia. Si cargar las rutas falla devuelve `/***`.
- `isSensitive()` (`:303-317`): además de la comparación por subcadena, compara por **igualdad** el último segmento de la clave contra `SENSITIVE_EXACT_KEYS` (`code`, `otp`, `otp_code`), de modo que `form[code]` se oculta y `postcode` no.

## Autorización y ámbito

| Situación | Resultado |
|---|---|
| Cualquier rol con 2FA pendiente que intente suplantar o acceder a algo protegido | Redirección a la verificación |
| Suplantación con 2FA superado o sin 2FA | Sin cambios: `UserAuthorizer::canImpersonate` + `UserImpersonationPolicy` |
| `_switch_user` sin `_token` válido | 403, sin cambio de usuario |
| `_switch_user=_exit` | No exige token |
| Selector de archivos | `MediaAuthorizer` `View`, que usa la cuenta actual (respeta la suplantación de cuenta) |
| Envío manual de notificaciones | Sin cambios (`ROLE_ADMIN` + `NotificationAuthorizer`) |

## Persistencia y migración

Sin cambios de mapping ni migración. No hay backfill: las notificaciones guardadas conservan su cuerpo original y se sanean al mostrarse.

## Configuración y operación

- Sin variables de entorno, colas, comandos ni tareas programadas nuevas.
- El despliegue debe instalar `symfony/html-sanitizer`. La lista blanca está en PHP, no en `config/packages/`: el filtro Twig genérico `sanitize_html` del framework **no** la usa.
- Alias en `src/Notifications/Infrastructure/Symfony/DependencyInjection/services.yaml`. `SensitivePathRedactor` se autowirea; `services.yaml` de `Shared` solo sigue fijando `$environment`.
- **Plataformas derivadas:** cualquier enlace o integración propia que inicie una suplantación debe añadir `_token` (`csrf_token('switch_user')`). Y cualquier plantilla de notificación propia debe limitarse a la lista blanca.

## Cómo extenderlo

- **Un voter nuevo:** empezar con `if ($token instanceof TwoFactorToken) { return false; }`. El usuario del token es real aunque no esté autenticado del todo.
- **Un enlace nuevo que suplante:** `path('home', {'_switch_user': username, '_token': csrf_token('switch_user')})`. En Behat: `When I go to "..." with csrf token "switch_user"`.
- **Admitir otra etiqueta o clase en notificaciones:** `allowElement()` en `HtmlNotificationBodySanitizer` o `ALLOWED_CLASSES` en `LinkClassAttributeSanitizer`, con su test. No admitir `style` ni clases de posicionamiento: permiten tapar la página con un enlace invisible.
- **Pintar el cuerpo de una notificación en otro sitio:** usar `| notification_body` (Twig) o el puerto `NotificationBodySanitizer`; nunca `| raw`.
- **Una ruta nueva con un secreto en el path:** nombrar la variable de forma que contenga una clave de `SENSITIVE_KEYS` (p. ej. `{token}`); el redactor la recoge sola.
- **Un campo de formulario nuevo con un código de un solo uso:** si su nombre no contiene una clave sensible ni es `code`, `otp` u `otp_code`, añadirlo a `SENSITIVE_EXACT_KEYS`.

## Tests

| Fichero | Cubre |
|---|---|
| `tests/Unit/Security/Infrastructure/Symfony/Security/UserImpersonationVoterTest.php` | 2FA pendiente (SuperAdmin y Admin configurado) y token sin roles |
| `tests/Unit/Security/Infrastructure/Symfony/Security/AuthorizerVoterTest.php`, `ImpersonatedRoleVoterTest.php` | Denegación con `TwoFactorToken` |
| `tests/Unit/Security/Infrastructure/Symfony/Event/SwitchUserCsrfListenerTest.php` | Query, cuerpo, cabecera, query vacía + cabecera, `_exit`, token válido, subpetición |
| `tests/Unit/Notifications/Infrastructure/Sanitizer/HtmlNotificationBodySanitizerTest.php` | Lista blanca, clases de enlace, idempotencia, longitud, enlace extraíble |
| `tests/Unit/Notifications/Application/Notification/Send/SendNotificationServiceTest.php` | Saneado por canal |
| `tests/Unit/Library/Infrastructure/Symfony/Form/Type/MediaPickerTypeTest.php` | Medio ajeno oculto e inexistente rechazado |
| `tests/Unit/Shared/Infrastructure/ErrorReport/SensitivePathRedactorTest.php`, `ErrorReportFactoryTest.php` | Redacción de URI, `referer` y códigos; `/***` (dobles en `SensitivePathRedactorMother.php`) |
| `tests/Acceptance/Security/login-two-factor.feature`, `user-impersonate.feature`, `profile.feature` | Escenarios de explotación de S1, S4 y S3 |
| `tests/Acceptance/Notifications/notification-show.feature` | S2 en la pantalla de detalle |

```bash
make test-unit options="--filter 'Voter|SwitchUserCsrfListener|Sanitizer|SendNotificationService|MediaPickerType|ErrorReport|SensitivePathRedactor'"
make test-acceptance options="tests/Acceptance/Security/login-two-factor.feature"
make test-acceptance options="tests/Acceptance/Security/user-impersonate.feature"
make test-acceptance options="tests/Acceptance/Security/profile.feature"
make test-acceptance options="tests/Acceptance/Notifications/notification-show.feature"
```

El saneado del correo no tiene escenario propio: lo cubren el test del adaptador y el uso del filtro en la plantilla.

## Desviaciones y deuda

Detalle en [`plan.md`](plan.md) (`## Implementación`) y [`review.md`](review.md) (sin hallazgos abiertos).

- `a[class]` limitado a clases de botón (B1) y `otp_code` redactado (M1): el plan no lo recoge; manda el código.
- `SENSITIVE_KEYS` pasa a `public`.
- El plan describe que las etiquetas no admitidas «perderán ese formato»; el código elimina también su texto (ver S2).
- Fuera de alcance según el plan: S6, CSP con `script-src`/`frame-ancestors`, redacción de las URIs en los logs de monolog y las comprobaciones de producción (`APP_ENV`/`APP_DEBUG`, `trusted_hosts`, `TRUSTED_PROXIES`).
