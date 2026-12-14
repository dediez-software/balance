# Corrección de seguridad · Completa 12/12/2026 — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-14 · **Bounded Contexts:** `Security`, `Shared`, `Assistant` (y plantillas de `DataExchange` y `Library`)

## Qué hace y por qué

Corrige los cuatro hallazgos de la revisión de seguridad del 12/12/2026. Las decisiones y su justificación están en la tabla *Decisiones tomadas* del plan.

| Hallazgo | Severidad | Problema | Corrección |
|---|---|---|---|
| S1 | Crítica | XSS almacenado en el Registro, los historiales y varios correos: `{% trans with %}` no escapa sus parámetros | Filtro seguro en cada parámetro y un test que recorre todo `templates/` |
| S2 | Media | El token CSRF de las acciones GET no frenaba peticiones lanzadas desde la propia aplicación | Token ligado a la sesión, rechazo de subrecursos y política de enlaces del asistente por lista blanca |
| S3 | Baja | El firmante podía firmar sin aceptar, o elegir el texto que quedaba sellado | La aceptación se exige en servidor y el texto lo calcula el servidor |
| S4 | Baja | Borrar o detener conversaciones devolvía el presupuesto diario del asistente | Registro de consumo independiente, anotado tras cada llamada al modelo |

S1 y S2 no necesitan migración. S3 y S4 sí.

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|---|---|---|---|
| Twig (S1) | 62 plantillas de `templates/security/admin/events/detail/` | Detalle de cada evento en Registro e historiales | Modificado |
| Twig (S1) | `templates/security/public/sign/request.email.html.twig`, `security/public/signing/completed.email.html.twig`, `security/users/welcome.{email,notification}.html.twig`, `security/password/recover-token.email.html.twig`, `data_exchange/notification/executed.email.html.twig` | Correos y notificaciones con texto libre | Modificado |
| Twig (S1) | `templates/components/List/Pagination.html.twig`, `shared/form/custom_types.html.twig`, `library/{storage/synchronized,backup/failed,system-backup/failed}.notification.html.twig` | Sin riesgo previo; se ajustan para cumplir la regla | Modificado |
| Config (S2) | `config/packages/csrf.yaml` | Los ids de acciones GET y `logout` salen de `stateless_token_ids` | Modificado |
| Shared / Infra | `src/Shared/Infrastructure/UI/Web/FetchDestination.php` | Detecta peticiones de subrecurso | Nuevo |
| Shared / Infra | `src/Shared/Infrastructure/Symfony/Event/CsrfProtectedListener.php` | Rechaza subrecursos antes de validar el token | Modificado |
| Security / Infra | `src/Security/Infrastructure/Symfony/Event/SwitchUserCsrfListener.php` | La misma comprobación para `_switch_user` | Modificado |
| Assistant / Infra | `src/Assistant/Infrastructure/Symfony/Twig/AssistantLinkResolver.php`, `AssistantMarkdownExtension.php` | `isInternal()` sustituido por `isExternal()` | Modificado |
| Security / Domain | `src/Security/Domain/Model/SignatureRequest/AcceptanceText.php`, `AcceptanceRequiredException.php` | Texto aceptado (texto, idioma, hash) y rechazo sin aceptación | Nuevo |
| Security / Domain | `SignatureEnvelope.php`, `EnvelopeSigner.php`, `SignatureEnvelopeSignerSigned.php`, `PdfSigner.php` | Reciben y guardan `AcceptanceText` | Modificado |
| Security / App | `src/Security/Application/Signature/AcceptanceTextProvider.php` | Puerto del texto vigente | Nuevo |
| Security / App | `SignatureEnvelope/Sign/*`, `SignatureRequest/Sign/*` | `bool $accepted` en lugar de `string $acceptanceText` | Modificado |
| Security / Infra | `src/Security/Infrastructure/Signature/TranslatedAcceptanceTextProvider.php` | Traduce el texto y resuelve su idioma real | Nuevo |
| Security / Infra | `Public/SignatureEnvelope/{SignController,ViewController}.php`, `Public/SignatureRequest/{SignDocumentController,ViewSignatureController}.php` | Pintan el texto y responden 422 sin aceptación | Modificado |
| Security / Infra | `Pdf/TcpdfAuditTrailGenerator.php`, `Pdf/HmacPdfSigner.php` | Imprimen texto e idioma aceptados | Modificado |
| Twig (S3) | `templates/security/public/signing/acceptance-required.html.twig` | Página de rechazo, compartida por los dos flujos | Nuevo |
| Twig (S3) | `templates/security/public/{signing,sign}/view.html.twig` | Sin el campo oculto `acceptance_text` | Modificado |
| Assistant / Domain | `src/Assistant/Domain/Model/UsageEntry/{UsageEntry,UsageEntryId,UsageSource,UsageEntryRepository}.php` | Apunte de consumo | Nuevo |
| Assistant / App | `src/Assistant/Application/Usage/Record/{RecordUsageRequest,RecordUsageResponse,RecordUsageService}.php` | Único creador de apuntes | Nuevo |
| Assistant / App | `Engine/DailyBudget.php`, `Usage/View/ViewAssistantUsageService.php` | Leen solo del registro | Modificado |
| Assistant / App | `Conversation/Answer/AnswerMessageService.php`, `ActionPlan/Execute/ExecuteActionPlanService.php` | Comprueban el límite y anotan cada ronda | Modificado |
| Assistant / Domain | `AssistantUsageRowBuilder.php`, `ConversationRepository.php`, `ActionPlanRepository.php` | Cuenta por origen; se retiran `costOfUserSince()` y `usageRowsBetween()` | Modificado |
| Assistant / Infra | `DoctrineUsageEntryRepository.php`, `InMemoryUsageEntryRepository.php`, `Type/UsageEntryIdType.php`, `Mapping/UsageEntry.UsageEntry.orm.xml` | Persistencia del registro | Nuevo |
| Migración | `migrations/Version20261214113753.php` | Tabla, columnas y volcado inicial | Nuevo |

