# Fase 1 — MVP (plan aprobado)

Inmobiliaria de venta de lotes individuales dentro de proyectos (parcelaciones, condominios), flexible para casas y apartamentos. Modelo de dos niveles: proyecto → unidades. Al terminar esta fase se sale a producción.

Stack y reglas: `CLAUDE.md` (MariaDB 10.11, UTC al guardar y `America/Bogota` al mostrar, dos usuarios de base de datos, reglas obligatorias de base de datos). Repositorio público: nunca dominio, proveedor, prefijo real de cPanel ni datos reales en archivos ni commits. La base de la página anterior se nombra solo por su variable (`LEGACY_DB_DATABASE`).

Rama `fase-1`, un commit por entregable (Conventional Commits), PR en borrador hacia `main` sin squash. Un entregable a la vez: al terminar se muestran pruebas, Pint y Larastan, se hace commit, se resume y se espera "continúa". Push solo con aprobación. `revisor-cumplimiento` al terminar E4a, E6, E7 y la fase.

## Decisiones del dueño del producto

- **Financiación sin intereses, con condiciones FIJAS por proyecto** (cambio de decisión del 2026-12-03; antes eran rangos: inicial mínima y plazos máximos que el cliente elegía): valor de la separación (COP, gancho de venta), que se **descuenta** de la cuota inicial; cuota inicial = porcentaje fijo del precio de la unidad (por ejemplo 20 o 30), pagada en un número fijo de cuotas mensuales (1 = un solo pago); saldo financiado directamente, sin intereses, en un número fijo de cuotas mensuales que empiezan al terminar la inicial. El cliente no elige porcentaje ni plazos; si un asesor negocia otras condiciones, se registran en la separación (E4a), nunca en el proyecto. El simulador del sitio solo muestra el plan de cada unidad (ver E5b).
- **Separaciones:** las registra el asesor. Plazo por proyecto, 8 días por defecto; vence al final de ese día en hora de Bogotá. Al vencer, la unidad vuelve a estar disponible. El asesor libera sus separaciones; prórroga y "vendida" solo el admin; el admin también puede separar.
- **Precio de las unidades por m²** (cambio de decisión del 2026-12-06; antes el precio de cada unidad se escribía a mano): cada proyecto tiene un "Valor del m² de referencia" (COP entero; puede faltar en un borrador), que solo el administrador cambia (desde el segundo cambio del 2026-12-06, abajo, lo ven todos los roles del panel). Cada unidad guarda `area_m2`, `price_per_m2` y `price`; el precio **siempre se calcula**: área × valor del m², redondeado al millar más cercano (500 sube), con aritmética entera en una clase pura (área en centésimas) y un CHECK que exige lo mismo en la base. Una unidad toma el valor de referencia salvo que el administrador escriba otro (excepción, por ejemplo un lote esquinero), y entonces queda marcada como personalizada. Cambiar el valor de referencia no cambia las unidades existentes: el administrador lo aplica de forma explícita con "Aplicar el nuevo valor a las unidades disponibles" (con vista previa). Solo el administrador cambia área, valor del m² y, por tanto, precio; el editor solo la descripción; el asesor consulta. Una unidad vendida no cambia de precio. Todo cambio de precio queda en su propio historial de solo inserción.
- **El proyecto define las reglas; el plan de pagos se calcula en cada unidad** (cambio de decisión del 2026-12-06, posterior al precio por m²; antes el formulario del proyecto tenía una vista previa con un "Precio de ejemplo"): el formulario del proyecto ya no calcula planes. Su sección "Precio y condiciones de venta" reúne, en este orden, el valor del m² de referencia, el valor de la separación, la cuota inicial (%), el número de cuotas de la inicial y el número de cuotas del saldo; "Reglas internas (solo administrador)" queda solo con la vigencia de la separación. El valor del m² de referencia lo ven todos los roles del panel (en el formulario, de solo lectura, y en la ficha del proyecto) y solo el administrador lo cambia (`manageInternalRules`; lo que envíe un editor se ignora); la marca "personalizado" de las unidades sigue siendo solo del administrador. La ficha de cada unidad en el panel muestra su "Plan de pagos", calculado con `InstallmentPlan` sobre el precio de la unidad y las condiciones del proyecto, a todos los roles; sin condiciones completas muestra "El proyecto aún no tiene condiciones de venta completas", y una unidad vendida no muestra plan. Los campos de dinero llevan el prefijo "$" y puntos de miles mientras se escriben; el porcentaje, el sufijo "%" y no pasa de 100 en el navegador.
- **Amenidades** (decisión del 2026-12-06, E2c; no estaba en la Fase 1): catálogo administrado solo por el administrador (nombre, ícono, orden, activa o inactiva), que nace con una lista genérica. Una amenidad en uso no se borra: se desactiva. Desactivar solo la retira del selector: los proyectos que ya la tienen la siguen mostrando (panel y sitio) y cuenta en el filtro si está lista o en obra. Íconos de Lucide (licencia ISC) de una lista curada en el código; nada del material de marca en el repositorio. Cada proyecto marca sus amenidades, con su orden y su estado: lista, en obra o proyectada. Las eligen el administrador y el editor (`ProjectPolicy::update`); el asesor las consulta.
- **Datos del cliente en la separación:** nombre, tipo y número de documento, teléfono, correo, valor recibido, fecha y consentimiento. Sin comprobantes en la Fase 1.
- **Privacidad entre asesores:** la disponibilidad es visible para todos; los datos personales de clientes e interesados, solo los propios. El admin ve todo.
- **Estados de unidad guardados:** `available`, `blocked` (retenida por el desarrollador: no se puede separar ni vender y no se muestra como disponible) y `sold`. "Separada" se calcula a partir de las separaciones vigentes. Se permite la venta directa (de `available` a `sold` sin separación). Todo cambio del estado guardado queda en un historial de solo inserción (quién, cuándo, estado anterior, estado nuevo y nota obligatoria), protegido con triggers.
- **Roles:** administrador, editor de contenido y asesor comercial. El editor no cambia precios ni estados de unidades. Doble factor obligatorio para administradores.
- **Ubicación:** solo Colombia (DIVIPOLA); el filtro de país aparece cuando haya más de un país. Zonas: rural, urbano, turístico ("campestre" de la página anterior = rural). Tipo de inmueble solo por unidad: lote, casa, apartamento.
- **Sitio público:** el catálogo lista proyectos ("N disponibles desde $X"). Las unidades vendidas y bloqueadas se muestran con su insignia y sin precio. WhatsApp: número de cada asesor del proyecto, con un número general de respaldo configurable.
- **Interesados:** el aviso llega al asesor asignado; si no hay asesor, a un correo general configurable. Se conservan 2 años desde su último movimiento; un comando programado elimina los vencidos y el admin puede eliminar antes (solicitudes de supresión).
- **Política de tratamiento de datos (Ley 1581 de 2012):** la consigue el dueño del producto (abogado). El sistema publica el texto que carga el admin, con versión. El formulario de contacto no se habilita mientras no exista una versión publicada.
- **Video del proyecto:** enlace de YouTube/Vimeo **o** archivo `.mp4` subido (máximo 50 MB por defecto, configurable), con imagen de portada y carga solo al hacer clic.
- **Migración:** desde la página anterior se migran proyectos y asesores, con sus fotos y videos. Los interesados no se migran. Las URLs antiguas `/proyectos/{id}` redirigen con 301 a las nuevas.
- **Producción:** la página anterior se apaga al cambiar el dominio; su base y sus archivos se conservan unas semanas como respaldo, con un usuario de solo lectura.
- **Fuera de la Fase 1:** plano interactivo (Fase 2).

## Resultado de B0 (verificación de producción)

MariaDB **10.11.20** (pasó de 10.11.19 sin aviso), registro binario apagado, creación de triggers permitida, `sql_mode` vacío, `character_set_server = latin1`, `innodb_lock_wait_timeout = 50`. El cron corre cada minuto y el PHP de consola es `/opt/alt/php83/usr/bin/php` (8.3 CLI); el `php` por defecto es php-cgi y no sirve para Artisan.

## Entregables

| # | Entregable | Depende de | Commit |
|---|---|---|---|
| P | Este plan | — | `docs: add phase 1 plan` |
| E0 | Ajustes por la verificación de producción | — | `chore(db): align local and CI with production MariaDB 10.11.20 settings` |
| E1 | Roles, usuarios, invitaciones y doble factor | E0 | `feat(auth): add roles, user management and email invitations` |
| E2a | Ubicaciones, proyectos y financiación | E1 | `feat(projects): add projects with location, zone and financing terms` |
| E2b-1 | Fotos, video y ubicación en el mapa del proyecto | E2a | `feat(projects): add project photos, video and map location` |
| E2b-2 | Perfiles de asesor y su asignación a proyectos | E2a | `feat(advisors): add advisor profiles and assign them to projects` |
| E8a | Paquete de despliegue, `app:doctor`, guía y primera subida a pruebas | E1 | `chore(deploy): add release package, environment check and deployment guide` |
| E3 | Unidades, precio por m², historiales y carga masiva desde CSV | E2a | `feat(units): add units with price per m2, append-only history and CSV bulk import` |
| E2c | Amenidades: catálogo y amenidades por proyecto (agregado el 2026-12-06; no estaba en la Fase 1) | E2a | `feat(projects): add amenities catalog and per-project amenities` |
| E4a | Separaciones: núcleo atómico, historial y concurrencia | E3 | `feat(reservations): reserve units atomically with append-only history` |
| E4b | Separaciones: panel y vencimientos | E4a | `feat(reservations): add reservation panel and scheduled expiry` |
| E5a | Sitio público: catálogo y fichas | E2b-1, E2b-2, E2c, E3, E4a | `feat(site): add public catalog with filters and project pages` |
| E5b | Ajustes del sitio, política de datos, cronograma y SEO (en tres commits: E5b-1, E5b-2 y E5b-3) | E5a | `feat(site): add site settings with logo, favicon and general contact`, `feat(site): add versioned privacy policy`, `feat(site): add payment schedule, meta tags and sitemap` |
| E5c | Confianza, conversión y rediseño del sitio según el diseño v2 (pedido del 2026-12-08, sin planear todavía: ver `docs/pendientes.md`) | E5b | por definir |
| E6 | Interesados | E5b | `feat(leads): add contact form with consent, spam protection and lead management` |
| E7 | Migración desde la página anterior y redirecciones | E2b-1, E2b-2 | `feat(import): add read-only legacy import and legacy URL redirects` |
| E8b | Despliegue completo en el subdominio de pruebas | todo lo anterior | `docs: record production deployment checks` |
| E8c | Cambio de dominio y apagado de la página anterior | E8b | `docs: record domain cutover` |

E8a va temprano a propósito: los problemas del hosting (extensiones, `proc_open`, `symlink`, límites de subida, protección del subdominio) aparecen al principio y no al final.

