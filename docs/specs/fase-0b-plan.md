# Fase 0b — MariaDB 10.11 y UTC (plan aprobado)

> **Nota:** la Fase 1 (E0 de `docs/specs/fase-1-plan.md`) pasó la imagen a `mariadb:10.11.20` (producción cambió de parche) y agregó argumentos del servidor para imitar `sql_mode` vacío y `latin1`. B0 se hizo: registro binario apagado y triggers permitidos. Las menciones a 10.11.19 de este plan se conservan como registro histórico.

Contexto: al validar el hosting de producción (cPanel) se comprobó que el motor no es MySQL 8.0 sino **MariaDB 10.11.19** (InnoDB), con la zona horaria del servidor en -05:00.

Decisiones del dueño del producto:

1. El stack pasa de MySQL 8.0 a MariaDB 10.11 en local, CI y producción.
2. La aplicación guarda en UTC y muestra en `America/Bogota`. La sesión de base de datos se fuerza a UTC (`'+00:00'`) para que `CURRENT_TIMESTAMP` y `NOW()` coincidan con lo que guarda PHP.
3. Se conservan los nombres de conexión `mysql` y `mysql_owner`; solo cambia el driver.

Rama `fase-0b`, un commit por entregable (Conventional Commits), PR hacia `main` sin squash. Un entregable a la vez; al terminar se muestran pruebas, Pint y Larastan, se hace commit, se resume y se espera "continúa".

## Entregables

| # | Entregable | Quién | Commit |
|---|---|---|---|
| B0 | Verificación de producción en phpMyAdmin | Dueño del producto | — |
| B1 | Este plan | Claude | `docs: add phase 0b plan for MariaDB and UTC` |
| B2 | `users.sql` apto para MariaDB, reporte sin hashes | Claude | `fix(db): make users.sql MariaDB-safe and never print password hashes` |
| B3 | MariaDB local en Docker, junto al MySQL existente | Usuario (instrucciones: Claude) | `docs: run local MariaDB in Docker alongside existing MySQL` (1803a2d, reescritura de esta sección del plan) |
| B4 | Driver `mariadb`, sesión UTC y pruebas | Claude | `feat(db): switch to MariaDB driver and force UTC database sessions` |
| B5 | CI sobre `mariadb:10.11.19` | Claude | `ci: run tests on MariaDB 10.11` |
| B6 | Hooks y agente revisor | Claude, con aprobación | `chore(claude): align hooks and reviewer with MariaDB` |
| B7 | Documentación | Claude | `docs: document MariaDB 10.11 stack and UTC policy` |
| B8 | Revisión `revisor-cumplimiento` y PR | Claude | correcciones, si las hay |

B2 va antes de B3 porque el usuario ejecuta `users.sql` al montar la base local.

### B0 — Verificación de producción

Los usuarios dueño y aplicación del sitio aún no existen en cPanel. El dueño del producto ejecuta esto en phpMyAdmin con la cuenta principal, sobre una **base desechable** creada para la prueba, y la elimina al terminar:

```sql
SELECT VERSION(), @@version_comment, @@log_bin, @@binlog_format,
       @@log_bin_trust_function_creators, @@system_time_zone, @@global.time_zone,
       @@sql_mode, @@tx_isolation, @@explicit_defaults_for_timestamp,
       @@character_set_server, @@collation_server, @@innodb_default_row_format,
       @@innodb_lock_wait_timeout;
SET time_zone = '+00:00';
SELECT NOW(), UTC_TIMESTAMP();

CREATE TABLE trigger_probe (id INT);
CREATE TRIGGER trigger_probe_no_update BEFORE UPDATE ON trigger_probe
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'append-only';
INSERT INTO trigger_probe VALUES (1);
UPDATE trigger_probe SET id = 2;   -- debe fallar con 'append-only'
DROP TABLE trigger_probe;
```

Solo se comparten los valores, nunca el prefijo de la cuenta ni el dominio. De ellos dependen: si el CI y el entorno local deben activar el registro binario para parecerse a producción, y si el historial de solo inserción se protege con triggers o desde la aplicación. Ya se sabe la versión: 10.11.19.

### B2 — `users.sql` en MariaDB

