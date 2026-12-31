# Inmobiliaria

Comunicación con el dueño del producto: siempre en español (mensajes, resúmenes, planes y preguntas). Código, identificadores y mensajes de commit en inglés.

Sistema para una inmobiliaria de venta de lotes. Laravel 13, PHP 8.3, Livewire 4 (kit oficial con Fortify y Flux, solo componentes gratuitos), MariaDB 10.11, Pest 4. Código en inglés; textos de la interfaz en español. Plan vigente: `docs/specs/`. Pendientes: `docs/pendientes.md`.

## Comandos

- `composer check`: Pint + Larastan nivel 7 + pruebas (la red de calidad completa). Desde Claude no sirve (ver trampas): correr por separado:
  - `vendor/bin/pint --test` (formatear: `vendor/bin/pint`)
  - `vendor/bin/phpstan analyse --memory-limit=1G`
  - `php artisan test --compact`, **solo**, sin `cd` ni tuberías.
- Migrar: `php artisan migrate --database=mysql_owner` (desarrollo) y `... --env=testing` (base de pruebas). Nunca con la conexión por defecto.
- Frontend: `npm run build` (los assets se compilan en local; producción no tiene Node).
- Paquete de despliegue: `deploy/build.sh vX.Y.Z` (desde el tag; `deploy/build.sh v0.0.0-test.1 HEAD` para uno de prueba). Sale en `dist/`; el tag y su push, con aprobación. Instalarlo es del dueño, con `docs/despliegue.md`.
- Usuarios de base de datos: `database/sql/users.sql`, ejecutado por el usuario según `docs/database-users.md`.
- Base local: contenedor Docker `inmobiliaria-mariadb` en `127.0.0.1:3307`. Lo administra el usuario (`docker start|stop inmobiliaria-mariadb`, `docker exec -i inmobiliaria-mariadb mariadb -uroot`), no Claude.

## Decisiones del proyecto