Cambio de orden (aprobado al cerrar E1): E2a se hace antes que E8a, porque E8a necesita las respuestas de "Verificar en el hosting", que el dueño del producto aún está revisando. E8a sigue dependiendo solo de E1 y va inmediatamente después de E2a.

Cambio de orden del 2026-12-06 (aprobado al cerrar E2a): E2b va antes que E8a y se divide en dos commits, E2b-1 (fotos, video y mapa) y E2b-2 (asesores). E8a va después de E2b-2: así su `app:doctor` y su guía cubren también los medios (enlace de `storage`, WebP, límites de subida).

Agregado el 2026-12-06 (después de E3): E2c, amenidades, va antes de E4a. E5a depende también de E2c (filtro por amenidad).

Cambio de orden del 2026-12-08 (después de E5a-2): E5b va antes que E5c, porque E5c depende de lo que trae E5b (correo general, política de datos publicada y ajustes del sitio). El pedido de E5c (con E6) queda en `docs/pendientes.md` hasta planearlo.

### E0 — Ajustes por la verificación de producción

- Imagen `mariadb:10.11.20` fijada por etiqueta y digest en el CI y en las instrucciones del contenedor local. El usuario confirma el digest con `docker pull`.
- Local y CI imitan los ajustes de producción, para que las pruebas nuevas detecten algo (igual que `TZ` en la Fase 0b):
  - Local: el contenedor arranca con `--sql-mode= --character-set-server=latin1 --collation-server=latin1_swedish_ci` (la colación por defecto de `latin1`).
  - CI: un paso con root, antes de migrar, ejecuta `SET GLOBAL sql_mode=''`, `SET GLOBAL character_set_server='latin1'`, `SET GLOBAL collation_server='latin1_swedish_ci'` y `ALTER DATABASE inmobiliaria_test` a latin1: el peor caso, una base que nació en latin1 y a la que nadie le hizo el `ALTER`.
- Pruebas nuevas en `DatabaseServerTest`:
  0. El servidor está configurado como producción: `@@global.sql_mode` vacío y `@@global.character_set_server = latin1` (junto a la comprobación de `-05` que ya existe). Sin esto, las dos pruebas siguientes pasarían aunque faltara la configuración.
  1. La sesión de la aplicación incluye `STRICT_TRANS_TABLES` y `ONLY_FULL_GROUP_BY`, y toda conexión `mariadb` de la configuración tiene `strict => true`.
  2. Todas las tablas y todas las columnas de texto del esquema (consulta a `information_schema` filtrada por la base actual) están en `utf8mb4_unicode_ci`, y la sesión usa `utf8mb4`.
- `CLAUDE.md`: el hosting cambia la versión de parche sin avisar y la versión se revisa al inicio de cada fase (el dueño del producto, con `SELECT VERSION()` en phpMyAdmin); la trampa de registro binario pasa a "apagado en producción y triggers permitidos (comprobado en B0)"; en cPanel, el cron usa `/opt/alt/php83/usr/bin/php`; en CI, que el CI imita `sql_mode` vacío y latin1.
- `docs/pendientes.md`: se cierra B0 (el historial se protege con triggers) y se agrega el requisito antes de producción: **política de tratamiento de datos** redactada por un abogado, cargada y publicada por el admin, incluyendo la regla de conservación de interesados (2 años desde el último movimiento).
- Riesgo cubierto: si se quita `strict`, MariaDB aceptaría datos truncados en silencio; si el `.env` de producción trae otro `DB_COLLATION`, las tablas nacerían en otra colación.

**Usuario:** recrea el contenedor (los datos siguen en el volumen):

```bash
IMAGE='mariadb:10.11.20@sha256:aed943ea1f5904cc600bc1459fb25fe09b1a4cf76b6c1ef9a65af57a8b9f1738'
SERVER_ARGS='--sql-mode= --character-set-server=latin1 --collation-server=latin1_swedish_ci'
docker pull "$IMAGE"
docker rm -f inmobiliaria-mariadb
docker run -d --name inmobiliaria-mariadb --network inmobiliaria-net --restart unless-stopped \
  -p 127.0.0.1:3307:3306 -v inmobiliaria-mariadb-data:/var/lib/mysql \
  -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 -e MARIADB_ROOT_HOST=localhost \
  -e MARIADB_AUTO_UPGRADE=1 -e TZ=America/Bogota "$IMAGE" $SERVER_ARGS
until docker exec inmobiliaria-mariadb healthcheck.sh --connect --innodb_initialized; do sleep 2; done
docker exec inmobiliaria-mariadb mariadb -uroot -e "SELECT VERSION(), @@sql_mode, @@character_set_server, @@collation_server, @@log_bin, @@system_time_zone"
```

`MARIADB_AUTO_UPGRADE=1` ejecuta `mariadb-upgrade` si el volumen viene de 10.11.19.

### E1 — Roles, usuarios, invitaciones y doble factor

- **Tablas:** `users` + `role` (enum `Role`: `admin`, `editor`, `advisor`; uno por usuario; los usuarios locales existentes pasan a `admin`) + `deactivated_at` (dateTime). Sin paquete de permisos: Gates y Policies.
- Un usuario desactivado no inicia sesión y se borran sus sesiones abiertas (tabla `sessions`).
- **Invitación:** el admin crea el usuario sin contraseña y el sistema envía por la cola un enlace para definirla (broker de contraseñas `invitations`, vigencia 72 horas).
- **Doble factor obligatorio para administradores:** un admin sin doble factor confirmado solo puede entrar a configurarlo.
- **`users:reset-two-factor {email}`**, para recuperar el acceso si se pierden el dispositivo y los códigos. Existe **solo como comando de consola** (nunca en el panel), pide confirmación (por defecto "no") y deja un registro en el log (correo afectado y momento; nunca secretos ni códigos). Necesita una consola interactiva: en producción, la Terminal de cPanel.
- **Comandos:** `users:invite {email} {--role=} {--name=}`, no interactivo (sirve desde un cron, sin contraseña en el historial); `users:create` pide además el rol.
- **Presentación:** formateo de fechas (UTC → `app.display_timezone`) y de pesos (`$ 1.250.000`, sin depender de la extensión `intl`).
- **Pantallas:** panel en `/panel` con barra lateral por rol; Usuarios (solo admin): lista, invitar, cambiar rol, desactivar/reactivar, reenviar invitación.
- **Pruebas:** cada pantalla con los tres roles y un invitado; el admin no se desactiva a sí mismo ni quita al último admin; desactivado no entra y pierde la sesión; invitación por la cola (`Notification::fake`), enlace que vence, definición de contraseña; admin sin doble factor es redirigido y editor/asesor no; `users:invite`; `users:reset-two-factor` borra el doble factor solo si se confirma, no cambia nada si se rechaza, escribe en el log y no tiene ninguna ruta web; un instante UTC fijo se muestra en hora de Bogotá.
- **Riesgos:** Flux gratuito no trae carga de archivos (se arma con Livewire y Tailwind). Corrección al implementar E1: tabla, modal, insignia, menú y select sí están en la versión gratuita de Flux 2.

### E8a — Paquete de despliegue, `app:doctor`, guía y primera subida a pruebas

- **Paquete de publicación** construido por el CI (manual o con etiqueta `v*`): zip con `composer install --no-dev -o` y assets compilados, sin `tests/`, `.git`, `node_modules` ni `.env*`. Sin Node ni Composer en el servidor y sin secretos en el CI.
- **`app:doctor`**, ejecutado con el PHP de consola:
  - versión de PHP y extensiones que exige Laravel, más `gd` y `fileinfo`;
  - `proc_open` y `symlink` disponibles; carpetas escribibles; `storage:link`;
  - sesión de base de datos (UTC, `sql_mode` estricto, `utf8mb4`) y codificación de la base;
  - última ejecución del programador de tareas;
  - límites de subida: el límite efectivo (`UploadLimit`: el menor entre `config/media.php`, `upload_max_filesize` y `post_max_size`) comparado con el configurado para fotos y video, con advertencia si el servidor admite menos;
  - medios: `gd` con soporte WebP (`imagewebp`), `exif` (sin ella, las fotos del celular no se enderezan), `memory_limit` suficiente para procesar una foto del máximo de megapíxeles, y el enlace `public/storage` (o la alternativa: el disco de medios apuntando a `public/media` con `MEDIA_DISK`);
  - con `APP_ENV=staging`: que `APP_URL` responda 401 sin credenciales (protección del subdominio). Si el servidor no puede consultarse a sí mismo por HTTP, lo informa como "no comprobable", no como correcto.
  - que `APP_URL` sea la dirección real del sitio (https, sin `localhost` ni el valor de ejemplo): de ella salen las URL absolutas del sitemap, de Open Graph y del `canonical` (E5b-3). Agregado el 2026-12-08.
- **Entorno de pruebas:** `robots.txt` y cabecera `X-Robots-Tag: noindex` con `APP_ENV=staging`, y protección con usuario y contraseña ("Privacidad de directorios" de cPanel o equivalente) **hasta el cambio de dominio**, porque tendrá proyectos y asesores reales después de la migración.
- **`.github/dependabot.yml`:** composer, npm y github-actions, semanal y agrupado.
- **`docs/despliegue.md`**, guía con marcadores (`CUENTA_<base>`, `<ruta>`, `<subdominio>`):
  - Código: zip por el Administrador de archivos, aplicación fuera de `public_html`, raíz del documento del subdominio en `<ruta>/public`.
  - Protección del subdominio con "Privacidad de directorios". Aviso: esa herramienta escribe en `.htaccess`; si una subida reemplaza `public/.htaccess`, la protección se pierde. Después de cada subida, `app:doctor` y una prueba en el navegador.
  - Migraciones y comandos: Terminal de cPanel si existe; si no, una tarea cron de un solo uso que escribe en un log y se borra después. Nunca una ruta web. `DB_OWNER_*` en el `.env` solo mientras se migra.
  - Al crear la base: `ALTER DATABASE CUENTA_<base> CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` (nace en latin1).
  - Cron: `* * * * * /opt/alt/php83/usr/bin/php <ruta>/artisan schedule:run >> /dev/null 2>&1` (cada minuto). La cola se procesa desde el programador (`queue:work --stop-when-empty --max-time=50`, `withoutOverlapping`). Desde E4b hay una tarea programada real, `reservations:expire` (00:05 en Bogotá y cada hora): el chequeo de `app:doctor` sobre la última ejecución del programador deja de ser opcional.
  - Tras cada subida: `storage:link`, permisos de `storage/` y `bootstrap/cache`, `optimize`.
  - Una versión con migraciones nuevas se migra enseguida después de subirla: hasta entonces, las páginas que leen una tabla nueva (por ejemplo `site_settings`, que leen todas las páginas desde E5b-1) responden con error. Agregado el 2026-12-08.
  - `public/robots.txt` no existe desde E5b-3 (lo sirve una ruta): si una subida lo vuelve a copiar, el servidor web lo entrega antes que la ruta. Borrarlo si aparece. Agregado el 2026-12-08.
  - Medios: la subida de una versión nueva **no** reemplaza `storage/app/public` (ni `public/media`, si se usa la alternativa): ahí están las fotos y videos. Esas carpetas entran en las copias de seguridad. `Options -Indexes` en `public/.htaccess` para que no se listen las carpetas.
  - Nota para el editor: comprimir los videos antes de subirlos (HandBrake, preset "Fast 720p30").
