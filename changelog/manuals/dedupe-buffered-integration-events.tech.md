# No escribir en el outbox eventos de integración repetidos — manual técnico

- **Plan:** `plan.md` (misma carpeta) · **Implementado:** 2026-12-10 · **Revisión:** `review.md` (sin hallazgos)
- **Bounded Contexts:** `Shared` (subsistema `Integration`)
- **Migración:** no · **Dependencias nuevas:** ninguna · **Variables de entorno nuevas:** ninguna

## Qué hace y por qué

Cuando una misma petición, comando o mensaje produce varios eventos de dominio sobre un aggregate, cada suscriptor de publicación puede publicar un evento de integración de estado completo por cada uno de ellos. Si todos leen el mismo estado final, los eventos son idénticos: antes se guardaban todos en el outbox, el broker los repartía y cada receptor los procesaba uno a uno.

Ahora `BufferedIntegrationEventPublisher::publish()` (`src/Shared/Infrastructure/Integration/BufferedIntegrationEventPublisher.php:30-70`) no añade al buffer un evento con `aggregateId` que sea idéntico al **último mensaje pendiente de ese mismo aggregate**. El contrato de `IntegrationEventPublisher` y de `IntegrationEvent` no cambia, así que los suscriptores se benefician sin tocarse. La justificación de cada decisión está en la tabla «Decisiones tomadas» de `plan.md`.

La regla está recogida en el contrato entre plataformas, en `infra/rabbitmq/README.md:170` («Repeticiones en el emisor»).

## Mapa de piezas

| Capa | Fichero | Rol | Estado |
|------|---------|-----|--------|
| Infraestructura | `src/Shared/Infrastructure/Integration/BufferedIntegrationEventPublisher.php` | Descarte en `publish()` y método privado `repeatsLastOfItsAggregate()` | Modificado |
| Documentación | `infra/rabbitmq/README.md` | Regla visible para quien emite eventos | Modificado |
| Tests | `tests/Unit/Shared/Infrastructure/Integration/BufferedIntegrationEventPublisherTest.php` | Ocho casos nuevos | Modificado |
| Tests | `tests/Unit/Shared/Infrastructure/Integration/AggregateIntegrationEvent.php` | Evento de prueba `test.aggregate.changed` v1 | Nuevo |
| Tests | `tests/Unit/Shared/Infrastructure/Integration/OtherAggregateIntegrationEvent.php` | Evento de prueba de otro tipo | Nuevo |
| Tests | `tests/Unit/Shared/Infrastructure/Integration/AggregateIntegrationEventV2.php` | Mismo tipo, versión 2 | Nuevo |

## Regla de descarte

`repeatsLastOfItsAggregate()` (`BufferedIntegrationEventPublisher.php:104-122`):

1. Si el mensaje no tiene `aggregateId`, no es una repetición.
2. Recorre el buffer desde el final hasta el primer mensaje con el mismo `aggregateId`, **sea del tipo que sea**.
3. Es una repetición solo si coinciden, con comparación estricta, `type`, `version`, `accountRef` y `payload`.
4. Si no hay ningún mensaje de ese aggregate en el buffer, no es una repetición.

| Campo | Se compara |
|-------|-----------|
| `type`, `version`, `aggregateId`, `accountRef` | Sí |
| `payload` | Sí, como la cadena JSON ya serializada |
| `messageId`, `correlationId`, `causationId`, `hops`, `occurredOn` | No |

Resultado según la secuencia publicada antes de un `flush()`:

| Secuencia (aggregate:estado) | Mensajes escritos |
|------------------------------|-------------------|
| A:p1, A:p1 | A:p1 |
| A:p1, A:p2, A:p1 | los tres, en ese orden |
| A:p1, B:p1, A:p1 | A:p1, B:p1 |
| A:p1 (tipo X), A:q (tipo Y), A:p1 (tipo X) | los tres |
| sin aggregate: p1, p1 | los dos |

Solo se descartan repeticiones consecutivas dentro de un aggregate. Es lo que mantiene intacto el estado final del receptor, que ordena por `(source, aggregateId)` y aplica «el último gana» (`infra/rabbitmq/README.md:169`). Descartar contra cualquier mensaje anterior dejaría la secuencia p1, p2, p1 terminada en p2.