- Motor: MariaDB 10.11 en local (Docker), CI y producción (10.11.20, con el reloj del servidor en -05:00, `sql_mode` vacío y `latin1` como juego de caracteres del servidor; local y CI imitan esos ajustes). Las conexiones conservan los nombres `mysql` y `mysql_owner`, pero usan el driver `mariadb`. El hosting cambia la versión de parche sin avisar: al inicio de cada fase, el dueño del producto revisa `SELECT VERSION()` en phpMyAdmin.
- Zona horaria: se guarda y se calcula en UTC (`app.timezone`) y se muestra en `America/Bogota` (`app.display_timezone`), convirtiendo solo al presentar. Toda conexión MariaDB fuerza la sesión a `'+00:00'` para que `CURRENT_TIMESTAMP` y `NOW()` coincidan con PHP (lo verifica `DatabaseServerTest`).
- Dos usuarios de base de datos: la aplicación y las pruebas usan `inmobiliaria_app` (solo SELECT, INSERT, UPDATE, DELETE). `inmobiliaria_owner` (conexión `mysql_owner`) solo para migraciones.
- Bases: `inmobiliaria` (desarrollo), `inmobiliaria_test` (pruebas), `inmobiliaria_test_hook` (hook Stop) e `inmobiliaria_legacy_test` (copia inventada de la base de la página anterior, solo lectura, para las pruebas de E7-2).
- Pruebas siempre contra MariaDB, nunca SQLite. Usan `DatabaseTransactions` sobre un esquema ya migrado por el dueño; prohibido `RefreshDatabase`, `DatabaseMigrations`, `DatabaseTruncation` (hay una prueba que lo verifica). `TestCase` aborta si la base no termina en `_test` o `_test_hook`.
- Idioma: `es` como locale y fallback. Todo texto visible pasa por `__()` y se traduce en `lang/es.json` / `lang/es/*.php`. En pruebas, comparar contra `__('texto')` o el español literal, nunca contra el inglés.
- Calidad: Larastan nivel 7 sin baseline sobre `app/`, `bootstrap/app.php`, `config/`, `database/` y `routes/`. El hook Stop (`.claude/hooks/quality-gate.sh`) no deja terminar el turno si fallan Pint, Larastan o las pruebas.
- Revisión por bloque: agente `revisor-cumplimiento` (`.claude/agents/`, solo lectura con Read, Grep y Glob) contra `docs/specs/` y este archivo.
- Git: Conventional Commits, un commit por entregable, PR hacia `main` sin squash. `git push`, `gh pr merge`, `gh api` y cambios al repositorio siempre con aprobación del usuario.
- Secretos: nunca leer ni mostrar `.env`/`.env.testing`, ni pedir contraseñas. Prohibidos `migrate:fresh`, `migrate:refresh`, `migrate:reset` y `db:wipe`. Ninguna contraseña en archivos versionados, sin excepciones. En el CI, el root del contenedor desechable no tiene contraseña: solo existe como `root@localhost` y se alcanza únicamente con `docker exec`. Un paso del CI falla si root entra por el puerto publicado o si los logs del contenedor muestran una contraseña generada (`MARIADB_RANDOM_ROOT_PASSWORD` la imprimiría, y esos logs son públicos).
- Sin registro abierto ni autoeliminación de cuentas. Los usuarios los invita un administrador desde el panel (`/panel/usuarios`) o con `php artisan users:invite {email} --role= --name=` (no interactivo, apto para cron): el usuario nace sin contraseña y la define desde el enlace del correo (broker `invitations`, 72 horas), lo que también verifica su correo. `php artisan users:create` (interactivo, contraseña oculta, sin opción `--password` a propósito) queda para el primer administrador cuando aún no hay correo.
- Roles (`App\Enums\Role`, uno por usuario, nunca asignable en masa): `admin`, `editor`, `advisor`. Autorización con Policies; cada acción de Livewire autoriza por su cuenta. Los administradores deben confirmar el doble factor para usar el panel (`RequireTwoFactorForAdmins`); si lo pierden, `php artisan users:reset-two-factor {email}` (solo consola, pide confirmación y deja registro en el log). Siempre queda al menos un administrador activo, y nadie cambia su propio rol ni se desactiva a sí mismo.
- Usuarios desactivados (`deactivated_at`): no inician sesión, se borran sus sesiones y `EnsureUserIsActive` los saca en la siguiente petición, entren como entren (contraseña, passkey o "recordarme").
- Fechas y pesos en pantalla con `App\Support\Format` (`dateTime`, `date`, `money`): convierte de UTC a `app.display_timezone` solo al mostrar y no depende de `intl`. Una columna `date` (fecha de calendario, como `received_on`) no es un instante: se muestra con `Format::calendarDate`, sin convertir. Las cuotas de un plan se escriben con `Format::installments()`: "23 × $ X y la última de $ Y", o "24 × $ X" si todas son iguales.
- Proyectos: nunca se borran, se despublican. Desde el panel, el municipio siempre es obligatorio (solo los borradores importados pueden no tenerlo) y un borrador puede no tener financiación; publicar exige municipio, zona, financiación completa y una foto de portada (`Project::missingForPublication()` y el CHECK `projects_published_is_complete` van a la par, salvo la portada: está en otra tabla y un CHECK no la ve, así que esa regla es solo de la aplicación; un proyecto publicado no puede borrar su última foto). El slug se fija al crear, nunca es solo dígitos (así no choca con la dirección vieja de un proyecto, `/proyectos/{número}`, que redirige por `legacy_id`; E7) y no cambia al renombrar. Pesos en enteros (`unsignedBigInteger`). La descripción es Markdown y se muestra solo con `descriptionHtml()` (`SafeMarkdown`), que quita todo HTML, los enlaces inseguros y las imágenes (deja su texto alternativo) y respeta cada salto de línea (las descripciones se escriben un renglón por línea, con emojis). `reservation_days` es la vigencia de la separación (días que el lote queda separado), no un plazo de pago; es una regla interna: solo el administrador la ve y la cambia (`ProjectPolicy::manageInternalRules`), y nunca va al sitio público. `reference_price_per_m2` (valor del m² de referencia) lo ven todos los roles del panel y solo el administrador lo cambia (la misma habilidad; lo que envíe un editor se ignora); el sitio público lo muestra como "Valor del m²" en la ficha del proyecto (decisión del 2026-12-07), y la ficha de cada unidad, su `price_per_m2`; la marca "personalizado" nunca sale del panel. Datos de la ficha (todos opcionales; en el sitio, cada bloque solo con datos): resumen (280 caracteres), servicios de una lista fija (`App\Enums\ProjectServiceType`, aparte de las amenidades), tiempos de llegada (hasta 8, ordenables), brochure y masterplan, que cambian administrador y editor; los datos jurídicos (escritura, licencia de parcelación y "El precio incluye") son públicos, pero solo el administrador los cambia (`ProjectPolicy::manageLegalInfo`; lo que envíe otro rol se ignora). El tamaño de los lotes nunca se escribe: se calcula de las unidades a la venta (`Format::lotSizes`).
- Financiación: condiciones FIJAS por proyecto, sin intereses (`reservation_amount`, `down_payment_percent`, `down_payment_installments`, `balance_installments`); el cliente no elige porcentaje ni plazos, y lo que negocie un asesor va en la separación, nunca en el proyecto. Todo plan de pagos se calcula con `App\Support\InstallmentPlan` (pura, enteros en COP; la separación se descuenta de la inicial y la suma da el precio exacto). El proyecto solo define las reglas: el plan se muestra en la ficha de cada unidad (`Project::installmentPlanFor($precio)`), a todos los roles y nunca para una vendida. En los formularios, los montos llevan prefijo "$" y puntos de miles mientras se escriben (`mask:dynamic="$money($input, ',', '.', 0)"`; `MoneyInput` acepta ambos formatos) y el porcentaje, sufijo "%". Montos escritos en el panel con `App\Support\MoneyInput`.
- Unidades: nunca se borran (como los proyectos); una creada por error se bloquea con la nota "Creada por error". El precio nunca se escribe: siempre es área × valor del m², redondeado al millar más cercano (500 sube), con `App\Support\UnitPrice` (enteros, área en centésimas con `App\Support\AreaInput`) y el CHECK `units_price_is_computed` a la par. Una unidad toma el valor de referencia del proyecto salvo que el administrador escriba otro (`price_per_m2_is_custom`, marca que solo ve el administrador); cambiar la referencia no cambia las unidades existentes: se aplica a propósito con "Aplicar el nuevo valor a las unidades disponibles" o, por unidad, con "Volver al valor de referencia". Solo el administrador crea unidades, cambia estado, código, tipo, área y valor del m² (nunca de una vendida); el editor solo la descripción. Cada cambio va a su historial de solo inserción, con nota y protegido con triggers (`App\Support\AppendOnlyTable`): estados en `unit_events`, precio en `unit_price_changes`, código y tipo en `unit_corrections`. Los cambios de una unidad la bloquean con `App\Actions\Units\LockUnit` (`FOR UPDATE NOWAIT`). La carga CSV (`App\Support\UnitCsvReader`, 1 MB y 1.000 filas) es todo o nada: el componente guarda solo el archivo temporal, la vista previa muestra antes de confirmar el total de unidades y la suma de sus precios, y al confirmar se relee y se valida otra vez.
- Medios: disco y límites en `config/media.php` (`MEDIA_DISK`, por defecto `public` con `storage:link`). El límite real de subida es el menor entre la configuración y lo que acepta PHP (`App\Support\UploadLimit`): Livewire 4.4 envía cada archivo en una sola petición, así que nunca dar por hecho que el servidor admite 50 MB; la regla temporal de Livewire se ajusta desde ahí en `AppServiceProvider`. Fotos solo con `App\Support\PhotoProcessor` (tipo real por contenido, megapíxeles antes de decodificar, WebP sin EXIF ni GPS), una por petición. Video: enlace de YouTube/Vimeo (proveedor + id, `App\Support\VideoLink`) recomendado, o `.mp4` validado por contenido. Brochure: PDF validado por contenido, en el disco privado `media.brochure.disk` (nunca bajo `public/`; `brochure_path` no es columna pública) y servido solo como descarga desde `site.brochure`, de proyectos publicados (`attachment`, `nosniff`). Masterplan (en pantalla, "Plano general"; el nombre interno sigue siendo `masterplan`): imagen con `PhotoProcessor`, ampliable en el sitio tras un clic. Reproductores y mapa del sitio público solo tras un clic.
- Amenidades: catálogo en `amenities`, solo del administrador (`AmenityPolicy`); una en uso nunca se borra (clave foránea `restrict`), se desactiva, y desactivar solo la retira del selector: los proyectos que ya la tienen la siguen mostrando. Íconos solo de `App\Enums\AmenityIcon`, una lista curada de Lucide (ISC, licencia en `resources/views/flux/icon/LICENSE-lucide.txt`) importada con `php artisan flux:icon` (necesita red); un archivo en `resources/views/flux/icon/` con el nombre de un ícono de Heroicons reemplaza al de Flux en todo el panel, así que nunca usar esos nombres (`AmenitiesTableTest` lo vigila). Por proyecto (`amenity_project`): orden y estado `ready`, `under_construction` o `planned` (`App\Enums\AmenityStatus`; el filtro del sitio cuenta solo las dos primeras); las eligen administrador y editor (`ProjectPolicy::update`) con `App\Actions\Projects\SetProjectAmenities`, desde el formulario del proyecto (en la misma transacción que el proyecto) o desde "Elegir amenidades" en la ficha (donde se ordenan). En el formulario, solo el administrador agrega al catálogo, con `App\Actions\Amenities\FindOrCreateAmenity`: un nombre que ya existe (sin distinguir mayúsculas ni tildes) se marca y, si estaba inactivo, se reactiva; nunca se duplica.
- Separaciones (`reservations`): existen cuando se recibe el pago (`amount_received` > 0 y `received_on`, no posterior al día de Bogotá de la separación). Se separa solo con `App\Actions\Reservations\ReserveUnit` (unidad con `FOR UPDATE NOWAIT`, 1205 y 1213 → "Otro asesor está separando…", 1062 → "ya está separada"); no exige proyecto publicado, sí condiciones de venta completas. Guardan una COPIA de las condiciones (precio acordado y las cuatro de financiación): cambiar la unidad o el proyecto no altera lo pactado; solo el administrador las cambia, con nota (`ChangeReservationTerms`, historial `reservation_term_changes`), y el plan de una separación es `Reservation::installmentPlan()`. Una sola activa por unidad (`active_unit_id` generada con índice único); vigente = `Reservation::current()` (activa y antes de `expires_at`, el final del día en Bogotá: `App\Support\ReservationDeadline`), así que una vencida no bloquea aunque el cron no haya corrido. "Separada" nunca se guarda en `units.status`. Unidad con separación vigente: no se bloquea ni se vende directamente y queda fuera de la acción masiva; toda escritura de separaciones bloquea antes la unidad (siempre unidad primero), y la consulta de separaciones es una lectura normal hecha justo después de bloquearla, sin lecturas normales antes en esa transacción (así ve lo último confirmado; una lectura bloqueante tomaría bloqueos de hueco e interbloquearía separaciones de unidades vecinas). En el resumen del proyecto y en el filtro de unidades, una separada no cuenta como disponible (`Project::unitCounts()`). Historial en `reservation_events` (solo inserción; `user_id` NULL solo cuando el sistema vence). Datos del cliente (Ley 1581): solo el asesor dueño y el administrador (`ReservationPolicy::viewClientData`), y van en `$hidden`. El administrador puede separar a nombre de un asesor activo; el editor no separa. Liberar (dueño o administrador), prorrogar (administrador; topes en `config/reservations.php`, historial `reservation_extensions`) y convertir en venta (administrador; la unidad pasa a `sold` con `unit_events.reservation_id` y una nota fija, porque el historial de la unidad lo ven todos) solo sobre una vigente, con nota (`App\Support\HistoryNote`) y con `LockCurrentReservation` (unidad y luego separación). Las pantallas llaman a `ReserveUnit` y a esas acciones directamente, nunca dentro de una transacción propia (lo prueba el nivel de transacción de cada consulta). `reservations:expire` vence fila por fila con la unidad bloqueada (omite las ocupadas); corre a las 00:05 en Bogotá y cada hora (`routes/console.php`). El detalle de una separación es solo del dueño y del administrador (las notas son texto libre); la lista muestra a todos la disponibilidad. La suite `tests/Concurrency/` usa dos conexiones reales sin `DatabaseTransactions` (`Tests\ConcurrencyTestCase`): borra lo que crea y la acción probada corre dentro de una transacción que siempre se revierte, así que nunca confirma filas de historial.
- Solicitudes de visita (`leads`, "Agende su visita"; Ley 1581): el formulario (`site.visit-request`, en las fichas del proyecto y de la unidad, en el bloque "Camine el terreno antes de decidir" del inicio y en `/contacto`, donde ofrece los publicados) existe solo con una política publicada, igual que el botón "Agendar visita" del encabezado (lleva al formulario de la página o, sin él, al de `/contacto`: `#agendar-visita`), exige la casilla y guarda la versión aceptada (`privacy_policy_id`, FK `restrict`) y la fecha; si la política cambió desde que se abrió, rechaza el envío y pide aceptar la nueva. Se guarda solo con `App\Actions\Leads\SubmitVisitRequest`. Antispam sin terceros: campo trampa y tiempo mínimo (`openedAt` bloqueado) que descartan en silencio, y límite por visitante (`App\Support\VisitRequestLimiter`, `config/leads.php`) cuya llave es un HMAC de la IP con `app.key`, nunca la IP; la IP no se guarda. El mismo celular para el mismo proyecto en 24 horas se suma a la solicitud existente. Se asigna al primer asesor del proyecto (orden del proyecto) con cuenta activa de asesor, o queda sin asignar; el administrador reasigna solo a asesores activos. Una solicitud de un asesor desactivado (o que ya no es asesor) sigue asignada a él y el panel lo marca para reasignarla; el detalle vuelve a autorizar en cada petición, así que deja de mostrarse en cuanto se reasigna (`leads.assigned_user_id` es `nullOnDelete`, pero las cuentas no se borran y el historial las retiene con `restrict`). Datos del visitante solo para el asesor asignado y el administrador (`LeadPolicy::viewContactData`), en `$hidden`; el editor no ve solicitudes. Avisos (`NewLeadNotification`, en cola) al correo general y al asesor: proyecto, nombre, celular, preferencia y enlace, nunca el mensaje ni el correo del visitante. Historial `lead_events` de solo inserción con triggers, pero con FK `cascadeOnDelete` (MariaDB no dispara triggers en cascadas): se borra solo con su solicitud. Borrar a pedido del titular es solo del administrador, con motivo en el log y sin datos del visitante. Conservación: `leads:purge` borra lo que lleva 24 meses sin movimiento (`last_activity_at`, comprobado otra vez con la fila bloqueada), a diario a las 03:00 de Bogotá. La cola se procesa desde `schedule:run` con `queue:work --stop-when-empty --max-time=50` cada minuto, sin solaparse (candado de 5 minutos).
- Asesores: perfiles en `advisors`. Teléfono y WhatsApp con `App\Support\ColombianPhone` (`+57` y diez dígitos; WhatsApp solo celular). Sus datos de contacto son personales (Ley 1581): el sitio público lee asesores solo con `Advisor::forPublicSite()` (solo públicos y solo columnas públicas; con un proyecto, en el orden elegido para ese proyecto, `advisor_project.sort_order`, no en el general), y un perfil es público solo con la autorización del asesor registrada en `public_authorized_at`, que se conserva al volverlo privado. Eliminar un perfil es solo del administrador, y nunca si su cuenta tiene separaciones (tampoco se le desvincula la cuenta; se comprueba con la cuenta bloqueada, `DeleteAdvisor::accountHasReservations`): se vuelve privado. Foto vertical 4:5 (800 × 1000, `PhotoProcessor::processPortrait()`), recortada desde arriba para no cortar la cabeza; en pantalla, siempre con `object-top`. Orden general (`advisors.sort_order`, `inSiteOrder()`): solo el administrador lo cambia, en "Orden de los asesores en el sitio" (`/panel/asesores/orden`, `AdvisorPolicy::arrange`) con `App\Actions\Advisors\MoveAdvisor` (arrastrar o "Subir"/"Bajar"; bloquea la lista y la renumera); el formulario no lo tiene y un asesor nuevo va al final (`SaveAdvisor`, el mayor + 1; la importación de E7 debe hacer lo mismo). Destacados: hasta 3 (`Advisor::MAX_FEATURED`), con `App\Actions\Advisors\SetAdvisorFeatured`: un cupo `featured_slot` de 1 a 3, único y con CHECK, que no ordena nada; un privado se puede destacar (ocupa cupo y nunca sale). Ni el orden ni la marca tocan `updated_at`, y ninguno cambia el orden por proyecto. Página pública `/asesores` ("Nuestro equipo", `SitePageController::advisors`): solo asesores públicos, los destacados primero en tarjeta grande y los demás después, cada grupo en el orden manual; cada tarjeta con la foto, el nombre y los proyectos publicados que atiende (orden del sitio, con enlace). Los botones de contacto de un asesor (en `/asesores` y en las fichas) son siempre `x-site.advisor-actions`: WhatsApp, "Llamar" (`tel:`) y "Correo" (`mailto:`), cada uno solo con su dato y con el nombre del asesor para lectores de pantalla; nunca el teléfono ni el correo como texto, ni si es interno o externo. Sin asesores públicos, la página es un aviso con `noindex, follow`, sin enlace en el menú y fuera del sitemap (`Advisor::anyPublic()`, leído una vez por petición). `/agentes` (la página anterior) responde 301 a `/asesores`.
- Direcciones de la página anterior (E7): `/agentes` → `/asesores`, `/blog` y todo lo que va debajo de `/blog/` → `/proyectos` (una regla general: el blog no se importa y ningún nombre de artículo va al repositorio), ambas con 301 (`Route::permanentRedirect`); `/contacto` ya no redirige: es la página de contacto (E5e). La ficha vieja de un proyecto, `/proyectos/{número}` (sin ceros a la izquierda ni más segmentos), redirige por `legacy_id` (`SitePageController::legacyProject`): 301 a la ficha si está publicado (leído con `forPublicSite()`), 302 al catálogo si existe sin publicar (de un borrador solo se comprueba que existe) y 404 si no existe. Cualquier otra dirección vieja da un 404 normal, nunca una redirección general al inicio.
- Importación de la página anterior (E7-2): `php artisan legacy:import {--dry-run} {--only=projects|advisors}` (`App\Actions\Legacy`, `App\Support\Legacy`), una sola vez en el subdominio de pruebas (E8b), primero con `--dry-run`; imprime cada asesor y proyecto al terminarlo, con un contador, y termina con código 1 si algo no se importó por un error; si se corta o falla, basta repetirla. Una segunda ejecución no duplica nada (`legacy_id`) y completa lo que falte, incluido el video que quedó pendiente, desde la carpeta de reemplazo. Lee su base solo por la conexión `legacy` (`LEGACY_DB_*`, usuario de solo lectura y sesión `READ ONLY`; nunca escribir el nombre real de la base ni prefijos de cuenta: `LEGACY_DB_DATABASE`) y sus archivos solo desde `LEGACY_STORAGE_PATH` (`config/legacy.php`, nunca rutas que salgan de la carpeta). Proyectos sin borrar, como borradores al final del orden manual (en el orden anterior), sin destacado, sin unidades, precios, financiación ni amenidades; fotos con `AddProjectPhoto` ("original" o el tamaño siguiente) y un solo video (el enlace antes que el `.mp4`) con las acciones del panel. Asesores solo activos, siempre privados y sin autorización registrada (se hacen públicos a mano con la autorización firmada), sin biografía, con los datos de contacto que pasen la validación. La asignación sale de `properties` (vacía en la base real: los asesores se asignan a mano en el panel, siempre después de `legacy:verify`, que marcaría cada una como diferencia). El reporte nunca muestra teléfonos, correos ni direcciones de redes. Justo después de importar, antes de asignar asesores o editar nada en el panel, `php artisan legacy:verify` (`VerifyLegacyImport`, solo lectura) compara las dos bases por `legacy_id`: código 0 sin diferencias, 1 con diferencias, 2 si no pudo comparar; su salida lleva números en lugar de nombres, sin rutas, y se puede pegar en el chat. Las pruebas leen `inmobiliaria_legacy_test` (`tests/Fixtures/legacy/legacy.sql`, solo datos inventados con `example.com`; la carga root y el usuario de la aplicación solo tiene `SELECT`; en local, mientras no esté cargada, esas pruebas se omiten con un aviso, y en el CI fallan). Se retira con la página anterior, después de E8c.
- Sitio público (sin sesión): lee proyectos solo con `Project::forPublicSite()` (publicados y solo `Project::PUBLIC_COLUMNS`, sin `reservation_days`; `updated_at` sí está, para el `lastmod` del sitemap). "Disponible" en el sitio es `Unit::forSale()` (estado disponible y sin separación vigente); las unidades se leen con `Unit::forPublicSite()` (solo `Unit::PUBLIC_COLUMNS`; los agregados, como el conteo, el menor precio o la lista de tipos, leen solo columnas públicas) y su estado público es `App\Enums\PublicUnitStatus` (Disponible, Separado, Vendido, No disponible; precio solo en las dos primeras, plan de pagos solo en una disponible). El mapa (Leaflet), los reproductores de YouTube/Vimeo y los videos `.mp4` no piden nada a terceros hasta el clic del visitante, y toda respuesta lleva `Referrer-Policy: strict-origin-when-cross-origin` (`SetReferrerPolicy`). Componentes propios en `resources/views/components/site/` (no Flux, salvo `<flux:icon>` para los íconos: es solo un SVG de Blade, sin JavaScript); el relleno lateral de `x-site.button` se cambia solo con su parámetro `padding`, nunca con una clase `px-*` (la de la base ganaría; `SiteNavigationTest` lo vigila) y layout `layouts/site`, siempre claro; todo el contenido va dentro de `<x-site.container>` (columna centrada de ancho máximo, también en el encabezado y el pie), salvo la foto a todo el ancho de las fichas en el celular. La zona `rural` se lee "Campestre" en el sitio y en el panel (solo la traducción); el catálogo (`site.project-catalog`) lleva los filtros en la URL con claves en español (los rangos del filtro por tamaño, `tamano`, y los presupuestos, `presupuesto`, en `config/catalog.php`: cada "Hasta $ X" es acumulado y solo "Más de" es un piso; un valor desconocido se ignora; una misma unidad a la venta debe cumplir tamaño, tipo y presupuesto) y un número fijo de consultas (agregados en subconsultas y carga anticipada). El inicio y el catálogo (con y sin filtros) van en el orden manual de "Orden en el sitio" (`/panel/proyectos/orden`, solo administrador, `ProjectPolicy::arrange`): `projects.sort_order` con el `id` de desempate (`inSiteOrder()`), cambiado solo con `App\Actions\Projects\MoveProject` (arrastrar o "Subir"/"Bajar"; bloquea la lista y la renumera); un proyecto nuevo va al final (`SaveProject`, el mayor + 1; la importación de E7 debe hacer lo mismo) y los borradores también tienen su lugar. Destacados: hasta 5 (`Project::MAX_FEATURED`), con `App\Actions\Projects\SetProjectFeatured`; la marca es un cupo `featured_slot` de 1 a 5, único y con CHECK (un CHECK no cuenta filas), que no ordena nada; un borrador se puede destacar (ocupa cupo y nunca sale). Ni el orden ni la marca tocan `updated_at` (el `lastmod` del sitemap). El inicio (`SitePageController::home`) muestra la portada (`Project::homeCovers()`: los destacados publicados en el orden manual; sin ellos, el primero del orden) con el buscador fijo encima (un formulario GET al catálogo con sus mismas claves; una sola fila desde 1024 px, el primer ancho en que caben enteras las opciones más largas, 2 columnas entre 640 y 1023 px y apilado por debajo: ningún texto de opción fijo se corta), las 6 primeras tarjetas del orden y "Ver todos los proyectos"; sin proyectos publicados, solo el título. Con varios destacados, la portada es un carrusel (`x-site.home-cover`, `coverCarousel`, Alpine y CSS): avanza cada 7 segundos, se pausa con el mouse encima, con el foco del teclado dentro y con la pestaña oculta, lleva puntos y botón de pausa (WCAG 2.2.2), y elegir un punto, tocar o deslizar lo detienen hasta "Reproducir", que lo reanuda aunque el mouse o el foco sigan dentro; con `prefers-reduced-motion` empieza detenido y solo avanza si el visitante lo pide; deslizar no traba el desplazamiento vertical (`touch-action: pan-y`, eventos pasivos); solo la primera foto con prioridad alta y las demás se piden después de cargar la página. Las tarjetas del inicio y del catálogo leen sus datos con `Project::withCardData()` y destacan hasta 4 amenidades (listas o en obra) justo debajo del nombre, en etiquetas arena, nunca en el azul de las acciones. El menú (Inicio, Proyectos, Asesores, Cómo comprar, Contacto; horizontal desde 1024 px, `lg`, y tras el botón "Menú" por debajo, que por debajo de 640 px es solo el ícono de tres rayas con `aria-label="Menú"`, `aria-expanded` y 44 px; ahí "Agendar visita" no cabe junto al logo y pasa a ser el primer elemento del menú, como botón; el logo nunca se encoge, se corta ni queda tapado (`shrink-0`) y nada del encabezado se superpone; "Asesores" solo con asesores públicos) marca la página actual con `aria-current="page"` (Inicio, Proyectos, Asesores o Contacto; "Cómo comprar" es un ancla y no); en las fichas del proyecto y de la unidad, "Proyectos" lleva el mismo subrayado con `aria-current="true"` (sección actual), nunca `"page"`. El pie termina con "Acceso para asesores" (al ingreso), que no va en el menú. Las fichas llevan la ruta de navegación Inicio › Proyectos › Proyecto › Unidad (`x-site.breadcrumbs`: la última con `aria-current="page"` y sin enlace) y, con los mismos elementos, el JSON-LD `BreadcrumbList` con las URL de `PublicUrl` y `JSON_HEX_TAG` (un nombre nunca cierra el `<script>`). SEO: cada página recibe en `layouts/site` su descripción, `canonical` sin parámetros, Open Graph (imagen absoluta: la portada del proyecto, o el logo) y `twitter:card`; el inicio y el catálogo con un filtro en la URL (`App\Support\CatalogFilters`) llevan `noindex, follow`, y el panel y el ingreso `noindex, nofollow` (`partials/head`). `/sitemap.xml` y `/robots.txt` los sirve `SitemapController` sin sesión ni cookies. El `canonical`, `og:url`, el sitemap y `robots.txt` cuelgan de `APP_URL` con `App\Support\PublicUrl`, nunca del host de la petición (un alias no se cuela); no existe `public/robots.txt` (el servidor web lo serviría antes que la ruta). La ficha de una unidad disponible lleva la barra de proporciones del plan (separación, resto de la inicial y saldo: `InstallmentPlan::shares()`, centésimas de punto que suman exactamente 100 %) y el cronograma mes a mes plegable (`InstallmentPlan::schedule()`, meses relativos, nunca fechas de calendario); su precio se muestra con el cálculo área × valor del m², redondeado al millar. Fichas según el diseño v2 (E5c-3): en el celular, la foto a todo el ancho y el contenido en una lámina; la franja técnica de la ficha del proyecto da el dato "Escritura" con el valor "En trámite" y su bloque jurídico explica que la escritura individual se está tramitando (nunca suena a una escritura ya entregada); los lotes van como tarjetas con "Todos | Disponibles" (`estado`, que aún acepta los demás estados públicos en la URL) y "Por tamaño" (`orden=tamano`); el formulario de visita va sobre fondo noche (`onNight`: el botón de envío en blanco con texto azul, porque el azul sobre noche no contrasta). En escritorio, la columna lateral lleva solo el bloque de visita ("Agende su visita" en el proyecto; "¿Este es su lote?" en la unidad), fijo al bajar solo si cabe (`stickyIfFits`); en el proyecto, las condiciones de venta y los asesores van en la columna principal; en la unidad, los asesores y "Volver al proyecto" van después de las dos columnas, a todo el ancho, para que en el celular "¿Este es su lote?" siga al plan de pagos. Sin bloque de visita no hay columna lateral. El orden visual es siempre el del documento, nunca con clases `order-*`.
- Marca: colores y fuentes en `resources/css/app.css` (`@theme`: `earth`, `dream`, `night`, `sprout`, `leaf`, `sand`, `line`, `field`, `muted`, `warning`, `danger` y los de las insignias). Los colores se nombran de forma neutra en comentarios y documentos (azul principal, verde de marca, noche, arena…), nunca con los nombres del manual de marca. El verde de marca (`earth`) solo en superficies y títulos grandes, nunca en texto pequeño. Fuentes propias con `@fontsource` compiladas por Vite (Nunito, Nunito Sans, Barlow Condensed; OFL en `resources/css/fonts/LICENSE-OFL.txt`): nunca Google Fonts ni Bunny (`BrandTest` lo vigila). El logo y el nombre comercial nunca van al repositorio: se cargan en "Sitio web" del panel; mientras no se carguen, un logo neutro con `config('app.name')`. El panel es claro por defecto y cada usuario elige el modo en "Apariencia" (`partials/head.blade.php` recuerda la elección "Sistema", que Flux no guarda).
- Ajustes del sitio (`/panel/sitio`, solo administrador, `SiteSettingPolicy`): una sola fila en `site_settings` (id fijo 1, sin autoincremento: MariaDB no acepta un CHECK sobre `AUTO_INCREMENT`), leída con `SiteSetting::current()` una vez por petición (las acciones que la cambian llaman a `SiteSetting::forgetCurrent()`). Nombre comercial, logo, logo para fondo oscuro (el del pie; sin él, el pie muestra el nombre comercial en blanco), ícono, título de la portada con su parte resaltada, subtítulo (los proyectos de la portada se eligen en "Orden en el sitio"), WhatsApp general, correo para avisos (`contact_email`, el "correo general"), datos públicos de contacto (E5e: teléfono `public_phone`, celular o fijo con CHECK `site_settings_public_phone_valid`; correo `public_email`, en minúsculas; dirección de la oficina y horario de atención, texto plano de hasta 200 caracteres, el horario con sus saltos de línea), redes sociales de la empresa (Facebook, Instagram, TikTok y LinkedIn: una columna cada una con CHECK `https://`, validadas con `SocialNetwork::accepts()`; en el pie, un ícono por red con dirección, SVG en línea de Simple Icons, CC0, en `resources/views/components/site/social/`) y hasta 4 cifras de confianza (`site_figures`, posición única con CHECK de 1 a 4). Todo vacío = valores neutros. El nombre y el logo van en el sitio, en la pantalla de ingreso y en el menú del panel. El correo para avisos es solo interno: nunca se muestra en el sitio (el público es `public_email`). Página de contacto `/contacto` ("Contáctenos", `SitePageController::contact`, E5e; "Contacto" del menú lleva ahí, el pie conserva su id `contacto`): ruta de navegación Inicio › Contacto; WhatsApp general, "Llamar" (`public_phone`) y "Correo" (`public_email`), cada uno solo con su dato y, solo en esta página, con el número y el correo también como texto (son de la empresa, no personales; la regla "nunca como texto" es de los asesores); dirección, horario y redes solo con datos; y el formulario de visita con selector de proyecto (`#agendar-visita`). Sin barra fija ni WhatsApp flotante. Sin ningún canal ni formulario: un aviso con `noindex, follow`, fuera del sitemap. El pie muestra "Llamar" y "Correo" (solo botones), la dirección y el horario, cada uno solo con datos. Logo e ícono: nunca se sube SVG desde el panel (un SVG abierto directamente ejecutaría código en el origen del sitio); solo PNG o WebP, con `PhotoProcessor::processLogo()` (WebP con transparencia) y `App\Support\SiteIcons` (PNG de 32, 180 con fondo blanco, 192 y 512, desde el ícono o, sin él, desde el logo, con un prefijo aleatorio nuevo en cada cambio). WhatsApp general: flotante en el inicio y el catálogo (nunca en `/asesores`, donde cada tarjeta tiene el suyo, ni en `/contacto`, que lo lleva arriba) y en el pie; ni el flotante ni la barra del celular reservan espacio después del pie (se ocultan mientras se ve, así que no tapan nada); en las fichas mandan los asesores y el general es el respaldo. En el inicio y el catálogo, el flotante existe solo desde 640 px; por debajo, como "Agendar visita" no cabe en el encabezado de ningún celular, lo reemplaza la barra fija de las fichas (`x-site.mobile-bar` con `phonesOnly`: "Agendar visita" al formulario de la página en el inicio y al de `/contacto` en el catálogo, solo con política publicada, y el WhatsApp general). Nunca dos botones de WhatsApp visibles a la vez: el flotante y esa barra se ocultan mientras el pie (`#contacto`), el bloque "Camine el terreno" del inicio (`#visite-el-terreno`) o la portada del inicio (`#portada`, carrusel y buscador: ningún elemento fijo tapa los controles del carrusel, WCAG 2.2.2, ni el buscador) están a la vista, y la barra fija de las fichas (`x-site.mobile-bar`: "Agendar visita", solo con política publicada, y WhatsApp) mientras lo está cualquier bloque con WhatsApp (`#ficha-acciones`, `#asesores`, `#este-es-su-lote` y `#contacto`); todo botón de WhatsApp nuevo en una ficha va dentro de uno de esos bloques (`SiteSettingsOnSiteTest` lo vigila) (`hideWhenVisible`, IntersectionObserver con Alpine, sin animación con `prefers-reduced-motion`).
- Política de tratamiento de datos (Ley 1581; `/panel/politica-de-datos`, solo administrador, `PrivacyPolicyPolicy`): por versiones en `privacy_policies`. Un borrador (uno a la vez: columna generada `draft_slot` con índice único) se edita, se publica o se borra; una versión publicada nunca cambia ni se borra (triggers, también contra phpMyAdmin): un texto nuevo es una versión nueva, con el número siguiente y el texto vigente copiado. Vigente = `PrivacyPolicy::current()` (la última publicada, leída una vez por petición). Las acciones (`App\Actions\PrivacyPolicies`) bloquean el borrador con `LockPrivacyPolicyDraft`; publicar guarda y publica el texto en pantalla bajo el mismo bloqueo, y el panel actúa solo sobre el borrador que abrió. La página pública `/politica-de-datos` y el enlace del pie existen solo con una versión publicada (sin ella, 404); la página lleva una sección fija, escrita en la aplicación, sobre los servicios de terceros que se activan con un clic. Todo Markdown escrito en el panel se muestra con `App\Support\SafeMarkdown` (sin HTML, sin enlaces inseguros, respeta cada salto de línea). Nunca muestra imágenes, ni en la política ni en las descripciones de proyectos: una imagen cargaría contenido de un tercero sin clic del visitante; queda solo su texto alternativo, como texto plano (`App\Support\Markdown\ImagesAsAltText`; decisión del 2026-12-08). Las fotos se suben aparte.
- Ubicaciones: países, departamentos y municipios son datos de referencia. Colombia se carga por migración desde `database/data/divipola.csv` (DIVIPOLA del DANE; origen y licencia en `database/data/README.md`). El selector de país solo aparece si hay más de uno.
- Producción: hosting compartido con cPanel (LiteSpeed con lscache y CloudLinux), sin procesos permanentes y sin Composer ni Node; hay Terminal en cPanel, sin SSH garantizado. `public_html` y el dominio principal de la cuenta son de otro negocio: nunca se tocan.
- Despliegue (E8a, terminado el 2026-12-29 con la primera subida al subdominio de pruebas; sigue E8b; plan en `docs/specs/fase-1-plan.md`, guía del dueño en `docs/despliegue.md`):
  - **Una sola instalación** en `~/inmobiliaria`, staging hasta E8c y producción después:
    - `releases/<versión>`: quedan la activa y la anterior;
    - `current`: enlace relativo, cambiado de forma atómica;
    - `shared/.env` (600), `shared/storage`, `shared/htaccess-staging` (solo hasta E8c);
    - `backups/` (las 3 últimas copias de la base) y `uploads/`.
  - **El paquete:**
    - se arma solo en local, nunca en el CI (Flux es propietario y un paquete del CI lo repartiría);
    - `git archive` del tag, con las exclusiones `export-ignore` de `.gitattributes`;
    - `composer install --no-dev` y `npm run build`;
    - `RELEASE` con dos líneas, `version=` y `commit=` (`app:doctor` y `activate.sh` la leen);
    - menos de 12.000 archivos y de 60 MB.
  - **Los scripts** (`deploy.sh`, `activate.sh`, `rollback.sh`; lo común en `deploy/common.sh`):
    - `set -euo pipefail`, y anuncian cada paso antes de cambiar algo;
    - toda su salida pasa por un filtro que oculta las rutas de la cuenta y los nombres de la base y de sus usuarios; nunca imprimen contraseñas ni valores del `.env`;
    - códigos de salida: 0 activa; 3 activa, con fallas de `app:doctor` o de un paso posterior al cambio de `current`; otro, sin activar;
    - justo después de cambiar `current`, `activate.sh` y `rollback.sh` renuevan `~/.lsphp_restart.txt` (`restart_web_php`): LiteSpeed reinicia el PHP de la web de toda la cuenta, para que la versión nueva salga de inmediato. Por eso se despliega y se vuelve atrás en horas de poco movimiento; nunca `pkill lsphp`;
    - antes del cambio de `current`, toda falla, incluido Ctrl+C, sube otra vez el sitio y borra la versión nueva, salvo una migración fallida: el sitio queda en mantenimiento a propósito (MariaDB no deshace el DDL a medias). Una contraseña del dueño mal escrita falla antes, en `mysqldump`;
    - el hosting (CloudLinux con CageFS) no tiene `/dev/fd`: nunca sustitución de procesos (un paso del CI lo vigila) ni datos sensibles en here-strings (bash 4.4 los escribe en un archivo temporal); los valores se leen con sustitución de comandos, que bash espera, así que la limpieza nunca borra una versión con un proceso todavía adentro;
    - todo PHP que lanzan (artisan y `config_values`) escribe su `error_log` en `shared/storage/logs/php-cli.log`, nunca dentro de una versión.
  - **La contraseña del dueño:**
    - la pide `activate.sh` con `read -s`, solo si hay migraciones;
    - llega a `mysqldump` (`MYSQL_PWD`, con `--no-defaults` para que no gane la de `~/.my.cnf`, y por eso con `--default-character-set=utf8mb4`: sin ella, la copia podría dañar los emojis) y a `migrate --database=mysql_owner --force` solo en el entorno de cada proceso, nunca en disco ni como argumento;
    - nunca `DB_OWNER_PASSWORD` ni `DB_OWNER_URL` en el `.env` del hosting: el script y `app:doctor` lo rechazan.
  - **La configuración en caché** guarda las contraseñas del `.env`: siempre `(umask 077 && php artisan optimize)`, y `app:doctor` falla si no está en 600.
  - **Vistas compiladas:** cada versión compila las suyas en su propia `bootstrap/cache/views` (`App\Support\CompiledViewPath` en `config/view.php`, cuando existe `RELEASE`). Livewire nombra sus componentes compilados por ruta relativa y solo mira la fecha del archivo: una carpeta compartida mezclaría versiones.
  - **Migraciones:** las de una versión solo agregan, porque volver atrás no toca el esquema.
  - **Staging (`APP_ENV=staging`)** tiene las reglas de seguridad de producción: comandos destructivos bloqueados y contraseñas fuertes. Además, `robots.txt` cerrado y `X-Robots-Tag: noindex, nofollow` (`BlockSearchEnginesOnStaging`).
  - **lscache nunca guarda HTML** (toda página lleva sesión o token CSRF): `DisableLiteSpeedCache` y `public/.htaccess`, que además fuerza HTTPS salvo `/.well-known/`.
  - **La caché larga de `/build/`:**
    - vive en `resources/build.htaccess` y cada compilación la copia a `public/build/.htaccess` (`vite.config.js`);
    - las pruebas nunca leen `public/build`: la red de calidad corre sin compilar;
    - el CI compara la copia y `build.sh` y `app:doctor` fallan sin ella.
  - **La protección de staging** se antepone al `.htaccess` de cada versión desde `shared/htaccess-staging` (plantilla `deploy/htaccess-staging.example`, con el marcador `<usuario>`). El archivo de contraseñas sale de "Privacidad de directorios" sobre `~/proteccion-inmobiliaria`, nunca sobre `~/inmobiliaria`.
  - **El programador** deja un latido (`SchedulerHeartbeat`), que `app:doctor` revisa.
  - **`app:doctor`** (`--pre` antes de activar) **y la página "Servidor"** (`/panel/servidor`, Gate `viewServerStatus`, solo administrador y solo lectura):
    - nunca muestran rutas de la cuenta, valores del `.env`, nombres de usuario ni `phpinfo()`;
    - los errores de las consultas van solo al log.

