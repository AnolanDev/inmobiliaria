# Usuarios de base de datos

El proyecto usa MariaDB 10.11 (la versión de producción) con dos usuarios de responsabilidades separadas:

| Usuario | Para qué | Permisos |
|---|---|---|
| `inmobiliaria_owner` | Solo migraciones (`php artisan migrate --database=mysql_owner`) | `ALL PRIVILEGES` sobre las bases del proyecto, sin `GRANT OPTION` ni privilegios globales |
| `inmobiliaria_app` | La aplicación y las pruebas (conexión `mysql`, la predeterminada) | Solo `SELECT, INSERT, UPDATE, DELETE` |

Las conexiones conservan los nombres `mysql` y `mysql_owner`, pero usan el driver `mariadb` (ver `config/database.php`).

Bases del proyecto en local: `inmobiliaria` (desarrollo), `inmobiliaria_test` (suite de pruebas) e `inmobiliaria_test_hook` (pruebas del hook de Claude Code). Además, `inmobiliaria_legacy_test` (E7-2): una copia inventada de la base de la página anterior, con su estructura y datos inventados (`tests/Fixtures/legacy/legacy.sql`), que leen las pruebas de la importación. La crea y la carga root:

```bash
docker exec -i inmobiliaria-mariadb mariadb -uroot -e "CREATE DATABASE IF NOT EXISTS inmobiliaria_legacy_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
docker exec -i inmobiliaria-mariadb mariadb -uroot inmobiliaria_legacy_test < tests/Fixtures/legacy/legacy.sql
```

El segundo comando se puede repetir: vuelve a crear sus tablas cuando cambie el archivo.

El usuario de la aplicación **no puede migrar**: sin `CREATE`, `ALTER`, `DROP`, `INDEX`, `REFERENCES`, `TRIGGER` ni `GRANT OPTION`. Toda migración va por la conexión `mysql_owner`.

## Local: MariaDB en Docker

En local, MariaDB corre en el contenedor Docker `inmobiliaria-mariadb`, con la imagen `mariadb:10.11.20` fijada por digest (la misma del CI), publicado solo en `127.0.0.1:3307`. En la misma máquina puede haber otro servidor MySQL en el puerto 3306 que no pertenece a este proyecto y no se toca. Para crear el contenedor, su red y su volumen, comprobarlo o deshacerlo todo, ver el paso B3 de `docs/specs/fase-0b-plan.md`, con la imagen y los argumentos del servidor de E0 en `docs/specs/fase-1-plan.md`.

- El servidor arranca con `--sql-mode=` y `--character-set-server=latin1 --collation-server=latin1_swedish_ci`, como producción. Así las pruebas de modo estricto y de `utf8mb4` de `DatabaseServerTest` solo pasan si los pone la aplicación. Las tres bases del proyecto se crearon en `utf8mb4`, como queda la de producción después de su `ALTER DATABASE`.

- `.env` y `.env.testing`: `DB_HOST=127.0.0.1` y `DB_PORT=3307`. `DB_HOST` nunca debe ser `localhost`: PHP usaría el socket Unix y llegaría a otro servidor, no al contenedor.
- El servidor del contenedor corre con `TZ=America/Bogota` (-05:00), como producción. La aplicación fuerza cada sesión a UTC (ver "Zona horaria").
- Administración: `docker exec -i inmobiliaria-mariadb mariadb -uroot`.

### Root del contenedor sin contraseña

El contenedor se crea con `MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1` y `MARIADB_ROOT_HOST=localhost`, igual que el del CI. Es seguro por tres razones:

- Solo existe `root@localhost`. Las conexiones que entran por el puerto publicado llegan desde la puerta de enlace de la red Docker (una IP `172.x`), nunca como `localhost`, así que no pueden entrar como root. Al intentarlo, MariaDB responde `ERROR 1130 … Host '172.x.x.x' is not allowed` (comprobado).
- Para ser `localhost` dentro del contenedor hay que usar `docker exec`, que exige el grupo `docker` o `sudo`. Quien puede eso ya es root en la máquina.
- Al no haber contraseña, no hay nada que se filtre en el historial, en logs ni en el repositorio.

### Crear o actualizar los usuarios

El script `database/sql/users.sql` es idempotente: se puede ejecutar las veces que haga falta. Crea los usuarios que falten, les pone la contraseña indicada, les **retira todos los permisos** y vuelve a otorgar exactamente la lista mínima. Si alguien agregó un permiso a mano, la siguiente ejecución lo quita.

Las contraseñas nunca se escriben en el archivo. Se anteponen como variables de sesión y todo se envía al cliente `mariadb` del contenedor por entrada estándar. El script se detiene sin hacer nada si falta una contraseña, si tiene menos de 16 caracteres o si las dos son iguales.

Desde la raíz del proyecto:

