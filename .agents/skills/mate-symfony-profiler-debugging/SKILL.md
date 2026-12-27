---
name: mate-symfony-profiler-debugging
description: Diagnostique une requête Symfony qui a échoué, retourné une erreur (5xx) ou été lente, à l'aide du profiler. À utiliser lorsqu'une requête précise a mal fonctionné et que le profiler est activé (en général en dev). Ne pas utiliser pour les tendances sur plusieurs requêtes dans le temps (log investigation) ni pour les bugs de câblage DI (service inspection).
---

# Débogage via le profiler

Lit le profiler via le CLI de Mate. Deux outils, deux ressources :

- `symfony-profiler-list` filtre les profils (`method`, `url`, `ip`, `statusCode`, `context`, `from`, `to`, `limit`). Du plus récent au plus ancien, donc `--limit=1` donne le dernier. Retourne des résumés avec un `resource_uri` par profil.
- `symfony-profiler-get --token=<t>` retourne les métadonnées d'un profil. Il ne liste PAS les collecteurs.
- `symfony-profiler://profile/{token}` liste les collecteurs effectivement présents dans ce profil, chacun avec son URI.
- `symfony-profiler://profile/{token}/{collector}` retourne ce collecteur sous la forme `{name, data, summary}`. `summary` est la vue de triage, `data` le détail complet.

Ces commandes acceptent `--format` : `json` pour parser le résultat, `toon` (lorsque `helgesverre/toon` est installé) pour une empreinte de contexte minimale. Sur un gros profil, préférez l'un de ces formats au rendu texte par défaut.

## Workflow

1. Trouver le profil. Ne parcourez pas tous les profils.
   - Erreur : `vendor/bin/mate tools:call symfony-profiler-list --statusCode=500 --limit=5`
   - URL connue : `--url=/checkout`. Dernière requête : `--limit=1`.
2. `vendor/bin/mate resources:read symfony-profiler://profile/<token>` pour voir quels collecteurs existent. Les applications diffèrent ; ne lisez que ce qui est présent.
3. Lisez les collecteurs dans l'ordre de diagnostic, pas tous en bloc.

## Ordre de lecture

Adaptez selon le symptôme.

**Erreur (5xx / exception) :** lisez `exception` en premier.
`data.class`, `message` (secrets nettoyés), `file`, `line` et `trace` (10 premières frames) donnent la cause. Si `has_exception` vaut false sur une réponse en erreur, l'échec est en amont : vérifiez `request` pour le statut et `logger` pour ce qui a été journalisé.

**Lente mais réussie :** ignorez `exception`, passez à `time`, puis `db`, puis `memory`.
- `time` : `duration_ms` est la durée totale. Les `events` sont triés du plus lent au plus rapide avec une `category` (ex. `doctrine`, `template`, `controller`) qui indique quel sous-système a consommé le temps. Cette catégorie détermine le collecteur suivant.
- `db` : `query_count` plus `summary.duplicate_query_count`. Les `queries` sont groupées par SQL identique, triées par `total_time_ms`. Un problème N+1 apparaît comme une entrée groupée avec un `count` élevé (même requête exécutée en boucle) ou un `duplicate_query_count` élevé. Une requête isolée lente montre un `avg_time_ms` élevé. `sample_params` indique les paramètres liés. La liste groupée est plafonnée à 50 (`queries_truncated`).
- `memory` : `usage_percent` par rapport à la limite. Pertinent uniquement si la requête est lourde ou dépasse la mémoire (OOM).

**Mauvaise sortie / mauvaise entrée :** lisez `request`.
`summary` contient `method`, `path`, `route`, `status_code`, `content_type`. `data` contient les sacs nettoyés (`request_query`, `request_request`, `request_headers`, `session_attributes`). Les valeurs sensibles, le corps brut et la commande curl sont masqués ou omis par conception.

**Relier une ligne de log à la requête :** `logger` fournit `error_count` / `warning_count` / `deprecation_count` et les `logs` propres à la requête (`message`, `level`, `channel`, `context` ; plafonnés à 100). Utilisez-le pour voir exactement ce que le code a journalisé pendant cette requête.

Les autres collecteurs présents dans le profil (`router`, `security`, `twig`, ...) sont lisibles via la même forme d'URI ; ils retournent des dumps bruts plutôt qu'une vue filtrée.

## Cas d'échec

- `symfony-profiler-list` ne retourne aucun profil : le profiler est désactivé (non actif ou en prod), ou aucune requête n'a été reçue depuis sa purge. Basculez sur log investigation.
- `symfony-profiler-get` sur un token expiré ou erroné échoue avec « Profile ... not found ». Relistez pour obtenir un token actif ; les tokens changent lorsque le stockage du profiler est purgé.
- Une URI de collecteur retourne `{"error": ...}` au lieu de données : ce collecteur est absent de ce profil ou le nom est incorrect. Relisez `symfony-profiler://profile/{token}` pour les noms exacts.
- La requête en échec était une sous-requête : le profil possède un `parent_token` / `parent_profile`. La vraie exception se trouve souvent sur le parent plutôt que sur le fragment.