- Sin cambios (compatibles con MariaDB 10.11): guardas con `PREPARE` + `SELECT abort_…` (error 1054), `QUOTE()`, `BINARY … <>`, `CREATE USER IF NOT EXISTS`, `ALTER USER … IDENTIFIED BY`, `REVOKE ALL PRIVILEGES, GRANT OPTION`, `GRANT` y sentencias preparadas.
- Cambia el reporte final: `SHOW GRANTS` en MariaDB incluye el hash de la contraseña (`IDENTIFIED BY PASSWORD '*…'`), que quedaría en la terminal y en los logs públicos del CI. Se reemplaza por un `SELECT` sobre `information_schema.USER_PRIVILEGES` y `SCHEMA_PRIVILEGES` filtrado por los dos usuarios.
- `AppUserPrivilegesTest`: se elimina `IDENTIFIED BY PASSWORD '…'` de cada fila antes de comparar, para que una falla nunca imprima el hash.
- Evidencia: ejecución en B3 (local) y B5 (CI).

### B3 — MariaDB local en Docker (lo ejecuta el usuario, WSL Ubuntu 24.04)

En este WSL hay otro proyecto que usa MySQL 8.0 en el puerto 3306. **No se desinstala ni se toca.** La inmobiliaria usa MariaDB 10.11.19 en un contenedor Docker, con la misma imagen del CI, publicado solo en `127.0.0.1:3307`.

`.env` y `.env.testing`: `DB_HOST=127.0.0.1` y `DB_PORT=3307`. Usuarios, bases y contraseñas no cambian.

> `DB_HOST` debe ser `127.0.0.1`, nunca `localhost`: con `localhost`, PHP se conecta por el socket Unix e iría a parar al MySQL 8.0 del otro proyecto.

Los comandos `docker` de abajo suponen que el usuario está en el grupo `docker`; si no, anteponer `sudo`. Pertenecer al grupo `docker` equivale a tener root en la máquina.

**1. Docker y estado inicial del otro proyecto**

```bash
sudo apt install docker.io
sudo systemctl enable --now docker   # WSL con systemd; sin systemd: sudo service docker start (en cada arranque)
docker version

sudo ss -ltnp | grep -E ':(3306|3307)\b'   # antes: solo mysqld en 3306
mysql --version                            # MySQL 8.0 del otro proyecto
```

**2. Red, volumen y contenedor**

```bash
IMAGE='mariadb:10.11.19@sha256:e5fe75b2b9de0eb9f6f9a4d9c97272fb3a7480e389ccd487a786bab2a12cc0d7'
SERVER_ARGS=''   # registro binario: ver el paso 7

docker network create inmobiliaria-net
docker volume create inmobiliaria-mariadb-data

docker run -d --name inmobiliaria-mariadb \
  --network inmobiliaria-net \
  --restart unless-stopped \
  -p 127.0.0.1:3307:3306 \
  -v inmobiliaria-mariadb-data:/var/lib/mysql \
  -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 \
  -e MARIADB_ROOT_HOST=localhost \
  -e TZ=America/Bogota \
  "$IMAGE" $SERVER_ARGS

until docker exec inmobiliaria-mariadb healthcheck.sh --connect --innodb_initialized; do sleep 2; done
```

- `--network inmobiliaria-net`: red propia, para que ningún otro contenedor de la máquina comparta red con esta base.
- `-p 127.0.0.1:3307:3306`: el único acceso desde fuera del contenedor es el puerto 3307 de loopback, que solo alcanza esta máquina (WSL y, con la red de WSL en modo espejo, Windows). No se publica en ninguna interfaz de red.
- `-v inmobiliaria-mariadb-data`: los datos sobreviven a borrar y recrear el contenedor.
- `--restart unless-stopped`: arranca con el servicio Docker, salvo que se haya detenido a mano.
- `TZ=America/Bogota`: el servidor queda en -05:00, como producción. Así la prueba de B4 (sesión forzada a UTC) tiene sentido: con un servidor en UTC pasaría aunque faltara la configuración.

**3. Comprobaciones del servidor**

