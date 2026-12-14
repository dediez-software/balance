---
titulo: Instalación y paso a producción de un proyecto Hydra
categoria: servidores
etiquetas: [hydra, produccion, plesk, centos, php, supervisor, messenger, despliegue, erp, cron, mariadb]
---

# Instalación y paso a producción de un proyecto Hydra

Guía completa para instalar por primera vez un proyecto basado en Hydra en un servidor **Plesk sobre CentOS** (nginx + Apache + PHP 8.4 FPM + MariaDB, **sin Docker**) y dejarlo con despliegue automático, workers bajo Supervisor, tareas programadas, aviso del resultado del despliegue al ERP y reporte de incidencias al ERP.

Las fuentes de esta página en el repositorio son `bin/deploy`, `infra/supervisor/README.md`, `infra/supervisor/hydra-workers.ini`, `.env`, `docs/copia-de-seguridad.md` y los manuales técnicos de `changelog/manuals/`. Si algo cambia allí, manda el repositorio.

## Resumen del proceso

1. Preparar el servidor: dominio, PHP 8.4, extensiones, base de datos y acceso SSH del usuario.
2. Conectar el repositorio con **Plesk Git** y hacer un primer despliegue **sin** acciones adicionales.
3. Crear el `.env.local` de producción.
4. Primera puesta en marcha a mano: dependencias, claves JWT, migraciones y assets.
5. Crear la cuenta y el usuario administrador iniciales.
6. Instalar Supervisor y los workers de Messenger.
7. Dar permiso al usuario de Plesk sobre sus workers (sudoers).
8. Activar el despliegue automático (`bash bin/deploy` como acción adicional).
9. Programar el cron de `app:schedule:run`.
10. Conectar con el ERP: resultado del despliegue e incidencias.
11. Activar las copias de seguridad y la monitorización.
12. Pasar la lista de comprobación final.

## Marcadores usados en esta página

| Marcador | Significado | Ejemplo |
|----------|-------------|---------|
| `<GRUPO>` | Nombre del `[group:...]` de Supervisor de la plataforma | `hydra` |
| `<PROJECT_DIR>` | Ruta de despliegue: la raíz del proyecto, la que contiene `bin/`, `public/` y `src/` | `/var/www/vhosts/example.com/app.example.com` |
| `<PROJECT_USER>` | Usuario del sistema de la suscripción de Plesk | `example.com_ab12cd34` |
| `<DOMINIO>` | Dominio del sitio en Plesk | `app.example.com` |
| `<ADMIN_USERNAME>` | Nombre de usuario de un administrador de la plataforma | — |

Rutas por defecto que asume `bin/deploy`:

| Dato | Valor por defecto | Variable para cambiarlo |
|------|-------------------|-------------------------|
| PHP CLI | `/opt/plesk/php/8.4/bin/php` | `PHP` |
| Composer | `/usr/lib64/plesk-9.0/composer.phar` | `COMPOSER_BIN` |
| `supervisorctl` | `/usr/bin/supervisorctl` | `SUPERVISORCTL` |
| Grupo de Supervisor | `hydra` | `SUPERVISOR_GROUP` |
| Log del despliegue | `<PROJECT_DIR>/var/log/deploy.log` | `DEPLOY_LOG` |
| Webhook de resultado | ninguno | `DEPLOY_WEBHOOK_URL` (también en `.env.local`) |
| Repositorio git de Plesk | ninguno | `DEPLOY_GIT_DIR` (también en `.env.local`) |
| Referencia git del commit | `HEAD` | `DEPLOY_GIT_REF` (también en `.env.local`) |

## Regla de oro: nunca como root

No ejecutes como `root` comandos de `bin/console`, Composer ni `bin/deploy` dentro del proyecto: dejan en `var/` y `public/` ficheros de root que el usuario de Plesk no puede sobrescribir, y el siguiente despliegue falla. `bin/deploy` además se niega a arrancar como root.

Para actuar como el usuario del proyecto desde una sesión de root:

```bash
sudo -u <PROJECT_USER> -H bash -c 'cd <PROJECT_DIR> && <comando>'
```

Si ya ha pasado, se arregla así (comprueba antes el grupo con `ls -ld <PROJECT_DIR>`):

```bash
chown -R <PROJECT_USER>:psacln <PROJECT_DIR>
rm -rf <PROJECT_DIR>/public/assets
```

## Requisitos del servidor

### Software

| Componente | Requisito | Notas |
|------------|-----------|-------|
| PHP | 8.4 (`composer.json` exige `>=8.4`) | El de Plesk: `/opt/plesk/php/8.4/bin/php`. **No** usar `/usr/bin/php` |
| Servidor web | nginx como proxy + Apache con `mod_rewrite` | `public/.htaccess` hace el enrutado al front controller y repone la cabecera `Authorization` |
| Base de datos | MariaDB (o MySQL) | Las colas de Messenger también viven en ella (tabla `messenger_messages`) |
| Composer | El de Plesk: `/usr/lib64/plesk-9.0/composer.phar` | Otro Composer (p. ej. `/usr/bin/composer`) ha dado instalaciones incorrectas del `composer.lock` |
| Supervisor | Paquete `supervisor` de EPEL | Mantiene vivos los workers |
| git | En el servidor | Lo usa Plesk Git, y `bin/deploy` para leer el commit desplegado |
| curl | En el servidor | Lo usa `bin/deploy` para el webhook de resultado |
| Cliente de base de datos | `mysqldump` o `mariadb-dump` | Solo si se activa la copia de seguridad del sistema |
| Ghostscript (`gs`) | Opcional pero recomendable | La firma de PDF lo usa para convertir documentos con compresión que FPDI no soporta; sin él esos PDF fallan |

### Extensiones de PHP

Deben estar activas **tanto en PHP-FPM como en el PHP CLI** de la versión 8.4 de Plesk:

- Exigidas por `composer.json`: `ctype`, `iconv`, `intl`, `openssl`, `sodium`.
- Usadas por la aplicación y presentes en la imagen de desarrollo: `pdo_mysql`, `pdo_sqlite` (cada importación trabaja sobre una base SQLite propia en `var/sqlite/`), `gd` (con FreeType, JPEG y WebP), `zip`, `opcache` y `apcu`.
- Habituales de Symfony: `mbstring`, `xml`, `curl`, `fileinfo`.

Comprobación rápida:

```bash
/opt/plesk/php/8.4/bin/php -v
/opt/plesk/php/8.4/bin/php -m | grep -Ei 'intl|sodium|pdo_mysql|pdo_sqlite|gd|zip|opcache|mbstring|curl'
```

### Ajustes de PHP recomendados

La imagen de desarrollo fija estos valores (`frankenphp/conf.d/10-app.ini`); conviene replicarlos en la configuración de PHP del dominio en Plesk:

```ini
date.timezone = UTC
expose_php = 0
session.use_strict_mode = 1
realpath_cache_size = 4096K
realpath_cache_ttl = 600
opcache.interned_strings_buffer = 16
opcache.max_accelerated_files = 20000
opcache.memory_consumption = 256
```

