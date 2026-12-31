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
- **Migración:** desde la página anterior se migran proyectos y asesores, con sus fotos y videos. Los interesados no se migran. La dirección vieja de cada proyecto redirige a la nueva por `legacy_id`: 301 si está publicado, 302 al catálogo si no, 404 si no existe (revisado el 2026-12-13 en E7; la dirección vieja es `/proyectos/{número}`, confirmada por el dueño del producto).
- **Producción:** la página anterior se apaga al cambiar los dominios de la marca (E8c; nunca el dominio principal de la cuenta, que es de otro negocio); su base y sus archivos se conservan unas semanas como respaldo, sin ningún usuario de la aplicación (el de solo lectura se borra en E8b).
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
| E8a | Paquete de despliegue, `app:doctor`, guía y primera subida a pruebas (en seis commits, E8a-0 a E8a-5: ver su sección). Terminado el 2026-12-29 | E1 | `docs: detail E8a deployment plan`, `feat(deploy): harden staging and web server responses`, `feat(deploy): add app:doctor environment check`, `chore(deploy): add release build and deployment scripts`, `docs: add deployment guide`, `docs: record first staging deployment` |
| E3 | Unidades, precio por m², historiales y carga masiva desde CSV | E2a | `feat(units): add units with price per m2, append-only history and CSV bulk import` |
| E2c | Amenidades: catálogo y amenidades por proyecto (agregado el 2026-12-06; no estaba en la Fase 1) | E2a | `feat(projects): add amenities catalog and per-project amenities` |
| E4a | Separaciones: núcleo atómico, historial y concurrencia | E3 | `feat(reservations): reserve units atomically with append-only history` |
| E4b | Separaciones: panel y vencimientos | E4a | `feat(reservations): add reservation panel and scheduled expiry` |
| E5a | Sitio público: catálogo y fichas | E2b-1, E2b-2, E2c, E3, E4a | `feat(site): add public catalog with filters and project pages` |
| E5b | Ajustes del sitio, política de datos, cronograma y SEO (en tres commits: E5b-1, E5b-2 y E5b-3) | E5a | `feat(site): add site settings with logo, favicon and general contact`, `feat(site): add versioned privacy policy`, `feat(site): add payment schedule, meta tags and sitemap` |
| E5c + E6 | Confianza, conversión y rediseño del sitio según el diseño v2, con las solicitudes de visita (E6) en medio; en cuatro commits: E5c-1, E6, E5c-2 y E5c-3 | E5b | `feat(projects): add summary, services, legal details, travel times, brochure and masterplan`, `feat(leads): add visit requests with consent, spam protection and lead management`, `feat(site): redesign header, home and catalog after design v2`, `feat(site): redesign project and unit pages after design v2` |
| E5d | Página pública de asesores, orden y destacados de asesores, y redes sociales de la empresa (agregado el 2026-12-13) | E5c + E6 | `feat(site): add advisors page with manual order, featured advisors and company social links` |
| E7 | Migración desde la página anterior y redirecciones, en dos commits: E7-1 (redirecciones) y E7-2 (importación) | E2b-1, E2b-2, E5d | `feat(site): redirect legacy project, blog and contact URLs`, `feat(import): add read-only legacy import` |
| E5e | Página de contacto y datos públicos de contacto de la empresa (agregado el 2026-12-14) | E7-1 | `feat(site): add contact page with public company phone and email` |
| E8b | Despliegue completo en el subdominio de pruebas | todo lo anterior | `docs: record production deployment checks` |
| E8c | Cambio de dominio y apagado de la página anterior | E8b | `docs: record domain cutover` |

E8a va temprano a propósito: los problemas del hosting (extensiones, `proc_open`, `symlink`, límites de subida, protección del subdominio) aparecen al principio y no al final.

Cambio de orden (aprobado al cerrar E1): E2a se hace antes que E8a, porque E8a necesita las respuestas de "Verificar en el hosting", que el dueño del producto aún está revisando. E8a sigue dependiendo solo de E1 y va inmediatamente después de E2a.

Cambio de orden del 2026-12-06 (aprobado al cerrar E2a): E2b va antes que E8a y se divide en dos commits, E2b-1 (fotos, video y mapa) y E2b-2 (asesores). E8a va después de E2b-2: así su `app:doctor` y su guía cubren también los medios (enlace de `storage`, WebP, límites de subida).

Agregado el 2026-12-06 (después de E3): E2c, amenidades, va antes de E4a. E5a depende también de E2c (filtro por amenidad).

Cambio de orden del 2026-12-08 (después de E5a-2): E5b va antes que E5c, porque E5c depende de lo que trae E5b (correo general, política de datos publicada y ajustes del sitio). El pedido de E5c (con E6) queda en `docs/pendientes.md` hasta planearlo.

Agregado el 2026-12-13 (después de E5c-3, aprobado por el dueño del producto): E5d, la página pública de asesores, va antes de E7. La página anterior tenía una (`/agentes`, todos en una sola página) y el sitio nuevo no tenía ni página ni enlace en el menú.

Agregado el 2026-12-14 (después de E7, aprobado por el dueño del producto): E5e, la página de contacto, va antes de E8a. "Contacto" del menú llevaba al pie (`/#contacto`), que por ser corto deja la pantalla en el final del bloque anterior, y el sitio no tenía teléfono ni correo públicos de la empresa.

Cambio de plan del 2026-12-27 (al planear E8a en detalle, aprobado por el dueño del producto): E8a se divide en seis commits (E8a-0 a E8a-5). El paquete se arma en local y no en el CI, porque `livewire/flux` declara licencia `proprietary` y un paquete del CI de un repositorio público lo repartiría a cualquiera; el CI solo comprueba que el paquete se arma y se instala. La contraseña del usuario dueño nunca va en el `.env`: el script de despliegue la pide al migrar. Hay Terminal en cPanel, así que no hace falta la tarea cron de un solo uso. Detalle en la sección de E8a.

Cambio de plan del 2026-12-08 (al planear E5c, aprobado por el dueño del producto): E6 se une a E5c y el formulario "Agende su visita" es el formulario de contacto de E6. Orden: E5c-1 (datos nuevos del proyecto y panel), E6 (solicitudes de visita), E5c-2 (encabezado, inicio y catálogo según el diseño v2) y E5c-3 (fichas de proyecto y de unidad según el diseño v2). Los rangos del filtro por tamaño van en `config/catalog.php`, no en el código; el brochure se descarga, no se muestra en el navegador.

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

### E8a — Paquete de despliegue, `app:doctor`, guía y primera subida a pruebas (plan detallado y aprobado el 2026-12-27)

Reemplaza el plan inicial de E8a (2026-12-03, con los agregados del 2026-12-08 y del 2026-12-13, que siguen dentro). Seis commits, uno a la vez, cada uno con la red de calidad completa, un resumen y la aprobación del dueño del producto antes del siguiente:

| # | Contenido | Commit |
|---|---|---|
| E8a-0 | Este plan | `docs: detail E8a deployment plan` |
| E8a-1 | Staging con las mismas reglas de seguridad que producción, robots y `X-Robots-Tag` en staging, cabecera contra lscache, `.htaccess` (HTTPS y caché de `/build/`), latido del programador | `feat(deploy): harden staging and web server responses` |
| E8a-2 | `app:doctor` y la página "Servidor" del panel | `feat(deploy): add app:doctor environment check` |
| E8a-3 | `.gitattributes`, `deploy/*.sh`, `.env.production.example`, job `deploy-smoke` con `shellcheck`, `.github/dependabot.yml`; tamaño del paquete medido | `chore(deploy): add release build and deployment scripts` |
| E8a-4 | `docs/despliegue.md`, `docs/database-users.md`, `CLAUDE.md` y `docs/pendientes.md`; revisión con `revisor-cumplimiento` | `docs: add deployment guide` |
| E8a-5 | Primera subida al subdominio de pruebas con la base desechable (la hace el dueño del producto); hallazgos sin datos reales. **Terminada el 2026-12-29** (ver "Resultado de E8a-5") | `docs: record first staging deployment` |

**E8a-3 tiene un segundo commit** (2026-12-27): `fix(deploy): pass shellcheck and give the staging password file its own folder`.
- **Por qué:** el job `deploy-smoke` se detuvo en `shellcheck` en su primera ejecución (en local no se pudo correr).
- **Qué cambia** (incluye hallazgos del revisor de E8a-4):
  - corrige esos avisos;
  - lleva la plantilla de la protección a una carpeta propia para el archivo de contraseñas (ver el punto 6);
  - una falla posterior al cambio de `current` termina con código 3, no "no activa";
  - el aviso de una migración fallida ya no sugiere que la base no cambió.
- **Se entrega con E8a-4.**

**La cuenta del hosting** (datos del dueño del producto, 2026-12-27; ver "Verificar en el hosting"):

- `public_html` y el dominio principal de la cuenta son el sitio activo de **otro negocio**: nunca se tocan (ni su carpeta, ni su `.htaccess`, ni sus subdominios, ni sus tareas cron). Ningún paso de E8 depende de ellos.
- La página anterior está en otra carpeta de la cuenta y la publican los **dominios de la marca**: el normal, su variante con ñ y uno que redirige, más el subdominio `app.` de su panel. E8a y E8b no la tocan; en E8c se cambian los dominios de la marca (nunca el principal).
- Los nombres reales de dominios, carpetas, usuario de la cuenta e IP nunca van al repositorio: la guía usa `<usuario>`, `<subdominio>`, `<dominio-marca>` y `CUENTA_<base>`.

**Decisiones del dueño del producto (2026-12-27):**

1. El paquete se arma en local, no en el CI (licencia de Flux: abajo, en "Cómo llega el código").
2. Carpeta nueva `deploy/` en la raíz del repositorio, para los scripts.
3. Página "Servidor" en el panel: solo administrador y solo lectura, sin rutas de la cuenta, sin valores del `.env` y sin `phpinfo()`.
4. E8a usa una base desechable; la definitiva se crea en E8b.
5. lscache no guarda HTML en toda la Fase 1.

**Cambios respecto del plan inicial:**

- El paquete ya no lo arma el CI: `livewire/flux` declara licencia `proprietary` y no trae un archivo que permita redistribuirlo; un paquete del CI de un repositorio público (release o artifact) lo repartiría a cualquiera.
- La contraseña del usuario dueño nunca va en el `.env` (antes: "`DB_OWNER_*` en el `.env` solo mientras se migra"). El script la pide al migrar y solo la recibe el proceso de `migrate`.
- Hay Terminal en cPanel: migraciones, `users:create` y la importación de E8b van por ahí; no hace falta la tarea cron de un solo uso.
- Cada versión va en su propia carpeta y se activa cambiando un enlace simbólico; ya no se descomprime un zip encima de la versión anterior.
- **Desviaciones al implementar E8a-3** (2026-12-27):
  - **`deploy/common.sh`:** las funciones que comparten `deploy.sh`, `activate.sh` y `rollback.sh` (mensajes, filtro de rutas, preguntas, `.htaccess`, caché, cambio de `current`) van en este archivo. Cada script carga la copia de su propia versión.
  - **El paquete lleva `.env.production.example`:** de ahí sale `shared/.env` en la primera instalación (`deploy.sh` genera `APP_KEY` y `PASSKEYS_USER_HANDLE_SECRET`).
  - **Las fuentes de JS y CSS, `package.json` y la configuración de Vite no son `export-ignore`:** la compilación las necesita. `build.sh` las borra después de compilar (la licencia de las fuentes se queda).
  - **Cada versión compila sus vistas dentro de su carpeta** (`bootstrap/cache/views`, con `config/view.php` y `App\Support\CompiledViewPath`), no en `shared/storage/framework/views`. Livewire nombra sus componentes compilados por la ruta relativa y solo mira la fecha del archivo: con la carpeta compartida, una versión podía servir componentes de otra. En local y en las pruebas, la carpeta sigue siendo `storage/framework/views` (sin `RELEASE`).
  - **La configuración en caché queda en 600:** guarda las contraseñas del `.env`. Los scripts corren `optimize` con `umask 077` y `app:doctor` falla si otros la pueden leer; después de editar el `.env`, `(umask 077 && php artisan optimize)`.
  - **La contraseña del dueño escrita en el `.env`** (`DB_OWNER_PASSWORD` o `DB_OWNER_URL`): `activate.sh` se niega a activar y `app:doctor` falla.
  - **Toda la salida de los scripts pasa por un filtro** que cambia la carpeta de la instalación, la carpeta personal y los nombres de la base y de sus usuarios por marcadores, incluidos los errores de `tar`, `ln`, bash o `mysqldump`.
  - **Códigos de salida:** 0, activa; 3, activa pero con fallas de `app:doctor` o de un paso posterior al cambio de `current` (reiniciar el PHP de la web, `artisan up`, `queue:restart`, borrar versiones viejas); siempre 3 en la primera instalación, porque el cron se crea después. Otro, no quedó activa.
  - **Ctrl+C**, `HUP` o `TERM` antes del cambio de `current` suben otra vez el sitio y borran la versión nueva, salvo durante la migración: una migración fallida o interrumpida deja el sitio en mantenimiento (punto 8).
  - **Una contraseña del dueño mal escrita** falla en `mysqldump`, antes de migrar: la base no cambia y el sitio vuelve a subir.
  - **`build.sh` acepta un commit en lugar del tag** solo para versiones de prueba (`v0.0.0-test.1`): una versión real sale de su tag.
- Hallazgos del código que E8a corrige: `AppServiceProvider` usa `isProduction()` para bloquear los comandos destructivos y exigir contraseñas fuertes, así que con `APP_ENV=staging` (datos reales desde E8b, y luego producción) ninguna de las dos aplicaba; borrar una solicitud a pedido del titular se registra con `Log::info`, así que `LOG_LEVEL` debe ser `info` o menor; Fortify toma el `relying_party_id` de las passkeys del host de `APP_URL`, así que una passkey registrada en el subdominio de pruebas no sirve después de E8c.

#### 1. Carpetas en el servidor y a dónde apunta cada dominio

Una sola instalación: es staging hasta E8c y producción después. La importación de E8b, la revisión del editor y las fotos tienen que llegar a producción; con dos instalaciones habría que copiar datos entre ellas y se duplicarían unos 10.000 archivos.

```
~/inmobiliaria/                      (fuera de public_html y de la carpeta de la página anterior)
  releases/
    <versión>/                       una versión: app, bootstrap, config, database, lang,
      .env    -> ../../shared/.env                    public, resources, routes, vendor,
      storage -> ../../shared/storage                 artisan, deploy/, RELEASE
      public/storage -> …/shared/storage/app/public   (storage:link)
      bootstrap/cache/views/         vistas compiladas de esta versión (E8a-3)
      deploy/public.htaccess         el .htaccess original de la versión (lo guarda activate.sh)
  current -> releases/<versión>      (enlace simbólico; se cambia de forma atómica)
  shared/
    .env                             (permisos 600; solo lo edita el dueño del producto)
    storage/                         app/public (fotos y videos), app/private (brochures,
                                     temporales de Livewire), framework, logs
    htaccess-staging                 (solo hasta E8c: protección con contraseña)
  backups/                           (copias de la base antes de migrar; 600; las últimas 3)
  uploads/                           (paquetes subidos; se vacían después de instalar)
```

- **Subdominio de pruebas (E8a y E8b):** un subdominio nuevo de un dominio de la marca (`<subdominio>`), nunca del dominio principal de la cuenta, con raíz del documento `inmobiliaria/current/public`. Se crea **después** del primer despliegue: si no, cPanel crearía `current/public` como carpeta real.
- **Dominios de la marca:** siguen en la página anterior hasta E8c (ver E8c). Nada apunta a `public_html` ni hay enlaces simbólicos hacia ella.
- **Riesgo descartado en E8a-5:** cPanel acepta una raíz del documento que pasa por el enlace `current`. La alternativa (una carpeta real, `~/inmobiliaria/app/public`, y cambiar de versión renombrando carpetas con `mv`) no hizo falta.
- **Base desechable en E8a** (`CUENTA_inmo_e8a`): los proyectos y las unidades nunca se borran, así que un proyecto de prueba de E8a quedaría para siempre en producción. En E8b se crea la base definitiva, se vacían `shared/storage/app/public` y `shared/storage/app/private`, y el dueño borra la base desechable desde cPanel.

#### 2. Cómo llega el código

El paquete se arma en local y se sube por el Administrador de archivos. Ni Git ni Composer en el servidor; tampoco Node.

- **`deploy/build.sh <tag>`** (en local; lo corre Claude o el dueño):
  1. `git archive <tag>` a una carpeta temporal limpia (los cambios sin commit nunca entran), con exclusiones `export-ignore` en `.gitattributes`: `tests/`, `docs/`, `.github/`, `.claude/`, `.ai/`, `storage/`, `database/sql/`, `deploy/build.sh` y los archivos de herramientas. Las fuentes de JS y CSS, `package.json`, `package-lock.json` y la configuración de Vite las borra `build.sh` después de compilar, porque la compilación las necesita (corregido en E8a-3; la licencia de las fuentes, `LICENSE-OFL.txt`, sí va).
  2. `composer install --no-dev --optimize-autoloader` y `npm ci && npm run build` dentro de esa carpeta.
  3. Escribe `RELEASE` (versión y commit) y arma `inmobiliaria-<tag>.tar.gz` (`tar` conserva permisos y siempre está en el servidor) y su `.sha256`.
  4. Se detiene si el paquete trae `.env*` (salvo `.env.production.example`), `public/hot`, `public/storage`, `public/robots.txt`, `node_modules`, `tests` o `storage/`; si le falta `public/build/.htaccess` (o el manifiesto, `RELEASE`, `vendor/autoload.php` o los scripts); o si llega a 12.000 archivos o a 60 MB.
- **Tamaño del paquete (medido en E8a-3, 2026-12-27):** 10,6 MB (10.632.317 bytes), 10.235 archivos y 1.469 carpetas, de los que 9.767 archivos son de `vendor/`. Se sube sin problema por el Administrador de archivos (el servidor acepta 60 MB). El tope de archivos está al 85 %: una dependencia nueva grande se nota primero ahí.
- **Por qué no las otras opciones:** un paquete del CI repartiría Flux (arriba); Composer en la cuenta depende en cada despliegue de la red del servidor, de `composer.phar` y de su caché (más archivos); Git en el servidor deja `.git`, `tests` y `docs` y no resuelve ni `vendor` ni `public/build`.
- **El CI comprueba el armado:** job `deploy-smoke` (no es un check obligatorio de `main`): arma el paquete con el mismo script, lo instala en una carpeta temporal contra la base del CI, ejecuta `app:doctor`, instala una segunda versión y vuelve atrás; comprueba que la configuración en caché no contiene la contraseña del dueño. No sube el paquete a ningún lado. Además, `shellcheck` sobre `deploy/*.sh`.
- **Versiones:** tags SemVer (`v1.0.0-rc.1` para pruebas). Un tag se crea sobre un commit con el CI en verde; el push, con aprobación.
- **Cantidad de archivos (inodos; límite 250.000, en uso 157.000):** se conservan solo la versión actual y la anterior; el paquete subido se borra al instalar; las vistas compiladas viven dentro de cada versión y se van con ella (`view:clear` antes de `optimize` borra las de un intento anterior); logs diarios de 14 días; sesiones, caché y cola en la base; las copias de la base, solo las 3 últimas.
  - **Por versión:** unos 12.500 inodos (10.235 archivos y 1.469 carpetas medidos en E8a-3, más unas 800 vistas compiladas).
  - **Con dos versiones:** unos 25.000.
  - **Corregido el 2026-12-29:** la papelera se vació y la carpeta del WordPress abandonado (unos 72.000 archivos) ya no está. Su base sigue y se borra en la limpieza final, después de E8c.
  - **Estimación del 2026-12-27:** el uso queda en unos 177.000 inodos (71 %) según la estimación del plan (20.000 por las dos versiones), o en unos 182.000 (73 %) con lo medido en E8a-3. Es antes de los medios de la importación, que se miden con el `--dry-run` de E8b.
  - **Medido en E8a-5 (2026-12-29), reemplaza la estimación:** la instalación con dos versiones ocupa 24.988 archivos y 183 MB, y la cuenta quedó en 90.160 de 250.000 (36 %). Es menos que los 157.000 de antes de instalar porque ese día se vació la papelera, con la carpeta del WordPress.
  - **En E8b:** antes de importar se revisa el uso de archivos (inodos).

