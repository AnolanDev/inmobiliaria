#!/usr/bin/env bash
#
# Builds the release package on the owner's machine, never in the CI of the
# public repository (livewire/flux is proprietary: a package published by the
# CI would hand it out). See docs/specs/fase-1-plan.md, E8a, point 2.
#
#   deploy/build.sh v1.0.0              the tag v1.0.0 (the normal case)
#   deploy/build.sh v0.0.0-test.1 HEAD  another commit, for a test package
#
# Only committed files enter (git archive; .gitattributes export-ignore keeps
# tests, docs and tool files out). Then composer install --no-dev, npm ci and
# npm run build, the RELEASE file, and dist/inmobiliaria-<version>.tar.gz with
# its .sha256. It stops if the package carries .env files, public/hot,
# public/storage, public/robots.txt, node_modules, tests or storage, if it
# lacks public/build/.htaccess, or if it reaches 12,000 files or 60 MB (the
# hosting's upload limit).
#
# BUILD_OUTPUT changes the output folder (default: dist/ in the repository).

set -euo pipefail
umask 022

readonly MAX_FILES=12000
readonly MAX_BYTES=60000000

say() {
    printf '==> %s\n' "$*"
}

fail() {
    printf 'ERROR: %s\n' "$*" >&2
    exit 1
}

if [ "$#" -lt 1 ] || [ "$#" -gt 2 ]; then
    fail "Uso: deploy/build.sh <versión> [<commit>]"
fi

version="$1"
[[ "$version" =~ ^v[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$ ]] || fail "La versión debe ser SemVer con v: v1.0.0 o v1.0.0-rc.1."

for tool in git composer npm tar gzip sha256sum php; do
    command -v "$tool" >/dev/null 2>&1 || fail "No se encuentra $tool."
done

repo="$(git rev-parse --show-toplevel)"
if [ "$#" -eq 2 ]; then
    # A package from any commit is only for tests: a real version comes from its tag.
    [[ "$version" == *-* ]] || fail "Con un commit, la versión debe ser de prueba (por ejemplo v0.0.0-test.1): una versión real se arma desde su tag."
    ref="$2"
else
    ref="refs/tags/$version"
fi
commit="$(git -C "$repo" rev-parse --verify --quiet "$ref^{commit}")" \
    || fail "No existe $ref en el repositorio (¿falta crear el tag $version?)."

output="${BUILD_OUTPUT:-$repo/dist}"
name="inmobiliaria-$version"
package="$output/$name.tar.gz"
[ ! -e "$package" ] || fail "Ya existe $name.tar.gz en la carpeta de salida: bórrelo para armarlo otra vez."

work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
release="$work/release"
mkdir "$release"

say "Exportando el commit ${commit:0:12} con git archive (solo lo que está en el commit)"
git -C "$repo" archive --format=tar "$commit" | tar -x -C "$release"

# Laravel boots during composer's scripts (package:discover) and needs a
# storage folder; the package never carries one (it links shared/storage).
mkdir -p \
    "$release/storage/app/public" \
    "$release/storage/framework/cache/data" \
    "$release/storage/framework/sessions" \
    "$release/storage/framework/views" \
    "$release/storage/logs"

say "Instalando las dependencias de PHP sin las de desarrollo (composer install --no-dev)"
(cd "$release" && composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist --no-progress)

say "Compilando estilos y scripts (npm ci y npm run build)"
(cd "$release" && npm ci --no-audit --no-fund && npm run build)

[ -f "$release/public/build/manifest.json" ] || fail "La compilación no dejó public/build/manifest.json."
[ -f "$release/public/build/.htaccess" ] || fail "La compilación no dejó public/build/.htaccess (la caché larga de /build/)."

say "Quitando lo que solo sirve para compilar (node_modules, fuentes de JS y CSS, configuración de Vite y npm)"
rm -rf -- \
    "$release/node_modules" \
    "$release/storage" \
    "$release/resources/js" \
    "$release/resources/build.htaccess" \
    "$release/package.json" \
    "$release/package-lock.json" \
    "$release/vite.config.js" \
    "$release/.npmrc"
# The fonts are compiled into public/build; their licence stays with them.
find "$release/resources/css" -type f ! -path "$release/resources/css/fonts/LICENSE-OFL.txt" -delete
find "$release/resources/css" -mindepth 1 -type d -empty -delete

say "Escribiendo RELEASE ($version, commit ${commit:0:12})"
printf 'version=%s\ncommit=%s\n' "$version" "$commit" >"$release/RELEASE"

say "Fijando permisos: 755 para carpetas y 644 para archivos"
find "$release" -type d -exec chmod 755 {} +
find "$release" -type f -exec chmod 644 {} +

# What the package must never carry, and what it must.
forbidden=()
while IFS= read -r -d '' found; do
    forbidden+=("${found#"$release"/}")
done < <(find "$release" -maxdepth 1 -name '.env*' ! -name '.env.production.example' -print0)
while IFS= read -r -d '' found; do
    forbidden+=("${found#"$release"/}")
done < <(find "$release" -name '.env' -print0)
for path in public/hot public/storage public/robots.txt node_modules tests storage; do
    if [ -e "$release/$path" ] || [ -L "$release/$path" ]; then
        forbidden+=("$path")
    fi
done
[ "${#forbidden[@]}" -eq 0 ] || fail "El paquete trae lo que nunca debe llevar: ${forbidden[*]}"

for path in RELEASE artisan .env.production.example vendor/autoload.php public/index.php public/.htaccess \
    public/build/manifest.json public/build/.htaccess \
    deploy/common.sh deploy/deploy.sh deploy/activate.sh deploy/rollback.sh deploy/htaccess-staging.example; do
    [ -f "$release/$path" ] || fail "Al paquete le falta $path."
done

files="$(find "$release" \( -type f -o -type l \) | wc -l)"
folders="$(find "$release" -mindepth 1 -type d | wc -l)"
[ "$files" -lt "$MAX_FILES" ] || fail "El paquete tiene $files archivos: el límite acordado es $MAX_FILES."

say "Armando $name.tar.gz y su .sha256"
mkdir -p "$output"
entries=()
while IFS= read -r -d '' entry; do
    entries+=("$(basename "$entry")")
done < <(find "$release" -mindepth 1 -maxdepth 1 -print0)
tar --sort=name --owner=0 --group=0 --numeric-owner -czf "$package.tmp" -C "$release" -- "${entries[@]}"

bytes="$(wc -c <"$package.tmp")"
if [ "$bytes" -ge "$MAX_BYTES" ]; then
    rm -f -- "$package.tmp"
    fail "El paquete pesa $bytes bytes: el límite acordado es menos de 60 MB."
fi
mv "$package.tmp" "$package"
(cd "$output" && sha256sum "$name.tar.gz" >"$name.tar.gz.sha256")

say "Listo: $name.tar.gz"
printf '    peso: %s bytes (%s MB)\n' "$bytes" "$(awk -v b="$bytes" 'BEGIN { printf "%.1f", b / 1000000 }')"
printf '    archivos: %s (límite %s); carpetas: %s\n' "$files" "$MAX_FILES" "$folders"
