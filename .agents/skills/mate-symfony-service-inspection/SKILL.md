---
name: mate-symfony-service-inspection
description: Diagnostique un problème d'injection de dépendances ou de câblage Symfony, un service introuvable, une mauvaise implémentation injectée, un tag autoconfiguré non appliqué ou une factory/un décorateur qui ne fait pas ce qui est attendu. À utiliser pour les bugs de conteneur/configuration, pas pour les erreurs de requête à l'exécution (profiler), les tendances de logs (log investigation) ni une extension PHP manquante cassant l'outil (php environment check).
---

# Inspection des services

Lit le conteneur DI compilé via le CLI de Mate, à partir du fichier `*DebugContainer.xml`. Deux outils :

- `symfony-services` (options `query`, `tag`, `limit`) : `query` effectue une recherche partielle insensible à la casse sur l'id de service OU la classe ; `tag` attend un nom de tag exact. Retourne `{services: {id => class}, count, truncated}`. `count` indique le nombre total de correspondances avant troncature, `truncated` indique si `limit` (100 par défaut) en a masqué. Affinez le filtre plutôt que d'augmenter `limit`.
- `symfony-service-detail --id=<id exact>` : détail complet d'un service, `{id, class, public, synthetic, lazy, shared, abstract, autowired, autoconfigured, tags, calls, arguments, factory?}`. L'identifiant doit être exact.

Les deux commandes acceptent `--format` : `json` pour parser le résultat, `toon` (lorsque `helgesverre/toon` est installé) pour une empreinte de contexte minimale. La carte des services peut être volumineuse : filtrez-la plutôt que de tout afficher.

## Workflow

1. Localisez les candidats avec `symfony-services`, filtré. Ne dumpez jamais tout le conteneur.
   - Par classe ou interface : `vendor/bin/mate tools:call symfony-services --query=MailerInterface`
   - Par fragment d'id : `--query=app.handler`
   - Par tag, pour voir qui participe à un hook : `vendor/bin/mate tools:call symfony-services --tag=kernel.event_listener`
2. Prenez l'id exact dans cette carte et lisez-le : `vendor/bin/mate tools:call symfony-service-detail --id=App\\Mailer\\Mailer`.
3. Interprétez selon les symptômes ci-dessous.

## Lecture

- **Mauvaise implémentation injectée :** interrogez l'interface. Chaque id mappant vers une classe est un candidat. Celui qui est câblé est généralement l'alias dont l'id correspond au FQCN de l'interface. Les alias sont résolus automatiquement : demander l'id de l'alias retourne la classe cible, ses tags et ses appels, donc `detail` sur l'id de l'interface montre la classe concrète réellement injectée.
- **Tag non appliqué (listener/subscriber/extension silencieux) :** appelez `detail` sur le service et vérifiez `tags`. Si le tag attendu est absent, l'autoconfiguration ne s'est pas déclenchée : `autoconfigured: false` l'indique directement, sinon la classe n'implémente pas l'interface ou l'attribut attendu. Chaque entrée de tag porte ses attributs (`event`, `priority`, `method`, ...) ; un listener lié au mauvais `event` ou à la mauvaise `priority` est une cause fréquente.
- **Classe dans un glob de ressources mais non enregistrée comme attendu :** appelez `detail` sur le FQCN. Les drapeaux booléens sont les valeurs effectives de la définition compilée, identiques à celles de `debug:container <id>` (`synthetic: true` signifie que l'objet est injecté à l'exécution, ex. `kernel`, donc aucun câblage de classe à inspecter). `abstract: true` avec un tag `container.excluded` signifie que le conteneur conserve un espace réservé au lieu d'un service. Lorsque le tag a une `source`, elle précise la cause : `in "config/services.yaml"` désigne le fichier dont le glob a ignoré la classe, soit via son motif `exclude`, soit parce que la classe porte `#[Exclude]` ou un `#[When]` non correspondant ; `because the class is abstract` et `by tag "..."` sont explicites. Pour vérifier une classe, utilisez `symfony-services --tag=container.excluded --query=<class>` ; la liste non filtrée est coupée à `limit`.
- **Surprise constructeur/factory :** `factory` (présent uniquement si défini) vaut `Class::method`, indiquant que l'objet est construit par une factory et non par `new`. `calls` liste les méthodes d'injection par setter appelées après construction. Une dépendance nulle à l'exécution vient souvent d'un appel setter manquant ici.
- **Ce qui est réellement câblé :** `arguments` est la liste des arguments du constructeur dans l'ordre de déclaration, chacun sous forme `{name, type, value}`.
  - `type: service` : `value` est l'id du service référencé. Passez-le directement à `--id=` pour descendre d'un niveau.
  - `type: collection` : `value` est une liste imbriquée de même forme. C'est là que réside une liste de collaborateurs, qui répond généralement à « lesquels sont enregistrés » : **les middlewares d'un bus Messenger**, les handlers d'une chaîne, les services encapsulés d'un décorateur.
  - `type: scalar` : un littéral, ou une description comme `all services tagged "app.plugin"` pour un itérateur tagué.
  - `name` provient de la signature du constructeur (ou de la méthode factory). Un nom comme `#3` signifie que la position n'a pas pu être associée à un paramètre : la classe n'est pas chargeable, ou elle est construite par un service factory sans classe enregistrée.
  - `value: ***REDACTED***` signifie que le nom du paramètre ressemblait à un secret (`key`, `password`, `token`, `secret`, `auth`, `dsn`, `url`, …) **ou** que le paramètre n'a pas pu être identifié. Les ids de services et les collections ne sont jamais masqués, le câblage reste donc lisible. Si vous avez besoin du littéral, lisez la configuration qui le définit plutôt que cet outil.

## Cas d'échec

- `symfony-service-detail` échoue avec « Service ... not found » : l'id n'est pas exact. Les ids sont sensibles à la casse et un point en tête est supprimé (`.inner` est stocké en `inner`). Relancez `symfony-services` avec un fragment pour copier le vrai id. Un service peut exister tout en étant privé ; il apparaît quand même ici.
- L'un des outils échoue avec « No compiled container found » : le dump n'existe qu'après compilation du conteneur. Préchauffez-le (`bin/console cache:warmup`, ou démarrez l'application une fois) dans l'environnement inspecté, puis réessayez. Une carte `services` vide avec `count: 0` signifie autre chose : le filtre n'a rien trouvé. Si un cache chaud ne retourne toujours rien, l'analyse échoue peut-être faute de `simplexml` ; confirmez l'environnement avec php environment check.
- `arguments` est vide pour un service qui n'en prend aucun, et pour un service synthétique il n'y a rien à lire. Il est également vide pour toute dépendance injectée par setter : vérifiez `calls`.
- Lit le premier environnement trouvé parmi dev/test/prod. Si vous cherchez un câblage spécifique à un environnement, assurez-vous que le conteneur de cet environnement a été compilé, sinon vous lisez dev.