#### 3. Primer despliegue y despliegues siguientes

**Primera vez, en cPanel:**

1. Crear la base desechable `inmo_e8a` y los usuarios `inmobiliaria_app` y `inmobiliaria_owner` con sus privilegios (`docs/database-users.md`); en phpMyAdmin (pestaña SQL), `ALTER DATABASE CUENTA_inmo_e8a CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci` (nace en latin1).
2. Crear la cuenta de correo del remitente.
3. Crear el archivo de contraseñas de la protección (punto 6). `shared/htaccess-staging` se crea desde `deploy/htaccess-staging.example` después de la primera ejecución de `deploy.sh` (que crea `shared/`) y antes de la segunda, que activa la primera versión: el sitio nunca queda en línea sin protección.
4. Subir el `.tar.gz` y su `.sha256` a `~/inmobiliaria/uploads/`.

**Primera vez, en la Terminal:**

```bash
cd ~/inmobiliaria/uploads
sha256sum -c inmobiliaria-v1.0.0-rc.2.tar.gz.sha256
mkdir -p ~/inmobiliaria/instalador
tar -xzf inmobiliaria-v1.0.0-rc.2.tar.gz -C ~/inmobiliaria/instalador deploy
bash ~/inmobiliaria/instalador/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-v1.0.0-rc.2.tar.gz
#   crea shared/, copia .env.production.example a shared/.env (600, con APP_KEY y el secreto de las passkeys) y se detiene
nano ~/inmobiliaria/shared/.env
bash ~/inmobiliaria/instalador/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-v1.0.0-rc.2.tar.gz
#   (antes: shared/htaccess-staging, punto 6) instala, migra (pide la contraseña del dueño) y activa; termina con código 3 porque el cron todavía no existe
rm -rf ~/inmobiliaria/instalador
cd ~/inmobiliaria/current
/opt/alt/php83/usr/bin/php artisan users:create
/opt/alt/php83/usr/bin/php artisan app:doctor
```

Después, en cPanel: crear el subdominio con raíz `inmobiliaria/current/public` y su certificado (AutoSSL), agregar la línea del cron (punto 5), y en el navegador entrar al panel, configurar el doble factor y revisar.

**Despliegues siguientes:** tag `vX.Y.Z` sobre un commit en verde (push con aprobación) → `deploy/build.sh vX.Y.Z` en local → subir los dos archivos → en la Terminal:

```bash
bash ~/inmobiliaria/current/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-vX.Y.Z.tar.gz
```

**Qué hacen los scripts** (todos usan `PHP_BIN`, por defecto `/opt/alt/php83/usr/bin/php`, y `set -euo pipefail`; anuncian cada paso antes de cambiar algo; su salida nunca muestra contraseñas, rutas de la cuenta ni valores del `.env`; lo que comparten está en `deploy/common.sh`). La guía paso a paso para el dueño es `docs/despliegue.md`.

- `deploy.sh`: la primera vez solo crea `shared/` y `shared/.env` (600, con `APP_KEY` y `PASSKEYS_USER_HANDLE_SECRET`) y se detiene. Después verifica el `.sha256`, extrae el paquete en `releases/<versión>` (la versión sale de `RELEASE`) y le pasa el control al `activate.sh` de **esa** versión, así la lógica de activación siempre es la nueva.
- `activate.sh`, en orden:
  1. Enlaces a `.env` y `storage` en la versión nueva; arma su `public/.htaccess` (antepone `shared/htaccess-staging` si existe).
  2. `app:doctor --pre` desde la versión nueva; si falla, no toca nada más y borra la versión nueva.
  3. Si hay migraciones pendientes: `artisan down`; pide la contraseña del dueño con `read -s`; `mysqldump --default-character-set=utf8mb4 --single-transaction --routines --triggers` a `backups/` (contraseña solo en el entorno de `mysqldump`, `MYSQL_PWD` con `--no-defaults`; nunca en disco, como argumento ni en el historial; `--no-defaults` también ignora el juego de caracteres de los archivos de opciones, así que la copia pide `utf8mb4` ella misma para no dañar los emojis; el hosting no tiene `/dev/fd`, así que nada de sustitución de procesos); `migrate --database=mysql_owner --force` con la contraseña solo en el entorno de ese proceso.
  4. `storage:link`, `view:clear` y `optimize` (configuración, rutas, vistas y eventos en caché) con `umask 077`, sin la contraseña del dueño en el entorno.
  5. Cambio atómico de `current` (`ln -sfn` a un nombre temporal y `mv -T`), reinicio del PHP de la web (`~/.lsphp_restart.txt`, desde rc.4), `artisan up` y `queue:restart`.
  6. Borra las versiones viejas: quedan la actual y la anterior.
  7. `app:doctor` completo.
- `rollback.sh`: ver el punto 8.

Si algo falla antes del cambio de `current`, el sitio sigue en la versión anterior y el script lo vuelve a subir si lo había bajado (salvo una migración fallida: punto 8). Los permisos son 644 para archivos y 755 para carpetas (en CloudLinux, PHP corre como el usuario de la cuenta); nunca 777.

#### 4. El `.env` de producción

Lo crea y lo edita solo el dueño del producto, en el servidor (`shared/.env`, permisos 600). Nunca pasa por el chat, por Git ni por el CI, y Claude nunca lo lee. Se versiona solo la plantilla `.env.production.example`, sin valores. Después de editarlo: `(umask 077 && php artisan optimize)`, con el PHP de consola: la configuración en caché guarda las mismas contraseñas y debe quedar en 600. Variables (solo nombres):

- **Aplicación:** `APP_NAME`, `APP_ENV` (`staging` hasta E8c; después `production`), `APP_KEY` (la genera el script una sola vez), `APP_DEBUG=false` (también en staging), `APP_URL` (https), `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_MAINTENANCE_DRIVER=file`.
- **Logs:** `LOG_CHANNEL=stack`, `LOG_STACK=daily`, `LOG_DAILY_DAYS=14`, `LOG_LEVEL=info`.
- **Base de datos:** `DB_CONNECTION=mysql`, `DB_HOST` (en el hosting, `localhost` sí es correcto), `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_OWNER_USERNAME`. Sin `DB_OWNER_PASSWORD`.
- **Sesión, caché, cola y archivos:** `SESSION_DRIVER=database`, `SESSION_LIFETIME`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN` vacío (la sesión no se comparte con otros sitios de la cuenta), `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `FILESYSTEM_DISK=local`.
- **Correo:** `MAIL_MAILER=smtp`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`.
- **Passkeys:** `PASSKEYS_USER_HANDLE_SECRET`, un valor propio para que rotar `APP_KEY` no rompa las passkeys.
- **Opcionales:** `MEDIA_*` (por ejemplo, bajar `MEDIA_PHOTO_MAX_MEGAPIXELS` si 256 MB de memoria no alcanzan para procesar una foto de 40 megapíxeles; en E8a-5, una foto grande se procesó sin error) y `APP_PREVIOUS_KEYS` (rotar la llave).
- **Solo en E8b** (se quitan antes de E8c; decisión del 2026-12-29): `LEGACY_DB_*`, `LEGACY_STORAGE_PATH`, `LEGACY_VIDEO_OVERRIDES_PATH`.
- **No van:** AWS, Redis, Memcached, `BRAND_GUARD_TERMS`.

#### 5. Cron y cola de correos

Una línea nueva en "Trabajos de cron", sin tocar las de los otros sitios de la cuenta:

```
* * * * * /opt/alt/php83/usr/bin/php "$HOME/inmobiliaria/current/artisan" schedule:run >> /dev/null 2>&1
```

- `$HOME`, o la ruta que muestra `echo "$HOME"`, nunca `/home/<usuario>`: la carpeta personal no siempre está ahí (corregido en E8a-5).

- Apunta a `current`: toma la versión nueva sin editar la línea. Los subprocesos del programador usan el mismo PHP (`PHP_BINARY`).
- La cola ya sale del programador (`queue:work --stop-when-empty --max-time=50 --tries=3`, sin solaparse). `reservations:expire` y `leads:purge` siguen igual.
- **Latido (E8a-1):** un `Schedule::call` cada minuto guarda la hora en la caché. Corre en el mismo proceso, así que no depende de `proc_open`. `app:doctor` falla si el último latido tiene más de 3 minutos ("¿falta el cron?") y avisa si hay trabajos fallidos o trabajos pendientes con más de 10 minutos.

#### 6. LiteSpeed, lscache, HTTPS y `.htaccess`

- **lscache no guarda HTML en la Fase 1:** toda página de la aplicación lleva sesión y token CSRF (también el formulario de visita del sitio público); guardar una repartiría la sesión o el token de un visitante a otros, y el "caché privado" de LiteSpeed guarda copias aunque Laravel responda `private`.
- **Middleware global (E8a-1):** `X-LiteSpeed-Cache-Control: no-cache` en toda respuesta de Laravel, incluidas `sitemap.xml`, `robots.txt` y las de error.
- **`public/.htaccess` (E8a-1),** además de lo que ya trae (`Options -MultiViews -Indexes`, barra final, controlador frontal): HTTPS forzado con 301, salvo `/.well-known/` (validación de AutoSSL); `E=Cache-Control:no-cache` como segunda barrera para lscache; caché larga (`immutable`) solo para `/build/`, cuyos nombres llevan hash. Solo afecta a la carpeta de esta aplicación.
- **Dónde vive la regla de `/build/` (corregido en E8a-1):** no está en `public/.htaccess`, sino en el archivo versionado `resources/build.htaccess`. Cada compilación lo copia a `public/build/.htaccess` (`vite.config.js`).
  - Las pruebas nunca leen `public/build`: la red de calidad corre sin compilar.
  - El CI compara la copia con `cmp` después de compilar.
  - `build.sh` y `app:doctor` se detienen o fallan si falta.
- **Protección de staging:** "Privacidad de directorios" escribe en el `.htaccess` de la carpeta y cada versión trae uno nuevo, así que la protección se perdería. Por eso el script antepone `shared/htaccess-staging` al `.htaccess` de cada versión (también al volver atrás): autenticación básica con excepción para `/.well-known/`, y `Header always set X-Robots-Tag "noindex, nofollow"` para las imágenes y los archivos estáticos. La plantilla `deploy/htaccess-staging.example` se versiona sin rutas reales.
  - **El archivo de contraseñas** lo crea el dueño con "Privacidad de directorios" sobre una carpeta vacía propia, `~/proteccion-inmobiliaria` (corregido el 2026-12-27). Proteger `~/inmobiliaria` escribiría un `.htaccess` en una carpeta superior del sitio, que se aplicaría a todo y no se quitaría en E8c.
  - **Con `APP_ENV=staging`**, `activate.sh` y `rollback.sh` no activan nada sin `shared/htaccess-staging` o si todavía tiene el marcador `<usuario>`.
  - **La plantilla usa `Satisfy any` y `Allow from env`.** Si LiteSpeed no los acepta (500, `/.well-known/` con contraseña o un sitio sin contraseña), la guía trae una variante solo con sintaxis de Apache 2.4 (`<RequireAny>` con `Require env` y `Require valid-user`). En E8a-5, LiteSpeed aceptó la plantilla: la variante no hizo falta.
- **Verificación (guía, punto 6 de `docs/despliegue.md`):**
  - sin credenciales, 401 en `/`, `/login` y `/up`;
  - `/.well-known/` responde 200 sin contraseña, comprobado con un archivo real: una dirección que no existe pasa a Laravel y ahí sí se pide contraseña;
  - `curl -sI` a `/login` dos veces: `x-litespeed-cache` nunca dice `hit`;
  - `curl -sI` a un archivo de `/build/` dice `immutable` y a una foto subida no.
- HSTS queda para E8c.

#### 7. opcache

- **Cuándo** (corregido el 2026-12-29): en E8b, después de importar y antes de la revisión del contenido, y solo si funcionó la prueba del cambio inmediato de versión (E8b, paso C: `rollback.sh` a rc.3 y de vuelta a rc.4), para tener al menos una semana con opcache antes de E8c. No antes: primero se mide sin él.
- **Configuración** (cPanel, "Seleccionar versión de PHP": extensión `opcache` y sus opciones; es de toda la cuenta): `validate_timestamps=1` (obligatorio por los otros sitios), `revalidate_freq=2`, `memory_consumption=128`, `interned_strings_buffer=16`, `max_accelerated_files=20000`, `enable_cli=0`.
- **Antes:** el dueño anota los otros sitios de la cuenta (el sitio del otro negocio en el dominio principal y la página anterior, con su `app.`, entre ellos) y, de cada uno, una página y una acción (un formulario o el ingreso); revisa que funcionen y mira su log de errores y "Uso de recursos" de CloudLinux.
- **Después:** la misma revisión en el momento, a las 24 horas y a las 72 horas. Si algo falla, se desmarca la extensión y todo vuelve como estaba.
- Se verifica en la página "Servidor" (desde la consola no se ve el opcache de la web).
- **Cambio de versión con el enlace simbólico** (corregido el 2026-12-29): cada proceso de PHP recuerda a qué carpeta apunta `current` (`realpath_cache_ttl`, 120 s por defecto), con opcache o sin él. En un ensayo local con cuatro procesos, la versión anterior siguió saliendo hasta que venció ese plazo; con `realpath_cache_ttl=0` los procesos llegaron a alternar entre las dos. Reiniciar PHP lo resolvió de inmediato. Por eso, desde rc.4 (propuesta aprobada el 2026-12-30), `activate.sh` y `rollback.sh` renuevan `~/.lsphp_restart.txt` justo después de cambiar `current`: LiteSpeed reinicia el PHP de toda la cuenta con la siguiente petición. Si no se puede escribir, avisan y terminan con código 3. Se despliega y se vuelve atrás en horas de poco movimiento, porque alcanza a los otros sitios. Descartados: `pkill lsphp` (corta de golpe el PHP de todos), `opcache_reset()` (exige una dirección pública) y `realpath_cache_ttl` (no se cambia desde la aplicación, y `0` significa que no vence). El CI comprueba cuándo se renueva el archivo; el reinicio real solo se ve en el hosting (puntos 4.1 y 4.2 de `docs/despliegue.md`). Las migraciones de una versión siguen siendo solo aditivas.

#### 8. Staging, `app:doctor`, página "Servidor" y cómo volver atrás

**Staging (E8a-1):** con `APP_ENV=staging`, `robots.txt` responde `Disallow: /` sin la línea `Sitemap:`; `X-Robots-Tag: noindex, nofollow` en toda respuesta (también las sin sesión); los comandos destructivos quedan bloqueados y las contraseñas se exigen fuertes, como en producción.

**`app:doctor` (E8a-2),** con el PHP de consola. Su salida se puede pegar en el chat: nunca muestra el dominio, rutas de la cuenta, usuarios ni contraseñas; solo "correcto", "falla" o "no comprobable" y el motivo. Termina con código distinto de 0 si algo falla.

- **PHP:** versión 8.3 y SAPI de consola (no php-cgi); las extensiones que piden los paquetes instalados (leídas de `vendor/composer/installed.json`) más `gd` con WebP (`imagewebp`), `exif` (sin ella, las fotos del celular no se enderezan) y `fileinfo`; `proc_open` y `symlink` disponibles; `memory_limit` frente al máximo de megapíxeles; límite de subida efectivo (`UploadLimit`: el menor entre `config/media.php`, `upload_max_filesize` y `post_max_size`) frente al configurado para fotos y video.
- **Herramientas (solo `--pre`):** existen `mysqldump` y `tar`.
- **Archivos:** `storage` y `bootstrap/cache` escribibles; `public/storage` apunta a la carpeta de medios; existe el manifiesto de `public/build`; no existen `public/hot` (Vite buscaría el servidor de desarrollo) ni `public/robots.txt` (el servidor web lo serviría antes que la ruta); el `.env` no lo leen otros; la versión según `RELEASE`.
- **Aplicación:** `APP_ENV` es `staging` o `production` y `APP_DEBUG` está apagado; hay `APP_KEY`; `APP_URL` es https, sin `localhost`, IP ni el valor de ejemplo (de ella salen el sitemap, Open Graph y el `canonical`); el correo no usa `log` ni `array` y el remitente no es de `example.com`; `LOG_LEVEL` es `info` o menor; la cookie de sesión es segura; la configuración está en caché.
- **Base de datos:** sesión en `+00:00`, modo estricto y `utf8mb4`; la base en `utf8mb4_unicode_ci` (se hizo el `ALTER DATABASE`); sin migraciones pendientes (en `--pre` es solo información); existen los triggers de los historiales; el usuario de la aplicación no tiene permisos de DDL (leído de `information_schema`, nunca con `SHOW GRANTS`, que incluye el hash de la contraseña).
- **Programador:** el latido y la cola (punto 5).
- **HTTP a sí mismo:** `APP_URL/up` responde 401 sin credenciales en staging; en producción, 200, sin `noindex` y sin `hit` de lscache. Si el servidor no puede consultarse a sí mismo, "no comprobable", nunca "correcto".
- `--pre` corre antes de activar una versión (desde la versión nueva), comprueba además las herramientas y omite lo que solo existe después: el enlace de `storage`, la configuración en caché, los triggers, el programador y el HTTP (en la primera instalación todavía no hay triggers ni cron).
- **Permisos del usuario de la aplicación:** acepta solo `SELECT`, `INSERT`, `UPDATE` y `DELETE`, más estricto que "sin DDL".
- **Agregados en E8a-3:** la contraseña del dueño fuera del `.env` (`DB_OWNER_PASSWORD` y `DB_OWNER_URL`) y la configuración en caché con permisos 600 (si otros la pueden leer, falla; si no existe, aviso).

**Página "Servidor" (E8a-2),** `/panel/servidor`: solo administrador (autoriza en cada petición), solo lectura, sin rutas de la cuenta, sin valores del `.env` y sin `phpinfo()`. Muestra el PHP de la web, que puede tener otra configuración que el de consola: versión y SAPI, extensiones requeridas (presentes o no), `gd` con WebP y `exif`, límite de subida efectivo frente al configurado, `memory_limit` y `max_execution_time`, opcache (activo o no, tasa de aciertos, memoria usada y libre, scripts en caché), si la petición llega como HTTPS y la versión según `RELEASE`.

**Volver atrás:**

- **Falla antes del cambio de `current`:** no pasó nada; el script sube el sitio si lo había bajado y borra la versión nueva.
- **La versión nueva se porta mal:** `deploy/rollback.sh` pide confirmación, vuelve a armar el `.htaccess` de la anterior con el `shared/htaccess-staging` de ese momento, corre `optimize`, devuelve `current` a ella, reinicia el PHP de la web (desde rc.4) y corre `app:doctor`. Segundos. El esquema queda como está: por eso las migraciones de una versión son solo aditivas (la versión anterior funciona con el esquema nuevo).
- **Una migración falla a medias** (en MariaDB, el DDL no es transaccional): el sitio queda en mantenimiento y no se improvisa. Se lee el log y se decide entre corregir con una versión nueva o restaurar la copia previa de `backups/` con el procedimiento de la guía, que se prueba en E8b junto con la restauración de las copias del hosting. Por eso, cada migración hace un solo cambio cuando se puede.

#### 9. Qué entra en el repositorio

- **Sí:** `deploy/` (`build.sh`, `common.sh`, `deploy.sh`, `activate.sh`, `rollback.sh`, `htaccess-staging.example`); `config/view.php` y `App\Support\CompiledViewPath` (vistas compiladas por versión, E8a-3); `.env.production.example`; exclusiones `export-ignore` en `.gitattributes`; job `deploy-smoke` en el CI; `.github/dependabot.yml` (composer, npm y github-actions, semanal y agrupado); `app:doctor`, el latido, los middleware de cabeceras, `public/.htaccess`, la página "Servidor" y sus pruebas; `docs/despliegue.md` (guía con marcadores, incluidas la nota de comprimir los videos con HandBrake, preset "Fast 720p30", y la de revisar disco e inodos antes de la importación); actualizaciones de `docs/database-users.md`, `CLAUDE.md`, `docs/pendientes.md` y este plan.
- **No:** el `.env` real, el archivo de contraseñas ni su ruta real; dominios, subdominios, proveedor, prefijo de cPanel, usuario de la cuenta e IP; los paquetes `.tar.gz` (su carpeta de salida va al `.gitignore`), las copias de la base y los logs.

**Pruebas:**

- E8a-1: staging bloquea comandos destructivos y exige contraseñas fuertes; `robots.txt` y `X-Robots-Tag` en staging y no en producción; la cabecera de lscache en páginas con y sin sesión; el latido del programador.
- E8a-2: cada chequeo de `app:doctor` con su caso de falla (la respuesta 401 simulada con `Http::fake`, "no comprobable" sin conexión); la salida no contiene `APP_URL`, rutas ni credenciales; la página "Servidor" solo para el administrador (editor, asesor e invitado no entran) y sin rutas ni valores del `.env`.
- E8a-3:
  - **`deploy-smoke` en el CI**, contra una MariaDB desechable: `shellcheck`; armado; primera instalación (el `.env` en 600, la configuración en caché en 600 y una copia de la base en `backups/`); segunda versión sin migraciones; un `--pre` que falla no cambia nada; vuelta atrás; tercera versión (quedan dos); la contraseña del dueño en el `.env` se rechaza; `~/.lsphp_restart.txt` se renueva al activar y al volver atrás, no se toca si falla antes del cambio y, si no se puede escribir, código 3 (desde rc.4); la salida no muestra rutas; la contraseña del dueño no queda en ningún archivo.
  - **En local, con PHP y `mysqldump` simulados:** los mismos casos, más una contraseña errada, Ctrl+C en la pregunta de la contraseña y una contraseña con comillas, `$`, `\` y `#`.
  - **Pruebas de la aplicación:** `CompiledViewPath` y los chequeos nuevos de `app:doctor`.