## S1 · Escape en `{% trans with %}`

La etiqueta `trans` de Twig no autoescapa las variables de `with`; el filtro `{{ … | trans({…}) }}` sí. La regla que impone `TransTagEscapingTest` es que cada valor de `with` termine en uno de estos filtros: `e`, `escape`, `user_name`, `date`, `number_format` o `length` (`tests/Unit/Shared/Infrastructure/Symfony/Twig/TransTagEscapingTest.php:21`). También valen un literal, o `'literal' | trans`; en un ternario se mira cada rama.

```twig
{% trans with {'{name}': event.name | e} %}Subido el archivo {name}{% endtrans %}
'{account}': event.accountId | account_name | e
```

- `user_name` **no** lleva `| e`: ya escapa y, para usuarios borrados, devuelve `<s>…</s>`.
- Dentro de `{{ … | trans({…}) }}` no se añade `| e`, porque se escaparía dos veces.
- Los datos no se sanean al grabar: `RecordEventSubscriber` y `LoginFailureEventListener` no cambian. Los eventos antiguos con HTML quedan neutralizados al mostrarse.
- La CSP no se endurece (decisión del plan).

## S2 · CSRF de las acciones GET

### Flujo de una petición

1. `_switch_user`: `SwitchUserCsrfListener` (`kernel.request`, prioridad 9) descarta `_exit`; si `FetchDestination::isSubresource()` es cierto lanza 403 (`SwitchUserCsrfListener.php:46`) y, si no, valida el token.
2. Controladores con `#[CsrfProtected]`: `CsrfProtectedListener` sale si no hay atributo; si lo hay, rechaza subrecursos (`CsrfProtectedListener.php:32`) y después valida cada token (`:39`).
3. `logout`: lo valida el propio firewall; basta con que el id ya no sea stateless.

`isSubresource()` es cierto cuando `Sec-Fetch-Dest` existe y no es `document` ni `empty`. Sin la cabecera (navegadores antiguos) decide solo el token.

`stateless_token_ids` queda en `submit`, `authenticate`, `two-factor`, `execute-plan`, `discard-plan`, `stop-assistant`, `rename-conversation` y `remove-conversation`: solo formularios o rutas POST. `remove`, `unpublish`, `mark_as_read`, `mark_as_unread`, `two-factor-{cancel,disable,email,totp,reset}`, `revoke`, `cancel`, `switch_user` y `logout` pasan a sesión. Las plantillas no cambian, porque ya pedían el token con `csrf_token()`.

**Efecto esperado:** un enlace de una página cargada con una sesión anterior responde 403 hasta recargarla.

### Enlaces del asistente

`AssistantLinkResolver::isExternal()` (`AssistantLinkResolver.php:41`) acepta una URL escrita a mano solo si:

1. no contiene `\`, espacios ni caracteres de control;
2. empieza por `http://` o `https://`;
3. su host cumple `[a-z0-9.-]+` y no lleva usuario en la URL;
4. el host, sin punto final y sin distinguir mayúsculas, no es el propio.

`AssistantMarkdownExtension` conserva además los `mailto:` (`AssistantMarkdownExtension.php:129`); el resto se pinta como texto. Las referencias `route:` de las herramientas siguen su camino de siempre.

## S3 · Aceptación en la firma pública

### Dominio

