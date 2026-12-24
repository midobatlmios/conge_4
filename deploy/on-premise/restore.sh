#!/usr/bin/env bash
# Puts a backup back: on a new server, or over this installation (which is
# saved first). usage: restore.sh ARCHIVE [--yes] [--sans-sauvegarde] [--sans-construction] [--phrase FICHIER]
. "$(dirname "$0")/lib.sh"

archive='' yes='' skip_backup='' skip_build='' phrase=''
while [ $# -gt 0 ]; do
    case $1 in
        --yes) yes=1 ;;
        --sans-sauvegarde) skip_backup=1 ;;
        --sans-construction) skip_build=1 ;;
        --phrase) phrase=${2:?--phrase FICHIER} && shift ;;
        -*) fail "Option inconnue : $1" ;;
        *) archive=$1 ;;
    esac
    shift
done
[ -n "$archive" ] || fail "Usage : ./restore.sh ARCHIVE [--yes] [--sans-sauvegarde] [--sans-construction] [--phrase FICHIER]"
# Paths are the caller's, not this folder's.
from_caller() { case $1 in /* | [A-Za-z]:*) printf '%s' "$1" ;; *) printf '%s/%s' "$CALLED_FROM" "$1" ;; esac; }
archive=$(from_caller "$archive")
[ -f "$archive" ] || fail "Archive introuvable : $archive"
need_tools

work=$(mktemp -d ./.restauration.XXXXXX)
stopped=''
# On exit, not on ERR: "set -e" inside a function of lib.sh would skip an ERR trap.
finish() {
    local code=$?
    rm -rf "$work"
    [ $code -eq 0 ] || [ -z "$stopped" ] || echo "La restauration ne s'est pas terminée et l'application est arrêtée. Corrigez la cause ci-dessus, puis relancez restore.sh avec --sans-sauvegarde." >&2
}
trap finish EXIT

# --- Check everything before touching anything ---
say "Vérification de l'archive"
case $archive in
    *.enc)
        if [ -n "$phrase" ]; then
            phrase=$(from_caller "$phrase")
        elif [ -f "$APP_ENV_FILE" ]; then
            phrase=$(setting BACKUP_PASSPHRASE_FILE)
        fi
        if [ -n "$phrase" ]; then
            PASSPHRASE=$(head -n 1 "$phrase")
        else
            read -rsp "Phrase secrète de la sauvegarde : " PASSPHRASE
            echo
        fi
        export PASSPHRASE
        openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -pass env:PASSPHRASE <"$archive" >"$work/archive" 2>/dev/null || fail "Phrase secrète incorrecte, ou archive abîmée. Rien n'a été modifié."
        unset PASSPHRASE
        ;;
    *) cp "$archive" "$work/archive" ;;
esac
tar -C "$work" -xzf "$work/archive" base.sql documents.tar reglages.env infos.txt SHA256SUMS 2>/dev/null || fail "Phrase secrète incorrecte, ou archive abîmée. Rien n'a été modifié."
rm "$work/archive"
(cd "$work" && [ "$(wc -l <SHA256SUMS)" -eq 4 ] && sha256sum --quiet -c SHA256SUMS) || fail "L'archive est abîmée : ses empreintes ne correspondent pas. Rien n'a été modifié."
sed 's/^/    /' "$work/infos.txt"

if [ -z "$yes" ]; then
    echo
    echo "Les données actuelles de cette installation seront REMPLACÉES par celles de l'archive."
    read -rp "Tapez RESTAURER pour continuer : " answer
    [ "$answer" = RESTAURER ] || fail "Abandon : rien n'a été modifié."
fi

# --- Settings: the archive's on a new server; here, only the keys that read its data ---
if [ ! -f "$APP_ENV_FILE" ]; then
    cp "$work/reglages.env" "$APP_ENV_FILE"
    say "Réglages repris de la sauvegarde ($APP_ENV_FILE)"
fi
need_installed

say "Préparation"
# Needs the Internet, even when nothing changed.
[ -n "$skip_build" ] || compose build || fail "La construction a échoué ; rien n'a été modifié. Sans Internet, sur un serveur où cette version est déjà installée : ajoutez --sans-construction."
compose up -d --wait db

if [ -z "$skip_backup" ] && [ "$(count_accounts)" != 0 ]; then
    say "Sauvegarde de l'installation actuelle, avant de la remplacer"
    ./backup.sh
fi

for key in APP_KEY APP_PREVIOUS_KEYS; do
    set_setting "$key" "$(APP_ENV_FILE=$work/reglages.env setting "$key")"
done

# --- Replace ---
say "Arrêt de l'application"
stopped=1
compose stop web scheduler app

say "Base de données"
compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u tadbir -e "DROP DATABASE IF EXISTS tadbir; CREATE DATABASE tadbir CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"'
compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u tadbir --default-character-set=utf8mb4 tadbir' <"$work/base.sql"

say "Documents déposés"
compose run --rm --no-deps -T --entrypoint sh app -c 'cd /var/www/html/storage/app && find . -mindepth 1 -delete && tar -xf -' <"$work/documents.tar"

say "Mise à niveau des tables, si l'application est plus récente que la sauvegarde"
compose run --rm -T app php artisan migrate --force </dev/null
# Locks and one-time links of the day of the backup.
compose run --rm -T app php artisan cache:clear </dev/null

say "Démarrage"
compose up -d --wait
stopped=''

say "Contrôle du journal des accès"
artisan audit:verify || fail "Les données sont restaurées, mais le journal des accès est rompu : voyez la page « Journal des accès »."

say "Restauration terminée : $(count_accounts) compte(s). Adresse : $(setting APP_URL)"
