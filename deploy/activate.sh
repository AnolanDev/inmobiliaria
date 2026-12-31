#!/usr/bin/env bash
#
# Activates the release this file belongs to (releases/<version>). deploy.sh
# calls it right after extracting the package; it is not run by hand. In
# order (docs/specs/fase-1-plan.md, E8a, point 3):
#
#   1. links shared/.env and shared/storage, and builds public/.htaccess with
#      the staging protection of the moment;
#   2. app:doctor --pre from the new release (on failure, nothing changes);
#   3. with pending migrations: maintenance mode, the owner's password
#      (read -s), a copy of the database in backups/ and the migrations;
#   4. storage:link, view:clear and optimize, without the owner's password;
#   5. current switched in one step, the web PHP restarted, the site back up
#      and the queue restarted;
#   6. old releases removed: the active one and the previous one stay;
#   7. app:doctor.
#
# Before the switch, any failure leaves the site on the previous release (and
# brings it back up), and removes the new release; a failed migration leaves
# the site in maintenance mode on purpose (point 8 of the plan).
#
# Exit code: 0 active; 3 active, but app:doctor (or a step after the switch)
# found failures; anything else, not active.

set -euo pipefail
umask 022

# Never inherited: the cached configuration would keep it.
unset DB_OWNER_PASSWORD

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
# shellcheck source=deploy/common.sh
source "$here/common.sh"

release="$(cd "$here/.." && pwd -P)"
root="$(cd "$release/../.." && pwd -P)"
DEPLOY_ROOT_REAL="$root"
version="$(basename "$release")"

mask_all_output "$@"

[ "$(basename "$(dirname "$release")")" = "releases" ] || fail "activate.sh solo corre dentro de releases/<versión>."
is_valid_version "$version" || fail "El nombre de la carpeta no es una versión válida."
grep -qxF "version=$version" "$release/RELEASE" || fail "El archivo RELEASE no corresponde a $version."
[ -f "$root/shared/.env" ] || fail "Falta shared/.env: ejecute deploy.sh primero."
require_php

previous="$(current_version "$root")"
[ "$previous" != "$version" ] || fail "$version ya es la versión activa."
# Checked before the cleanup trap: a release that is already set up (perhaps
# the target of a rollback) is never removed.
if [ -e "$release/storage" ] || [ -e "$release/.env" ] || [ -L "$release/storage" ] || [ -L "$release/.env" ]; then
    fail "releases/$version ya tiene storage/ o .env: o ya se activó antes, o el paquete no se armó con build.sh. No se cambió nada."
fi

brought_down=false
switched=false
migration_failed=false

on_exit() {
    local status=$?

    if [ "$status" -eq 0 ] || [ "$switched" = true ]; then
        return
    fi

    # Out of the release before removing it; the paths below are absolute.
    cd "$root" || true
    if [ "$migration_failed" = true ]; then
        if [ "$brought_down" = true ]; then
            warn "La migración falló: el sitio queda en mantenimiento a propósito (MariaDB no deshace el DDL a medias)."
        else
            warn "La migración falló (primera instalación: todavía no hay un sitio en línea)."
        fi
        warn "No suba el sitio ni ejecute nada más: siga el punto \"Una migración falla a medias\" de la guía (la base puede haber quedado a medias)."
    elif [ "$brought_down" = true ]; then
        say "Volviendo a subir el sitio, que sigue en $previous (artisan up)"
        artisan_in "$root/current" up || warn "No se pudo subir el sitio: ejecute artisan up en current."
    fi

    # No child may still be working inside the release while it is removed.
    wait || true
    say "Borrando releases/$version: no quedó activa"
    rm -rf -- "$release"
}
trap on_exit EXIT
# Killed by a signal (Ctrl+C at the password prompt), bash would run the EXIT
# trap with status 0 and skip the cleanup: exit with the signal's code.
trap 'exit 130' INT
trap 'exit 129' HUP
trap 'exit 143' TERM

