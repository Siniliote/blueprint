---
name: mate-system-information
description: >-
  Détermine quelles versions de dépendances sont réellement installées, à partir
  de composer show et composer.lock, lors du diagnostic d'un comportement lié à
  une version (méthode, argument ou classe absente de la version réellement
  exécutée). Pour le runtime PHP lui-même (version, OS, extensions chargées),
  utilisez plutôt le skill php-environment-check.
---

# Informations système

Utilisez ce skill lorsqu'un problème peut dépendre des **versions de dépendances
installées** plutôt que du code : un bug ressemblant à un décalage de version,
une méthode, un argument ou une classe absente de la release effectivement
installée.

## Capacités

| Besoin | Utiliser |
|---|---|
| Version PHP, OS, famille d'OS, extensions chargées | skill `php-environment-check` |
| Version installée d'un paquet | `composer show <vendor/package>` |
| Versions installées d'une famille de paquets | `composer show '<vendor>/<prefix>*'` |
| Référence faisant foi pour chaque version installée | `composer.lock` (`packages` / `packages-dev`) |

Le skill `php-environment-check` rapporte uniquement le runtime ; il ne retourne
**pas** les versions de paquets. Utilisez Composer pour cela.

## Résoudre les versions de paquets

`composer.json` déclare des *contraintes* (ce qui est autorisé) ; `composer.lock`
enregistre ce qui est *réellement installé*. Pour savoir ce qui s'exécute
vraiment, fiez-vous au fichier lock, pas à la contrainte.

- **Un paquet :** `composer show symfony/console` -> version installée et détails.
- **Une famille :** `composer show 'symfony/ai-*'` -> chaque paquet correspondant et sa version.
- **Exploitable par machine :** `composer show --format=json symfony/console`.
- **Sans binaire Composer, ou pour lire l'enregistrement brut :** cherchez le
  paquet par `name` sous `packages` dans `composer.lock` et lisez son champ
  `version`, sans charger tout le fichier lock dans le contexte.

Note monorepo / dépôt par chemin : les paquets liés localement (par exemple des
liens symboliques `symfony/ai-*`) affichent `dev-main` ou une référence de
chemin au lieu d'un tag semver ; il s'agit de la copie de travail, pas d'une
release publiée.

## Diagnostiquer un décalage de version

1. Identifiez le paquet derrière l'API en échec ; le namespace y correspond
   généralement (`Symfony\Component\Console\…` -> `symfony/console`).
2. Lisez la version **installée** avec `composer show <package>` (ou depuis
   `composer.lock`).
3. Comparez-la à la version attendue par le code : une méthode ou un argument
   ajouté dans une version mineure plus récente, ou supprimé/renommé dans une
   majeure plus récente, est la signature classique.
4. Rapportez l'écart précisément : nommez le paquet, la version installée et la
   version requise : *« symfony/console est en 6.4 (installée), mais le code
   appelle une API 7.1. »*

## Règles

- Utilisez `composer show` en premier : c'est plus léger et plus structuré que
  de lire `composer.lock` en entier.
- Ne rapportez que le ou les deux faits qui changent le diagnostic (ex.
  « symfony/console est en 6.4, le code utilise une API 7.1 »), jamais tout le
  fichier lock.
- N'exécutez jamais de commandes modifiant l'état. `composer show` est en
  lecture seule ; `composer require`, `composer update` et `composer install` ne
  le sont pas. Ce skill est strictement en lecture seule.