## Reglas obligatorias de base de datos

Resumen de los riesgos de MariaDB 10.11; el detalle está en `docs/specs/fase-0b-plan.md`.

- Separaciones con `UPDATE` condicional atómico (`… WHERE id = ? AND status = 'available'`, comprobando las filas afectadas) o con `lockForUpdate()` dentro de una transacción. Nunca leer y luego actualizar sin bloqueo: en MariaDB 10.11, REPEATABLE READ no detecta ese conflicto.
- Una sola separación activa por lote: columna generada (`storedAs`: el lote si está activa, NULL si no) con índice único. No hay índices parciales ni funcionales.
- Nada de `LOCK TABLES`: el usuario de la aplicación no tiene ese permiso.
- Fechas del negocio con `date` o `dateTime`, en UTC desde la aplicación. Nunca `TIMESTAMP`: llega solo hasta 2038-01-19. `timestamps()` solo para auditoría.
- JSON solo para metadatos opacos (en MariaDB es `LONGTEXT` en `utf8mb4_bin` con `JSON_VALID`; es la única colación distinta de `utf8mb4_unicode_ci` que acepta `DatabaseServerTest`). Lo que se consulte o se restrinja va en columnas.
- `GROUP BY` completos: con `ONLY_FULL_GROUP_BY`, MariaDB no detecta dependencias funcionales.
- Tareas programadas de vencimientos con `->timezone('America/Bogota')`: `schedule:run` usa UTC.

