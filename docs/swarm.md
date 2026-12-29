# Retour d'expérience et guide d'optimisation `/swarm`

Ce document synthétise le fonctionnement d'une session `/swarm` (coordinateur + Bees), les retours d'expérience issus des sessions menées sur ce dépôt, et les améliorations mises en place pour fiabiliser les prochains lancements.

---

## 1. Principes de fonctionnement du `/swarm`

Une session `/swarm` repose sur une architecture **coordinateur + workers** (représentés comme des *Bees* dans le Swarm UI) :

- **Coordinateur** : interface unique avec l'utilisateur. Il clarifie les ambiguïtés, découpe le travail sans collision de fichiers, crée les workers, lit le tableau de messages et arbitre les étapes suivantes. Il ne code pas directement pendant que le swarm tourne.
- **Bees (workers)** : agents autonomes dotés chacun de leur propre contexte isolé et de leurs propres outils (lecture/écriture, terminal). Un worker démarre **à froid** : il ne voit ni l'historique de la conversation principale ni le prompt utilisateur initial, uniquement son **brief** et le **tableau de messages** (*board*).
- **Tableau de messages (*board*)** : canal partagé et ordonné (`#1`, `#2`, ...). Les workers passent en état `waiting` (coût nul en tokens) dès qu'ils n'ont plus d'action en cours et se réveillent uniquement lorsqu'ils sont appelés par `@nom` ou `@all`.
- **Règle d'or** : deux workers ne doivent jamais éditer le même fichier en parallèle. Les collisions se préviennent au découpage, pas à la résolution de conflits.

---

## 2. Retour d'expérience #1 : implémentation du listing paginé `User`

### Architecture de l'essaim lancé

| Bee | Rôle | Périmètre de fichiers | Mode d'action |
| :--- | :--- | :--- | :--- |
| `security-setup` | Installation & config `symfony/security-bundle` | `composer.*`, `config/packages/security.yaml`, `src/Shared/*/Security/*` | Parallèle avec `shared-core` |
| `shared-core` | Socle générique (pagination, DataLoader, `FluentQueryBuilder`) | `src/Shared/Domain/Pagination/*`, `src/Shared/Application/*`, `FluentQueryBuilder.php`, tests associés | Parallèle avec `security-setup` |
| `user-listing` | Tranche verticale `SearchUser` (9 composants + tests) | `src/User/**/*` et `tests/*/User/**/*` (nouveaux fichiers) | Démarre après publication des contrats `#6` et `#7` |
| `verifier` | Audit des 10 invariants et QA globale | Lecture seule (aucune édition) | Démarre après `[done]` de `user-listing` (`#8`) |
| `monitor` | Surveillance anti-blocage | Lecture du board uniquement | Actif en arrière-plan jusqu'au `[done]` final |

### Déroulement observé

1. Clarification préalable (2 questions : choix de l'agrégat `User` + filtres/tri, autorisation d'ajouter `symfony/security-bundle`).
2. Exécution parallèle de `security-setup` et `shared-core`, chacun publiant ses signatures exactes et ses résultats de tests sur le board (`#6`, `#7`).
3. Implémentation de la tranche verticale `SearchUser` par `user-listing` à partir de ces contrats (`#8`).
4. Audit complet par `verifier` (`#9`) : `castor qa:fast --no-fix` vert du premier coup (124 tests PHPUnit, 0 erreur PHPStan level max + strict + dead-code, 0 violation PHPArkitect sur 118 classes, 0 fichier à corriger sur PHP-CS-Fixer).

### Points de friction identifiés

1. **Branche et worktree Git** : les workers ont été lancés en `workspace: "inherit"` pour partager `vendor/` et la pile Docker. Le travail a donc été effectué sur `main` avant d'être basculé sur une branche dédiée.
2. **Skills projet non invoqués explicitement** : le dépôt dispose déjà de skills spécialisés (`.agents/skills/symfony-*`), mais les briefs ne les ont pas référencés explicitement.
3. **Ambiguïtés dans le prompt initial** : l'entité cible (`<Entité>`) et la compatibilité entre « ne pas modifier la stack » et « sécurité déclarative » (alors que `symfony/security-bundle` n'était pas installé) ont nécessité une étape de clarification.

