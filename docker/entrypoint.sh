#!/bin/sh
# Point d'entrée de l'image Agenda Commun.
#
# 1. Prépare les volumes (fichiers publics, privés, sauvegardes) et le sel de
#    hachage.
# 2. Si DRUPAL_AUTO_INSTALL=1 et que le site n'est pas installé : installation
#    depuis config/sync, traductions françaises, puis contenu d'exemple si
#    DRUPAL_IMPORT_EXEMPLES=1.
# 3. Si DRUPAL_AUTO_DEPLOY=1 et que le site est installé : drush deploy
#    (mises à jour de base, import de configuration, vidage des caches).
# 4. Lance la commande demandée (Apache par défaut).
set -eu

DRUPAL_DIR=/opt/drupal
FILES_DIR="$DRUPAL_DIR/web/sites/default/files"
PRIVATE_DIR="${DRUPAL_PRIVATE_PATH:-$DRUPAL_DIR/private}"
BACKUP_DIR="$DRUPAL_DIR/sauvegardes"

# Drush tourne sous l'utilisateur d'Apache : les fichiers qu'il crée restent
# modifiables par le site.
drush() {
  if [ "$(id -u)" = "0" ]; then
    runuser -u www-data -- env HOME=/var/www "$DRUPAL_DIR/vendor/bin/drush" --root="$DRUPAL_DIR/web" "$@"
  else
    "$DRUPAL_DIR/vendor/bin/drush" --root="$DRUPAL_DIR/web" "$@"
  fi
}

prepare_volumes() {
  mkdir -p "$FILES_DIR/translations" "$PRIVATE_DIR" "$BACKUP_DIR"
  if [ "$(id -u)" = "0" ]; then
    chown www-data:www-data "$FILES_DIR" "$FILES_DIR/translations" "$PRIVATE_DIR" "$BACKUP_DIR"
  fi
  if [ -z "${DRUPAL_HASH_SALT:-}" ] && [ ! -s "$PRIVATE_DIR/.hash_salt" ]; then
    echo "Génération du sel de hachage dans $PRIVATE_DIR/.hash_salt"
    head -c 48 /dev/urandom | base64 | tr -d '\n=+/' > "$PRIVATE_DIR/.hash_salt"
    chmod 0440 "$PRIVATE_DIR/.hash_salt"
    if [ "$(id -u)" = "0" ]; then
      chown root:www-data "$PRIVATE_DIR/.hash_salt"
    fi
  fi
}

wait_for_database() {
  attempts=0
  until drush sql:query "SELECT 1" > /dev/null 2>&1; do
    attempts=$((attempts + 1))
    if [ "$attempts" -ge 60 ]; then
      echo "La base de données ne répond pas." >&2
      exit 1
    fi
    sleep 2
  done
}

is_installed() {
  [ "$(drush status --field=bootstrap 2> /dev/null || true)" = "Successful" ]
}

install_site() {
  echo "Installation du site depuis config/sync..."
  drush site:install --existing-config --yes \
    --account-name=admin \
    --account-mail="${DRUPAL_ADMIN_MAIL:-admin@agenda-commun.example}" \
    --account-pass="$(head -c 24 /dev/urandom | base64 | tr -d '\n=+/')"
  echo "Traductions françaises..."
  drush locale:check || true
  drush locale:update || echo "Traductions distantes indisponibles : relancer plus tard drush locale:update."
  if [ "${DRUPAL_IMPORT_EXEMPLES:-0}" = "1" ]; then
    echo "Import du contenu d'exemple..."
    drush migrate:import --tag=agenda_commun
    drush search-api:index
  fi
  drush cache:rebuild
  echo "Site installé. Lien de connexion administrateur : drush user:login"
}

prepare_volumes

if [ "${DRUPAL_AUTO_INSTALL:-0}" = "1" ] || [ "${DRUPAL_AUTO_DEPLOY:-0}" = "1" ]; then
  wait_for_database
  if ! is_installed; then
    if [ "${DRUPAL_AUTO_INSTALL:-0}" = "1" ]; then
      install_site
    fi
  elif [ "${DRUPAL_AUTO_DEPLOY:-0}" = "1" ]; then
    drush deploy --yes
  fi
fi

exec "$@"
