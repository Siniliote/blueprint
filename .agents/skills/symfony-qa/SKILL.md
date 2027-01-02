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

Les portes QA globales (`castor qa:fast --no-fix --compact`,
`castor qa:fast --compact` et `castor qa`) sont réservées au `verifier` et à
`symfony-qa`. Les workers d'écriture (`symfony-developer`, `symfony-tests`,
workers `/swarm`) n'exécutent jamais `castor qa:fast` complet : ils regroupent
leurs vérifications par lot cohérent avant chaque commit atomique via
`castor qa:changed` et
`castor test -- --no-progress --colors=never <dossier>` (ou
`--filter=<TestName>`).

Séparez la porte rapide globale de la boucle CI complète. Ne lancez pas
Infection, la couverture PCOV ni Pact après chaque petite modification.

### Porte rapide globale (réservée au `verifier` et à `symfony-qa`)

- **En lecture seule (`verifier` en mode `/swarm` ou audit sans modification)** :
  exécutez `castor qa:fast --no-fix --compact` (alias `castor qa-fast`).
- **Avec correction mécanique de formatage (`symfony-qa` en écriture)** :
  exécutez `castor qa:fast --compact` directement, sans exécuter `castor cs` en
  vérification sèche au préalable.
- **Comportement du mode `--compact`** (options disponibles : `--no-fix`,
  `--no-test`, `--no-docs`, `--compact`) :
  - silencieux sur succès (`quiet-on-pass`) : affiche une seule ligne de
    synthèse, par exemple
    `PASS cs (0.7s) | phpstan (1.4s) | arkitect (0.7s) | lint 5/5 (1.8s) | docs 2/2 (2.9s) | phpunit 549/549 (10.5s)`
    (ou `cs-fix` sans `--no-fix`) ;
  - arrêt immédiat au premier outil en échec (`fail-fast`) avec la sortie
    complète nettoyée sans ANSI de ce seul outil (`--error-format=raw` sur
    PHPStan, `--no-progress --colors=never` sur PHPUnit).

En cas de diagnostic ciblé ou de reprise après une correction mécanique,
exécutez uniquement l'outil concerné :

1. **Vérification incrémentale des fichiers PHP modifiés** (`castor qa:changed`,
   alias `castor qa-changed`, options `--base=<ref>` et `--no-fix`) :
   - exécute `php-cs-fixer fix --path-mode=intersection --show-progress=none`
     (ou `check --diff` avec `--no-fix`),
     `phpstan analyse --no-progress --error-format=raw` sur le périmètre
     `phpstan.dist.neon`, puis `phparkitect check --no-ansi` lorsqu'un fichier
     sous `api/src/` ou `api/phparkitect.php` est modifié (`PASS ...` ou
     `SKIP qa:changed (no modified PHP files)` sur succès, `fail-fast` sur
     échec).
2. **Style de code** (`.php-cs-fixer.dist.php`) :
   - Correction directe : `castor cs-fix` (ne pas enchaîner `castor cs` en
     vérification sèche suivi de `castor cs-fix`).
   - Vérification seule (lecture seule uniquement) : `castor cs`.
3. **Analyse statique** (`phpstan.dist.neon`, niveau max avec Symfony,
   Doctrine, PHPUnit, strict rules, détecteur de code mort, appels interdits et
   règles de complexité Symplify) :
   - `castor phpstan`
4. **Frontières architecturales** (`phparkitect.php`) :
   - `castor arkitect`
5. **Linters Symfony, OpenAPI et schéma Doctrine** :
   - `castor lint` (exécute les 5 contrôles de `scripts/qa-lint.sh` :
     `lint:container`, `lint:yaml`, `lint:twig`, `openapi:dump` et
     `doctrine:schema:validate --skip-sync`).
   - En exécution isolée, limiter `castor sf lint:container` aux changements
     touchant `config/` ou les attributs DI, et
     `castor sf doctrine:schema:validate --skip-sync` aux changements touchant
     les entités ou migrations Doctrine.
6. **Exécution PHPUnit rapide** (sans couverture PCOV) :
   - `castor test -- --no-progress --colors=never` (ou ciblé sur `<dossier>` ou
     `--filter=<TestName>`).
7. **Documentation (lint Markdown et liens internes)** :
   - `castor docs:check` (inclus dans `castor qa:fast`).
8. **Vérification du dump OpenAPI** (uniquement si des routes ou payloads API
   ont changé) :
   - `castor sf nelmio:apidoc:dump --no-interaction > /dev/null`
9. **Inspection des tags DI** (uniquement si un nouveau tag ou `_instanceof` a
   été introduit ou modifié) :
   - `castor sf debug:container --tag=<tag>` (vérifier l'absence de doublon de
     tag et la présence de tous les services attendus)

### Boucle CI complète (réservée au `verifier` et à `symfony-qa`, avant merge ou sur demande explicite)

Exécutez `castor qa` (alias `castor qa-ci`) uniquement comme porte finale avant
l'ouverture d'une PR, le merge d'une fonctionnalité ou lorsque l'utilisateur
demande explicitement la suite complète (inclut la couverture PCOV, la
vérification Pact consumer/provider, les tests de mutation Infection et la
génération du rapport `build/qa/`, avec synthèse dans `build/qa/summary.json`).

## Corriger ou escalader

- **Corriger directement** (en mode écriture uniquement, jamais dans un
  `verifier` en lecture seule) :
  - Violations de formatage via `castor qa:changed` ou `castor cs-fix`
    directement (sans dry-run `castor cs` préalable).
  - Annotations PHPDoc ou génériques mineures requises par PHPStan qui ne
    modifient ni le comportement runtime ni les contrats publics, vérifiées
    avec `castor qa:changed` avant de relancer la porte globale.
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