```bash
read -rs -p "Contraseña para inmobiliaria_owner: " OWNER_PW; echo
read -rs -p "Contraseña para inmobiliaria_app: " APP_PW; echo
esc() { local s=${1//\\/\\\\}; printf '%s' "${s//\'/\'\'}"; }
{ printf "SET @owner_password='%s', @app_password='%s', @user_host='%%';\n" "$(esc "$OWNER_PW")" "$(esc "$APP_PW")"; cat database/sql/users.sql; } \
  | docker exec -i inmobiliaria-mariadb mariadb -uroot
unset OWNER_PW APP_PW; unset -f esc
```

- `read -s` no muestra lo que escribes, y en el historial de bash solo quedan los comandos, nunca las contraseñas.
- `printf` es un comando interno de bash y las contraseñas viajan por la entrada estándar de `docker exec -i`: no aparecen en la lista de procesos (`ps`).
- `esc` duplica las comillas simples y las barras invertidas, así que la contraseña puede contener cualquier carácter.
- Al final, el script muestra una tabla de permisos por usuario y nivel (global, base, tabla y columna), leída de `information_schema`. **Nunca muestra hashes**: en MariaDB, `SHOW GRANTS` incluye el hash de la contraseña (`IDENTIFIED BY PASSWORD '*…'`), por eso no se usa.

Resultado esperado: para `inmobiliaria_app`, `USAGE` en "global \*.\*", `DELETE, INSERT, SELECT, UPDATE` en cada una de las tres bases y solo `SELECT` en `inmobiliaria_legacy_test`; para `inmobiliaria_owner`, `USAGE` global y todos los permisos solo en las tres bases. `grant_option` en `NO` en todas las filas.

Variante con redirección `<`: también funciona si las variables y el script están en un archivo, pero ese archivo tendría las contraseñas en disco. Por eso se recomienda la tubería.

Después, edita tú mismo `.env` y `.env.testing` (nunca se suben a git):

```dotenv
DB_HOST=127.0.0.1
DB_PORT=3307
DB_USERNAME=inmobiliaria_app
DB_PASSWORD=...
DB_OWNER_USERNAME=inmobiliaria_owner
DB_OWNER_PASSWORD=...
```

Comprobación sin mostrar secretos:

```bash
php artisan db:show                                # conecta como inmobiliaria_app: MariaDB 10.11.20, 127.0.0.1, 3307
php artisan migrate --database=mysql_owner         # migra como dueño
```

### Host de los usuarios

`users.sql` crea los usuarios como `'usuario'@'localhost'` por defecto. Con el contenedor (y en el CI) se antepone `@user_host = '%'`, como en el comando de arriba: las conexiones que llegan al contenedor por el puerto publicado traen la IP de la puerta de enlace de Docker, no `localhost`, así que un usuario `'…'@'localhost'` las rechazaría.

`'%'` no expone nada:

- El único camino hasta el servidor es `127.0.0.1:3307`, que solo alcanza esta máquina; el puerto no se publica en ninguna interfaz de red.
- La red Docker `inmobiliaria-net` no la comparte ningún otro contenedor.
- Cada usuario sigue necesitando su contraseña y solo tiene permisos sobre las tres bases del proyecto.

El script solo acepta `localhost`, `127.0.0.1` o `%`.

### Roles

`REVOKE ALL PRIVILEGES, GRANT OPTION` retira los permisos directos (globales, de base, de tabla y de columna), pero **no** los roles concedidos con `GRANT rol TO usuario`. Un rol olvidado le daría al usuario permisos de más que `users.sql` no quita. Este proyecto no usa roles; si alguna vez aparece uno:

```sql
SHOW GRANTS FOR 'inmobiliaria_app'@'%';   -- un rol aparece como: GRANT `rol` TO ...
REVOKE 'rol' FROM 'inmobiliaria_app'@'%';
```

Ojo: esa salida de `SHOW GRANTS` incluye el hash de la contraseña; no la copies en ningún lado.

Además, la prueba `tests/Feature/Database/AppUserPrivilegesTest.php` falla si el usuario de la aplicación tiene en la base de pruebas cualquier permiso distinto de `SELECT, INSERT, UPDATE, DELETE`. Solo lo comprueba allí, no en la base de desarrollo. Antes de comparar quita el hash de cada fila, para que una falla nunca lo imprima.

### Triggers y registro binario

A diferencia de MySQL 8.0, MariaDB no activa el registro binario por defecto. Está apagado en producción (comprobado en B0, donde además se creó un trigger de prueba), en local y en el CI (`@@log_bin = 0`), así que el dueño crea triggers con su permiso `TRIGGER`. Con el registro binario activo, crear un trigger exigiría además `SUPER` o la variable global `log_bin_trust_function_creators=1`; sin eso ni el dueño podría (error 1419).

Si el hosting llegara a activarlo, se replica:

- **Local:** se recrea el contenedor con argumentos del servidor al final de `docker run` (`--log-bin=mariadb-bin --binlog-format=ROW`, y `--log-bin-trust-function-creators=1` solo si producción lo tiene). Los datos siguen en el volumen. Ver el paso 7 de B3.
- **CI:** los servicios de GitHub Actions no aceptan argumentos del servidor, así que la base se levanta con `docker run` en un paso propio.
- **cPanel:** no se pueden cambiar variables globales. Si no se pueden crear triggers, el historial de solo inserción se protege desde la aplicación, con pruebas.

