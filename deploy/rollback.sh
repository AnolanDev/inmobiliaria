#!/usr/bin/env bash
#
# Goes back to the previous release (docs/despliegue.md):
#
#   bash ~/inmobiliaria/current/deploy/rollback.sh [version]
#
# Asks for confirmation, builds the .htaccess of the previous release again
# with the staging protection of the moment, refreshes its caches (optimize),
# points current at it, restarts the web PHP and runs app:doctor. The database
# schema stays as it is: that is why the migrations of a release only add (the
# previous release works with the new schema). Without a version, it goes back
# to the only other release in releases/.
#
# Exit code: 0 back on the previous release; 3 back, but app:doctor (or the
# restart of the web PHP or of the queue) found failures; anything else,
# nothing changed.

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

mask_all_output "$@"

[ "$#" -le 1 ] || fail "Uso: rollback.sh [versión]"
[ "$(basename "$(dirname "$release")")" = "releases" ] || fail "rollback.sh solo corre dentro de releases/<versión>."
[ -L "$root/current" ] || fail "current no es un enlace simbólico: no hay una versión activa a la cual volver."
require_php

active="$(current_version "$root")"

if [ "$#" -eq 1 ]; then
    target="$1"
else
    others=()
    for dir in "$root"/releases/*/; do
        [ -d "$dir" ] || continue
        name="$(basename "$dir")"
        if [ "$name" != "$active" ]; then
            others+=("$name")
        fi
    done
    [ "${#others[@]}" -gt 0 ] || fail "No hay una versión anterior en releases/."
    [ "${#others[@]}" -eq 1 ] || fail "Hay varias versiones en releases/ (${others[*]}): indique a cuál volver."
    target="${others[0]}"
fi

is_valid_version "$target" || fail "La versión indicada no es válida."
[ "$target" != "$active" ] || fail "$target ya es la versión activa."
[ -f "$root/releases/$target/RELEASE" ] || fail "No existe releases/$target."
[ -f "$root/releases/$target/deploy/public.htaccess" ] || fail "releases/$target nunca se activó: no se puede volver a ella."

previous_release="$root/releases/$target"
hide_database_names "$previous_release"
require_staging_protection "$root" "$previous_release"

answer="$(ask "Se volverá de $active a $target (el esquema de la base no cambia). Escriba si para continuar: " visible)"
case "$answer" in
    si | sí | SI | SÍ | Si | Sí) ;;
    *) fail "Cancelado: no cambió nada." ;;
esac

if [ -f "$root/shared/htaccess-staging" ]; then
    say "Armando public/.htaccess de $target con la protección de shared/htaccess-staging"
else
    say "Armando public/.htaccess de $target"
fi
assemble_htaccess "$root" "$previous_release"

say "Guardando configuración, rutas, vistas y eventos de $target en caché (optimize)"
optimize_release "$previous_release"

say "Cambiando current a $target"
switch_current "$root" "$target"

# From here the previous release is active: a failure ends in exit code 3.
problems=false

say "Reiniciando el PHP de la web de toda la cuenta (.lsphp_restart.txt)"
restart_web_php || {
    warn "No se pudo pedir el reinicio del PHP de la web: durante unos minutos puede salir la versión anterior. Siga el punto \"Si la versión no cambia de inmediato\" de la guía."
    problems=true
}

say "Reiniciando los procesos de la cola (queue:restart)"
artisan_in "$root/current" queue:restart || {
    warn "No se pudo reiniciar la cola: ejecute artisan queue:restart en current."
    problems=true
}

if [ -f "$root/shared/storage/framework/down" ]; then
    warn "El sitio sigue en mantenimiento (artisan down): súbalo con artisan up solo si la base está en orden."
fi

say "Comprobando la versión activa (app:doctor)"
if ! artisan_in "$root/current" app:doctor; then
    warn "$target quedó activa, pero app:doctor encontró fallas: revíselas."
    problems=true
fi

if [ "$problems" = true ]; then
    exit "$EXIT_ACTIVE_WITH_FAILURES"
fi

say "Listo: $target está activa otra vez."