**Riesgos:** `Schedule::command` lanza un subproceso con `proc_open` (si estuviera deshabilitado, se pasa a `Schedule::call`/`Schedule::job`; lo comprueba `app:doctor`); cPanel podría no aceptar una raíz del documento que pasa por un enlace simbólico (descartado en E8a-5); 256 MB de memoria pueden no alcanzar para una foto de 40 megapíxeles; activar opcache afecta a toda la cuenta (punto 7); "Privacidad de directorios" reescribiría el `.htaccess` de una versión (por eso la protección va en `shared/`); AutoSSL debe poder validar `/.well-known/` con la protección puesta (comprobado en E8a-5, igual que `proc_open`).

**Usuario (E8a-5):** crea la base desechable, los usuarios, la cuenta de correo y el archivo de contraseñas; sube el paquete; completa `shared/.env`; ejecuta `deploy.sh`, `users:create` y `app:doctor`; crea el subdominio con su certificado y la línea del cron; revisa en el navegador (panel, doble factor, una foto de 40 megapíxeles, un video, el 401 sin credenciales y que `x-litespeed-cache` nunca diga `hit`); mira la página "Servidor"; anota el uso de disco e inodos.

#### Resultado de E8a-5 (2026-12-29)

**Terminada.** Con la base desechable y el subdominio de pruebas:

- **Primera instalación:** `v1.0.0-rc.2`, con 47 migraciones y los triggers creados por el usuario dueño; primer administrador, subdominio con raíz `inmobiliaria/current/public`, AutoSSL y cron. `app:doctor`: 0 fallas, cron al día y 401 sin credenciales. `v1.0.0-rc.1` no llegó a activarse (hallazgo 1).
- **Segunda versión y vuelta atrás:** `v1.0.0-rc.3`, sin migraciones y sin pedir la contraseña; `rollback.sh` a rc.2 y `rollback.sh v1.0.0-rc.3` para regresar. Los tres, con código 0.
- **Medios:** una foto grande (convertida a WebP) y un video de 20 MB subidos sin error.
- **Servidor:** bash 4.4.20; `mysqldump`, `tar`, `gzip` y `sha256sum`; `/dev/tty` para `read -s`; "Privacidad de directorios" fuera de `public_html`.
- **Respuestas web:**
  - la plantilla de la protección (variante A) funciona en LiteSpeed, y `/.well-known/` responde 200 sin contraseña;
  - lscache responde `no-cache`, nunca `hit`;
  - `/build/` con `immutable` y `noindex`; una foto subida con `max-age=604800`, sin `immutable` y con `noindex`.
- **Página "Servidor":** SAPI `litespeed`, límite de subida de 64M, HTTPS sí y opcache apagado (se activa en E8b).
- **Uso medido:** 24.988 archivos y 183 MB con dos versiones; la cuenta, en 90.160 de 250.000 archivos (36 %).

**Hallazgos** (los que cambian un paso ya están en `docs/despliegue.md`):

1. **El hosting no tiene `/dev/fd`** (CageFS). Corregido en `23d1da9`: sin sustitución de procesos, `MYSQL_PWD` con `--no-defaults` y un paso del CI que lo vigila.
2. **El PHP de consola escribe `error_log` en la carpeta de trabajo.** En el mismo commit, los scripts lo mandan a `shared/storage/logs/php-cli.log`.
3. **`mysqldump` con `--default-character-set=utf8mb4`** (`59482ac`): sin la opción, `--no-defaults` podía dejar la copia en un juego de caracteres menor y dañar los emojis. La rc.3 no traía migraciones, así que en el hosting la opción se estrena con la primera versión que migre (E8b).
4. **La carpeta personal no siempre es `/home/<usuario>`:** el cron y los comandos usan `$HOME`.
5. **"Share document root" viene marcada** al crear el subdominio, con la carpeta del dominio principal, y no se puede cambiar después: se desmarca antes de enviar.
6. **Subida por el Administrador de archivos:** se revisa que la ruta termine en `inmobiliaria/uploads`.
7. **Correo:** el dominio de la marca usa el correo del hosting (`MAIL_HOST` es `mail.<dominio-marca>` y el remitente, una cuenta de ese dominio). El hosting envía por MailChannels: el SPF debe incluir `include:relay.mailchannels.net`, y no se usa "Repair" de "Email Deliverability" sin revisar el SPF.
8. **AutoSSL deja `public/.well-known/acme-challenge`** dentro de la versión activa: es normal.
9. **Una contraseña pegada en `DB_OWNER_USERNAME`** da "Access denied" en `mysqldump`: la guía explica cómo revisar solo esa línea.

**Sigue E8b**, que incluye activar opcache (punto 7).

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
- **Foto del asesor** con el mismo `PhotoProcessor` de E2b-1: cuadrada (480 px, sin agrandar), WebP, sin EXIF, nombre aleatorio, una por petición. Se agrega después de guardar el perfil. (Desde E5d: vertical 4:5, de 800 × 1000, recortada desde arriba.)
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
- **Cronograma mes a mes (E5b-3):** en la ficha de una unidad disponible, debajo del plan en tres pasos, un bloque plegable "Ver el cronograma mes a mes" (`<details>`, sin JavaScript) con `InstallmentPlan::schedule()` (existe desde E2a; no cambia ninguna regla): la separación ("Al separar"), una fila por cuota con mes relativo ("Mes 1"…), concepto ("Cuota inicial 3 de 6", "Saldo 12 de 36") y valor, y el total, igual al precio. Nunca fechas de calendario: "Las fechas exactas se fijan al firmar". Si la separación cubre la inicial, el saldo empieza en el mes 1.
- **SEO (E5b-3):**
  - **URL absolutas desde `APP_URL`:** el `canonical`, `og:url`, el sitemap y `robots.txt` usan `App\Support\PublicUrl` (la ruta bajo `APP_URL`), nunca el host de la petición: un alias (www, la URL temporal de cPanel) no se cuela.
  - **Etiquetas meta** desde `layouts/site`: `description` (máximo unos 160 caracteres, en una línea), `canonical` (la URL sin parámetros), `og:type`, `og:site_name`, `og:locale` (`es_CO`), `og:title`, `og:description`, `og:url`, `og:image` (URL absoluta) y `twitter:card`. Ficha del proyecto: su descripción en texto plano (o "Proyecto en Municipio, Departamento") y la portada. Ficha de la unidad: tipo, código, área y proyecto, y el precio solo si se muestra; la portada del proyecto. Inicio, catálogo y política: el subtítulo de la portada y el logo, si hay.
  - **`noindex`:** el inicio y el catálogo con un filtro en la URL (`noindex, follow`; solo las claves de `App\Support\CatalogFilters`, así que `pagina` o `utm_*` no cuentan; el `canonical` es la página sin filtros); el panel y las pantallas de ingreso (`noindex, nofollow`, en `partials/head`).
  - **`/sitemap.xml`** (`SitemapController`): inicio, catálogo, la política si hay una publicada, los proyectos publicados y sus unidades disponibles o separadas (estado `available`), sin borradores ni unidades vendidas o bloqueadas. `lastmod` = `updated_at` (por eso `updated_at` entra en `Project::PUBLIC_COLUMNS` y `Unit::PUBLIC_COLUMNS`). Tres consultas fijas y `Cache-Control: public, max-age=3600`.
  - **`/robots.txt`** dinámico: `Disallow: /panel` y `Sitemap:` con la URL absoluta de `APP_URL` (ningún dominio en el repositorio). Se borró `public/robots.txt` (ver la guía de E8a).
  - `sitemap.xml` y `robots.txt` no abren sesión ni ponen cookies (`SitemapController::STATELESS`), y conservan `Referrer-Policy`.
- **Política de tratamiento de datos (E5b-2):**
  - **Tabla `privacy_policies`:** `version` (único, CHECK ≥ 1), `body` (Markdown), `published_at` (UTC; vacío = borrador), `created_by` y `published_by` (FK `users`, `restrict`; CHECK: publicada y quién publicó van juntas; publicada exige texto), `timestamps()`. Un solo borrador a la vez: columna generada `draft_slot` (1 si es borrador, NULL si no) con índice único. Dos triggers rechazan UPDATE y DELETE de una versión publicada: no se edita, no se borra y no se despublica.
  - **Panel `/panel/politica-de-datos`** ("Política de datos", solo admin con `PrivacyPolicyPolicy`): lista de versiones (vigente, reemplazada o borrador, con fecha y quién publicó); "Nueva versión" crea el borrador con el número siguiente y el texto vigente; se edita con vista previa; "Publicar" pide confirmación ("Una versión publicada no se puede editar ni borrar") y publica el texto en pantalla; el borrador también se borra. Las acciones bloquean el borrador (`LockPrivacyPolicyDraft`) y rechazan una versión ya publicada.
  - **Página pública `/politica-de-datos`:** la vigente (`PrivacyPolicy::current()`, la última publicada) con "Versión N, publicada el {fecha en Bogotá}", el texto con `App\Support\SafeMarkdown` (lo mismo que ya hacía `descriptionHtml()`: sin HTML, sin enlaces inseguros; y, por decisión del 2026-12-08, sin imágenes, ni aquí ni en las descripciones de proyectos: cargarían contenido de terceros sin clic, así que queda solo su texto alternativo como texto plano) y la sección fija "Servicios de terceros que se activan con un clic" (OpenStreetMap, YouTube y Vimeo, WhatsApp; fuentes propias, sin analítica, solo cookies técnicas). Sin versión publicada: 404 y el pie no muestra el enlace "Política de tratamiento de datos".
- **Pruebas:** las de `InstallmentPlan` ya existen (E2a); el simulador muestra el plan calculado con las condiciones del proyecto y no ofrece elegir; el enlace de WhatsApp lleva el número y el texto correctos; sitemap solo con lo publicado; una versión publicada no se puede editar.

### E5c-1 — Datos nuevos del proyecto

- **Tabla `projects`** (migración `2026_12_09_010000_add_listing_details_to_projects_table`): `summary` (hasta 280 caracteres, texto simple en una línea), `deed_type` (`individual`, `in_process`, `other`; `App\Enums\DeedType`) y `deed_type_other` (solo con `other`, y obligatorio con él), `subdivision_license_number`, `subdivision_license_date` (`date`, fecha de calendario: `Format::calendarDate`), `brochure_path` y `brochure_kilobytes`, `masterplan_path`, `masterplan_thumb_path`, `masterplan_width` y `masterplan_height`. CHECK: tipo de escritura válido, texto de "otra" a la par del tipo (con `COALESCE`, porque un CHECK que da NULL pasa), brochure completo y masterplan completo.
- **Tablas nuevas** (FK `restrict`, como los proyectos, que nunca se borran):
  - `project_services`: `service` de una lista fija (agua, energía, vías internas, alcantarillado, internet y gas; `App\Enums\ProjectServiceType`, con su ícono de Lucide), `detail` opcional (160), único por proyecto y servicio.
  - `project_travel_times`: `place` (80), `minutes` (CHECK de 1 a 1.440), `sort_order` (CHECK de 1 a 8, único por proyecto).
  - `project_price_inclusions` ("El precio incluye"): `label` (120), `sort_order` (CHECK de 1 a 8, único por proyecto).
- **Permisos:** resumen, servicios, tiempos de llegada, brochure y masterplan los cambian el administrador y el editor (`ProjectPolicy::update`); los datos jurídicos (escritura, licencia y "El precio incluye") solo el administrador (`ProjectPolicy::manageLegalInfo`): el formulario no se los muestra a nadie más y lo que envíe otro rol se ignora. En la ficha del panel los ven todos los roles (son públicos).
- **Formulario del proyecto:** resumen con contador, servicios (casilla y detalle), tiempos de llegada (hasta 8, ordenables) y, para el administrador, "Datos jurídicos". Todo se guarda en la misma transacción que el proyecto (`SaveProject`, `SetProjectServices`, `SetProjectTravelTimes`, `SaveProjectLegalInfo`).
- **Brochure** (`SetProjectBrochure`, `RemoveProjectBrochure`): PDF validado por contenido (`%PDF-` al inicio y tipo real `application/pdf`, sin importar el nombre), tamaño desde `config/media.php` (`media.brochure.max_kilobytes`, 10 MB) y `UploadLimit`, en el disco privado `media.brochure.disk` (`local`, nunca bajo `public/`) con nombre aleatorio. El sitio lo ofrece con "Descargar brochure" en `/proyectos/{slug}/brochure` (ruta `site.brochure`), solo de proyectos publicados: `Content-Disposition: attachment; filename=brochure-{slug}.pdf`, `Content-Type: application/pdf` y `X-Content-Type-Options: nosniff`; nunca se abre en el navegador. `brochure_path` no está en `Project::PUBLIC_COLUMNS` (sí `brochure_kilobytes`, que dice si hay uno).
- **Masterplan** (`SetProjectMasterplan`, `RemoveProjectMasterplan`): imagen con `PhotoProcessor` (como las fotos: sin EXIF, WebP), de 2.560 px de ancho y miniatura de 960 (`media.masterplan`). En el sitio, la miniatura y, tras un clic, la imagen grande en un `<dialog>`.
- Los archivos nuevos se borran si falla el guardado y los anteriores, después de guardar.
- **Tamaño de los lotes:** se calcula de las unidades a la venta (`Unit::forSale()`), mínimo y máximo de `area_m2` en la misma consulta de la ficha y con subconsultas en el catálogo: "Lotes de X a Y m²" si todas son lotes, "De X a Y m²" si no, una sola medida si son iguales, y nada sin unidades a la venta (`Format::lotSizes`).
- **Filtro por tamaño del catálogo:** rangos en `config/catalog.php` (iniciales: hasta 300, de 300 a 600, de 600 a 1.000 y más de 1.000 m²; `App\Support\LotSizeRange`), clave `tamano` en la URL (también en `CatalogFilters::KEYS`). Va en el mismo `whereHas` de las unidades a la venta: una misma unidad debe cumplir tamaño, tipo y precio.
- **Ficha pública del proyecto** (con el estilo actual; el diseño v2 llega en E5c-3): resumen, tamaño de los lotes, servicios, "Seguridad jurídica" (escritura, licencia, "El precio incluye"), masterplan, tiempos de llegada (`Format::duration`) y "Descargar brochure". Cada bloque solo con datos. Las tarjetas del catálogo muestran el resumen y el tamaño de los lotes.
- **Pruebas:** CHECK de las tablas; cada bloque con y sin datos; el editor no cambia los datos jurídicos; PDF falso, renombrado o pesado rechazado; ruta del brochure (404 de borrador, sin brochure o sin archivo; encabezados de descarga); masterplan sin EXIF; tamaño solo de unidades a la venta; el filtro por tamaño exige que la misma unidad cumpla tamaño, tipo y precio; el número de consultas del catálogo y de la ficha no crece con los proyectos.

### E6 — Solicitudes de visita (con E5c, desde el 2026-12-08)

