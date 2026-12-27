---
name: mate-php-environment-check
description: Vérifie le runtime PHP avec server-info, sa version, son OS et les extensions chargées. À utiliser lorsqu'un outil Mate échoue ou qu'une capacité manque et que vous suspectez l'environnement, une extension manquante ou une ancienne version de PHP plutôt que l'application ou sa configuration. Ne pas utiliser pour diagnostiquer le comportement applicatif (profiler, log investigation) ni un câblage DI présent mais erroné (service inspection).
---

# Vérification de l'environnement PHP

`server-info` ne prend aucun argument et retourne `php_version`, `operating_system`, `operating_system_family` et `extensions` (les extensions chargées pour ce runtime). L'appel est trivial ; l'important est de savoir reconnaître quand un échec provient du runtime plutôt que du code, et de lire le résultat par rapport aux besoins d'une fonctionnalité.

`server-info` accepte `--format` : `json` pour parser le résultat, `toon` (lorsque `helgesverre/toon` est installé) pour une empreinte de contexte minimale. La liste des extensions chargées est longue, passez donc `--format=json` lorsque vous n'avez besoin de vérifier qu'une seule extension.

## Quand l'utiliser

Utilisez `server-info` lorsqu'un outil Mate échoue ou se comporte anormalement alors que l'application inspectée semble saine. Cet écart indique généralement le runtime qui exécute Mate, pas l'application.

- **L'inspection du conteneur ne retourne rien ou échoue.** `symfony-services` / `symfony-service-detail` analysent le XML du conteneur compilé avec SimpleXML. Si `simplexml` est absent de `extensions`, cette analyse échoue et la carte des services revient vide indépendamment de l'application. Vérifiez `simplexml` avant de supposer que le conteneur n'a jamais été compilé.
- **Mate refuse de démarrer ou une fonctionnalité manque.** Mate nécessite PHP >= 8.2. Lisez `php_version` avant d'incriminer la configuration ; un ancien binaire PHP CLI sur la machine est une cause fréquente.
- **Un chemin ou un comportement diffère de ce qui est attendu.** `operating_system_family` (`Windows` vs `Linux`/`Darwin`) explique les différences de chemins ou de fins de ligne.

## Lecture

- `extensions` représente la liste chargée pour cette SAPI, pas la liste installée mais désactivée. Une absence signifie non chargée pour le runtime utilisé par Mate, ce qui suffit à expliquer l'échec d'un outil dépendant.
- Le PHP qui exécute le CLI Mate peut différer de celui qui sert l'application (SAPI différente, version différente). `server-info` rapporte le runtime CLI ; un écart par rapport à celui de l'application constitue déjà un constat.

N'utilisez pas cet outil pour diagnostiquer le comportement applicatif. Il répond à une seule question : l'environnement est-il la cause de l'échec d'un outil.
