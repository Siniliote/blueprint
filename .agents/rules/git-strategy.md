---
trigger: always_on
description: Stratégie de commits atomiques et de PRs lors du développement (y compris avec /swarm)
---

# Stratégie Git : commits atomiques et intégration

Lors du développement d'une fonctionnalité (en solo ou en mode `/swarm`) :

## Commits atomiques et logiques

- Ne regroupez jamais toute une fonctionnalité dans un seul gros commit.
- Découpez le travail en commits cohérents et ciblés par étape ou par couche (ex. : schéma/types, logique métier/backend, interface/frontend, tests, documentation).
- Utilisez obligatoirement des messages de commit au format Conventional Commits (`feat(...)`, `fix(...)`, `refactor(...)`, `test(...)`, `docs(...)`, `chore(...)`).
- Chaque commit doit idéalement laisser le projet dans un état qui compile et passe les tests.

## Règles spécifiques à `/swarm`

- Utilisez en priorité les worktrees Git et Docker gérés par Castor (`castor wt:create <branch>`, puis `castor wt:init` si un workspace isolé `share` ou `branch` est utilisé sans configuration Docker).
- Chaque worker qui modifie du code crée ses propres commits atomiques sur son périmètre (dans le worktree dédié ou son workspace isolé `share`/`branch`).
- Lors de l'intégration finale, le coordinateur ne doit pas squasher tous les travaux en un seul commit : il doit préserver l'historique des commits des workers (via `git rebase`, `git cherry-pick` ou `git merge --no-ff`), puis vérifier la qualité globale (`castor qa:fast` ou `castor qa`).

## Taille des Pull Requests

- Si l'ensemble des modifications dépasse un volume raisonnable pour une revue de code (ex. > 800 à 1 000 lignes), proposez ou appliquez un découpage en plusieurs PRs incrémentales (ou PRs empilées / stacked PRs).