- **`date.timezone = UTC`**: las horas de las tareas programadas y de las copias de seguridad están pensadas en UTC.
- **`opcache.validate_timestamps` debe quedar a `On`** en producción con Plesk. `bin/deploy` no puede resetear OPcache (un `opcache_reset()` en CLI no afecta a PHP-FPM y el usuario de Plesk no puede recargar FPM). Si se deja a `Off`, hay que recargar PHP-FPM a mano tras cada despliegue.
- **`memory_limit`**: el CLI de Plesk trae 128M. No hace falta subirlo globalmente: `bin/deploy` usa `-d memory_limit=512M` y los workers `-d memory_limit=256M`.
- **Subidas**: ajusta `upload_max_filesize`, `post_max_size` y el límite de cuerpo de nginx al tamaño de los ficheros que vaya a admitir la biblioteca del proyecto.

## Preparar el dominio en Plesk

1. Crear la suscripción o el dominio `<DOMINIO>`.
2. **Configuración de hosting**:
   - Raíz de documentos: `<PROJECT_DIR>/public` (la ruta de despliegue de Git será `<PROJECT_DIR>`, **no** `public/`).
   - Certificado SSL activo y redirección permanente a HTTPS.
   - Acceso SSH del usuario del sistema: **`/bin/bash`** (no la opción *chrooted*). Ver «Shell del usuario de Plesk».
3. **Configuración de PHP**: versión 8.4 servida como aplicación FPM por Apache, para que se aplique `public/.htaccess`. Si el dominio sirve PHP-FPM directamente desde nginx, el `.htaccess` no se lee y hay que escribir las reglas equivalentes en las directivas adicionales de nginx (todo lo que no sea un fichero existente va a `/index.php`).
4. **Bases de datos**: crear la base de datos (`utf8mb4`) y su usuario. La contraseña va a la bóveda del ERP y al `.env.local`, nunca a la wiki ni al repositorio.

Datos del usuario y de la ruta de la suscripción:

```bash
plesk bin subscription --info <suscripción> | grep -E "System user|Home directory"
```

### Shell del usuario de Plesk

```bash
getent passwd <PROJECT_USER>
```

El último campo debe ser `/bin/bash`. Con `/bin/false` o `/usr/local/psa/bin/chrootsh` (enjaulado), `sudo` no funciona y Plesk ejecuta las acciones de despliegue dentro de una jaula chroot. Se cambia en *Sitios web y dominios → `<DOMINIO>` → Configuración de hosting → Acceso SSH → `/bin/bash`*.

### Proxy inverso y `TRUSTED_PROXIES`

En Plesk, nginx recibe la petición y la pasa a Apache. Para que Symfony vea la IP real del visitante y el esquema `https`, `TRUSTED_PROXIES` debe contener la IP desde la que Apache recibe las peticiones. El valor por defecto de `.env` es `127.0.0.1`; comprueba en el servidor si nginx reenvía desde `127.0.0.1` o desde la IP pública del servidor y ajústalo en `.env.local`. Síntomas de que está mal: enlaces generados con `http://`, redirecciones en bucle o la IP del servidor en el registro de auditoría.

## Adaptar el repositorio a la plataforma

Esto se hace **en el repositorio**, antes del primer despliegue. `infra/supervisor/hydra-workers.ini` es una plantilla: cada plataforma tiene su propio fichero.

1. Copiar `infra/supervisor/hydra-workers.ini` a `infra/supervisor/<GRUPO>-workers.ini` y sustituir:
   - `hydra-worker-*` → `<GRUPO>-worker-*` en los `[program:...]` y en `programs=` del `[group:...]`.
   - `[group:hydra]` → `[group:<GRUPO>]`.
   - `user=hydra` → `user=<PROJECT_USER>`.
   - `directory=` y la ruta del proyecto de cada `command=` → `<PROJECT_DIR>`.
   - `/opt/plesk/php/8.4/bin/php` → el PHP CLI de Plesk del dominio, si fuera otro.
   - `/var/log/supervisor/hydra/` → `/var/log/supervisor/<GRUPO>/`.
2. En `bin/deploy`, cambiar el valor por defecto de `SUPERVISOR_GROUP` (`hydra`) por `<GRUPO>`. Es la **única** línea propia de la plataforma: el resto del script se mantiene idéntico al de Hydra para que las fusiones desde `master` no generen conflictos.

## Conectar el repositorio con Plesk Git

En *Sitios web y dominios → `<DOMINIO>` → Git*:

1. Añadir el repositorio remoto. Plesk genera una clave pública SSH que hay que dar de alta como *deploy key* de solo lectura en el repositorio.
2. **Ruta de despliegue**: `<PROJECT_DIR>` (la raíz del proyecto), no `public/`.
3. **Modo de despliegue**: manual por ahora.
4. **Acciones de despliegue adicionales**: **desactivadas** por ahora. Se activan cuando Supervisor y sudoers estén listos.
5. Pulsar *Desplegar* para traer el código por primera vez.

Plesk Git despliega el árbol de trabajo **sin** carpeta `.git`: el repositorio es un clon *bare* que Plesk guarda en `/var/www/vhosts/<dominio principal>/git/<repositorio>.git`. Anota esa ruta: es el valor de `DEPLOY_GIT_DIR`.

## Configurar el entorno (`.env.local`)

El `.env` versionado solo trae valores por defecto de desarrollo (`APP_ENV=dev`). La configuración real de producción va en `<PROJECT_DIR>/.env.local`, que **no se versiona** y que Plesk Git no toca en los despliegues.

```bash
sudo -u <PROJECT_USER> -H bash -c 'cd <PROJECT_DIR> && touch .env.local && chmod 600 .env.local'
```

> Todos los valores secretos (contraseñas, tokens, claves) se guardan en la bóveda del ERP. En esta página solo aparecen los nombres de las variables.

### Variables imprescindibles

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=                 # openssl rand -hex 32
DATABASE_URL="mysql://USUARIO:CONTRASEÑA@127.0.0.1:3306/BASE_DE_DATOS?serverVersion=X.Y.Z-MariaDB&charset=utf8mb4"
BASE_URL=https://<DOMINIO>
DEFAULT_URI=https://<DOMINIO>
TRUSTED_PROXIES=127.0.0.1
COMPANY_NAME='Nombre de la plataforma'

MAILER_DSN=                 # transporte de correo real
MAILER_FROM=                # remitente verificado en el proveedor

JWT_PASSPHRASE=             # antes de generar las claves JWT
SIGNATURE_HMAC_SECRET=      # openssl rand -hex 32
CORS_ALLOW_ORIGIN='^https://(dominios-permitidos)$'
```

- **`APP_ENV=prod` es obligatorio**: PHP-FPM lee `.env` y `.env.local`, y sin esta línea la web arrancaría en `dev`. `bin/deploy` y los workers ya fuerzan `prod` por su cuenta.
- **`DATABASE_URL`**: `serverVersion` debe llevar la versión real del servidor (`mariadb --version`), con el sufijo `-MariaDB`. Una contraseña con caracteres especiales debe ir codificada como URL.
- **`BASE_URL` / `DEFAULT_URI`**: son la base de los enlaces generados fuera de una petición web (correos enviados por los workers, comandos de consola). Si se dejan en `localhost`, los correos salen con enlaces rotos.
- **`APP_SECRET`**: además de las sesiones y el CSRF, cifra los secretos del doble factor. **Si se pierde o cambia, esos datos quedan ilegibles**: guárdalo en la bóveda.
- **`SIGNATURE_HMAC_SECRET`**: verifica las firmas electrónicas emitidas. Mismo cuidado que `APP_SECRET`.
- **`MAILER_FROM`**: sin definir se usa el de ejemplo de `.env` y el proveedor rechaza el envío (`550 The from address does not match a verified Sender Identity`).
- **`MESSENGER_TRANSPORT_DSN`**: el valor por defecto (`doctrine://default?auto_setup=0`) es el correcto; no hace falta redefinirlo. La tabla la crean las migraciones.