- **Pruebas:** cada chequeo de `app:doctor` con su caso de falla (incluida la respuesta 401 simulada con `Http::fake`); `noindex` en staging.
- **Riesgos:** `Schedule::command` lanza un subproceso con `proc_open`; si está deshabilitado, se pasa a `Schedule::call`/`Schedule::job`. Por eso se comprueba aquí.
- **Usuario:** responde "Verificar en el hosting", crea el subdominio con su protección, la base y los usuarios; edita el `.env`; sube el zip y ejecuta `app:doctor`, las migraciones y `users:invite`.

### E2a — Ubicaciones, proyectos y financiación

- **Tablas:**
  - `countries`, `departments`, `municipalities`. Colombia se carga desde DIVIPOLA del DANE (datos públicos, no personales) con una migración desde un CSV en `database/data/`, para que exista en todos los entornos.
  - `projects`: `name`, `slug` (único, con al menos una letra: nunca solo números, para no chocar con las URLs antiguas `/proyectos/{id}`), `municipality_id` (nullable solo en borradores importados), `zone` (`rural`, `urban`, `tourist`), `description` (Markdown seguro: sin HTML ni enlaces `javascript:`; cada salto de línea se respeta), `reservation_amount` (COP), `down_payment_percent` (1–100), `down_payment_installments` (≥ 1; 1 = un solo pago), `balance_installments` (≥ 1), `reservation_days` (por defecto 8), `published_at` (dateTime nullable), `legacy_id` (único), `timestamps()`.
  - Cambio de decisión del 2026-12-03 (condiciones fijas): una migración nueva renombra `min_down_payment_percent`, `max_down_payment_installments` y `max_balance_installments` a los nombres de arriba y ajusta sus CHECK (las migraciones ya aplicadas no se editan).
- Montos en `unsignedBigInteger`: un lote de 3.000 millones de COP no cabe en `INT`.
- Para publicar: municipio y financiación completos (y, desde E2b-1, una foto de portada).
- **Pantallas:** proyectos (lista, crear, editar, publicar/despublicar). Admin y editor editan; el asesor consulta.
  - Formulario en secciones: "Condiciones de financiación" (separación, cuota inicial %, número de cuotas de la inicial y del saldo) y "Reglas de separación (uso interno)" con la vigencia de la separación (días que el lote queda separado). La vigencia solo la ven y la cambian los administradores (ni el editor ni el asesor), y nunca se muestra en el sitio público.
  - Vista previa del plan: un "Precio de ejemplo" que no se guarda muestra al instante la separación, cada cuota de la inicial, el saldo a financiar y cada cuota del saldo, calculados con `InstallmentPlan` (adelantada de E5b; reglas en E5b). Retirada por el cambio de decisión del 2026-12-06: el plan se calcula en la ficha de cada unidad (ver E3).
- **Pruebas:** permisos por rol; no se publica sin municipio o financiación; límites de la financiación; slug único, estable al renombrar y nunca solo numérico; la descripción no deja pasar HTML; departamento → municipio dependientes; el filtro de país se oculta con un solo país. La vigencia de la separación solo la ven y la guardan los administradores (un valor enviado por un editor se ignora); la vista previa muestra el plan correcto y no se guarda; `InstallmentPlan` con pruebas unitarias (ver E5b).
- **Riesgos:** borrar un proyecto con unidades: no se borra, se despublica.

### E2b-1 — Fotos, video y ubicación en el mapa del proyecto

- **Paquetes:** `intervention/image` 4 (MIT, con `intervention/gif`, MIT) y `leaflet` 1.9 desde npm (BSD-2-Clause, sin dependencias, sin CDN).
- **Configuración:** `config/media.php` con el disco de medios (`MEDIA_DISK`, por defecto `public`), los límites (foto 10 MB y 40 megapíxeles, 40 fotos por proyecto; video 50 MB y 15 minutos de subida) y el servidor de teselas (OpenStreetMap estándar, con su URL y atribución). El límite real es el menor entre lo configurado y lo que acepta PHP (`UploadLimit`): Livewire 4.4 envía cada archivo en una sola petición, así que `upload_max_filesize` y `post_max_size` aplican completos. Los mensajes muestran ese límite real, nunca 50 MB por supuesto.
- **Tablas:**
  - `project_media`: `project_id` (`restrict`), `path_web`, `path_thumb`, `width`, `height`, `alt`, `sort_order`, `is_cover`, `cover_project_id` `storedAs('IF(is_cover, project_id, NULL)')` con índice **único** (una sola portada por proyecto), `legacy_path`, `timestamps()`.
  - En `projects`: `video_source` (`none`, `link`, `upload`), `video_provider` y `video_external_id` (el enlace de YouTube/Vimeo se guarda como proveedor + id, nunca la URL pegada), `video_path`, `video_poster_path` (nullable: por defecto, la portada del proyecto), `legacy_video_path`, `latitude` y `longitude` `decimal(10,7)`. CHECK: fuente y proveedor válidos, un enlace con proveedor e id, un video subido con archivo, y las coordenadas las dos o ninguna, en rango.
- **Fotos** (`PhotoProcessor`, GD): se aceptan JPG, PNG y WebP según el **contenido** del archivo (no la extensión); HEIC se rechaza con un mensaje que pide convertirla a JPG. Se valida el tamaño y los megapíxeles **antes** de decodificar (quedarse sin memoria no se puede atrapar). Se guardan una versión web (1920 px de ancho) y una miniatura (480 px) en WebP; GD no escribe metadatos, así que no queda EXIF ni GPS. Las fotos del celular se enderezan antes (extensión `exif`).
- **Subida secuencial:** cada foto se sube y se procesa en su propia petición, una tras otra, con el avance visible ("3 de 10 listas"). Si una falla (formato, tamaño, memoria), las demás quedan guardadas y la pantalla dice cuál falló y por qué. El navegador rechaza antes de enviar los archivos que superan el límite real.
- **Portada:** la primera foto es la portada; se puede elegir otra; al borrar la portada, la siguiente toma su lugar. **Publicar exige al menos una foto (la portada)** (`Project::missingForPublication()`); esa regla es solo de la aplicación (un CHECK no ve otra tabla). Un proyecto publicado no puede quedarse sin fotos: hay que despublicarlo antes de borrar la última.
- **Video:** el enlace de YouTube o Vimeo es la opción recomendada (no ocupa espacio en el servidor); el `.mp4` subido es la alternativa, validado por contenido y extensión, con el límite real. Reproductor `<video preload="none">` y, para enlaces, `youtube-nocookie`/Vimeo con `dnt=1`, creados solo al hacer clic. Portada propia opcional; sin ella, la del proyecto.
- **Mapa:** Leaflet cargado solo en las páginas que lo usan (importación dinámica). Un clic marca el punto; también se pueden escribir las coordenadas. Abre en el punto del proyecto, si no en su municipio, si no en el centro de Colombia.
- **Pantallas:** en la ficha del proyecto del panel: galería ordenable (arrastrar), portada, descripción de cada foto; video (enlace o archivo, portada); mapa. Admin y editor cambian; el asesor solo ve.
- **Pruebas:** JPG, PNG y WebP aceptados con su versión web y miniatura (`Storage::fake`); GIF, HEIC y un texto llamado `.jpg` rechazados; tamaño y megapíxeles sobre el límite; la foto guardada no conserva EXIF; en un lote, una foto inválida no impide guardar las válidas; límite de fotos por proyecto; una sola portada (también en la base) y su sucesión; orden; no se publica sin portada; no se borra la última foto de un proyecto publicado; un `.mp4` falso se rechaza; video sobre el límite; sin portada propia se usa la del proyecto; solo enlaces de YouTube o Vimeo (dominios parecidos rechazados); la página no carga nada de YouTube antes del clic; coordenadas las dos o ninguna y en rango (también en la base); el asesor recibe 403 en cada acción; la regla temporal de Livewire sale de `config/media.php`.
- **Riesgos:** cuota de disco y transferencia mensual con videos subidos; `upload_max_filesize`, `post_max_size`, el límite del servidor web para el cuerpo de la petición y el tiempo de subida en conexiones lentas (por eso el enlace es lo recomendado); las teselas de OpenStreetMap exigen atribución y uso moderado (en el panel cargan al abrir la ficha; en el sitio, solo tras un clic, ver E5a). Una versión futura de Livewire con subida por partes quitaría el tope de PHP.

### E2b-2 — Perfiles de asesor y su asignación a proyectos

- **Tablas:**
  - `advisors`: `name`, `email`, `phone`, `whatsapp`, `photo_path`, `social_links` (JSON opaco: red → URL), `is_public`, `public_authorized_at` (dateTime: la última vez que se registró la autorización del asesor), `sort_order`, `user_id` (único, nullable: la cuenta del panel), `legacy_id`. CHECK: público solo con autorización registrada; teléfono y WhatsApp en formato `+57`.
  - `advisor_project`: qué asesores atienden cada proyecto (al borrar un perfil se borran sus asignaciones; los proyectos nunca se borran).
- **Teléfonos** (`ColombianPhone`), guardados como `+57` y diez dígitos: el teléfono acepta celular (3…) o fijo (60 y el dígito de la región); WhatsApp, solo celular. Se escriben con o sin `+57`, espacios, guiones o paréntesis.
- **Redes sociales:** Facebook, Instagram, TikTok, LinkedIn, YouTube y X; cada enlace debe ser `https` y apuntar a un perfil de esa misma red.
- **Datos personales (Ley 1581):** teléfono, WhatsApp, correo y redes de un asesor solo aparecen en el sitio público si `is_public` es verdadero. Para marcarlo hay que confirmar la casilla "El asesor autorizó publicar sus datos de contacto en el sitio"; al pasar a público se guarda la fecha en `public_authorized_at`. Al desmarcar `is_public` se conserva la fecha de la última autorización.
- **`Advisor::forPublicSite()`** es el único acceso del sitio público (E5a) a los asesores: entrega solo los públicos, solo sus columnas públicas (nunca la cuenta del panel, el id de importación ni el registro de autorización) y, con un proyecto, solo los que lo atienden.
- **Permisos:** admin y editor crean y editan perfiles y los asignan a proyectos; el asesor solo consulta (Policy). Eliminar un perfil (borra para siempre sus datos y su foto) es solo del administrador.
- **Foto del asesor** con el mismo `PhotoProcessor` de E2b-1: cuadrada (480 px, sin agrandar), WebP, sin EXIF, nombre aleatorio, una por petición. Se agrega después de guardar el perfil.
- **Pantallas:** asesores (lista con búsqueda y formulario) y "Elegir asesores" en la ficha del proyecto.
- **Pruebas:** permisos por rol (incluida la autorización de cada acción); teléfonos válidos e inválidos (fijo para WhatsApp rechazado); enlaces de redes ajenos rechazados; no se marca público sin la casilla y se registra la fecha; al desmarcar se conserva la fecha; `forPublicSite()` no entrega un asesor no público ni sus datos de contacto; foto cuadrada WebP sin metadatos; eliminar borra foto y asignaciones; CHECK de la base.
- **Riesgos:** cuando existan separaciones (E4a), borrar un asesor que tiene separaciones no puede dejarlas huérfanas: E4a decide entre impedir el borrado o anonimizar el perfil.

