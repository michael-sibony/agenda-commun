# Sécurité

Ce document décrit les mesures en place et les règles d'exploitation. Il suit
le Top 10 de l'OWASP (édition 2021) et les recommandations de l'équipe
sécurité de Drupal.

## Mises à jour de sécurité

- Le cœur et les modules contrib utilisés sont couverts par la politique de
  sécurité de Drupal (versions stables, bouclier vert sur drupal.org).
- Les avis (SA-CORE, SA-CONTRIB) sont suivis via <https://www.drupal.org/security>
  et le module `update` ; un correctif critique est appliqué le jour même,
  les autres sous 48 h, selon le [runbook](mises-a-jour.md).
- `composer audit` fait échouer la CI si une dépendance est touchée par un
  avis publié ; Dependabot propose les mises à jour chaque semaine.
- L'image Docker applique les mises à jour de sécurité Debian à chaque
  construction et ne contient ni outils de développement ni tests.
- L'image Docker est analysée par Trivy à chaque construction : la CI échoue
  sur toute vulnérabilité critique corrigeable, et le rapport complet est
  publié dans l'onglet *Security* du dépôt.
- Les actions GitHub sont épinglées par empreinte de commit (et non par
  étiquette, qui peut être déplacée).

## Top 10 OWASP

| Risque | Mesures |
| --- | --- |
| A01 Contrôle d'accès défaillant | Rôles minimaux ([workflow-editorial.md](workflow-editorial.md)), contenus non publiés invisibles aux anonymes (contrôlé en CI : un événement en relecture renvoie 403), accès aux requêtes d'entité toujours vérifié (`accessCheck(TRUE)`), la contrainte anti-doublon ne révèle jamais un contenu non publié. |
| A02 Défaillances cryptographiques | TLS terminé par le proxy inverse avec HSTS ; mots de passe hachés par Drupal (bcrypt) ; sel de hachage hors du dépôt, fourni par l'environnement ou généré dans le volume privé. |
| A03 Injection | API de base de données et requêtes d'entité paramétrées, aucun SQL concaténé ; sorties échappées par Twig et l'API de rendu ; formats de texte filtrés (`basic_html` pour les contributeurs, sans `script` ni attribut d'événement). |
| A04 Conception non sécurisée | Publication soumise à relecture, contribution sur compte validé, aucune fonction d'envoi de fichier pour les contributeurs. |
| A05 Mauvaise configuration | `settings.php` sans secret, hôtes autorisés (`trusted_host_patterns`), erreurs masquées en production, `update.php` fermé (`update_free_access = FALSE`), fichiers privés hors racine web, code en lecture seule dans l'image (propriété root, Apache en `www-data`), en-têtes `Referrer-Policy`, `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `X-Frame-Options` et `X-Content-Type-Options`, `ServerTokens Prod`, `expose_php = Off`. |
| A06 Composants vulnérables | Voir « Mises à jour de sécurité » ci-dessus. |
| A07 Identification et authentification | Limitation des tentatives de connexion par le cœur (flood control), inscription validée par un administrateur, pas de compte partagé ; double authentification recommandée pour les administrateurs (module `tfa`) en production. |
| A08 Intégrité des logiciels et des données | `composer.lock` versionné, image construite en CI depuis le dépôt, actions épinglées, configuration importée uniquement depuis `config/sync` relu en revue. |
| A09 Journalisation et surveillance | Journal Drupal (`dblog`, à remplacer par `syslog` en production pour centraliser), journaux Apache et PHP sur la sortie standard du conteneur, contrôle `scripts/verifier-site.sh` utilisable par la supervision. |
| A10 SSRF | Aucune récupération d'URL fournie par l'utilisateur ; les liens d'inscription et de site web sont seulement affichés (`rel="nofollow"`). |

## Secrets

- Aucun secret dans le dépôt : `.env` est ignoré par Git, `.env.example` ne
  contient que des valeurs d'exemple.
- En production, les variables `DB_PASSWORD`, `DRUPAL_HASH_SALT` et
  `REDIS_PASSWORD` viennent du gestionnaire de secrets de l'hébergeur
  (variables protégées de la plateforme, Docker secrets, coffre-fort).
- Le mot de passe du compte `admin` créé à l'installation est aléatoire et
  n'est affiché nulle part ; l'accès se fait par `drush user:login`.

## Données personnelles

- Seuls les comptes des contributeurs et les messages du formulaire de
  contact contiennent des données personnelles. Aucun cookie de mesure
  d'audience ou de publicité ; seul le cookie de session des utilisateurs
  connectés est déposé.
- Le contenu fourni avec le projet est entièrement fictif (domaines
  `example.org` et `.example` réservés aux exemples).

## Contrôles réguliers

| Fréquence | Contrôle |
| --- | --- |
| À chaque poussée | CI : `composer audit`, PHPStan, PHPCS (dont DrupalPractice), tests, Trivy. |
| Chaque semaine | Rapport d'état `/admin/reports/status`, revue des mises à jour proposées. |
| Chaque trimestre | Revue des comptes et des rôles, test de restauration, revue des journaux. |
| Chaque année | Test d'intrusion ou audit externe si le site traite des données sensibles. |
