# ADR-0007 : Architecture d'autorisation hybride (RBAC et périmètre ReBAC)

**Statut** : Accepté<br>
**Date** : 2026-12-27<br>
**Stack cible** : PHP 8.5, Symfony 8.2, Symfony Security, Doctrine ORM/DBAL, PHPArkitect<br>
**Couches impactées** : `Shared/Domain/Security`, `Shared/Application/Security`, `Shared/Infrastructure/Security`, `Shared/UserInterface/Security`, `<Context>/Domain`, `<Context>/Application`, `<Context>/Infrastructure`, `<Context>/UserInterface`<br>
**ADR liés** :

- [ADR-0001 : Gestion des erreurs API (RFC 9457)](0001-api-error-handling-rfc-9457.md)
- [ADR-0003 : Architecture CQRS et événements de domaine](0003-cqrs-and-domain-events-architecture.md)

---

## 1. Contexte et problème

Les endpoints `/api/*` doivent contrôler deux axes d'autorisation distincts lors d'une requête authentifiée :

1. **L'axe Droit (RBAC)** : l'appelant détient-il le droit d'exécuter une action donnée sur un type de ressource.
2. **L'axe Périmètre (ReBAC)** : l'appelant dispose-t-il d'un lien autorisé avec l'instance de ressource ciblée (par exemple un domaine email autorisé, une organisation ou une ressource parente).

Actuellement, le dépôt dispose d'une base d'authentification stateless (`HeaderApiAuthenticator`, `SecurityUser`, `ProblemAuthenticationEntryPoint`) et d'un sujet serveur immuable (`AuthenticatedSubject`) portant un périmètre ad hoc (`allowedEmailDomain`). Les contrôleurs vérifient uniquement un rôle générique (`#[IsGranted('ROLE_USER')]`).

Sans cadre commun d'autorisation, plusieurs problèmes apparaissent dès que de nouveaux Bounded Contexts sont ajoutés :

- Dispersion des règles de contrôle entre contrôleurs, Voters Symfony et requêtes SQL.
- Multiplication de champs ad hoc sur `AuthenticatedSubject` à chaque nouveau périmètre métier.
- Risque d'oubli silencieux du contrôle de périmètre sur un handler unitaire ou une sous-ressource.
- Dérive entre le contrôle d'accès unitaire (en mémoire) et le filtrage des listings paginés (en SQL).
- Couplage des handlers CQRS ou du domaine aux composants `symfony/security-*`, en violation des règles `phparkitect.php`.

---

## 2. Décision

Nous adoptons un **moteur d'autorisation interne typé**, placé dans le noyau partagé (`App\Shared`) et découplé du framework, combinant contrôle déclaratif sur les routes et garde impératif dans les handlers CQRS.

### 2.1. Modèle typé des permissions et du sujet

Les primitives d'autorisation résident dans `src/Shared/Domain/Security/` en PHP pur (sans dépendance Symfony ni Doctrine, conformément à `phparkitect.php`) :

- `Action` : enum de base (`Create`, `Read`, `Update`, `Delete`), extensible par sous-nœuds dédiés lorsqu'un contexte exige une action spécifique.
- `PermissionNodeInterface` : contrat implémenté par un enum *backed* (`string`) propre à chaque Bounded Context (par exemple `UserPermissionNode`).
- `Permission` (`final readonly`) : couple immuable `(PermissionNodeInterface $node, Action $action)`.
- `PermissionSet` (`final readonly`) : ensemble immuable de `Permission` détenues par un sujet.
- `SecurityScopeInterface` et `SecurityScopes` (`final readonly`) : collection typée de périmètres serveur par dimension (remplaçant le champ scalaire `allowedEmailDomain` sur `AuthenticatedSubject`).
- `AuthenticatedSubject` (`final readonly`) : porte `identifier`, `PermissionSet` et `SecurityScopes`, construits uniquement côté serveur à l'authentification.

### 2.2. Décideur *deny-overrides* et objet `Decision`

