# Domaine : [Nom du Bounded Context]

- **Bounded Context** : `src/<Context>/`
- **Statut** : Actif | Exemple | Déprécié
- **ADR liés** : ...

## 1. Périmètre

Décrire en deux ou trois phrases la responsabilité métier de ce Bounded Context
et ce qui reste hors périmètre.

## 2. Agrégats, Value Objects et invariants

| Élément | Type | Règles et invariants vérifiés |
| --- | --- | --- |
| `<Agrégat>` | Entité (`<table>`) | ... |
| `<ValueObject>` | Value Object | ... |

## 3. Commandes, requêtes et événements de domaine

### Commandes (`command.bus`)

- `<Command>` : effet métier et transaction.

### Requêtes (`query.bus`)

- `<Query>` : DTO retourné et critères de lecture.

### Événements de domaine (`event.bus`)

- `<Event>` : moment d'émission et données transportées.

## 4. Endpoints HTTP et contrats

| Méthode et route | Accès | Entrée / Sortie | Codes HTTP |
| --- | --- | --- | --- |
| `GET /api/...` | ... | ... | `200`, `404` |

Les schémas complets sont exposés par `GET /api/doc.json` (`nelmio:apidoc:dump`)
et les contrats inter-services sont vérifiés par Pact (`tests/Contract/`).

## 5. Codes d'erreur RFC 9457

| Code | Slug (`/problems/{slug}`) | Statut HTTP | Condition |
| --- | --- | --- | --- |
| `<code_snake_case>` | `<slug>` | `4xx` | ... |

## 6. Cas limites, persistance et rollback

- Persistance : tables, index, types DBAL personnalisés.
- Cas limites connus : ...
- Rollback / migrations : ...
