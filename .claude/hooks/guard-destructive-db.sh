#!/usr/bin/env bash
# =============================================================================
# PreToolUse guard (Bash): rejects destructive database commands anywhere in
# the command line: migrate:fresh, migrate:refresh, migrate:reset, db:wipe.
#
# The permission deny rules only match how a command starts. This guard looks
# at the whole command, so it also catches options before the command
# (php artisan --env=testing migrate:fresh), "php -d ... artisan",
# "bash -c '...'", Artisan::call('...'), any letter case and the abbreviations
# Symfony Console accepts (migrate:fr, m:fre, db:wi, d:w, :fresh ...).
#
# It is one more barrier, not an absolute guarantee: a command can still be
# obfuscated past any text check.
#
# Fails closed: if the payload cannot be read, the command is denied.
# =============================================================================
set -uo pipefail

deny() {
    local reason="$1"
    reason="${reason//\\/\\\\}"
    reason="${reason//\"/\\\"}"
    printf '{"hookSpecificOutput":{"hookEventName":"PreToolUse","permissionDecision":"deny","permissionDecisionReason":"%s"}}\n' "$reason"
    exit 0
}

payload="$(cat)"

if ! command -v jq >/dev/null 2>&1; then
    deny "Guarda de base de datos: falta jq, así que no se puede revisar el comando. Instala jq (sudo apt install jq)."
fi

if ! jq -e 'type == "object"' >/dev/null 2>&1 <<<"$payload"; then
    deny "Guarda de base de datos: no se pudo leer la entrada del hook, así que el comando se rechaza por seguridad."
fi

if ! command="$(jq -er '.tool_input.command // empty' <<<"$payload" 2>/dev/null)"; then
    # Not a Bash call with a command: nothing to check.
    exit 0
fi

# Every Bash command is checked, not only those that spell "artisan": globs
# and split quotes (ar?isan, art''isan, sail art) would dodge that test.
#
# Symfony Console resolves "ns:name" when each part is a prefix of the real
# one (case-insensitive), and an empty namespace matches any (":fresh" runs
# migrate:fresh), so check every "word:word" / ":word" token that way.
while IFS= read -r token; do
    namespace="${token%%:*}"
    name="${token#*:}"
    namespace="${namespace,,}"
    name="${name,,}"

    if [[ "migrate" == "$namespace"* ]]; then
        for forbidden in fresh refresh reset; do
            if [[ "$forbidden" == "$name"* ]]; then
                deny "Guarda de base de datos: '$token' resuelve a migrate:$forbidden, que está prohibido en este proyecto (ver CLAUDE.md). Si de verdad hace falta, pídeselo al usuario para que lo ejecute él."
            fi
        done
    fi

    if [[ "db" == "$namespace"* && "wipe" == "$name"* ]]; then
        deny "Guarda de base de datos: '$token' resuelve a db:wipe, que está prohibido en este proyecto (ver CLAUDE.md). Si de verdad hace falta, pídeselo al usuario para que lo ejecute él."
    fi
done < <(grep -oE '[A-Za-z]*:[A-Za-z]+' <<<"$command")

exit 0