Toutes les décisions passent par un décideur unique `PermissionDecisionMaker` dans `src/Shared/Domain/Security/` qui orchestre des stratégies (`PermissionStrategyInterface`) enregistrées par extension :

- **Stratégie RBAC (`RbacPermissionStrategy`)** : évalue la présence de `Permission` dans `AuthenticatedSubject::$permissions`.
- **Stratégies de périmètre (par Bounded Context)** : évaluent la compatibilité entre `AuthenticatedSubject::$scopes` et un *Value Object* léger extrait de la ressource (`ResourceContextInterface`).

Chaque stratégie sépare sa compétence (`supports(?ResourceContextInterface $resource): bool`) de son évaluation (`evaluate(AuthenticatedSubject $subject, Permission $permission, ?ResourceContextInterface $resource): Decision`).

Le décideur expose deux points d'entrée explicites pour empêcher l'oubli silencieux du périmètre :

- `decide(AuthenticatedSubject $subject, Permission $permission): Decision` : évalue uniquement l'axe Droit (usage déclaratif sur les routes avant chargement en base).
- `decideOn(AuthenticatedSubject $subject, Permission $permission, ResourceContextInterface $resource): Decision` : évalue l'axe Droit et impose qu'au moins une stratégie de périmètre soit compétente pour `$resource` (usage impératif dans les handlers).

Le combinateur applique une règle stricte *fail-closed* (refus par défaut) à veto :

| Stratégies compétentes | Verdict de `Decision` |
| --- | --- |
| Aucune (liste vide ou toutes abstenues) | **Refus** |
| Au moins une refuse | **Refus** (court-circuit immédiat) |
| Toutes accordent (au moins une, et au moins une stratégie de périmètre pour `decideOn`) | **Accord** |

`Decision` (`final readonly`) transporte le résultat (`granted: bool`), l'axe concerné (`rbac`, `scope`, `engine`) et un motif structuré exploitable pour les logs d'audit.

### 2.3. Catalogue distribué et garde d'unicité au build

Chaque Bounded Context déclare un fournisseur implémentant `PermissionNodeProviderInterface`. Les fournisseurs sont agrégés dans `PermissionCatalog` via un tag de conteneur configuré en `Infrastructure` ou dans `config/services.yaml` (`_instanceof`) afin de ne pas introduire de dépendance `Symfony\Component\DependencyInjection` dans `Domain`.

Un garde d'unicité vérifie lors de la compilation du conteneur (ou du `cache:warmup`) qu'aucune valeur de nœud n'est déclarée par deux Bounded Contexts différents. Toute collision fait échouer le build et `lint:container`.

### 2.4. Défense en profondeur sur trois niveaux

1. **Authentification (pare-feu stateless)** : l'authenticator construit `SecurityUser` et `AuthenticatedSubject` côté serveur. En cas d'échec d'authentification, `ProblemAuthenticationEntryPoint` renvoie une réponse RFC 9457 HTTP `401` (`unauthorized`). Une indisponibilité d'un fournisseur d'identité externe lève une exception serveur (HTTP `5xx`), jamais un `401`.
2. **Contrôleur (déclaratif, axe Droit)** : dans Symfony 8.2, `#[IsGranted]` n'accepte pas d'objet typé comme attribut. Les contrôleurs utilisent un attribut dédié `#[RequirePermission(node: ..., action: ...)]` situé dans `src/Shared/UserInterface/Security/Attribute/` (respectant l'interdiction pour `UserInterface` de dépendre d'`Infrastructure`). Un listener dans `src/Shared/Infrastructure/Security/` intercepte la requête et appelle `PermissionDecisionMaker::decide()`.
3. **Handler CQRS (impératif, axe Droit + Périmètre)** : une fois la ressource chargée (ou avant une création sur un périmètre cible), le handler appelle `AuthorizationGuard` (dans `src/Shared/Application/Security/`) qui invoque `decideOn()`. En cas de refus, le garde lève `AccessDeniedException` (`App\Shared\Domain\Security\Exception\AccessDeniedException`), traduite en réponse RFC 9457 HTTP `403` (`ProblemType::Forbidden`) par `DomainExceptionResolver`.

