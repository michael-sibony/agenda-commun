#!/usr/bin/env bash
# Restaure une sauvegarde produite par scripts/sauvegarde.sh.
#
# Usage : scripts/restauration.sh <dossier_de_sauvegarde> --confirmer
#
# La base actuelle et les fichiers actuels sont REMPLACÉS. Le site passe en
# maintenance pendant l'opération. L'intégrité de la sauvegarde est vérifiée
# (SHA256SUMS) avant toute modification.
set -euo pipefail

cd "$(dirname "$0")/.."
DRUSH=${DRUSH:-vendor/bin/drush}
FICHIERS_PUBLICS=${FICHIERS_PUBLICS:-web/sites/default/files}
FICHIERS_PRIVES=${FICHIERS_PRIVES:-private}

dossier=${1:?Usage : scripts/restauration.sh <dossier_de_sauvegarde> --confirmer}
if [ "${2:-}" != "--confirmer" ]; then
  echo "La restauration remplace la base et les fichiers actuels. Relancer avec --confirmer." >&2
  exit 2
fi

echo "Vérification des empreintes..."
(cd "$dossier" && sha256sum --check --quiet SHA256SUMS)

$DRUSH state:set system.maintenance_mode 1 --input-format=integer || true

echo "Base de données..."
$DRUSH sql:drop --yes
gunzip -c "$dossier/base.sql.gz" | $DRUSH sql:cli

echo "Fichiers publics..."
mkdir -p "$FICHIERS_PUBLICS"
find "$FICHIERS_PUBLICS" -mindepth 1 -delete
tar -xzf "$dossier/fichiers-publics.tar.gz" -C "$FICHIERS_PUBLICS"

if [ -f "$dossier/fichiers-prives.tar.gz" ]; then
  echo "Fichiers privés..."
  mkdir -p "$FICHIERS_PRIVES"
  find "$FICHIERS_PRIVES" -mindepth 1 -delete
  tar -xzf "$dossier/fichiers-prives.tar.gz" -C "$FICHIERS_PRIVES"
fi

$DRUSH cache:rebuild
$DRUSH state:set system.maintenance_mode 0 --input-format=integer
echo "Restauration terminée depuis $dossier"
