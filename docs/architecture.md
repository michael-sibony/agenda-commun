# Architecture

Agenda Commun est un site Drupal 11 classique : un projet Composer basé sur
`drupal/recommended-project`, une configuration versionnée dans `config/sync`,
deux modules personnalisés et un thème. Rien n'est stocké en dur dans la base
qui ne puisse être reconstruit depuis le dépôt.

## Vue d'ensemble

```mermaid
flowchart LR
    visiteur([Visiteur]) -->|HTTPS| proxy[Proxy inverse / TLS]
    contributeur([Contributeur associatif]) --> proxy
    moderateur([Modérateur]) --> proxy
    proxy --> app["Conteneur app<br/>Apache + PHP 8.3 + Drupal 11"]
    app --> db[(MariaDB 11.4)]
    app -. option .-> redis[(Redis : cache)]
    app --> fichiers[/Volumes : fichiers publics et privés/]
    cron[[Cron système : drush cron]] --> app
```

| Élément | Rôle |
| --- | --- |
| `web/` | Racine web. Seuls `web/modules/custom`, `web/themes/custom` et `web/sites/default/settings.php` sont versionnés ; le reste est installé par Composer. |
| `config/sync` | Toute la configuration du site (types de contenu, champs, vues, rôles, workflow, index de recherche, blocs, alias). Source de vérité. |
| `web/sites/default/settings.php` | Lit tout dans l'environnement (base, sel, hôtes autorisés, proxy, Redis). Aucun secret dans le dépôt. |
| `private/` | Fichiers privés et sel de hachage généré, hors de la racine web. |
| `scripts/` | Sauvegarde, restauration, déploiement, contrôle des pages. |

## Modèle de contenu

```mermaid
erDiagram
    ASSOCIATION ||--o{ EVENEMENT : "organise (field_association)"
    LIEU ||--o{ EVENEMENT : "accueille (field_lieu)"
    COMMUNE ||--o{ LIEU : "field_commune"
    COMMUNE ||--o{ ASSOCIATION : "field_commune"
    THEMATIQUE }o--o{ EVENEMENT : "field_thematiques"
    THEMATIQUE }o--o{ ASSOCIATION : "field_thematiques"
    PUBLIC }o--o{ EVENEMENT : "field_publics"
```

| Type de contenu | Champs principaux |
| --- | --- |
| Événement (`evenement`) | description, date et horaires (plage de dates), lieu, association organisatrice, thématiques, public, tarif (gratuit, payant, prix libre), lien d'inscription |
| Association (`association`) | présentation, commune, thématiques, site web, adresse électronique de contact |
| Lieu (`lieu`) | adresse, code postal, commune, coordonnées GPS (geofield), accessibilité PMR, informations pratiques |
| Page de base (`page`) | pages éditoriales : contribuer, accessibilité, mentions légales, à propos |

Vocabulaires : `thematique`, `public`, `commune`. Les trois types métier passent
par le workflow de publication (voir [workflow-editorial.md](workflow-editorial.md)).

Le module `address` n'a pas été retenu : toutes les adresses sont françaises et
la commune est un terme de taxonomie (elle sert de facette). Les coordonnées
sont stockées avec `geofield` ; la fiche d'un lieu affiche un simple lien vers
OpenStreetMap, sans carte embarquée (pas de JavaScript, pas de traceur tiers).

## Pages et URL

| URL | Contenu |
| --- | --- |
| `/` (`/accueil`) | Bandeau avec les actions principales et la recherche, puis les six prochains événements (vue `accueil`). |
| `/agenda` | Événements à venir : recherche plein texte et facettes thématique, public, commune, tarif (vue Search API `agenda`). |
| `/associations` | Annuaire filtrable par nom, thématique et commune (vue `associations`). |
| `/evenements/<titre>`, `/associations/<nom>`, `/lieux/<nom>` | Fiches, avec alias générés par Pathauto. |
| `/thematiques/<nom>`, `/communes/<nom>` | Pages de termes. |
| `/contact` | Formulaire de contact du site. |

Un événement reste « à venir » jusqu'à sa fin : un événement en cours est
encore listé. Les dates sont stockées en UTC et affichées à l'heure de Paris.

## Recherche

- Serveur Search API `base_de_donnees` (module `search_api_db`) : l'index est
  stocké dans MariaDB, aucun service supplémentaire à exploiter.
