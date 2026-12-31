# ADR-0005 : Construction d'une documentation complète et continue (Docs-as-Code)

**Statut** : Accepté<br>
**Date** : 2026-12-27<br>
**Stack cible** : PHP 8.5, Symfony 8.2, Castor, Docker, GitHub Actions, NelmioApiDocBundle 5, Pact PHP, PHPArkitect, Symfony AI Mate<br>
**Couches impactées** : `docs/`, `.agents/skills/`, `.castor/`, `.github/`, `AGENTS.md`, `PROJECT.md`, `CONTEXT.md`, `README.md`<br>
**ADR liés** :

- [ADR-0001 : Gestion des erreurs API (RFC 9457)](0001-api-error-handling-rfc-9457.md)
- [ADR-0002 : Types Doctrine DBAL 4 autoconfigurés pour les Value Objects et UUID](0002-doctrine-custom-types-for-value-objects-and-uuids.md)
- [ADR-0003 : Séparation des responsabilités Lecture/Écriture (CQRS) et Événements de Domaine](0003-cqrs-and-domain-events-architecture.md)
- [ADR-0004 : Gestion explicite des erreurs (Result) et Value Objects validés](0004-functional-error-handling-result-and-validated-value-objects.md)

---

## 1. Contexte et problème

Le dépôt dispose déjà de fondations documentaires et opérationnelles en français :

- `AGENTS.md`, `PROJECT.md` (annuaire opérationnel : GitHub Issues, Bruno, Docs-as-Code, permissions) et `CONTEXT.md` (glossaire métier, acteurs, index des Bounded Contexts pointant vers `docs/domain/`) ;
- des ADR en français dans `docs/adr/` (`0001` à `0004`) et des guides d'outillage dans `docs/` (`architecture.md`, `mock-and-contracts.md`, `qa-report.md`, `swarm.md`, `worktrees.md`) ;
- des contrats dérivés du code et des tests : OpenAPI via `nelmio/api-doc-bundle` (`GET /api/doc.json`, vérifié en CI par `nelmio:apidoc:dump`), catalogue HTML des erreurs RFC 9457 (`GET /problems`), tests de contrats Pact (`tests/Contract/`) et stubs WireMock (`mocks/`) ;
- une chaîne de six agents IA spécialisés en français dans `.agents/skills/` (`symfony-orchestrator`, `symfony-architect`, `symfony-developer`, `symfony-tests`, `symfony-qa`, `symfony-reviewer`).

Cependant, quatre manques subsistent et exposent la documentation à une dérive rapide :

1. **Section Docs-as-Code incomplète dans `PROJECT.md`** : les chemins cibles, l'outillage et les commandes de validation y sont encore à `<A_COMPLETER>`.
2. **Absence de gabarits et de fiches métier/exploitation** : `docs/domain/` (référencé par `CONTEXT.md`), `docs/features/` et `docs/ops/` ne disposent encore ni de structure normalisée ni d'exemple de référence pour `src/User/`.
3. **Rôle documentaire non borné pour les agents IA** : aucun skill ne porte la mise à jour documentaire ni les garde-fous contre la génération verbeuse, redondante ou non prouvée par le code.
4. **Absence de contrôles automatisés sur la documentation** : ni Castor (`.castor/`) ni la CI (`.github/workflows/ci.yaml`) ne vérifient la syntaxe Markdown, les liens internes cassés ou la mise à jour documentaire en PR.

---

## 2. Décision

Nous adoptons une approche **Docs-as-Code** centrée sur ce dépôt Git, articulée avec `PROJECT.md`, `CONTEXT.md`, Castor, Docker, GitHub Actions et `.agents/skills/`, sans dupliquer les contrats déjà générés depuis le code ni alourdir l'image Docker PHP.

### 2.1 Source unique de vérité et convention de langue

- Toute documentation technique, métier et opérationnelle de référence est versionnée en Markdown dans ce dépôt (`docs/`, `CONTEXT.md`, `PROJECT.md`, `README.md`).
- **Convention de langue** (alignée sur `AGENTS.md`) :
  - **Français simple et factuel** : toute la documentation (`docs/`, `AGENTS.md`, `PROJECT.md`, `CONTEXT.md`, `README.md`), les skills `.agents/skills/`, les commentaires et les messages de commit.
  - **Anglais** : les identifiants du code source PHP (classes, méthodes, namespaces, propriétés), les routes HTTP, les schémas JSON et les codes d'erreur RFC 9457.
- Conformément à `PROJECT.md`, une page de documentation publiée n'est jamais supprimée : une page obsolète est explicitement marquée comme dépréciée avec un lien vers son remplacement.

