#!/usr/bin/env bash
# The restore drill (also run by GitHub: .github/workflows/on-premise.yml): installs a
# throwaway copy beside anything else, fills it in, backs it up, destroys
# it, restores it and compares. Never touches the real .env or its data.
export APP_ENV_FILE=.env.drill COMPOSE_PROJECT_NAME=tadbir-rh-drill
PORT=${DRILL_PORT:-18088}
. "$(dirname "$0")/lib.sh"
need_tools
base=http://localhost:$PORT

clean() {
    compose down -v --remove-orphans >/dev/null 2>&1 || true
    rm -rf backups/drill "$APP_ENV_FILE" .drill.phrase
    rmdir backups 2>/dev/null || true
}
finish() {
    local code=$?
    if [ $code -ne 0 ]; then
        echo "--- Journaux ---" >&2
        compose logs --tail 40 >&2 || true
    fi
    clean
    [ $code -eq 0 ] || echo "EXERCICE ÉCHOUÉ" >&2
}
clean 2>/dev/null
trap finish EXIT

expect() { [ "$2" = "$3" ] || fail "$1 : « $3 » au lieu de « $2 »"; echo "ok  $1"; }
# Windows' own curl needs /dev/null translated, unlike the containers' paths (lib.sh).
curl() { env -u MSYS_NO_PATHCONV curl "$@"; }
status() { curl -s -o /dev/null -w '%{http_code}' "$base$1"; }
# Runs PHP in the company, and returns what it echoes.
php_app() { artisan tinker --execute "app(App\\Support\\CurrentCompany::class)->run(1, function () { $1 });" | tr -d '\r'; }
# Must fail, and for this reason.
refused() {
    local label=$1 reason=$2 output
    shift 2
    if output=$("$@" 2>&1); then fail "$label : accepté"; fi
    [[ $output == *"$reason"* ]] || fail "$label : refusé pour une autre raison : $output"
    echo "ok  $label"
}

say "Installation"
APP_ENV_FILE=$APP_ENV_FILE ./install.sh >/dev/null
set_setting APP_URL "$base"
set_setting WEB_MODE http
set_setting HTTP_BIND "127.0.0.1:$PORT"
set_setting HTTPS_BIND 127.0.0.1:0
set_setting SESSION_SECURE_COOKIE false
set_setting MAIL_MAILER log
set_setting COMPOSE_PROJECT_NAME "$COMPOSE_PROJECT_NAME"
set_setting BACKUP_DIR ./backups/drill
set_setting BACKUP_PASSPHRASE_FILE ./.drill.phrase
echo 'une phrase $ecrète # de test' >.drill.phrase
printf 'un-long-mot-de-passe\n' | ./install.sh --company 'Coopérative Drill' --name 'Samira Drill' --email samira@drill.test --password-stdin

say "Contrôle de l'installation"
expect "/ mène à la connexion" "302 $base/login" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$base/")"
expect "page de connexion" 200 "$(status /login)"
expect "pas d'inscription" 404 "$(status /creer-mon-espace)"
expect "pas d'administration de la plateforme" 404 "$(status /plateforme/login)"
expect ".env non servi" 404 "$(status /.env)"
asset=$(curl -s "$base/login" | grep -oE '/build/assets/[^"]+\.js' | head -n 1)
expect "interface servie" 200 "$(status "$asset")"
expect "autre nom de serveur refusé" 421 "$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: autre.test' "$base/login")"
expect "application sans droits root" www-data "$(compose exec -T app whoami | tr -d '\r')"
expect "planificateur" running "$(compose ps --format '{{.State}}' scheduler)"
expect "base inaccessible de l'extérieur" 'map[]' "$(docker inspect -f '{{.HostConfig.PortBindings}}' "$(compose ps -q db)")"
expect "PDF" '%PDF' "$(php_app "echo substr(Barryvdh\\DomPDF\\Facade\\Pdf::loadHTML('<p>é</p>')->output(), 0, 4);")"

say "Un employé, son RIB, un document, le journal des accès"
rib=230780123456789012345623
php_app "
    \$admin = App\\Models\\User::sole();
    \$user = App\\Models\\User::factory()->create(['name' => 'Karim Drill', 'email' => 'karim@drill.test']);
    \$user->profile()->create(['rib' => '$rib']);
    Illuminate\\Support\\Facades\\Storage::disk('uploads')->put('companies/1/documents/drill.txt', 'contenu é');
    App\\Models\\PersonalDataAccess::record(\$admin, \$user, 'update_profile', 'Exercice');
    App\\Models\\PersonalDataAccess::record(\$admin, \$user, 'view_file');
"
snapshot() {
    php_app "
        \$user = App\\Models\\User::firstWhere('email', 'karim@drill.test');
        \$log = App\\Models\\PersonalDataAccess::orderBy('number')->pluck('hash');
        echo json_encode([App\\Models\\User::count(), \$user->name, \$user->profile->rib, Illuminate\\Support\\Facades\\Storage::disk('uploads')->get('companies/1/documents/drill.txt'),
            count(\$log), md5(\$log->implode('')), App\\Models\\Company::find(1)->name], JSON_UNESCAPED_UNICODE);
    "
}
before=$(snapshot)
echo "    $before"
[[ $before == *"$rib"* ]] || fail "le RIB n'a pas été enregistré"

say "Sauvegarde"
archive=$(./backup.sh | tee >(cat >&2) | tail -n 1)
expect "archive chiffrée" Salted__ "$(head -c 8 "$archive")"

say "Archives refusées, sans rien toucher"
echo mauvaise >"$archive.phrase"
refused "mauvaise phrase secrète" "Phrase secrète incorrecte" ./restore.sh "$PWD/$archive" --yes --phrase "$PWD/$archive.phrase"
head -c $(($(wc -c <"$archive") / 2)) "$archive" >backups/drill/abimee.tar.gz.enc
refused "archive abîmée" "archive abîmée" ./restore.sh "$PWD/backups/drill/abimee.tar.gz.enc" --yes
expect "données intactes" "$before" "$(snapshot)"

say "Destruction : conteneurs, données et réglages"
compose down -v
rm "$APP_ENV_FILE"

say "Restauration sur un serveur vide"
./restore.sh "$PWD/$archive" --yes --phrase "$PWD/.drill.phrase"
expect "données identiques" "$before" "$(snapshot)"
expect "page de connexion" 200 "$(status /login)"

say "Restauration par-dessus une installation modifiée"
php_app "App\\Models\\User::firstWhere('email', 'karim@drill.test')->forceFill(['name' => 'Modifié'])->save();"
count=$(find backups/drill -name 'tadbir-rh-*' ! -name '*.phrase' | wc -l)
sleep 1
./restore.sh "$PWD/$archive" --yes --sans-construction
expect "données identiques" "$before" "$(snapshot)"
expect "état précédent sauvegardé" $((count + 1)) "$(find backups/drill -name 'tadbir-rh-*' ! -name '*.phrase' | wc -l)"

say "Mise à jour (même version)"
./update.sh --sans-git
expect "données identiques" "$before" "$(snapshot)"
expect "page de connexion" 200 "$(status /login)"

say "EXERCICE RÉUSSI"