- Index `agenda` sur les événements publiés : titre (poids 5), description,
  nom de l'association et du lieu (poids 2), dates, thématiques, publics,
  commune (récupérée par le lieu), tarif. Indexation immédiate à
  l'enregistrement.
- Facettes (module `facets`, URL `?f[0]=thematique:3`) affichées en colonne
  sur `/agenda` uniquement.

Passer à Solr ou OpenSearch plus tard ne demande que de changer le serveur de
l'index : les vues et les facettes ne bougent pas.

## Modules

### Contrib

| Module | Usage |
| --- | --- |
| `pathauto`, `token` | Alias d'URL lisibles. |
| `metatag` | Balises `title`, description et Open Graph par défaut. |
| `search_api`, `search_api_db`, `facets` | Recherche et facettes. |
| `geofield` | Coordonnées des lieux. |
| `admin_toolbar`, `gin`, `gin_toolbar` | Interface d'administration. |
| `migrate_source_csv` | Source CSV de la Migrate API. |
| `redis` | Cache Redis facultatif (activé par `settings.php` seulement si `REDIS_HOST` est défini). |
| Cœur : `content_moderation`, `workflows`, `datetime_range`, `language`, `locale`, `contact`, `migrate` | Workflow, dates, français, contact, import. |

### `agenda_commun_core`

| Élément | Rôle |
| --- | --- |
| `EventRepository` | Requêtes sur les événements publiés : à venir (avec filtres), commençant sur une période, terminés sur une période. |
| `DuplicateDetector` | Normalise les titres (accents, ponctuation, casse, petits mots) et repère les doublons : même jour, même lieu, titres presque identiques. |
| Contrainte `AgendaCommunDuplicateEvent` | Refuse à l'enregistrement un événement déjà publié le même jour au même lieu, avec un lien vers l'existant. Les brouillons des autres ne sont jamais révélés. |
| Bloc « Prochains rendez-vous » | Sur une fiche association : ses événements ; sur un lieu : ce qui s'y passe ; sur un événement : les autres rendez-vous de la même association. Métadonnées de cache précises (tags, contextes, durée jusqu'à la fin du premier événement). |
| Formateur « Plage de dates lisible » | « samedi 14 mars 2026, de 14h00 à 18h00 », avec des éléments `<time datetime>`. |
| `hook_cron` | Invalide les listes en cache quand un événement vient de se terminer (le cache de pages anonymes ignore la durée de vie). |
| `drush agenda-commun:duplicates` | Liste les doublons probables parmi les événements à venir (table ou JSON). |

Les hooks sont des classes PHP à attributs (`#[Hook]`, Drupal 11.1+), les
plugins utilisent les attributs PHP (`#[Block]`, `#[FieldFormatter]`,
`#[Constraint]`) : pas d'annotations, déjà prêts pour Drupal 12.

### `agenda_commun_migrate`

Sept migrations (`migration_tags: agenda_commun`) lisent les CSV de `data/` :
thématiques, publics, communes, lieux, associations, événements, pages.
Le plugin `agenda_commun_relative_date` date les événements par rapport au
jour de l'import (« dans 3 jours à 14h30 », heure de Paris, changement d'heure
compris) : le site a toujours des événements à venir. Les fiches sont créées
publiées, sauf deux événements laissés « en relecture » et « brouillon » pour
montrer la modération.

```bash
drush migrate:import --tag=agenda_commun
drush migrate:rollback --tag=agenda_commun   # retire le contenu d'exemple
```

Sur un site réel, le module est désinstallé après la reprise de données.

## Thème `agenda_commun_theme`

Thème léger basé sur `stable9` (comme ceux produits par le générateur
Starterkit), sans JavaScript, et non un sous-thème d'Olivero dont le balisage
n'est pas une API stable entre versions mineures. Détails d'accessibilité dans
[accessibilite.md](accessibilite.md).

## Langue

Site en français (langue par défaut `fr`). Les traductions de Drupal et des
modules contrib viennent de localize.drupal.org (`drush locale:update`) ; celles
des modules et du thème personnalisés sont livrées dans leurs dossiers
`translations/fr.po` (chaînes du code en anglais, comme le veut l'usage Drupal).

## Configuration et environnements

- Une seule configuration pour tous les environnements ; ce qui change
  (base, hôtes, proxy, niveau d'erreur, Redis) passe par les variables
  d'environnement lues dans `settings.php`.
- La CI vérifie après chaque installation que la configuration active est
  strictement identique à `config/sync` (`drush config:status`).
