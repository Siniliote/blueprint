---
name: symfony-developer
description: >-
  Implémente les fonctionnalités Symfony 8.2 et PHP 8.5 dans les couches
  Domain, Application, Infrastructure et UserInterface selon les conventions
  DDD, CQRS, Doctrine et RFC 9457 du projet. À utiliser pour écrire ou modifier
  du code PHP, de la configuration Symfony, des migrations Doctrine ou des
  endpoints API.
---

# Symfony Developer

Ce skill implémente le code de production dans `src/`, `config/` et
`templates/` selon le plan d'architecture et les règles du dépôt dans
`AGENTS.md`.

## Préparation

1. Lire le prompt de tâche de l'orchestrateur et le plan d'architecture.
2. Inspecter `src/User/` et `src/Shared/` pour reproduire les patterns
   existants plutôt que d'inventer de nouvelles conventions.
3. Vérifier `composer.json` et `symfony.lock` avant de supposer qu'un paquet
   est installé. Préférer les composants Symfony existants aux paquets tiers.
4. Pour configurer des bundles ou composants Symfony, lire
   `config/reference.php` au lieu de deviner les noms d'options, et ne jamais
   définir une option à sa valeur par défaut.

## Règles d'implémentation par couche

### Domain (`src/<Context>/Domain/`)

- Garder `Domain` pur : seuls les attributs `Doctrine\ORM\Mapping` et
  `Symfony\Component\Uid` sont autorisés depuis les namespaces framework/ORM.
- Rendre les Value Objects et Domain Events concrets `final readonly`.
- Étendre `AbstractUid` pour les identifiants UUID v7 et
  `AbstractStringValueObject` pour les Value Objects chaîne.
- Utiliser `App\Shared\Utility\Result` (`ok`, `err`, `combine`) pour la
  validation domaine multi-erreurs.
- Enregistrer les événements de domaine sur les agrégats avec
  `AggregateRoot::record()`.
- Définir les ports repository comme des interfaces nommées `*Repository` dans
  `Domain/Repository/`, et les contrats de listing paginé dans `Domain/Listing/`
  (`*ListProviderInterface`, `*SearchCriteria`, `*SortField`).

### Application (`src/<Context>/Application/`)

- Enregistrer les handlers avec les attributs personnalisés de
  `App\Shared\Application\Bus\Attribute` : `#[AsCommandHandler]`,
  `#[AsQueryHandler]` et `#[AsEventListener]`.
- Garder les handlers exempts de types HTTP, Doctrine ORM/DBAL et
  Infrastructure.
- Implémenter `AsyncCommand` uniquement lorsqu'une exécution asynchrone via le
  transport Messenger Doctrine est requise.
- Retourner des DTOs de lecture (`*View`) depuis les Query handlers simples en
  utilisant des ports finder, et `PaginatedResponse<T>` depuis les handlers
  `Search<Aggregates>QueryHandler` en utilisant `*ListProviderInterface` et
  `DataLoaderInterface` (voir `docs/guides/listings.md`).

### Infrastructure (`src/<Context>/Infrastructure/`)

- Implémenter les interfaces repository Domaine avec Doctrine ORM, les ports
  finder Query avec Doctrine DBAL, et les ports `*ListProviderInterface` dans
  `Persistence/Doctrine/Listing/` avec un `*QueryBuilder` marqué `#[Exclude]`
  étendant `FluentQueryBuilder` (instancié par appel à `search()`).
- Pour les données hors-agrégat d'un listing, implémenter `DataLoaderInterface`
  en DBAL batch en réinitialisant le cache interne en début de `preload()`.
- Enregistrer les types personnalisés Doctrine DBAL 4 avec `#[AsDbalType]` en
  étendant `AbstractValueObjectIdType` ou `AbstractValueObjectStringType`.
- Enregistrer les règles de validation d'entité avec `#[ExtendsValidationFor]`.
- Contribuer aux types d'erreurs RFC 9457 via `ProblemTypeProviderInterface` et
  mapper les exceptions du Bounded Context avec un resolver branché sur
  `ChainProblemResolver`.
- Générer et vérifier les migrations Doctrine lorsque le mapping d'entité
  change.

### UserInterface (`src/<Context>/UserInterface/`)

- Placer les contrôleurs HTTP dans `UserInterface/Http/Controller/` et les
  payloads `final readonly` dans `UserInterface/Http/Payload/`. Pour les
  recherches paginées, suivre la convention plurielle `Search<Aggregates>*` et
  le payload imbriqué `{ query, page, limit, sorting, orderBy }` (`docs/guides/listings.md`).
- Utiliser les attributs PHP (`#[Route]`, `#[IsGranted]`,
  `#[MapRequestPayload]`, `#[MapQueryString]`) au lieu de `json_decode()`
  manuel ou de routage YAML.
- Documenter les endpoints avec les attributs OpenAPI (`NelmioApiDocBundle`)
  pour garder `GET /api/doc.json` à jour.