### Variables del despliegue y del ERP

```dotenv
DEPLOY_GIT_DIR=/var/www/vhosts/<dominio principal>/git/<repositorio>.git
# DEPLOY_GIT_REF=refs/heads/<rama>   # solo si el HEAD del bare no es la rama desplegada
DEPLOY_WEBHOOK_URL=                  # URL generada en el ERP

ERROR_NOTIFICATIONS_ENABLED=true
ERROR_NOTIFICATION_RECIPIENTS=       # direcciones que reciben el correo de error
ERROR_NOTIFICATIONS_THROTTLE_MINUTES=60
ERROR_NOTIFICATIONS_ERP_ENABLED=true
ERROR_NOTIFICATIONS_ERP_URL=         # URL base del ERP, sin ruta
ERROR_NOTIFICATIONS_ERP_USERNAME=    # usuario del ERP
ERROR_NOTIFICATIONS_ERP_API_TOKEN=   # API token de ese usuario
ERROR_NOTIFICATIONS_ERP_PROJECT_ID=  # UUID del proyecto en el ERP
ERROR_NOTIFICATIONS_ERP_THROTTLE_MINUTES=15
```

Se explican en «Conexión con el ERP».

### Variables opcionales por funcionalidad

| Bloque | Variables | Cuándo tocarlas |
|--------|-----------|-----------------|
| Idiomas | `LANGUAGE_DEFAULT`, `LANGUAGE_LIST` | Idioma por defecto y lista de idiomas activos |
| Prefijo de administración | `ADMIN_PREFIX` | Proyectos con web pública en la raíz (p. ej. `/management`). Queda compilado en la caché de rutas: cambiarlo exige limpiar la caché |
| Mantenimiento manual | `MAINTENANCE_MODE` | `true` para cerrar la web a mano desde dentro de la aplicación |
| Suplantación | `ACCOUNT_IMPERSONATION_ENABLED`, `USER_IMPERSONATOR_ROLES` | Un valor inválido en `USER_IMPERSONATOR_ROLES` impide arrancar |
| SSO | `SSO_GOOGLE_*`, `SSO_MICROSOFT_*` | URL de retorno a registrar en el proveedor: `https://<DOMINIO>/login/sso/<proveedor>/callback` |
| Doble factor | `TWO_FACTOR_REQUIRED`, `TWO_FACTOR_SSO_ENABLED` | — |
| Firma electrónica | `SIGNATURE_SMS_ENABLED`, `SIGNATURE_WHATSAPP_ENABLED`, `SIGNATURE_TSA_URL`, `SIGNATURE_TSA_USERNAME`, `SIGNATURE_TSA_PASSWORD` | Canales del código de un solo uso y sellado de tiempo RFC 3161 |
| SMS y WhatsApp | `TWILIO_DSN` | — |
| SendGrid | `SENDGRID_WEBHOOK_SECRET`, `SENDGRID_CLICK_TRACKING`, `EMAIL_LOG_RETENTION_DAYS` | El seguimiento de correos solo funciona con el transporte API (`sendgrid://` o `sendgrid+api://`). Webhook a configurar en SendGrid: `https://<DOMINIO>/webhook/sendgrid` |
| Novedades y avisos | `ANNOUNCEMENTS_ENABLED`, `INTERNAL_NOTIFICATIONS_ENABLED`, `LIVE_NOTIFICATIONS_ENABLED`, `LIVE_NOTIFICATIONS_POLLING_SECONDS` | — |
| Actualizaciones en vivo | `LIVE_UPDATES_ENABLED`, `MERCURE_URL`, `MERCURE_PUBLIC_URL`, `MERCURE_JWT_SECRET`, `MERCURE_JWT_ISSUER` | Desactivado por defecto. Activarlo exige un hub de Mercure instalado aparte |
| Almacén de la biblioteca | `MEDIA_STORAGE` (`local`, `ovh`, `google_drive`), `OVH_S3_*`, `GOOGLE_DRIVE_*`, `MEDIA_STORAGE_FALLBACK_ENABLED` | El JSON de la cuenta de servicio de Google va en una ruta absoluta **fuera** del repositorio |
| Copia de la biblioteca | `MEDIA_BACKUP_*` | Ver «Copias de seguridad» |
| Copia del sistema | `SYSTEM_BACKUP_*` | Ver «Copias de seguridad» |
| Asistente IA | `ASSISTANT_ENABLED`, `ASSISTANT_*`, `AI_PROVIDER`, `AI_LOG_ENABLED`, `ANTHROPIC_API_KEY`, `ANTHROPIC_MODEL_*` | Sin worker de la cola `high` el asistente no responde |
| Health check | `HEALTH_CHECK_QUEUE_MAX_WAIT_MINUTES` | Minutos que puede esperar un mensaje antes de marcar la cola en error (15) |

`SERVER_NAME`, `LOCAL_IP`, `IMAGES_PREFIX` y las variables `MYSQL_*` son solo del entorno Docker de desarrollo.

### Cambiar la configuración más adelante

- La web lee `.env.local` en cada petición, pero los **workers son procesos largos**: tras cambiar una variable hay que reiniciarlos (`supervisorctl restart '<GRUPO>:*'`) o relanzar el despliegue.
- Lo que queda compilado en la caché (`ADMIN_PREFIX`, por ejemplo) exige limpiar la caché; relanzar `bin/deploy` lo hace.
- **No uses `composer dump-env prod`**: genera `.env.local.php`, Symfony deja de leer los `.env*` y los cambios posteriores en `.env.local` no surten efecto. `bin/deploy` tampoco lo hace.

## Primera puesta en marcha

Con el código desplegado y el `.env.local` creado, se ejecutan una vez a mano los mismos pasos que después hará `bin/deploy`, más las claves JWT. Así, cuando Supervisor arranque los workers, ya existen `vendor/`, la caché y las tablas.

Como `<PROJECT_USER>` (por SSH con ese usuario, o con `sudo -u <PROJECT_USER> -H bash` desde root):

```bash
cd <PROJECT_DIR>
export APP_ENV=prod APP_DEBUG=0 COMPOSER_MEMORY_LIMIT=-1
PHP=/opt/plesk/php/8.4/bin/php
CONSOLE="$PHP -d memory_limit=512M bin/console --env=prod --no-interaction"

# Dependencias (con las de desarrollo y sin scripts: ver la nota)
$PHP /usr/lib64/plesk-9.0/composer.phar install --optimize-autoloader --no-scripts --no-interaction

# Caché
$CONSOLE cache:clear --no-warmup
$CONSOLE cache:warmup

# Claves JWT de la API (usa JWT_PASSPHRASE del .env.local)
$CONSOLE lexik:jwt:generate-keypair --skip-if-exists

# Esquema de la base de datos
$CONSOLE doctrine:migrations:migrate --allow-no-migration

# Assets
$CONSOLE assets:install public
$CONSOLE importmap:install
$CONSOLE sass:build
$CONSOLE asset-map:compile
```