```bash
docker exec inmobiliaria-mariadb mariadb -uroot -e "
  SELECT VERSION(), @@log_bin, @@system_time_zone, @@time_zone, @@collation_server;
  SELECT user, host FROM mysql.user ORDER BY user, host;"
mysql --no-defaults -h 127.0.0.1 -P 3307 -u root -e 'SELECT 1'   # DEBE fallar
```

Esperado: versión `10.11.19-MariaDB…`, `@@log_bin = 0`, `@@system_time_zone = -05`; usuarios `root@localhost`, `mariadb.sys@localhost` y `healthcheck` (solo `localhost`, `127.0.0.1`, `::1`); ningún `root@'%'` ni usuario vacío. La conexión como root por el puerto 3307 debe fallar por acceso denegado. Si `@@system_time_zone` sale `UTC`, recrear el contenedor (paso 7) con `-e TZ='<-05>5'`, que no depende de los datos de zonas de la imagen.

**Por qué root sin contraseña es seguro aquí:** solo existe `root@localhost`. Las conexiones que entran por el puerto publicado llegan desde la puerta de enlace de la red Docker (una IP `172.x`), nunca como `localhost`, así que no pueden entrar como root (la última orden del paso 3 lo comprueba). Para ser `localhost` dentro del contenedor hay que usar `docker exec`, que exige el grupo `docker` o `sudo`: quien puede eso ya es root en la máquina. Y al no haber contraseña, no hay nada que se filtre en el historial, en logs ni en el repositorio.

**4. Bases**

```bash
docker exec -i inmobiliaria-mariadb mariadb -uroot <<'SQL'
CREATE DATABASE IF NOT EXISTS inmobiliaria           CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS inmobiliaria_test      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS inmobiliaria_test_hook CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SQL
```

**5. Usuarios (`users.sql`)** — con las mismas contraseñas que ya tienen `.env` y `.env.testing`:

```bash
read -rs -p "Contraseña para inmobiliaria_owner: " OWNER_PW; echo
read -rs -p "Contraseña para inmobiliaria_app: " APP_PW; echo
esc() { local s=${1//\\/\\\\}; printf '%s' "${s//\'/\'\'}"; }
{ printf "SET @owner_password='%s', @app_password='%s', @user_host='%%';\n" "$(esc "$OWNER_PW")" "$(esc "$APP_PW")"; cat database/sql/users.sql; } \
  | docker exec -i inmobiliaria-mariadb mariadb -uroot
unset OWNER_PW APP_PW; unset -f esc
```

Las contraseñas viajan por la entrada estándar (no aparecen en `ps` ni en el historial). La salida final es la tabla de permisos de B2, sin hashes: para `inmobiliaria_app`, `USAGE` global y `DELETE, INSERT, SELECT, UPDATE` en cada una de las tres bases, todo con `grant_option = NO`.

**Por qué `@user_host = '%'`:** las conexiones que llegan al contenedor por el puerto publicado traen la IP de la puerta de enlace de Docker, no `localhost`; un usuario `'…'@'localhost'` las rechazaría. `'%'` no expone nada porque el único camino hasta el servidor es `127.0.0.1:3307` (solo esta máquina) y la red `inmobiliaria-net` no la comparte ningún otro contenedor; además, cada usuario sigue necesitando su contraseña y solo tiene permisos sobre las tres bases del proyecto. Queda documentado en B7.

**6. Migraciones y pruebas**

```bash
php artisan migrate --database=mysql_owner
php artisan migrate --database=mysql_owner --env=testing
DB_DATABASE=inmobiliaria_test_hook php artisan migrate --database=mysql_owner --env=testing
php artisan db:show          # debe decir MariaDB 10.11.19, 127.0.0.1, puerto 3307
php artisan test --compact
```

Hasta B4 la conexión sigue con el driver `mysql`, que funciona contra MariaDB; B4 lo cambia.

**7. Registro binario según B0**

La imagen lo trae apagado (`@@log_bin = 0`). Los argumentos del servidor se pasan al final de `docker run`, así que para cambiarlo se recrea el contenedor; los datos siguen en el volumen:

