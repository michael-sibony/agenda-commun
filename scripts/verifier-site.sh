#!/usr/bin/env bash
# Contrôle de bon fonctionnement après installation ou déploiement : les pages
# principales répondent avec le bon code HTTP et le contenu attendu.
#
# Usage : scripts/verifier-site.sh http://127.0.0.1:8888
set -uo pipefail

base=${1:?Usage : scripts/verifier-site.sh <url_du_site>}
base=${base%/}
echecs=0

# verifier <chemin> <code HTTP attendu> [texte attendu] [texte interdit]
verifier() {
  local chemin=$1 attendu=$2 present=${3:-} absent=${4:-}
  local corps statut
  corps=$(mktemp)
  statut=$(curl -sS -o "$corps" -w '%{http_code}' "$base$chemin")
  if [ "$statut" != "$attendu" ]; then
    echo "ÉCHEC  $chemin : HTTP $statut au lieu de $attendu"
    echecs=$((echecs + 1))
  elif [ -n "$present" ] && ! grep -qF -- "$present" "$corps"; then
    echo "ÉCHEC  $chemin : « $present » introuvable"
    echecs=$((echecs + 1))
  elif [ -n "$absent" ] && grep -qF -- "$absent" "$corps"; then
    echo "ÉCHEC  $chemin : « $absent » ne devrait pas apparaître"
    echecs=$((echecs + 1))
  else
    echo "OK     $chemin ($statut)"
  fi
  rm -f "$corps"
}

# Pages publiques.
verifier "/" 200 "Proposer un événement"
verifier "/" 200 "Prochains événements"
verifier "/agenda" 200 "Répétition ouverte de la chorale"
verifier "/agenda?mots=chorale" 200 "Concert de la chorale"
verifier "/agenda?mots=dernier" 200 "" "Atelier vélo du mois dernier"
verifier "/evenements/concert-de-la-chorale" 200 "Infos pratiques"
verifier "/evenements/concert-de-la-chorale" 200 "Salle des fêtes des Tilleuls"
verifier "/associations" 200 "Randonneurs du Val de l"
verifier "/associations/repair-cafe-du-val" 200 "Repair Café : réparons ensemble"
verifier "/lieux/salle-des-fetes-des-tilleuls" 200 "Voir sur OpenStreetMap"
verifier "/contribuer" 200 "Comment proposer un événement"
verifier "/accessibilite" 200 "partiellement conforme"
verifier "/contact" 200
verifier "/user/login" 200

# Droits : le contenu en relecture et l'administration restent fermés.
verifier "/evenements/collecte-de-vetements-chauds" 403
verifier "/node/add/evenement" 403
verifier "/admin/content" 403
verifier "/cette-page-n-existe-pas" 404

if [ "$echecs" -gt 0 ]; then
  echo "$echecs contrôle(s) en échec."
  exit 1
fi
echo "Tous les contrôles sont passés."
