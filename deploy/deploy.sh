#!/usr/bin/env bash
#
# Installs a release package on the hosting (docs/despliegue.md):
#
#   bash ~/inmobiliaria/current/deploy/deploy.sh ~/inmobiliaria/uploads/inmobiliaria-vX.Y.Z.tar.gz
#
# Checks the package against its .sha256, extracts it into
# releases/<version> and hands over to the activate.sh of THAT release, so the
# activation logic is always the new one. The first time, it only creates
# shared/ and shared/.env (from .env.production.example) and stops, so the
# owner fills shared/.env before anything is installed.
#
# DEPLOY_ROOT (default ~/inmobiliaria) and PHP_BIN can be changed for the CI
# and for local tests. Exit code: 0 installed and active; 3 active, but
# app:doctor found failures; anything else, nothing changed on the site (or a
# migration failed: see the message).

set -euo pipefail
umask 022

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
# shellcheck source=deploy/common.sh
source "$here/common.sh"

[ "$#" -eq 1 ] || fail "Uso: deploy.sh <paquete .tar.gz>"

root="${DEPLOY_ROOT:-$HOME/inmobiliaria}"
if [ ! -d "$root" ]; then
    say "Creando la carpeta de la instalación (inmobiliaria/)"
    mkdir -p "$root"
fi
root="$(cd "$root" && pwd -P)"
DEPLOY_ROOT_REAL="$root"

mask_all_output "$@"

package="$1"
[ -f "$package" ] || fail "No existe el paquete indicado."
package="$(cd "$(dirname "$package")" && pwd -P)/$(basename "$package")"
package_name="$(basename "$package")"
[ -f "$package.sha256" ] || fail "Falta $package_name.sha256 junto al paquete: súbalo también."

require_php
command -v tar >/dev/null 2>&1 || fail "No se encuentra tar."
command -v sha256sum >/dev/null 2>&1 || fail "No se encuentra sha256sum."

say "Verificando la suma SHA-256 de $package_name"
(cd "$(dirname "$package")" && sha256sum --check --status -- "$package_name.sha256") \
    || fail "La suma SHA-256 no coincide: el paquete está incompleto o dañado. Súbalo de nuevo."

version="$(tar -xzOf "$package" RELEASE 2>/dev/null | sed -n 's/^version=//p')" || version=""
version="${version%%$'\n'*}"
is_valid_version "$version" || fail "El paquete no trae un archivo RELEASE con una versión válida."

# First install: shared/ and a .env to fill, then stop.
if [ ! -f "$root/shared/.env" ]; then
    say "Primera instalación: creando shared/, backups/, uploads/ y releases/"
    mkdir -p \
        "$root/releases" \
        "$root/uploads" \
        "$root/shared/storage/app/public" \
        "$root/shared/storage/app/private" \
        "$root/shared/storage/framework/cache/data" \
        "$root/shared/storage/framework/sessions" \
        "$root/shared/storage/framework/views" \
        "$root/shared/storage/logs"
    mkdir -p "$root/backups"
    chmod 700 "$root/backups"

    say "Creando shared/.env (permisos 600) desde .env.production.example, con APP_KEY y PASSKEYS_USER_HANDLE_SECRET nuevas"
    template="$(mktemp)"
    trap 'rm -f -- "$template"' EXIT
    tar -xzOf "$package" .env.production.example >"$template" \
        || fail "El paquete no trae .env.production.example."
    (
        umask 077
        while IFS= read -r line || [ -n "$line" ]; do
            case "$line" in
                APP_KEY=) line="APP_KEY=base64:$(head -c 32 /dev/urandom | base64)" ;;
                PASSKEYS_USER_HANDLE_SECRET=) line="PASSKEYS_USER_HANDLE_SECRET=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')" ;;
            esac
            printf '%s\n' "$line"
        done <"$template" >"$root/shared/.env.tmp"
        mv "$root/shared/.env.tmp" "$root/shared/.env"
    )

    say "Listo. Complete shared/.env (y, en staging, shared/htaccess-staging) y vuelva a ejecutar este mismo comando."
    exit 0
fi

if [ -e "$root/current" ] && [ ! -L "$root/current" ]; then
    fail "current existe y no es un enlace simbólico (¿lo creó cPanel?). Revise la guía antes de seguir."
fi

release="$root/releases/$version"
if [ -e "$release" ]; then
    fail "La versión $version ya está en releases/. Para instalarla de nuevo, borre antes releases/$version (si no es la activa)."
fi

say "Extrayendo $version en releases/$version"
mkdir -p "$release"
if ! tar -xzf "$package" -C "$release" --no-same-owner; then
    rm -rf -- "$release"
    fail "No se pudo extraer el paquete."
fi
[ -f "$release/deploy/activate.sh" ] || {
    rm -rf -- "$release"
    fail "El paquete no trae deploy/activate.sh."
}

say "Activando $version con el activate.sh de la versión nueva"
status=0
PHP_BIN="$PHP_BIN" bash "$release/deploy/activate.sh" || status=$?

if [ "$status" -eq 0 ] || [ "$status" -eq "$EXIT_ACTIVE_WITH_FAILURES" ]; then
    say "Borrando el paquete subido y su .sha256"
    rm -f -- "$package" "$package.sha256"
fi

exit "$status"