Notas:

- **Dependencias de desarrollo**: `bin/deploy` instala también las de desarrollo y **no se debe añadir `--no-dev`**. Código de producción usa clases de `tests/` (`App\Tests\...`), que solo se cargan con el autoload de desarrollo: los comandos de consola de usuarios, cuentas y copias de seguridad, pero también servicios que se ejecutan en la web, como el registro de auditoría. Con `--no-dev` la plataforma se rompe. Los bundles de desarrollo no se activan en `prod` (`config/bundles.php`).
- **`--no-scripts`**: evita que Composer limpie la caché por su cuenta; sus `auto-scripts` son los pasos siguientes.
- **Claves JWT**: se generan en `config/jwt/private.pem` y `config/jwt/public.pem`, que no se versionan y sobreviven a los despliegues. Se pueden regenerar (los tokens de sesión de la API emitidos dejan de valer).
- **`sass:build`** descarga el binario de Dart Sass en `var/dart-sass/` la primera vez: el servidor necesita salida a Internet.
- **`public/assets/`** no se versiona: lo genera `asset-map:compile`.
- **Migraciones**: en este proyecto las escribe siempre una persona; el servidor solo las ejecuta. La base de datos ya existe (creada en Plesk), así que no hace falta `doctrine:database:create`.

Comprobación:

```bash
$CONSOLE health:check          # status: ok / database: ok / queue: ok
$CONSOLE doctrine:migrations:status
```

### Directorios con datos (no versionados)

Todo vive bajo `var/`, que Plesk Git no toca. Deben pertenecer a `<PROJECT_USER>`:

| Ruta | Contenido | ¿Se copia? |
|------|-----------|------------|
| `var/uploads/` | Ficheros subidos (biblioteca en `var/uploads/library`, documentos de firma…) | Sí |
| `var/storage/`, `var/assessment-reports/` | Otros ficheros generados, según el proyecto | Sí (lista por defecto de la copia del sistema) |
| `var/sqlite/` | Bases SQLite de trabajo de las importaciones | No por defecto |
| `var/export/` | Ficheros de las exportaciones (se purgan a diario) | No |
| `var/backups/` | Destino `local` de las copias, si se usa | — |
| `var/ai-logs/` | Registro de llamadas a la IA (`AI_LOG_ENABLED`) | No |
| `var/log/` | Logs de la aplicación y del despliegue | No |
| `var/cache/` | Caché compilada; se regenera en cada despliegue | No |
| `var/maintenance.lock` | Marca del modo mantenimiento | No |
| `config/jwt/*.pem` | Claves JWT | No (se regeneran) |

## Usuario administrador inicial

No se cargan *fixtures* en producción (el bundle de fixtures solo existe en `dev` y `test`). La cuenta y el primer usuario se crean por consola, como `<PROJECT_USER>`:

```bash
cd <PROJECT_DIR>
CONSOLE="/opt/plesk/php/8.4/bin/php bin/console --env=prod"

# 1. Cuenta (devuelve su accountId)
$CONSOLE security:account:register "Nombre de la cuenta" true

# 2. Usuario dentro de la cuenta
$CONSOLE security:user:register <ADMIN_USERNAME> '<contraseña temporal>' <accountId>

# 3. Rol
$CONSOLE security:user:grant-role <ADMIN_USERNAME> ROLE_SUPER_ADMIN
```

- Roles válidos: `ROLE_USER`, `ROLE_OWNER`, `ROLE_ADMIN`, `ROLE_SUPER_ADMIN`.
- La contraseña pasa por la línea de comandos y queda en el historial de la shell: usa una temporal y cámbiala al entrar, o usa «recuperar contraseña» si el nombre de usuario es un correo y el envío de correo ya funciona.
- Este usuario (o uno creado para ello) es el que se pasa al cron: `app:schedule:run` exige un usuario `Admin` o `SuperAdmin`.

## Colas y workers de Messenger

El transporte es `doctrine://default` (tabla `messenger_messages`), con tres colas por prioridad definidas en `config/packages/messenger.yaml`:

| Transporte | Cola | Reintentos | Worker |
|------------|------|------------|--------|
| `async_high` | `high` | 5 | `<GRUPO>-worker-high` (2 procesos) |
| `async` | `medium` | 3 | `<GRUPO>-worker-medium` (1 proceso) |
| `async_low` | `low` | 2 | `<GRUPO>-worker-low` (1 proceso) |
| `failed` | `failed` | — | Ninguno: se gestiona a mano |

Cada worker consume primero su cola y, si está vacía, ayuda con las de menor prioridad:

- `<GRUPO>-worker-high`: `async_high async async_low`
- `<GRUPO>-worker-medium`: `async async_low`
- `<GRUPO>-worker-low`: `async_low`

Así los mensajes `high` siempre tienen capacidad dedicada y ninguna cola queda sin consumidor.

Opciones de cada `command` del `.ini`:

| Opción | Para qué |
|--------|----------|
| `--time-limit=3600` | El worker termina solo cada hora y Supervisor lo reinicia (libera memoria) |
| `-d memory_limit=256M` | El CLI de Plesk trae 128M, insuficientes para arrancar con la caché fría |
| `--memory-limit=192M` | Messenger para el worker de forma limpia antes de llegar al límite de PHP |
| `--limit=200` | Máximo de mensajes antes de salir |
| `stopwaitsecs=3600` + `stopsignal=TERM` | Al parar, el worker termina el mensaje en curso (sin pérdida ni duplicado) |
| `autorestart=true`, `startsecs=5`, `startretries=3` | Reinicio automático |
| `environment=APP_ENV="prod",APP_DEBUG="0"` | Entorno de producción forzado |

Sin workers no funcionan, entre otras cosas, los correos y avisos diferidos, las importaciones y exportaciones, las copias de seguridad, el asistente ni ninguna tarea programada.

## Instalar Supervisor (una sola vez, como root)

### 1. Instalar y habilitar

```bash
dnf install -y epel-release supervisor      # yum en CentOS 7
systemctl enable --now supervisord
grep -A1 '^\[include\]' /etc/supervisord.conf   # debe incluir supervisord.d/*.ini
command -v supervisorctl                     # /usr/bin/supervisorctl
```

Si `supervisorctl` está en otra ruta, hay que ajustarla en el sudoers y en la variable `SUPERVISORCTL` del despliegue.

### 2. Directorio de logs

```bash
mkdir -p /var/log/supervisor/<GRUPO>
chmod 0755 /var/log/supervisor/<GRUPO>
```

### 3. Enlazar el fichero del repositorio y cargarlo

El `.ini` se versiona y en el servidor solo hay un enlace simbólico: los cambios llegan con cada despliegue.

