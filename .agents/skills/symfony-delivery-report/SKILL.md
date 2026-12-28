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
3. **Résultats QA** : lire `build/qa/report.json` (champs `status`,
   `durationSeconds`, `summary`, `tools[]` avec `name`, `status`,
   `durationSeconds`, `summary`, `metrics`) et, s'ils existent,
   `build/qa/infection-summary.json` ou `build/qa/clover.xml`. Si `castor qa`
   n'a pas été exécuté, indiquer explicitement les seules vérifications
   réellement lancées et leurs résultats exacts.
4. **Endpoints HTTP ajoutés ou modifiés** : extraire méthodes, routes,
   permissions `#[RequirePermission]`, payloads/réponses et codes HTTP depuis
   les contrôleurs touchés dans `src/*/UserInterface/Http/Controller/`.
5. **Décisions et revue de code** : consigner les décisions humaines (issue,
   commentaires ou consigne reçue), les choix techniques de l'agent et les
   corrections issues des passes de `code-review`.

## Contenu à inclure et exclusions

### Sections obligatoires

1. **En-tête** : titre, résumé en une phrase, badges de statut (QA et revue de
   code), métadonnées (PR si disponible, branche, commit, base, volume, dates)
   et cartes KPI clés.
2. **Navigation interne** : liens d'ancre vers les sections du rapport, plus
   liens externes vers la PR et son onglet *Files changed* si une PR existe.
3. **Section 1 : Décisions prises par l'humain et par l'agent** :
   - `1.1. Décisions humaines`
   - `1.2. Décisions techniques de l'agent`
   - `1.3. Arbitrages issus de la revue de code et de la QA`
4. **Section 2 : Résumé structuré des modifications** :
   - `2.1. Répartition par couche` (tableau agrégé par couche avec nombre de
     fichiers, `+ajouts`, `-suppressions`, contenu principal et ligne Total,
     suivi du renvoi vers la PR pour l'index complet et le diff).
   - `2.2. Endpoints HTTP exposés ou modifiés` (avec rappel de mise à jour de
     la collection Bruno selon `PROJECT.md` section 4 si un endpoint change ;
     section omise si aucun endpoint HTTP n'est touché).
   - `2.3. Résultats détaillés de la QA` (tableau par outil avec statut, durée
     et métriques mesurées).
5. **Pied de page** : branche, commit, lien PR éventuel et mention de rapport
   autonome.

### Exclusions strictes

- **Ne jamais inclure le diff brut complet** (`git diff`) dans le HTML : il est
  déjà consultable sur la Pull Request GitHub.
- **Ne jamais inclure la liste exhaustive fichier par fichier** : seule la
  répartition agrégée par couche figure dans le rapport.
- **Ne jamais inclure de secrets, jetons, mots de passe ou valeurs `.env.local`**.

## Contraintes techniques et rédactionnelles

1. Utiliser le gabarit [resources/report-template.html](./resources/report-template.html)
   comme base structurelle et visuelle.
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