- `AcceptanceText` (`final readonly`): texto no vacío y `Locale`; `sha256()` es el hash del texto.
- `EnvelopeSigner` guarda `acceptanceText` y `acceptanceLocale` (nulos en las firmas anteriores).
- `SignatureEnvelopeSignerSigned` añade las claves de payload `acceptanceText` y `acceptanceLocale`; `rebuildFromPayload()` admite eventos sin ellas.
- El formato del sello **no cambia**: `SignatureEnvelope::sign()` sigue sellando el hash (`SignatureEnvelope.php:436`), así que los sellos existentes siguen verificándose.
- Invariante de toda firma nueva: `acceptance_text_sha256 = sha256(acceptance_text)`.

### Flujo de una firma

`POST /{_locale}/signing/{token}` (con varios firmantes) o `/{_locale}/sign/{token}` (un firmante):

1. El controlador comprueba limitador, OTP verificado en sesión y token CSRF, y pasa `accepted: '1' === …('accepted')`.
2. El servicio aplica primero `ImpersonationGuard`, valida token, estado, caducidad y turno, y **antes** de calcular el hash del fichero lanza `AcceptanceRequiredException` si no se aceptó (`SignSignatureEnvelopeService.php:57`, `SignDocumentService.php:56`).
3. El texto sale de `AcceptanceTextProvider::current()`, el mismo que pinta la vista.
4. El controlador traduce la excepción a un **422** con `acceptance-required.html.twig` y un enlace de vuelta. No se registra nada y el enlace de firma sigue sirviendo.

`TranslatedAcceptanceTextProvider` traduce «He leído y acepto el contenido del documento.» al idioma de la petición y guarda el idioma del catálogo que realmente lo define (`TranslatedAcceptanceTextProvider.php:34`): con un idioma sin traducción el firmante ve el texto español y se guarda `es`. Hydra solo enruta ES y EN (`LANGUAGE_LIST`). El alias del puerto y el argumento `$translator: '@translator'` están en el `services.yaml` de Security.

### PDF

- `TcpdfAuditTrailGenerator` añade por firmante «Texto aceptado», «Idioma del texto aceptado» y el hash, con `---` si faltan. Los documentos de evidencias ya generados no se regeneran.
- `HmacPdfSigner` (flujo de un firmante) añade texto e idioma a la página de certificado, cubierta por el HMAC, sin columnas nuevas.

## S4 · Registro de consumo del asistente

`gasto de hoy(usuario) = Σ cost_usd de assistant_usage_entry con ese user_id y occurred_at ≥ hoy 00:00`. Los apuntes no se modifican ni se borran, ni con la conversación ni con la purga (`ASSISTANT_RETENTION_DAYS`).

- `UsageEntry` no usa `AggregateRoot` (no publica eventos). `source` es `answer` o `execution`; `sourceId` es el id del mensaje o del plan, sin clave foránea. No guarda contenido de la conversación.
- `RecordUsageService` autoriza con `ConversationAuthorizer` (`Action::Register`) y no guarda nada si tokens y coste son cero.
- `DoctrineUsageEntryRepository::add()` inserta por DBAL (`Connection::insert()`), **sin `flush()`**: un flush a mitad de respuesta escribiría también la conversación y el plan en memoria.

### Dónde se comprueba el límite

| Punto | Comportamiento al alcanzarlo |
|---|---|
| `SendMessageService` | No acepta el mensaje |
| `ApproveActionPlanService` | No aprueba el plan |
| `AnswerMessageService`, antes de **cada** ronda (`:147`) | El mensaje falla con «Has alcanzado el límite diario del asistente», conservando el uso acumulado |
| `ExecuteActionPlanService`, antes de `start()` (`:92`) | `concludeWithoutBudget()`: plan `failed` sin llamar al modelo ni ejecutar pasos |

Un plan ya iniciado termina aunque supere el límite. El exceso máximo es el coste de una ronda por worker simultáneo más el de los planes iniciados. Con `ASSISTANT_DAILY_COST_LIMIT_USD` sin límite (`hasDailyLimit()` falso) no se comprueba nada.

Cada ronda se anota antes de interpretar la respuesta (`AnswerMessageService.php:159`, `ExecuteActionPlanService.php:225`). Si el proveedor falla sin informar del uso, esa llamada no se puede anotar.

### Informe de consumo

`ViewAssistantUsageService` lee solo del registro. `AssistantUsageRowBuilder` cuenta como «mensajes» los `sourceId` distintos de cada grupo (día, usuario, modelo), no las filas. El coste que siguen guardando mensajes y planes es informativo.

## Autorización y ámbito

No cambian roles ni acciones. Los dos servicios de firma pública siguen sin `Authorizer` (autentican con el token del enlace) y mantienen el bloqueo de firma durante la suplantación. `RecordUsageService` exige el mismo permiso que enviar un mensaje.

## Persistencia y migración