---

## 3. Retour d'expérience #2 : autorisation hybride RBAC et ReBAC (ADR-0007)

### Architecture de l'essaim lancé (par vagues)

| Vague | Bee | Rôle | Périmètre de fichiers |
| :--- | :--- | :--- | :--- |
| 1 | `shared-security` | Création du worktree et noyau `Shared/Security` (étapes 1 et 2) | `src/Shared/*/Security/*`, `DomainExceptionResolver`, `Kernel`, `config/services.yaml` |
| 2 | `core-tests` | Tests unitaires et d'intégration du noyau (étape 3) | `tests/{Unit,Integration}/Shared/**/*` |
| 2 | `user-authz` | Implémentation de référence `User` et parité mémoire / SQL (étape 4) | `src/User/**/*`, `tests/**/User/**/*` |
| 2 | `docs` | Documentation Docs-as-Code et statut ADR (étape 5) | `docs/architecture.md`, `docs/domain/user.md`, `docs/adr/0007-*.md`, `CONTEXT.md` |
| 3 | `verifier` | Audit des 9 invariants et QA complète (`qa:fast` puis `qa`) | Lecture seule (aucune édition) |
| Continu | `monitor` | Surveillance anti-blocage | Lecture du board uniquement |

### Progrès observés par rapport au retour #1

1. **Isolation Git et Docker dès le départ** : `shared-security` a créé le worktree `feat/hybrid-authorization-rbac-rebac` via `castor wt:create` avant toute écriture ; l'arbre principal `main` est resté intact.
2. **Couplage explicite aux skills projet** : chaque Bee a chargé son skill dédié (`symfony-developer`, `symfony-tests`, `symfony-docs`, `symfony-reviewer`, `symfony-qa`), produisant 0 violation PHPArkitect (145 classes), 0 erreur PHPStan max, 0 fichier PHP-CS-Fixer et `castor docs:check` vert dès le premier passage.
3. **Démarrage sans clarification préalable** : l'ADR-0007 fournissait le contrat complet et `symfony/security-bundle` était déjà installé.
4. **Lancement par vagues et autonomie pair-à-pair** : les workers de la vague 2 n'ont été créés qu'après publication des signatures `#3`. Le `verifier` a traité directement un écart de diff avec `@shared-security` (`#11` -> `#12` -> `#13`) sans réveiller le coordinateur. Durée totale de bout en bout (incluant `castor qa` complet avec Xdebug, Pact et Infection à 95,91 % MSI sur 204 tests) : environ 13 minutes.

### Nouveaux points de friction identifiés

1. **Effet de bord de `castor wt:create` sur `.agents/skills/mate-*/SKILL.md`** : l'initialisation du worktree a réécrit 7 fichiers suivis en anglais avec des droits `root` depuis le conteneur. Le `verifier` l'a détecté et fait restaurer, mais ce bruit se reproduit à chaque création de worktree.
2. **Angle mort du `verifier` sur des défauts d'intégration subtils** : malgré `castor qa` vert et 9/9 invariants conformes, une revue `/code-review` complémentaire a relevé 3 défauts mineurs :
   - un double tag `app.permission_strategy` sur `RbacPermissionStrategy` (détectable uniquement via `castor sf debug:container --tag=...`) ;
   - l'ignorance silencieuse au build d'un `PermissionNodeProviderInterface` exigeant des arguments de constructeur dans `PermissionNodeUniquenessPass` ;
   - un en-tête `X-Auth-Email-Domain` présent mais vide ou contenant uniquement `@` qui retombait sur « sans restriction » au lieu de *fail-closed*.
3. **Course potentielle entre `docs` et `user-authz`** : `docs` a terminé avant `user-authz` en s'appuyant sur les noms de classes prévus par l'ADR-0007. Sans ADR figé classe par classe, `docs` risque de diverger du code final.
4. **Point de convergence `config/services.yaml`** : `shared-security` (vague 1) puis `user-authz` (vague 2) ont tous deux modifié `config/services.yaml`. Le séquencement en vagues a évité toute collision, mais deux Bounded Contexts développés en parallèle se heurteraient sur ce fichier.

