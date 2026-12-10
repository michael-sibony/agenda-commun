# Agenda Commun

[![CI](https://github.com/michael-sibony/agenda-commun/actions/workflows/ci.yml/badge.svg)](https://github.com/michael-sibony/agenda-commun/actions/workflows/ci.yml)
[![Drupal 11](https://img.shields.io/badge/Drupal-11.4-0678BE?logo=drupal&logoColor=white)](composer.json)
[![PHP](https://img.shields.io/badge/PHP-8.3%20%7C%208.4-777BB4?logo=php&logoColor=white)](composer.json)
[![Image Docker](https://img.shields.io/badge/image-ghcr.io-2496ED?logo=docker&logoColor=white)](https://github.com/michael-sibony/agenda-commun/pkgs/container/agenda-commun)
[![Licence GPL-2.0-or-later](https://img.shields.io/badge/licence-GPL--2.0--or--later-blue)](LICENSE)

Agenda et annuaire des associations d'un territoire, construit avec Drupal 11.
Les habitants trouvent une activité, une sortie ou une association près de
chez eux ; les associations publient elles-mêmes leurs fiches et leurs
événements, relus par un modérateur avant la mise en ligne.

Le territoire (le « Val de l'Orme »), ses communes, ses associations et ses
événements sont fictifs.

![Page d'accueil sur ordinateur](docs/captures/accueil-ordinateur.png)

## Ce que fait le site

- **Agenda** (`/agenda`) : événements à venir, recherche plein texte et
  facettes par thématique, public, commune et tarif (Search API sur la base de
  données, Facets).
- **Annuaire** (`/associations`) : fiches des associations, filtrables par
  nom, thématique et commune ; chaque fiche liste les prochains rendez-vous de
  l'association.
- **Lieux géolocalisés** : adresse, accessibilité PMR, coordonnées GPS
  (Geofield) et lien vers OpenStreetMap.
- **Contribution et modération** : les contributeurs associatifs créent
  brouillons et demandes de publication, les modérateurs relisent, publient,
  renvoient ou archivent (workflow brouillon → en relecture → publié).
- **Contrôle des doublons** : un événement déjà publié le même jour au même
  lieu est refusé, avec un lien vers l'existant ; `drush agenda-commun:duplicates`
  liste les doublons déjà en base.
- **Événements passés** retirés automatiquement des listes à leur fin, même
  dans les pages en cache.
- **Thème accessible** (RGAA) : liens d'évitement, contrastes vérifiés, focus
  visible, aucun JavaScript ; contrôle pa11y en CI.
- **Contenu d'exemple** importé par la Migrate API depuis des CSV, avec des
  dates relatives au jour de l'import.

| Agenda et facettes | Fiche d'un événement | Accueil sur téléphone |
| --- | --- | --- |
| ![Agenda : recherche et facettes](docs/captures/agenda-ordinateur.png) | ![Fiche d'un événement](docs/captures/evenement-ordinateur.png) | ![Accueil sur téléphone](docs/captures/accueil-telephone.png) |

Captures produites par la CI sur le site installé depuis `config/sync`.

## Démarrage rapide

Prérequis : Docker avec Docker Compose.

```bash
git clone https://github.com/michael-sibony/agenda-commun.git
cd agenda-commun
cp .env.example .env          # choisir un mot de passe pour DB_PASSWORD
docker compose up -d          # premier démarrage : installation + contenu d'exemple (2 à 3 min)
```

Le site répond sur <http://localhost:8080>. Lien de connexion administrateur :

```bash
docker compose exec -u www-data app drush user:login --uri=http://localhost:8080
```

Avec le cache Redis : `REDIS_HOST=redis` dans `.env`, puis
`docker compose --profile redis up -d`.

### Sans Docker

PHP 8.3+, Composer et MariaDB 10.6+ :

```bash
composer install
export DB_HOST=127.0.0.1 DB_NAME=drupal DB_USER=drupal DB_PASSWORD=… DRUPAL_HASH_SALT=$(openssl rand -hex 32)
vendor/bin/drush site:install --existing-config --yes
vendor/bin/drush locale:check && vendor/bin/drush locale:update
vendor/bin/drush migrate:import --tag=agenda_commun
vendor/bin/drush search-api:index
vendor/bin/drush runserver
```

## Ce que vérifie la CI

À chaque poussée ([GitHub Actions](.github/workflows/ci.yml), équivalent
[GitLab CI](.gitlab-ci.yml)) :

1. **Qualité** : `composer validate`, `composer audit`, PHPCS (standards
   Drupal et DrupalPractice), PHPStan niveau 6 avec `phpstan-drupal` et les
   règles de dépréciation.
2. **Tests** : PHPUnit, tests unitaires et Kernel, sur PHP 8.3 et 8.4.
3. **Installation réelle** sur MariaDB : `drush site:install --existing-config`,
   vérification que la configuration active est identique à `config/sync`,
   traductions, `drush migrate:import`, indexation, puis contrôle HTTP des
   pages (accueil, agenda, recherche, fiche événement, annuaire, droits
   d'accès : un contenu en relecture renvoie 403), contrôle d'accessibilité
   pa11y (WCAG 2.1 AA), captures d'écran, et cycle sauvegarde → suppression →
   restauration.
4. **Image Docker** : construction, démarrage avec Docker Compose (MariaDB +
   Redis) et mêmes contrôles de pages dans le conteneur, analyse Trivy
   (bloquante sur les vulnérabilités critiques corrigeables, rapport dans
   l'onglet *Security*), publication sur `ghcr.io/michael-sibony/agenda-commun`
   depuis `main`.

## Structure

```text
.
├── config/sync/                     configuration complète du site (source de vérité)
├── docker/                          Apache, PHP, point d'entrée du conteneur
├── docs/                            documentation d'exploitation (français)
├── scripts/                         sauvegarde, restauration, déploiement, contrôle des pages
├── web/
│   ├── modules/custom/
│   │   ├── agenda_commun_core/      bloc, formateur de dates, anti-doublons, cron, Drush, tests
│   │   └── agenda_commun_migrate/   migrations CSV du contenu d'exemple, plugin de date relative
│   ├── themes/custom/
│   │   └── agenda_commun_theme/     thème public accessible (base stable9)
│   └── sites/default/settings.php   réglages lus dans l'environnement
├── Dockerfile, docker-compose.yml, .env.example
├── composer.json, composer.lock
└── phpcs.xml.dist, phpstan.neon.dist, phpunit.xml.dist, .pa11yci.json
```

## Choix techniques

- **Configuration d'abord** : tout le modèle (types de contenu, champs, vues,
  rôles, workflow, index de recherche, facettes, blocs, alias) est dans
  `config/sync`. Le site s'installe à l'identique partout avec
  `drush site:install --existing-config` et la CI refuse toute dérive.
- **Cœur avant contrib** : `content_moderation` pour le workflow,
  `datetime_range` pour les dates, Migrate API pour l'import ; contrib
  seulement là où le cœur ne suffit pas (Pathauto, Metatag, Search API,
  Facets, Geofield, Admin Toolbar, Gin, Redis).
- **Recherche sans service supplémentaire** : `search_api_db` stocke l'index
  dans MariaDB ; passer à Solr ou OpenSearch ne change que le serveur de
  l'index.
- **Code prêt pour Drupal 12** : hooks en classes à attributs (`#[Hook]`),
  plugins à attributs PHP, injection de dépendances, PHPStan avec les règles
  de dépréciation, `upgrade_status` en dépendance de développement.
- **Thème sans JavaScript** basé sur `stable9` plutôt qu'un sous-thème
  d'Olivero, dont le balisage n'est pas garanti entre versions mineures.
- **Image immuable** : code en lecture seule, configuration incluse, données
  dans des volumes ; le même `settings.php` lit tout dans l'environnement,
  aucun secret dans le dépôt.

## Documentation

| Document | Contenu |
| --- | --- |
| [Architecture](docs/architecture.md) | modèle de contenu, modules, recherche, langue |
| [Workflow éditorial](docs/workflow-editorial.md) | états, transitions, rôles, comptes |
| [Mises à jour](docs/mises-a-jour.md) | runbook de mise à jour de sécurité, mineure et majeure (préparation de Drupal 12) |
| [Sauvegarde](docs/sauvegarde.md) | sauvegarde, restauration, tests de restauration |
| [Sécurité](docs/securite.md) | Top 10 OWASP, mises à jour de sécurité, secrets |
| [Accessibilité](docs/accessibilite.md) | RGAA, contrastes, contrôles automatiques et manuels |
| [Exploitation](docs/exploitation.md) | image Docker, variables, mise en production, surveillance |

## Licence

GPL-2.0-or-later, comme Drupal. © 2026 Michael Sibony. Voir [LICENSE](LICENSE).

---

## English summary

**Agenda Commun** is a Drupal 11 site listing the associations of a local area
and their events: full-text search with facets (Search API, database backend),
geolocated venues, contributions by associations with an editorial workflow
(draft → in review → published) and moderators, duplicate event detection,
and an accessible front-end theme (French RGAA / WCAG 2.1 AA). The whole
configuration lives in `config/sync`; sample content is imported with the
Migrate API. The CI really installs the site from configuration on MariaDB,
imports the content, checks pages, accessibility (pa11y) and a backup/restore
cycle, runs PHPCS, PHPStan and PHPUnit, then builds, tests, scans (Trivy) and
publishes the Docker image to GHCR. Run it locally with
`cp .env.example .env && docker compose up -d`. Documentation is in French
under `docs/`. Licensed under GPL-2.0-or-later.
