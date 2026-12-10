# Workflow éditorial

Les associations publient elles-mêmes leurs fiches et leurs événements ; un
modérateur relit avant toute mise en ligne. Le workflow « Publication avec
relecture » (module `content_moderation` du cœur) s'applique aux associations,
aux événements et aux lieux. Les pages de base restent gérées par les
administrateurs.

## États

```mermaid
stateDiagram-v2
    [*] --> Brouillon
    Brouillon --> Brouillon : Enregistrer en brouillon
    Brouillon --> En_relecture : Soumettre à la relecture
    En_relecture --> En_relecture : Soumettre à la relecture
    En_relecture --> Brouillon : Renvoyer au contributeur
    En_relecture --> Publié : Publier
    Brouillon --> Publié : Publier (modérateur)
    Publié --> Publié : Publier (correction directe)
    Publié --> Brouillon : Enregistrer en brouillon
    Publié --> Archivé : Archiver
    Archivé --> Brouillon : Restaurer en brouillon
```

| État | Publié | Révision par défaut | Visible par |
| --- | --- | --- | --- |
| Brouillon | non | non | l'auteur, les modérateurs |
| En relecture | non | non | l'auteur, les modérateurs |
| Publié | oui | oui | tout le monde |
| Archivé | non | oui | les modérateurs |

Quand un contributeur modifie un contenu déjà publié, la version en ligne
reste affichée : sa modification est une nouvelle révision en brouillon, qui
ne remplace la version publiée qu'après relecture.

## Rôles

| Transition ou droit | Contributeur associatif | Modérateur |
| --- | :---: | :---: |
| Créer association, événement, lieu | ✔ | ✔ |
| Modifier ses propres contenus | ✔ | ✔ |
| Modifier et supprimer tous les contenus métier | | ✔ |
| Enregistrer en brouillon | ✔ | ✔ |
| Soumettre à la relecture | ✔ | ✔ |
| Publier, renvoyer au contributeur | | ✔ |
| Archiver, restaurer | | ✔ |
| Voir les contenus non publiés des autres | | ✔ |
| Voir et rétablir les révisions | | ✔ |
| Gérer les termes (thématiques, publics, communes) | | ✔ |

Les rôles et leurs permissions sont dans `config/sync/user.role.*.yml` : toute
modification passe par une demande de fusion et une revue, comme le code.

## Contrôles automatiques

- Un événement très proche d'un événement déjà publié (même jour, même lieu,
  titre presque identique) est refusé avec un lien vers l'existant : le
  contributeur complète l'événement existant plutôt que de le dupliquer.
- `drush agenda-commun:duplicates` liste les doublons probables déjà en base
  (par exemple importés ou publiés avant l'ajout du contrôle).
- Les événements passés disparaissent de l'agenda et de la page d'accueil dès
  leur fin (cron).

## Où travaillent les modérateurs

- `/admin/content/moderated` : contenus en attente (vue fournie par
  `content_moderation`), filtrable par état et par type.
- Sur chaque fiche, l'onglet « Dernière version » montre la révision en attente
  et le formulaire de changement d'état.

## Comptes

L'inscription en ligne est ouverte avec validation par un administrateur.
Création manuelle d'un compte de contributeur :

```bash
drush user:create "Nom de l'association" --mail="contact@exemple.org"
drush user:role:add contributeur "Nom de l'association"
drush user:login --name="Nom de l'association"   # lien de première connexion
```

Bonnes pratiques retenues :

- un compte par personne, jamais de compte partagé entre bénévoles ;
- adresse de contact de l'association dans la fiche, jamais une adresse
  personnelle ;
- comptes inactifs bloqués après un an (`drush user:block`).