```bash
SERVER_ARGS='--log-bin=mariadb-bin --binlog-format=ROW'   # si producción lo tiene activo
# añadir --log-bin-trust-function-creators=1 SOLO si producción también lo tiene
docker rm -f inmobiliaria-mariadb
# repetir el docker run del paso 2 y la espera con healthcheck.sh
docker exec inmobiliaria-mariadb mariadb -uroot -e "SELECT @@log_bin, @@binlog_format, @@log_bin_trust_function_creators;"
```

Para apagarlo de nuevo, recrear con `SERVER_ARGS=''`.

**8. Sandbox de Claude Code**

Claude, dentro del sandbox, nunca se conecta a la base (ni lee `.env`). Lo que sí se conecta corre fuera del sandbox y no depende del puerto: `php artisan test` (excluido del sandbox en `.claude/settings.json`), el hook Stop y el servidor MCP de Boost. No se espera ningún cambio en `.claude/settings.json`. Comprobación: tras este paso, Claude ejecuta `php artisan test --compact` y el hook corre al terminar su turno; ambos deben ejecutar las pruebas (no "omitidas"). Si fallan con un error de conexión a 3307, Claude lo informa y propone el ajuste antes de tocar nada.

**9. El otro proyecto sigue intacto**

```bash
sudo ss -ltnp | grep -E ':(3306|3307)\b'   # mysqld en 3306 y docker-proxy en 127.0.0.1:3307
sudo service mysql status
mysql --version                            # sigue siendo 8.0
sudo mysql -e "SELECT VERSION(); SHOW DATABASES;"   # mismo servidor y mismas bases que antes
```

Además, correr las pruebas del otro proyecto como de costumbre. Las bases y usuarios de la inmobiliaria creados en la Fase 0 sobre ese MySQL 8.0 siguen ahí sin uso; si se retiran, lo decide y lo hace el usuario más adelante.

**10. Deshacer todo**

```bash
docker rm -f inmobiliaria-mariadb
docker volume rm inmobiliaria-mariadb-data   # borra los datos de la inmobiliaria en MariaDB
docker network rm inmobiliaria-net
docker image rm "$IMAGE"
```

Y volver a `DB_PORT=3306` en `.env` y `.env.testing`. Nada de esto toca el MySQL 8.0 del puerto 3306.

### B4 — Configuración y pruebas

- `config/database.php`: `mysql` y `mysql_owner` con `'driver' => 'mariadb'` y `'timezone' => '+00:00'`, con un comentario que explique por qué conservan el nombre. La conexión `mariadb` del kit no se usa, pero **no se puede quitar**: Laravel vuelve a agregar las conexiones por defecto del framework, y la suya no tiene UTC (lo detectó la prueba 5). Se deja en el archivo, también con `'timezone' => '+00:00'`.
- La zona horaria va fija en el código, no en `env()`: es una decisión de producto. Se usa el desfase `'+00:00'` y no `'UTC'` porque los nombres de zona dependen de que el servidor tenga cargadas las tablas de zonas horarias.
- `config/app.php`: `timezone` sigue en `'UTC'`; se agrega `'display_timezone' => 'America/Bogota'`. El formateo para mostrar fechas llega en la Fase 1, con la primera vista que lo use.
- Prueba `tests/Feature/Database/DatabaseServerTest.php`:
  1. El servidor es MariaDB 10.11 (`SELECT VERSION()`) con el reloj en -05:00 (`@@system_time_zone`), y el driver es `mariadb`.
  2. La sesión está en UTC: `@@session.time_zone = '+00:00'` y `TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) = 0`. Solo prueba algo porque el servidor local (B3) y el del CI (B5) corren en -05:00, como producción.
  3. Fecha puesta por PHP: un `email_verified_at` fijo en UTC devuelve exactamente ese instante en `UNIX_TIMESTAMP()` (con la sesión en -05:00 habría 5 horas de diferencia).
  4. Fecha puesta por la base: `updated_at = CURRENT_TIMESTAMP` difiere de `now()` en 5 segundos o menos.
  5. Toda conexión con driver `mariadb` de la configuración tiene `timezone = '+00:00'`. Se recorre la configuración porque las pruebas no pueden mencionar la conexión del dueño.

### B5 — CI

