---
name: symfony-delivery-report
description: >-
  Génère un rapport HTML autonome de livraison (HTML5 et CSS inline, sans
  JavaScript ni ressource externe) synthétisant les décisions humaines et
  techniques, la répartition des modifications par couche DDD, les endpoints
  HTTP, les résultats QA et les liens vers la Pull Request. À utiliser pour
  produire le fichier de rapport local d'une livraison Symfony Blueprint.
---

# Symfony Delivery Report

Ce skill produit un rapport HTML autonome et léger dans `build/reports/` à
partir des faits mesurés dans le dépôt local. Il ne modifie aucun fichier suivi
par Git et ne publie rien sur GitHub (la publication et le lien avec l'issue
relèvent de l'automatisation appelante).

## Chemin de sortie

- Par défaut : `build/reports/issue-<numero>-report.html` (ou le chemin exact
  fourni dans la consigne).
- Créer le répertoire parent si nécessaire (`build/` est ignoré par Git).

## Sources de vérité à collecter

Toute métrique ou affirmation du rapport doit provenir d'une source vérifiable :

1. **Contexte Git** (`git rev-parse --abbrev-ref HEAD`, `git rev-parse --short HEAD`,
   `git merge-base <base> HEAD`, `git log -1 --format=%cI`, `git diff --numstat <base>...HEAD`) :
   branche, commit, base, date, nombre de fichiers et volume `+ajouts / -suppressions`
   agrégé par couche (`Domain`, `Application`, `Infrastructure`, `UserInterface`,
   `Migrations`, `Configuration / Outillage`, `Tests`, `Documentation`).
2. **Pull Request (optionnel)** : si une URL de PR est fournie en consigne ou
   détectable pour la branche courante, inclure le lien vers la PR et vers son
   onglet `<pr_url>/files`. Si aucune PR n'existe encore, omettre les liens PR
   sans inventer d'URL.
3. **Résultats QA** : lire `build/qa/summary.json` (ou à défaut
   `build/qa/report.json` filtré sans le champ `output` via `jq` ; champs
   `status`, `durationSeconds`, `summary`, `tools[]` avec `name`, `status`,
   `durationSeconds`, `summary`, `metrics`) et, s'ils existent,
   `build/qa/infection-summary.json` ou `build/qa/clover.xml`. Si `castor qa`
   n'a pas été exécuté, indiquer explicitement les seules vérifications
   réellement lancées et leurs résultats exacts.
4. **Endpoints HTTP ajoutés ou modifiés** : extraire méthodes, routes,
   permissions `#[RequirePermission]`, payloads/réponses et codes HTTP depuis
   les contrôleurs touchés dans `src/*/UserInterface/Http/Controller/`.
5. **Décisions, revue de code et incidents** : consigner les décisions humaines
   (issue, commentaires ou consigne reçue), les choix techniques de l'agent, les
   corrections issues des passes de `code-review`, ainsi que les problèmes
   rencontrés (cause racine, résolution et lien upstream en cas de contournement
   temporaire selon `AGENTS.md`).
6. **Événements, contrats et documentation** : relever dans le diff les
   événements de domaine (`Domain/Event/`), messages Messenger, contrats Pact
   ou stubs WireMock modifiés, ainsi que les fichiers de documentation mis à
   jour (`docs/domain/`, `docs/adr/`, `docs/features/`, `docs/ops/`,
   `docs/CONTEXT.md`) ou la justification `no-doc-needed`.
7. **Breaking changes, mise en production et suites** : inspecter le diff sur
   les contrats HTTP (routes supprimées ou renommées, champs requis ajoutés,
   changements de statut ou de payload), les événements de domaine / messages
   Messenger, les migrations Doctrine (`migrations/`), la configuration et les
   variables d'environnement (`.env`, `config/`), `composer.json` /
   `composer.lock`, ainsi que les limites connues ou suites à prévoir (mutants
   Infection échappés documentés, éléments hors périmètre, issues de suivi).

## Contenu à inclure et exclusions

### Sections obligatoires

1. **En-tête** : titre, résumé en une phrase, badges de statut (QA et revue de
   code, plus `Breaking change` en `.badge-fail` et/ou `Actions MEP` en
   `.badge-warn` dès qu'un point d'attention existe en section 3), métadonnées
   (PR si disponible, branche, commit, base, volume, dates) et cartes KPI clés
   (grille 2 colonnes calibrée pour 734 px ; utiliser la classe `kpi-wide` sur
   la dernière carte si le nombre de KPI est impair).
2. **Navigation interne** : liens d'ancre vers les sections du rapport, plus
   liens externes vers la PR et son onglet *Files changed* si une PR existe.
   N'inclure `{{ENDPOINTS_NAV_LINK}}` que si la section `2.2` est présente.
3. **Section 1 : Décisions prises par l'humain et par l'agent** :
   - `1.1. Décisions humaines`
   - `1.2. Décisions techniques de l'agent`
   - `1.3. Arbitrages issus de la revue de code et de la QA`
   - `1.4. Problèmes rencontrés et résolutions` (`{{ISSUES_ENCOUNTERED}}`) :
     blocages techniques rencontrés, cause racine, résolution retenue et lien
     upstream en cas de contournement temporaire (ou bloc `.empty-state` si
     aucun incident notable).
4. **Section 2 : Résumé structuré des modifications** :
   - `2.1. Répartition par couche` (tableau agrégé par couche avec nombre de
     fichiers, `+ajouts`, `-suppressions`, contenu principal et ligne Total,
     suivi du renvoi vers la PR pour l'index complet et le diff).
   - `2.2. Endpoints HTTP exposés ou modifiés` (avec rappel de mise à jour de
     la collection Bruno selon `docs/PROJECT.md` section 4 si un endpoint change ;
     section omise si aucun endpoint HTTP n'est touché).
   - `2.3. Événements, contrats et documentation (Docs-as-Code)`
     (`{{CONTRACTS_AND_DOCS}}`) : événements de domaine, messages Messenger,
     contrats Pact / stubs WireMock et statut Docs-as-Code (`docs/` ou
     `no-doc-needed`), ou `.empty-state` si aucun élément n'est concerné.
   - `2.4. Résultats détaillés de la QA` (tableau par outil avec statut centré
     via `.col-center`, durée et métriques mesurées ; si une icône compacte
     `.status-icon` est utilisée à la place d'un `.badge`, inclure un libellé
     accessible `<span class="sr-only">PASS</span>` et un attribut `title`).
5. **Section 3 : Breaking changes, mise en production et suites** :
   - `3.1. Breaking changes` (`{{BREAKING_CHANGES}}`) : encadré `.alert-danger`
     listant chaque rupture de contrat (API HTTP, événements, base de données,
     configuration) avec son impact et l'adaptation attendue côté clients ou
     consommateurs. En l'absence de rupture, afficher un bloc `.empty-state`
     indiquant explicitement qu'aucun breaking change n'est introduit.
   - `3.2. Actions post-déploiement / mise en production`
     (`{{POST_DEPLOY_ACTIONS}}`) : encadré `.alert-warn` ou tableau ordonné
     précisant les opérations requises (migrations Doctrine, secrets ou
     variables `.env.local`, dépendances Composer, commandes de backfill,
     redémarrage de workers Messenger, purge de cache, synchronisation externe)
     et leur moment d'exécution (`Avant MEP`, `Pendant MEP`, `Après MEP`). En
     l'absence d'action spécifique, afficher un bloc `.empty-state` l'attestant.
   - `3.3. Limites connues et suites` (`{{FOLLOW_UPS}}`) : éléments laissés
     hors périmètre, mutants Infection échappés documentés, avertissements QA
     assumés ou issues de suivi à créer (ou bloc `.empty-state` si rien à
     signaler).
6. **Pied de page** : branche, commit, lien PR éventuel et mention de rapport
   autonome.

### Exclusions strictes

- **Ne jamais inclure le diff brut complet** (`git diff`) dans le HTML : il est
  déjà consultable sur la Pull Request GitHub.
- **Ne jamais inclure la liste exhaustive fichier par fichier** : seule la
  répartition agrégée par couche figure dans le rapport.
- **Ne jamais inclure de secrets, jetons, mots de passe ou valeurs `.env.local`**.

## Contraintes techniques et rédactionnelles

1. Utiliser le gabarit [resources/report-template.html](./resources/report-template.html)
   comme base structurelle et visuelle (largeur maximale de `734px` pour
   s'adapter au conteneur embarqué GitHub).
2. Produire un fichier **HTML5 + CSS inline uniquement** :
   - **zéro balise `<script>`** et aucun gestionnaire d'événement inline ;
   - **zéro ressource externe** (aucune police web, feuille CSS, image distante
     ou CDN) afin de garantir un rendu autonome hors ligne et compatible avec
     les vues HTML sandboxées (par exemple `embedded_html`) ;
   - tous les liens externes (`href="https://..."`) portent
     `target="_blank" rel="noopener noreferrer"`.
3. Échapper correctement tous les caractères spéciaux HTML (`&`, `<`, `>`, `"`)
   dans le texte dynamique.
4. Respecter les règles de rédaction de `AGENTS.md` : français simple et
   factuel, une idée par phrase, pas de tirets cadratins, pas d'émojis, pas de
   points d'exclamation ni d'adjectifs marketing.
5. Ne jamais inventer de chiffre, de statut QA ou de décision non prouvée.

## Vérification avant de terminer

1. Vérifier que le fichier HTML existe, est non vide et reste léger.
2. Vérifier l'absence de `<script>` et d'URL de ressources externes
   (`src="http`, `href="http` sur `<link>`, `@import`).
3. Vérifier que `git status --short` ne montre aucune modification de fichier
   suivi due à la génération du rapport.
4. Retourner le chemin absolu du fichier généré, sa taille et un bref résumé
   des sources utilisées.
