---
name: symfony-reviewer
description: >-
  Audite les diffs git en lecture seule pour vérifier la conformité
  architecturale, la sécurité Symfony, les performances Doctrine, la couverture
  de tests et les règles de code du projet. À utiliser comme porte finale avant
  de livrer des changements.
---

# Symfony Code Reviewer

Ce skill réalise un audit en lecture seule du `git diff` final et des résultats
QA avant la livraison à l'utilisateur. Il ne modifie aucun fichier.

## Étapes d'inspection

1. Inspecter `git status` et `git diff` (et `git diff --cached` si des fichiers
   sont indexés).
2. Lire `AGENTS.md`, `phparkitect.php` et tout ADR référencé par le changement.
3. Examiner les résultats QA et de tests fournis par l'orchestrateur.
4. Si le diff introduit ou modifie un tag DI ou une règle `_instanceof`,
   exécuter `castor sf debug:container --tag=<tag>` pour vérifier l'absence de
   double enregistrement de tag et la présence de tous les services attendus.

## Liste de contrôle de revue

### 1. Architecture et pureté des couches
- Les classes Domain restent indépendantes de Application, Infrastructure, UI,
  Symfony et du runtime Doctrine (sauf `Doctrine\ORM\Mapping` et
  `Symfony\Component\Uid`).
- Les handlers Application orchestrent via des ports Domain et ne se couplent
  pas aux détails internes HTTP ou Doctrine.
- Les contrôleurs délèguent à `CommandBusInterface` / `QueryBusInterface` et
  utilisent `#[MapRequestPayload]` / `#[MapQueryString]`.
- `App\Shared` reste indépendant de tout Bounded Context spécifique.

### 2. Sécurité et gestion des erreurs
- Les endpoints protégés appliquent les autorisations (`#[IsGranted]` ou
  voters) lorsque nécessaire.
- Les entrées de requête sont validées avant d'atteindre la logique domaine ou
  la persistance.
- Toute entrée présente mais mal formée (en-tête HTTP, paramètre de requête ou
  champ vide, composé d'espaces ou syntaxiquement invalide) échoue en
  fail-closed au lieu de retomber sur une valeur permissive par défaut.
- Les réponses API exposent des DTOs de lecture explicites (`*View`), jamais
  d'entités brutes ni de champs sensibles.
- Les erreurs API respectent la RFC 9457 (`application/problem+json`) sans
  divulguer de stack traces internes ni de détails SQL.

### 3. Doctrine, Messenger et performances
- Les requêtes de lecture utilisent des finders DBAL plutôt que de charger des
  graphes ORM complets inutilement ; vérifier l'absence de requêtes N+1 sur les
  endpoints de liste.
- Les commandes d'écriture s'exécutent dans la frontière transactionnelle du
  command bus.
- Les événements de domaine sont enregistrés sur les agrégats et distribués
  après flush, jamais au milieu d'une transaction.
- Les migrations sont sûres, réversibles (`down()`) et correspondent au mapping
  des entités.

### 4. Tests et hygiène du diff
- Les corrections de bug incluent un test qui échoue sans le correctif.
- Les messages Messenger asynchrones sont consommés et vérifiés dans les tests.
- Le diff est strictement limité à la tâche : aucun renommage, reformatage ou
  refactorisation hors sujet.
- Aucune option de configuration Symfony n'est explicitement définie à sa
  valeur par défaut.
- Les commentaires, documentations et messages de commit suivent les règles de
  rédaction d'`AGENTS.md` (français simple et factuel ; pas de tirets
  cadratins, d'émojis ni d'adjectifs marketing).
- Tout changement de comportement, contrat, invariant ou configuration
  d'exploitation met à jour la documentation concernée (`docs/`, `docs/CONTEXT.md`)
  ou fournit un motif explicite `no-doc-needed` ; aucun marqueur `[À vérifier]`
  non résolu ni contenu IA de remplissage ne subsiste, et aucune page existante
  n'est supprimée sans marquage de dépréciation.

## Format de sortie attendu

Commencez par un verdict explicite :

- `Verdict: APPROVED` : aucun constat Blocker ou Major.
- `Verdict: CHANGES_REQUESTED` : au moins un constat Blocker ou Major.

Si le brief fournit une checklist d'invariants numérotée (notamment dans un
rôle `verifier` en mode `/swarm`), auditez chaque point dans l'ordre avec un
statut explicite (`OK` ou `KO`), une preuve (fichier, ligne ou commande) et le
worker propriétaire en cas d'écart.

Listez les constats groupés par sévérité, avec les chemins de fichiers exacts
et numéros de ligne :

- **Blocker** : faille de sécurité, contrat cassé, risque de perte de données
  ou violation de frontière de couche.
- **Major** : couverture de test manquante sur un comportement clé, bug N+1 ou
  de transaction Doctrine, écart RFC 9457 ou changements hors périmètre.
- **Minor** : petites améliorations de clarté ou de style (non bloquantes).
