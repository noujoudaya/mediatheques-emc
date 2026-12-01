# Image PHP de l'application : PHP-FPM 8.3 + extensions requises par Symfony/Doctrine.
FROM php:8.3-fpm-bookworm

# Installateur d'extensions PHP (gère les dépendances système de chaque extension).
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
# Composer, copié depuis l'image officielle.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pdo_mysql intl zip opcache

COPY conf.d/app.ini /usr/local/etc/php/conf.d/zz-app.ini

# On aligne l'UID/GID de www-data sur l'utilisateur de l'hôte : les fichiers créés
# dans le conteneur (migrations, entités générées...) appartiennent au développeur.
ARG UID=1000
ARG GID=1000
RUN groupmod -o -g "${GID}" www-data && usermod -o -u "${UID}" -g "${GID}" www-data

COPY --chmod=755 docker-entrypoint.sh /usr/local/bin/docker-entrypoint

ENV COMPOSER_HOME=/tmp/composer
WORKDIR /var/www/html
USER www-data

EXPOSE 9000
ENTRYPOINT ["docker-entrypoint"]
CMD ["php-fpm"]
