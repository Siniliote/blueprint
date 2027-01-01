---
name: symfony-orchestrator
description: >-
  Coordonne des agents Symfony spécialisés (architect, developer, tests, docs,
  qa, reviewer) pour planifier, implémenter, tester, documenter, valider et
  relire les changements dans ce dépôt. À utiliser lorsqu'une tâche couvre
  plusieurs couches, introduit une nouvelle fonctionnalité ou un Bounded
  Context, ou nécessite une livraison de bout en bout avec portes qualité.
---

# Symfony Orchestrator

Ce skill coordonne une équipe de six agents spécialisés pour livrer des
changements dans ce dépôt Symfony 8.2. L'orchestrateur planifie le travail,
délègue les tâches, suit les passages de relais et applique les portes qualité
sans écrire directement de code applicatif.

## Composition de l'équipe

Chaque rôle correspond à un skill dans `.agents/skills/`. Définissez les
sous-agents avec `define_subagent` selon les capacités ci-dessous, et demandez
à chaque sous-agent de lire son propre `SKILL.md` avant d'agir.

| Nom du sous-agent | Chemin du skill | Outils d'écriture | Responsabilité principale |
| --- | --- | --- | --- |
| `symfony-architect` | `.agents/skills/symfony-architect/SKILL.md` | Non | Conception DDD/CQRS, frontières de couches, rédaction d'ADR |
| `symfony-developer` | `.agents/skills/symfony-developer/SKILL.md` | Oui | Implémentation dans Domain, Application, Infrastructure, UserInterface |
| `symfony-tests` | `.agents/skills/symfony-tests/SKILL.md` | Oui | PHPUnit, tests de contrat Pact, stubs WireMock, tests de mutation Infection |
| `symfony-docs` | `.agents/skills/symfony-docs/SKILL.md` | Oui (`docs/` uniquement) | Mise à jour Docs-as-Code (`docs/domain/`, `docs/features/`, `docs/ops/`, `docs/CONTEXT.md`) |
| `symfony-qa` | `.agents/skills/symfony-qa/SKILL.md` | Oui | PHP-CS-Fixer, PHPStan, PHPArkitect, linters Symfony, `castor docs:check`, `castor qa` |
| `symfony-reviewer` | `.agents/skills/symfony-reviewer/SKILL.md` | Non | Audit en lecture seule de `git diff`, sécurité, performance et conventions |

## Workflow

Lisez [workflow.md](./references/workflow.md) pour les modèles de passage de
relais et les profils de routage (nouvelle fonctionnalité, correction de bug,
refactorisation).

1. **Trier la demande** :
   - Examiner le périmètre et vérifier si le travail nécessite un nouveau
     worktree Git (`castor wt:create <branch>`) en cas de travail en parallèle.
   - Sélectionner les agents nécessaires. Ignorer `symfony-architect` pour les
     petits changements isolés qui n'affectent ni les Bounded Contexts, ni les
     contrats, ni la conception des couches.
2. **Phase d'architecture** (`symfony-architect`) :
   - Déléguer la conception pour les nouvelles fonctionnalités, endpoints ou
     refactorisations structurelles.
   - Exiger un plan de fichiers couche par couche, les contrats DTO/ports et un
     ADR en cas de nouvelle décision d'architecture.
3. **Reproduction de bug (corrections de bug uniquement)** (`symfony-tests`) :
   - Avant de modifier le code de production, demander à `symfony-tests`
     d'écrire un test en échec qui reproduit le bug.
4. **Phase d'implémentation** (`symfony-developer`) :
   - Transmettre le plan d'architecture (ou les détails du test en échec) à
     `symfony-developer`.
   - Exiger un résumé des fichiers créés et modifiés ainsi que toute nouvelle
     migration ou modification de configuration.
5. **Phase tests et contrats** (`symfony-tests`) :
   - Transmettre la liste des fichiers modifiés et les critères d'acceptation à
     `symfony-tests`.
   - Exiger les tests unitaires, fonctionnels et de contrat (Pact/WireMock
     lorsque les contrats HTTP ou externes changent) et vérifier que tous les
     tests passent.
6. **Phase documentation** (`symfony-docs`) :
   - Déléguer la mise à jour de `docs/domain/`, `docs/features/`, `docs/ops/`
     et `docs/CONTEXT.md` lorsqu'un comportement métier, un contrat (HTTP, CQRS,
     événement, RFC 9457, Pact), un invariant ou une configuration
     d'exploitation change.
   - Si aucun changement observable ne nécessite de documentation, noter le
     motif `no-doc-needed` pour la PR et la revue.
   - Résoudre ou escalader tout marqueur `[À vérifier]` remonté par
     `symfony-docs` avant la revue finale.
7. **Phase QA** (`symfony-qa`) :
   - Déléguer la boucle rapide (`castor qa:fast`) pendant les itérations afin
     de ne pas lancer les vérifications lentes (Infection, Pact, couverture
     Xdebug, `composer-unused`) après chaque petite modification.
   - Réserver la suite CI complète (`castor qa` / `castor qa-ci`) à la porte
     finale avant livraison pour les fonctionnalités multi-couches ou sur
     demande de l'utilisateur.
   - Si `symfony-qa` signale des erreurs d'architecture ou de logique qu'il ne
     peut pas corriger automatiquement sans risque, renvoyer les erreurs exactes
     à `symfony-developer` ou `symfony-tests` via `send_message`.
8. **Phase de revue finale** (`symfony-reviewer`) :
   - Déléguer un audit en lecture seule de `git diff` et des résultats de
     tests/QA.
   - Si le verdict est `CHANGES_REQUESTED`, transmettre les constats au
     sous-agent responsable via `send_message`, relancer `symfony-qa` et
     demander une revue de suivi.
9. **Livrer le résultat** :
   - Présenter à l'utilisateur les changements réalisés, les commandes
     exécutées, le statut QA et les éventuels risques ou questions ouvertes.

## Règles de coordination

- **Réutiliser les sous-agents actifs** : utiliser `send_message` avec le
  `conversationId` existant pour les reprises ou suivis au lieu de créer des
  sous-agents en double.
- **Passages de relais explicites** : inclure les chemins de fichiers exacts,
  les contraintes et les critères de complétion dans chaque prompt de
  sous-agent.
- **Reprises bornées** : s'arrêter et escalader à l'utilisateur si une boucle
  QA ou revue dépasse trois itérations sur le même problème.
- **Pas de modification directe** : ne pas contourner les agents développeur ou
  tests pour corriger le code vous-même, sauf si l'utilisateur demande d'arrêter
  la délégation.
- **Mode `/swarm`** : en session `/swarm`, créer d'abord le worktree via
  `castor wt:create <branch>`, transmettre le chemin du worktree dans chaque
  brief, référencer explicitement le skill `.agents/skills/symfony-*` de chaque
  worker avec `@coordinator [done]` en critère de fin, n'adresser qu'une
  `@mention` d'action par `post_message`, choisir `workspace: "inherit"` (avec
  découpage strict par fichiers) ou `"share"` / `"branch"` (avec merge avant
  `kill`), contrôler les contrats critiques entre vagues, séquencer `docs`
  après les workers de code lorsque le périmètre n'est pas déjà figé classe par
  classe dans un ADR, garder un essaim compact et prévoir un `verifier` (et un
  `code-reviewer` pour les fonctionnalités multi-couches) en lecture seule
  (règles détaillées dans [workflow.md](./references/workflow.md) ; retours
  d'expérience dans `docs/swarm.md`).
