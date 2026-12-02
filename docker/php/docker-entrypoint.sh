#!/bin/sh
# Démarrage du conteneur. Avec APP_SETUP=1 (service « php » uniquement), l'application est
# préparée avant de lancer PHP-FPM : dépendances, base de données, migrations, données de démo.
# Le fichier /tmp/app-ready sert au healthcheck : le worker et nginx attendent qu'il existe.
set -e

if [ "${APP_SETUP:-0}" = "1" ]; then
    rm -f /tmp/app-ready

    # 1. Dépendances (vendor/ n'est pas versionné : absent sur une machine neuve).
    if [ ! -f vendor/autoload.php ]; then
        echo "[setup] composer install..."
        composer install --prefer-dist --no-interaction --no-progress
    fi

    # 2. Attente de MySQL (le healthcheck de compose le garantit déjà ; double sécurité).
    echo "[setup] attente de la base de données..."
    tries=0
    until php bin/console dbal:run-sql -q "SELECT 1" >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo "[setup] ERREUR : base de données injoignable après 2 minutes." >&2
            exit 1
        fi
        sleep 2
    done

    # 3. Schéma à jour, puis 4. données de démonstration si la base est vide.
    echo "[setup] migrations..."
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    php bin/console app:fixtures:load-if-empty
    php bin/console cache:warmup -q

    touch /tmp/app-ready
    echo "[setup] application prête."
fi

exec "$@"