- Servicio `mariadb` con `mariadb:10.11.19` fijada por etiqueta y digest, igual que producción. Si la etiqueta dejara de existir, se usa 10.11.20 y se explica en CLAUDE.md.
- Healthcheck: `healthcheck.sh --connect --innodb_initialized`.
- `TZ: America/Bogota` en el servicio, como en local (B3), para que el servidor corra en -05:00 igual que producción.
- `users.sql` se ejecuta con el cliente del propio contenedor (`docker exec -i … mariadb -uroot`), por la entrada estándar y entrando por `unix_socket`, en lugar del cliente MySQL 8 del runner.
- Contraseña de root: `MARIADB_RANDOM_ROOT_PASSWORD` imprime la contraseña generada en los logs del contenedor, visibles en GitHub (repositorio público). Opción preferida, que no imprime nada ni deja contraseña en el repositorio: `MARIADB_ALLOW_EMPTY_ROOT_PASSWORD: '1'` con `MARIADB_ROOT_HOST: localhost`, de modo que root solo existe como `root@localhost` y solo se alcanza desde dentro del contenedor. Se comprueba en la primera corrida que root no es accesible por el puerto publicado y que los logs no muestran ninguna contraseña. Si no se puede, se mantiene `ci-root-ephemeral` y la excepción documentada en CLAUDE.md.
- Registro binario: la imagen lo trae apagado. Si B0 lo muestra activo en producción, la base se levanta con `docker run … --log-bin --binlog-format=ROW` en un paso propio (los servicios no aceptan argumentos del servidor), y `log_bin_trust_function_creators` solo si producción lo tiene.
- El job sigue llamándose `tests`; la extensión de PHP sigue siendo `pdo_mysql`.

### B6 — Hooks y agente

- `quality-gate.sh`: solo usa `artisan db:show` y `migrate`; los códigos 2002, 2003, 2006 y 2013 vienen de `mysqlnd` y no cambian. Solo cambia el texto "MySQL no responde" por "la base de datos no responde". Verificación del usuario: ejecutar el hook con el contenedor detenido (`docker stop inmobiliaria-mariadb`: deja pasar y avisa) y encendido (`docker start inmobiliaria-mariadb`: verde).
- `guard-destructive-db.sh`: análisis de texto, independiente del motor; sin cambios. Se verifica con entradas de prueba guardadas en archivos.
- `revisor-cumplimiento`: "MySQL 8.0" pasa a "MariaDB 10.11".

### B7 — Documentación

- `CLAUDE.md`: stack MariaDB 10.11; en local, MariaDB en el contenedor Docker `inmobiliaria-mariadb` (`127.0.0.1:3307`) junto al MySQL 8.0 de otro proyecto en 3306, que no se toca; la sección de trampas pasa a "MariaDB" (`DB_HOST=127.0.0.1` y nunca `localhost`, porque el socket lleva al MySQL del puerto 3306; nombres de conexión conservados, sesión UTC, hashes en `SHOW GRANTS`, registro binario y triggers según B0, en phpMyAdmin de producción las columnas `TIMESTAMP` se ven en -05:00 y las `DATETIME` en UTC); la excepción de contraseña del CI según B5; y las **reglas obligatorias de base de datos** resumidas de la tabla de riesgos:
  - Separaciones con `UPDATE` condicional atómico o `lockForUpdate()` dentro de una transacción; nunca leer y luego actualizar sin bloqueo.
  - Una sola separación activa por lote: columna generada + índice único.
  - Nada de `LOCK TABLES`.
  - Fechas del negocio con `date` o `dateTime`, no `TIMESTAMP` (límite 2038).
  - JSON solo para metadatos opacos.
  - `GROUP BY` completos.
  - Tareas programadas de vencimientos con `->timezone('America/Bogota')`.