- **Tabla `leads`** (migración `2026_12_09_020000_create_leads_table`): `project_id` (FK `restrict`, obligatorio), `unit_id` (FK `restrict`, opcional), `name` (120), `phone` (celular, CHECK `+573` y nueve dígitos), `email` (opcional), `preference` (`this_weekend`, `weekdays`, `call_me`; `App\Enums\VisitPreference`), `message` (1000, opcional), `status` (`new`, `contacted`, `closed`; `App\Enums\LeadStatus`), `assigned_user_id` (FK `users`, `nullOnDelete`), `privacy_policy_id` (FK `restrict`: la versión aceptada) y `privacy_accepted_at`, `last_activity_at` (`dateTime`), `timestamps()`. **Sin IP** (cambio sobre el plan original, aprobado al planear E5c): la IP solo alimenta el límite de envíos.
- **Historial `lead_events`** (`2026_12_09_020100_create_lead_events_table`): `received`, `repeated`, `assigned`, `status_changed` (con el estado nuevo) y `note_added`; usuario (NULL solo en lo que hace el visitante o el sistema) y nota (obligatoria en cambios de estado y notas). Solo inserción con triggers, y FK `cascadeOnDelete`: MariaDB no dispara triggers en las cascadas, así que se borra solo con su solicitud.
- **Formulario "Agende su visita"** (`site.visit-request`) en las fichas del proyecto y de la unidad; sin proyecto (para el inicio, E5c-2) ofrece los publicados. Nombre, celular (`ColombianPhone`, solo celular), correo opcional, preferencia, mensaje opcional y la casilla de la política vigente, con enlace. Sin política publicada, no aparece. Si la política cambió desde que se abrió el formulario, se rechaza el envío y se pide aceptar la nueva.
- **Antispam sin terceros:** campo trampa y tiempo mínimo de 3 segundos (`openedAt` bloqueado por Livewire) descartan en silencio y muestran el mismo "Gracias"; límite de 3 envíos cada 10 minutos y 10 por día por visitante (`App\Support\VisitRequestLimiter`, `config/leads.php`), con una llave que es un HMAC de la IP con `app.key` (la caché de producción puede ser la base de datos); el mismo celular para el mismo proyecto en 24 horas se suma a la solicitud existente (evento `repeated`).
- **Asignación:** al primer asesor del proyecto (en el orden del proyecto) con cuenta activa de asesor; si no hay, queda sin asignar. El administrador reasigna solo a asesores activos. Las solicitudes de un asesor desactivado siguen asignadas a él y el panel lo marca ("Desactivado", o "Ya no es asesor" si cambió de rol) para reasignarlas; el detalle vuelve a autorizar en cada petición; las cuentas no se borran, y si alguien lo intentara desde la base, el historial (FK `restrict`) lo impide.
- **Avisos** (`NewLeadNotification`, en cola): al correo general de los ajustes (interno) y al asesor asignado; al reasignar, al asesor nuevo. Llevan proyecto (y unidad), nombre, celular, preferencia y enlace al panel; nunca el mensaje ni el correo del visitante. Sin destinatarios, la solicitud queda solo en el panel. La cola corre desde `schedule:run` (`queue:work --stop-when-empty --max-time=50`, cada minuto, sin solaparse); esto también procesa las invitaciones de usuarios.
- **Panel "Solicitudes"** (`/panel/solicitudes`): el administrador ve todas (filtros por estado, proyecto y asesor, también "Sin asignar"); el asesor, solo las suyas; el editor no entra. Detalle con WhatsApp y `tel:`, la versión de la política aceptada, cambio de estado con nota, notas e historial; el administrador asigna y elimina (a pedido del titular, con motivo que queda en el log sin datos del visitante). Cada acción autoriza por su cuenta (`LeadPolicy`).
- **Conservación:** `leads:purge` borra fila por fila (bloqueada y comprobada otra vez), con su historial, las que llevan 24 meses sin movimiento (`last_activity_at`, que mueven el estado, las notas, la asignación y una solicitud repetida); diario a las 03:00 en Bogotá.
- **Pruebas:** CHECK e historial de solo inserción, borrado en cascada; una versión de la política con solicitudes no se borra; consentimiento, versión y fecha; sin política no hay formulario; política cambiada en medio; campo trampa y envío rápido; límite por visitante y llave sin la IP; duplicado en 24 horas; asignación automática; avisos en cola sin mensaje ni correo; privacidad por rol y por acción; serialización sin datos personales; `leads:purge` y su horario.

### E5c-2 — Encabezado, inicio y catálogo según el diseño v2 (plan aprobado el 2026-12-08)

Los puntos que el plan del 2026-12-08 dejó abiertos los decidió el dueño del producto el 2026-12-12; abajo ya figuran como decididos.

- **Principios del diseño v2** (valen para E5c-2 y E5c-3): la marca actual, con las mismas fuentes y colores, sin serif ni paleta nueva; imagen protagonista; títulos muy grandes (h1 de 72 a 84 px en escritorio y de 38 px en el celular); mucho aire; líneas finas en vez de cajas con borde; un solo acento por pantalla, el azul principal, en acciones y precios (el verde de marca, solo en superficies y títulos grandes); microinteracciones suaves (zoom leve de la foto de las tarjetas, elevación de las tarjetas de lotes) que se apagan con `prefers-reduced-motion`. Todo dentro de `<x-site.container>`, con componentes propios en `resources/views/components/site/` y sin librerías nuevas (CSS, Alpine y `<dialog>`).
- **Tabla `site_settings`** (migración `add_featured_project_to_site_settings`, la aplica el dueño del producto): columna `featured_project_id`, FK a `projects`, opcional, `restrict` (los proyectos nunca se borran). E5c-2b la reemplaza por la marca "Destacado" de cada proyecto y la quita.
- **Proyecto destacado:** lo elige el administrador en "Sitio web" (`/panel/sitio`, `SiteSettingPolicy`), entre los publicados. Si no eligió ninguno, o el elegido ya no está publicado, sale el último publicado (`published_at` más reciente). Se lee con `Project::forPublicSite()`. Sin ningún proyecto publicado, el inicio muestra el título sin la portada (y sin el buscador, que no tendría qué buscar).
- **Encabezado** (todas las páginas del sitio): logo, menú y botón "Agendar visita" con fondo noche. El menú lleva los enlaces de hoy con "Inicio" primero (Inicio, Proyectos, Cómo comprar, Contacto; decisión del 2026-12-12), en escritorio y en el celular, y el logo sigue llevando al inicio. Marca la página actual con `aria-current="page"` y un subrayado en el azul de acento: solo Inicio y Proyectos ("Cómo comprar" y "Contacto" son anclas y no se marcan). El botón existe solo con una política de datos publicada (`PrivacyPolicy::current()`), igual que el formulario de E6, y solo si tiene un formulario al que llegar (sin proyectos publicados, el inicio no lo tiene).
  - En las fichas del proyecto y de la unidad lleva al formulario de la misma página.
  - En el resto del sitio (inicio, catálogo y política) lleva al bloque "Camine el terreno antes de decidir" del inicio, con el formulario en modo selector de proyecto (decisión 4 del plan).
- **Inicio:**
  - **Encabezado de la página:** título grande a la izquierda (el de "Sitio web", con su parte resaltada) y el subtítulo a la derecha.
  - **Portada:** la del proyecto destacado, a todo el ancho y con radio de 28 px.
  - **Buscador:** una barra en píldora que flota sobre el borde inferior de la portada, con tres campos:
    - ubicación: un selector de los departamentos y municipios que tienen proyectos publicados, que llena `departamento` o `municipio`;
    - tamaño del lote: los mismos rangos del catálogo, leídos de `config/catalog.php` (`tamano`; hoy hasta 300, de 300 a 600, de 600 a 1.000 y más de 1.000 m²);
    - presupuesto: una lista de valores en `config/catalog.php` (`budgets`, como `lot_sizes`): hasta $ 60.000.000, hasta $ 100.000.000, hasta $ 150.000.000, hasta $ 250.000.000 y más de $ 250.000.000 (`App\Support\BudgetRange`). A diferencia de `tamano`, que son franjas, cada "Hasta $ X" es acumulado: incluye todo lo que cuesta X o menos (quien tiene 100 millones también ve los lotes de 50). Solo "Más de $ 250.000.000" va desde ese valor hacia arriba, sin incluirlo: una unidad de exactamente $ 250.000.000 sale en "Hasta $ 250.000.000". Un valor desconocido, o la clave vieja `precio_hasta`, se ignora sin error: el catálogo sale sin ese filtro. El filtro de precio del catálogo usa la misma lista: hoy es una lista fija de siete topes escrita en el código (`precio_hasta`), que no puede expresar "más de", así que la clave de la URL pasa a ser `presupuesto`, con el mismo formato de `tamano` (`-60000000`, `250000000-`). El sitio aún no está publicado, así que no hay enlaces viejos con `precio_hasta`.

    Envía un formulario GET al catálogo, con las mismas claves en español de la URL, así que el resultado es un catálogo filtrado (`noindex, follow`, como hoy). En el celular, los tres campos se apilan; el detalle se ajusta en la revisión en el navegador.
  - **Franja de cifras de confianza:** de los ajustes del sitio (`site_figures`). Sin cifras, no aparece.
  - **Tarjetas de proyecto:** 6 (los últimos publicados) y el enlace "Ver todos los proyectos" al catálogo. El inicio deja de llevar el catálogo con filtros: buscar es tarea del buscador y del catálogo.
  - **"Comprar su lote en tres pasos":** 01/02/03, con una línea fina arriba de cada paso. El paso 2 nombra la visita: "Visite el terreno o escríbanos por WhatsApp", con los textos en el tono de "usted".
  - **"Camine el terreno antes de decidir":** "Agendar visita" (el formulario de E6 en modo selector, solo con política publicada) y WhatsApp (el general). El botón flotante se oculta también mientras este bloque está a la vista, como con el pie: nunca dos WhatsApp visibles a la vez. Sin política publicada, queda solo WhatsApp; sin política ni WhatsApp general, el bloque no aparece. **Cambio de decisión (2026-12-13, E5d):** el botón flotante del inicio y del catálogo queda solo desde 640 px; por debajo, lo reemplaza la barra fija de las fichas (`x-site.mobile-bar`) con "Agendar visita" y el WhatsApp general, porque "Agendar visita" no cabe en el encabezado de ningún celular (ver "Ajustes de E5d tras la revisión en pantalla").
- **Tarjetas de proyecto** (inicio y catálogo): sin borde, foto 4:3 (miniatura, `loading="lazy"`, ancho y alto fijos; la primera tarjeta del catálogo, que es la primera imagen a la vista, carga con `fetchpriority="high"` en vez de `lazy`, decisión del 2026-12-12), zona · municipio, nombre, amenidades, "Lotes de X a Y m²" (`Format::lotSizes`), "Desde $ X" y "N disponibles" (`Unit::forSale()`).
  - **Amenidades destacadas** (decisión del 2026-12-12: son de lo que más atrae al comprador): justo debajo del nombre, antes del resumen, el tamaño y el precio. Etiquetas con ícono y nombre sobre fondo arena suave, legibles y más visibles que el texto normal, pero sin el azul de las acciones (el acento sigue siendo de las acciones, como el envío de "Agende su visita", y de los precios; el botón "Agendar visita" del encabezado va en noche, decisión del 2026-12-12). Hasta 4, solo las listas o en construcción (`AmenityStatus::countsForFilter()`); si hay más, "+N más". Al pasar el cursor, la foto se acerca levemente; sin animación con `prefers-reduced-motion`. El resumen de E5c-1 va debajo del nombre, en 2 líneas como máximo.
- **Pie** (decisión del 2026-12-12): al final, en letra pequeña, un enlace discreto "Acceso para asesores" a la pantalla de ingreso (`login`). No va en el menú.
- **Catálogo:** las tarjetas nuevas y los filtros de hoy con el estilo v2 (mismas claves en la URL, mismo número fijo de consultas). Sin otros cambios de disposición; el filtro de precio pasa a la lista de presupuestos (`presupuesto`).
- **Rendimiento:** el proyecto destacado y los selectores del buscador suman pocas consultas fijas: la ubicación, con una consulta agregada de municipios con proyectos publicados; el tamaño, de la configuración. Las pruebas de conteo de consultas del inicio y del catálogo lo vigilan.
- **Pruebas:**
  - el proyecto destacado y su respaldo: sin elegir, elegido y luego despublicado (sale el último publicado), y uno en borrador nunca sale;
  - solo el administrador lo cambia, y solo a un proyecto publicado; uno que se despublicó se avisa en el panel;
  - el buscador ofrece solo ubicaciones con proyectos publicados y los rangos y presupuestos de `config/catalog.php`, y lleva al catálogo con las claves correctas;
  - el presupuesto es acumulado (un proyecto con una unidad de 50 millones aparece con "Hasta $ 100.000.000") y "Más de" es un piso; un valor desconocido o la clave vieja `precio_hasta` se ignoran;
  - las tarjetas muestran hasta 4 amenidades (listas o en obra) debajo del nombre, y "+N más" si hay más;
  - el botón "Agendar visita" del encabezado y el bloque del inicio no aparecen sin política publicada, y sí con ella;
  - el menú empieza con "Inicio" y marca solo la página actual (Inicio en el inicio, Proyectos en el catálogo, ninguna en las fichas); el pie lleva "Acceso para asesores" y el menú no;
  - sin cifras, no hay franja;
  - las tarjetas muestran tamaño, "desde" y disponibles solo de unidades a la venta;
  - el número de consultas no crece con los proyectos;
  - las pruebas actuales del sitio (por `data-test`) siguen pasando.
- **Revisión en el navegador** (escritorio y celular) antes del commit: márgenes, tamaños y la barra en píldora sobre la foto, que las pruebas no ven.

### E5c-2b — Orden manual de los proyectos y varios destacados (plan aprobado el 2026-12-12)

Requerimiento nuevo del dueño del producto, antes de E5c-3: el administrador ordena los proyectos a mano y marca hasta 5 como destacados, que rotan en la portada del inicio. Reemplaza el proyecto destacado único de E5c-2 (`site_settings.featured_project_id`). Decisiones del 2026-12-12: un borrador se puede destacar; el carrusel lleva botón de pausa y reproducción; el intervalo es de 7 segundos; se agregan el deslizamiento con el dedo y los botones "Subir" y "Bajar".

- **Migraciones** (nuevas; las ya aplicadas no se editan; las aplica el dueño del producto):
  - `2026_12_13_010000_add_site_order_to_projects`: `projects.sort_order` (entero sin signo, obligatorio, con índice, como el de las amenidades). Numera los proyectos existentes en el orden que el sitio mostraba hasta hoy: primero los publicados, del más reciente al más antiguo (`published_at` y luego `id`, descendentes), y después los borradores en el orden en que se crearon. Así el sitio no cambia al aplicarla.
  - `2026_12_13_020000_move_featured_project_to_projects`: `projects.featured_slot` (opcional, de 1 a 5, índice único y CHECK `projects_featured_slot_valid`). Pasa el destacado de hoy (`site_settings.featured_project_id`) a la posición 1 y luego quita esa columna con su FK. El `down` la vuelve a crear (FK `restrict`) con el primer destacado del orden manual y quita `featured_slot`.
  - El paso de datos de cada una (numerar y pasar el destacado) es un método público de la migración, para que una prueba lo ejecute: las pruebas corren sobre un esquema ya migrado y el usuario de la aplicación no puede alterar tablas. Después de aplicarlas, una consulta de solo lectura en la base local confirma que el destacado de hoy quedó marcado.
- **Límite de 5 destacados:** un CHECK no puede contar filas, así que la marca es un cupo con posición: `featured_slot` de 1 a 5, único, con CHECK. La base no admite un sexto, ni desde phpMyAdmin (como `site_figures`). La posición no ordena nada: solo ocupa el cupo; la portada sigue el orden manual.
  - `App\Actions\Projects\SetProjectFeatured` toma la primera posición libre. Sin ninguna: "Ya hay 5 proyectos destacados: quite uno antes de destacar otro." Si dos administradores chocan en la misma posición (1062): "Otro administrador acaba de cambiar los destacados. Intente de nuevo." Quitar la marca libera la posición.
  - Un borrador se puede destacar (decisión 1): ocupa cupo, nunca sale en el sitio y la pantalla lo indica ("Borrador: no se ve en el sitio"). Despublicar un destacado no le quita la marca: al volver a publicarlo, vuelve a la portada.
- **Panel, "Orden en el sitio"** (`/panel/proyectos/orden`, ruta `projects.arrange`, registrada antes de `proyectos/{project}`): solo el administrador (`ProjectPolicy::arrange`); se llega desde la lista de proyectos (el enlace solo lo ve el administrador) y desde "Sitio web".
  - La lista de proyectos del panel va paginada y con buscador, así que no sirve para arrastrar. Esta pantalla muestra todos los proyectos, sin paginar, en el orden manual y con su estado. Los borradores también tienen su lugar: al publicarse salen en esa posición.
  - **Arrastrar** con `wire:sort`, como los tiempos de llegada. Aquí no hay formulario: cada vez que se suelta un proyecto se guarda, como en el catálogo de amenidades.
  - **"Subir" y "Bajar"** en cada fila (agregado b): botones accesibles con teclado y con nombre ("Subir Nombre del proyecto", "Bajar Nombre del proyecto"). El primero no tiene "Subir" y el último no tiene "Bajar". Tras mover, el foco sigue en la fila movida (en el mismo botón o, si ya no existe, en el otro) y un mensaje para lectores de pantalla dice la nueva posición.
  - Arrastrar y los botones usan la misma acción, `App\Actions\Projects\MoveProject`, como `MoveAmenity`: bloquea la lista completa y la renumera. Mueve a una posición al arrastrar, o un lugar arriba o abajo con los botones, calculado sobre la lista ya bloqueada.
  - **Casilla "Destacado"** en cada fila y un contador "N de 5".
  - Ni el orden ni la marca cambian `updated_at` (de él sale el `lastmod` del sitemap, y la página del proyecto no cambió).
  - Un proyecto nuevo queda al final: `SaveProject` le da el número siguiente al mayor, como `SaveAmenity`. La importación de E7 debe hacer lo mismo.
  - Cada acción autoriza por su cuenta.
  - "Sitio web": se quitan el selector "Proyecto destacado" y su aviso; queda una línea con el enlace a "Orden en el sitio".
- **Sitio público:**
  - El catálogo (con y sin filtros) y las 6 tarjetas del inicio van en el orden manual (`sort_order` y luego `id`), siempre solo publicados (`Project::forPublicSite()`). Las tarjetas del inicio son las 6 primeras del orden y pueden repetir a los destacados.
  - Portada: los destacados publicados, en el orden manual. Sin destacados, el primer publicado del orden; sin publicados, solo el título, como en E5c-2. `SiteSetting::coverProject()` se reemplaza por `Project::homeCovers()`.
  - Número fijo de consultas: los destacados en una consulta, con portada y municipio cargados por adelantado; la de respaldo, solo si no hay destacados.
- **Carrusel de la portada** (Alpine y CSS, sin librerías: componente `x-site.home-cover` y `coverCarousel` en `resources/js`, como `hideWhenVisible`):
  - Diapositivas apiladas en la misma celda, con fundido; cada una con su foto y la etiqueta con el nombre del proyecto. El buscador queda fuera del carrusel, fijo encima.
  - Avance automático cada 7 segundos (decisión 3). Se pausa mientras el mouse está encima (no el dedo: un toque también simula el mouse), mientras el foco del teclado está dentro (`:focus-visible`) y mientras la pestaña no está a la vista (también si la página se abrió en una pestaña de fondo).
  - Puntos para elegir (botones con nombre: "Ver 2 de 3: Nombre del proyecto"; el actual, marcado).
  - Botón de pausa y reproducción visible (decisión 2, WCAG 2.2.2: lo que se mueve solo por más de 5 segundos debe poder detenerse, y pausar al pasar el mouse o al enfocar no sirve en el celular ni con un lector de pantalla).
  - Tocar la foto, elegir un punto o deslizar detienen el avance automático hasta que se pulse "Reproducir", que lo reanuda aunque el mouse o el foco sigan dentro: el visitante lo pidió.
  - **Deslizar con el dedo** (agregado a): hacia la izquierda pasa a la siguiente y hacia la derecha a la anterior, con Alpine y eventos táctiles pasivos. El área lleva `touch-action: pan-y`, así que el desplazamiento vertical de la página sigue siendo del navegador: solo cuenta un gesto claramente horizontal.
  - Con `prefers-reduced-motion`, sin fundido y detenido desde el inicio: solo avanza si el visitante pulsa "Reproducir". Los puntos, los botones y el deslizamiento siguen funcionando.
  - Lectores de pantalla: región con `aria-roledescription` "carrusel" y `aria-label` "Proyectos destacados"; cada diapositiva, un grupo "2 de 3"; las que no se ven, con `inert`; `aria-live` "off" mientras rota y "polite" cuando está detenido, así que solo se anuncia el cambio que hace el usuario.
  - Fotos: solo la primera con `fetchpriority="high"`. Las diapositivas apiladas están todas a la vista, así que `loading="lazy"` no las retrasaría: las demás reciben su dirección después de que la página termina de cargar, una antes de mostrarse. Sin JavaScript se ve solo la primera.
  - Con un solo destacado no rota: sin puntos ni botón.