### 2.2 Architecture documentaire alignée sur `CONTEXT.md` et `PROJECT.md`

1. **ADR (`docs/adr/`)** : décisions structurantes et arbitrages (immuables une fois acceptés, remplacés par un nouvel ADR). Nommage : `XXXX-<slug>.md`, avec un gabarit `docs/adr/_template.md` appliqué à l'ensemble des ADR.
2. **Domaine et fonctionnalités (`docs/domain/` et `docs/features/`)** :
   - **`docs/domain/<context>.md`** : documentation de référence durable par Bounded Context (règles métier, invariants, agrégats, commandes/requêtes/événements CQRS, codes d'erreur RFC 9457), indexée depuis `CONTEXT.md`. Le Bounded Context de référence `src/User/` est documenté dans `docs/domain/user.md`.
   - **`docs/features/<slug>.md`** : spécifications fonctionnelles concises pour les fonctionnalités transverses ou multi-contextes (périmètre, entrées/sorties, cas limites, migrations et rollback), basées sur `docs/features/_template.md`.
3. **Référence et contrats (dérivés du code et des tests, zéro duplication manuelle)** :
   - **OpenAPI** : généré par `nelmio/api-doc-bundle` (`GET /api/doc.json`, `bin/console nelmio:apidoc:dump --format=json`) et validé en CI. Aucun dossier `openapi/` n'est maintenu à la main.
   - **Erreurs RFC 9457** : catalogue généré dynamiquement depuis `ProblemTypeCatalog` (`GET /problems`, `GET /problems/{slug}`).
   - **Contrats inter-services et collections API** : Pact (`tests/Contract/`, `build/pacts/`), WireMock (`mocks/`) et synchronisation avec le dépôt Bruno déclaré dans `PROJECT.md` lors de tout changement d'endpoint HTTP.
   - **Architecture et configuration** : `phparkitect.php`, `config/reference.php` et `config/schema.json`.
4. **Exploitation et guides (`docs/ops/` et `docs/*.md`)** :
   - **`docs/ops/<slug>.md`** : runbooks d'exploitation production (variables d'environnement, `compose.prod.yaml`, migrations Doctrine, worker mode FrankenPHP, observabilité Monolog, procédures d'incident), avec `docs/ops/_template.md`.
   - Les guides d'outillage existants à la racine de `docs/` (`architecture.md`, `mock-and-contracts.md`, `qa-report.md`, `swarm.md`, `worktrees.md`) restent à leur emplacement actuel pour préserver les liens depuis `README.md`, `CONTEXT.md` et les skills.
   - Les plans d'implémentation liés aux issues GitHub restent publiés en commentaire sur l'issue (workflow `agent:analyze` -> `agent:planned` défini dans `PROJECT.md`) afin de ne pas encombrer `docs/` avec des documents éphémères.

### 2.3 Mise à jour continue par PR (Definition of Done)

Chaque PR qui ajoute ou modifie un comportement métier, un contrat (HTTP, CQRS, événement de domaine, RFC 9457, Pact), un invariant ou une configuration d'exploitation met à jour la documentation concernée dans la même PR (et signale l'impact éventuel sur la collection Bruno définie dans `PROJECT.md`).

Dans le cas contraire (refactor interne sans changement de contrat ni de comportement observable), l'auteur coche et justifie explicitement `no-doc-needed` dans `.github/PULL_REQUEST_TEMPLATE.md`.

### 2.4 Intégration dans la chaîne d'agents (`.agents/skills/`, `AGENTS.md`, `PROJECT.md`)

Le rôle documentaire de l'IA est encadré dans l'orchestration multi-agents existante (tous les skills sont rédigés en français) :

