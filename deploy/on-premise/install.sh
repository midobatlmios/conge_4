#!/usr/bin/env bash
# Installs the app on this server. First run: writes .env with new keys, to be
# filled in. Second run: builds, starts, creates the tables and the first account.
# Options are passed to "php artisan app:install" (--company, --name, --email, --password-stdin).
. "$(dirname "$0")/lib.sh"
need_tools

if [ ! -f "$APP_ENV_FILE" ]; then
    cp .env.example "$APP_ENV_FILE"
    set_setting APP_KEY "base64:$(openssl rand -base64 32)"
    set_setting DB_PASSWORD "$(openssl rand -hex 24)"
    say "Le fichier $PWD/$APP_ENV_FILE est créé, avec de nouvelles clés."
    echo "Remplissez-y APP_URL, WEB_MODE et les réglages MAIL_*, puis relancez install.sh."
    exit 0
fi
need_installed

url=$(setting APP_URL)
[[ $url =~ ^https?://([A-Za-z0-9.-]+)(:[0-9]+)?/?$ ]] || fail "APP_URL n'est pas une adresse complète, comme https://rh.exemple.ma"
host=${BASH_REMATCH[1]}
[ "$host" != rh.exemple.ma ] || fail "APP_URL est encore celle de l'exemple : mettez la vôtre dans $APP_ENV_FILE."
set_setting SERVER_NAME "$host"

case $(setting WEB_MODE) in
    https) [ -f certs/fullchain.pem ] && [ -f certs/privkey.pem ] || fail "Déposez le certificat dans certs/ : fullchain.pem et privkey.pem (ou choisissez WEB_MODE=http derrière votre proxy)." ;;
    http) ;;
    *) fail "WEB_MODE doit être https ou http." ;;
esac

say "Construction de l'application (quelques minutes la première fois)"
compose build

say "Démarrage de la base de données"
compose up -d --wait db

say "Création des tables"
compose run --rm -T app php artisan migrate --force </dev/null

say "Démarrage de l'application"
compose up -d --wait

if [ "$(count_accounts)" = 0 ]; then
    say "Premier compte administrateur"
    if [ $# -gt 0 ]; then
        artisan app:install "$@"
    else
        compose exec app php artisan app:install
    fi
fi

say "Installation terminée : $url"
echo "Prochaine étape : programmez backup.sh chaque nuit, et essayez une restauration (voir le guide)."