### Actions d'amélioration issues du retour #2

- **Fiabiliser `castor wt:create`** : empêcher `mate discover` de modifier les fichiers suivis `.agents/skills/mate-*/SKILL.md` ou les restaurer automatiquement avec les droits locaux.
- **Enrichir le brief du `verifier`** : ajouter l'inspection `castor sf debug:container --tag=<tag>` pour tout nouveau tag ou `_instanceof`, et la vérification *fail-closed* des entrées présentes mais mal formées.
- **Séquencer `docs` après les workers d'implémentation** lorsque les noms exacts de classes et routes ne sont pas déjà figés dans un ADR.
- **Remplacer les exclusions manuelles dans `config/services.yaml`** par des globs par sous-namespace afin que plusieurs Bounded Contexts puissent évoluer en parallèle sans collision.

---

## 4. Règles et améliorations appliquées

Les règles ci-dessous sont formalisées dans `AGENTS.md`, `PROJECT.md` et `.agents/skills/symfony-orchestrator/` afin d'être chargées automatiquement par le coordinateur et chaque Bee.

### A. Dans `AGENTS.md` et `PROJECT.md` (lus par chaque Bee au démarrage)

- **Workflow Git en mode `/swarm`** : avant de lancer des workers d'écriture, le coordinateur (ou un worker d'initialisation dédié) crée la branche et le worktree via `castor wt:create <branch>`, et indique aux workers le chemin du worktree dans lequel travailler.
- **Conventions de nommage par couche** : les sous-namespaces attendus dans les Bounded Contexts (`Domain/Listing`, `Application/DTO`, `Application/Listing`, `UserInterface/Http/Payload`, `Infrastructure/Persistence/Doctrine`, etc.) sont documentés dans `AGENTS.md` afin que plusieurs workers produisent une structure homogène sans se consulter.
- **Politique de dépendances Composer** : tout ajout de paquet Composer (`composer require`), y compris pour un composant Symfony officiel (`symfony/security-bundle`, `symfony/rate-limiter`, etc.), est soumis à validation humaine préalable, sauf autorisation explicite dans le prompt `/swarm`.
- **Exclusions génériques dans `config/services.yaml`** : éviter les exclusions manuelles par fichier pour les Bounded Contexts et privilégier des globs par sous-namespace (par exemple `../src/*/Domain/Security/{*Scope,*Node,*ResourceContext}.php`) afin que plusieurs Bounded Contexts puissent évoluer en parallèle sans modifier `config/services.yaml`.
- **Séquencement de `docs`** : lancer le worker `docs` après les workers de code lorsque les noms exacts de classes, routes ou DTOs ne sont pas déjà figés classe par classe dans un ADR.

### B. Coupler les Bees aux skills existants (`.agents/skills/`)

Chaque rôle de Bee correspond naturellement à un skill du projet. Mentionner le skill dans le brief impose automatiquement toutes les conventions locales :

| Rôle dans le swarm | Skill projet à charger |
| :--- | :--- |
| Conception / découpage | `symfony-architect` |
| Implémentation PHP / Symfony / Doctrine | `symfony-developer` |
| Tests unitaires, intégration, fonctionnels, Pact | `symfony-tests` |
| Documentation Docs-as-Code (`docs/`, `CONTEXT.md`) | `symfony-docs` |
| Contrôle statique, linters, schéma | `symfony-qa` |
| Revue d'architecture et d'invariants (lecture seule) | `symfony-reviewer` |

### C. Choisir le bon mode de workspace selon la tâche

- **Worktrees Castor en priorité (`castor wt:create` / `castor wt:init`)** :
  - Privilégier systématiquement un worktree Git et Docker dédié créé via `castor wt:create <branch>` avant toute écriture afin d'isoler la branche, `vendor/` et la pile PostgreSQL/FrankenPHP.
  - Chaque worker qui modifie du code crée ses propres commits atomiques (Conventional Commits) sur son périmètre.
