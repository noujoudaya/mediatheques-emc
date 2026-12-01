#!/bin/sh
set -e
# Sur une machine neuve, vendor/ n'existe pas encore (il n'est pas versionné) :
# on installe les dépendances avant de démarrer PHP-FPM.
if [ ! -f vendor/autoload.php ]; then
    composer install --prefer-dist --no-interaction --no-progress
fi
exec "$@"