- **Pruebas:**
  - el orden manual en el inicio y en el catálogo, con y sin filtros; un proyecto nuevo queda al final; mover renumera; un borrador conserva su lugar;
  - "Subir" y "Bajar" mueven un lugar con `MoveProject`; el primero no tiene "Subir" y el último no tiene "Bajar"; los botones tienen nombre;
  - solo el administrador: la pantalla y cada acción (arrastrar, subir, bajar, marcar), también si la sesión cambia de manos después de abrirla; el editor y el asesor reciben 403;
  - el sexto destacado se rechaza con su mensaje; la base rechaza una sexta posición, una fuera de 1 a 5 y una repetida;
  - la portada: los destacados en el orden manual; un borrador destacado nunca sale; con uno solo, sin controles; sin destacados, el primero del orden; sin publicados, solo el título; solo la primera foto con prioridad alta;
  - ni el orden ni la marca cambian `updated_at`;
  - el número de consultas no crece (1 y 5 destacados; 3 y 12 proyectos);
  - el paso de datos de las migraciones: la numeración sigue el orden de antes; el destacado anterior queda en la posición 1 (también un borrador) y sin destacado no se marca nada;
  - las pruebas de E5c-2 que cambian: "los últimos 6 publicados" pasa a "los 6 primeros del orden manual", y las del selector de destacado se reemplazan por estas.
- **Revisión en el navegador** (escritorio y celular): el carrusel (avance, pausa, puntos, deslizar sin trabar el desplazamiento vertical, movimiento reducido) y "Orden en el sitio" (arrastrar y los botones con teclado).

### E5c-3 — Fichas del proyecto y de la unidad según el diseño v2 (plan aprobado el 2026-12-08)

Mismos principios que E5c-2. No agrega tablas ni migraciones: usa los datos de E5c-1, E5b y E6. Cada bloque aparece solo si tiene datos, y sin datos tampoco aparece su título.

Decisiones del 2026-12-12, al empezar E5c-3 (aprobadas por el dueño del producto; abajo ya figuran en su bloque):

1. **Filtros de los lotes:** píldoras "Todos | Disponibles" (`estado`) y el interruptor "Por tamaño" (`orden=tamano`), que ordena de menor a mayor área y se combina con cualquiera de las dos. El selector de tipo (`tipo`) sigue solo con más de un tipo. La URL sigue aceptando los valores viejos de `estado` (`reserved`, `sold`, `unavailable`), aunque la pantalla ya no los ofrezca.
2. **Video:** bloque propio después del resumen y antes de servicios; el reproductor, solo tras el clic, como hoy.
3. **Barra del celular:** se oculta mientras esté a la vista cualquier bloque con WhatsApp (la cabecera del proyecto, los asesores, "¿Este es su lote?" y el pie), no solo el pie.
4. **Foto de la ficha de la unidad:** la portada del proyecto; en el celular, a todo el ancho con la lámina encima, y en escritorio, una franja más baja que la del proyecto. Sin portada, ni foto ni lámina.
5. **Casos sin datos:** sin resumen, la descripción se muestra abierta, sin `<details>`; sin descripción, solo el resumen. Con 0 disponibles, la franja técnica dice "Sin unidades disponibles" y omite "Desde", y "Agendar visita" sigue apareciendo (con política publicada): el interesado puede querer conocer el proyecto o quedar en lista.

Precisiones de la construcción (2026-12-12, tras la revisión de cumplimiento):

- "Disponibles" siempre tiene valor (un número o "Sin unidades disponibles"), así que la franja técnica siempre aparece.
- Sin datos tampoco aparecen: el bloque de lotes de un proyecto sin unidades; el de asesores sin asesores públicos ni WhatsApp general (se quita el aviso "Pronto encontrará aquí…"); y "¿Este es su lote?" sin política publicada ni WhatsApp, cuyo texto nombra solo los canales que hay.
- En una unidad que no está disponible, "¿Este es su lote?" se llama "¿Busca un lote en este proyecto?" y pregunta por las otras unidades del proyecto.
- El WhatsApp de la cabecera, de la barra y de "¿Este es su lote?" es el del primer asesor público del proyecto **que tenga WhatsApp** o, sin él, el general (como en las fichas de hoy).
- La foto a todo el ancho del celular es la única parte de las fichas que va fuera de `<x-site.container>`.

Ajuste del 2026-12-13, tras la revisión en el navegador del dueño del producto: en escritorio, en las dos fichas, solo el bloque de visita queda fijo al bajar.

- **Ficha del proyecto:** la columna lateral lleva solo "Agende su visita" (fondo noche). Las condiciones de venta y los asesores pasan a la columna principal, después de los lotes y antes de "Seguridad jurídica".
- **Ficha de la unidad:** la columna lateral lleva solo "¿Este es su lote?" (WhatsApp y formulario). Los asesores y "Volver al proyecto" van después de las dos columnas, a todo el ancho. Así, en el celular, "¿Este es su lote?" sale justo después del plan de pagos y de "El precio incluye", antes de los asesores, y "Volver al proyecto" queda al final. Es el orden real del documento, sin clases `order-*`: lo que se ve primero es también lo que alcanzan primero el teclado y los lectores de pantalla.
- El bloque lateral se fija con `stickyIfFits`: si no cabe en la pantalla, no se fija.
- Sin política publicada, la columna lateral muestra lo que quede (en la unidad, el WhatsApp de "¿Este es su lote?"); si queda vacía, no existe y la columna principal ocupa todo el ancho.
- En el celular no cambia el diseño: los bloques siguen el orden del documento y la barra fija se mantiene. Los asesores conservan su id `asesores`, así que la barra se sigue ocultando con ellos.

- **Ruta de navegación** (breadcrumb; decisión del 2026-12-12) en las dos fichas: Inicio › Proyectos › Proyecto › Lote (la unidad); en la ficha del proyecto termina en el proyecto.
  - Marcado accesible: `<nav>` con `aria-label` y una lista ordenada; el último elemento, la página actual, con `aria-current="page"` y sin enlace; los separadores, ocultos para los lectores de pantalla.
  - Datos estructurados `BreadcrumbList` (JSON-LD) con los mismos elementos en el mismo orden y las URL de `App\Support\PublicUrl` (de `APP_URL`, como el `canonical`; nunca del host de la petición).
  - En el menú, "Proyectos" se resalta en las dos fichas con el mismo subrayado de la página actual, pero con `aria-current="true"` (sección actual), no `"page"`: la página actual es la ficha, no el catálogo (decisión del 2026-12-12).
- **Ficha del proyecto:**
  - **Cabecera:** nombre grande, con "Agendar visita" (solo con política publicada; lleva al formulario de la página), WhatsApp (el del primer asesor público del proyecto o, sin él, el general) y "Descargar brochure" (solo con brochure; `site.brochure`, descarga, nunca se abre en el navegador).
  - **Galería:** la portada grande y 2 fotos más. Las demás fotos, en el visor de hoy, tras un clic.
  - **Franja de ficha técnica:** tamaño de los lotes (`Format::lotSizes`), precio desde, disponibles, primer tiempo de llegada (el de `sort_order` 1, con `Format::duration`) y tipo de escritura. Cada dato solo si existe; sin ninguno, no hay franja. Con 0 disponibles, "Sin unidades disponibles" y sin "Desde" (decisión 5).
  - **Amenidades con su estado** (decisión del 2026-12-12): el bloque sube justo después de la franja de ficha técnica, antes de servicios y del plano general, con íconos grandes en cuadrícula y su estado (lista, en obra, proyectada: `ready`, `under_construction`, `planned`).
  - **Resumen** con "Leer la descripción completa" (`<details>`; la descripción, con `descriptionHtml()`). Sin resumen, la descripción abierta; sin descripción, solo el resumen (decisión 5).
  - **Video** (decisión 2): bloque propio después del resumen y antes de servicios; el reproductor o el `.mp4`, solo tras el clic.
  - **Servicios e infraestructura** (`project_services`, en el orden de `ProjectServiceType`, con su ícono y su detalle).
  - **Plano general** (en el código, `masterplan`): la miniatura y, tras un clic, la imagen grande en el `<dialog>` de E5c-1. La imagen grande solo se descarga al ampliarla.
  - **Lotes como tarjetas,** con elevación leve al pasar el cursor y filtros: disponibles, por tamaño y todos. "Por tamaño" ordena de menor a mayor área; no filtra por rangos. El estado público sigue siendo `PublicUnitStatus`, y el precio solo sale en Disponible y Separado. Píldoras "Todos | Disponibles" (`estado`) y el interruptor "Por tamaño" (`orden=tamano`), combinables; el selector de tipo solo con más de un tipo; la URL sigue aceptando los valores viejos de `estado` (decisión 1).
  - **Seguridad jurídica:** tipo de escritura, licencia de parcelación (número y fecha con `Format::calendarDate`) y "El precio incluye". La redacción de la escritura en trámite (aprobada el 2026-12-12) no debe sonar a una escritura ya entregada:
    - en la franja técnica, el dato "Escritura" con el valor "En trámite";
    - en el bloque, "Escritura en trámite: la escritura individual de cada lote se está tramitando. Su asesor le informa en qué etapa va.";
    - con "Otra", el texto que escribió el administrador (`deed_type_other`);
    - con "Individual", "Escritura individual".
  - **Cómo llegar:** el mapa, solo tras el clic (Leaflet, como hoy), y los tiempos de llegada en su orden.
  - **Condiciones de venta y asesores** (ajuste del 2026-12-13): en la columna principal, después de los lotes y antes de "Seguridad jurídica".
  - **Al lado:** solo el formulario "Agende su visita" sobre fondo noche (solo con política publicada). En escritorio queda fijo al bajar si cabe en la pantalla (`stickyIfFits`); sin política, no hay columna lateral y la principal ocupa todo el ancho (ajuste del 2026-12-13).
- **Ficha de la unidad:**
  - **Foto** (decisión 4): la portada del proyecto; en escritorio, una franja más baja que la de la ficha del proyecto. Sin portada, ninguna.
  - **Precio grande** con su cálculo: área × valor del m², redondeado al millar (`UnitPrice`). El precio solo en Disponible y Separado, como hoy.
  - **Plan de pagos** (solo en una unidad disponible, `Project::installmentPlanFor`) con una barra de proporciones de tres tramos: separación, resto de la inicial y saldo. Los anchos salen de los montos de `InstallmentPlan` y suman el 100 %, con un texto para lectores de pantalla y los meses de cada tramo (`down_payment_installments`, `balance_installments`). Debajo, el cronograma plegable de E5b-3 (`InstallmentPlan::schedule()`).
  - **"¿Este es su lote?":** visita (el formulario de E6 con la unidad, solo con política publicada) y WhatsApp. Es lo único de la columna lateral, fija al bajar si cabe (`stickyIfFits`); sin ninguno de los dos canales, no hay columna lateral (ajuste del 2026-12-13).
  - **"El precio incluye":** el del proyecto, solo con datos.
  - **Después de las dos columnas,** a todo el ancho: los asesores y "Volver al proyecto" (ajuste del 2026-12-13).
- **Celular** (fichas del proyecto y de la unidad):
  - la foto a todo el ancho y el contenido en una lámina redondeada que sube sobre ella;
  - una barra fija abajo con "Agendar visita" y WhatsApp, que reemplaza la barra de WhatsApp de hoy (`x-site.whatsapp-bar`). Se oculta mientras está a la vista cualquier bloque con WhatsApp (la cabecera del proyecto, los asesores, "¿Este es su lote?" y el pie, `#contacto`; decisión 3), con el mismo `hideWhenVisible`, así que nunca hay dos botones de WhatsApp a la vez. Sin política publicada, la barra lleva solo WhatsApp.
  - El inicio y el catálogo siguen con el botón flotante de WhatsApp de hoy (cambiado el 2026-12-13 en E5d: por debajo de 640 px llevan también la barra fija, ver "Ajustes de E5d tras la revisión en pantalla").
- **Rendimiento:** la ficha mantiene su número fijo de consultas (bloques cargados por adelantado, agregados en la misma consulta). La barra de proporciones y la lámina son CSS; el `<dialog>` y la barra fija, Alpine.
- **Pruebas:**
  - cada bloque con y sin datos (franja técnica dato por dato, servicios, plano general, seguridad jurídica con cada tipo de escritura, "El precio incluye", tiempos de llegada, brochure);
  - la redacción de la escritura en trámite;
  - la ruta de navegación de cada ficha (enlaces, `aria-current` en el último) y su `BreadcrumbList` con las URL de `APP_URL`;
  - en las fichas, "Proyectos" del menú lleva `aria-current="true"` y ningún enlace del menú lleva `"page"`;
  - la barra de proporciones suma el 100 % y sus tramos coinciden con `InstallmentPlan` (también con montos que no dividen exacto), y no aparece en una unidad no disponible;
  - el cálculo área × valor del m² que se muestra coincide con el precio guardado;
  - "Agendar visita" (cabecera, al lado, "¿Este es su lote?" y barra del celular) no aparece sin política publicada;
  - la barra del celular y el pie nunca muestran dos WhatsApp a la vez;
  - la imagen grande del plano general, el mapa y los videos no se piden antes del clic;
  - el número de consultas de la ficha no crece;
  - las pruebas actuales (por `data-test`) siguen pasando.
- **Revisión en el navegador** (escritorio y celular) antes del commit, como en E5c-2.

### E5d — Página pública de asesores, orden y destacados, y redes de la empresa (plan aprobado el 2026-12-13)

Requerimiento del dueño del producto, antes de E7: el sitio no tiene página de asesores ni enlace en el menú; la página anterior sí (`/agentes`, una sola página con todos), y se apagará en E8c. Mismos principios que E5c: diseño v2, componentes propios del sitio, cada bloque solo con datos, nada de terceros antes de un clic, y datos personales de los asesores solo con su autorización (Ley 1581).

Decisiones del 2026-12-13 (aprobadas por el dueño del producto):

1. **Foto vertical:** 4:5, de 800 × 1000, con el recorte anclado arriba (no al centro), para no cortar la cabeza en los retratos. El avatar redondo de las fichas usa la misma foto, también desde arriba.
2. **Fichas:** el teléfono y el correo de los asesores dejan de mostrarse como texto también en las fichas del proyecto y de la unidad; pasan a los botones "Llamar" y "Correo". El `href` de `tel:` y `mailto:` sigue en el HTML (un robot que lea el código lo encuentra): ocultar el texto reduce la recolección simple, no la impide, y no se arma el enlace con JavaScript porque el asesor autorizó publicar esos datos.
3. **Sin asesores públicos:** `/asesores` responde 200 con el título, el texto "Pronto encontrará aquí a nuestro equipo de asesores." y el enlace "Ver los proyectos"; con `noindex, follow`, fuera del sitemap y sin enlace en el menú. No un 404: `/agentes` redirige ahí.
4. **Destacado que se vuelve privado:** como un borrador destacado: conserva la marca y el cupo, nunca sale en el sitio y la pantalla lo indica ("Privado: no se ve en el sitio"). Al volverlo público, vuelve a salir destacado.
5. **Redes del asesor:** no se muestran en las tarjetas por ahora (como en las fichas).
6. **Redes de la empresa:** solo Facebook, Instagram, TikTok y LinkedIn. YouTube y X ya están en `SocialNetwork` y se agregarían después con una columna más cada una.
7. **Íconos de las redes:** Lucide ya no trae marcas (no tiene TikTok). Se usan los SVG de Simple Icons (CC0 1.0), copiados una vez como componentes Blade en `resources/views/components/site/social/`, con la licencia en `LICENSE-simple-icons.txt` en esa carpeta. Copiarlos necesita red una sola vez; no agrega dependencias.
8. **Menú en tableta:** con cinco enlaces, "Agendar visita" y un logo de hasta 192 px, el menú horizontal no cabe a 768 px. El botón "Menú" sigue hasta 1023 px y el menú horizontal empieza en 1024 px (`lg`), con `gap-6` entre enlaces. Se confirma en la revisión en pantalla (tableta vertical y horizontal).
9. **Mensaje de WhatsApp de la tarjeta,** en tono de usted y sin nombrar un proyecto (la página es general): "Hola, :nombre, quisiera información sobre sus proyectos."
10. **El orden de asesores es solo del administrador:** el editor deja de cambiarlo (hoy lo escribe en el formulario).

- **Datos que ya existen** (`advisors`, E2b-2): nombre, correo, teléfono (celular o fijo), WhatsApp (celular), foto, redes del asesor (`social_links`), `is_public` con `public_authorized_at` (el CHECK `advisors_public_is_authorized` impide un perfil público sin autorización), `sort_order`, la cuenta del panel y `legacy_id`; los proyectos que atiende, en `advisor_project`, con su orden por proyecto. "Interno o externo" no existe en esta aplicación: no se muestra y E7 tampoco lo importa.
- **Migraciones** (nuevas; las aplica el dueño del producto):
  - `2026_12_13_030000_add_site_order_and_featured_to_advisors`: `advisors.featured_slot` (opcional, de 1 a 3, índice único y CHECK `advisors_featured_slot_valid`, como `projects.featured_slot`). Renumera `sort_order` de 1 a N en el orden que el sitio usa hoy (`sort_order`, nombre, `id`), así que nada cambia al aplicarla; el paso de datos es un método público para que una prueba lo ejecute (como E5c-2b) y no toca `updated_at`.
  - `2026_12_13_040000_add_social_links_to_site_settings`: `facebook_url`, `instagram_url`, `tiktok_url` y `linkedin_url` (opcionales, hasta 255 caracteres), cada una con un CHECK que exige `https://`. En columnas y no en JSON, porque se restringen; el dominio de cada red lo valida la aplicación.
- **Orden general de asesores:** se reutiliza `advisors.sort_order`, que hoy es el número "Orden en el sitio" del formulario del asesor (menor primero, empates por nombre) y solo ordena la lista del panel y desempata en las fichas.
  - Se quita ese campo del formulario y de `SaveAdvisor`: un asesor nuevo queda al final (el mayor + 1, como `SaveProject`). La importación de E7 debe hacer lo mismo.
  - La lista de asesores del panel sigue en el orden manual.
  - El orden por proyecto (`advisor_project.sort_order`) no cambia: en las fichas, los asesores siguen en el orden de ese proyecto (`Advisor::forPublicSite($project)`).