## Repositorio público

- Nunca datos reales (clientes, cédulas, teléfonos, precios o lotes de proyectos reales) en seeders, fixtures ni pruebas: solo datos inventados.
- Ningún nombre comercial ni frase de marca en el código, las pruebas o los documentos (tampoco los nombres de los colores del manual): los textos de marca (nombre, logo, título y subtítulo de la portada) se cargan desde los ajustes del sitio (E5b). `BrandTermsTest` busca los términos de `BRAND_GUARD_TERMS` (separados por `|`, definidos fuera del repositorio, por ejemplo en `.env.testing`) en `app/`, `config/`, `database/`, `routes/`, `resources/`, `lang/`, `tests/`, `docs/`, `CLAUDE.md` y `README.md`; se excluye `database/data` (datos de referencia, como los nombres de la DIVIPOLA); sin la variable, la prueba se omite con un aviso. En el CI la variable sale del secreto del repositorio `BRAND_GUARD_TERMS`; cada término se enmascara en el log y, si falta el secreto, el CI falla (salvo en pull requests desde forks, que no reciben secretos).
- Nunca dominio, proveedor de hosting ni prefijo real de cPanel en ningún archivo del repositorio (código, configuración, `docs/`, `CLAUDE.md`) ni en mensajes de commit: usar marcadores como `CUENTA_inmobiliaria_owner`.

