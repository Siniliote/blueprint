---
name: mate-symfony-dotenv-diagnostics
description: Diagnostique une configuration .env erronée, une variable d'environnement qui semble manquante ou incorrecte, ou un secret suspect présent dans l'environnement ambiant shell/CI plutôt que dans un fichier du projet. À utiliser à la place de `bin/console debug:dotenv`, qui affiche les valeurs secrètes brutes non masquées. Ne pas utiliser pour des bugs de câblage DI/conteneur (service inspection) ni pour une extension PHP manquante cassant un outil (php environment check).
---

# Diagnostics Dotenv

`symfony-dotenv-check` (options `key`, `limit`) indique, pour chaque variable d'environnement déclarée dans les fichiers `.env*` du projet : quel(s) fichier(s) la déclarent, si elle se résout vers une valeur non vide dans le processus CLI de Mate actuellement, et d'où provient réellement cette valeur. Il ne retourne jamais de valeur brute : uniquement `length` (nombre de caractères) et `preview` (masque fixe `x***y` premier/dernier caractère, ou `**` pour 2 caractères ou moins), ainsi qu'une estimation `looks_like_placeholder`.

Sans `key`, il liste toutes les variables trouvées dans les fichiers découverts (`{app_env, files, variables, count, truncated}`). Avec `key`, il vérifie exactement ce nom de variable, même si aucun fichier ne le déclare : c'est le moyen de confirmer qu'un nom vu ailleurs (une ligne de log, une référence `%env(FOO)%` en config) existe réellement, sans demander à Mate de l'afficher.

## Pourquoi éviter `debug:dotenv`

`bin/console debug:dotenv` affiche la valeur complète, résolue et non masquée de chaque variable trouvée, y compris celles qui ne se résolvent que parce que le shell ambiant ou l'environnement CI contient un vrai secret plutôt qu'un fichier du projet. Cet outil supprime ce risque : il fournit la même valeur diagnostique (où la variable est déclarée, si elle se résout) sans jamais exposer de vraie valeur secrète dans la sortie ou la transcription d'un agent.

## Lecture de `state`

- `file` : résolue, et la valeur résolue correspond à ce qu'un fichier du projet déclare. Cas normal attendu.
- `ambient_override` : résolue, déclarée dans un fichier, mais la valeur résolue ne correspond à **aucun** fichier déclaré : la vraie valeur provient de l'extérieur du projet (export shell, secret CI, env Docker, profil global). À vérifier si une surcharge n'était pas attendue.
- `ambient_only` : résolue, mais déclarée dans **aucun** fichier du projet. Accessible uniquement via le paramètre `key` (la liste par défaut n'énumère que les clés déclarées dans les fichiers). C'est le cas d'un vrai secret présent uniquement dans l'environnement ambiant, invisible dans les fichiers `.env*` du projet.
- `declared_empty_in_file` : déclarée dans un fichier, mais la valeur du fichier gagnant est une chaîne vide (ex. `KEY=` laissé vide en attendant une surcharge qui n'a pas eu lieu). C'est un fait sur le contenu du fichier, pas sur le processus courant.
- `declared_not_resolved_in_this_process` : déclarée avec une valeur non vide dans un fichier, mais non résolue dans le processus CLI de Mate. Ce n'est pas forcément une erreur : le processus `bin/mate` de Mate ne charge pas le Dotenv propre à l'application cible ; cet état signifie que la valeur du fichier n'a pas été exportée dans le shell exécutant Mate. Recoupez en lançant l'application si cela vous surprend.
- `not_set` : accessible uniquement via `key` : le nom ne se résout nulle part et n'est déclaré dans aucun fichier.

## Workflow

1. `vendor/bin/mate tools:call symfony-dotenv-check` pour lister tout ce qui est déclaré dans les fichiers `.env*` du projet.
2. Parcourez `state`. `ambient_override` et `ambient_only` sont les deux états à examiner en premier : ils indiquent que la valeur réelle diffère des fichiers du projet.
3. Pour un nom précis déjà suspecté (issu d'un log, d'une référence config ou d'un rapport), vérifiez-le directement : `vendor/bin/mate tools:call symfony-dotenv-check --key=HUGGINGFACE_API_KEY`.
4. Utilisez `length` et `preview` uniquement pour vérifier la forme (vide, valeur factice ou vraie valeur), jamais pour reconstruire la valeur.

## Cas d'échec

- L'outil est totalement absent : `symfony/dotenv` n'est pas installé dans ce projet. C'est une dépendance optionnelle du pont Symfony, enregistrée uniquement si la classe existe.
- `files` affiche `exists: false` pour un fichier candidat : normal pour `.env.local` et `.env.$APP_ENV.local` dans la plupart des installations ; seule l'absence totale de `.env` (ou `.env.dist`) signifie qu'aucune configuration de base n'existe.
- `parseable: false` sur un fichier existant : le fichier contient une syntaxe Dotenv invalide ; corrigez ce fichier avant de vous fier à tout résultat `declared_in` qui en découle.
