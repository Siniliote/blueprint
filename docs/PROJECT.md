# PROJECT.md

Annuaire opérationnel et technique de ce dépôt. Les agents et les développeurs utilisent ce fichier pour trouver les outils externes, les membres de l'équipe, les environnements et les limites de permissions.

Ne jamais stocker de secrets, mots de passe ou jetons API dans ce fichier. Référencer uniquement des noms de variables d'environnement, des outils CLI ou des serveurs MCP.

## 1. Identité du projet

- **Nom** : Blueprint
- **Dépôt** : `sferey-pro/blueprint` (`https://github.com/sferey-pro/blueprint`)
- **Branche par défaut** : `main`
- **Convention de branches** : `feat/<numero-issue>-slug-court`, `fix/<numero-issue>-slug-court`, `docs/<slug-court>`
- **Convention de Pull Request** : référencer l'issue GitHub dans la description de la PR (par exemple `Closes #123`).

## 2. Équipe et responsabilités

| Nom | Rôle | GitHub | Contact | Périmètre (Bounded Context / Domaine) |
| --- | --- | --- | --- | --- |
| `<A_COMPLETER>` | Tech Lead | `@<pseudo>` | `<A_COMPLETER>` | Global / Architecture |
| `<A_COMPLETER>` | Développeur | `@<pseudo>` | `<A_COMPLETER>` | `User`, `Shared` |
| `<A_COMPLETER>` | Product Owner | `@<pseudo>` | `<A_COMPLETER>` | Règles métier et validation |

## 3. Gestion des tickets (GitHub Issues)

- **Outil** : GitHub Issues
- **URL** : `https://github.com/sferey-pro/blueprint/issues`
- **Dépôt** : `sferey-pro/blueprint`
- **Intégration** : CLI `gh` ou serveur MCP GitHub

### Labels utilisés par les agents

| Label | Signification |
| --- | --- |
| `agent:analyze` | L'issue est prête pour qu'un agent d'analyse la lise et produise un plan d'implémentation |
| `agent:planned` | L'agent d'analyse a publié un plan en commentaire et attend une validation humaine |
| `agent:ready` | Le plan est validé et prêt pour qu'un agent développeur l'implémente |
| `agent:blocked` | Une information manque ou une ambiguïté nécessite une intervention humaine |

### Règles

- Lire la description de l'issue, les commentaires et les issues liées avant de rédiger un plan.
- Publier le plan d'implémentation en commentaire sur l'issue et passer le label à `agent:planned`.
- Ne jamais fermer une issue directement : lier la PR avec `Closes #<numero>` pour que GitHub la ferme au merge.

## 4. Collections API (Bruno)

- **Outil** : Bruno
- **Dépôt** : `<A_COMPLETER>` (URL du dépôt GitHub dédié à fournir ultérieurement)
- **Branche par défaut** : `main`
- **Environnements** :
  - `local` : `https://localhost` (ou le port HTTPS attribué dans `.env.worktree` dans un worktree)
  - `staging` : `<A_COMPLETER>`
  - `production` : `<A_COMPLETER>`

### Règles

- Mettre à jour la collection Bruno à chaque ajout ou modification d'un endpoint HTTP, payload, paramètre de requête ou réponse d'erreur dans `api/src/*/UserInterface/Http/`.
- Vérifier la cohérence des schémas de requête et de réponse avec `GET /api/doc.json`.
- Utiliser les variables d'environnement Bruno (`{{baseUrl}}`, `{{token}}`) au lieu d'URL ou d'identifiants en dur.
- Ne jamais commiter de secrets ou de vrais jetons utilisateur dans le dépôt Bruno.

## 5. Documentation (Docs-as-Code)