### Zona horaria

El servidor corre en -05:00 (local, CI y producción), pero toda conexión MariaDB de la aplicación fuerza su sesión a `'+00:00'` (`config/database.php`). Así `NOW()` y `CURRENT_TIMESTAMP` coinciden con lo que guarda PHP, que trabaja en UTC. Fuera de la aplicación (cliente `mariadb`, phpMyAdmin), la sesión queda en la zona del servidor: las columnas `TIMESTAMP` se ven convertidas a -05:00 y las `DATETIME` tal como se guardaron, en UTC.

## cPanel: replicar los dos usuarios

En hosting compartido no se puede ejecutar `users.sql`, porque la cuenta no tiene permiso para `CREATE USER` ni `GRANT`. Los usuarios se crean desde la interfaz de cPanel, cuyos menús dicen "MySQL" aunque el motor sea MariaDB. cPanel antepone el nombre de la cuenta a bases y usuarios. En este documento ese prefijo aparece como `CUENTA_` (marcador, no el valor real).

El nombre de la base **se elige al desplegar**: aquí aparece como `<base>`, de modo que en cPanel queda `CUENTA_<base>`. Debe ser una base nueva, creada para este sitio.

1. **Bases de datos MySQL → Crear nueva base de datos:** `<base>`. Queda como `CUENTA_<base>`.
2. **Usuarios MySQL → Añadir nuevo usuario:**
   - `inmobiliaria_owner`, que queda como `CUENTA_inmobiliaria_owner`.
   - `inmobiliaria_app`, que queda como `CUENTA_inmobiliaria_app`.
   - Usa contraseñas largas y distintas, generadas con el generador de cPanel o un gestor de contraseñas.
3. **Añadir usuario a la base de datos:**
   - `CUENTA_inmobiliaria_owner` → `CUENTA_<base>`: marcar **TODOS LOS PRIVILEGIOS**.
   - `CUENTA_inmobiliaria_app` → `CUENTA_<base>`: marcar **solo** `SELECT`, `INSERT`, `UPDATE` y `DELETE`. Ninguna otra casilla (ni `CREATE TEMPORARY TABLES`, `LOCK TABLES`, `EXECUTE`, `CREATE VIEW`, `SHOW VIEW`, `TRIGGER`, `EVENT`, `REFERENCES`, `INDEX`, `ALTER`, `CREATE`, `DROP`, `CREATE ROUTINE`, `ALTER ROUTINE`).
4. **phpMyAdmin → pestaña SQL**, sobre la base nueva: `ALTER DATABASE CUENTA_<base> CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`. En este hosting las bases nacen en `latin1`. Las migraciones crean sus tablas en `utf8mb4` de todos modos, pero lo que se cree por fuera de la aplicación (desde phpMyAdmin, o al restaurar una copia) tomaría el juego de caracteres de la base. `app:doctor` falla mientras la base no esté en `utf8mb4_unicode_ci`.
5. Verificación de los permisos:
   - **`app:doctor`** (E8a) la hace sin mostrar nada sensible: el usuario de la aplicación solo debe tener `SELECT`, `INSERT`, `UPDATE` y `DELETE`, leídos de `information_schema`.
   - **A mano** (opcional), desde phpMyAdmin conectado como el usuario de la aplicación: `SHOW GRANTS;` solo debe listar `USAGE` y `SELECT, INSERT, UPDATE, DELETE ON CUENTA_<base>.*`. La línea de `USAGE` incluye el hash de la contraseña: no la copies en ningún lado.

El `.env` del hosting es `~/inmobiliaria/shared/.env`, creado por `deploy/deploy.sh` desde `.env.production.example` (ver `docs/despliegue.md`). La parte de la base:

```dotenv
DB_HOST=localhost  # en el hosting, localhost sí es correcto (el socket del propio servidor)
DB_PORT=3306
DB_DATABASE=CUENTA_<base>
DB_USERNAME=CUENTA_inmobiliaria_app
DB_PASSWORD=...
DB_OWNER_USERNAME=CUENTA_inmobiliaria_owner
```

La regla de usar `127.0.0.1` y nunca `localhost` es solo para el entorno local con Docker.

**La contraseña del dueño nunca va en el `.env` del hosting.**
- `deploy/activate.sh` la pide con `read -s` solo cuando hay migraciones pendientes.
- La usa para copiar la base en `~/inmobiliaria/backups/` con `mysqldump`: le llega solo en el entorno de ese proceso (`MYSQL_PWD`, con `--no-defaults` para que no gane la contraseña de `~/.my.cnf`), así que nunca toca el disco ni aparece en la lista de procesos.
- Corre `migrate --database=mysql_owner --force` con la contraseña solo en el entorno de ese proceso.
- La caché de configuración se arma después, sin ella.

Si el `.env` tuviera `DB_OWNER_PASSWORD` o `DB_OWNER_URL`, el script se niega a activar y `app:doctor` lo marca como falla.