### E3 — Unidades, precio por m², historiales y carga masiva

Incluye el cambio de decisión del 2026-12-06 (precio por m², ver "Decisiones del dueño del producto").

- **Proyecto:** columna `reference_price_per_m2` (COP, `unsignedBigInteger` nullable, CHECK > 0). En el formulario, la sección "Reglas de separación (uso interno)" pasa a ser "Reglas internas (solo administrador)", con la vigencia de la separación y el valor del m² de referencia; la habilidad `ProjectPolicy::manageReservationRules` pasa a llamarse `manageInternalRules`. Un valor enviado por un editor se ignora. Con el segundo cambio del 2026-12-06, el valor de referencia pasa a "Precio y condiciones de venta" y lo ven todos los roles; "Reglas internas" queda solo con la vigencia.
- **Plan de pagos en la ficha de la unidad** (cambio del 2026-12-06): separación, cada cuota de la inicial (y la última si difiere), saldo a financiar, cada cuota del saldo (y la última si difiere) y total de meses, con `Project::installmentPlanFor($precio)`. Lo ven todos los roles; aviso si el proyecto no tiene condiciones completas; nada para una unidad vendida.
- **Tabla `units`:** `project_id`, `code` (único por proyecto, sin distinguir mayúsculas), `type` (`lot`, `house`, `apartment`), `area_m2` `decimal(12,2)`, `price_per_m2` (COP), `price_per_m2_is_custom` (el administrador escribió un valor distinto de la referencia), `price` (COP, `unsignedBigInteger`), `status` (`available`, `blocked`, `sold`), `description`, `timestamps()`. "Separada" se calcula (E4a). CHECK `units_price_is_computed`: `price > 0 AND price = ROUND(area_m2 * price_per_m2, -3)` (en MariaDB, DECIMAL × BIGINT es exacto y `ROUND(…, -3)` redondea la mitad hacia arriba, igual que `App\Support\UnitPrice`).
- **Las unidades nunca se borran** (como los proyectos; las claves foráneas de los historiales usan `restrict`). Una unidad creada por error se bloquea con su nota ("Creada por error").
- **Historiales de solo inserción**, protegidos con triggers `BEFORE UPDATE` y `BEFORE DELETE … SIGNAL SQLSTATE '45000'` (ayudante `App\Support\AppendOnlyTable`, que E4a reutiliza para `reservation_events`; el `down()` los elimina). Todos con `user_id`, `note` obligatoria y `occurred_at` (dateTime):
  - `unit_events` (estados): `from_status` (NULL en la creación), `to_status`, `reservation_id` (nullable: la venta que viene de una separación, E4b; su clave foránea llega con E4a).
  - `unit_price_changes` (precio): `source` (`created`, `csv_import`, `edit`, `reference_update`), área, valor del m², precio y marca de personalizado antes y después (los "antes" son NULL solo en la creación; un CHECK lo exige).
  - `unit_corrections` (código y tipo): `field` (`code` o `type`), `old_value`, `new_value`.
- **Por qué historiales separados y no uno común:** registran cosas distintas con columnas obligatorias distintas. Una tabla común obligaría a columnas nullable y la base dejaría de garantizar que cada fila esté completa. Lo compartido, los triggers, va en el ayudante.
- **Correcciones (solo admin, unidad no vendida):** código, tipo, área y valor del m², con nota obligatoria. Código y tipo van a `unit_corrections`; área y valor del m² (que cambian el precio) a `unit_price_changes` con `source = edit`. Escribir un valor distinto de la referencia marca la unidad como personalizada.
- **"Volver al valor de referencia"** (solo admin, unidad no vendida y proyecto con valor de referencia): quita la marca de personalizado, recalcula el precio y lo registra en `unit_price_changes` (`source = edit`) con su nota.
- **"Aplicar el nuevo valor a las unidades disponibles"** (solo admin, desde el proyecto): vista previa con cuántas unidades cambian, la suma de precios antes y después y una muestra; al confirmar, en una transacción (proyecto y luego unidades por id, con `FOR UPDATE`), cambia las unidades disponibles que siguen la referencia (no personalizadas, no bloqueadas ni vendidas) y registra cada una con `source = reference_update`. Si la referencia cambió entre la vista previa y la confirmación, no aplica nada. La nota del historial ("Se aplicó el nuevo valor general del m²") no lleva el valor de referencia, y la marca de personalizado solo la ve el administrador: el historial y la lista los ven todos los roles.
- **Cambios de estado** (solo admin), como acciones aparte y nunca desde el campo del formulario: bloquear, desbloquear y **venta directa** (`available` → `sold`). Cada uno pide una nota y, en una sola transacción, bloquea la unidad (`FOR UPDATE NOWAIT`, error 1205 → "Otra persona está modificando esta unidad…"), comprueba el estado que vio la persona, actualiza y registra su evento. No se puede bloquear ni vender directamente una unidad con una separación vigente: primero se libera, o se convierte en venta (E4a/E4b agregan esa condición).
- **Creación:** crear una unidad (formulario o CSV) registra su estado inicial (`from_status` NULL) y su primer precio, con la nota "Creada desde el panel" o "Carga masiva CSV".
- Solo el admin crea unidades y cambia área, valor del m², precio y estado; el editor solo edita la descripción; el asesor consulta.
- **Carga masiva desde CSV (solo admin):**
  - Plantilla descargable (UTF-8 con BOM, `;`, filas de ejemplo inventadas y filas de comentario con `#` que explican cada columna).
  - Columnas: `code`, `type`, `area_m2` (obligatorias); `price_per_m2` (opcional: vacío = el valor de referencia; error si tampoco hay referencia), `status` (opcional: `disponible`/`available` o `bloqueado`/`blocked`), `description`. **No hay columna de precio**: la vista previa muestra el precio calculado de cada fila. El tipo acepta `lote`, `casa`, `apartamento` (o los valores en inglés), sin distinguir mayúsculas.
  - Formatos: área con coma decimal y sin separador de miles (`212,35`; también `212.35`); valor del m² en pesos enteros, con o sin puntos de miles (`350.000` o `350000`).
  - Acepta UTF-8 con o sin BOM y, si el archivo no es UTF-8 válido, lo lee como Windows-1252 ("CSV (delimitado por comas)" de Excel en Windows). Separador `;` o `,` según el encabezado; celdas entre comillas con el otro separador o con saltos de línea. Máximo 1 MB y 1.000 unidades por archivo.
  - Vista previa paginada con los errores por fila (número de fila como lo muestra la hoja) y, **antes de confirmar, el total de unidades a crear y la suma de sus precios**. Detecta códigos repetidos dentro del archivo y contra las unidades existentes.
  - El componente solo guarda el archivo temporal: no guarda las filas en propiedades públicas. Al confirmar, el archivo se vuelve a leer y validar, y se guarda todo o nada (una transacción).
- **Pantallas:** desde el proyecto, resumen de unidades por estado; unidades del proyecto (lista con filtros por estado y tipo y búsqueda por código), crear, editar, ficha con su historial (estados, precios y correcciones), cargar CSV.
- **Pruebas:** `UnitPrice` (212,35 × 350.000 = 74.323.000; casos de exactamente 500; áreas mínima y máxima; precio que redondea a 0); el CHECK de la base redondea igual que la aplicación; CHECK con el nombre de cada restricción; código único por proyecto sin distinguir mayúsculas; con el usuario de la aplicación, `UPDATE` y `DELETE` sobre los tres historiales fallan con el mensaje del trigger; permisos por rol (el editor solo la descripción, el asesor nada; el valor de referencia solo el admin); crear con la referencia o con un valor personalizado; cambiar la referencia no cambia las unidades; corregir el área recalcula y registra; código y tipo van a `unit_corrections`; una unidad vendida no cambia; "Volver al valor de referencia"; la acción masiva cambia solo las disponibles que siguen la referencia; estados con nota, sin nota no hay cambio, un estado que ya no corresponde falla sin evento, mapeo del 1205; CSV válido crea todo y registra sus historiales; un error en una fila no crea nada; `;` con coma decimal, `,` con comillas, BOM, Windows-1252, comentarios; columnas faltantes o desconocidas; códigos repetidos; sin valor y sin referencia; 1.000 filas se aceptan y 1.001 no; la confirmación vuelve a leer el archivo; solo datos inventados.
- **Riesgos:** cambiar el precio con una separación vigente: la separación guarda el precio acordado (E4a). Excel quita los ceros a la izquierda de los códigos si la columna no es de texto (la plantilla lo advierte).

### E2c — Amenidades: catálogo y amenidades por proyecto

Agregado el 2026-12-06 (decisión del dueño del producto, ver "Decisiones del dueño del producto").

- **Tabla `amenities`:** `name` (`string(60)`, único sin distinguir mayúsculas), `icon` (`string(40)`, un caso de `App\Enums\AmenityIcon`), `sort_order`, `is_active` (por defecto verdadero), `timestamps()`. CHECK `amenities_name_present` y `amenities_icon_present` (no vacíos).
- **Tabla `amenity_project`:** `id`, `project_id` y `amenity_id` (claves foráneas `restrict`: un proyecto nunca se borra y una amenidad en uso tampoco), `status` (`ready`, `under_construction`, `planned`; CHECK `amenity_project_status_valid`), `sort_order` (orden dentro del proyecto), `timestamps()`. Único (`project_id`, `amenity_id`); índice (`amenity_id`, `status`) para el filtro de E5a.
- **Catálogo inicial** (migración de datos, sin datos reales): Piscina, Zona BBQ, Parque infantil, Gimnasio, Admite mascotas, Zonas verdes, Lago de pesca, Cancha, Salón social, Cerca al mar, Vías internas, Agua potable, Energía eléctrica, Portería / vigilancia y Senderos, en ese orden. Su `down()` solo quita las que ningún proyecto usa.
- **Íconos:** `AmenityIcon` es la lista curada (22 íconos de Lucide, ISC, con su texto de licencia en `resources/views/flux/icon/LICENSE-lucide.txt`), importados con `php artisan flux:icon` a `resources/views/flux/icon/`. Un ícono de la aplicación con el nombre de uno de Heroicons reemplaza al de Flux en todo el panel: por eso no se usan `shield-check`, `sun` ni `wifi` (se usan `shield-user`, `sun-medium` y `wifi-high`), y una prueba lo vigila.
- **Pantallas:**
  - "Amenidades" (`/panel/amenidades`, menú Administración, solo administrador): lista en su orden (arrastrar para reordenar) con ícono, número de proyectos que la usan y "Activa"/"Inactiva"; crear y editar (nombre e ícono elegido de la cuadrícula), desactivar o activar, y eliminar solo si ningún proyecto la usa (si la usan, el mensaje pide desactivarla).
  - Ficha del proyecto: sección "Amenidades" con ícono, nombre y estado ("Lista", "En obra", "Proyectada (aún no construida)"), visible para todos los roles. "Elegir amenidades" (administrador y editor): agregar de las activas, quitar, ordenar arrastrando y elegir el estado de cada una; se guarda todo junto.