- Déléguer le travail via `CommandBusInterface` et `QueryBusInterface` ; ne
  jamais injecter de repositories ou de services Doctrine directement dans les
  contrôleurs.

## Synthèse des règles PHPArkitect et `services.yaml`

Sauf modification explicite de l'architecture, cette synthèse évite de relire
`phparkitect.php` et `config/services.yaml` à chaque worker :

1. **`Domain`** : aucune dépendance vers `Application`, `Infrastructure`,
   `UserInterface`, `Symfony` ou `Doctrine` (seules exceptions autorisées :
   `Doctrine\ORM\Mapping` et `Symfony\Component\Uid`).
2. **`Application`** : aucune dépendance vers `Infrastructure`,
   `UserInterface`, `Doctrine\ORM`, `Doctrine\DBAL`, `HttpFoundation`,
   `HttpKernel`, `Controller`, `Messenger`, `Validator` ou
   `DependencyInjection`.
3. **`UserInterface`** : aucune dépendance vers `Infrastructure`,
   `Domain\Repository`, `Doctrine\ORM` ou `Doctrine\DBAL`.
4. **Ports et immutabilité** : `*Repository` dans `Domain/Repository/` et
   `*ListProvider*` dans `Domain/Listing/` sont des interfaces ; les Value
   Objects, Domain Events et `*Handler` Application concrets (hors enums et
   interfaces) sont `final readonly` ; les `*Controller` concrets sont `final`.
5. **Emplacements et isolation** : `*Controller` dans `UserInterface`, commandes
   console dans `UserInterface` ou `Infrastructure`, sous-classes de
   `FluentQueryBuilder` `final` dans `Infrastructure/Persistence/Doctrine/Listing`,
   `Shared\Utility` sans dépendance externe, `Shared\Problem` indépendant de
   HTTP/Doctrine, et isolation stricte entre Bounded Contexts (aucune
   dépendance `Shared -> BC` ni `BC -> autre BC`).
6. **`config/services.yaml`** : les services sont autowirés et autoconfigurés ;
   les exclusions utilisent des globs par sous-namespace (`../src/*/Domain/...`)
   afin qu'un nouveau Bounded Context n'ait pas à éditer ce fichier.

## Configuration Symfony 8.2 et CLI

- Configurer chaque composant sous sa propre clé racine (`messenger:`, `cache:`,
  `validation:`), et non sous `framework:`.
- Dans `config/services.yaml`, éviter les exclusions manuelles par fichier pour
  les Bounded Contexts : utiliser des globs par sous-namespace (par exemple
  `../src/*/Domain/Security/{*Scope,*Node,*ResourceContext}.php`) afin d'éviter
  les collisions lors de développements parallèles.
- Exécuter les commandes Symfony et base de données via Castor afin de
  respecter l'isolation worktree et Docker :
  - `castor sf debug:autowiring <keyword>`
  - `castor sf debug:router`
  - `castor sf doctrine:migrations:diff --no-interaction`
  - `castor migrate`

## Vérification avant passage de relais

1. Regrouper les vérifications par lot cohérent (avant chaque commit atomique),
   et non après chaque micro-modification de fichier.
2. Ne jamais exécuter `castor qa:fast` complet ni `castor qa` dans ce rôle :
   ces portes globales sont réservées au `verifier` et à `symfony-qa`.
3. Exécuter `castor qa:changed` (avec `--base=<ref>` si plusieurs commits de la
   tranche doivent être inclus) pour corriger le formatage, lancer PHPStan sur
   les fichiers PHP modifiés et vérifier les frontières `PHPArkitect` dès qu'un
   fichier sous `api/src/` ou `api/phparkitect.php` change. Ne jamais enchaîner
   `castor cs` en vérification sèche suivi de `castor cs-fix` : lancer
   `castor qa:changed` ou `castor cs-fix` directement.
4. Lorsque des tests existants couvrent le périmètre modifié, exécuter
   uniquement le dossier ou le filtre concerné :
   `castor test -- --no-progress --colors=never <dossier>` (ou
   `--filter=<TestName>`).
5. Limiter les vérifications de conteneur et de schéma Doctrine aux changements
   concernés :
   - `castor sf lint:container` uniquement si `config/` ou des attributs
     d'injection de dépendances (`#[As*]`, `#[Autowire]`, `#[Target]`,
     `#[Exclude]`) ont changé ;
   - `castor sf doctrine:schema:validate --skip-sync` uniquement si des entités
     ou migrations Doctrine ont changé.
6. Confirmer que `git status` et `git diff` contiennent uniquement les
   changements requis pour la tâche.
7. Faire un retour à l'orchestrateur avec :
   - La liste des fichiers créés et modifiés.
   - Les nouvelles routes, messages Messenger, migrations ou types d'erreurs
     RFC 9457.
   - Les commandes de vérification exécutées (`castor qa:changed`, tests
     ciblés) et les hypothèses ou points de suivi pour `symfony-tests` et
     `symfony-qa`.
