#!/usr/bin/env bash
# One dated archive with everything needed to start again elsewhere: database,
# uploaded files and .env (APP_KEY included: without it CIN, RIB and salaries
# can't be read). The app keeps running. Prints the archive's path last.
. "$(dirname "$0")/lib.sh"
need_tools
need_installed

dir=$(setting BACKUP_DIR)
dir=${dir:-./backups}
keep=$(setting BACKUP_KEEP_DAYS)
keep=${keep:-30}
[[ $keep =~ ^[0-9]+$ ]] || fail "BACKUP_KEEP_DAYS doit être un nombre de jours."
passphrase_file=$(setting BACKUP_PASSPHRASE_FILE)
[ -z "$passphrase_file" ] || [ -s "$passphrase_file" ] || fail "La phrase secrète est introuvable ou vide : $passphrase_file"

mkdir -p "$dir"
work=$(mktemp -d "$dir/.en-cours.XXXXXX")
trap 'rm -rf "$work"' EXIT

say "Base de données"
compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump -u tadbir --single-transaction --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 tadbir' >"$work/base.sql"
tail -n 1 "$work/base.sql" | grep -q '^-- Dump completed' || fail "La copie de la base est incomplète : rien n'est gardé."

# After the database: a file it names is then always in the archive.
say "Documents déposés"
compose run --rm --no-deps -T --entrypoint tar app -C /var/www/html/storage/app -cf - . >"$work/documents.tar"

cp "$APP_ENV_FILE" "$work/reglages.env"
{
    echo "date=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    echo "version=$(git rev-parse --short HEAD 2>/dev/null || echo inconnue)"
    echo "comptes=$(count_accounts)"
} >"$work/infos.txt"
(cd "$work" && sha256sum base.sql documents.tar reglages.env infos.txt >SHA256SUMS)

name=tadbir-rh-$(date +%Y%m%d-%H%M%S).tar.gz
say "Archive"
tar -C "$work" -czf "$work/archive" base.sql documents.tar reglages.env infos.txt SHA256SUMS
if [ -n "$passphrase_file" ]; then
    name=$name.enc
    PASSPHRASE=$(head -n 1 "$passphrase_file") openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -pass env:PASSPHRASE <"$work/archive" >"$work/chiffree"
    mv "$work/chiffree" "$work/archive"
fi
# Complete or absent, never half-written under its final name.
mv "$work/archive" "$dir/$name"

# Only our own archives, and only once a new one is there.
find "$dir" -maxdepth 1 -type f \( -name 'tadbir-rh-*.tar.gz' -o -name 'tadbir-rh-*.tar.gz.enc' \) -mtime "+$keep" -delete

say "Sauvegarde terminée ($(du -h "$dir/$name" | cut -f1))"
[ -n "$passphrase_file" ] || echo "Elle contient des données personnelles et leur clé, non chiffrées : gardez-la en lieu sûr."
echo "$dir/$name"