- **Panel, "Orden en el sitio" de asesores** (título de la pantalla: "Orden de los asesores en el sitio"; el botón de la lista de asesores dice "Orden en el sitio", como el de proyectos) (`/panel/asesores/orden`, ruta `advisors.arrange`, registrada antes de `asesores/{advisor}`), con el patrón de E5c-2b:
  - Solo el administrador (`AdvisorPolicy::arrange`); se llega desde la lista de asesores (el enlace solo lo ve el administrador) y desde "Sitio web". Cada acción autoriza por su cuenta.
  - Todos los asesores, sin paginar, en el orden manual, con su foto, su nombre y si son públicos; los privados también tienen su lugar.
  - **Arrastrar** con `wire:sort` y **"Subir"/"Bajar"** accesibles en cada fila ("Subir Nombre", "Bajar Nombre"; el primero sin "Subir" y el último sin "Bajar"; el foco sigue en la fila movida y un mensaje para lectores de pantalla dice la nueva posición). Cada cambio se guarda al momento, con `App\Actions\Advisors\MoveAdvisor`, que bloquea la lista completa y la renumera (como `MoveProject`).
  - **Casilla "Destacado"** con el contador "N de 3", con `App\Actions\Advisors\SetAdvisorFeatured`: toma la primera posición libre; sin ninguna, "Ya hay 3 asesores destacados: quite uno antes de destacar otro."; si dos administradores chocan en la misma posición (1062), "Otro administrador acaba de cambiar los destacados. Intente de nuevo."; quitar la marca libera la posición. Un privado se puede destacar (decisión 4).
  - Ni el orden ni la marca cambian `updated_at`.
  - Borrar un asesor (solo administrador, como hoy) libera su cupo de destacado con la fila.
- **Foto vertical** (decisión 1): `PhotoProcessor::processPortrait()` recorta a 4:5 anclado arriba y la reduce a 800 × 1000 (más pequeña si la foto lo es), en WebP sin EXIF ni GPS, con los mismos límites de hoy; `SetAdvisorPhoto` la usa y el tamaño va en `config/media.php` (`media.advisors.photo_width` y `photo_height`, en lugar de `photo_size`). Las fotos cuadradas que ya existen se muestran recortadas (`object-cover object-top`) hasta volver a subirlas; en producción aún no hay fotos (las trae E7 desde los originales). El panel muestra la vista previa vertical.
- **Página pública `/asesores`** (ruta `site.advisors`, título "Nuestro equipo"; debajo, solo con asesores, "Asesores que lo acompañan en cada paso de la compra de su lote.", ajuste del 2026-12-13):
  - Lee los asesores solo con `Advisor::forPublicSite()` (públicos, y por el CHECK, autorizados; solo `Advisor::PUBLIC_COLUMNS`, que suma `featured_slot`).
  - Los destacados públicos salen primero, en tarjetas más grandes, en el orden manual; los demás debajo, en el orden manual. Sin destacados, todas las tarjetas iguales.
  - Cada tarjeta: la foto vertical (sin foto, la inicial sobre arena, en el mismo marco 4:5), el nombre y los proyectos **publicados** que atiende, en el orden del sitio (`inSiteOrder()`), cada uno con enlace a su ficha (solo columnas públicas del proyecto); sin proyectos publicados, sin esa línea.
  - Botones WhatsApp (con el mensaje de la decisión 9), "Llamar" (`tel:`) y "Correo" (`mailto:`), cada uno solo si el dato existe, con nombre accesible ("Escribir a Nombre por WhatsApp", "Llamar a Nombre", "Enviar un correo a Nombre"). Ajuste del 2026-12-13, tras la revisión en pantalla: en la tarjeta (normal y grande), "Escribir por WhatsApp" a todo el ancho y, debajo, "Llamar" y "Correo" lado a lado con el mismo ancho (si solo hay uno, a todo el ancho), con menos relleno para que quepan en el celular y en las tarjetas de 4 por fila (`x-site.advisor-actions` con `stacked`; el botón del sitio recibe el relleno como parámetro, `padding`, porque una clase agregada desde afuera no lo reemplaza). En las fichas, los botones siguen en una fila que se acomoda. Nunca el teléfono ni el correo como texto, ni si es interno o externo, ni sus redes.
  - Sin el botón flotante de WhatsApp (cada tarjeta tiene el suyo). No hay barra fija del celular.
  - "Agendar visita" del encabezado, como en cualquier página sin formulario propio: al formulario del inicio.
  - Ruta de navegación Inicio › Asesores con `BreadcrumbList` (`x-site.breadcrumbs`).
  - Número fijo de consultas: los asesores en una consulta y sus proyectos publicados con carga anticipada.
  - Sin asesores públicos: la decisión 3.
- **Fichas del proyecto y de la unidad** (decisión 2): en "Quiero que me contacten", los botones "Llamar" y "Correo" en lugar del número y el correo como texto; el avatar redondo desde arriba (decisión 1).
- **Menú:** Inicio · Proyectos · Asesores · Cómo comprar · Contacto. "Asesores" lleva `aria-current="page"` en `/asesores` y solo aparece con asesores públicos: `Advisor::anyPublic()`, leído una vez por petición (como `SiteSetting::current()`), que suma una consulta fija a cada página del sitio. Menú horizontal desde `lg` (decisión 8).
- **Redirección:** `/agentes` → 301 a `/asesores`, activa desde este entregable (las direcciones viejas siguen en Google y en enlaces compartidos aunque la página anterior desaparezca en E8c).
- **SEO:** `/asesores` va en el sitemap solo con asesores públicos, sin `lastmod` (como el inicio y el catálogo); meta descripción propia ("Conozca a nuestro equipo de asesores: escríbales por WhatsApp, llámelos o envíeles un correo."); imagen de Open Graph, el logo.
- **Redes de la empresa** (decisiones 6 y 7):
  - En "Sitio web" del panel (solo administrador, `SiteSettingPolicy`), un campo por red, validado con `SocialNetwork::accepts()` (https, el dominio de esa red y una ruta más allá de la página de inicio), con `App\Actions\Site\SaveSiteSettings`, como los demás ajustes; vacío la quita.
  - En el pie, un ícono por red con dirección, en el orden de `SocialNetwork`, en blanco sobre noche, con nombre accesible ("Facebook (se abre en una pestaña nueva)"), `target="_blank"` y `rel="noopener noreferrer"`. Son SVG en línea: no piden nada a terceros. Sin ninguna dirección, no hay bloque.
- **Pruebas:**
  - la página muestra solo asesores públicos (un privado, aun con autorización registrada, no sale) y solo sus columnas públicas; los destacados públicos primero en el orden manual y los demás después; sin destacados, todas iguales; un destacado privado nunca sale;
  - los proyectos de cada tarjeta: solo publicados, en el orden del sitio, con enlace; un borrador nunca sale;
  - cada botón solo con su dato; en la tarjeta, WhatsApp primero y "Llamar" y "Correo" lado a lado (uno solo, a todo el ancho); la frase bajo el título solo con asesores; nunca el teléfono ni el correo como texto, ni en `/asesores` ni en las fichas; el mensaje de WhatsApp de la decisión 9; nombres accesibles;
  - sin botón flotante de WhatsApp en `/asesores`;
  - sin asesores públicos: el texto de la decisión 3, `noindex, follow`, fuera del sitemap y sin enlace en el menú; con ellos, enlace en el menú (`aria-current="page"` solo en `/asesores`) y en el sitemap;
  - `/agentes` responde 301 a `/asesores`;
  - número fijo de consultas en `/asesores` (2 y 8 asesores con varios proyectos) y las pruebas de conteo de las demás páginas con la consulta del menú;
  - "Orden en el sitio": solo el administrador (la pantalla y cada acción, también si la sesión cambia de manos); el editor y el asesor reciben 403; arrastrar, "Subir" y "Bajar" renumeran con `MoveAdvisor`; el primero sin "Subir" y el último sin "Bajar"; un asesor nuevo queda al final; el formulario ya no tiene el campo de orden y `SaveAdvisor` ignora un `sort_order` enviado;
  - destacados: el cuarto se rechaza con su mensaje; la base rechaza una cuarta posición, una fuera de 1 a 3 y una repetida; quitar la marca libera el cupo;
  - ni el orden ni la marca cambian `updated_at`;
  - el paso de datos de la migración numera en el orden de antes (`sort_order`, nombre, `id`);
  - la foto: `processPortrait()` da 800 × 1000 (o menos, en 4:5), sin metadatos y anclada arriba (una imagen de prueba con la parte superior de un color distinto lo comprueba);
  - redes de la empresa: solo el administrador; se rechaza `http://`, otro dominio, la página de inicio de la red y una URL con usuario o puerto; la base rechaza una dirección sin `https://`; el pie muestra solo las redes con dirección, con su nombre accesible y sin pedir nada a terceros;
  - el orden por proyecto de las fichas no cambia.
- **Revisión en el navegador** (escritorio, tableta y celular): la página de asesores (tarjetas grandes y normales, fotos verticales, botones), el menú con cinco enlaces y "Agendar visita" (tableta vertical y horizontal), "Orden en el sitio" (arrastrar y los botones con teclado), los íconos del pie y los botones de las fichas.

#### Ajustes de E5d tras la revisión en pantalla (2026-12-13)

- **Relleno lateral de los botones del sitio:** `x-site.button` trae `px-6` de base y una clase `px-*` agregada desde afuera nunca lo reemplazaba (las dos se aplican y en la hoja de estilos `px-6` va después). Por eso el relleno más corto pedido en E5c-2 y E5c-3 nunca se aplicó en tres botones: "Agendar visita" del encabezado (`px-4`, y `px-6` desde `sm`) y "Agendar visita" y WhatsApp de la barra fija del celular (`px-4`). Ahora lo reciben con el parámetro `padding` (el del encabezado ya no lo necesita: por debajo de 640 px pasa al menú, ver abajo). Revisados todos los usos de `x-site.button`: los demás solo agregan ancho, márgenes, `flex-1`, `shrink-0`, sombra o `sm:hidden`, que no chocan con la base. Regla: el relleno lateral de un botón del sitio solo se cambia con `padding`, nunca con una clase (`SiteNavigationTest` recorre las vistas). Lo mismo vale para la visualización: para ocultar un botón según el ancho se envuelve (una clase `hidden` en el botón chocaría con su `inline-flex`).
- **Encabezado en el celular** (por debajo de unos 350 px, "Agendar visita" se montaba sobre el logo). Medidas con la fuente del sitio: el logo ocupa hasta 192 px, "Agendar visita" 126 px con su relleno y el botón del menú 44 px; a 390 px quedan 358 px útiles, así que el botón no cabe en ningún ancho de celular (320, 360, 375, 390). Reglas:
  - el logo nunca se corta, se encoge ni queda tapado (`shrink-0`); el logo neutro (sin logo cargado) parte el nombre comercial en dos renglones (máximo 160 px) en lugar de empujar el encabezado;
  - por debajo de 640 px (`sm`), "Menú" es solo el ícono de tres rayas, con `aria-label="Menú"`, `aria-expanded` y área táctil de 44 px; desde 640 px, el botón con el texto "Menú" hasta 1023 px;
  - por debajo de 640 px, "Agendar visita" es el primer elemento del menú, como botón (`data-test="menu-visit"`); desde 640 px, en el encabezado (cabe: logo 192 + botón 156 + "Menú" 77 + espacios, frente a 592 px útiles). Solo con política publicada, como hoy;
  - ningún elemento del encabezado se superpone en ningún ancho.
- **Barra fija en el inicio y el catálogo por debajo de 640 px** (cambio de la decisión de E5c-2, tras la segunda revisión en pantalla; reemplaza el círculo de 56 px con solo el ícono que se probó antes, que se quitó): como "Agendar visita" no cabe en el encabezado de ningún celular, el WhatsApp flotante se reemplaza por la misma barra de las fichas (`x-site.mobile-bar`, con `phonesOnly`: se oculta desde 640 px, `sm:hidden`):
  - "Agendar visita", solo con política publicada y con un formulario al que llevar (el `visitHref` del encabezado): en el inicio, el formulario de "Camine el terreno" (`#agendar-visita`); en el catálogo, ese mismo formulario del inicio. Sin política publicada, la barra lleva solo WhatsApp; sin ninguno de los dos, no aparece;
  - WhatsApp con el número general y el mensaje del botón general, con el texto "Escribir por WhatsApp" de las fichas;
  - se oculta mientras se ve la portada (`#portada`), "Camine el terreno" (`#visite-el-terreno`) y el pie (`#contacto`); en el catálogo solo existe el pie (los ids que faltan se omiten);
  - desde 640 px, el WhatsApp flotante con texto sigue como estaba (`hidden sm:block`), oculto también mientras se ve la portada. Nunca están los dos a la vez: uno existe solo por debajo de 640 px y el otro solo desde ahí.
- **El WhatsApp flotante se oculta mientras la portada está a la vista** (`#portada`: carrusel y buscador), con el mismo `hideWhenVisible` del pie y de "Camine el terreno"; aparece al bajar. Motivo: en el iPhone SE tapaba los controles del carrusel (pausa y puntos), que entonces no se podía detener (WCAG 2.2.2). Ningún elemento fijo tapa los controles del carrusel ni el buscador en ningún ancho (en el inicio no hay otro elemento fijo; el encabezado no es fijo). Lleva `x-cloak`, así no se ve sobre la portada antes de que Alpine mida.
- **Buscador del inicio** (a 768 px los textos se cortaban, "Cualquier tamañ…"). Medidas con la fuente del sitio (Nunito Sans negrita, 16 px), más unos 28 px de la flecha del selector: "Cualquier presupuesto" 169 px, "Más de $ 250.000.000" 166 px, "Cualquier tamaño" 132 px, "Todo Norte de Santander" 189 px. Reglas:
  - una sola fila (píldora) desde 1024 px (`lg`): cada campo deja 230 px para el texto (a 768 px eran 150);
  - entre 640 y 1023 px, grilla de 2 columnas: Ubicación | Tamaño del lote, y Presupuesto | Buscar (228 px por campo a 640 px);
  - por debajo de 640 px, apilado, como hoy, con un margen lateral menor (`mx-2`: 224 px a 320 px);
  - ningún texto de opción fijo (tamaños, presupuestos, "Cualquier…") se corta en ningún ancho. Límite: la ubicación muestra nombres de la DIVIPOLA; uno muy largo (por ejemplo, "Todo Archipiélago de San Andrés, Providencia y Santa Catalina") no cabe en el campo cerrado en ningún ancho, aunque en la lista desplegada se lee entero.
- **Pruebas:** `aria-label`, `aria-expanded` y área táctil del botón del menú; el logo con `shrink-0`; "Agendar visita" como primer elemento del menú y envuelto en el encabezado (y fuera de ambos sin política publicada); la barra fija del inicio y del catálogo solo por debajo de 640 px y el flotante solo desde ahí, con sus enlaces ("Agendar visita" al formulario del inicio y el WhatsApp general) y sin "Agendar visita" sin política publicada; nunca dos WhatsApp (todo otro WhatsApp de la página está dentro de un bloque que oculta la barra) y la portada (carrusel y buscador) entre esos bloques; los botones de la barra del celular con su relleno corto, y ningún botón del sitio con relleno por clase.

### E7 — Migración desde la página anterior y redirecciones (plan revisado y aprobado el 2026-12-13)

Plan revisado al llegar a E7: la versión original se escribió antes de E5c-1, del orden manual y los destacados (E5c-2b y E5d) y de la foto vertical de los asesores. **Sin migraciones nuevas:** lo que la importación necesita existe desde E2 (`projects.legacy_id` único, `projects.legacy_video_path`, `project_media.legacy_path` y `advisors.legacy_id` único).

**Dos commits:**

| # | Entregable | Commit |
|---|---|---|
| E7-1 | Redirecciones de las direcciones de la página anterior | `feat(site): redirect legacy project, blog and contact URLs` |
| E7-2 | Importación de solo lectura (estructura de la base anterior confirmada el 2026-12-13) | `feat(import): add read-only legacy import` |

#### Decisiones del dueño del producto (2026-12-13)

1. ~~**Amenidades importadas:** entran con estado "Lista".~~ **Anulada el 2026-12-13** al conocer la estructura: la base anterior no tiene amenidades, así que no se importan (las elige el editor antes de publicar).
2. **Blog:** la página anterior tiene un solo artículo y no se importa. Toda dirección `/blog` (la lista, `/blog/` y cualquier `/blog/{lo-que-sea}`, también con varios niveles) redirige con 301 a `/proyectos`, con una regla general: ningún nombre de artículo en el repositorio. Solo `/blog` y lo que va debajo de `/blog/`: `/blogger` o `/bloque` no se tocan (404).
3. **Demás direcciones de la página anterior:** ~~`/contacto` → 301 a `/#contacto` (el pie, con los datos de contacto);~~ `/contacto` muestra la página de contacto de E5e, sin redirección (cambio del 2026-12-14); la ficha de un proyecto, `/proyectos/{id numérico}` (por ejemplo `/proyectos/24`, sin más segmentos; patrón confirmado por el dueño el 2026-12-13) → la ficha nueva por `legacy_id`; `/agentes` ya está (E5d). Cualquier otra dirección vieja da un 404 normal: nada de "todo al inicio", que los buscadores tratan como un 404 disfrazado.
4. **Formulario de contacto general** (sin proyecto) de la página anterior: no se replica en la Fase 1. Las consultas generales van por WhatsApp y el pie. Anotado en `docs/pendientes.md` como posible mejora de la Fase 2.
5. **La página anterior y su base se eliminan después de E8c:** la importación real corre antes, en el subdominio de pruebas (E8b), y su reporte se revisa antes de E8c. Por eso:
   - todo archivo se copia y se procesa hacia los discos propios; nada queda apuntando a la página anterior;
   - las redirecciones solo usan `legacy_id`, guardado en la base propia, nunca la base anterior;
   - el sitio y `app:doctor` funcionan sin las variables `LEGACY_*`; sin ellas, `legacy:import` termina con un mensaje claro;
   - cuando la revisión de E8b confirme fotos y videos, antes de E8c (corregido el 2026-12-29), se quitan las `LEGACY_*` del `.env`, el usuario de solo lectura y la carpeta de videos de reemplazo.

#### Dudas resueltas (recomendaciones aprobadas el 2026-12-13)

1. **Asesores, siempre privados.** Que la página anterior los mostrara no prueba que hayan autorizado bajo la política nueva, y la base exige la autorización registrada para un perfil público (`public_authorized_at`, CHECK). Se importan todos con `is_public` en falso y sin autorización; el reporte lista los que eran visibles antes. El dueño del producto recoge la autorización firmada de cada uno (Ley 1581) y el administrador lo hace público desde el panel, que la registra con fecha. Nunca se escribe una autorización con la fecha de importación. Mientras tanto, "Asesores" no sale en el menú y las fichas usan el WhatsApp general.
2. **Descripción en HTML:** si trae etiquetas, se convierte a texto (un renglón por párrafo o salto de línea, entidades decodificadas, emojis conservados; los enlaces quedan como texto) y el proyecto queda marcado en el reporte. `SafeMarkdown` sola pegaría los párrafos.
3. **Dirección vieja de un proyecto:** publicado → 301 a su ficha; existe pero no está publicado → **302** (temporal) al catálogo, para que un buscador no guarde un destino mientras el editor revisa y publica; no existe → 404. Reemplaza el "404 si no está publicado" del plan original.
4. **Juego de caracteres:** todas las tablas de la base anterior están en `utf8mb4` / `utf8mb4_unicode_ci` (confirmado el 2026-12-13), así que la conexión `legacy` usa `utf8mb4` fijo, sin `LEGACY_DB_CHARSET`. El `--dry-run` y la importación siguen marcando todo texto con señales de daño ("Ã", "Â", "â€"…), por si alguna vez se guardó texto mal codificado.
5. **Segunda ejecución sobre un proyecto ya importado:** solo completa el video pendiente (el de la carpeta de reemplazo: video sobre el máximo, ya comprimido). Nunca cambia nada más, para no revivir una foto o una amenidad que el editor quitó; las fotos que faltaron van al reporte y se suben a mano.
6. **Enlace de YouTube o Vimeo y además `.mp4`:** se importa el enlace (no gasta disco); el `.mp4` va al reporte.
7. **`--dry-run`:** comprueba que cada archivo exista, su tipo real, su peso y sus megapíxeles, sin procesar ni escribir nada. En la importación real, cada proyecto va en su propia transacción: si falla, se borran sus archivos nuevos y se sigue con el siguiente. El reporte sale por la consola (en el hosting, la Terminal de cPanel, con la salida en un log: ver E8b; antes del 2026-12-27 era el log de una tarea cron de un solo uso).
8. **Retirar el importador:** eliminada la página anterior, se retiran `legacy:import`, `legacy:verify`, la conexión y el disco `legacy` (anotado en `docs/pendientes.md`). `legacy_id` se queda para siempre, por las redirecciones.

