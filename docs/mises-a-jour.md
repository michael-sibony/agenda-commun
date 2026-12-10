# Runbook des mises à jour

Trois situations : une **mise à jour de sécurité** (à appliquer sous 48 h, ou
le jour même si l'avis est « critique »), une **mise à jour mineure** (Drupal
11.x → 11.y, modules contrib) et une **mise à jour majeure** (Drupal 11 → 12).
Dans tous les cas : on prépare sur une branche, la CI valide, on déploie avec
une sauvegarde fraîche et un retour arrière prêt.

## Veille

- Avis de sécurité : <https://www.drupal.org/security> (flux RSS, liste de
  diffusion) ; Drupal publie les correctifs de cœur le mercredi.
- Le module `update` du cœur signale les versions dépassées dans
  `/admin/reports/updates` et par courriel.
- `composer audit` tourne dans la CI à chaque poussée : une dépendance touchée
  par un avis connu fait échouer le build.
- Dependabot ouvre chaque semaine les demandes de mise à jour (Composer,
  actions GitHub, image Docker).

## Mise à jour de sécurité ou mineure

### 1. Préparer (poste de développement ou CI)

```bash
git switch -c maj/drupal-11.x.y
composer outdated "drupal/*"                     # état des lieux
composer update "drupal/core-*" --with-all-dependencies
composer update drupal/pathauto                  # un module contrib, si besoin
composer audit
```

Puis, sur une copie locale du site (base restaurée depuis la production si
possible, voir [sauvegarde.md](sauvegarde.md)) :

```bash
drush updatedb --yes          # applique les mises à jour de base
drush config:export --yes     # exporte ce que les mises à jour ont changé
git diff config/sync          # relire : seules des modifications attendues
```

Lire les notes de version de chaque module mis à jour (changements de
comportement, mises à jour de base, dépréciations).

### 2. Valider

Pousser la branche : la CI installe le site depuis `config/sync`, importe le
contenu d'exemple, vérifie les pages, lance PHPCS, PHPStan, PHPUnit, construit
l'image et la passe à Trivy. Recette manuelle rapide sur l'environnement de
préproduction : connexion, création d'un événement par un contributeur,
publication par un modérateur, recherche à facettes.

### 3. Déployer

```bash
git switch main && git merge --ff-only maj/drupal-11.x.y && git push
```

Sur le serveur (ou dans le conteneur de la nouvelle image) :

```bash
scripts/deploiement.sh
```

Le script enchaîne : sauvegarde, mode maintenance, `drush deploy`
(`updatedb`, `config:import`, `cache:rebuild`, `deploy:hook`), sortie de
maintenance, contrôle `config:status` et rapport d'état. Ensuite :

```bash
scripts/verifier-site.sh https://agenda.exemple.fr
drush watchdog:show --severity=Error --count=20
```

### 4. Retour arrière

- Image Docker : redéployer l'étiquette précédente (`ghcr.io/michael-sibony/agenda-commun:sha-<commit>`).
- Base et fichiers : `scripts/restauration.sh sauvegardes/<horodatage> --confirmer`
  avec la sauvegarde faite par `deploiement.sh` juste avant la mise à jour.

Les mises à jour de base de données ne s'annulent pas : c'est la restauration
de la sauvegarde qui sert de retour arrière.

## Mise à jour majeure : préparation de Drupal 12

Drupal 12 retire tout ce qui est déprécié en Drupal 11. Le travail se fait en
continu, pas le jour de la migration.

### Ce qui est déjà en place

- Code personnalisé sans API dépréciée : PHPStan tourne avec
  `phpstan-deprecation-rules` (via `drupal/core-dev`) à chaque poussée.
- Hooks en classes à attributs (`#[Hook]`), plugins à attributs PHP,
  injection de dépendances partout, pas d'appel `\Drupal::` dans les classes.
- `core_version_requirement: ^11.1` dans les modules : à élargir à
  `^11.1 || ^12` une fois la compatibilité vérifiée.
- `drupal/upgrade_status` est une dépendance de développement.

### Étapes

1. **Inventaire** sur une copie locale :

   ```bash
   drush pm:install upgrade_status
   drush upgrade_status:analyze --all
   ```

   Le rapport liste, pour chaque module contrib et personnalisé, les API
   dépréciées utilisées et la version compatible Drupal 12 si elle existe.

2. **Contrib** : passer chaque module sur une version compatible Drupal 11 et
   12 *avant* la migration (`composer require drupal/xxx:^N`). Pour un module
   sans version compatible : correctif publié sur drupal.org, remplacement, ou
   retrait.

3. **Code personnalisé** : corriger ce que signalent PHPStan et Upgrade Status
   (`drupal-rector` automatise une partie des remplacements), élargir
   `core_version_requirement`.

4. **Plateforme** : vérifier les prérequis de Drupal 12 (version de PHP, de
   MariaDB, de Drush) et mettre à jour l'image (`ARG PHP_VERSION`) et la CI.

5. **Migration** sur une branche :

   ```bash
   composer require "drupal/core-recommended:^12" "drupal/core-composer-scaffold:^12" \
     "drupal/core-dev:^12" --update-with-all-dependencies
   drush updatedb --yes && drush config:export --yes
   ```

6. **Recette complète** (CI + préproduction), puis déploiement comme une
   mise à jour mineure, avec une fenêtre de maintenance annoncée.

Drupal 11 reste maintenu après la sortie de Drupal 12 (calendrier sur
<https://www.drupal.org/about/core/policies/core-release-cycles/schedule>) :
la migration se planifie, elle ne s'improvise pas.

## Mise à jour des autres briques

| Brique | Procédure |
| --- | --- |
| PHP | Changer `ARG PHP_VERSION` du `Dockerfile` et `php-version` de la CI ; la CI lance les tests unitaires et Kernel sur PHP 8.3 et 8.4. |
| MariaDB | Version LTS (11.4) ; sauvegarde, puis nouvelle image avec `MARIADB_AUTO_UPGRADE=1`. |
| Image de base | Reconstruite à chaque poussée sur `main` ; Trivy signale les vulnérabilités corrigées disponibles. |