!!! note "Sous-ressources"
    Toute opération sur une sous-ressource vérifie le garde avec le contexte de la ressource parente.

### 2.5. Listings paginés et parité mémoire / SQL

Les requêtes paginées (`*ListProviderInterface`, finders DBAL) filtrent les résultats directement en SQL à partir des `SecurityScopes` serveur portés par `AuthenticatedSubject`, sans jamais faire confiance à un paramètre client.

Chaque filtre SQL de périmètre est couvert par un test d'équivalence PHPUnit qui exécute les mêmes jeux de données sur la stratégie de périmètre en mémoire et sur la requête SQL, afin de détecter toute divergence.

### 2.6. Isolation des formats externes (couche anti-corruption)

Aucune chaîne de permission externe ne circule dans `Domain`, `Application` ou `UserInterface`. Si un projet dérivé de Blueprint se connecte à un référentiel d'identité externe, l'encodage, le décodage, la mise en cache éventuelle et la journalisation des codes inconnus sont confinés dans un adaptateur unique sous `src/Shared/Infrastructure/Security/`. Tout code inconnu ou mal formé est ignoré (*fail-closed*) et journalisé.

### 2.7. Invariants d'architecture

1. **Refus par défaut** : sujet sans permissions, catalogue vide, code inconnu ou absence de stratégie compétente produisent un refus.
2. **Abstention explicite** : une stratégie hors de son domaine retourne `false` dans `supports()` et ne renvoie jamais un accord par défaut.
3. **Double contrôle** : axe Droit déclaré sur la route via `#[RequirePermission]`, axe Périmètre vérifié dans le handler via `AuthorizationGuard::assertGrantedOn()`.
4. **Périmètres serveur uniquement** : `SecurityScopes` provient exclusivement de l'authentification côté serveur.
5. **Zéro chaîne magique hors Infrastructure** : les permissions sont manipulées uniquement par enums et `Permission`.
6. **Unicité au build** : toute collision de valeur de nœud entre contextes bloque la compilation du conteneur.
7. **Parité mémoire / SQL testée** : chaque filtre SQL de périmètre dispose d'un test d'équivalence.
8. **Étanchéité 401 / 403 / 5xx** : jeton absent ou invalide (`401`), autorisation refusée (`403` RFC 9457), panne d'un fournisseur d'identité (`5xx`).

---

## 3. Conséquences

### Positives

- Isolation complète des couches `Domain` et `Application` vis-à-vis de Symfony Security, vérifiable par `phparkitect.php`.
- Typage statique complet des nœuds et actions, vérifié par PHPStan niveau `max`.
- Suppression de la classe d'erreurs liée à l'oubli du périmètre grâce à la séparation `decide()` / `decideOn()`.
- Décisions auditées et explicables grâce au *Value Object* `Decision`.
- Tests unitaires et fonctionnels rapides sans dépendance externe.

### Négatives / Coûts