#### E7-1 — Redirecciones

- `Route::permanentRedirect` en `routes/web.php`, sin controlador:
  - `blog/{path?}` (con `where('path', '.*')`) → `/proyectos`;
  - ~~`contacto` → `/#contacto`~~: quitada en E5e (2026-12-14). `/contacto` es ahora la página de contacto y responde 200. El sitio aún no estaba en el dominio público, así que ningún buscador ni navegador guardó el 301.
- `proyectos/{legacyId}` (`where('legacyId', '[1-9][0-9]{0,17}')`: sin ceros a la izquierda y dentro de un BIGINT; nunca choca con una ficha, porque un slug siempre tiene una letra, CHECK `projects_slug_has_letter`) → `SitePageController::legacyProject` (duda 3): 301 a la ficha si el proyecto con ese `legacy_id` está publicado (leído con `Project::forPublicSite()`); 302 a `/proyectos` si existe sin publicar (de un borrador solo se comprueba que existe); 404 si no existe. Patrón confirmado por el dueño del producto el 2026-12-13: `/proyectos/{id numérico}`, sin más segmentos (`/proyectos/24/algo` da 404).
- **Pruebas** (`LegacyRedirectsTest`): ficha vieja publicada → 301 a la ficha; en borrador → 302 al catálogo; sin proyecto → 404; `/proyectos/024`, `/proyectos/24/algo` y un número de más de 18 cifras → 404; la ficha por slug sigue igual. 301 a `/proyectos` desde `/blog`, `/blog/`, `/blog/un-articulo` y `/blog/2024/05/un-articulo`, también con parámetros en la URL; `/blogger` y `/bloque` siguen en 404; ~~`/contacto` → 301 a `/#contacto`~~ `/contacto` responde 200 con la página de contacto (E5e). Con datos inventados: ningún nombre de artículo real.

#### E7-2 — Importación (estructura confirmada y plan aprobado el 2026-12-13)

**Estructura de la base anterior** (confirmada por el dueño del producto mirando solo la estructura, sin datos; la base se nombra solo por `LEGACY_DB_DATABASE`, nunca por su nombre real ni con prefijos de cuenta). Todas las tablas en `utf8mb4` / `utf8mb4_unicode_ci`.

- `projects`: `id` (bigint), `name`, `description` (text, puede traer HTML), `city` (texto), `state` (texto del departamento), `type` enum(`Campestres`, `Urbanos`, `Turísticos`), `status` enum(`Vendido`, `Disponible`, `Reservado`), `is_public`, `property_count`, `cover_image` (longtext: JSON con los tamaños `thumbnail`, `medium`, `large` y `original`, o una ruta simple), `gallery` (JSON: cada foto con esos tamaños), `videos` (JSON: rutas `.mp4` y/o enlaces), `sort_order`, `created_at`, `updated_at`, `deleted_at`. Sin latitud/longitud, brochure, plano, resumen ni slug.
- `agents`: `id`, `name`, `email`, `phone` (un solo teléfono), `type` enum(`Interno`, `Externo`), `bio`, `facebook`, `instagram`, `linkedin`, `gallery`, `videos`, `profile_picture` (JSON con tamaños o ruta simple), `is_active`, `is_public`, `sort_order`, `created_at`, `updated_at`. Sin `deleted_at`.
- `properties` (solo para relacionar): `id`, `project_id` (nullable), `agent_id` (nullable) y otros campos que no se leen. Sin `deleted_at`: todos sus registros cuentan.
- No hay tabla de amenidades ni tabla intermedia proyecto–asesor. Las demás tablas (clientes, solicitudes, visitas, campañas, correos, usuarios, blog…) no se leen.

**Decisiones del dueño del producto para E7-2 (2026-12-13):**

1. Amenidades: no hay en la base anterior; no se importan (anula la decisión 1 de E7).
2. De cada imagen se toma la versión `original`; si no existe, la más grande (`large`, `medium`, `thumbnail`, en ese orden). Se acepta JSON con tamaños o una ruta simple.
3. Asesores: solo los activos (`is_active` = 1); los inactivos van al reporte. Todos entran privados (duda 1). El teléfono se guarda como `phone` y, si es un celular colombiano válido, también como `whatsapp`. La biografía no se importa: el reporte dice cuáles la tenían. Facebook, Instagram y LinkedIn se importan si pasan la validación de cada red (`SocialNetwork::accepts()`); si no, al reporte. La galería y los videos del asesor no se importan.
4. Asignación asesor–proyecto: se deriva de `properties` (un asesor con al menos un inmueble en el proyecto), ignorando los asesores no importados, en el orden de `sort_order` del asesor.
5. Proyectos "Vendido": se importan como borrador y el reporte los marca; `is_public` de la base anterior solo se informa en el reporte.
6. `properties` no se importan como unidades (sus precios no siguen la regla de área × valor del m²): el reporte dice cuántos inmuebles tenía cada proyecto, para cargar los lotes por CSV.
7. El orden de los proyectos importados sigue el `sort_order` anterior, al final del orden manual.
8. La página anterior está en la misma cuenta del hosting: el importador lee su carpeta directamente con `LEGACY_STORAGE_PATH` (solo lectura); no hace falta copiarla antes. La base anterior está en el mismo servidor; el usuario de solo lectura lo crea el dueño del producto en E8b. La guía de E8a pide revisar el espacio en disco antes de la importación real.

**Recomendaciones aprobadas (2026-12-13):**

1. **Conteo de inmuebles:** el reporte cuenta las filas de `properties` de cada proyecto y muestra también `property_count` cuando es distinto.
2. **Rutas de las imágenes y los videos:** se aceptan rutas relativas (`projects/a.jpg`), con `/storage/` delante o URL completas (se quitan el esquema, el dominio y `storage/`); el resto se lee desde `LEGACY_STORAGE_PATH`. Una ruta que sale de esa carpeta (`..`) o que no existe va al reporte. Ningún dominio real en el repositorio: la base falsa usa `example.com`.
3. **Original demasiado grande:** si la versión elegida pasa el peso o los megapíxeles que acepta `PhotoProcessor`, se usa el siguiente tamaño y queda marcado en el reporte; si ninguno sirve, la foto va al reporte.
4. **Nombre de asesor de más de 150 caracteres** (el máximo de la columna): ese asesor no se importa y va al reporte, para cargarlo a mano.

**Comando y conexión:**

- `legacy:import {--dry-run} {--only=projects|advisors}`. Orden: asesores, proyectos y después la asignación. Termina con un mensaje claro y sin hacer nada si faltan `LEGACY_DB_DATABASE` o `LEGACY_STORAGE_PATH`; el sitio y `app:doctor` no dependen de ellas.
- **Conexión `legacy`** (`LEGACY_DB_HOST`, `LEGACY_DB_PORT`, `LEGACY_DB_DATABASE`, `LEGACY_DB_USERNAME`, `LEGACY_DB_PASSWORD`), driver `mariadb`, `utf8mb4`, sesión en `'+00:00'` y estricta como las demás, de solo lectura por partida doble: usuario de base con solo `SELECT` (lo crea el usuario) y `SET SESSION TRANSACTION READ ONLY` al conectar.
- **Archivos:** `config/legacy.php` con `LEGACY_STORAGE_PATH` (la carpeta pública de la página anterior) y `LEGACY_VIDEO_OVERRIDES_PATH` (opcional: si existe un archivo con la misma ruta relativa, se usa en lugar del original, para videos comprimidos). Solo lectura por diseño: el importador nunca escribe ni borra allí. No es un disco de Flysystem: el adaptador de solo lectura sería una dependencia nueva.
- **Idempotente** por `legacy_id` en proyectos y asesores. Una segunda ejecución no duplica nada, reporta lo que ya existía, importa lo que no entró por un error o un corte y completa el video pendiente: un proyecto importado sin video y sin `legacy_video_path` (porque el `.mp4` superaba el máximo) toma el de la carpeta de reemplazo. Un video que el editor quitó después de importarlo no vuelve (`legacy_video_path` lo recuerda).
- **`--dry-run`:** lee y revisa todo (cada archivo: que exista, su tipo real, su peso y sus megapíxeles) y escribe el mismo reporte, sin procesar fotos ni escribir nada.
- Cada asesor y cada proyecto se importa en su propia transacción: si falla, se borran sus archivos nuevos y se sigue con el siguiente (el error va al reporte).

**Proyectos** (los que no tienen `deleted_at`, en el orden de su `sort_order` y luego `id`):

- Entran como **borrador**, al final del orden manual del sitio (el mayor + 1, como `SaveProject`; decisión 7) y **sin destacado**. Slug con `ProjectSlug` (nunca solo dígitos). `legacy_id` = su `id`.
- `type` → zona sin tildes ni mayúsculas (`Campestres` → `rural`, `Urbanos` → `urban`, `Turísticos` → `tourist`); un valor desconocido queda en el reporte, sin zona.
- `city` y `state` → municipio de la DIVIPOLA por nombre normalizado (sin tildes, mayúsculas ni puntuación), dentro del departamento; sin coincidencia, sin municipio y al reporte (un borrador importado puede no tenerlo).
- Descripción: tal cual, o convertida a texto si trae HTML (duda 2).
- Financiación, valor del m² de referencia, unidades, amenidades, servicios, tiempos de llegada, datos jurídicos, brochure y plano: no se importan.
- **Fotos:** la portada primero (queda como portada) y después la galería, sin repetir la misma ruta. Cada una con `AddProjectPhoto` (mismo procesamiento y límites que el panel) y su `legacy_path`. Lo que pase del máximo de fotos por proyecto va al reporte.
- **Video:** del JSON `videos`, el primer enlace de YouTube o Vimeo (`SetProjectVideoLink`); sin enlace, el primer `.mp4` (`SetProjectVideoFile`, validado por contenido), tomado de la carpeta de reemplazo si allí existe. Un `.mp4` sobre el máximo no se importa y queda marcado con su peso. Los demás videos van al reporte. Portada del video: la del proyecto.

**Asesores** (`agents` activos, en el orden de su `sort_order` y luego `id`):

- Siempre **privados** y sin autorización registrada (duda 1); el reporte marca los que tenían `is_public` = 1, para que el dueño del producto recoja su autorización firmada.
- Al final del orden manual (el mayor + 1, como `SaveAdvisor`), sin destacado. Sin cuenta: el administrador invita después a quien registre separaciones y vincula el perfil.
- Correo en minúsculas si es válido; teléfono y WhatsApp con `ColombianPhone` (decisión 3); un dato inválido se descarta y va al reporte **sin el dato**. Redes según la decisión 3. Foto con `SetAdvisorPhoto` (vertical 4:5, recortada desde arriba), con la misma elección de tamaño que los proyectos.

**Asignación** (decisión 4): los pares distintos (proyecto, asesor) de `properties`, con proyecto y asesor importados; cada proyecto con sus asesores en el orden de `sort_order` (y `id`) del asesor, después de los que ya tuviera. Solo para pares en los que el proyecto o el asesor se creó en esa ejecución (así `--only` en dos pasos también asigna, y una segunda ejecución no cambia nada).

**Reporte** (por la consola; en el hosting, la Terminal de cPanel con la salida en un log, ver E8b): por proyecto y por asesor, con su nombre y su número anterior; nunca teléfonos, correos ni direcciones de redes (Ley 1581). Incluye: lo que ya existía, zona o municipio sin coincidencia, descripción convertida, texto dañado, estado anterior ("Vendido" marcado) e `is_public`, inmuebles (filas de `properties` y `property_count` si difiere), lo que falta para publicar (`Project::missingForPublication()`), fotos que faltan, que no se pudieron procesar o que usaron un tamaño menor, fotos sobre el máximo, videos elegidos, descartados o sobre el máximo; asesores inactivos, nombre demasiado largo, datos inválidos, biografía no importada y perfiles que eran visibles.

**Pruebas** contra una base falsa `inmobiliaria_legacy_test` con la misma estructura y datos **inventados** (`tests/Fixtures/legacy/legacy.sql`, con dominio `example.com`; cargada por root en el CI y en local; `users.sql` le da al usuario de la aplicación solo `SELECT`). Las pruebas apuntan la conexión `legacy` a esa base (con las credenciales de la conexión de pruebas y un guardia que exige el sufijo `_legacy_test`) y crean en una carpeta temporal los archivos de la página anterior (imágenes de GD y videos falsos):

- `--dry-run` no escribe nada (ni filas ni archivos) y reporta lo mismo; una segunda ejecución no duplica y solo completa el video pendiente desde la carpeta de reemplazo;
- proyectos: borrador, sin destacado, al final del orden en el orden anterior, zonas, municipio con y sin coincidencia, borrado lógico excluido, descripción en HTML convertida con sus emojis, texto dañado marcado, "Vendido" e `is_public` informados, conteo de inmuebles con `property_count` distinto;
- imágenes: `original` elegida; sin `original`, `large`; ruta simple, con `/storage/` y URL completa; portada repetida en la galería importada una vez; foto que falta y ruta que sale de la carpeta en el reporte; original demasiado grande → el tamaño siguiente, marcado;
- videos: enlace preferido sobre `.mp4`; `.mp4` sobre el máximo marcado y no importado; tomado después de la carpeta de reemplazo;
- asesores: solo activos (el inactivo al reporte), privados y sin autorización, al final del orden y sin destacado, celular → `phone` y `whatsapp`, fijo → solo `phone`, teléfono y correo inválidos al reporte sin el dato, red inválida al reporte, biografía informada, visibles marcados, nombre de más de 150 caracteres no importado, foto 4:5;
- asignación: dos inmuebles del mismo asesor dan una sola asignación, orden por `sort_order` del asesor, asesor inactivo, inmueble sin proyecto o sin asesor y proyecto borrado sin asignación;
- el reporte sin teléfonos, correos ni direcciones de redes;
- la conexión `legacy` es de solo lectura (`@@tx_read_only` y una escritura rechazada); sin `LEGACY_*`, el sitio funciona y el comando falla con un mensaje claro;
- un proyecto importado responde en su dirección vieja (302 al catálogo mientras es borrador).

**Riesgos:** cuota de disco y transferencia con los `.mp4` copiados (decisión 8: revisar el espacio antes); texto dañado; los asesores se hacen públicos a mano, uno por uno, con su autorización firmada; eliminar la página anterior antes de revisar el reporte de E8b.

**Usuario:** crea `inmobiliaria_legacy_test` en local y la carga como root; vuelve a ejecutar `users.sql`; en el hosting (E8b), revisa el espacio en disco, crea el usuario de solo lectura, configura `LEGACY_*`, ejecuta `--dry-run` en el subdominio de pruebas y revisa el reporte; comprime los videos marcados (HandBrake, "Fast 720p30") y los deja en la carpeta de reemplazo; ejecuta la importación real; recoge la autorización firmada de cada asesor antes de hacerlo público.

### E5e — Página de contacto y datos públicos de contacto de la empresa (plan aprobado el 2026-12-14)

Pedido del dueño del producto tras revisar el sitio en pantalla, antes de E8a. Un commit: `feat(site): add contact page with public company phone and email`. Mismos principios que E5c y E5d: diseño v2, componentes propios del sitio, cada bloque solo con datos y nada de terceros antes de un clic.

**Problemas vistos en pantalla y su causa:**

1. "Contacto" del menú llevaba a `/#contacto`, el pie. Como el pie es corto y está al final, el navegador no puede subirlo hasta arriba y la pantalla queda mostrando el final del bloque anterior (en el inicio, el formulario de "Camine el terreno").
2. Franja blanca debajo del pie: el WhatsApp flotante reservaba 80 px de alto después del pie (visible desde 640 px, en el inicio y el catálogo), y la barra del celular otros 80 px (por debajo de 640 px en el inicio y el catálogo, y por debajo de 1024 px en las fichas). Ese espacio no sirve en ningún caso: los dos se ocultan mientras el pie está a la vista (`hideWhenVisible` con `contacto`), así que nunca tapan el final de la página. Se quitan los dos espacios.
3. El pie no mostraba correo ni redes: las redes salen solo con dirección cargada en "Sitio web" (en la base local no había ninguna) y el único correo de "Sitio web" es el de los avisos, que nunca se muestra en el sitio. Faltaban un teléfono y un correo públicos.

**Decisiones del dueño del producto (2026-12-14):**

1. El teléfono y el correo de la empresa se muestran también como texto, solo en `/contacto`, junto a los botones (no son datos personales y en escritorio `tel:` casi nunca funciona). La regla "nunca como texto" sigue siendo de los asesores (Ley 1581).
2. "Agendar visita" del encabezado y de la barra del celular, en las páginas sin formulario propio (catálogo, `/asesores`, la política de datos), lleva al formulario de `/contacto` (`/contacto#agendar-visita`) en lugar del formulario del inicio. El inicio, las fichas y `/contacto` llevan al formulario de la misma página.
3. Sin ningún canal (WhatsApp, teléfono, correo, redes, dirección, horario) ni formulario, `/contacto` responde 200 con "Pronto encontrará aquí nuestros datos de contacto." y "Ver los proyectos", con `noindex, follow` y fuera del sitemap (como `/asesores` sin asesores). "Contacto" sigue en el menú.
4. "Llamar" usa solo el teléfono de contacto: nunca el WhatsApp general como respaldo. Si es el mismo celular, se escribe también en "Teléfono de contacto".
5. El formulario sigue exigiendo un proyecto. El formulario general sin proyecto sigue como posible mejora de la Fase 2 (`docs/pendientes.md`).
6. "Dirección de la oficina" y "Horario de atención" (opcionales, hasta 200 caracteres cada uno, solo el administrador): en `/contacto` y en el pie, como texto y solo con datos, sin mapa.

- **Migración** (nueva; la aplica el dueño del producto): `2026_12_14_010000_add_public_contact_to_site_settings`, en `site_settings`:
  - `public_phone` (hasta 13 caracteres, opcional): celular o fijo, `+57` y diez dígitos, con el CHECK `site_settings_public_phone_valid` (la misma regla de `advisors_phone_valid`);
  - `public_email` (opcional): validado por la aplicación y guardado en minúsculas;
  - `office_address` y `opening_hours` (hasta 200 caracteres, opcionales): texto plano. La dirección es de una línea; el horario admite saltos de línea ("Lunes a viernes…" y "Sábados…") y se muestra respetándolos, siempre escapado.
