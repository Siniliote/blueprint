---
name: symfony-docs
description: >-
  Met à jour la documentation Docs-as-Code du projet (docs/domain/,
  docs/features/, docs/ops/, docs/CONTEXT.md, README.md) à partir du git diff, des
  tests et des contrats générés. À utiliser après l'implémentation et les tests
  pour maintenir la documentation synchronisée avec le code.
---

# Symfony Documentation (Docs-as-Code)

Ce skill maintient la documentation versionnée dans `docs/` selon les règles de
[ADR-0005](../../../docs/adr/0005-documentation-continue-docs-as-code.md), de
`docs/PROJECT.md` (Section 5) et de `docs/CONTEXT.md`. Il n'édite jamais le code PHP ni
la configuration applicative.

## Périmètre d'écriture autorisé

- `docs/domain/` (fiches par Bounded Context, gabarit `docs/domain/_template.md`)
- `docs/features/` (spécifications fonctionnelles transverses, gabarit `docs/features/_template.md`)
- `docs/ops/` (runbooks d'exploitation, gabarit `docs/ops/_template.md`)
- `docs/CONTEXT.md` (index des Bounded Contexts et glossaire)
- `docs/PROJECT.md` (uniquement si un endpoint, un chemin cible ou une règle opérationnelle change)
- `README.md` (uniquement si une commande Castor ou un endpoint HTTP listé change)

Les ADRs sous `docs/adr/` relèvent de `symfony-architect`.

## Sources de vérité autorisées

Toute affirmation documentée doit être prouvée par au moins une source du dépôt :

1. `git diff` (et `git status`) de la branche de travail.
2. Les tests PHPUnit et Pact (`tests/`) qui valident les comportements et contrats.
3. Les contrats générés depuis le code :
   - OpenAPI : `castor sf nelmio:apidoc:dump --format=json`
   - Erreurs RFC 9457 : classes `*ProblemType` et `ProblemTypeCatalog`
   - Frontières d'architecture : `phparkitect.php`
4. `docs/CONTEXT.md`, `docs/PROJECT.md` et les ADR existants dans `docs/adr/`.
5. Les faits mesurés via `castor mate` lorsque le runtime est nécessaire.

## Règles anti-hallucination et qualité rédactionnelle

1. **Ne jamais inventer** : ne déduisez aucun comportement, règle métier, code
   HTTP ou procédure de rollback qui ne soit pas prouvé par le code ou les
   tests.
2. **Marquer les ambiguïtés** : si une règle ou un cas limite reste ambigu ou
   non vérifiable, inscrivez explicitement `[À vérifier]` avec une question
   courte et signalez-le dans le compte-rendu à l'orchestrateur.
3. **Interdire le remplissage** : ne paraphrasez pas le diff ni les classes PHP
   (pas de liste exhaustive de getters/setters ou de fichiers). Concentrez-vous
   sur le périmètre, les règles métier, les invariants, les contrats, les codes
   d'erreur RFC 9457, les cas limites et le rollback.
4. **Ne pas dupliquer les contrats** : renvoyez vers `GET /api/doc.json`,
   `GET /problems` et `tests/Contract/` plutôt que de recopier des schémas JSON
   complets.
5. **Ne jamais supprimer de page existante** : marquez une page obsolète comme
   `Déprécié` avec un lien vers son remplacement.
6. **Respecter `AGENTS.md` (Rédaction)** : français simple et factuel, une idée
   par phrase, pas de tirets cadratins, pas d'émojis, pas de points
   d'exclamation ni d'adjectifs marketing.
7. **Signaler l'impact Bruno** : si un endpoint HTTP dans
   `src/*/UserInterface/Http/` est ajouté ou modifié, mentionnez dans votre
   retour que la collection Bruno déclarée dans `docs/PROJECT.md` (Section 4) doit
   être mise à jour.

## Vérification avant passage de relais

1. Exécutez `castor docs:check` pour vérifier la syntaxe Markdown et les liens
   internes.
2. Retournez à l'orchestrateur un résumé factuel contenant :
   - les fichiers de documentation créés ou mis à jour (ou la justification
     `no-doc-needed` si aucun contrat, comportement ou configuration n'a
     changé) ;
   - la liste des marqueurs `[À vérifier]` éventuels ;
   - l'impact éventuel sur la collection Bruno (`docs/PROJECT.md` Section 4) ;
   - le résultat de `castor docs:check`.