# 1. Shared files and public/.htaccess.
say "Enlazando shared/.env y shared/storage en releases/$version"
ln -s ../../shared/.env "$release/.env"
ln -s ../../shared/storage "$release/storage"

hide_database_names "$release"

require_staging_protection "$root" "$release"

owner_password_in_env="$(config_values "$release" database.connections.mysql_owner.password database.connections.mysql_owner.url | tr -d '\n')" || owner_password_in_env=""
if [ -n "$owner_password_in_env" ]; then
    unset owner_password_in_env
    fail "shared/.env tiene DB_OWNER_PASSWORD (o DB_OWNER_URL): quítela (este script la pide al migrar y la caché de configuración la guardaría). No se activó nada."
fi
unset owner_password_in_env

if [ -f "$root/shared/htaccess-staging" ]; then
    say "Armando public/.htaccess de $version con la protección de shared/htaccess-staging"
else
    say "Armando public/.htaccess de $version"
fi
assemble_htaccess "$root" "$release"

if ! grep -qE "^APP_KEY=[\"']?[^\"'[:space:]]" "$root/shared/.env"; then
    say "Generando APP_KEY en shared/.env (estaba vacía)"
    artisan_in "$release" key:generate --force
fi

# 2. The server, checked from the new release before touching anything.
say "Comprobando el servidor desde la versión nueva (app:doctor --pre)"
artisan_in "$release" app:doctor --pre \
    || fail "app:doctor --pre encontró fallas: no se activó nada. Corríjalas y ejecute deploy.sh otra vez."

# 3. Migrations, only when some are pending.
if artisan_in "$release" migrate:status --pending=1 >/dev/null; then
    say "No hay migraciones pendientes"
else
    if [ -n "$previous" ]; then
        say "Poniendo el sitio en mantenimiento (artisan down) mientras se migra"
        artisan_in "$root/current" down --retry=60
        brought_down=true
    fi

    owner_password="$(ask "Contraseña del usuario dueño de la base (no se muestra): " hidden)"
    [ -n "$owner_password" ] || fail "No se recibió la contraseña del usuario dueño: no se migró nada."
    case "$owner_password" in
        *$'\n'* | *$'\r'*) fail "La contraseña no puede tener saltos de línea." ;;
    esac

    command -v mysqldump >/dev/null 2>&1 || fail "No se encuentra mysqldump: no se migró nada."
    command -v gzip >/dev/null 2>&1 || fail "No se encuentra gzip: no se migró nada."

    connection=()
    connection_values="$(config_values "$release" \
        database.connections.mysql_owner.host \
        database.connections.mysql_owner.port \
        database.connections.mysql_owner.unix_socket \
        database.connections.mysql_owner.username \
        database.connections.mysql_owner.database)" || connection_values=""
    lines_to_array connection "$connection_values"
    unset connection_values
    if [ "${#connection[@]}" -ne 5 ] || [ -z "${connection[3]}" ] || [ -z "${connection[4]}" ]; then
        fail "Faltan DB_OWNER_USERNAME o DB_DATABASE en shared/.env: no se migró nada."
    fi

    # Host, port, socket and user as arguments; the password only in the
    # environment of mysqldump (MYSQL_PWD), never on disk or in the process
    # list. --no-defaults: a password in an option file (cPanel keeps one in
    # ~/.my.cnf) would win over MYSQL_PWD. It also ignores the character set
    # of those files, so the copy asks for utf8mb4 itself: with a smaller one,
    # every emoji would be saved as "?".
    dump_connection=(--host="${connection[0]}" --port="${connection[1]}" --user="${connection[3]}")
    if [ -n "${connection[2]}" ]; then
        dump_connection+=(--socket="${connection[2]}")
    fi

    # The MySQL 8 client (the CI's) asks MariaDB for a table it lacks unless
    # told not to; MariaDB's own client does not know the option.
    dump_extra=()
    dump_help="$(mysqldump --help 2>/dev/null || true)"
    if [[ "$dump_help" == *column-statistics* ]]; then
        dump_extra+=(--column-statistics=0)
    fi

    backup="$(date -u +%Y%m%dT%H%M%SZ)-antes-de-$version.sql.gz"
    say "Copiando la base a backups/$backup antes de migrar (mysqldump)"
    mkdir -p "$root/backups"
    chmod 700 "$root/backups"
    dump_errors="$(mktemp)"
    if ! (umask 077 && MYSQL_PWD="$owner_password" mysqldump --no-defaults "${dump_connection[@]}" \
        --default-character-set=utf8mb4 --single-transaction --routines --triggers --no-tablespaces "${dump_extra[@]}" \
        "${connection[4]}" 2>"$dump_errors" | gzip >"$root/backups/$backup.tmp"); then
        mask_paths <"$dump_errors" >&2
        rm -f -- "$dump_errors" "$root/backups/$backup.tmp"
        fail "La copia de la base falló: no se migró nada."
    fi
    rm -f -- "$dump_errors"
    mv "$root/backups/$backup.tmp" "$root/backups/$backup"

    old_backups=()
    lines_to_array old_backups "$(find "$root/backups" -maxdepth 1 -type f -name '*.sql.gz' -printf '%f\n' | sort -r | tail -n +4)"
    for old in "${old_backups[@]}"; do
        say "Borrando la copia vieja backups/$old (quedan las 3 últimas)"
        rm -f -- "$root/backups/$old"
    done

    say "Migrando la base con el usuario dueño (migrate --database=mysql_owner --force)"
    migration_failed=true
    DB_OWNER_PASSWORD="$owner_password" artisan_in "$release" migrate --database=mysql_owner --force
    migration_failed=false
    unset owner_password