- **Amenidades en el formulario del proyecto** (ajuste del 2026-12-07, commit `feat(projects): choose amenities in the project form`, sin migraciones):
  - Crear y editar un proyecto tienen la sección "Amenidades": el catálogo activo (ícono y nombre) para marcar, y cada marcada con su estado (Lista, En obra, Proyectada). Una inactiva que el proyecto ya tiene se sigue mostrando marcada.
  - Se guardan en la misma transacción que el proyecto, con `SetProjectAmenities`: si las amenidades no pasan la validación, tampoco se guarda el proyecto. Las que el proyecto ya tenía conservan su orden y las nuevas van al final, en el orden del catálogo; el orden se ajusta en la ficha ("Elegir amenidades", que se mantiene).
  - "¿No está en la lista? Agregar amenidad" (solo el administrador, `AmenityPolicy::create`; el editor ve "¿Falta una amenidad? Pídale al administrador que la agregue." y recibe 403 en la acción): nombre e ícono de la lista curada; la agrega al catálogo y la deja marcada (`App\Actions\Amenities\FindOrCreateAmenity`). Si ya existe una con ese nombre, sin distinguir mayúsculas ni tildes (colación `utf8mb4_unicode_ci`), no la duplica: la marca, conserva su ícono y, si estaba inactiva, la activa de nuevo. La amenidad queda en el catálogo aunque luego no se guarde el proyecto.
- **Reglas:** cada acción de Livewire autoriza por su cuenta (`AmenityPolicy` para el catálogo, `ProjectPolicy::update` para el proyecto). Al guardar las de un proyecto (en una transacción, con el proyecto bloqueado) no se puede agregar una amenidad inactiva; una que el proyecto ya tenía se conserva aunque se haya desactivado. Eliminar una amenidad bloquea su fila y cuenta sus proyectos dentro de la transacción; la clave foránea `restrict` es la última barrera. Reordenar el catálogo bloquea todas sus filas y renumera desde 1.
- **Pruebas:** catálogo inicial (15, íconos válidos, activas); cada caso de `AmenityIcon` tiene su archivo y ninguno choca con Heroicons; nombre único sin distinguir mayúsculas; CHECK con el nombre de cada restricción; una amenidad repetida en un proyecto; la clave foránea impide borrar una en uso; acceso a la página y al menú por rol; cada acción del catálogo rechaza al editor y al asesor; crear, editar, campos inválidos, reordenar, eliminar sin uso, rechazar con uso, desactivar y activar; administrador y editor eligen, ordenan y cambian estados; todos los roles las ven en orden con su estado; el asesor recibe 403; estado inválido, repetida o inexistente; solo se ofrecen las activas, una inactiva ya asignada se conserva y agregar una retirada da error; los demás proyectos no cambian.
- **Riesgos:** un ícono nuevo exige agregarlo a `AmenityIcon` e importarlo (red) antes de usarlo. Renombrar una amenidad cambia el texto en todos sus proyectos (es lo esperado).

### E4a — Separaciones: núcleo atómico, historial y concurrencia

Decisiones del dueño del producto (2026-12-07): la ubicación del lote va en el código (por ejemplo M3-L12), sin campos de etapa ni manzana (el plano interactivo es de la Fase 2); la separación guarda una copia de las condiciones; un perfil de asesor con separaciones no se borra; los datos del cliente solo los ven el asesor dueño y el administrador. Una separación existe cuando se recibe el pago. Separar no exige proyecto publicado: basta con condiciones de venta completas (ventas de prelanzamiento).

- **Tablas:**
  - `reservations`: `unit_id`, `user_id` (asesor dueño; las cuentas no se borran, se desactivan), `client_name`, `client_document_type` (`cc`, `ce`, `nit`, `passport`, `ppt`), `client_document_number`, `client_phone` (`ColombianPhone`), `client_email` (opcional), `client_consent_at` (obligatoria), copia de las condiciones (`agreed_price`, `reservation_amount`, `down_payment_percent`, `down_payment_installments`, `balance_installments`), `amount_received` (obligatorio, > 0), `received_on` (date, obligatoria, no posterior a la fecha de Bogotá de `reserved_at`), `reserved_at`, `expires_at` (dateTime, UTC), `status` (`active`, `released`, `expired`, `converted`), `active_unit_id` `storedAs("IF(status = 'active', unit_id, NULL)")` con índice **único**, `timestamps()`. CHECK con nombre para estado, tipo de documento, datos del cliente no vacíos, precio > 0 y separación < precio (la precondición de `InstallmentPlan`), rangos de las condiciones (los del proyecto), `amount_received > 0`, `received_on <= DATE(reserved_at - INTERVAL 5 HOUR)` (Bogotá no tiene horario de verano) y `expires_at > reserved_at`.
  - `reservation_events` (historial de solo inserción): `reservation_id`, `unit_id`, `event` (`created`, `expired`, `released`, `extended`, `converted`, `terms_changed`; E4a escribe los de creación, vencimiento y cambio de condiciones), `user_id` (NULL solo en `expired`: lo hizo el sistema), `note` obligatoria, `occurred_at`.
  - `reservation_term_changes` (historial de solo inserción): cada cambio de condiciones negociadas, con los cinco valores antes y después (todos obligatorios), `user_id`, `note` y `occurred_at`. Tabla propia, como los historiales de E3, para que cada columna sea obligatoria.
  - Los dos historiales con triggers `BEFORE UPDATE` y `BEFORE DELETE … SIGNAL SQLSTATE '45000'` (`AppendOnlyTable`) y claves foráneas `restrict`.
- **Separar** (`App\Actions\Reservations\ReserveUnit`; una transacción corta, sin correos dentro):
  1. `SET SESSION innodb_lock_wait_timeout = 3` (producción tiene 50 s; red de seguridad).
  2. `SELECT … FROM units WHERE id = ? FOR UPDATE NOWAIT`.
  3. La unidad debe estar `available` (no `blocked` ni `sold`) y su proyecto tener condiciones de venta completas, con la separación menor que el precio de la unidad.
  4. Si hay una separación `active` ya vencida (lectura normal, hecha con la unidad ya bloqueada: ver la regla de lectura abajo), un `UPDATE` condicional por su id la pasa a `expired` con su evento del sistema.
  5. Inserta la separación con la copia (precio actual de la unidad y condiciones actuales del proyecto) y el evento `created`.
- **Dueño:** el asesor separa a su nombre; el administrador, a su nombre o al de un asesor activo (`ReservationPolicy::reserveForAnother`). El evento `created` guarda quién la registró ("Separación registrada a nombre de …"). El asesor elegido se busca dentro de la transacción, después de bloquear la unidad (ninguna lectura normal antes del bloqueo).
- **Condiciones negociadas** (`ChangeReservationTerms`): solo el administrador, con nota obligatoria, solo en una separación vigente y cambiando al menos una condición; mismos rangos y separación < precio acordado. Guarda la fila en `reservation_term_changes` y el evento `terms_changed`. El proyecto y la unidad no cambian. El plan de pagos de una separación es `Reservation::installmentPlan()` (`InstallmentPlan` sobre la copia).
- **Datos del cliente (Ley 1581):** solo los ven el asesor dueño y el administrador (`ReservationPolicy::viewClientData`; la pantalla es de E4b). Las columnas del cliente están en `$hidden` del modelo.
- **Asesores con separaciones:** un perfil cuya cuenta tiene separaciones (en cualquier estado) no se borra: la aplicación lo explica y sugiere volverlo privado. Tampoco se desvincula ni se cambia su cuenta (de lo contrario se podría borrar después). Al borrar o desvincular, la comprobación se hace dentro de la transacción y con la fila de la cuenta bloqueada (`DeleteAdvisor::accountHasReservations`): una separación nueva revisa su clave foránea contra esa fila, así que no puede colarse entre la comprobación y el cambio.
- **Unidades con separación vigente (pendientes de E3, hechos):** "Aplicar el nuevo valor a las unidades disponibles" las excluye en la vista previa y al aplicar; bloquear y vender directamente las rechazan ("libérela o conviértala en venta"). En ambas, y en `ReserveUnit` y `ChangeReservationTerms`, rige la misma regla de lectura: toda escritura de separaciones bloquea antes su unidad, y la consulta de separaciones es una lectura normal hecha después de bloquear las unidades, sin lecturas normales antes en esa transacción. En REPEATABLE READ la instantánea se toma en la primera lectura normal, así que, hecha con la unidad ya bloqueada, ve toda separación confirmada de esa unidad. No es una lectura bloqueante a propósito: por el índice de `unit_id` tomaría bloqueos de hueco, y dos asesores que separan unidades vecinas al mismo tiempo se interbloquearían (lo prueba `tests/Concurrency/`). Siempre unidad primero y separación después. El resumen de unidades del proyecto y de la lista (`Project::unitCounts()`) cuenta las separadas aparte, no como disponibles, y la lista tiene el filtro "Separada". Corregir el área o el valor del m² de una unidad separada sigue permitido: la separación conserva su precio acordado. `unit_events.reservation_id` tiene su clave foránea (`restrict`).
- **Fecha límite:** `expires_at` = final del día (23:59:59 en hora de Bogotá) del día de Bogotá de `reserved_at` más `reservation_days`, guardado en UTC (`App\Support\ReservationDeadline`).
- **Mapeo de errores a mensajes:**
  - **1205** (NOWAIT o espera agotada) y **1213** (interbloqueo) → "Otro asesor está separando esta unidad en este momento. Intente de nuevo en unos segundos." Sin reintento. El error se traduce dentro de la transacción: si la acción corre anidada, Laravel convierte esos errores en `DeadlockException` al salir.
  - **1062** (índice único) → "Esta unidad ya está separada."
  - Unidad bloqueada o vendida, proyecto sin condiciones completas → mensaje propio.