## Trampas conocidas

**MariaDB**
- En local, `DB_HOST=127.0.0.1` y nunca `localhost`: con `localhost`, PHP usa el socket Unix y llega al MySQL 8.0 de otro proyecto (puerto 3306), no al contenedor. Ese MySQL no se toca.
- Un `REVOKE` a nivel de tabla no resta un permiso dado a nivel de base. Si una tabla debe ser de solo inserción (por ejemplo, un historial), se protege con triggers que rechacen UPDATE y DELETE, no con permisos.
- Registro binario y triggers: apagado en producción y creación de triggers permitida (comprobado en B0); también apagado en local y en el CI. Los historiales de solo inserción se protegen con triggers. Si el hosting llegara a activarlo, crear triggers exigiría `SUPER` o `log_bin_trust_function_creators=1` (error 1419), que en cPanel no se pueden cambiar.
- Producción tiene `sql_mode` vacío y `latin1` como juego de caracteres del servidor (y sus bases nacen en `latin1`). El modo estricto y `utf8mb4_unicode_ci` los pone la aplicación (`'strict' => true` y `charset`/`collation` de la conexión; lo verifica `DatabaseServerTest`): nunca quitar `strict` ni poner otro `DB_CHARSET`/`DB_COLLATION` en un `.env`.
- `SHOW GRANTS` incluye el hash de la contraseña (`IDENTIFIED BY PASSWORD '*…'`): no pegar su salida en logs, issues ni chats. `users.sql` informa los permisos desde `information_schema`.
- La conexión `mariadb` de `config/database.php` no se usa, pero no se puede quitar: Laravel vuelve a agregar las conexiones por defecto del framework. Por eso también fuerza `'+00:00'`.
- La zona de la sesión es el desfase `'+00:00'`, no `'UTC'`, que depende de las tablas de zonas horarias del servidor. En phpMyAdmin de producción (sesión en -05:00), las columnas `TIMESTAMP` se ven convertidas y las `DATETIME` no.
- El usuario de la aplicación no puede migrar: toda migración va por `--database=mysql_owner`.
- `php artisan db:show` lista las tablas de todas las bases a las que el usuario tiene acceso, no solo la de la conexión. Para contar tablas de una base, consultar `information_schema` filtrando por `TABLE_SCHEMA`.