fi

# 4. Caches, without the owner's password in the environment.
say "Enlazando public/storage (storage:link)"
artisan_in "$release" storage:link
say "Borrando las vistas compiladas (view:clear) y guardando configuración, rutas, vistas y eventos en caché (optimize)"
artisan_in "$release" view:clear
optimize_release "$release"

# 5. The switch.
say "Cambiando current a $version"
switch_current "$root" "$version"
switched=true

# From here the release is active: a failure is reported and ends in exit
# code 3, never in "not active".
problems=false

say "Reiniciando el PHP de la web de toda la cuenta (.lsphp_restart.txt)"
restart_web_php || {
    warn "No se pudo pedir el reinicio del PHP de la web: durante unos minutos puede salir la versión anterior. Siga el punto \"Si la versión no cambia de inmediato\" de la guía."
    problems=true
}

if [ "$brought_down" = true ]; then
    say "Subiendo el sitio (artisan up)"
    artisan_in "$root/current" up || {
        warn "No se pudo subir el sitio: ejecute artisan up en current."
        problems=true
    }
fi
say "Reiniciando los procesos de la cola (queue:restart)"
artisan_in "$root/current" queue:restart || {
    warn "No se pudo reiniciar la cola: ejecute artisan queue:restart en current."
    problems=true
}

# 6. Only the active release and the previous one stay.
for old in "$root"/releases/*/; do
    [ -d "$old" ] || continue
    old="$(basename "$old")"
    if [ "$old" = "$version" ] || [ "$old" = "$previous" ]; then
        continue
    fi
    say "Borrando la versión vieja releases/$old"
    rm -rf -- "${root:?}/releases/$old" || {
        warn "No se pudo borrar releases/$old: bórrela a mano."
        problems=true
    }
done

# 7. The whole check.
say "Comprobando la versión activa (app:doctor)"
if ! artisan_in "$root/current" app:doctor; then
    warn "$version quedó activa, pero app:doctor encontró fallas: revíselas (en la primera instalación, el cron todavía no existe). Para volver a la versión anterior: deploy/rollback.sh."
    problems=true
fi

if [ "$problems" = true ]; then
    exit "$EXIT_ACTIVE_WITH_FAILURES"
fi

say "Listo: $version está activa."