| Composant | Responsabilité |
| :--- | :--- |
| **`symfony-docs`** *(nouveau skill)* | Accès en écriture restreint à `docs/`, `CONTEXT.md`, `PROJECT.md` et `README.md`. Lit `CONTEXT.md` et `PROJECT.md` avant d'agir. Met à jour `docs/domain/`, `docs/features/` et `docs/ops/` uniquement à partir de faits vérifiés (`git diff`, tests PHPUnit/Pact, `nelmio:apidoc:dump`, `ProblemTypeCatalog`, `castor mate`). Interdiction d'inventer des comportements non prouvés, de paraphraser des classes PHP ou de supprimer une page existante. Toute zone ambiguë est marquée `[À vérifier]`. |
| **`symfony-architect`** | Conserve la proposition et la rédaction des ADR (`docs/adr/`). Ajoute une section *Impact documentaire* dans sa spécification (`docs/domain/`, `docs/features/`, `docs/ops/`, `CONTEXT.md`, Bruno, ou `no-doc-needed`). |
| **`symfony-orchestrator`** | Insère une phase Documentation déléguée à `symfony-docs` entre `symfony-tests` et `symfony-qa` pour les profils *Nouvelle fonctionnalité*, *Refactorisation* et *Correction de bug* modifiant un contrat ou un invariant. |
| **`symfony-qa`** | Exécute `castor docs:check` dans la boucle rapide (`castor qa:fast`) en plus du contrôle `nelmio:apidoc:dump`. |
| **`symfony-reviewer`** | Vérifie en lecture seule : mise à jour de la documentation (ou motif `no-doc-needed`), cohérence avec `CONTEXT.md`, absence de marqueur `[À vérifier]` non résolu, absence de contenu IA de remplissage et respect des règles de rédaction d'`AGENTS.md`. |
| **`AGENTS.md` et `PROJECT.md`** | `AGENTS.md` ajoute la règle Docs-as-Code et les commandes Castor associées ; `PROJECT.md` (Section 5) est complété avec l'emplacement, les chemins cibles, les commandes et les règles validées par cet ADR. |

Les garde-fous de `PROJECT.md` (Section 7) s'appliquent intégralement : les agents travaillent sur des branches et draft PR dédiées (dans un worktree créé par `castor wt:create`), sans jamais merger dans `main`, supprimer de page existante ni déployer manuellement.

### 2.5 Contrôles automatisés (Castor et CI)

Les contrôles documentaires suivent la séparation boucle rapide / boucle CI complète de `.castor/qa.php`, en utilisant des conteneurs Docker légers pour ne pas ajouter de runtime Node.js ou Python dans le `Dockerfile` PHP :

- **`.castor/docs.php`** :
  - `castor docs:lint` : validation syntaxique Markdown (`markdownlint-cli2` ou `rumdl` en conteneur éphémère).
  - `castor docs:links` : vérification des liens relatifs et ancres internes (`lychee --offline` en conteneur éphémère).
  - `castor docs:check` : exécute `docs:lint` et `docs:links` (rapide, intégré à `castor qa:fast`).
  - `castor docs:build` et `castor docs:serve` *(Phase 2)* : génération et prévisualisation locale du site statique dans `build/docs/`.
- **`.github/workflows/ci.yaml`** :
  - Ajout d'un job `docs` exécuté en parallèle des jobs `lint` et `tests` (lint Markdown et contrôle des liens internes). Le contrôle OpenAPI (`nelmio:apidoc:dump`) reste dans le job `tests` où le conteneur PHP tourne déjà.

### 2.6 Publication HTML dérivée (Phase 2)