- **Vigencia:** scope `Reservation::current()` (`status = 'active'` y `expires_at > now()`), `Unit::currentReservation()` e `isReserved()`. El panel lee la disponibilidad solo desde ahí: una separación vencida se trata como vencida aunque el cron no haya corrido. La ficha y la lista de unidades muestran "Separada" (la ficha, "Separada hasta el …") a todos los roles, sin datos del cliente; la ficha no ofrece bloquear ni vender una unidad separada.
- **Permisos (`ReservationPolicy`):** separar, ver y listar: asesor y administrador (el editor no); separar a nombre de otro y cambiar condiciones: solo el administrador; datos del cliente: el dueño y el administrador.
- **Pruebas:**
  - separar guarda la copia, el evento y los datos del cliente normalizados; correo opcional; el administrador separa a nombre de un asesor activo (no de un editor, otro administrador ni un asesor desactivado); el asesor no separa a nombre de otro y el editor no separa;
  - segunda separación rechazada; unidad bloqueada o vendida rechazada; proyecto en borrador con condiciones completas sí, sin ellas no; separación no menor que el precio;
  - una separación vencida pero aún `active` no bloquea, y separar encima la cierra con su evento del sistema;
  - cambiar el precio de la unidad o las condiciones del proyecto no altera lo pactado y el plan se calcula sobre la copia;
  - la fecha límite cae al final del día en Bogotá (incluido un caso cerca de la medianoche UTC); el pago no puede ser posterior al día de la separación en Bogotá;
  - validación de cada dato del cliente y del pago; las columnas del cliente no salen al serializar;
  - condiciones negociadas: solo el administrador (ni el asesor dueño), nota y cambio obligatorios, rangos, solo separaciones vigentes, historial con antes y después;
  - `ReservationPolicy` por rol y por dueño;
  - base de datos: CHECK con el nombre de cada restricción (incluido el día del pago comparado en Bogotá), una sola separación activa por unidad, historiales de solo inserción con el mensaje del trigger, nota obligatoria, evento del sistema solo para `expired`, claves foráneas `restrict` (incluida `unit_events.reservation_id`);
  - unidades separadas: no se bloquean ni se venden directamente (sí cuando la separación ya venció), quedan fuera de la acción masiva (también si la separación llega entre la vista previa y la confirmación) y todos los roles ven "Separada" sin el cliente;
  - asesor con separaciones: no se borra ni se desvincula; sin separaciones, sí; la cuenta se bloquea antes de buscar sus separaciones;
  - mapeo del 1205 y del 1213 (con los mensajes reales de MariaDB inyectados en la consulta, también con la acción anidada en otra transacción) y del 1062 (real);
  - **concurrencia con dos conexiones reales** (`tests/Concurrency/`, suite propia en `phpunit.xml`, que el CI y el hook corren con `php artisan test`; caso base `Tests\ConcurrencyTestCase`, sin `DatabaseTransactions` y con la misma protección de base `_test`): la conexión A bloquea la unidad; `ReserveUnit` en la conexión B falla en menos de 2 s con el mensaje de "otro asesor" (1205 real de MariaDB) y sin escribir nada. Los datos creados (proyecto "Concurrencia de prueba", su unidad y una cuenta) se borran en un `finally`, también al empezar.
- **Riesgos:** `DEFINER` de los triggers al restaurar copias (E8b); un 1205 no se reintenta (se informa); la suite de concurrencia confirma datos de verdad en la base de pruebas, aunque siempre los limpia; los datos personales van en columnas sin cifrar (cifrar impediría buscar por documento): los protegen los permisos, `$hidden` y las copias del hosting.

### E4b — Separaciones: panel y vencimientos

Decisiones del dueño del producto (2026-12-07): prórrogas de máximo 8 días cada una y máximo 2 por separación, en `config/reservations.php`; un asesor no abre el detalle de una separación ajena (403), solo ve la disponibilidad en la lista y en la ficha de la unidad; un valor recibido menor que el valor de la separación del proyecto solo muestra un aviso, sin rechazarlo.

- **Tabla nueva:** `reservation_extensions` (historial de solo inserción con triggers): `reservation_id`, `user_id`, `days`, `expires_before`, `expires_after` (UTC), `note`, `occurred_at`. CHECK: `days` entre 1 y 31 (tope duro; el de 8 es de la aplicación), `expires_after > expires_before` y nota no vacía. El número de filas es el número de prórrogas.
- **Acciones** (cada una autoriza por su cuenta, nota obligatoria con `App\Support\HistoryNote`, solo sobre una separación vigente, el cambio y sus eventos en la misma transacción). `LockCurrentReservation` bloquea primero la unidad (`LockUnit`, NOWAIT) y después la fila de la separación (lectura bloqueante por clave primaria, sin bloqueos de hueco), y comprueba que siga vigente ("Esta separación ya no está vigente: está …"):
  - **liberar** (`ReleaseReservation`): el asesor dueño o el administrador; la unidad vuelve a quedar disponible. La devolución del dinero no la registra el sistema: la nota la explica;
  - **prorrogar** (`ExtendReservation`): solo el administrador; la nueva fecha límite es el final del día en Bogotá de la fecha límite actual más los días; los topes salen de `config/reservations.php`; guarda la fila en `reservation_extensions` y el evento `extended`;
  - **convertir en venta** (`ConvertReservation`): solo el administrador; la separación pasa a `converted` con su evento y la unidad a `sold` con su evento en `unit_events` (`reservation_id` de la separación). La nota de la persona va solo al historial de la separación; el de la unidad, que ven todos los roles, dice "Vendida por la separación #N" (una nota libre puede mencionar al cliente). El precio de venta es el `agreed_price`; el precio de la unidad no cambia;
  - **cambiar condiciones**: la acción de E4a, ahora con su formulario en el detalle; usa también `LockCurrentReservation` y `HistoryNote`.
- **`reservations:expire`** (`ExpireOverdueReservations`): busca las separaciones `active` con `expires_at <= now()` y, por cada una, en su propia transacción: bloquea la unidad (NOWAIT; si está ocupada, la omite y la toma el siguiente barrido), `UPDATE` condicional por id y el evento `expired` sin usuario solo si la fila cambió. Idempotente. (Cambio respecto al plan, que decía un solo `UPDATE` masivo: por fila, para saber qué filas cambiaron y respetar "unidad primero".) Programado en `routes/console.php`: `->dailyAt('00:05')->timezone('America/Bogota')` y un barrido `->hourly()`, ambos con `withoutOverlapping()` (caché `database`).
- **Regla de transacción (pendiente de E4a):** las pantallas llaman a `ReserveUnit` y a las acciones directamente, nunca dentro de una transacción propia; lo que la pantalla lee antes va en modo de confirmación automática y no deja una instantánea abierta. Lo prueban, para separar, liberar, prorrogar, convertir y cambiar condiciones, pruebas que registran cada consulta con su nivel de transacción: el bloqueo de la unidad corre exactamente un nivel por encima del de la prueba y ninguna lectura normal lo precede dentro de ese nivel.
- **Pantallas:**
  - **Separaciones** (`/panel/separaciones`, menú para asesor y administrador): unidad, proyecto, asesor, cliente (solo en las propias; el administrador, todas), fecha de separación, fecha límite con "Vence hoy", "Vence mañana" o "Quedan N días" (días de calendario en Bogotá) y estado. La consulta lee solo esas columnas, y el nombre del cliente solo donde se puede ver (el asesor, en las suyas; para las ajenas llega vacío desde la base). Filtros: estado (vigente, vencida, liberada, convertida), asesor (el administrador, cualquiera; el asesor, "Mías") y proyecto. 25 por página.
  - **Detalle** (`/panel/separaciones/{id}`, solo dueño y administrador): unidad, asesor, fechas, pago (la fecha del pago es una fecha de calendario y se muestra tal cual, con `Format::calendarDate`, sin convertir de zona), datos del cliente, condiciones pactadas con su plan (componente `x-installment-plan`, el mismo de la ficha de la unidad) e historial (eventos, con el antes y después de cada cambio de condiciones y de cada prórroga). Acciones en ventanas con nota; la de prorrogar muestra la nueva fecha límite antes de confirmar.
  - **Separar** (`/panel/unidades/{id}/separar`, botón "Separar" en la ficha de una unidad disponible, sin separación vigente y con condiciones completas): asesor (solo el administrador lo elige), datos del cliente, casilla de autorización (Ley 1581), valor recibido y fecha del pago (hoy en Bogotá por defecto, sin fechas futuras). Antes de confirmar muestra el plan que quedará pactado (`InstallmentPlan` sobre `ReserveUnit::termsFor()`, lo mismo que se copiará) y la fecha límite. El formulario envía las condiciones que mostró y `ReserveUnit`, con la unidad bloqueada, rechaza si cambiaron ("El precio o las condiciones cambiaron: revise el plan y confirme de nuevo") y la página muestra el plan nuevo. Si la unidad no se puede separar, la página lo explica en lugar del formulario. Al terminar va al detalle.
  - **Ficha de la unidad:** "Ver separación" solo para el dueño y el administrador.
- **Qué ve cada rol:**

  | | Administrador | Asesor dueño | Otro asesor | Editor |
  |---|---|---|---|---|
  | Lista | Todas, con cliente | Todas; cliente solo en las suyas | Todas, sin cliente | 403 |
  | Detalle | Sí | Sí | 403 | 403 |
  | Liberar | Cualquiera | Las suyas | No | No |
  | Prorrogar, convertir, cambiar condiciones | Sí | No | No | No |
  | Separar | A su nombre o de un asesor activo | A su nombre | A su nombre | No |

- **Separación vencida que el cron no ha procesado:** se muestra como "Vencida" (`Reservation::displayStatus()`, filtro con el scope `pastDeadline()`), sin acciones; la unidad aparece disponible y se puede separar (`ReserveUnit` la vence primero). El cron después solo cambia el estado guardado.
- **Pruebas:** permisos por rol y por dueño en cada pantalla y acción; un asesor no ve el cliente ajeno; liberar, prorrogar y convertir solo en una vigente (vencida sin procesar, liberada, expirada y convertida rechazadas), nota obligatoria; convertir guarda los dos eventos y, si falla el de la unidad, no queda nada; prórroga al final del día en Bogotá (también cerca de la medianoche UTC), topes de días y de prórrogas, y `config/reservations.php`; el comando vence solo lo vencido, es idempotente y vence en el instante de la fecha límite, no antes; la programación (00:05 en Bogotá, cada hora, sin solaparse); el formulario (plan y fecha límite, autorización obligatoria, aviso sin rechazo, condiciones cambiadas, asesor elegido solo por el administrador, unidad que no se puede separar); la regla de transacción; base de datos de `reservation_extensions`; concurrencia: el comando omite una unidad bloqueada por otra conexión y la vence en la siguiente corrida.
- **Riesgos:** si el cron no corre, la disponibilidad sigue siendo correcta (todo con `current()`) y solo se atrasa el estado guardado; un hosting sin `proc_open` obliga a `Schedule::call` (E8a lo comprueba); un 1205 no se reintenta.

### E5a — Sitio público: catálogo y fichas