```bash
ln -s <PROJECT_DIR>/infra/supervisor/<GRUPO>-workers.ini \
      /etc/supervisord.d/<GRUPO>-workers.ini

supervisorctl reread
supervisorctl update <GRUPO>
supervisorctl status '<GRUPO>:*'
```

Salida esperada:

```text
<GRUPO>:<GRUPO>-worker-high_00     RUNNING   pid 12345, uptime 0:00:05
<GRUPO>:<GRUPO>-worker-high_01     RUNNING   pid 12346, uptime 0:00:05
<GRUPO>:<GRUPO>-worker-medium_00   RUNNING   pid 12347, uptime 0:00:05
<GRUPO>:<GRUPO>-worker-low_00      RUNNING   pid 12348, uptime 0:00:05
```

A partir de aquí no se lanzan workers a mano.

## Permisos del usuario de Plesk sobre sus workers (sudoers)

`supervisorctl` habla con `supervisord` por un socket Unix que solo puede usar root. Supervisor no tiene permisos por programa, así que, en lugar de abrir el socket (daría control sobre **todos** los programas del servidor, también los de otras plataformas), se autorizan por sudoers únicamente los comandos que necesita `bin/deploy` sobre el grupo `<GRUPO>`.

```bash
visudo -f /etc/sudoers.d/<GRUPO>-supervisor
```

Ejemplo con `<GRUPO>` = `hydra` (sustituye el grupo, el usuario y el nombre del alias):

```sudoers
# Workers de Messenger de hydra (infra/supervisor/hydra-workers.ini y bin/deploy)
Defaults:<PROJECT_USER> !requiretty

Cmnd_Alias HYDRA_WORKERS = /usr/bin/supervisorctl stop hydra\:\*, \
                           /usr/bin/supervisorctl start hydra\:\*, \
                           /usr/bin/supervisorctl restart hydra\:\*, \
                           /usr/bin/supervisorctl status hydra\:\*, \
                           /usr/bin/supervisorctl reread, \
                           /usr/bin/supervisorctl update hydra

<PROJECT_USER> ALL=(root) NOPASSWD: HYDRA_WORKERS
```

Detalles que importan:

