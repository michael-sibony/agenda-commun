# Sauvegarde et restauration

## Ce qui est sauvegardé

| Élément | Où | Comment |
| --- | --- | --- |
| Base de données | MariaDB | `drush sql:dump --gzip` ; les données des tables de cache, de sessions et du journal sont exclues (leur structure est gardée). |
| Fichiers publics | `web/sites/default/files` | archive `tar.gz`, sans les agrégats CSS/JS, styles d'image et modèles Twig compilés (régénérés par Drupal). |
| Fichiers privés | `private/` | archive `tar.gz` (contient aussi le sel de hachage généré). |
| Code et configuration | dépôt Git, image Docker | pas de sauvegarde à faire : tout est reconstruit depuis le dépôt et le registre. |

Chaque sauvegarde est un dossier horodaté (UTC) contenant `base.sql.gz`,
`fichiers-publics.tar.gz`, `fichiers-prives.tar.gz` et `SHA256SUMS`. Les
fichiers sont créés avec les droits `600` (umask 077).

## Sauvegarder

```bash
# Sur un serveur classique, depuis la racine du projet.
scripts/sauvegarde.sh /var/backups/agenda-commun

# Avec Docker Compose (dossier ./sauvegardes monté dans le conteneur).
docker compose exec -u www-data app scripts/sauvegarde.sh /opt/drupal/sauvegardes
```

Variables utiles : `RETENTION_JOURS` (14 par défaut : les dossiers plus
anciens sont supprimés), `DRUSH`, `FICHIERS_PUBLICS`, `FICHIERS_PRIVES`.

### Planification conseillée

```cron
# Sauvegarde quotidienne à 2 h 15, cron Drupal toutes les 15 minutes.
15 2 * * *   cd /srv/agenda-commun && scripts/sauvegarde.sh /var/backups/agenda-commun >> /var/log/agenda-sauvegarde.log 2>&1
*/15 * * * * cd /srv/agenda-commun && vendor/bin/drush cron --quiet
```

Règle 3-2-1 : copier ensuite le dossier du jour hors du serveur (stockage
objet chiffré, autre site), par exemple avec `rclone` ou `restic`. Les
sauvegardes contiennent des données personnelles (comptes des contributeurs) :
elles sont chiffrées hors du serveur et leur durée de conservation est inscrite
au registre des traitements.

## Restaurer

```bash
scripts/restauration.sh /var/backups/agenda-commun/20261210T021500Z --confirmer
```

Le script vérifie d'abord les empreintes SHA-256, met le site en maintenance,
remplace la base (`sql:drop` puis import), remplace les fichiers publics et
privés, vide les caches et sort de la maintenance. Sans `--confirmer`, il
s'arrête sans rien modifier.

Après une restauration :

```bash
drush config:status          # doit être vide si le code déployé correspond
drush search-api:index       # si l'index doit être reconstruit
scripts/verifier-site.sh https://agenda.exemple.fr
```

Si la sauvegarde vient d'une version plus ancienne du code, lancer ensuite
`drush deploy` pour appliquer les mises à jour de base et la configuration.

## Tester les sauvegardes

Une sauvegarde qui n'a jamais été restaurée n'est pas une sauvegarde. La CI le
vérifie à chaque poussée : après l'installation et l'import du contenu
d'exemple, elle sauvegarde le site, supprime un contenu, restaure, et contrôle
que le contenu est revenu et que les pages répondent.

En production, restaurer une fois par trimestre la sauvegarde de la veille sur
l'environnement de préproduction, chronométrer l'opération et noter la durée
(objectif de temps de reprise) dans le cahier d'exploitation.
