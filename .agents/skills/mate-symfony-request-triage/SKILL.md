---
name: mate-symfony-request-triage
description: Première étape UNIQUEMENT lorsqu'une requête Symfony a mal fonctionné et que vous ne savez pas encore si la réponse se trouve dans le profiler, les logs ou le conteneur. Un seul appel, puis passage de relais au bon skill. Ignorez-le complètement et allez directement au bon skill si vous connaissez déjà le token de profil, le canal/la requête de log ou s'il s'agit d'un bug de câblage DI.
---

# Triage de requête

Une seule décision : par où commencer. Tranchez en un appel, puis passez le relais.

1. Est-ce un symptôme de câblage plutôt que d'exécution ? « Service not found », mauvaise implémentation injectée, tag/listener qui ne se déclenche jamais, décorateur sans effet. Ces problèmes n'atteignent pas une requête proprement. Allez directement vers service inspection.

2. Sinon, vérifiez l'existence d'un profil : `vendor/bin/mate tools:call symfony-profiler-list --limit=1` (ou `--url=<path>` / `--statusCode=500` si vous les connaissez).
   - Un profil correspondant à la requête existe : utilisez profiler debugging. Il relie une requête unique à son exception, ses requêtes SQL et ses temps, ce que les logs ne peuvent pas faire.
   - Aucun profil (profiler désactivé ou prod) : utilisez log investigation. C'est aussi le bon outil lorsque la question porte sur le temps ou la fréquence (« quand cela a-t-il commencé », « à quelle fréquence ») plutôt que sur une requête isolée.

3. Pas certain qu'il s'agisse d'une seule requête, ou le problème couvre plusieurs requêtes (toute la session d'un utilisateur, une erreur récurrente) : utilisez log investigation et pivotez sur un champ de contexte.

Le profiler est l'instrument le plus précis, mais il n'existe que lorsqu'il est activé et jusqu'à la purge du stockage. Les logs sont toujours présents mais ne peuvent pas isoler une requête unique comme un profil. Lorsque les deux existent, commencez par le profil et passez aux logs pour l'historique.