- El nombre del `Cmnd_Alias` solo admite mayúsculas, dígitos y `_` (`mi-app` → `MI_APP_WORKERS`) y debe ser único en el servidor.
- `\:` escapa los dos puntos (obligatorio en sudoers) y `\*` hace el asterisco **literal**: solo se permite exactamente `<GRUPO>:*`. Con un comodín (`hydra\:*`) también se aceptaría `restart hydra:x otro:*`, porque el `*` de sudoers incluye espacios.
- Sin comillas en las reglas: la shell las quita antes de que `sudo` vea el comando.
- `reread` es global pero inofensivo: solo relee la configuración. No lo restrinjas con `""`: en la práctica `sudo` lo rechaza y pide contraseña.
- `update <GRUPO>` aplica cambios únicamente a este grupo; nunca se autoriza un `update` global.
- `!requiretty` permite usar `sudo` sin terminal (CentOS 7 lo exige por defecto).
- Ninguna línea del `Cmnd_Alias` puede tener espacios tras la `\` final.
- Siempre con `visudo`: un sudoers con errores de sintaxis puede dejar el servidor sin `sudo`.

Permisos y validación:

```bash
chown root:root /etc/sudoers.d/<GRUPO>-supervisor
chmod 0440 /etc/sudoers.d/<GRUPO>-supervisor
visudo -c                                             # todo "parsed OK"
grep includedir /etc/sudoers                          # debe existir "#includedir /etc/sudoers.d"
grep -n '\\ \+$' /etc/sudoers.d/<GRUPO>-supervisor    # no debe devolver nada
```

Prueba como el usuario de Plesk, desde root (`su -` no sirve si el usuario no tiene contraseña o shell):

```bash
U=<PROJECT_USER>
sudo -u $U sudo -n -l                                           # lista las 6 reglas
sudo -u $U sudo -n /usr/bin/supervisorctl status '<GRUPO>:*'    # 4 procesos
sudo -u $U sudo -n /usr/bin/supervisorctl reread                # funciona
sudo -u $U sudo -n /usr/bin/supervisorctl update <GRUPO>        # funciona
sudo -u $U sudo -n /usr/bin/supervisorctl status 'otro:*'       # debe FALLAR
sudo -u $U sudo -n /usr/bin/supervisorctl update                # debe FALLAR
```

Entrecomilla siempre `'<GRUPO>:*'` para que bash no expanda el `*`. `sudo -n` falla al instante si falta un permiso, en lugar de quedarse esperando una contraseña.

## Despliegue automático

El código lo actualiza **Plesk Git**; `bin/deploy` se lanza después como acción de despliegue adicional, con el usuario del sistema de la suscripción. El script usa git solo para **leer** el commit desplegado.

### Activarlo en Plesk

En *Sitios web y dominios → `<DOMINIO>` → Git → Configuración del repositorio*:

- **Ruta de despliegue**: `<PROJECT_DIR>`.
- **Modo de despliegue**: automático (en cada push) o manual (botón *Desplegar*).
- **Habilitar acciones de despliegue adicionales**: activado, con:

  ```bash
  bash bin/deploy
  ```

  `bash` explícito por si el despliegue no conserva el permiso de ejecución del fichero. Las acciones se ejecutan desde la ruta de despliegue.

Para el modo automático, Plesk muestra en esa misma pantalla una **URL de webhook** del repositorio: hay que darla de alta en el proveedor de git (evento *push*) para que cada push a la rama desplegada dispare el despliegue.

Antes de fiarlo a un push, pruébalo a mano desde root:

```bash
sudo -u <PROJECT_USER> -H bash -c 'cd <PROJECT_DIR> && bash bin/deploy; echo "EXIT=$?"'
```

Este mismo comando sirve para relanzar los pasos posteriores al código (por ejemplo, tras corregir un fallo) sin volver a desplegar.

### Qué hace `bin/deploy`

En este orden:

1. **Activa el modo mantenimiento**: crea `var/maintenance.lock`.
2. **Para los workers** (`supervisorctl stop '<GRUPO>:*'`). Cada worker termina el mensaje en curso (hasta `stopwaitsecs=3600`, durante los que el despliegue queda esperando) y los mensajes nuevos se acumulan en `messenger_messages`. Si algún worker ya estaba parado, avisa y continúa.
3. **Instala dependencias** (`composer install --optimize-autoloader --no-scripts`) con el Composer y el PHP CLI de Plesk.
4. **Limpia la caché** (renombra `var/cache/prod` antes de borrarlo, para no chocar con PHP-FPM) y la **calienta**.
5. **Ejecuta las migraciones**, después de la caché para que no fallen con un contenedor desactualizado.
6. **Compila los assets** (`assets:install`, `importmap:install`, `sass:build`, `asset-map:compile`).
7. **Desactiva el modo mantenimiento**: código, caché, esquema y assets ya cuadran. Si falla un paso posterior de Supervisor, la web ya está operativa.
8. **Aplica la configuración de Supervisor** (`reread` + `update <GRUPO>`): si el `.ini` no ha cambiado no hace nada.
9. **Lanza los workers** (`start '<GRUPO>:*'`) y muestra su estado.
10. **Notifica el webhook de resultado**, si está configurado, tanto si ha ido bien como si ha fallado.

Los comandos de `bin/console` se ejecutan con `memory_limit=512M`.

No uses `restart` ni `messenger:stop-workers` durante un despliegue: ambos hacen que Supervisor relance los workers al instante, en mitad del borrado de la caché.

### Modo mantenimiento durante el despliegue

Plesk Git sobrescribe el código **antes** de lanzar `bin/deploy`. Hasta que el script regenera la caché, PHP ejecutaría código nuevo con el contenedor compilado de la versión anterior, y la web daría errores 500. Para evitarlo, `public/index.php` comprueba `var/maintenance.lock` **antes** de cargar `vendor/` y de arrancar la aplicación:

- La web responde **503** con la página estática `templates/maintenance.html`.
- Las rutas `/api` responden **503** con `{"status":"maintenance"}`.
- Todas las respuestas llevan `Retry-After: 30` y `Cache-Control: no-store`.
- También responden 503 `/health-check`, `/api/health-check` y `/webhook/sendgrid` (SendGrid reintenta ante respuestas que no son 2xx).
- Solo pasan las rutas que empiezan por `/webhooks/deployments` (las usan las plataformas que reciben resultados de despliegue, como el ERP).

Queda una ventana sin cubrir: los segundos entre la copia de ficheros de Plesk y el arranque del script (Plesk no ofrece una acción previa al despliegue).

Uso manual:

```bash
touch <PROJECT_DIR>/var/maintenance.lock   # activar
rm <PROJECT_DIR>/var/maintenance.lock      # desactivar
```

Existe además el mantenimiento manual por variable (`MAINTENANCE_MODE=true`), que actúa dentro de la aplicación, deja pasar `/webhook`, `/health-check`, `/_wdt` y `/_profiler`, y convive con el anterior.

### Si el despliegue falla

El script se detiene, indica en qué paso ha fallado, notifica el webhook y, a propósito:

- **deja los workers parados** (con dependencias a medias o una migración fallida es más seguro no procesar mensajes);
- **deja la web en modo mantenimiento**.

Para recuperarlo: corrige el error y relanza `bin/deploy` (quita el mantenimiento y arranca los workers al terminar bien). Para levantar a mano, sabiendo lo que se hace:

```bash
rm <PROJECT_DIR>/var/maintenance.lock
supervisorctl start '<GRUPO>:*'
```

### Registro del despliegue

La salida aparece en el registro de Plesk Git y se acumula además en `var/log/deploy.log`. Cada ejecución empieza con una línea:

```text
######## Deploy <fecha> (<commit>) ########
```

- Si no se ha podido resolver el commit, muestra `sin git` y el motivo aparece en la línea anterior.
- Si la web tiene el código nuevo pero el log no tiene entrada de ese despliegue, Plesk no llegó a ejecutar la acción.

### Commit del despliegue

Como Plesk despliega sin `.git`, para que la cabecera del log y el campo `commit` del webhook lleven el hash real hay que definir `DEPLOY_GIT_DIR` en `.env.local` con la ruta del repositorio *bare* de Plesk. Sin ella, `commit` vale `desconocido`.

Comprobar la ruta desde root:

```bash
sudo -u <PROJECT_USER> -H git --git-dir=<ruta> rev-parse --short HEAD
sudo -u <PROJECT_USER> -H git --git-dir=<ruta> symbolic-ref HEAD
```

Si el `HEAD` del repositorio *bare* no es la rama desplegada, indica la rama con `DEPLOY_GIT_REF=refs/heads/<rama>`.

## Tareas programadas (cron)

Las tareas periódicas no dependen de Supervisor: un único comando, `app:schedule:run`, se lanza desde el cron, evalúa el registro de tareas (`CommandSchedule`) y encola las que tocan; después las ejecutan los workers.

En *Sitios web y dominios → `<DOMINIO>` → Tareas programadas*, como usuario del sistema de la suscripción, **cada 5 minutos**:

```bash
/opt/plesk/php/8.4/bin/php <PROJECT_DIR>/bin/console app:schedule:run <ADMIN_USERNAME> --env=prod
```

Equivalente en un crontab del usuario:

```cron
*/5 * * * * /opt/plesk/php/8.4/bin/php <PROJECT_DIR>/bin/console app:schedule:run <ADMIN_USERNAME> --env=prod > /dev/null 2>&1
```

- `<ADMIN_USERNAME>` debe existir y ser `Admin` o `SuperAdmin`; si no existe, el comando termina con error.
- Las tareas diarias se despachan en el primer tick igual o posterior a su hora (UTC). Con un cron menos frecuente, las de «cada 5 minutos» se retrasan.
- El detalle de cada tick queda en `var/log/scheduler.log`.

Tareas programadas en Hydra (cada proyecto puede añadir las suyas):

| Tarea | Cuándo (UTC) |
|-------|--------------|
| Purga de exportaciones caducadas | Diaria, 01:00 |
| Purga de solicitudes de firma caducadas | Diaria, 02:00 |
| Caducidad de solicitudes de firma con varios firmantes | Diaria, 02:10 |
| Purga del registro de correos (`EMAIL_LOG_RETENTION_DAYS`) | Diaria, 03:00 |
| Purga de conversaciones del asistente | Diaria, 03:20 |
| Copia de seguridad de la biblioteca | Diaria, 04:00 |
| Copia de seguridad del sistema | Diaria, 04:30 |
| Caducidad del trabajo colgado del asistente | Cada 5 minutos |
| Publicación de novedades programadas | Cada 5 minutos |
| Sincronización del almacén de la biblioteca | Cada 5 minutos |

## Conexión con el ERP

Hay dos conexiones independientes, ambas **desde el servidor del proyecto hacia el ERP** y ambas configuradas en `.env.local`. El servidor necesita salida HTTPS hacia el ERP.

### Resultado del despliegue

Con `DEPLOY_WEBHOOK_URL` definida, `bin/deploy` hace un `POST` JSON al terminar, **también cuando falla**. Es la forma de enterarse de un despliegue roto sin entrar al servidor.

1. En el ERP, en la ficha del proyecto: **Configuración de desarrollo → Acciones → Generar URL de resultado**.
2. Copiar la URL en el `.env.local` del servidor:

   ```dotenv
   DEPLOY_WEBHOOK_URL=<URL generada>
   DEPLOY_GIT_DIR=/var/www/vhosts/<dominio principal>/git/<repositorio>.git
   ```

   La URL lleva un token: trátala como un secreto.
3. Lanzar un despliegue y comprobar en `var/log/deploy.log` la línea `Webhook de deploy notificado (success).`

Cuerpo que envía:

```json
{
  "status": "success | failed",
  "exit_code": 0,
  "project": "app.example.com",
  "host": "srv.example.com",
  "group": "hydra",
  "commit": "a1b2c3d",
  "step": "Deploy completado",
  "duration_seconds": 42,
  "finished_at": "2026-10-19T14:50:57Z",
  "log_tail": ""
}
```

| Campo | Contenido |
|-------|-----------|
| `project` | Nombre de la carpeta `<PROJECT_DIR>` |
| `host` | Nombre del servidor (`hostname -f`) |
| `group` | Grupo de Supervisor |
| `commit` | Hash corto, o `desconocido` sin `DEPLOY_GIT_DIR` |
| `step` | Último paso iniciado; en un fallo, el que ha roto |
| `log_tail` | Últimas 40 líneas del log, solo cuando `status` es `failed` |

Un fallo del webhook (tiempo de espera de 15 s, error HTTP, sin `curl`) solo deja un aviso: nunca cambia el resultado del despliegue. El aviso solo muestra `scheme://host` de la URL, para no dejar su token en los registros.