- `/proyectos`: componente Livewire con filtros en la URL (`#[Url]`) y paginación. Lista proyectos con "N disponibles desde $X".
- Filtros: país (solo con más de un país), departamento, municipio, zona, tipo de unidad, rango de precio y amenidad (E2c).
- **Amenidades** (E2c): la ficha muestra cada amenidad del proyecto en su orden, con su ícono y su estado; "Proyectada (aún no construida)" va con texto visible, no solo con el ícono o un color. El filtro por amenidad ofrece el catálogo activo y cuenta solo las amenidades listas o en obra (`AmenityStatus::countsForFilter()`), no las proyectadas. Una amenidad desactivada se sigue mostrando en los proyectos que la tienen y cuenta en el filtro si está lista o en obra.
- `/proyectos/{slug}`: galería, video, mapa, unidades con su estado y asesores. Ficha de unidad. Vendidas y bloqueadas con su insignia y sin precio.
- Solo proyectos publicados; uno sin publicar da 404.
- **Reglas internas fuera del sitio:** `reservation_days` del proyecto y `price_per_m2_is_custom` de las unidades nunca llegan al sitio público: las consultas públicas eligen sus columnas (`Project::forPublicSite()` con `Project::PUBLIC_COLUMNS`, como `Advisor::forPublicSite()`).
- **Valor del m² en el sitio** (decisión del 2026-12-07): la ficha del proyecto muestra "Valor del m²" (`reference_price_per_m2`) y la ficha de cada unidad, su `price_per_m2`. La marca "personalizado" sigue siendo interna.
- **Dividido en dos commits** (decisión del 2026-12-07):
  - **E5a-1** `feat(site): add brand, public layout and project catalog`: marca (colores y fuentes en el código, fuentes propias con `@fontsource` compiladas por Vite, nunca Google Fonts ni Bunny; logo neutro con el nombre de la app mientras el logo y el nombre comercial no se carguen desde el panel en E5b), panel claro por defecto (cada usuario elige el modo en "Apariencia"; en oscuro, el acento es un azul claro derivado del azul principal con contraste AA), layout público y catálogo en `/` (9 por página, con la portada) y `/proyectos` (12). "Disponible" = `Unit::forSale()`: estado disponible y sin separación vigente. "Desde $ X" = el menor precio de esas unidades; sin ninguna, "Sin unidades disponibles". Los filtros de tipo y "precio hasta" miran solo esas unidades, y con un tipo elegido el conteo y el "Desde" son de ese tipo. Departamentos y municipios: solo los que tienen proyectos publicados. Índices de `add_public_catalog_indexes`.
  - **E5a-2** `feat(site): add public project and unit pages`: ficha del proyecto (`/proyectos/{slug}`, ruta `site.project`) y ficha de unidad (`/proyectos/{slug}/unidades/{id}`, ruta `site.unit`; con el plan en tres pasos, solo para disponibles, y "Separar por WhatsApp" con el primer asesor del proyecto que tenga WhatsApp), orden de asesores y `Referrer-Policy`. Espacio para el formulario de E6 ("Quiero que me contacten") en ambas fichas. El estado público de una unidad es `App\Enums\PublicUnitStatus` (Disponible, Separado, Vendido, No disponible; precio solo en las dos primeras) y las unidades se leen con `Unit::forPublicSite()` (solo `Unit::PUBLIC_COLUMNS`, sin la marca "personalizado"); los agregados (conteo, menor precio, lista de tipos) leen solo columnas públicas. La tabla vuelve a comprobar en cada petición que el proyecto siga publicado. La tabla de unidades de la ficha es un componente Livewire (`site.project-units`) con filtros de estado y tipo en la URL (`estado`, `tipo`) y 50 por página.
- **Botón general "Escríbanos por WhatsApp":** no aparece mientras no haya número general (lo activa E5b). En las fichas, WhatsApp funciona desde E5a con los asesores del proyecto.
- **Orden de los asesores:** se respeta el orden elegido en cada proyecto (`advisor_project.sort_order`, migración `add_sort_order_to_advisor_project`), no el orden general de los perfiles. Se ordena en "Elegir asesores" (E2b-2), arrastrando, y `SetProjectAdvisors` guarda las posiciones; `Advisor::forPublicSite($project)` y `Project::advisors()` siguen ese orden.
- Índices compuestos para los filtros y carga anticipada (sin N+1).
- **Pruebas:** cada filtro (el de amenidad no encuentra un proyecto que solo la tiene proyectada); sin publicar no aparece y da 404; una unidad con separación vencida (sin cron) aparece disponible; vendidas y bloqueadas no muestran precio ni cuentan como disponibles; los textos escapan HTML; número de consultas del catálogo acotado.
- **Mapa y video por enlace solo tras un clic:** la ficha no pide nada a OpenStreetMap, YouTube ni Vimeo hasta que el visitante hace clic ("Ver mapa", "Reproducir"). Cabecera `Referrer-Policy: strict-origin-when-cross-origin`.
- **Pruebas** (además): la ficha inicial no contiene peticiones a teselas ni a reproductores externos.
- **Riesgos:** las teselas de OpenStreetMap exigen atribución y uso moderado; el mapa y los videos por enlace envían la IP del visitante a terceros: se menciona en la política.

### E5b — Simulador, WhatsApp, ajustes del sitio, SEO y política

- **Movido a E5a-2** (decisión del 2026-12-07): el plan de cada unidad en tres pasos y el WhatsApp de los asesores en las fichas. E5b conserva el número general, los ajustes, el logo y el nombre comercial, el cronograma mensual, el SEO y la política.
- **Dividido en tres commits** (decisión del 2026-12-08):
  - **E5b-1** `feat(site): add site settings with logo, favicon and general contact`: ajustes del sitio, cifras de confianza, título de la portada, botón general de WhatsApp e insignia "Portada" del panel con fondo sólido (se leía mal sobre fotos verdes).
  - **E5b-2** `feat(site): add versioned privacy policy`: política de tratamiento de datos por versiones (panel, página pública y enlace en el pie).
  - **E5b-3** `feat(site): add payment schedule, meta tags and sitemap`: cronograma mes a mes, etiquetas meta y Open Graph, `sitemap.xml` y `robots.txt` dinámico.
- **Decisiones del 2026-12-08:** el logo y el ícono se suben solo en PNG o WebP, nunca SVG (un SVG abierto directamente ejecutaría código en el origen del sitio); hay un ícono opcional (cuadrado) y, sin él, el ícono sale del logo; el logo y el nombre comercial también van en la pantalla de ingreso y en el menú del panel; el correo general es solo interno y nunca se muestra en el sitio; el sitemap lleva los proyectos publicados y sus unidades disponibles o separadas.
- **Ajustes del sitio** (`/panel/sitio`, "Sitio web", solo admin con `SiteSettingPolicy`). Nada de esto va al repositorio; mientras un campo esté vacío, el sitio usa el valor neutro (el nombre de la aplicación, el logo neutro, "Encuentre su lote ideal").
  - **Tabla `site_settings`**, una sola fila (`id` fijo en 1, sin autoincremento, CHECK `site_settings_single_row`; la crea la migración): `trade_name`, `logo_path` con `logo_width` y `logo_height` (CHECK: los tres o ninguno), `icon_token` (prefijo aleatorio de los PNG del favicon) e `icon_is_custom`, `hero_title`, `hero_highlight` (debe aparecer tal cual en el título) y `hero_subtitle`, `whatsapp_number` (celular, CHECK como el de los asesores), `contact_email` (interno), `updated_by`, `timestamps()`. Se lee con `SiteSetting::current()`, una vez por petición.
  - **Tabla `site_figures`**: `value`, `label` y `sort_order` único con CHECK entre 1 y 4, así que la base nunca guarda una quinta cifra. Se guardan todas juntas, en el orden del formulario. Sin cifras, la franja del inicio no aparece.
  - **Logo:** `PhotoProcessor::processLogo()` (tipo real por contenido, megapíxeles antes de decodificar), WebP con su transparencia, máximo 800 px de ancho, nombre aleatorio; límite de peso en `media.logo`.
  - **Logo para fondo oscuro** (opcional, agregado el 2026-12-08 tras probar con la marca real): el mismo procesamiento que el logo, sin favicons (`dark_logo_path` con `dark_logo_width` y `dark_logo_height`, CHECK `site_settings_dark_logo_complete`). El pie lo muestra sin caja ni fondo; sin él, el nombre comercial en blanco.
  - **Favicon:** `App\Support\SiteIcons` hace PNG cuadrados de 32, 180, 192 y 512 px (`media.icons`), con el 180 sobre fondo blanco (iOS pinta de negro la transparencia), desde el ícono subido o, sin él, desde el logo. Cada cambio usa un prefijo nuevo y borra los anteriores. Sin logo ni ícono, quedan los neutros de `public/`.
- **`InstallmentPlan`** (`App\Support\InstallmentPlan`, clase pura, enteros en COP) **ya existe desde E2a**; E5b la usa sin cambiar sus reglas. Datos: precio `P` de la unidad y las condiciones fijas del proyecto: separación `S`, porcentaje `p` (1..100), cuotas de la inicial `n_i` (≥ 1) y cuotas del saldo `n_s` (≥ 1). Nada lo elige el cliente.
  - Cuota inicial `I = ⌈P × p / 100⌉` (hacia arriba, para no quedar bajo el porcentaje).
  - La separación se descuenta de la inicial: se dividen `I − S` pesos en `n_i` cuotas.
  - Si `S ≥ I`, la inicial queda cubierta y no tiene cuotas; la inicial efectiva es `S`.
  - Saldo `P − max(I, S)` en `n_s` cuotas mensuales iguales sin intereses. Empieza el mes siguiente a la última cuota de la inicial (o el mes 1 si la inicial no tiene cuotas). Si el saldo es 0, no tiene cuotas.
  - En cada tramo, cuota = división entera y la última absorbe el redondeo. Separación + cuotas de la inicial + cuotas del saldo = `P` exactamente.
  - Precondición `S < P`; si no se cumple, el simulador no se muestra.
