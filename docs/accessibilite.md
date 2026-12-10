# Accessibilité

Objectif : conformité au RGAA 4.1 (niveau AA des WCAG 2.1), obligation des
services publics et de leurs délégataires. Le site affiche aujourd'hui
« partiellement conforme » : tant qu'aucun audit complet n'a été réalisé par un
tiers, c'est la seule mention honnête.

## Ce qui est fait dans le thème

| Critère RGAA | Mise en œuvre |
| --- | --- |
| 3.2 Contrastes | Tous les textes atteignent au moins 4,5:1 (tableau ci-dessous) ; les bordures des champs de formulaire 4,6:1 (WCAG 1.4.11). |
| 3.3 Couleur seule | L'état actif d'un lien de menu est souligné, pas seulement coloré ; les liens du texte sont toujours soulignés. |
| 6.1 Liens explicites | Pas de « Lire la suite » : le titre de chaque carte est le lien ; le lien OpenStreetMap précise « (site externe) » aux lecteurs d'écran. |
| 6.1.5 Attribut `title` | Aucun lien de menu ne porte de `title` qui différerait de l'intitulé. |
| 8.3 et 8.4 Langue | `lang="fr"` sur la page, interface entièrement traduite. |
| 8.5 et 8.6 Titre de page | Titre « page | Agenda Commun » sur chaque page (Metatag). |
| 9.1 Titres | Un seul `h1` par page (le titre de la page, ou le bandeau en page d'accueil), `h2` pour les sections et les listes, `h3` pour les cartes. |
| 9.3 Listes | Listes d'événements et d'associations, étiquettes de thématiques et de publics en vraies listes `ul`. |
| 10.7 Focus visible | Contour de 3 px sur tout élément focalisable (noir sur fond clair, jaune sur la barre de navigation bleue). |
| 10.11 Réagencement | Mise en page fluide jusqu'à 320 px de large, sans défilement horizontal ; zoom texte à 200 % sans perte. |
| 11.1 et 11.2 Étiquettes | Chaque champ a un `label` visible (recherche du bandeau comprise) ; pas d'étiquette remplacée par un `placeholder`. |
| 12.6 Zones | Repères `banner`, `navigation`, `main`, `complementary` (facettes), `contentinfo`, et un `search` pour le formulaire du bandeau. |
| 12.7 Liens d'évitement | « Aller au contenu principal », « Aller au menu principal », « Aller au pied de page », visibles au focus. |
| 13.8 Contenu en mouvement | Aucune animation ; `prefers-reduced-motion` respecté au cas où. |

Les dates sont écrites en toutes lettres (« samedi 14 mars 2026, de 14h00 à
18h00 ») et balisées avec `<time datetime="…">`.

Le thème ne charge aucun JavaScript, aucune police distante et aucune carte
embarquée : tout fonctionne au clavier et avec un lecteur d'écran sans
dépendre d'un script.

### Contrastes mesurés

| Texte | Fond | Rapport |
| --- | --- | --- |
| `#1b1f24` (texte) | blanc | 16,6:1 |
| `#4a5361` (texte secondaire) | blanc / `#f4f6f8` | 7,8:1 / 7,2:1 |
| `#1c4f8c` (liens, boutons) | blanc | 8,3:1 |
| blanc | `#1c4f8c` (menu, boutons) | 8,3:1 |
| `#1b1f24` | `#eaf1f8` (bandeau) | 14,5:1 |
| `#143a68` | `#e3ecf6` (étiquettes) | 9,6:1 |
| blanc | `#0b6b4c` (tarif) | 6,5:1 |
| `#7a4b00` | `#fff4d6` (statut « non publié ») | 6,8:1 |

## Contrôles automatiques

La CI lance [pa11y-ci](https://github.com/pa11y/pa11y-ci) (moteur HTML_CodeSniffer,
règles WCAG 2.1 AA) sur les pages principales du site installé : accueil,
agenda, agenda filtré, fiche événement, fiche association, fiche lieu,
annuaire, contact. Une erreur fait échouer le build.

Un outil automatique ne détecte qu'une partie des défauts (de l'ordre d'un
tiers) : il complète les vérifications manuelles, il ne les remplace pas.

## Vérifications manuelles avant chaque version

1. Parcours complet au clavier seul : liens d'évitement, menu, recherche,
   facettes, pagination, formulaire de contact ; ordre de tabulation logique,
   focus toujours visible.
2. Lecteur d'écran (NVDA + Firefox, VoiceOver + Safari) : titres, repères,
   listes, annonce des dates et des messages d'erreur de formulaire.
3. Zoom à 200 % et largeur de 320 px.
4. Mode de contraste élevé de Windows.
5. Formulaires de contribution (thème d'administration Gin) : messages
   d'erreur liés aux champs, champs obligatoires annoncés.

## Limites connues

- L'interface d'administration (Gin) n'a pas été auditée ; elle est utilisée
  par les contributeurs, elle entre donc dans le périmètre d'un futur audit.
- Les descriptions saisies par les associations peuvent contenir des défauts
  (titres mal hiérarchisés, liens peu explicites) : le format `basic_html`
  limite les risques, la relecture par un modérateur fait le reste.
- La déclaration d'accessibilité (page `/accessibilite`) est à compléter avec
  les résultats d'un audit et un schéma pluriannuel.