**cPanel**
- Nada de `queue:work` permanente: colas y tareas programadas por el cron de `schedule:run`, que corre cada minuto.
- El cron y todo comando de Artisan usan `/opt/alt/php83/usr/bin/php` (PHP 8.3 de consola): el `php` por defecto del hosting es php-cgi y no sirve para Artisan.
- La carpeta personal no siempre es `/home/<usuario>`: el cron, los comandos y la guía usan `$HOME` o `~`. En la plantilla de la protección, `/home/<usuario>/` es solo un marcador que un `sed` cambia por `$HOME/`.
- El PHP de consola escribe `error_log` en la carpeta de trabajo: todo script nuevo de `deploy/` lo lanza con `php_cli` o `artisan_in` (`deploy/common.sh`).
- Al crear un subdominio, "Share document root" viene marcada con la carpeta del dominio principal y no se puede cambiar después: se desmarca antes de enviar.
- El correo sale por MailChannels: el SPF del dominio de la marca debe incluir `include:relay.mailchannels.net`; nunca "Repair" de "Email Deliverability" sin revisarlo.
- Los assets se compilan localmente (`npm run build`) y se suben ya construidos.
- Boost escribe en sus guías que Laravel se despliega en Laravel Cloud: no aplica, aquí se despliega en cPanel.
- Los menús de cPanel dicen "MySQL" aunque el motor es MariaDB. El nombre de la base se elige al desplegar (`CUENTA_<base>`): nunca dar por hecho uno.

