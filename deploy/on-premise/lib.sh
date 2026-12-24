# Shared by install.sh, backup.sh, restore.sh and update.sh. Not run by itself.
# shellcheck shell=bash
set -euo pipefail
umask 077

# Everything below is relative to this folder, wherever the script is called from.
# shellcheck disable=SC2034 # used by restore.sh
CALLED_FROM=$PWD
cd "$(dirname "${BASH_SOURCE[0]}")"
# Git Bash on Windows (development only) must not rewrite the containers' paths.
export MSYS_NO_PATHCONV=1

# Another settings file, for drill.sh.
export APP_ENV_FILE=${APP_ENV_FILE:-.env}

say() { printf '\n==> %s\n' "$*"; }
fail() {
    printf '\nERREUR : %s\n' "$*" >&2
    exit 1
}

compose() { docker compose --env-file "$APP_ENV_FILE" -f compose.yaml "$@"; }
artisan() { compose exec -T app php artisan "$@"; }

# A setting of the .env, without its quotes.
setting() {
    local value
    value=$(sed -n "s/^$1=//p" "$APP_ENV_FILE" | tail -n 1 | tr -d '\r')
    case $value in
        \'*\') value=${value#\'} value=${value%\'} ;;
        \"*\") value=${value#\"} value=${value%\"} ;;
    esac
    printf '%s' "$value"
}

# Replaces a setting (or adds it). The value goes through the environment: it can hold any character.
set_setting() {
    local copy
    copy=$(mktemp "$APP_ENV_FILE.XXXXXX")
    KEY=$1 VALUE=$2 awk '
        index($0, ENVIRON["KEY"] "=") == 1 { if (!done) print ENVIRON["KEY"] "=" ENVIRON["VALUE"]; done = 1; next }
        { print }
        END { if (!done) print ENVIRON["KEY"] "=" ENVIRON["VALUE"] }' "$APP_ENV_FILE" >"$copy"
    mv "$copy" "$APP_ENV_FILE"
}

need_tools() {
    docker compose version >/dev/null 2>&1 || fail "Docker et son module Compose sont nécessaires (voir le guide)."
    docker info >/dev/null 2>&1 || fail "Docker ne répond pas : démarrez-le, ou lancez ce script avec un compte qui y a accès."
    command -v openssl >/dev/null || fail "openssl est nécessaire."
}

need_installed() {
    [ -f "$APP_ENV_FILE" ] || fail "Pas de fichier $APP_ENV_FILE : lancez d'abord install.sh."
    [ -n "$(setting APP_KEY)" ] || fail "APP_KEY est vide dans $APP_ENV_FILE."
}

# Commands that need no input get none (</dev/null): install.sh may be reading a password from it.
# How many accounts the database holds; 0 when it has no tables yet.
count_accounts() {
    compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -N -u tadbir tadbir -e "SELECT COUNT(*) FROM users" 2>/dev/null' </dev/null | tr -d '\r' || echo 0
}