### Incidencias (reporte de errores)

Cada error 500 de la web y cada fallo de un comando de consola se notifica por dos canales independientes:

| Canal | Interruptor | Qué hace |
|-------|-------------|----------|
| Correo | `ERROR_NOTIFICATIONS_ENABLED` | Envía el informe a `ERROR_NOTIFICATION_RECIPIENTS` |
| ERP | `ERROR_NOTIFICATIONS_ERP_ENABLED` (`false` por defecto) | Crea un ticket automático en el proyecto del ERP, o acumula una ocurrencia si ya hay uno abierto con la misma huella |

Configuración del canal ERP:

1. En el ERP, tener un **usuario** con un **API token** y anotar el **UUID del proyecto**. El ERP exige que el proyecto pertenezca al cliente de la cuenta de ese usuario; si no, rechaza el informe con un 422.
2. En el `.env.local` del servidor:

   | Variable | Valor |
   |----------|-------|
   | `ERROR_NOTIFICATIONS_ERP_ENABLED` | `true` |
   | `ERROR_NOTIFICATIONS_ERP_URL` | URL base del ERP, sin ruta (se tolera la `/` final) |
   | `ERROR_NOTIFICATIONS_ERP_USERNAME` | Usuario del ERP |
   | `ERROR_NOTIFICATIONS_ERP_API_TOKEN` | API token de ese usuario (solo en `.env.local` y en la bóveda) |
   | `ERROR_NOTIFICATIONS_ERP_PROJECT_ID` | UUID del proyecto |
   | `ERROR_NOTIFICATIONS_ERP_THROTTLE_MINUTES` | Ventana por huella de error (`15`); `0` = sin límite |

3. Limpiar la caché o relanzar el despliegue, y reiniciar los workers.

Cómo funciona:

- La aplicación inicia sesión en `POST <URL>/api/login` (usuario + API token como contraseña), guarda el JWT 10 minutos en la caché y envía el informe a `POST <URL>/api/crm/tickets/error-reports`.
- El envío es **síncrono**, no pasa por las colas: las colas viven en la base de datos y el informe se perdería justo en los errores de base de datos. Cada petición tiene un límite de 5 s (como máximo 15 s añadidos a la página de error).
- El informe viaja ya saneado: claves sensibles enmascaradas, cabeceras en lista blanca y valores recortados.
- Cada canal tiene su propio límite por huella, y el fallo de uno no impide el otro.
- Si falta la URL, el usuario, el token o el proyecto, no se envía nada y queda un aviso en el log.
- Los fallos del envío quedan en el canal de log `error_report` (en `var/log/prod.log`). No hay reintento ni respaldo por correo.

Para comprobarlo, provoca un error controlado en un entorno de pruebas (o espera al primero real) y verifica que aparece el ticket en el proyecto del ERP; si no aparece, busca `error_report` en `var/log/prod.log`.

## Copias de seguridad

Están desactivadas por defecto. El detalle completo (activación, clave de cifrado, rutas y recuperación) está en `docs/copia-de-seguridad.md`; lo esencial para una instalación:

- **Copia de la biblioteca** (`MEDIA_BACKUP_ENABLED=true`, 04:00 UTC): copia los ficheros de la biblioteca a `local`, `ovh` o `google_drive`.
- **Copia del sistema** (`SYSTEM_BACKUP_ENABLED=true`, 04:30 UTC): volcado cifrado de la base de datos, secretos (`SYSTEM_BACKUP_SECRETS`) y las carpetas de `SYSTEM_BACKUP_DIRECTORIES`.
  - `SYSTEM_BACKUP_PLATFORM` es obligatorio y **se elige una vez**.
  - `SYSTEM_BACKUP_ENCRYPTION_KEY` se genera con `openssl rand -base64 32`. **Sin la clave las copias son irrecuperables**: va a la bóveda del ERP, fuera del servidor.
  - En MariaDB, `SYSTEM_BACKUP_MYSQLDUMP_BINARY=mariadb-dump` si el servidor no tiene `mysqldump`.
  - El destino `local` no protege de un fallo de disco salvo que `SYSTEM_BACKUP_DIR` esté en otro volumen.
- Los `SuperAdmin` ven el resultado en **Seguridad → Auditoría → Copias de seguridad** y reciben un aviso si algo falla.
- **Reinstalar en la misma ruta**: los documentos de firma guardan su ruta absoluta en la base de datos. Una recuperación en otro servidor debe usar el mismo `<PROJECT_DIR>`.

Lanzar una pasada a mano para validar la configuración:

```bash
sudo -u <PROJECT_USER> -H bash -c 'cd <PROJECT_DIR> && /opt/plesk/php/8.4/bin/php bin/console library:system-backup:run --env=prod'
```

## Monitorización y logs

### Health check

| Punto de entrada | Respuesta |
|------------------|-----------|
| `GET https://<DOMINIO>/api/health-check` | JSON `{"status":"ok","checks":{"database":"ok","queue":"ok"}}`; **503** si algo falla |
| `GET https://<DOMINIO>/<idioma>/health-check` | Página con `ok` o `error`; **503** si algo falla |
| `bin/console health:check --env=prod` | Una línea por componente; código de salida 1 si algo falla |

- `database`: la base de datos responde.
- `queue`: las colas son alcanzables y ningún mensaje lleva esperando más de `HEALTH_CHECK_QUEUE_MAX_WAIT_MINUTES` (15). **Un `queue: error` casi siempre significa workers parados.**
- Los dos endpoints son públicos y nunca muestran el detalle del error (va al log).
- Durante un despliegue responden 503 por el modo mantenimiento: ajusta los umbrales de la monitorización externa.

### Dónde mirar

| Qué | Dónde |
|-----|-------|
| Errores de la aplicación | `<PROJECT_DIR>/var/log/prod.log` (solo se escribe a partir de un error, con el contexto previo) |
| Despliegues | `<PROJECT_DIR>/var/log/deploy.log` y el registro de Plesk Git |
| Tareas programadas | `<PROJECT_DIR>/var/log/scheduler.log` |
| Avisos de deprecación | `<PROJECT_DIR>/var/log/prod.deprecations.log` |
| Workers | `/var/log/supervisor/<GRUPO>/messenger-{high,medium,low}.log` (rotan a 20 MB, 10 copias) |
| Supervisor | `/var/log/supervisord.log` |
| Servidor web | Registros del dominio en Plesk |

Los logs de `var/log/` no rotan solos: conviene añadirlos a la rotación de registros del dominio o a `logrotate`.

### Comandos de operación