- **Panel, "Sitio web"** (solo administrador, `SiteSettingPolicy`, con `SaveSiteSettings` como los demás ajustes): campos "Teléfono de contacto" (`ColombianPhone`, celular o fijo), "Correo de contacto", "Dirección de la oficina" y "Horario de atención", con la ayuda "Se muestra en el sitio". El campo de hoy pasa a llamarse "Correo para avisos (interno)", con su ayuda de siempre (nunca se muestra en el sitio). Vacío quita el dato.
- **Página `/contacto`** (ruta `site.contact`, `SitePageController::contact`, título "Contáctenos"):
  - ruta de navegación Inicio › Contacto con `BreadcrumbList` (`x-site.breadcrumbs`);
  - la frase "Escríbanos, llámenos o agende una visita a cualquiera de nuestros proyectos.";
  - **canales:** WhatsApp (el general, con el mensaje del botón general), "Llamar" (`tel:` con `public_phone`) y "Correo" (`mailto:` con `public_email`), cada uno solo con su dato y con nombre accesible ("Escribir por WhatsApp", "Llamar a :nombre comercial", "Enviar un correo a :nombre comercial"). Junto a "Llamar" y "Correo", el número (`ColombianPhone::format`) y el correo como texto (decisión 1). Debajo, la dirección y el horario, solo con datos, y las redes de la empresa con ícono y nombre (`target="_blank"`, `rel="noopener noreferrer"`), solo las que tienen dirección;
  - **formulario** "Agende su visita" en modo selector de proyecto (`id="agendar-visita"`), sobre fondo noche como "Camine el terreno"; solo con política publicada y con proyectos publicados, como en el inicio;
  - en escritorio, los canales a la izquierda y el formulario a la derecha; sin formulario, una sola columna. En el celular, en el orden del documento: canales y luego formulario;
  - sin barra fija del celular ni WhatsApp flotante (la página es de contacto y los botones están arriba, como en `/asesores`), así que nunca hay dos WhatsApp a la vez;
  - SEO: meta descripción propia ("Escríbanos por WhatsApp, llámenos o agende una visita a nuestros proyectos de lotes."), `canonical` de `APP_URL`, Open Graph con el logo; en el sitemap sin `lastmod` (salvo la decisión 3);
  - el correo de avisos (`contact_email`) nunca aparece en la página, ni sin correo público;
  - número fijo de consultas.
- **Componentes:** los botones de contacto de los asesores (`x-site.advisor-actions`) y los íconos de redes del pie pasan a componentes reutilizables que reciben los datos (nombre, WhatsApp, teléfono, correo; las redes), para no duplicar marcado. Los asesores siguen sin el teléfono ni el correo como texto.
- **Menú:** "Contacto" lleva a `/contacto` (ya no a `#contacto`) y se marca con `aria-current="page"` en esa página. El pie conserva su id `contacto` (lo usan la barra y el flotante para ocultarse).
- **Pie:** en la columna "Contacto", además del WhatsApp general, "Llamar" y "Correo" con los datos públicos (solo botones, sin el texto), y la dirección y el horario como texto, solo con datos. Las redes siguen debajo del logo.
- **Redirección:** se quita `Route::permanentRedirect('contacto', '/#contacto')` de E7-1; la dirección vieja muestra la página nueva (200).
- **Espacios después del pie:** se quitan el del WhatsApp flotante y el de la barra del celular (problema 2).
- **Pruebas:**
  - `/contacto`: título, frase, ruta de navegación con `aria-current` y su `BreadcrumbList`, meta descripción y `canonical`; en el sitemap;
  - cada canal solo con su dato (WhatsApp, "Llamar" con el número como texto, "Correo" con el correo como texto, dirección, horario con sus saltos de línea y escapado, cada red); el correo de avisos nunca aparece;
  - sin ningún canal ni formulario: el aviso, `noindex, follow`, fuera del sitemap y "Contacto" sigue en el menú;
  - el formulario solo con política publicada y proyectos publicados; el selector ofrece solo publicados;
  - sin barra fija ni WhatsApp flotante en `/contacto`;
  - el menú: "Contacto" lleva a `/contacto` y `aria-current="page"` solo ahí;
  - "Agendar visita" del encabezado y de la barra del catálogo llevan a `/contacto#agendar-visita`; en el inicio, las fichas y `/contacto`, a `#agendar-visita`;
  - el pie: "Llamar", "Correo", dirección y horario solo con datos, sin el número ni el correo como texto;
  - en ninguna página queda espacio reservado después del pie;
  - `/contacto` responde 200, no 301 (cambia `LegacyRedirectsTest`), y cambian las pruebas del menú (`AdvisorsPageTest`);
  - panel: solo el administrador cambia los campos nuevos; se rechazan un teléfono inválido, un correo inválido y una dirección o un horario de más de 200 caracteres; el correo se guarda en minúsculas; la base rechaza un teléfono fuera de formato;
  - número fijo de consultas en `/contacto`.
- **Revisión en el navegador** (escritorio, tableta y celular): la página de contacto con y sin formulario, el pie con los datos nuevos, que no quede franja blanca debajo del pie y "Contacto" marcado en el menú.

### E8b — Despliegue completo en el subdominio de pruebas

Es el siguiente entregable (E8a terminó el 2026-12-29). Se despliega con `v1.0.0-rc.4`.

**Orden de los pasos** (los comandos están en el punto 13 de `docs/despliegue.md`):

| Paso | Quién | Qué |
|---|---|---|
| A | Claude, repositorio | `v1.0.0-rc.4` con `legacy:verify`, el avance de `legacy:import`, el reinicio del PHP de la web al cambiar de versión y `vite-plus` 1.12.0, sin migraciones nuevas |
| B | Dueño, cPanel y Terminal | Base definitiva con los dos usuarios de E8a; usuario con solo `SELECT` sobre la base anterior; ruta de `<panel_anterior>` con `realpath`, comprobando que existe y que tiene archivos |
| C | Dueño, Terminal | Copia de la base de E8a; `DB_DATABASE` y `LEGACY_*` en `shared/.env`; desplegar rc.4 (migra la base definitiva); apartar los medios de prueba, porque los proyectos nuevos empiezan otra vez en el número 1; primer administrador; prueba del cambio inmediato de versión (abajo) |
| D | Dueño, Terminal | `legacy:import --dry-run` y revisión del reporte |
| E | Dueño, Terminal | Copia de la base y de `storage`, e importación real |
| **E2** | Dueño, Terminal | **`legacy:verify`, justo después de importar, antes de asignar asesores o editar nada: debe terminar en 0 diferencias** |
| F | Dueño, Terminal | Prueba de restauración en una base aparte |
| G | Dueño, cPanel y Terminal | opcache, solo si el cambio inmediato de versión funcionó en el paso C, con la prueba de `rollback.sh` y `deploy.sh` (abajo) |
| H | Dueño o editor, panel | Revisión del contenido, que empieza por **asignar los asesores a mano en el panel** (quién y cuándo se define después de importar) |
| H2 | Dueño, cPanel y Terminal | Con las fotos y los videos confirmados, quitar `LEGACY_*`, el usuario de lectura y la carpeta de videos de reemplazo, antes de E8c |
| I | Dueño, cPanel | Borrar la base desechable de E8a |
| J | Claude, repositorio | Registro de resultados, sin datos reales. El dueño borra `~/respaldos-e8b`, salvo `despues-de-importar.sql.gz`, que se guarda hasta E8c |

**Datos de la base anterior (dueño, 2026-12-29):** 14 proyectos sin borrar, 11 asesores, todos activos, y `properties` vacía. Por eso `AssignLegacyAdvisors` no asigna ninguno y las asignaciones se hacen a mano en el panel. `legacy:verify` se corre **antes**: después marcaría como diferencia cada asignación hecha a mano, porque ningún inmueble la respalda.

**Corrección de `legacy:import` en rc.4** (aprobada el 2026-12-29):

- imprime cada asesor y cada proyecto al terminarlo, con un contador (`[3/14]`);
- termina con código 1 si algo no se importó por un error (un asesor, un proyecto o un video pendiente); una foto o un dato que no cumple las reglas no es un error y solo va al reporte;
- si se corta o falla, **basta repetirla**: lo importado no cambia y sigue con lo que falta. Un proyecto que falló y entra en la repetición queda al final del orden manual;
- la asignación sigue al final, fuera de la transacción de cada proyecto (decisión del dueño: con `properties` vacía no hay nada que asignar), y no se cuentan las fotos antes;
- **duración estimada para 14 proyectos:** de 5 a 20 minutos con unas 15 fotos por proyecto, y hasta 40 con el máximo de 40 fotos en todos. Sale de 0,5 a 0,9 s por foto en el computador y de suponer el hosting de 2 a 4 veces más lento.

**Cambio inmediato de versión, paso C:** al desplegar rc.4, con opcache apagado, el JavaScript principal de la página de ingreso (`app-*.js`) debe pasar de inmediato del de rc.3 al de rc.4 (punto 4.1 de la guía). Como ese despliegue migra y puede tardar más de 2 minutos (el plazo en que la memoria vence sola), la prueba que decide se hace después de crear el administrador: `rollback.sh` a rc.3 y de vuelta a rc.4, sin migraciones. El regreso se corre con `releases/v1.0.0-rc.4/deploy/rollback.sh`: el de `current` sería el de rc.3, que no reinicia el PHP, y daría un falso negativo (punto 8.1 de la guía). Antes de cada cambio, el sitio queda en reposo más de 2 minutos: el plazo corre desde que PHP memorizó la ruta, y sin el reposo podría dar un falso positivo. Se compara ese archivo y no `/panel/servidor` porque la base nueva todavía no tiene usuarios; los nombres son distintos por el cambio de `vite-plus` (el CSS se llama igual en los dos paquetes).

**Paso G, opcache** (comandos en el punto 13.11 de la guía): después de importar y antes de la revisión, y solo si la prueba del paso C salió bien. Con opcache activo:

1. `/panel/servidor` muestra opcache activo y `v1.0.0-rc.4`;
2. `rollback.sh` a `v1.0.0-rc.3`: la versión debe cambiar de inmediato y no alternar;
3. borrar `releases/v1.0.0-rc.4`, comprobando antes que `current` no apunta a ella (`deploy.sh` rechaza una versión que ya está en `releases/`), subir otra vez su paquete y ejecutar `deploy.sh` (el de rc.3 llama al `activate.sh` de rc.4, que sí reinicia el PHP): `v1.0.0-rc.4` de inmediato;
4. repetir la revisión de los otros sitios de la cuenta.

Si el reinicio no tiene efecto, opcache no se activa y se sigue el punto 4.2 de la guía.

**`legacy:verify`** (agregado el 2026-12-29 a pedido del dueño): compara la base nueva con la anterior por `legacy_id`, nunca por nombre ni posición. Solo lee, en las dos bases.

- **Diferencias** (código 1):
  - un nombre de proyecto o asesor distinto (con `trim`);
  - un proyecto o asesor que falta, que no existe en la base anterior o que allí estaba borrado o inactivo;
  - una foto cuyo `legacy_path` no es de la portada ni de la galería de su proyecto, en cualquiera de los tamaños que usa el importador;
  - una imagen importada dos veces en el mismo proyecto;
  - un video, archivo o enlace, que no sale del campo `videos` de su proyecto;
  - una asignación sin inmueble en común, o dos importados con un inmueble en común y sin asignar.
- **Avisos** (no cambian el código): pares sin asignar con su motivo, nombres que la importación no acepta, y fotos o videos que faltan (el motivo está en el reporte de `legacy:import`: el comando no abre archivos).
- **Resumen:** proyectos, asesores activos, fotos, proyectos con video y asignaciones, en la base anterior y en la nueva.
- **Salida:** números en lugar de nombres, sin teléfonos, correos ni rutas; un error de base de datos solo muestra su tipo y su código. Código 2 si no pudo comparar.
- Lo agregado en el panel (sin `legacy_id` ni `legacy_path`) no se compara; las asignaciones de ese tipo se cuentan en un aviso. La foto de cada asesor tampoco: el importador no guarda su ruta anterior. Límite conocido: si la portada de un proyecto solo trae un tamaño reducido y la galería trae la misma imagen con su original, entra dos veces y no se detecta: la revisión del contenido incluye buscar fotos repetidas en cada galería.

- Subida de la versión final, migraciones con el dueño, importación real, invitación de usuarios, revisión de contenido y publicación por el editor. El subdominio sigue protegido con usuario y contraseña.
- **Antes (agregado el 2026-12-27, con el plan detallado de E8a):**
  - revisar el uso de archivos (inodos) antes de la importación (la papelera ya se vació el 2026-12-29);
  - base definitiva `CUENTA_<base>` con su `ALTER DATABASE` y los privilegios de los dos usuarios; `shared/.env` apunta a ella; se vacían `shared/storage/app/public` y `shared/storage/app/private` (medios de las pruebas de E8a); el dueño borra la base desechable de E8a desde cPanel; migraciones y `users:create` otra vez con `deploy/` (punto 3 de E8a).
- **Importación real** (E7-2) desde la Terminal, primero con `--dry-run`, con `nohup` y la salida en un log de `~/respaldos-e8b` (corregido el 2026-12-29). Si se corta, se repite. Antes, revisar disco e inodos con lo que mida el `--dry-run` (cada foto deja dos archivos).
- **opcache:** se activa aquí, después de importar y antes de la revisión del contenido (paso G), con la revisión de los otros sitios de la cuenta (punto 7 de E8a).
- **Usuarios:** los enlaces de invitación llevan el host del subdominio y vencen en 72 horas: en E8b se invita solo a quien revisa el contenido; los asesores, después de E8c. En el subdominio, doble factor solo con código (TOTP), sin passkeys: dependen del dominio y no servirían después de E8c.
- **Copias de seguridad:** herramienta del hosting (frecuencia y retención definidas) y restauración de prueba en una base desechable: los triggers existen y su `DEFINER` es `CUENTA_inmobiliaria_owner@localhost`. La copia que hace `activate.sh` en E8b es de la base vacía: se restaura una manual hecha con las mismas opciones, y de la de `backups/` solo se revisa el juego de caracteres (corregido el 2026-12-29).
- La migración de E4a confirma que el usuario dueño puede crear triggers en producción (falla si no).
- Correo saliente: el SPF ya incluye `include:relay.mailchannels.net` (verificado el 2026-12-27). Falta revisar el DKIM ("Email Deliverability" de cPanel); nunca "Repair" sin revisarlo (E8a-5, hallazgo 7).
- Política de tratamiento de datos publicada (requisito de `docs/pendientes.md`).
- El commit solo registra hallazgos en `docs/`, sin datos reales.

### E8c — Cambio de dominio y apagado de la página anterior

Corregido el 2026-12-27: el dominio principal de la cuenta y `public_html` son el sitio activo de otro negocio y **nunca se tocan**. Lo que cambia son los dominios de la marca, que hoy publican la página anterior desde otra carpeta: el normal, su variante con ñ y uno que redirige.

- El dominio normal de la marca pasa a la raíz del documento `inmobiliaria/current/public` y es el nuevo `APP_URL`. La variante con ñ y el dominio que redirige llevan al normal con 301 (cómo se configura cada uno, con su certificado, se define al planear E8c).
- **Punto abierto:** qué hacer con el subdominio `app.` del panel de la página anterior (apagarlo con ella, redirigirlo al ingreso del panel nuevo o al sitio). Se decide al planear E8c.
- Se borra `shared/htaccess-staging` y se vuelve a armar el `.htaccess` de la versión actual; `APP_ENV=production`, el `APP_URL` nuevo y `artisan optimize`; se quita el subdominio de pruebas.
- HSTS: primero 1 día y después 1 año, sin `includeSubDomains` ni `preload`.
- Todos inician sesión de nuevo (la cookie es del host); las passkeys se registran otra vez.
- **La página anterior se apaga:** no queda en línea en ningún dominio ni subdominio. Su base y sus archivos se conservan unas semanas como respaldo, accesibles solo desde cPanel (el usuario de solo lectura ya se borró en E8b); después el dueño del producto decide eliminarlos.
- Antes: el reporte de la importación real de E8b está revisado (la página anterior se elimina después).
- Se comprueban las redirecciones de la página anterior (la ficha de un proyecto, `/blog`, `/blog/`, `/blog/a/b` y `/agentes`, por ejemplo con `curl -I`; `/contacto` responde 200 desde E5e) y el `sitemap.xml`. En el hosting, la regla de barra final de `public/.htaccess` hace que `/blog/` pase por dos 301 (a `/blog` y luego a `/proyectos`): el destino es el correcto.
- `app:doctor` en modo producción (200 sin `noindex` y sin `hit` de lscache) y la misma revisión de `curl -I` de E8a.
- Se comprueba que ya no estén las `LEGACY_*` en el `.env`, el usuario de solo lectura ni la carpeta de videos de reemplazo (se quitan en E8b, paso H2).
- **Limpieza final (después de E8c; corregido el 2026-12-29):** el dueño borra la base del WordPress abandonado de la cuenta (su carpeta ya no existe: la papelera se vació el 2026-12-29). También quita la carpeta `~/proteccion-inmobiliaria` y su protección en "Privacidad de directorios".

## Verificar en el hosting (antes de E8a)

Respondido por el dueño del producto el 2026-12-27 (abajo, "Resultado"). Preguntas originales:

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

### Resultado (2026-12-27)

- Hosting compartido con cPanel y CloudLinux; servidor web LiteSpeed con lscache. La configuración de PHP es de toda la cuenta, compartida con otros sitios que no se tocan.
- PHP 8.3.38; el de consola es `/opt/alt/php83/usr/bin/php`. Están todas las extensiones que pide `composer.lock`. opcache apagado (ver E8a, punto 7).
- `memory_limit` 256M, `upload_max_filesize` y `post_max_size` 64M, `max_execution_time` 300, `date.timezone` UTC. El servidor web acepta subidas de 60 MB (probado).
- Hay Terminal en cPanel y Git 2.56.0. No hay Composer ni Node.
- Los enlaces simbólicos funcionan (probado): el enlace `public/storage` sirve y no hace falta la alternativa `public/media`.
- MariaDB 10.11.20.
- Disco con espacio de sobra; el límite de archivos (inodos) va en 63 % (157.000 de 250.000). Corregido el 2026-12-29: la carpeta del WordPress abandonado ya no está (papelera vaciada); queda su base, que se borra después de E8c (ver E8a, punto 2).
- Cada dominio o subdominio puede apuntar a cualquier carpeta. Se pueden crear subdominios, bases de datos y la cuenta de correo de los avisos. Hay copias de seguridad automáticas (frecuencia y retención: E8b).
- `public_html` y el dominio principal de la cuenta son el sitio activo de otro negocio: nunca se tocan. La página anterior está en otra carpeta y la publican los dominios de la marca (el normal, su variante con ñ y uno que redirige) y el subdominio `app.` de su panel.
- Comprobado en E8a-5 (2026-12-29; ver "Resultado de E8a-5"):
  - `proc_open` en el PHP de consola (`app:doctor`, sin fallas);
  - cPanel acepta una raíz del documento que pasa por un enlace simbólico;
  - "Privacidad de directorios" muestra carpetas fuera de `public_html`;
  - LiteSpeed acepta la protección de la plantilla;
  - bash 4.4.20;
  - `mysqldump` llega a la base (copia previa a las migraciones de la primera instalación).