- **Simulador** en la ficha de unidad (solo unidades disponibles): solo **muestra** el plan de esa unidad con las condiciones del proyecto (separación, cuotas de la inicial, saldo y cuotas del saldo, con su cronograma por número de mes); el visitante no elige porcentaje ni plazos.
- **Texto de las cuotas** (decisión del 2026-12-06): "23 × $ X y la última de $ Y" cuando la última absorbe el redondeo, y "24 × $ X" cuando todas son iguales (no "24 × $ X; la última, $ Y"). Lo da `App\Support\Format::installments()`, que la ficha de la unidad del panel ya usa desde E2c.
- **WhatsApp:** enlace `wa.me` con el número de cada asesor del proyecto (o el general si no hay) y mensaje prellenado con proyecto y unidad. El botón general "Escríbanos por WhatsApp" aparece solo con número general: flotante en el inicio y el catálogo, y en el pie de todas las páginas (del tamaño de su texto). Nunca hay dos botones de WhatsApp visibles a la vez: el flotante y la barra del celular se ocultan mientras el pie está a la vista (IntersectionObserver con Alpine, sin librerías; sin animación con `prefers-reduced-motion`). En las fichas mandan los asesores; si ninguno tiene WhatsApp, la barra del celular, "Separar por WhatsApp" y el bloque de contacto usan el número general con el mismo mensaje.
- **SEO:** etiquetas meta y Open Graph, `sitemap.xml` con lo publicado.
- **Política de tratamiento de datos (E5b-2):**
  - **Tabla `privacy_policies`:** `version` (único, CHECK ≥ 1), `body` (Markdown), `published_at` (UTC; vacío = borrador), `created_by` y `published_by` (FK `users`, `restrict`; CHECK: publicada y quién publicó van juntas; publicada exige texto), `timestamps()`. Un solo borrador a la vez: columna generada `draft_slot` (1 si es borrador, NULL si no) con índice único. Dos triggers rechazan UPDATE y DELETE de una versión publicada: no se edita, no se borra y no se despublica.
  - **Panel `/panel/politica-de-datos`** ("Política de datos", solo admin con `PrivacyPolicyPolicy`): lista de versiones (vigente, reemplazada o borrador, con fecha y quién publicó); "Nueva versión" crea el borrador con el número siguiente y el texto vigente; se edita con vista previa; "Publicar" pide confirmación ("Una versión publicada no se puede editar ni borrar") y publica el texto en pantalla; el borrador también se borra. Las acciones bloquean el borrador (`LockPrivacyPolicyDraft`) y rechazan una versión ya publicada.
  - **Página pública `/politica-de-datos`:** la vigente (`PrivacyPolicy::current()`, la última publicada) con "Versión N, publicada el {fecha en Bogotá}", el texto con `App\Support\SafeMarkdown` (lo mismo que ya hacía `descriptionHtml()`: sin HTML, sin enlaces inseguros; y, por decisión del 2026-12-08, sin imágenes, ni aquí ni en las descripciones de proyectos: cargarían contenido de terceros sin clic, así que queda solo su texto alternativo como texto plano) y la sección fija "Servicios de terceros que se activan con un clic" (OpenStreetMap, YouTube y Vimeo, WhatsApp; fuentes propias, sin analítica, solo cookies técnicas). Sin versión publicada: 404 y el pie no muestra el enlace "Política de tratamiento de datos".
- **Pruebas:** las de `InstallmentPlan` ya existen (E2a); el simulador muestra el plan calculado con las condiciones del proyecto y no ofrece elegir; el enlace de WhatsApp lleva el número y el texto correctos; sitemap solo con lo publicado; una versión publicada no se puede editar.

### E6 — Interesados

- **Tabla `leads`:** `name`, `email`, `phone`, `message`, `project_id` y `unit_id` (nullable), `status`, `assigned_user_id`, `notes`, `privacy_policy_id` (versión aceptada), `privacy_accepted_at`, `ip`, `last_activity_at` (dateTime), `timestamps()`.
- **Formulario** en las fichas, deshabilitado mientras no haya una versión de la política publicada. Casilla obligatoria con enlace a la política.
- **Antispam sin servicios externos de pago:** campo trampa, tiempo mínimo de llenado con marca firmada, límite de envíos por IP (`RateLimiter`).
- **Asignación y avisos:** al crearse, si el proyecto tiene un solo asesor con cuenta de usuario, se le asigna; el aviso va al asesor asignado o, si no hay, al correo general de los ajustes. Al asignar desde el panel, aviso al asesor. Correos con `ShouldQueue`, procesados por la cola desde `schedule:run`.
- **Conservación:** `last_activity_at` se actualiza con cada cambio (estado, notas, asignación). `leads:purge` diario (`->timezone('America/Bogota')`) elimina los que llevan 2 años sin movimiento. El admin puede eliminar antes.
- **Pantallas:** panel de interesados (lista, filtros, asignar, estado, notas, eliminar). El asesor ve solo los suyos.
- **Pruebas:** casilla obligatoria y se guardan versión y fecha; formulario deshabilitado sin política publicada; campo trampa y envío demasiado rápido se descartan sin error visible; límite por IP; el correo va a la cola (`Queue::fake`) al asesor o al correo general; asignación automática con un solo asesor; un asesor no ve interesados de otro; `leads:purge` borra solo los vencidos (`Carbon::setTestNow`) y cualquier movimiento reinicia el plazo.

### E7 — Migración desde la página anterior y redirecciones

- **Comando** `legacy:import {--dry-run} {--only=projects|advisors}`.
- **Conexión `legacy`** (`LEGACY_DB_*` en `.env`), de solo lectura por partida doble: usuario de base con solo `SELECT` (lo crea el usuario) y `SET SESSION TRANSACTION READ ONLY` al conectar.
- **Archivos:** disco `legacy` de solo lectura (`LEGACY_STORAGE_PATH`, la carpeta pública de la página anterior en el mismo servidor). Carpeta opcional `LEGACY_VIDEO_OVERRIDES_PATH`: si existe un archivo con la misma ruta relativa, se usa en lugar del original (para videos comprimidos, sin tocar los archivos de la página anterior).
- **Idempotente:** `legacy_id` en proyectos y asesores, `legacy_path` en fotos y `legacy_video_path` en videos. Una segunda ejecución no duplica nada y reporta lo que ya existía.
- **Proyectos:**
  - No se importan los borrados lógicamente (`deleted_at` no nulo).
  - Entran como **borrador**.
  - Tipo → zona comparando sin tildes ni mayúsculas y aceptando plurales ("Turísticos" → `tourist`, "Campestre(s)" → `rural`, "Urbano(s)" → `urban`); un valor desconocido queda en el reporte.
  - Ciudad y departamento en texto → municipio por nombre normalizado; los que no coinciden, al reporte.
  - Descripción tal cual; la financiación no se adivina del texto: el reporte lista qué proyectos deben completarla antes de publicar.
  - **Portada:** se acepta una ruta en texto simple o un arreglo JSON de rutas (se toma la primera). **Fotos:** arreglo JSON de rutas. Las rutas repetidas entre portada y fotos se importan una vez.
  - **Videos `.mp4`:** se copian (decisión del dueño). El reporte lista cada uno con su peso y marca los que superan el máximo; esos **no** se importan hasta que el dueño del producto los comprima y los deje en la carpeta de reemplazo, y la siguiente ejecución los toma. Si un proyecto tenía varios videos, se importa el primero y los demás van al reporte. Portada del video: la del proyecto.
  - Fotos con el mismo procesamiento de E2b-1. Un archivo que falta no detiene la importación: va al reporte.
  - **Amenidades** (E2c, agregado el 2026-12-06): si la página anterior las tiene, se asignan al catálogo por nombre normalizado (sin tildes ni mayúsculas); las que no coinciden van al reporte. Qué estado reciben (lista, en obra o proyectada) queda pendiente de decisión al planear E7.
- **Asesores:** perfiles públicos con foto, redes y visibilidad. No se crean cuentas ni se envían invitaciones; el admin invita después a quien registre separaciones y vincula el perfil.
- **Redirecciones:** `/proyectos/{id}` con `id` numérico → 301 a `/proyectos/{slug}` del proyecto con ese `legacy_id`; si no existe o no está publicado, 404. Activas desde este entregable.
- **Pruebas:** contra una base falsa `inmobiliaria_legacy_test` con esquema y datos **inventados** (`tests/Fixtures/legacy/*.sql`, cargada por root en el CI y en local; `users.sql` le da al usuario de la aplicación solo `SELECT`):
  - `--dry-run` no escribe nada; una segunda ejecución no duplica;
  - portada en texto y en JSON; borrados lógicos excluidos; "Turísticos" con tilde y plural; municipio sin coincidencia;
  - foto que falta; video sobre el máximo marcado y no importado; video tomado de la carpeta de reemplazo;
  - la conexión `legacy` rechaza escrituras;
  - redirección 301 por `legacy_id`, 404 si no existe; un slug numérico no se puede crear.
- **Riesgos:** cuota de disco y transferencia con los `.mp4` copiados; la base anterior nunca se nombra en el repositorio.
- **Usuario:** crea el usuario de solo lectura; ejecuta `--dry-run` en el subdominio de pruebas y revisa el reporte; comprime los videos marcados (HandBrake, "Fast 720p30") y los deja en la carpeta de reemplazo.

### E8b — Despliegue completo en el subdominio de pruebas

- Subida de la versión final, migraciones con el dueño, importación real, invitación de usuarios, revisión de contenido y publicación por el editor. El subdominio sigue protegido con usuario y contraseña.
- **Copias de seguridad:** herramienta del hosting (frecuencia y retención definidas) y restauración de prueba en una base desechable: los triggers existen y su `DEFINER` es `CUENTA_inmobiliaria_owner@localhost`.
- La migración de E4a confirma que el usuario dueño puede crear triggers en producción (falla si no).
- Correo saliente: SPF y DKIM ("Email Deliverability" de cPanel).
- Política de tratamiento de datos publicada (requisito de `docs/pendientes.md`).
- El commit solo registra hallazgos en `docs/`, sin datos reales.

### E8c — Cambio de dominio y apagado de la página anterior

- La raíz del documento del dominio principal pasa a `<ruta>/public`; se quitan la protección con contraseña y `noindex`; `APP_ENV=production`.
- **La página anterior se apaga:** no queda en línea en ningún subdominio. Su base y sus archivos se conservan unas semanas como respaldo, accesibles solo con el usuario de solo lectura; después el dueño del producto decide eliminarlos.
- Se comprueban las redirecciones 301 de `/proyectos/{id}` y el `sitemap.xml`.

## Verificar en el hosting (antes de E8a)

Ya se sabe: el cron corre cada minuto y el PHP de consola es `/opt/alt/php83/usr/bin/php` (8.3 CLI).

1. ¿Hay Terminal en cPanel? ¿Y "Git Version Control"?
2. ¿`proc_open`, `exec` o `symlink` están en `disable_functions`? Revisar en el PHP de consola y en el PHP web.
3. Extensiones en **los dos** PHP (`/opt/alt/php83/usr/bin/php -m` y el PHP 8.3 web de MultiPHP): `pdo_mysql`, `mbstring`, `gd`, `fileinfo`, `openssl`, `tokenizer`, `xml`, `dom`, `ctype`, `curl`, `zip`.
4. `upload_max_filesize` y `post_max_size` (al menos el máximo de video, 50 MB), `max_input_time` y `max_execution_time` (una subida lenta), `memory_limit` (procesar una foto de 40 megapíxeles), el límite del servidor web para el cuerpo de la petición, cuota de disco y transferencia mensual.
   - Extensión `exif` en el PHP web (para enderezar las fotos del celular) y `gd` con WebP.
   - ¿`FollowSymLinks` (o `SymLinksIfOwnerMatch`) permitido? Lo necesita el enlace `public/storage`; si no, los medios van a `public/media`.
5. ¿Se puede crear un subdominio con la raíz del documento fuera de `public_html`? ¿Está disponible "Privacidad de directorios"?
6. Copias de seguridad que ofrece el hosting: frecuencia y retención.
7. Cuenta de correo y SMTP para el remitente del sitio.
8. Al desplegar, crear en "Trabajos de cron" de cPanel la línea de `schedule:run` cada minuto con `/opt/alt/php83/usr/bin/php` (ver E8a): sin ella no se procesan la cola ni `reservations:expire` (desde E4b). La disponibilidad no depende de ella.
