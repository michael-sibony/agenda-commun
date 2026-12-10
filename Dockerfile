# syntax=docker/dockerfile:1.7
#
# Image d'Agenda Commun : Apache + PHP, code et dépendances figés au build
# (composer install --no-dev). La configuration (config/sync) fait partie de
# l'image ; la base de données et les fichiers vivent dans des volumes.

ARG PHP_VERSION=8.3

FROM composer:2 AS composer

# --- Socle commun : PHP, extensions, Apache -------------------------------
FROM php:${PHP_VERSION}-apache-bookworm AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

# Les mises à jour de sécurité Debian sont appliquées à chaque construction.
RUN set -eux; \
    install-php-extensions apcu gd intl opcache pdo_mysql redis zip; \
    apt-get update; \
    apt-get upgrade -y; \
    apt-get install -y --no-install-recommends mariadb-client; \
    rm -rf /var/lib/apt/lists/*; \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    a2enmod rewrite headers expires; \
    chown www-data:www-data /var/www

COPY docker/php/drupal.ini "$PHP_INI_DIR/conf.d/zz-drupal.ini"
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

ENV PATH="/opt/drupal/vendor/bin:${PATH}"
WORKDIR /opt/drupal

# --- Build : dépendances Composer -----------------------------------------
FROM base AS build

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

# Les dépendances d'abord, pour profiter du cache des couches.
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-progress --no-autoloader

COPY . .
# Les tests du cœur et des modules contrib ne servent pas en production (et
# leurs fixtures déclarent de fausses dépendances vulnérables).
RUN composer install --no-dev --prefer-dist --no-progress --optimize-autoloader \
    && rm -rf /root/.composer /root/.cache \
    && find web/core web/modules/contrib web/themes/contrib -depth -type d -name tests -exec rm -rf {} +

# --- Image finale -----------------------------------------------------------
FROM base AS runtime

LABEL org.opencontainers.image.title="Agenda Commun" \
      org.opencontainers.image.description="Agenda et annuaire des associations d'un territoire (Drupal 11)." \
      org.opencontainers.image.licenses="GPL-2.0-or-later" \
      org.opencontainers.image.source="https://github.com/michael-sibony/agenda-commun"

# Le code appartient à root : Apache (www-data) le lit sans pouvoir le modifier.
COPY --from=build /opt/drupal /opt/drupal
COPY docker/entrypoint.sh /usr/local/bin/agenda-commun-entrypoint

RUN set -eux; \
    chmod 0755 /usr/local/bin/agenda-commun-entrypoint; \
    mkdir -p /opt/drupal/web/sites/default/files /opt/drupal/private /opt/drupal/sauvegardes; \
    chown www-data:www-data /opt/drupal/web/sites/default/files /opt/drupal/private /opt/drupal/sauvegardes

VOLUME ["/opt/drupal/web/sites/default/files", "/opt/drupal/private"]
EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=120s --retries=3 \
  CMD curl -fsS -o /dev/null http://127.0.0.1/robots.txt || exit 1

ENTRYPOINT ["agenda-commun-entrypoint"]
CMD ["apache2-foreground"]
