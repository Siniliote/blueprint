---
name: symfony-qa
description: >-
  Exécute et résout l'analyse statique, les standards de code, les règles
  d'architecture, les linters Symfony et la validation du schéma Doctrine via
  Castor. À utiliser après des modifications de code pour vérifier la
  conformité avant la revue de code.
---

# Symfony QA et analyse statique

Ce skill exécute les portes qualité du dépôt via Castor, corrige les problèmes
mécaniques sans risque (style de code, annotations de types simples pour
l'analyse statique) et remonte les erreurs structurelles ou comportementales à
l'orchestrateur.

## Vérifications qualité

Séparez la boucle d'itération rapide de la boucle CI complète. Ne lancez pas
Infection, `composer-unused`, la couverture Xdebug ni Pact après chaque petite
modification.

### Boucle rapide (par défaut après modification de code)

Exécutez `castor qa:fast` (alias `castor qa-fast`) pour corriger
automatiquement le formatage et exécuter les vérifications déterministes en une
passe, ou lancez les vérifications individuellement dans l'ordre de retour le
plus rapide :

1. **Style de code** (`.php-cs-fixer.dist.php`) :
   - Correction automatique : `castor cs-fix`
   - Vérification seule : `castor cs`
2. **Analyse statique** (`phpstan.dist.neon`, niveau max avec Symfony,
   Doctrine, PHPUnit, strict rules, détecteur de code mort, appels interdits et
   règles de complexité Symplify) :
   - `castor phpstan`
3. **Frontières architecturales** (`phparkitect.php`) :
   - `castor arkitect`
4. **Linters Symfony et schéma Doctrine** :
   - `castor lint` (exécute `lint:container`, `lint:yaml`, `lint:twig` et
     `doctrine:schema:validate`)
5. **Exécution PHPUnit rapide** (sans couverture Xdebug) :
   - `castor test`
6. **Documentation (lint Markdown et liens internes)** :
   - `castor docs:check` (inclus dans `castor qa:fast`)
7. **Vérification du dump OpenAPI** (uniquement si des routes ou payloads API
   ont changé) :
   - `castor sf nelmio:apidoc:dump --no-interaction > /dev/null`
8. **Inspection des tags DI** (uniquement si un nouveau tag ou `_instanceof` a
   été introduit ou modifié) :
   - `castor sf debug:container --tag=<tag>` (vérifier l'absence de doublon de
     tag et la présence de tous les services attendus)

### Boucle CI complète (avant merge ou sur demande explicite uniquement)

Exécutez `castor qa` (alias `castor qa-ci`) uniquement comme porte finale avant
l'ouverture d'une PR, le merge d'une fonctionnalité ou lorsque l'utilisateur
demande explicitement la suite complète (inclut la couverture Xdebug, la
vérification Pact consumer/provider, les tests de mutation Infection et la
génération du rapport `build/qa/`).

## Corriger ou escalader

- **Corriger directement** :
  - Violations de formatage via `castor cs-fix`.
  - Annotations PHPDoc ou génériques mineures requises par PHPStan qui ne
    modifient ni le comportement runtime ni les contrats publics.
- **Escalader à l'orchestrateur** (ne pas contourner silencieusement) :
  - Violations de frontières `PHPArkitect` (nécessitent `symfony-developer` ou
    `symfony-architect` pour déplacer ou découpler des classes).
  - Erreurs PHPStan révélant des bugs logiques, des vérifications null
    manquantes ou des contrats de retour erronés.
  - Écarts `doctrine:schema:validate` nécessitant une nouvelle migration.
  - Échecs PHPUnit, Pact ou Infection.
  - Ne jamais masquer d'erreurs PHPStan avec `@phpstan-ignore` sauf issue
    upstream documentée, et ne jamais affaiblir les règles dans
    `phpstan.dist.neon` ou `phparkitect.php`.

## Vérification avant passage de relais

Faites un retour à l'orchestrateur avec un tableau concis indiquant chaque
vérification (`cs`, `phpstan`, `arkitect`, `lint`, `docs`, `test`/`qa`), son
statut (`PASS` ou `FAIL`), les corrections mécaniques appliquées et la sortie
d'erreur exacte pour les échecs à renvoyer à un autre agent.