- Le site HTML statique est un **artefact de build** généré en CI (conteneur `squidfunk/mkdocs-material`) dans `build/docs/` (gitignoré et exclu de l'image production, comme `build/qa/` et `build/pacts/`).
- Il n'est jamais édité manuellement ni versionné dans Git.
- Il agrège `docs/`, `CONTEXT.md` et le fichier OpenAPI exporté par `nelmio:apidoc:dump`.
- La diffusion vers des outils externes (Google Docs, Wiki) reste ponctuelle et post-validation pour des notes destinées à des publics non techniques.

---

## 3. Conséquences

### Positives

- **Alignement complet avec `PROJECT.md` et `CONTEXT.md`** : les champs `<A_COMPLETER>` de la section Docs-as-Code sont résolus et `docs/domain/` dispose d'une structure concrète.
- **Revue unifiée** : le code, les tests, les contrats et la documentation sont relus ensemble dans le même diff et audités par `symfony-reviewer`.
- **Zéro duplication des contrats** : OpenAPI, RFC 9457, Pact et PHPArkitect restent les sources techniques faisant foi.
- **Moins d'hallucinations IA** : `symfony-docs` travaille sur un diff et des tests déjà verts, avec un gabarit court et l'obligation de signaler `[À vérifier]`.
- **Stack PHP préservée** : les outils Markdown, liens et build HTML tournent dans des conteneurs dédiés sans impacter `Dockerfile` ni `composer.json`.

### Négatives / Coûts

- **Discipline initiale** : demande de créer les gabarits, de documenter le Bounded Context existant `src/User/` dans `docs/domain/user.md` et de maintenir la revue documentaire en PR.
- **Temps de CI** : ajout d'un job `docs` (maintenu rapide et parallélisé avec `lint` et `tests`).
- **Co-édition non technique limitée** : les profils non techniques commentent via PR/issues ou consultent le portail HTML publié plutôt que d'éditer directement les fichiers Markdown.

### Risques et mitigations

- **Documentation IA de remplissage** : imposer des gabarits courts centrés sur les règles métier, contrats, erreurs RFC 9457 et rollback ; interdire les résumés de classes dans `symfony-docs` et faire contrôler ce point par `symfony-reviewer`.
- **Contradiction entre documentation et code** : faire échouer la CI sur les liens cassés et le dump OpenAPI invalide ; exiger la mise à jour documentaire dans la même PR que tout changement de comportement.
- **Accumulation de fiches obsolètes** : conserver les plans d'implémentation sur les issues GitHub, consolider les évolutions dans les fiches `docs/domain/` existantes et marquer explicitement les pages dépréciées.

---

## 4. Alternatives envisagées

- **Maintenir un dépôt Git séparé pour la documentation** : rejeté en Phase 1 car cela casse l'atomicité des PR code + tests + documentation et complique le travail des agents dans un worktree unique.
- **Maintenir un dossier `openapi/` manuel dans le dépôt** : rejeté car `nelmio/api-doc-bundle` génère déjà la spécification depuis le code et la valide en CI.
- **Confier la rédaction documentaire à `symfony-developer` sans skill dédié** : rejeté car le mélange entre implémentation et rédaction augmente les oublis et réduit le respect des garde-fous anti-hallucination.
- **Installer un générateur Node.js ou Python dans `Dockerfile`** : rejeté pour garder l'image applicative PHP 8.5 / FrankenPHP minimale et isolée.
- **Utiliser un Wiki externe ou Google Docs comme source principale** : rejeté à cause de l'absence de diffs atomiques couplés aux PR et du risque élevé de dérive silencieuse.

---

## 5. Plan de mise en œuvre

!!! info "État d'implémentation"
    La Phase 1 (gabarits, `docs/domain/user.md`, skill `symfony-docs`, tâches `.castor/docs.php`, job `docs` en CI) et la publication MkDocs Material de la Phase 2 (`mkdocs.yml`, `castor docs:build`, `castor docs:serve`, `.github/workflows/docs.yaml`) sont en place dans le dépôt. La porte documentaire PR a été extraite dans le workflow dédié `.github/workflows/docs-pr-gate.yaml` (`Docs PR Gate`), et le job `docs` de `.github/workflows/ci.yaml` a été renommé `Docs (Markdown, Links & Build)`.

### Phase 1 : Socle documentaire, mise à jour de `PROJECT.md` / `CONTEXT.md`, agents et gates rapides

1. Compléter la Section 5 de `PROJECT.md` avec l'ADR, les chemins cibles et les commandes Castor, et mettre à jour `AGENTS.md` (règle Docs-as-Code et commandes Castor).
2. Créer les gabarits `docs/adr/_template.md`, `docs/domain/_template.md`, `docs/features/_template.md`, `docs/ops/_template.md`.
3. Documenter le Bounded Context de référence `src/User/` dans `docs/domain/user.md` et lier ce fichier dans `CONTEXT.md`.
4. Créer `.agents/skills/symfony-docs/SKILL.md` (en français) et mettre à jour `symfony-orchestrator` (et `references/workflow.md`), `symfony-architect`, `symfony-qa` et `symfony-reviewer`.
5. Ajouter `.castor/docs.php` (`docs:lint`, `docs:links`, `docs:check`), brancher `docs:check` dans `castor qa:fast`, ajouter `.github/PULL_REQUEST_TEMPLATE.md` et le job `docs` dans `.github/workflows/ci.yaml`.

### Phase 2 : Publication HTML dérivée et gouvernance PR avancée

1. Ajouter `castor docs:build` et `castor docs:serve` (conteneur MkDocs Material vers `build/docs/`).
2. Ajouter un workflow GitHub Actions publiant le site statique et le JSON OpenAPI issu de `nelmio:apidoc:dump`, puis renseigner l'URL publiée dans `PROJECT.md`.
3. Ajouter un contrôle CI sur les PR vérifiant la présence d'un diff `docs/` ou du label `no-doc-needed` lorsque `src/` est modifié.

### Indicateurs de succès

- 100 % des PR modifiant `src/` comportent une mise à jour documentaire ou un motif explicite `no-doc-needed`.
- 0 lien interne cassé et 0 erreur de lint Markdown en CI.
- 0 marqueur `[À vérifier]` résiduel sur la branche `main`.
