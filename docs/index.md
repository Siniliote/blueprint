---
hide:
  - navigation
  - toc
---

<!-- markdownlint-disable MD033 MD041 -->
<div class="bp-hero" markdown>
<div class="bp-hero__eyebrow">Docs-as-Code · Symfony 8.2</div>

# Documentation Blueprint

Documentation technique et fonctionnelle de l'application Blueprint, structurée en Bounded Contexts DDD, CQRS et erreurs RFC 9457.
{ .bp-hero__lead }

<div class="bp-hero__badges">
  <span class="bp-badge">Symfony 8.2</span>
  <span class="bp-badge">PHP 8.5</span>
  <span class="bp-badge">FrankenPHP</span>
  <span class="bp-badge">PostgreSQL 16</span>
  <span class="bp-badge">DDD / CQRS</span>
  <span class="bp-badge">RFC 9457</span>
</div>

<div class="bp-hero__actions" markdown>
[Explorer l'architecture](architecture.md){ .bp-btn .bp-btn--primary }
[Référence API OpenAPI](api.md){ .bp-btn .bp-btn--secondary }
</div>
</div>
<!-- markdownlint-enable MD033 MD041 -->

## Explorer le portail

<!-- markdownlint-disable MD033 -->
<div class="grid cards bp-cards" markdown>

- :material-compass-outline:{ .lg .middle } **Architecture**

    ---

    Couches DDD, flux CQRS, événements de domaine et conventions techniques du projet.

    [:octicons-arrow-right-24: Vue d'ensemble](architecture.md)

- :material-file-document-outline:{ .lg .middle } **ADRs**

    ---

    Décisions d'architecture documentées : RFC 9457, DBAL 4, CQRS, Result, Docs-as-Code, listings paginés, autorisation hybride, snapshots et entretiens.

    [:octicons-arrow-right-24: ADR-0001 à ADR-0009](adr/0001-api-error-handling-rfc-9457.md)

- :material-domain:{ .lg .middle } **Domaine métier**

    ---

    Référence par Bounded Context : invariants, commandes, requêtes, événements et erreurs.

    [:octicons-arrow-right-24: Shared](domain/shared.md) · [:octicons-arrow-right-24: User](domain/user.md) · [:octicons-arrow-right-24: QuestionCatalog](domain/question-catalog.md) · [:octicons-arrow-right-24: Interview](domain/interview.md)

- :material-book-open-variant:{ .lg .middle } **Guides & Outillage**

    ---

    Playbook des listings paginés, worktrees Git isolés, mocks WireMock, tests de contrat Pact et tableau de bord QA.

    [:octicons-arrow-right-24: Listings paginés](guides/listings.md) · [:octicons-arrow-right-24: Worktrees Git](guides/worktrees.md) · [:octicons-arrow-right-24: Mocks et contrats](guides/mock-and-contracts.md) · [:octicons-arrow-right-24: Rapport QA](guides/qa-report.md)

- :material-robot-outline:{ .lg .middle } **IA & Agents**

    ---

    Processus de développement assisté par l'IA, agents et skills du projet, automatisations GitHub App et retours d'expérience `/swarm`.

    [:octicons-arrow-right-24: Processus IA](ai/development-process.md) · [:octicons-arrow-right-24: Agents et skills](ai/agents.md) · [:octicons-arrow-right-24: GitHub App](ai/github-app-automations.md) · [:octicons-arrow-right-24: /swarm](ai/swarm.md)

- :material-api:{ .lg .middle } **Référence API**

    ---

    Explorateur interactif généré à partir du schéma OpenAPI exporté depuis Symfony.

    [:octicons-arrow-right-24: Ouvrir la référence API](api.md)

</div>
<!-- markdownlint-enable MD033 -->

## Contrats générés depuis le code

Les contrats techniques ne sont pas dupliqués manuellement dans le Markdown :

- **OpenAPI** : exposé en local sur `/api/doc.json` (`castor sf nelmio:apidoc:dump --format=json`), exporté en `openapi.json` lors du build (`castor docs:build`) et consultable dans la page [Référence API](api.md).
- **Catalogue d'erreurs RFC 9457** : exposé en local sur `/problems` et `/problems/{slug}`.
- **Contrats inter-services** : tests Pact dans `tests/Contract/` et stubs WireMock dans `mocks/`.