`migrations/Version20261214113753.php` (**pendiente de ejecutar** según `review.md`):

- tabla `assistant_usage_entry`, con índices `(user_id, occurred_at)` y `(occurred_at)`;
- columnas `signature_envelope_signers.acceptance_text` y `acceptance_locale`, nulas;
- volcado inicial desde `assistant_message` y `assistant_action_plan` (los dos `INSERT … SELECT` de `migration.sql`). El consumo ya borrado no se recupera.

En el volcado, los planes antiguos se fechan con `COALESCE(finished_at, started_at, proposed_at)`; el informe los agrupaba por `proposed_at`, así que alguno puede cambiar de día. El total no varía.

`down()` pierde el consumo de conversaciones ya borradas y el texto de aceptación guardado.

## Configuración y operación

1. S1 y S2 se pueden desplegar sin migración.
2. Para S3 y S4: parar los workers, ejecutar `make migrate` (o `bin/deploy`, que migra en mantenimiento) y arrancar el código nuevo.
3. Antes y después, comprobar que la suma de `cost_usd` de mensajes y planes coincide con la de `assistant_usage_entry` (las consultas están en la cabecera de `migration.sql`). En la base local no había consumo, así que esta comprobación está pendiente con datos reales.

No hay variables de entorno, colas, comandos ni tareas programadas nuevas. Sí un tipo Doctrine nuevo, `assistant_usage_entry_id` (`config/packages/doctrine.yaml`).

## Cómo extenderlo

- **Plantilla con `{% trans with %}`:** termina cada parámetro en un filtro seguro. Para admitir un filtro nuevo que ya escape, añadirlo a `SAFE_FILTERS` del test.
- **Acción con efectos por GET:** 1) `#[CsrfProtected('<id>')]` en el controlador; 2) `'_token': csrf_token('<id>')` en el enlace; 3) **no** declarar el id en `stateless_token_ids`; 4) en Behat, `I go to "..." with csrf token "<id>"`, pidiendo el token después de `I am logged as`.
- **Nueva llamada al modelo del asistente:** `DailyBudget::assertAvailable()` antes y `RecordUsageService` después, por cada ronda. Sin el apunte, ese gasto no cuenta.
- **Cambiar el texto de aceptación o añadir idioma:** cambiar la cadena en `TranslatedAcceptanceTextProvider` o su traducción en `translations/`. Las firmas hechas conservan su texto.

## Tests

| Ámbito | Unitarios | Behat |
|---|---|---|
| S1 | `TransTagEscapingTest`, `EventDetailTemplatesTest`, `EmailTemplatesEscapingTest` | `recorded-event-list.feature`, `user-history.feature` |
| S2 | `CsrfProtectedListenerTest`, `SwitchUserCsrfListenerTest`, `StatelessCsrfTokenIdsTest`, `AssistantLinkResolverTest`, `AssistantMarkdownExtensionTest` | `profile-two-factor`, `user-remove`, `logout`, `user-impersonate`, `assistant-base-links` |
| S3 | `AcceptanceTextTest`, `TranslatedAcceptanceTextProviderTest`, servicios de firma, sellos, repositorio y PDF | `signature-envelope-signing`, `signature-request-sign-view` |
| S4 | `UsageEntryRepositoryTest` (InMemory y Doctrine), `RecordUsageServiceTest`, `DailyBudgetTest`, servicios del asistente | `assistant-base-limits`, `assistant-usage` |

Pasos Behat nuevos: `I follow the forged link :path` y `my browser loads the image :path with csrf token :tokenId` (`WebContext`), `I accept the document and sign it` (`SecurityContext`). El token de sesión se obtiene con `AcceptanceClient::csrfToken()`.

```bash
make test-unit options="--filter TransTagEscapingTest"
make test-acceptance options="tests/Acceptance/Assistant/assistant-base-limits.feature"
make test-parallel
```

## Desviaciones y deuda

Declaradas en `## Implementación` de [`plan.md`](plan.md):

- `isExternal()` rechaza además las URL con usuario o contraseña.
- El escenario de firma en otro idioma usa `/en` (`/fr` no es enrutable); el caso francés lo cubre el test unitario del proveedor.
- Ajustes solo de tests (PDF real en el flujo antiguo, features no citadas, expresión regular de `pdfText()`).

[`review.md`](review.md): sin hallazgos abiertos (A1 y B1 corregidos). Los cambios de `src/Assistant/`, copia del BC de `dediez-erp`, los incorporará allí el usuario al hacer el merge (Q1).

Fuera de alcance y aún presente: `script-src` en la CSP; el paso final de las importaciones sigue siendo un GET sin token (riesgo aceptado); no se revisan explotaciones previas ni firmas ya completadas; las plataformas derivadas deben portar las correcciones.