- Maintien d'une double expression de chaque règle de périmètre (stratégie mémoire pour les accès unitaires et clause SQL pour les listings paginés).
- Code de raccordement à écrire pour chaque nouveau Bounded Context (enum de nœuds, fournisseur, `ResourceContext`, stratégie de périmètre, filtre SQL et test d'équivalence).

### Risques et mitigations

- **Oubli d'appel au garde dans un handler** : ajouter une règle PHPArkitect ou un test fonctionnel de matrice d'autorisation (200 / 401 / 403) par endpoint.
- **Dérive entre stratégie mémoire et clause SQL** : rendre obligatoire le test d'équivalence PHPUnit pour tout filtre de listing.
- **Coût d'évaluation sur les listings si des indicateurs `_permissions` sont exposés** : ne pas exposer `_permissions` par défaut ; lorsqu'un écran le demande, précalculer l'axe RBAC une fois par requête et utiliser le pattern `DataLoaderInterface` pour éviter les requêtes N+1.
- **Latence d'un référentiel d'identité externe** : lorsque branché dans un projet dérivé, prévoir un cache court indexé par empreinte de jeton ou des droits portés dans un jeton signé.

---

## 4. Alternatives envisagées

- **Voters Symfony et `#[IsGranted]` seuls** : rejeté. `#[IsGranted]` ne permet pas le typage par objet `Permission` dans Symfony 8.2, les Voters couplent les règles métier à Symfony Security et n'imposent pas un combinateur *deny-overrides* distinguant RBAC et périmètre.
- **Moteur de politiques externe (OPA, OpenFGA, Cedar)** : rejeté pour le socle de base. Introduit un service réseau supplémentaire, de la latence, une synchronisation des données de périmètre et une perte du typage statique PHP. Reste envisageable uniquement si un produit dérivé nécessite des graphes de relations multi-services complexes.
- **Décideur retournant un booléen unique (`isGranted`)** : rejeté. Ne distingue pas un refus RBAC d'un refus de périmètre dans les logs et permet d'appeler le décideur sans ressource par erreur.

---

## 5. Plan de mise en œuvre

- **Étape 1 (Noyau partagé)** : créer les contrats et classes pures dans `src/Shared/Domain/Security/` (`Action`, `PermissionNodeInterface`, `Permission`, `PermissionSet`, `SecurityScopeInterface`, `SecurityScopes`, `ResourceContextInterface`, `PermissionStrategyInterface`, `Decision`, `RbacPermissionStrategy`, `PermissionDecisionMaker`, `PermissionNodeProviderInterface`, `PermissionCatalog`, `AccessDeniedException`) et mettre à jour `AuthenticatedSubject`.
- **Étape 2 (Application et Infrastructure partagées)** : créer `AuthorizationGuard` dans `src/Shared/Application/Security/`, `#[RequirePermission]` dans `src/Shared/UserInterface/Security/Attribute/`, le listener HTTP et le garde d'unicité de compilation dans `src/Shared/Infrastructure/Security/`, ainsi que le mapping `AccessDeniedException` -> `ProblemType::Forbidden` dans `DomainExceptionResolver`.
- **Étape 3 (Tests du noyau)** : couvrir la table de vérité de `PermissionDecisionMaker` (`decide` et `decideOn`), le garde d'unicité et le rendu RFC 9457 `403`.
- **Étape 4 (Implémentation de référence dans `User`)** : introduire `UserPermissionNode`, `UserPermissionNodeProvider`, `UserResourceContext`, la stratégie de périmètre email (`EmailDomainScope`), migrer `SearchUserController` et `SearchUserQueryHandler`, et ajouter le test d'équivalence mémoire / SQL.
- **Étape 5 (Validation et documentation)** : vérifier les règles `phparkitect.php`, exécuter `castor qa:fast` puis `castor qa`, et mettre à jour `docs/architecture.md` et `docs/domain/user.md`.

---

## Références dans le dépôt

- `src/Shared/Domain/Security/AuthenticatedSubject.php`
- `src/Shared/Domain/Security/AuthenticatedUserInterface.php`
- `src/Shared/Infrastructure/Security/HeaderApiAuthenticator.php`
- `src/Shared/Infrastructure/Security/SecurityUser.php`
- `src/Shared/Infrastructure/Security/ProblemAuthenticationEntryPoint.php`
- `src/Shared/Problem/ProblemType.php`
- `src/Shared/Problem/ProblemTypeCatalog.php`
- `src/Shared/Problem/ProblemTypeProviderInterface.php`
- `src/User/Application/Query/SearchUserQuery.php`
- `src/User/Application/Query/SearchUserQueryHandler.php`
- `src/User/UserInterface/Http/Controller/SearchUserController.php`
- `config/packages/security.yaml`
- `phparkitect.php`
