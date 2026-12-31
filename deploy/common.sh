# shellcheck shell=bash
#
# Shared by deploy.sh, activate.sh and rollback.sh (sourced, never run). Each
# script sources the copy of its own release, so the logic always matches the
# release that runs it.
#
# Rules for every script of deploy/: stop at the first error (set -euo
# pipefail); say what is about to change before changing it; never print
# passwords, values of .env or paths of the account (the output can be pasted
# in a chat). The owner's database password is read with read -s and reaches
# only the environment of the process that uses it.

# The console PHP of the hosting (its default php is php-cgi). The CI and a
# local test pass PHP_BIN=php.
PHP_BIN="${PHP_BIN:-/opt/alt/php83/usr/bin/php}"

# Exit codes of activate.sh and rollback.sh: the release is active but
# app:doctor found failures (the first install always does: the cron line is
# added after it). Used by the scripts that source this file.
# shellcheck disable=SC2034
readonly EXIT_ACTIVE_WITH_FAILURES=3

say() {
    printf '==> %s\n' "$*"
}

warn() {
    printf 'AVISO: %s\n' "$*" >&2
}

fail() {
    printf 'ERROR: %s\n' "$*" >&2
    exit 1
}

# v1.2.3 or v1.2.3-rc.1: a release folder name, never a path.
is_valid_version() {
    [[ "$1" =~ ^v[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$ ]]
}

require_php() {
    command -v "$PHP_BIN" >/dev/null 2>&1 || fail "No se encuentra el PHP de consola (PHP_BIN)."
}

# Values of .env that an error message of PHP or MariaDB could quote (the
# database and user names carry the account's prefix): filled by the scripts
# once they read the configuration, and hidden by the mask_paths of
# artisan_in and of mysqldump's errors (the outer filter of mask_all_output
# starts before they are known, so it hides only the paths).
MASK_VALUES=()

# Replaces the account's paths and the values of MASK_VALUES in a stream with
# neutral names, so no message shows the account's user name or the .env.
mask_paths() {
    local line value
    while IFS= read -r line || [ -n "$line" ]; do
        if [ -n "${DEPLOY_ROOT_REAL:-}" ]; then
            line="${line//"$DEPLOY_ROOT_REAL"/<inmobiliaria>}"
        fi
        if [ -n "${HOME:-}" ]; then
            line="${line//"$HOME"/\~}"
        fi
        for value in "${MASK_VALUES[@]}"; do
            if [ "${#value}" -ge 4 ]; then
                line="${line//"$value"/<oculto>}"
            fi
        done
        printf '%s\n' "$line"
    done
}

# Reads the database and user names of a release into MASK_VALUES.
hide_database_names() {
    local release="$1" output value
    local -a values=()

    output="$(config_values "$release" \
        database.connections.mysql.database \
        database.connections.mysql.username \
        database.connections.mysql_owner.username)" || output=""
    lines_to_array values "$output"
    for value in "${values[@]}"; do
        if [ -n "$value" ]; then
            MASK_VALUES+=("$value")
        fi
    done
}

# Runs the calling script again with all its output (stdout and stderr,
# also the errors of tar, ln or bash itself) through mask_paths (the paths
# only; see MASK_VALUES), and exits
# with its exit code. Called once at the top of each script, after
# DEPLOY_ROOT_REAL is known; the child, and any script it calls, sees
# DEPLOY_OUTPUT_MASKED and runs normally. stdin is untouched (read -s).
mask_all_output() {
    if [ -n "${DEPLOY_OUTPUT_MASKED:-}" ]; then
        return
    fi
    export DEPLOY_OUTPUT_MASKED=1
    local status=0
    # The filter ignores Ctrl+C and keeps reading: if it died first, the
    # cleanup of activate.sh (site back up, new release removed) would write
    # into a closed pipe and die halfway.
    "$BASH" "${BASH_SOURCE[1]}" "$@" 2>&1 | { trap '' INT HUP; mask_paths; } || status=$?
    exit "$status"
}

# A question to the person at the terminal. The prompt goes straight to the
# terminal (the output is filtered line by line, so a prompt without a line
# break would not show); without a terminal (the CI), it reads stdin quietly.
ask() {
    local prompt="$1" hidden="$2" __answer=""
    if [ -t 0 ]; then
        printf '%s' "$prompt" >/dev/tty
    fi
    if [ "$hidden" = hidden ]; then
        IFS= read -r -s __answer || true
        if [ -t 0 ]; then
            printf '\n' >/dev/tty
        fi
    else
        IFS= read -r __answer || true
    fi
    printf '%s' "$__answer"
}

# Splits a text into the array named by $1, one element per line (empty lines
# included). The hosting (CloudLinux with CageFS) has no file-descriptor
# folder under dev, so these scripts never use process substitution, and they
# never use here-strings either (bash 4.4 writes those to a temporary file).
# Values are always read with command substitution, which bash waits for:
# nothing is left running inside a release that a cleanup removes.
# __lines_target is a name reference: the caller's array is what it fills.
# shellcheck disable=SC2034
lines_to_array() {
    local -n __lines_target="$1"
    local __lines_rest="$2"

    __lines_target=()
    while [ -n "$__lines_rest" ]; do
        __lines_target+=("${__lines_rest%%$'\n'*}")
        if [[ "$__lines_rest" == *$'\n'* ]]; then
            __lines_rest="${__lines_rest#*$'\n'}"
        else
            __lines_rest=""
        fi
    done
}

# The console PHP with its error log in shared/storage/logs/php-cli.log: the
# hosting's PHP otherwise writes an error_log file into the folder it runs
# in, and one left inside a release would keep that folder from being removed.
php_cli() {
    "$PHP_BIN" -d "error_log=${DEPLOY_ROOT_REAL:?}/shared/storage/logs/php-cli.log" "$@"
}

# Runs artisan inside one release, with its output masked.
artisan_in() {
    local release="$1"
    shift
    (cd "$release" && php_cli artisan --no-interaction "$@" 2>&1) | { trap '' INT HUP; mask_paths; }
}

# Prints the values of configuration keys of one release, one per line,
# without the cached configuration (it may not exist yet). Never printed by
# the scripts: they are read into variables, always with command substitution
# (see lines_to_array).
config_values() {
    local release="$1"
    shift
    # The single quotes are PHP code: the shell must not expand its variables.
    # shellcheck disable=SC2016
    (cd "$release" && php_cli -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        foreach (array_slice($argv, 1) as $key) {
            $value = config($key);
            echo is_scalar($value) ? str_replace(["\r", "\n"], "", (string) $value) : "", "\n";
        }
    ' -- "$@" 2>/dev/null)
}

# The public/.htaccess of a release: the staging protection of the moment
# (shared/htaccess-staging, until E8c) followed by the .htaccess the release
# came with, kept aside in deploy/public.htaccess the first time.
assemble_htaccess() {
    local root="$1" release="$2"
    local base="$release/deploy/public.htaccess"
    local staging="$root/shared/htaccess-staging"
    local target="$release/public/.htaccess"

    if [ ! -f "$base" ]; then
        cp -p "$target" "$base"
    fi

    if [ -f "$staging" ]; then
        if awk '!/^[[:space:]]*#/ && /<usuario>/ { found = 1 } END { exit !found }' "$staging"; then
            fail "shared/htaccess-staging todavía tiene el marcador <usuario>: complételo antes de activar."
        fi
        { cat "$staging"; printf '\n'; cat "$base"; } >"$target.tmp"
    else
        cp "$base" "$target.tmp"
    fi

    chmod 644 "$target.tmp"
    mv -f "$target.tmp" "$target"
}

# With APP_ENV=staging the site is never online without its password
# protection (shared/htaccess-staging), on activation or on rollback.
require_staging_protection() {
    local root="$1" release="$2" environment

    environment="$(config_values "$release" app.env)" \
        || fail "No se pudo leer la configuración de releases/$(basename "$release") (¿shared/.env incompleto?)."
    if [ "$environment" = "staging" ] && [ ! -f "$root/shared/htaccess-staging" ]; then
        fail "Con APP_ENV=staging debe existir shared/htaccess-staging (la protección con contraseña): el sitio nunca queda en línea sin ella."
    fi
}

# The cached configuration holds every password of .env: like .env, only the
# account reads it. optimize runs with umask 077, so the file is never
# readable by others, not even for a moment; the chmod covers an older file.
optimize_release() {
    local release="$1"

    (umask 077 && artisan_in "$release" optimize)
    if [ -f "$release/bootstrap/cache/config.php" ]; then
        chmod 600 "$release/bootstrap/cache/config.php"
    fi
}

# Points current at a release in one step: a new link under a temporary name,
# renamed over the old one (rename is atomic, so no request sees no site).
switch_current() {
    local root="$1" version="$2"

    ln -sfn "releases/$version" "$root/.current.tmp"
    mv -T "$root/.current.tmp" "$root/current"
}

# Asks LiteSpeed to restart the web PHP of the account. Each PHP process
# remembers where current points (realpath_cache_ttl, 120 s by default) and
# opcache keeps the compiled files, so without this the previous release
# would still answer for a while after the switch. LiteSpeed looks at the
# date of this file in the account's home and restarts PHP on the next
# request; the file stays there. It affects every site of the account.
# Always after switch_current: a restart before it would remember the
# previous release again.
restart_web_php() {
    [ -n "${HOME:-}" ] && touch -- "$HOME/.lsphp_restart.txt"
}

# The release current points at, or nothing on the first install.
current_version() {
    local root="$1"

    if [ -L "$root/current" ]; then
        basename "$(readlink "$root/current")"
    fi
}
