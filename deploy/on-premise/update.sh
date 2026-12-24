#!/usr/bin/env bash
# Installs a new version: backup, new code, new image, tables, restart.
# With a git copy the code is fetched here; otherwise replace the files first
# and pass --sans-git.
. "$(dirname "$0")/lib.sh"

before='' archive='' stopped=''

# On exit, not on ERR: "set -e" inside a function of lib.sh would skip an ERR trap.
finish() {
    local code=$?
    [ $code -ne 0 ] && [ -n "$archive" ] || return 0
    echo >&2
    if [ -z "$stopped" ]; then
        echo "La mise à jour a échoué. L'ancienne version tourne toujours, rien n'a changé dans les données." >&2
        return 0
    fi
    echo "La mise à jour a échoué et l'application est arrêtée. Pour revenir en arrière :" >&2
    if [ -n "$before" ]; then echo "  git checkout $before" >&2; fi
    echo "  ./restore.sh $archive --sans-sauvegarde" >&2
}

# In a function: read whole before running, since git pull can replace this file.
main() {
    need_tools
    need_installed
    before=$(git rev-parse --short HEAD 2>/dev/null || true)
    trap finish EXIT

    say "Sauvegarde avant la mise à jour"
    archive=$(./backup.sh | tee >(cat >&2) | tail -n 1)

    if [ -n "$before" ] && [ "${1:-}" != --sans-git ]; then
        say "Nouvelle version"
        git pull --ff-only
    fi

    # While the old version still answers.
    say "Construction"
    compose build

    say "Mise à niveau (l'application est arrêtée quelques instants)"
    stopped=1
    compose stop web scheduler app
    compose run --rm -T app php artisan migrate --force </dev/null
    compose up -d --wait

    say "Mise à jour terminée${before:+ : $before → $(git rev-parse --short HEAD)}"
    exit 0
}

main "$@"