- **Approche** : Docs-as-Code dans ce dépôt Git (voir [ADR-0005](adr/0005-documentation-continue-docs-as-code.md))
- **ADR** : [docs/adr/0005-documentation-continue-docs-as-code.md](adr/0005-documentation-continue-docs-as-code.md)
- **Dépôt / Emplacement** : `docs/` (dans ce dépôt `sferey-pro/blueprint`)
- **Générateur / Outillage** : MkDocs Material (`mkdocs.yml`, conteneur `squidfunk/mkdocs-material`), `markdownlint-cli2` et `lychee` via Castor (`.castor/docs.php`)
- **Hébergement / URL publiée** : GitHub Pages (`https://sferey-pro.github.io/blueprint/`, déployé par `.github/workflows/docs.yaml`)
- **Commande de build / validation** : `castor docs:check` (`docs:lint` + `docs:links`), `castor docs:build` (`build/docs/` + `openapi.json`), `castor docs:serve`

### Chemins cibles

| Type de document | Chemin cible | Convention de nommage |
| --- | --- | --- |
| Architecture / ADRs | `docs/adr/` | `XXXX-<slug>.md` |
| Domaine / Bounded Contexts | `docs/domain/` | `<context>.md` |
| Spécifications fonctionnelles | `docs/features/` | `<slug-fonctionnalite>.md` |
| Runbooks et exploitation | `docs/ops/` | `<slug>.md` |
| Guides techniques et outillage | `docs/guides/` | `<slug>.md` |
| Processus IA, agents et `/swarm` | `docs/ai/` | `<slug>.md` |
| Plans d'implémentation | Commentaire sur l'issue GitHub associée | Workflow `agent:analyze` -> `agent:planned` |

### Règles

- Mettre à jour la documentation concernée dans la même PR que tout changement de comportement métier, de contrat (HTTP, CQRS, événement de domaine, RFC 9457, Pact), d'invariant ou de configuration d'exploitation, ou justifier explicitement `no-doc-needed` dans la description de la PR.
- Soumettre les modifications de documentation via des branches et des Pull Requests selon le workflow du dépôt.
- Ne jamais supprimer une page de documentation existante : marquer les pages obsolètes comme dépréciées avec un lien vers leur remplacement.
- Ne jamais publier vers des outils externes sans validation explicite de l'utilisateur.

## 6. Environnements et endpoints utiles

| Environnement | URL de base | Notes |
| --- | --- | --- |
| Local | `https://localhost` | Géré via Castor (`castor start` / `castor wt:create`) |
| OpenAPI local | `https://localhost/api/doc.json` | Disponible en `dev` et `test` |
| Catalogue d'erreurs local | `https://localhost/problems` | Catalogue des types d'erreurs RFC 9457 (`dev` et `test`) |
| Rapport QA local | `https://localhost/qa` | Tableau de bord QA (`dev` et `test`) |
| Staging | `<A_COMPLETER>` | |
| Production | `<A_COMPLETER>` | |

## 7. Permissions et garde-fous des agents

| Système externe | Autorisé en autonomie | Soumis à validation humaine |
| --- | --- | --- |
| GitHub Issues | Lire les issues, commenter un plan, ajouter ou mettre à jour les labels `agent:*` | Fermer manuellement une issue, supprimer une issue, modifier les milestones ou priorités |
| GitHub PRs | Créer des branches de travail, ouvrir des draft PR, pousser des commits sur ces branches | Merger dans `main`, force-push, supprimer des branches distantes |
| Dépôt Bruno | Créer des branches et PR mettant à jour les fichiers `.bru` des endpoints modifiés | Merger dans `main`, modifier les variables d'environnement de production |
| Docs-as-Code | Créer des branches et draft PR ajoutant ou mettant à jour des pages Markdown dans les chemins déclarés | Merger dans `main`, déployer manuellement, supprimer des pages |
| Dépendances Composer | Lire `api/composer.json`, `api/composer.lock` et `api/symfony.lock`, proposer un composant Symfony adapté | Ajouter, mettre à jour ou supprimer un paquet (`composer require` / `composer remove`), sauf autorisation explicite dans le prompt |
