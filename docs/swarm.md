# Retour d'expérience et guide d'optimisation `/swarm`

Ce document synthétise le fonctionnement d'une session `/swarm` (coordinateur + Bees), le retour d'expérience issu de l'implémentation du listing paginé `User` (`POST /api/users/search`), et les améliorations concrètes à mettre en place pour fiabiliser les prochains lancements sur ce projet.

---

## 1. Principes de fonctionnement du `/swarm`

Une session `/swarm` repose sur une architecture **coordinateur + workers** (représentés comme des *Bees* dans le Swarm UI) :

- **Coordinateur** : interface unique avec l'utilisateur. Il clarifie les ambiguïtés, découpe le travail sans collision de fichiers, crée les workers, lit le tableau de messages et arbitre les étapes suivantes. Il ne code pas directement pendant que le swarm tourne.
- **Bees (workers)** : agents autonomes dotés chacun de leur propre contexte isolé et de leurs propres outils (lecture/écriture, terminal). Un worker démarre **à froid** : il ne voit ni l'historique de la conversation principale ni le prompt utilisateur initial, uniquement son **brief** et le **tableau de messages** (*board*).
- **Tableau de messages (*board*)** : canal partagé et ordonné (`#1`, `#2`, ...). Les workers passent en état `waiting` (coût nul en tokens) dès qu'ils n'ont plus d'action en cours et se réveillent uniquement lorsqu'ils sont appelés par `@nom` ou `@all`.
- **Règle d'or** : deux workers ne doivent jamais éditer le même fichier en parallèle. Les collisions se préviennent au découpage, pas à la résolution de conflits.

---

## 2. Retour d'expérience : implémentation du listing paginé `User`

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

## 3. Règles et améliorations appliquées

Les règles ci-dessous sont formalisées dans `AGENTS.md`, `PROJECT.md` et `.agents/skills/symfony-orchestrator/` afin d'être chargées automatiquement par le coordinateur et chaque Bee.

### A. Dans `AGENTS.md` et `PROJECT.md` (lus par chaque Bee au démarrage)

- **Workflow Git en mode `/swarm`** : avant de lancer des workers d'écriture, le coordinateur (ou un worker d'initialisation dédié) crée la branche et le worktree via `castor wt:create <branch>`, et indique aux workers le chemin du worktree dans lequel travailler.
- **Conventions de nommage par couche** : les sous-namespaces attendus dans les Bounded Contexts (`Domain/Listing`, `Application/DTO`, `Application/Listing`, `UserInterface/Http/Payload`, `Infrastructure/Persistence/Doctrine`, etc.) sont documentés dans `AGENTS.md` afin que plusieurs workers produisent une structure homogène sans se consulter.
- **Politique de dépendances Composer** : tout ajout de paquet Composer (`composer require`), y compris pour un composant Symfony officiel (`symfony/security-bundle`, `symfony/rate-limiter`, etc.), est soumis à validation humaine préalable, sauf autorisation explicite dans le prompt `/swarm`.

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

- **`workspace: "inherit"`** (partagé) :
  - À privilégier pour les tâches Symfony qui modifient `vendor/` (`composer require`) ou dépendent de la pile Docker/PostgreSQL partagée.
  - Exige un découpage strict par fichiers/dossiers dans les briefs.
- **`workspace: "share"` ou `"branch"`** (isolé par worker) :
  - À privilégier pour de gros chantiers indépendants qui risquent de toucher des fichiers communs (ex. refontes parallèles de plusieurs bounded contexts).
  - Prévoir explicitement une étape d'intégration/merge avant de supprimer (`kill`) les workers.

### D. Renforcer le rôle du `verifier`

- Garder systématiquement un `verifier` **en lecture seule** (ratio recommandé : 1 verifier pour 2 à 4 auteurs) : il rapporte les écarts au worker propriétaire, qui corrige lui-même.
- Préciser le niveau de QA attendu dans le brief du `verifier` :
  - **Itération rapide** : `castor qa:fast --no-fix`.
  - **Avant merge / livrable critique** : `castor qa` (couverture Xdebug, contrats Pact, mutation testing Infection).
- Lui fournir une **checklist d'invariants numérotée** : cela force un audit systématique point par point plutôt qu'une revue superficielle.

### E. Piloter le swarm en cours de route

- **Ne pas attendre la fin pour corriger le cap** : il est possible d'envoyer une consigne au coordinateur pendant que les Bees travaillent (ex. ajouter un filtre, vérifier le SQL généré, ajuster un nom de classe) ; le coordinateur relaie uniquement au worker concerné.
- **Garder l'essaim compact** : chaque Bee supplémentaire multiplie le coût en tokens et le volume de messages lus sur le board. N'ajouter un worker que si une pièce peut réellement avancer en parallèle.

---

## 4. Checklist de prompt `/swarm` réutilisable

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
- Les workers d'implémentation suivent `symfony-developer` et `symfony-tests` (et `symfony-docs` si la documentation évolue).
- Le verifier (lecture seule) suit `symfony-reviewer` + `symfony-qa` et exécute `castor qa:fast --no-fix` (ou `castor qa`).
```
