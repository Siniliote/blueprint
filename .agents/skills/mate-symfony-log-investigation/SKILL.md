---
name: mate-symfony-log-investigation
description: Analyse une erreur ou un comportement dans les fichiers de logs Monolog lorsqu'il n'y a pas de profil unique à lire, ou pour suivre un phénomène dans le temps ou sur plusieurs requêtes. À utiliser pour « quand cela a-t-il commencé », « à quelle fréquence » ou pour suivre une requête/un utilisateur dans les logs. Pour une requête connue qui possède encore un profil, préférez profiler debugging.
---

# Investigation des logs

Lit les fichiers Monolog via le CLI de Mate. Les entrées reviennent sous la forme `{datetime, channel, level, message, context, extra, source_file, line_number}`. Les clés de contexte sensibles sont masquées dans la sortie tout en restant filtrables lors des recherches.

- `monolog-list-files` (option `environment`) : liste les fichiers de logs existants, du plus récent au plus ancien.
- `monolog-list-channels` : noms de canaux distincts (`app`, `security`, `doctrine`, ...). Lit tous les fichiers, donc plus lent ; ignorez-le si vous connaissez déjà le canal.
- `monolog-tail` (`limit`, `level`, `environment`, `channel`) : entrées les plus récentes. Lit UNIQUEMENT le fichier le plus récent.
- `monolog-search` (`term`, `regex`, `level`, `channel`, `environment`, `from`, `to`, `limit`) : recherche dans tous les fichiers. `term` est optionnel ; omettez-le (ou passez une chaîne vide) pour filtrer uniquement par `level`/`channel`/`from`/`to`.
- `monolog-context-search` (`key`, `value`, `level`, `environment`, `limit`) : recherche un champ structuré du contexte. Pas de filtre de canal ni de date ici.

Ces commandes acceptent `--format` : `json` pour parser le résultat, `toon` (lorsque `helgesverre/toon` est installé) pour une empreinte de contexte minimale. Une recherche large retourne beaucoup d'entrées : affinez avec des filtres et un `limit` avant d'élargir le format de sortie.

## Workflow

1. S'orienter : `vendor/bin/mate tools:call monolog-list-files`. Confirmez que l'environnement ciblé est présent et récemment modifié.
2. Dernier état : `vendor/bin/mate tools:call monolog-tail --level=error --limit=50`. Utile pour savoir ce qui vient de casser, rien de plus.
3. Affiner avec la recherche :
   - `vendor/bin/mate tools:call monolog-search --term="Timeout" --level=error`
   - Borner dans le temps : `--from="-1 hour"`, `--from=2026-07-01 --to=2026-07-02`. Toute date parsable par PHP fonctionne.
   - Expression régulière : `vendor/bin/mate tools:call monolog-search --term="user \d+ locked" --regex`. Un motif nu est encapsulé en `/.../i` ; passez vos propres délimiteurs `/.../` ou `#...#` pour contrôler les ancres et drapeaux.
4. Pivoter sur un champ : une fois un identifiant obtenu (request id, user id, order id), suivez-le avec `vendor/bin/mate tools:call monolog-context-search --key=request_id --value=abc123`. Cela permet de reconstituer une requête ou un utilisateur sur plusieurs lignes.

## Lecture

- Corrélez `channel` + `level` + `datetime`. Le canal indique le sous-système (`doctrine` = BDD, `security` = auth, `request`/`php` = framework), le niveau indique la sévérité, l'horodatage ancre l'événement par rapport à un déploiement ou un incident.
- Un groupe d'erreurs avec le même `message` démarrant à un instant donné marque le début de l'incident. Utilisez cet horodatage comme `--from` pour voir ce qui l'a précédé.
- `source_file` + `line_number` pointent vers le fichier de log, pas vers le code applicatif.

## Cas d'échec

- Aucun résultat : élargissez avant de conclure. Retirez `--level`, élargissez la fenêtre de dates, essayez un `term` plus court ou partiel. `level` correspond exactement (insensible à la casse) ; `WARN` ne correspond pas à `WARNING`.
- Mauvais canal : `--channel` attend un nom exact (insensible à la casse). Exécutez `monolog-list-channels` en cas de doute plutôt que de deviner.
- `monolog-tail` semble vide ou ancien : il ne lit que le fichier le plus récent. L'historique archivé (`prod-2026-07-01.log`) est invisible pour tail ; utilisez `monolog-search` avec une plage de dates.
- Aucun log : l'application écrit peut-être sur stderr/syslog plutôt que dans un fichier, ou le seuil de niveau filtre les entrées avant écriture. Le collecteur `logger` du profiler capture néanmoins les logs par requête même si les fichiers de logs sont vides.
