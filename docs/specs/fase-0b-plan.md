# Fase 0b — MariaDB 10.11 y UTC (plan aprobado)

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
| B3 | Reemplazo local de MySQL por MariaDB | Usuario | — |
| B4 | Driver `mariadb`, sesión UTC y pruebas | Claude | `feat(db): switch to MariaDB driver and force UTC database sessions` |
| B5 | CI sobre `mariadb:10.11.19` | Claude | `ci: run tests on MariaDB 10.11` |
| B6 | Hooks y agente revisor | Claude, con aprobación | `chore(claude): align hooks and reviewer with MariaDB` |
| B7 | Documentación | Claude | `docs: document MariaDB 10.11 stack and UTC policy` |
| B8 | Revisión `revisor-cumplimiento` y PR | Claude | correcciones, si las hay |

B2 va antes de B3 porque el usuario ejecuta `users.sql` durante el reemplazo local.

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

### B3 — Reemplazo local (lo ejecuta el usuario, WSL Ubuntu 24.04)

Ubuntu 24.04 trae MariaDB 10.11 en sus repositorios. El directorio de datos de MySQL 8.0 no es compatible: se aparta, no se reutiliza.

```bash
mysql --version; dpkg -l | grep -E 'mysql|mariadb'
sudo mysqldump --databases inmobiliaria > ~/inmobiliaria-mysql80.sql   # opcional

sudo service mysql stop
sudo apt purge mysql-server mysql-server-8.0 mysql-server-core-8.0 mysql-client-8.0 mysql-client-core-8.0
sudo apt autoremove --purge
[ -d /var/lib/mysql ] && sudo mv /var/lib/mysql /var/lib/mysql-8.0.bak

sudo apt update && sudo apt install mariadb-server mariadb-client
sudo service mariadb start
mariadb --version
sudo mariadb -e "SELECT VERSION(), @@log_bin, @@time_zone, @@system_time_zone, @@collation_server;"
sudo mariadb -e "SELECT user, host FROM mysql.user;"   # sin usuarios anónimos ('')

sudo mariadb -e "CREATE DATABASE inmobiliaria           CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
                 CREATE DATABASE inmobiliaria_test      CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
                 CREATE DATABASE inmobiliaria_test_hook CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Usuarios: el mismo procedimiento de `docs/database-users.md` (`read -rs`, `esc`, tubería) con `sudo mariadb` en lugar de `sudo mysql`. Con las mismas contraseñas, `.env` y `.env.testing` no cambian.

```bash
php artisan migrate --database=mysql_owner
php artisan migrate --database=mysql_owner --env=testing
DB_DATABASE=inmobiliaria_test_hook php artisan migrate --database=mysql_owner --env=testing
php artisan db:show
php artisan test --compact
```

- Si B0 muestra el registro binario activo en producción, activarlo también en `/etc/mysql/mariadb.conf.d/50-server.cnf` (y `log_bin_trust_function_creators` solo si producción lo tiene) y reiniciar.
- Comprobar que con `DB_HOST=127.0.0.1` los usuarios `'…'@'localhost'` siguen entrando (comprobado antes solo en MySQL).
- Cuando todo esté en verde, se pueden borrar `/var/lib/mysql-8.0.bak` y el volcado.

### B4 — Configuración y pruebas

- `config/database.php`: `mysql` y `mysql_owner` con `'driver' => 'mariadb'` y `'timezone' => '+00:00'`, con un comentario que explique por qué conservan el nombre. Se quita la conexión `mariadb` del kit (sin uso; con `DB_CONNECTION=mariadb` daría una conexión sin UTC y con root por defecto).
- La zona horaria va fija en el código, no en `env()`: es una decisión de producto. Se usa el desfase `'+00:00'` y no `'UTC'` porque los nombres de zona dependen de que el servidor tenga cargadas las tablas de zonas horarias.
- `config/app.php`: `timezone` sigue en `'UTC'`; se agrega `'display_timezone' => 'America/Bogota'`. El formateo para mostrar fechas llega en la Fase 1, con la primera vista que lo use.
- Prueba `tests/Feature/Database/DatabaseServerTest.php`:
  1. El servidor es MariaDB 10.11 (`SELECT VERSION()`) y el driver es `mariadb`.
  2. La sesión está en UTC: `@@session.time_zone = '+00:00'` y `TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) = 0`.
  3. Fecha puesta por PHP: un `email_verified_at` fijo en UTC devuelve exactamente ese instante en `UNIX_TIMESTAMP()` (con la sesión en -05:00 habría 5 horas de diferencia).
  4. Fecha puesta por la base: `updated_at = CURRENT_TIMESTAMP` difiere de `now()` en 5 segundos o menos.
  5. Toda conexión con driver `mariadb` de la configuración tiene `timezone = '+00:00'`. Se recorre la configuración porque las pruebas no pueden mencionar la conexión del dueño.

### B5 — CI

- Servicio `mariadb` con `mariadb:10.11.19` fijada por etiqueta y digest, igual que producción. Si la etiqueta dejara de existir, se usa 10.11.20 y se explica en CLAUDE.md.
- Healthcheck: `healthcheck.sh --connect --innodb_initialized`.
- `users.sql` se ejecuta con el cliente del propio contenedor (`docker exec -i … mariadb -uroot`), por la entrada estándar y entrando por `unix_socket`, en lugar del cliente MySQL 8 del runner.
- Contraseña de root: `MARIADB_RANDOM_ROOT_PASSWORD` imprime la contraseña generada en los logs del contenedor, visibles en GitHub (repositorio público). Opción preferida, que no imprime nada ni deja contraseña en el repositorio: `MARIADB_ALLOW_EMPTY_ROOT_PASSWORD: '1'` con `MARIADB_ROOT_HOST: localhost`, de modo que root solo existe como `root@localhost` y solo se alcanza desde dentro del contenedor. Se comprueba en la primera corrida que root no es accesible por el puerto publicado y que los logs no muestran ninguna contraseña. Si no se puede, se mantiene `ci-root-ephemeral` y la excepción documentada en CLAUDE.md.
- Registro binario: la imagen lo trae apagado. Si B0 lo muestra activo en producción, la base se levanta con `docker run … --log-bin --binlog-format=ROW` en un paso propio (los servicios no aceptan argumentos del servidor), y `log_bin_trust_function_creators` solo si producción lo tiene.
- El job sigue llamándose `tests`; la extensión de PHP sigue siendo `pdo_mysql`.

### B6 — Hooks y agente

- `quality-gate.sh`: solo usa `artisan db:show` y `migrate`; los códigos 2002, 2003, 2006 y 2013 vienen de `mysqlnd` y no cambian. Solo cambia el texto "MySQL no responde" por "la base de datos no responde". Verificación del usuario: ejecutar el hook con MariaDB detenido (deja pasar y avisa) y encendido (verde).
- `guard-destructive-db.sh`: análisis de texto, independiente del motor; sin cambios. Se verifica con entradas de prueba guardadas en archivos.
- `revisor-cumplimiento`: "MySQL 8.0" pasa a "MariaDB 10.11".

### B7 — Documentación

- `CLAUDE.md`: stack MariaDB 10.11; la sección de trampas pasa a "MariaDB" (nombres de conexión conservados, sesión UTC, hashes en `SHOW GRANTS`, registro binario y triggers según B0, en phpMyAdmin de producción las columnas `TIMESTAMP` se ven en -05:00 y las `DATETIME` en UTC); la excepción de contraseña del CI según B5; y las **reglas obligatorias de base de datos** resumidas de la tabla de riesgos:
  - Separaciones con `UPDATE` condicional atómico o `lockForUpdate()` dentro de una transacción; nunca leer y luego actualizar sin bloqueo.
  - Una sola separación activa por lote: columna generada + índice único.
  - Nada de `LOCK TABLES`.
  - Fechas del negocio con `date` o `dateTime`, no `TIMESTAMP` (límite 2038).
  - JSON solo para metadatos opacos.
  - `GROUP BY` completos.
  - Tareas programadas de vencimientos con `->timezone('America/Bogota')`.
- `docs/database-users.md`: `sudo mariadb`, reporte sin hashes, registro binario en MariaDB (`50-server.cnf`). En la sección de cPanel no se da por hecho el nombre de la base: se usa el marcador `CUENTA_<base>` y se aclara que el nombre se elige al desplegar (los menús de cPanel siguen llamándose "Bases de datos MySQL").
- `docs/pendientes.md`: se cierra la decisión de zona horaria y se reescribe el pendiente de triggers según B0.
- `docs/specs/fase-0-plan.md`: solo una nota al inicio indicando que la Fase 0b reemplazó el motor.
- `.env.example`: comentario sobre los nombres de las conexiones.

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
