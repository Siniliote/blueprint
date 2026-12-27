# Documentation Blueprint

Documentation de référence de l'application Blueprint (Symfony 8.2, PHP 8.5, FrankenPHP, PostgreSQL 16, DDD et CQRS), maintenue selon [ADR-0005 : Documentation continue (Docs-as-Code)](adr/0005-documentation-continue-docs-as-code.md).

## Points d'entrée

- **Architecture** : [Vue d'ensemble](architecture.md) et décisions d'architecture dans `docs/adr/`.
- **Domaine** : [Bounded Context User](domain/user.md) (référence des règles métier, commandes, requêtes, événements et erreurs RFC 9457).
- **Guides et outillage** : [Mocks et contrats](mock-and-contracts.md), [Rapport QA](qa-report.md), [Worktrees Git](worktrees.md), [Swarm](swarm.md).

## Contrats générés depuis le code

Les contrats techniques ne sont pas dupliqués manuellement dans le Markdown :

- **OpenAPI** : exposé en local sur `/api/doc.json` (`castor sf nelmio:apidoc:dump --format=json`) et exporté en `openapi.json` dans l'artefact de build du portail (`castor docs:build`).
- **Catalogue d'erreurs RFC 9457** : exposé en local sur `/problems` et `/problems/{slug}`.
- **Contrats inter-services** : tests Pact dans `tests/Contract/` et stubs WireMock dans `mocks/`.
