---
name: symfony-tests
description: >-
  Écrit et exécute les tests unitaires, d'intégration et fonctionnels PHPUnit,
  les tests de contrat Pact, les stubs WireMock et les tests de mutation
  Infection pour ce projet Symfony. À utiliser pour reproduire des bugs,
  ajouter de la couverture de tests, mettre à jour des contrats API ou tuer des
  mutants survivants.
---

# Symfony Tests et Contrats

Ce skill crée, met à jour et exécute les suites de tests du projet dans
`tests/` ainsi que les définitions de mocks dans `mocks/`.

## Stratégie de test

1. **Corrections de bug** : écrire un test minimal en échec qui reproduit le
   bug signalé avant toute modification du code de production. Confirmer qu'il
   échoue pour la raison attendue.
2. **Tests unitaires** (`tests/Unit/`) :
   - Tester les entités Domain, Value Objects (chemins succès et erreur de
     `Result`), Domain Events et handlers Application en isolation sans
     démarrer le kernel Symfony.
3. **Tests d'intégration et fonctionnels** (`tests/Integration/`,
   `tests/Functional/`) :
   - Étendre `KernelTestCase` pour les services, repositories, types
     personnalisés Doctrine et handlers Messenger.
   - Étendre `WebTestCase` pour les endpoints HTTP, la validation de payloads,
     les codes de statut et les réponses RFC 9457 `application/problem+json`.
   - Utiliser les helpers de test Symfony décrits dans `AGENTS.md` :
     - `$client->loginUser($user)` pour les requêtes authentifiées.
     - `MessengerAssertionsTrait` et `consumeQueuedMessages()` pour vérifier
       les commandes asynchrones et événements de domaine.
     - `ClockSensitiveTrait::mockTime()` pour les comportements dépendant du
       temps.
     - `#[UseRecord]` pour enregistrer et rejouer des échanges HTTP externes.
4. **Tests de contrat et mocks (Pact et WireMock)** :
   - Lire `docs/mock-and-contracts.md` avant de modifier des contrats ou mocks.
   - Mettre à jour les tests Pact consumer ou provider lorsque des payloads
     API, codes de statut ou états provider (`/_pact/provider-states`) changent.
   - Mettre à jour les mappings WireMock dans `mocks/` lorsque les stubs de
     services externes changent.

## Commandes (Castor)

Exécutez toutes les commandes de test via Castor afin d'utiliser
l'environnement Docker isolé et la base de données de test :

- Suite PHPUnit complète : `castor test`
- Fichier ou filtre PHPUnit ciblé : `castor test -- tests/Unit/...` ou
  `castor test -- --filter=<TestName>`
- Tests Pact consumer : `castor pact:consumer`
- Vérification Pact provider : `castor pact:provider`
- Cycle de vie WireMock : `castor mock:up` / `castor mock:down`
- Tests de mutation : `castor infection`

## Vérification avant passage de relais

1. Confirmer que tous les tests PHPUnit nouveaux et existants passent sans
   introduire involontairement de tests ignorés ou risqués.
2. Lorsque des contrats API HTTP ou externes ont changé, exécuter la suite Pact
   correspondante.
3. Ne pas exécuter `castor infection` après chaque petite modification. Lancer
   `castor infection` uniquement sur demande explicite ou comme vérification
   finale sur la logique domaine critique, et tuer les mutants survivants en
   renforçant les assertions plutôt qu'en ajoutant des tests redondants.
4. Faire un retour à l'orchestrateur avec :
   - Les fichiers de test créés ou mis à jour.
   - Les commandes exactes exécutées et les compteurs de succès/échecs.
   - Les mutants survivants ou écarts de contrat éventuels.