- **`workspace: "inherit"`** (dans le worktree Castor créé pour la tâche) :
  - Adapté aux tâches Symfony qui partagent `vendor/` (`composer require`) ou la pile Docker/PostgreSQL du worktree.
  - Exige un découpage strict par fichiers/dossiers dans les briefs.
- **`workspace: "share"` ou `"branch"`** (isolé par worker) :
  - Adapté aux chantiers indépendants qui risquent de toucher des fichiers communs (ex. refontes parallèles de plusieurs bounded contexts) ; initialiser le workspace avec `castor wt:init` si le worker doit exécuter la pile Docker.
  - Lors de l'intégration finale, le coordinateur préserve l'historique des commits des workers sans squash (`git rebase`, `git cherry-pick` ou `git merge --no-ff`) avant de supprimer (`kill`) les workers.

### D. Renforcer le rôle du `verifier`

- Garder systématiquement un `verifier` **en lecture seule** (ratio recommandé : 1 verifier pour 2 à 4 auteurs) : il rapporte les écarts au worker propriétaire, qui corrige lui-même.
- Préciser le niveau de QA attendu dans le brief du `verifier` :
  - **Itération rapide** : `castor qa:fast --no-fix`.
  - **Avant merge / livrable critique** : `castor qa` (couverture Xdebug, contrats Pact, mutation testing Infection).
- Lui fournir une **checklist d'invariants numérotée** : cela force un audit systématique point par point plutôt qu'une revue superficielle.
- Ajouter deux contrôles systématiques à la checklist du `verifier` :
  - **Inspection des tags DI** : exécuter `castor sf debug:container --tag=<tag>` dès qu'un nouveau tag ou `_instanceof` est introduit ou modifié, afin de vérifier l'absence de doublon de tag et l'enregistrement de chaque service attendu.
  - **Contrôle fail-closed des entrées mal formées** : vérifier explicitement que toute entrée présente mais vide, composée d'espaces ou mal formée (en-tête HTTP, paramètre, champ) est rejetée ou refusée au lieu de retomber sur une valeur permissive par défaut.

### E. Piloter le swarm en cours de route

- **Ne pas attendre la fin pour corriger le cap** : il est possible d'envoyer une consigne au coordinateur pendant que les Bees travaillent (ex. ajouter un filtre, vérifier le SQL généré, ajuster un nom de classe) ; le coordinateur relaie uniquement au worker concerné.
- **Garder l'essaim compact** : chaque Bee supplémentaire multiplie le coût en tokens et le volume de messages lus sur le board. N'ajouter un worker que si une pièce peut réellement avancer en parallèle.

---

## 5. Checklist de prompt `/swarm` réutilisable

Pour limiter les allers-retours au démarrage, inclure ces éléments dès le prompt `/swarm` :

```markdown
/swarm <Objectif clair en 1-2 phrases>

### Cible et périmètre
- Branche / worktree : `feat/<nom>` (via `castor wt:create` avant écriture)
- Bounded context / Agrégat : `<Context>` / `<Entité>`
- Dépendances Composer autorisées : non par défaut (préciser explicitement les paquets autorisés si un ajout est prévu)

### Contrat et invariants
- Routes / DTOs / codes HTTP attendus : ...
- Invariants à auditer par le verifier :
  1. ...
  2. ...

### Qualité et skills
- Les workers d'implémentation suivent `symfony-developer` et `symfony-tests`.
- Le worker `docs` suit `symfony-docs` (lancé après les workers de code si les noms de classes, routes ou DTOs ne sont pas déjà figés classe par classe dans un ADR).
- Le verifier (lecture seule) suit `symfony-reviewer` + `symfony-qa`, exécute `castor qa:fast --no-fix` (ou `castor qa`), vérifie `castor sf debug:container --tag=<tag>` pour tout nouveau tag ou `_instanceof`, et contrôle le comportement fail-closed sur les entrées présentes mais mal formées.
```
