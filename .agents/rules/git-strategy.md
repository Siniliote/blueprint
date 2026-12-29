---
trigger: always_on
description: Stratégie de commits atomiques et de PRs lors du développement (y compris avec /swarm)
---

# Stratégie Git : commits atomiques et intégration

Lors du développement d'une fonctionnalité (en solo ou en mode `/swarm`) :

## Commits atomiques et logiques

- Ne regroupe jamais toute une fonctionnalité dans un seul gros commit.
- Découpe le travail en commits cohérents et ciblés par étape ou par couche (ex. : schéma/types, logique métier/backend, interface/frontend, tests, documentation).
- Utilise des messages de commit clairs et structurés (Conventional Commits : `feat(...)`, `fix(...)`, `refactor(...)`, `test(...)`).
- Chaque commit doit idéalement laisser le projet dans un état qui compile et passe les tests.

## Règles spécifiques à `/swarm`

- Chaque worker qui modifie du code doit travailler dans un workspace isolé (`share` ou `branch`) et créer ses propres commits atomiques sur son périmètre.
- Lors de l'intégration finale, le coordinateur ne doit pas squasher tous les travaux en un seul commit : il doit préserver l'historique des commits des workers (via `git rebase`, `git cherry-pick` ou `git merge --no-ff`).

## Taille des Pull Requests

- Si l'ensemble des modifications dépasse un volume raisonnable pour une revue de code (ex. > 800 à 1 000 lignes), propose ou applique un découpage en plusieurs PRs incrémentales (ou PRs empilées / stacked PRs).