**`.env`**
- Valores con espacios van entre comillas. Contraseñas con `$` o `#`: comillas simples (`#` inicia comentario y `$` se interpola entre comillas dobles).
- `php artisan test` arranca primero con `.env` (no con `.env.testing`): si `.env` es inválido, las pruebas no corren.

**Claude Code y sandbox**
- Dentro del sandbox aparecen archivos fantasma que no existen en disco: el sandbox monta `/dev/null` (solo lectura) sobre `.bash_profile`, `.bashrc`, `.gitconfig`, `.gitmodules`, `.profile`, `.ripgreprc`, `.zprofile`, `.zshrc` y, en `.claude/`, `commands`, `launch.json`, `loop.md`, `output-styles`, `routines`, `scheduled_tasks.json` y `workflows`, para que ningún comando cree esos archivos de configuración (`.claude/agents` sí es real y está versionado). Por eso `git status` los lista como nuevos dentro del sandbox. No van a `.gitignore` (ocultaría archivos reales con esos nombres). Nunca `git add -A` ni `git add .`: agregar rutas explícitas.
- Un comando que empieza con `cd` queda siempre dentro del sandbox: `php artisan test` debe ir solo para usar su excepción.
- Dentro del sandbox no hay conexión a la base de datos ni lectura de `.env*`; por eso `composer check` falla desde Claude (en la terminal del usuario funciona). `php artisan test`, el hook Stop y Boost corren fuera del sandbox, así que el puerto 3307 no requiere ajustes en `.claude/settings.json`.
- Comandos destructivos: además de las reglas `deny` (que solo miran cómo empieza el comando), el hook PreToolUse `.claude/hooks/guard-destructive-db.sh` revisa el comando completo y rechaza `migrate:fresh|refresh|reset` y `db:wipe` con opciones delante, abreviaturas (`migrate:fr`, `d:w`, `:fresh`), mayúsculas, `php -d`, `bash -c`, `Artisan::call` o `artisan` disfrazado (`ar?isan`, `sail art`). Es una barrera más, no una garantía absoluta. Tiene falsos positivos: revisa todo comando de bash, así que también rechaza un `grep`, un `git commit -m` o un script de edición que contenga esas palabras (o algo como `Password::reset`). En ese caso, usar la herramienta Grep o Edit, `git commit -F archivo`, o un script guardado en un archivo.
- La lista de `.env` prohibidos en `.claude/settings.json` es explícita: un `.env` con nombre nuevo debe agregarse ahí.
- El hook actualiza `inmobiliaria_test_hook` con `migrate`, no con comandos destructivos: si se edita una migración ya aplicada, esa base queda desactualizada y el usuario debe reiniciarla a mano.
- Como el hook migra su base al terminar cada turno, una migración nueva puede romper ahí el código actual antes de que el dueño la aplique en local y en testing. En ese caso se puede construir el código que la acompaña en el mismo turno (decisión del 2026-12-12), pero nunca correr migraciones en `inmobiliaria` ni en `inmobiliaria_test`: las aplica siempre el dueño, y la suite contra `inmobiliaria_test` espera a que lo haga.