- `docs/database-users.md`: la sección local pasa al contenedor Docker de B3 (`users.sql` por `docker exec -i inmobiliaria-mariadb mariadb -uroot`, root solo `localhost` y sin contraseña, y por qué es seguro); `@user_host = '%'` en local con Docker y en el CI, con la explicación de B3 de por qué no expone nada; reporte sin hashes; registro binario con argumentos de `docker run` (paso 7 de B3). En la sección de cPanel no se da por hecho el nombre de la base: se usa el marcador `CUENTA_<base>` y se aclara que el nombre se elige al desplegar (los menús de cPanel siguen llamándose "Bases de datos MySQL").
- `docs/pendientes.md`: se cierra la decisión de zona horaria y se reescribe el pendiente de triggers según B0.
- `docs/specs/fase-0-plan.md`: solo una nota al inicio indicando que la Fase 0b reemplazó el motor.
- `.env.example` y `.env.testing.example`: `DB_PORT=3307` (el CI fija su propio `DB_PORT`), con un comentario junto a esa línea: 3307 es el contenedor local de B3; en producción se usa el puerto que indique el hosting (normalmente 3306). Además, comentario sobre los nombres de las conexiones.

## Riesgos para la Fase 1 (MySQL 8.0 frente a MariaDB 10.11)

| Tema | Diferencia | Regla |
|---|---|---|
| **Bloqueo de filas (separaciones)** | `SELECT … FOR UPDATE`, `NOWAIT` y `SKIP LOCKED` existen en ambos. En 10.11, REPEATABLE READ no detecta por defecto el conflicto entre leer y luego actualizar: una actualización se puede perder. `inmobiliaria_app` no tiene `LOCK TABLES` ni `CREATE TEMPORARY TABLES`. | Separar con `UPDATE` condicional atómico (`… WHERE id = ? AND status = 'available'` y comprobar filas afectadas) o con `lockForUpdate()` dentro de `DB::transaction(…, attempts)`. Nunca `LOCK TABLES`. La prueba de concurrencia necesita dos conexiones reales fuera de `DatabaseTransactions` (ver `docs/pendientes.md`). |
| **Restricciones únicas** | Ninguno tiene índices parciales. MySQL 8 tiene índices funcionales; MariaDB 10.11 no (se usa columna generada con índice). `utf8mb4_unicode_ci` ignora mayúsculas, tildes y espacios finales en ambos. Error 1062 en ambos (`UniqueConstraintViolationException`). Con `ONLY_FULL_GROUP_BY`, MariaDB no detecta dependencias funcionales: un `GROUP BY` válido en MySQL 8 puede fallar. | Una sola separación activa por lote: columna `storedAs` (el lote si está activa, NULL si no) con índice `UNIQUE`. Los `CHECK` se respetan en ambos (con `DB::statement`). `GROUP BY` completos. |
| **Triggers de solo inserción** | Misma regla de registro binario (error 1419). El trigger guarda un DEFINER (`CUENTA_…_owner@localhost`): si se borra el usuario dueño deja de funcionar, y al restaurar en otra cuenta el DEFINER no existe. | Según B0: `BEFORE UPDATE/DELETE … SIGNAL SQLSTATE '45000'` con `DB::unprepared` en la migración, o protección desde la aplicación con pruebas. El pendiente de copias de seguridad debe revisar el DEFINER al restaurar. |
| **Columnas JSON** | En MariaDB, JSON es `LONGTEXT` con `CHECK (JSON_VALID())`: sin formato binario, compara como texto, sin índices multivalor ni `MEMBER OF`. `where('meta->x')` de Laravel funciona igual. | JSON solo para metadatos opacos; los datos del negocio que se consultan o restringen van en columnas. Si hace falta un índice, columna generada. |
| **Fechas** | `TIMESTAMP` en MariaDB 10.11 llega solo hasta 2038-01-19; las cuotas de un lote a plazos pueden superarla. En phpMyAdmin de producción (sesión en -05:00) las columnas `TIMESTAMP` se ven convertidas y las `DATETIME` no. | Fechas del negocio con `date` o `dateTime`, en UTC desde la aplicación. `timestamps()` solo para auditoría. |
| **Tareas programadas** | `schedule:run` usa `app.timezone` (UTC). | Vencimientos "a medianoche en Bogotá" con `->timezone('America/Bogota')`. Colombia no tiene horario de verano. |
| **UUID** | El driver `mariadb` crea `uuid()` como tipo nativo `UUID` (10.7+); con el driver `mysql` sería `char(36)`. | Sin acción; el esquema depende del driver. |
