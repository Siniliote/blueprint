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

    Décisions d'architecture documentées : RFC 9457, DBAL 4, CQRS, Result, Docs-as-Code, listings paginés et autorisation hybride.

    [:octicons-arrow-right-24: ADR-0001 à ADR-0007](adr/0001-api-error-handling-rfc-9457.md)

- :material-domain:{ .lg .middle } **Domaine métier**

    ---

    Référence par Bounded Context : invariants, commandes, requêtes, événements et erreurs.

    [:octicons-arrow-right-24: Noyau Shared](domain/shared.md) · [:octicons-arrow-right-24: Bounded Context User](domain/user.md)

- :material-book-open-variant:{ .lg .middle } **Guides**

    ---

    Processus de développement IA, authentification GitHub App des automatisations, agents et skills du projet, playbook des listings paginés et travail en parallèle avec les worktrees Git isolés.

    [:octicons-arrow-right-24: Processus IA](ai-development-process.md) · [:octicons-arrow-right-24: GitHub App automations](github-app-automations.md) · [:octicons-arrow-right-24: Agents](agents.md) · [:octicons-arrow-right-24: Listings paginés](listings.md) · [:octicons-arrow-right-24: Worktrees Git](worktrees.md)

- :material-wrench-outline:{ .lg .middle } **Outillage**

    ---

    Mocks isolés WireMock, tests de contrat Pact et génération du tableau de bord QA.

    [:octicons-arrow-right-24: Mocks et contrats](mock-and-contracts.md) · [:octicons-arrow-right-24: Rapport QA](qa-report.md)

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