```bash
# Estado de los workers
supervisorctl status '<GRUPO>:*'

# Logs en vivo
tail -f /var/log/supervisor/<GRUPO>/messenger-high.log

# Estado de las colas
sudo -u <PROJECT_USER> /opt/plesk/php/8.4/bin/php <PROJECT_DIR>/bin/console messenger:stats --env=prod

# Mensajes fallidos: ver y reintentar
sudo -u <PROJECT_USER> /opt/plesk/php/8.4/bin/php <PROJECT_DIR>/bin/console messenger:failed:show --env=prod
sudo -u <PROJECT_USER> /opt/plesk/php/8.4/bin/php <PROJECT_DIR>/bin/console messenger:failed:retry --env=prod
```

Para comprobar el reinicio automático: `kill -TERM <pid>` de un worker y verificar que Supervisor lo levanta de nuevo.

## Lista de comprobación final

- [ ] `https://<DOMINIO>/` redirige al login y los estilos cargan (assets compilados).
- [ ] Se puede iniciar sesión con el usuario administrador y se ha cambiado su contraseña temporal.
- [ ] `https://<DOMINIO>/api/health-check` devuelve `200` con `database` y `queue` en `ok`.
- [ ] `supervisorctl status '<GRUPO>:*'` muestra 4 procesos en `RUNNING`.
- [ ] Las 6 reglas de sudoers funcionan y las 2 pruebas negativas fallan.
- [ ] Un push (o el botón *Desplegar*) ejecuta `bin/deploy`, y `var/log/deploy.log` termina en «Deploy completado» con el commit real.
- [ ] El ERP recibe el resultado del despliegue.
- [ ] El cron escribe en `var/log/scheduler.log` cada 5 minutos.
- [ ] Llega un correo de prueba (por ejemplo, «recuperar contraseña») con enlaces a `https://<DOMINIO>`.
- [ ] Un error de prueba crea un ticket en el proyecto del ERP.
- [ ] `opcache.validate_timestamps` está a `On` en el PHP-FPM del dominio.
- [ ] Las copias de seguridad están activadas y la primera pasada figura como completada.
- [ ] `APP_SECRET`, `SIGNATURE_HMAC_SECRET`, `JWT_PASSPHRASE`, la contraseña de la base de datos, los tokens del ERP y `SYSTEM_BACKUP_ENCRYPTION_KEY` están en la bóveda del ERP.
- [ ] No hay ficheros de root en el proyecto: `find <PROJECT_DIR> -user root | head` no devuelve nada.

## Problemas frecuentes

| Síntoma | Causa | Solución |
|---------|-------|----------|
| `/usr/bin/env: bad interpreter: No such file or directory` al desplegar | El usuario tiene shell `/bin/false` o `chrootsh` y Plesk ejecuta la acción en una jaula chroot | Shell `/bin/bash` |
| `No ejecutes el deploy como root` | `bin/deploy` lanzado como root | Lanzarlo con `sudo -u <PROJECT_USER> -H bash -c '...'` |
| `No se encuentra el PHP CLI` o `No se encuentra Composer` | Rutas distintas a las de por defecto | Definir `PHP` o `COMPOSER_BIN` al lanzar el script |
| Las migraciones (u otro paso) no se ejecutan en el despliegue pero sí a mano | El script abortó antes (p. ej. `sudo` sin permiso) o Plesk no llegó a lanzarlo | Revisar `var/log/deploy.log` y el registro de Plesk Git; configurar `DEPLOY_WEBHOOK_URL` |
| `sudo: a password is required` | Falta alguna regla de sudoers o está mal escrita (comillas, `reread ""`, espacios tras `\`) | Revisar el sudoers y probar cada comando |
| El webhook llega con `"commit": "desconocido"` (o el log dice `sin git`) | Falta `DEPLOY_GIT_DIR`, apunta a una ruta errónea o `DEPLOY_GIT_REF` no existe | Leer el aviso previo a la cabecera en el log y corregir `.env.local` |
| `No se ha podido notificar el webhook de deploy` | URL caducada o errónea, o el servidor no llega al ERP | Regenerar la URL en el ERP; probar la salida HTTPS con `curl` |
| La web se queda en «Estamos en mantenimiento» | Un despliegue falló y dejó `var/maintenance.lock` | Corregir y relanzar `bin/deploy`, o borrar el fichero |
| `Allowed memory size of 134217728 bytes exhausted` | `memory_limit` de 128M del CLI de Plesk | Ya resuelto en `bin/deploy` y en el `.ini`; en comandos a mano, añadir `-d memory_limit=512M` |
| `rm: cannot remove 'var/cache/prod': Directory not empty` | PHP-FPM regeneraba la caché mientras se borraba | Ya resuelto en `bin/deploy` (renombra antes de borrar) |
| Workers en `ERROR (spawn error)` o `FATAL` | El worker muere al arrancar: memoria, caché a medias, falta `vendor/` o la base de datos | `/var/log/supervisor/<GRUPO>/messenger-*.log` y `grep spawnerr /var/log/supervisord.log`; relanzar `bin/deploy` |
| `Permission denied` / `Cannot open file` en `var/` o `public/assets/` | Ficheros creados por root | `chown -R <PROJECT_USER>:psacln <PROJECT_DIR>` y `rm -rf <PROJECT_DIR>/public/assets` |
| `Unknown "xxx" function` o clases no encontradas tras añadir paquetes | Se usó un Composer distinto del de Plesk | Usar `/usr/lib64/plesk-9.0/composer.phar` |
| `Class "App\Tests\..." not found` en la web o en un comando de consola | Dependencias instaladas con `--no-dev` | Reinstalar sin `--no-dev` |
| La web sigue con el código antiguo tras desplegar | `opcache.validate_timestamps=Off` | Ponerlo a `On` o recargar PHP-FPM tras cada despliegue |
| La web arranca en modo `dev` (barra de depuración, errores detallados) | Falta `APP_ENV=prod` en `.env.local` | Añadirlo y relanzar el despliegue |
| Cambios en `.env.local` que no surten efecto | Workers sin reiniciar, caché sin limpiar o existe `.env.local.php` | Reiniciar workers, relanzar `bin/deploy`, borrar `.env.local.php` |
| `550 The from address does not match a verified Sender Identity` | `MAILER_FROM` sin definir o remitente no verificado | Verificar el remitente en el proveedor y definir `MAILER_FROM` |
| Correos con enlaces a `localhost` | `BASE_URL` / `DEFAULT_URI` sin definir | Definirlos en `.env.local` y reiniciar los workers |
| La API responde 401 con un token válido | Apache no pasa la cabecera `Authorization` (no se aplica `public/.htaccess`) | PHP servido por Apache con `mod_rewrite`, o reglas equivalentes en nginx |
| `queue: error` en el health check | Workers parados o cola atascada | `supervisorctl status`, `messenger:stats` y logs de los workers |
| Las tareas programadas no se ejecutan | Cron sin configurar, usuario inexistente o sin rol de administrador, o workers parados | Revisar `var/log/scheduler.log` y lanzar el comando a mano |
| No aparecen tickets en el ERP | Canal desactivado, configuración incompleta, proyecto de otro cliente (422) o límite por huella | Buscar `error_report` en `var/log/prod.log` |
| Error al firmar un PDF: «Ghostscript (gs) no está instalado» | Falta Ghostscript en el servidor | Instalar el paquete `ghostscript` |
