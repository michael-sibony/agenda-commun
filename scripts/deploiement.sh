#!/usr/bin/env bash
# Met en service une nouvelle version déjà installée par Composer (ou une
# nouvelle image) : sauvegarde, maintenance, mises à jour de base, import de
# la configuration, vidage des caches, contrôle de l'état du site.
#
# Usage : scripts/deploiement.sh
# Voir docs/mises-a-jour.md pour la procédure complète.
set -euo pipefail

cd "$(dirname "$0")/.."
DRUSH=${DRUSH:-vendor/bin/drush}

scripts/sauvegarde.sh "${SAUVEGARDES:-sauvegardes}"

$DRUSH state:set system.maintenance_mode 1 --input-format=integer
# drush deploy = updatedb, cache:rebuild, config:import, cache:rebuild, deploy:hook.
if ! $DRUSH deploy --yes; then
  echo "Échec du déploiement : le site reste en maintenance." >&2
  echo "Restaurer la dernière sauvegarde avec scripts/restauration.sh <dossier> --confirmer." >&2
  exit 1
fi
$DRUSH state:set system.maintenance_mode 0 --input-format=integer

# La configuration active doit être identique à config/sync.
$DRUSH config:status --format=list | (! grep -q .) || {
  echo "Attention : la configuration active diffère de config/sync." >&2
}
$DRUSH core:requirements --severity=2 --format=table || true
echo "Déploiement terminé."