Se conserva el primer mensaje; el repetido no llega a entrar en el buffer. No se escribe ninguna traza.

## Flujo de una publicación

`publish()` aplica, en este orden:

1. Si la integración está apagada (`IntegrationSettings::$enabled`), no hace nada (`:32-34`).
2. Calcula `correlationId` y `hops` a partir de `IntegrationContext::current()` (`:36-39`).
3. Si `hops` supera `maxHops`, descarta con un `warning` (`:41-49`). Ese evento no entra en el buffer y no cuenta como «último».
4. Construye el `IntegrationOutboxMessage` y serializa el payload (`:51-63`).
5. Si repite el último de su aggregate, retorna (`:65-67`).
6. Lo añade al buffer (`:69`).

`flush()` (`:72-86`) escribe el buffer en el outbox y lo vacía.

## Alcance de la deduplicación

La comparación solo alcanza a lo que está en el buffer. No se consulta el outbox. El buffer se vacía en estos puntos:

| Contexto | Dónde | Efecto |
|----------|-------|--------|
| Petición HTTP | `FlushIntegrationOutboxSubscriber`, `kernel.terminate` | Escribe (o descarta si hubo excepción) |
| Comando de consola | `FlushIntegrationOutboxSubscriber::onConsoleTerminate` | Escribe si el código de salida es 0; si no, descarta |
| Mensaje de Messenger | `WorkerMessageHandledEvent` / `WorkerMessageFailedEvent` | Escribe / descarta |
| Mensaje de integración entrante | `Messenger/IncomingIntegrationMessageHandler.php:120-127` | `flush()` tras desbloquear el `DomainEventPublisher`, dentro de la transacción |

Consecuencia: en un comando de consola, la deduplicación abarca el comando completo; dos peticiones distintas que producen el mismo estado escriben un mensaje cada una.

## Configuración y operación

Sin cambios. La funcionalidad solo actúa con `INTEGRATION_EVENTS_ENABLED=true`. En biohydra el único `IntegrationEvent` es `platform.pinged`, sin `aggregateId`, así que aquí no se descarta nada: el efecto se ve en las plataformas hijas que publican eventos con aggregate.

## Cómo extenderlo

Al añadir un evento saliente (pasos en `infra/rabbitmq/README.md`, «Añadir un evento saliente»):

- **Con `aggregateId`:** el payload debe llevar el estado completo. Un evento que signifique «ha vuelto a pasar X» perdería las repeticiones consecutivas. Si cada ocurrencia importa, `aggregateId()` debe devolver `null` (y entonces el evento tampoco se ordena en el receptor), o el payload debe distinguir cada ocurrencia.
- **Orden de las claves del payload:** se compara el JSON como cadena. El mismo contenido con las claves en otro orden se considera distinto y se escribe dos veces.
- **Campos volátiles en el payload** (marca de tiempo de la publicación, identificador aleatorio): impiden cualquier descarte.
- **Operaciones masivas:** cada `publish()` con `aggregateId` invierte una copia del buffer y lo recorre. Con pocas decenas de mensajes es despreciable (así lo estima `plan.md`); en un comando que publique miles de eventos el coste crece de forma cuadrática. No se ha medido.

Al integrar este cambio en una plataforma hija, revisar con `grep -rn "implements IntegrationEvent" src` que todo evento con `aggregateId` lleva estado completo.

## Tests

Casos nuevos en `BufferedIntegrationEventPublisherTest.php:143-255`:

- Repetición del mismo aggregate: un mensaje.
- p1, p2, p1: tres mensajes en orden.
- Otro aggregate intercalado: no impide el descarte.
- Distinto `type`, `version` o `accountRef`: no es repetición.
- Eventos sin aggregate: nunca se descartan.
- Tras `flush()` y tras `discard()`: se vuelve a escribir.
- Un evento descartado por `maxHops` no cuenta como último.

```bash
make test-unit options="--filter BufferedIntegrationEventPublisherTest"
```

No hay escenarios Behat nuevos: el comportamiento es interno al publisher.

## Desviaciones y deuda

Declaradas en `## Implementación` de `plan.md`, sin efecto en el comportamiento:

- Los eventos de prueba declaran `aggregateId(): string` (covariante con `?string`) para cumplir PHPStan nivel 8.
- La regla del README es una viñeta propia.

`review.md` no tiene hallazgos.