**CI**
- El job se llama `tests` y es un check obligatorio de `main`: renombrarlo rompe la protección de la rama. El job `deploy-smoke` (`shellcheck` sobre `deploy/*.sh`, y armar, instalar, actualizar y volver atrás contra una MariaDB desechable) no es obligatorio.
- `shellcheck` no está en local y el sandbox no lo descarga: lo corre solo el CI. Antes de un push con cambios en `deploy/`, revisar a mano los avisos típicos: variables sin uso en `common.sh` (SC2034), `$` entre comillas simples (SC2016) y `cd` sin `||` (SC2164).
- Dependabot (`.github/dependabot.yml`, semanal y agrupado) no recibe los secretos de Actions: `BRAND_GUARD_TERMS` debe existir también como secreto de Dependabot (tarea del dueño), o sus pull requests fallan `tests`.
- La imagen `mariadb:10.11.20` está fijada por etiqueta y digest, igual que producción y el contenedor local. Si producción cambia de versión, se actualizan los tres.
- El CI imita a producción con root antes de migrar: `sql_mode` vacío, servidor en `latin1` y la base de pruebas en `latin1` (el peor caso: una base a la que nadie le hizo el `ALTER DATABASE`).
- Los servicios del CI no aceptan argumentos del servidor: para activar el registro binario allí, la base se levanta con `docker run` en un paso propio.
- `users.sql` se ejecuta con el cliente del contenedor (`docker exec -i … mariadb -uroot`) y `@user_host = '%'`.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== livewire/core rules ===

# Livewire

- Livewire allows you to build dynamic, reactive interfaces in PHP without writing JavaScript.
- You can use Alpine.js for client-side interactions instead of JavaScript frameworks.
- Keep state server-side so the UI reflects it. Validate and authorize in actions as you would in HTTP requests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
