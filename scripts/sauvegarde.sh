#!/usr/bin/env bash
# Sauvegarde complète d'Agenda Commun : base de données, fichiers publics et
# fichiers privés, avec un fichier d'empreintes SHA-256 pour vérifier
# l'intégrité avant toute restauration.
#
# Usage : scripts/sauvegarde.sh [dossier]          (défaut : ./sauvegardes)
#
# Variables :
#   DRUSH            commande Drush (défaut : vendor/bin/drush)
#   RETENTION_JOURS  durée de conservation des sauvegardes (défaut : 14)
#   FICHIERS_PUBLICS dossier des fichiers publics (défaut : web/sites/default/files)
#   FICHIERS_PRIVES  dossier des fichiers privés (défaut : private)
#
# Dans le conteneur : docker compose exec -u www-data app scripts/sauvegarde.sh
set -euo pipefail

cd "$(dirname "$0")/.."
DRUSH=${DRUSH:-vendor/bin/drush}
DESTINATION=${1:-sauvegardes}
RETENTION_JOURS=${RETENTION_JOURS:-14}
FICHIERS_PUBLICS=${FICHIERS_PUBLICS:-web/sites/default/files}
FICHIERS_PRIVES=${FICHIERS_PRIVES:-private}

umask 077
horodatage=$(date -u +%Y%m%dT%H%M%SZ)
mkdir -p "$DESTINATION/$horodatage"
dossier=$(cd "$DESTINATION/$horodatage" && pwd)

echo "Base de données..."
# Le contenu des caches, des sessions et du journal n'est pas sauvegardé.
$DRUSH sql:dump --gzip --structure-tables-list='cache,cache_*,sessions,watchdog' --result-file="$dossier/base.sql"

echo "Fichiers publics..."
# Les agrégats CSS/JS, les styles d'image et les modèles Twig compilés sont
# régénérés par Drupal : inutile de les sauvegarder.
tar -czf "$dossier/fichiers-publics.tar.gz" -C "$FICHIERS_PUBLICS" \
  --exclude=./css --exclude=./js --exclude=./php --exclude=./styles .

if [ -d "$FICHIERS_PRIVES" ]; then
  echo "Fichiers privés..."
  tar -czf "$dossier/fichiers-prives.tar.gz" -C "$FICHIERS_PRIVES" .
fi

(cd "$dossier" && sha256sum -- *.gz > SHA256SUMS)

echo "Suppression des sauvegardes de plus de $RETENTION_JOURS jours..."
find "$DESTINATION" -mindepth 1 -maxdepth 1 -type d -name '20*Z' -mtime +"$RETENTION_JOURS" -exec rm -rf -- {} +

echo "Sauvegarde terminée : $dossier"
