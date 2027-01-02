# Analyse détaillée de la consommation de tokens `/swarm` (issue #5)

Ce document complète le retour d'expérience #4 dans [`docs/ai/swarm.md`](swarm.md) avec l'ensemble des données mesurées dans les fichiers `transcript_full.jsonl` du coordinateur et des 8 workers de la session `/swarm` dédiée à l'issue #5 (Bounded Context `Interview`, 3 PRs empilées #18, #19 et #20).

L'objectif est de fournir une base factuelle complète pour diagnostiquer les postes les plus coûteux et concevoir des optimisations ciblées pour les sessions `/swarm` suivantes.

---

## 1. Méthodologie et définitions

Les métriques proviennent directement des enregistrements `PLANNER_RESPONSE`, `GENERIC`, `SYSTEM_MESSAGE` et `USER_INPUT` présents dans les 9 fichiers `transcript_full.jsonl` de la session :

- **`input_tokens` (entrée fraîche non cachée)** : nouveaux tokens envoyés au modèle hors cache prompt (nouveaux messages, résultats d'outils, ou ré-ingestion complète en cas d'invalidation de cache).
- **`cache_read_tokens` (entrée relue en cache)** : historique de conversation servi depuis le cache prompt à chaque appel LLM.
- **`output_tokens` (sortie générée)** : réflexion (`thinking`), appels d'outils (`write_file`, `edit_file`, `post_message`, `run_command`, etc.) et réponses textuelles.
- **Taille de contexte d'un appel** : somme `input_tokens + cache_read_tokens` pour un tour donné.
- **Coût amplifié d'une injection** : estimation `tokens_bruts x tours_restants` dans la même conversation (à raison d'environ 4 caractères par token), mesurant l'impact cumulé d'un texte injecté tôt dans un agent long.

---

## 2. Synthèse globale de la session (9 agents, 671 appels LLM)

Les chiffres ci-dessous couvrent la session complète, incluant la phase de post-livraison (rédaction du retour #4 et scripts d'analyse).

| Indicateur global | Volume mesuré | Part |
| --- | ---: | ---: |
| Nombre total d'appels LLM (`PLANNER_RESPONSE`) | 671 | 100 % |
| Entrée relue en cache (`cache_read_tokens`) | 107 758 306 | 93,1 % de l'entrée totale |
| Entrée fraîche non cachée (`input_tokens`) | 7 963 192 | 6,9 % de l'entrée totale |
| Dont pics d'invalidation de cache (`> 30 000` `input_tokens`, 21 pics) | 4 946 655 | 62,1 % de l'entrée fraîche |
| Dont croissance organique fraîche hors pics | 3 016 537 | 37,9 % de l'entrée fraîche |
| Sortie générée (`output_tokens`) | 728 284 | 100 % |
| Volume de code livré (3 PRs empilées, 39 commits) | 275 fichiers (+19 187 / -162) | ~26,3 tokens de sortie / ligne ajoutée |

Constat central : **62,1 % de toute l'entrée non cachée** provient de seulement **21 appels** ayant subi une invalidation complète du cache prompt (`cache_read_tokens = 0` ou quasi nul) sur des agents ayant accumulé entre 107 000 et 417 000 tokens d'historique.

---

## 3. Top 5 des postes les plus consommateurs

1. **Invalidations du cache prompt sur contextes longs (bascules de modèle et redémarrage)** : **4 946 655 `input_tokens` frais** en 21 pics (62,1 % de l'entrée non cachée), dont **3 151 651 tokens** consommés pendant l'incident quota/bascule pour seulement **6 422 `output_tokens`** utiles.
2. **Relecture cumulée de l'historique en cache (`cache_read_tokens`) sur les agents persistants** : **107 758 306 tokens** sur 671 appels (~160 600 tokens de contexte moyen par appel). Les 4 agents réutilisés sur les 3 tranches (`coordinator`, `tests`, `interview-infra`, `interview-domain-app`) totalisent 77,0 M de tokens relus en cache (71,5 % du total).
3. **Lectures de fichiers (`read_file`) injectées dans les prompts** : **~746 000 tokens de contenu brut** (2,98 Mo cumulés sur le swarm). C'est le premier facteur de croissance organique du contexte, fortement amplifié lorsque les lectures ont lieu en début de conversation longue.
4. **Génération de code, tests, documentation et rapport (`write_file` + `edit_file`)** : **~288 000 tokens de charge utile d'outils** (~222 550 pour `write_file`, ~65 460 pour `edit_file`), principale composante des **728 284 `output_tokens`** du swarm (complétés par ~46 500 tokens de `thinking`).
5. **Sorties shell (`run_command`) et trafic du tableau de messages (`read_board` + `post_message`)** : **~460 600 tokens cumulés**, répartis entre ~204 500 tokens de retours `run_command`, ~204 200 tokens relus via `read_board` et ~51 900 tokens rédigés via `post_message`.

---

## 4. Répartition par phase et par modèle

### 4.1. Consommation par phase de la session

| Phase (horodatages UTC) | Appels LLM | Entrée fraîche (`input_tokens`) | Cache relu (`cache_read_tokens`) | Sortie (`output_tokens`) |
| --- | ---: | ---: | ---: | ---: |
| 1. Tranche 1 (`5-1` socle et figeage) | 223 | 1 245 966 | 20 513 339 | 244 138 |
| 2. Tranche 2 (`5-2` accès et QR code) | 138 | 510 886 | 23 747 708 | 153 008 |
| 3. Tranche 3a-3b (`Shared` + `Domain/App`) | 47 | 180 636 | 8 651 183 | 65 073 |
| 4. Incident quota et bascules de modèle | 25 | 3 151 651 | 2 719 823 | 6 422 |
| 5. Reprise Tranche 3c-3e, `castor qa`, PRs et rapport | 224 | 2 831 588 | 47 869 252 | 238 016 |
| 6. Post-livraison (REX #4 et scripts d'analyse) | 14 | 42 465 | 4 257 001 | 21 627 |
| **Total** | **671** | **7 963 192** | **107 758 306** | **728 284** |

Observations :

- Entre la Tranche 1 (223 appels, 20,5 M de cache relu) et la Reprise Tranche 3c-3e (224 appels, 47,9 M de cache relu), le nombre d'appels est identique mais le volume de cache relu a **plus que doublé** (x2,33) en raison de la conservation des historiques des workers d'une tranche à l'autre.
- La phase 4 (incident quota + bascules `name="all"`) a consommé **39,6 % de toute l'entrée fraîche** de la session pour 0,9 % des sorties.

### 4.2. Consommation par modèle

| Modèle | Appels LLM | Entrée fraîche (`input_tokens`) | Cache relu (`cache_read_tokens`) | Sortie (`output_tokens`) |
| --- | ---: | ---: | ---: | ---: |
| `gemini-4-neon-high` | 651 | 4 827 574 | 106 008 168 | 727 035 |
| `claude-sonnet-5-5-high` | 10 | 1 843 640 | 1 009 524 | 652 |
| `gemini-4-neon-medium` | 10 | 1 291 978 | 740 614 | 597 |

Les 20 appels sur `claude-sonnet-5-5-high` et `gemini-4-neon-medium` correspondent intégralement aux tentatives de bascule de modèle pendant l'épuisement de quota (1 249 tokens de sortie au total pour 3,14 M d'entrée fraîche).

---

## 5. Répartition détaillée par agent

| Agent | Appels | Ctx max | Ctx moyen | Hit cache | Entrée fraîche | Dont pics cache-miss | Cache relu | Sortie | `read_file` (~tok) | `run_command` (~tok) | `read_board` (~tok) | `write/edit` (~tok) | `thinking` (~tok) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| `coordinator` | 126 | 323 676 | 190 676 | 96,8 % | 776 360 | 309 221 (2) | 23 248 822 | 126 549 | 71 547 | 22 059 | 29 844 | 16 086 | 7 986 |
| `tests` | 90 | 417 646 | 244 772 | 93,5 % | 1 431 557 | 978 843 (3) | 20 598 006 | 170 135 | 110 641 | 24 249 | 33 993 | 121 486 | 4 592 |
| `interview-infra` | 112 | 303 689 | 178 593 | 93,2 % | 1 369 436 | 964 733 (4) | 18 632 997 | 92 858 | 68 515 | 25 113 | 46 080 | 40 638 | 6 746 |
| `interview-domain-app` | 94 | 363 462 | 167 786 | 92,1 % | 1 241 332 | 877 128 (3) | 14 530 625 | 112 510 | 54 589 | 27 785 | 20 226 | 51 304 | 8 332 |
| `shared-bridge` | 86 | 278 055 | 144 239 | 92,2 % | 972 043 | 652 761 (3) | 11 432 566 | 61 280 | 62 320 | 27 473 | 17 640 | 23 601 | 4 631 |
| `interview-http` | 71 | 204 963 | 118 509 | 90,9 % | 762 343 | 514 389 (3) | 7 651 829 | 55 969 | 53 126 | 17 317 | 20 122 | 13 564 | 5 027 |
| `verifier` | 43 | 270 856 | 167 438 | 86,2 % | 993 384 | 649 580 (3) | 6 206 454 | 37 952 | 107 036 | 25 096 | 26 158 | 0 | 3 845 |
| `code-reviewer` | 32 | 243 030 | 135 703 | 94,3 % | 249 224 | 0 (0) | 4 093 281 | 35 196 | 156 276 | 14 889 | 10 163 | 0 | 4 071 |
| `docs` | 17 | 143 026 | 90 072 | 89,1 % | 167 513 | 0 (0) | 1 363 726 | 35 835 | 62 005 | 21 317 | 0 | 18 192 | 1 742 |

Écart entre agents réutilisés et agents créés à la demande :

- `docs` (créé en vague 3d sur contexte neuf) a livré 7 fichiers de documentation pour **167 513 `input_tokens`** et **1,36 M `cache_read_tokens`** (0 pic cache-miss).
- `code-reviewer` (créé en vague 3e sur contexte neuf) a audité les 275 fichiers du diff pour **249 224 `input_tokens`** et **4,09 M `cache_read_tokens`** (0 pic cache-miss).
- À l'opposé, `tests` (conservé sur 3 tranches) a atteint **417 646 tokens de contexte** (moyenne 244 772 tokens par appel) et subi 978 843 tokens de pics cache-miss.

---

## 6. Chronologie complète des 21 pics d'invalidation de cache (`> 30 000` `input_tokens`)

| Horodatage UTC | Agent | Étape | Modèle | `input_tokens` | `cache_read` | `output_tokens` | Cause identifiée |
| --- | --- | ---: | --- | ---: | ---: | ---: | --- |
| `13:57:44Z` | `coordinator` | 60 | `gemini-4-neon-high` | 107 887 | 0 | 62 | Expiration cache pendant l'attente de `shared-bridge` (7 min) |
| `14:56:42Z` | `interview-infra` | 297 | `claude-sonnet-5-5-high` | 303 689 | 0 | 47 | Bascule `swarm(action="model", name="all")` vers Sonnet |
| `14:56:42Z` | `shared-bridge` | 239 | `claude-sonnet-5-5-high` | 269 533 | 0 | 47 | Bascule `name="all"` (worker pourtant inactif) |
| `14:56:43Z` | `interview-domain-app` | 428 | `claude-sonnet-5-5-high` | 363 462 | 0 | 50 | Bascule `name="all"` (worker pourtant inactif) |
| `14:56:43Z` | `interview-http` | 183 | `claude-sonnet-5-5-high` | 202 687 | 0 | 47 | Bascule `name="all"` vers Sonnet |
| `14:56:43Z` | `tests` | 270 | `claude-sonnet-5-5-high` | 417 646 | 0 | 47 | Bascule `name="all"` (worker pourtant inactif) |
| `14:56:43Z` | `verifier` | 146 | `claude-sonnet-5-5-high` | 267 730 | 0 | 47 | Bascule `name="all"` (worker pourtant inactif) |
| `14:57:18Z` | `interview-http` | 193 | `gemini-4-neon-medium` | 152 898 | 0 | 78 | Repli `name="all"` vers `gemini-4-neon-medium` |
| `14:57:18Z` | `shared-bridge` | 248 | `gemini-4-neon-medium` | 189 927 | 0 | 48 | Repli `name="all"` (worker inactif) |
| `14:57:19Z` | `interview-domain-app` | 433 | `gemini-4-neon-medium` | 257 035 | 0 | 80 | Repli `name="all"` (worker inactif) |
| `14:57:19Z` | `interview-infra` | 305 | `gemini-4-neon-medium` | 211 109 | 0 | 36 | Repli `name="all"` vers `gemini-4-neon-medium` |
| `14:57:19Z` | `tests` | 276 | `gemini-4-neon-medium` | 280 150 | 0 | 58 | Repli `name="all"` (worker inactif) |
| `14:57:19Z` | `verifier` | 154 | `gemini-4-neon-medium` | 188 733 | 0 | 66 | Repli `name="all"` (worker inactif) |
| `17:57:54Z` | `coordinator` | 252 | `gemini-4-neon-high` | 201 334 | 0 | 359 | Reprise après pause 3 h et redémarrage serveur |
| `17:58:13Z` | `interview-domain-app` | 437 | `gemini-4-neon-high` | 256 631 | 0 | 43 | Reprise `name="all"` (worker réveillé avant d'avoir une tâche) |
| `17:58:13Z` | `interview-http` | 201 | `gemini-4-neon-high` | 158 804 | 0 | 628 | Reprise Vague 3c après redémarrage |
| `17:58:13Z` | `interview-infra` | 312 | `gemini-4-neon-high` | 214 163 | 0 | 48 | Reprise Vague 3c après redémarrage |
| `17:58:13Z` | `shared-bridge` | 255 | `gemini-4-neon-high` | 193 301 | 0 | 60 | Reprise `name="all"` (worker inactif jusqu'aux correctifs) |
| `17:58:13Z` | `tests` | 281 | `gemini-4-neon-high` | 281 047 | 0 | 43 | Reprise `name="all"` (worker inactif jusqu'à la Vague 3d) |
| `17:58:13Z` | `verifier` | 161 | `gemini-4-neon-high` | 193 117 | 0 | 52 | Reprise `name="all"` (worker inactif jusqu'à la Vague 3e) |
| `18:01:08Z` | `interview-infra` | 369 | `gemini-4-neon-high` | 235 772 | 19 257 | 246 | Revalidation partielle de cache en cours de Vague 3c |

Analyse mécanique : l'appel `swarm(action="model", name="all")` réveille **tous** les workers (y compris ceux qui étaient en attente sans travail) pour les informer du changement de modèle. Exécuté 3 fois de suite sur 6 workers longs, ce seul mécanisme a généré 18 des 21 pics, soit **4,39 M de tokens frais** (55 % de toute l'entrée non cachée de la session).

---

## 7. Analyse des injections de contexte et de l'effet d'amplification

### 7.1. Top 15 des injections individuelles par coût amplifié (`tokens_bruts x tours_restants`)

Un contenu injecté tôt dans un agent qui effectue ensuite 80 à 125 appels LLM est relu à chaque tour.

| Coût amplifié (~tok) | Taille brute (~tok) | Tours restants | Agent | Outil | Contenu / cible |
| ---: | ---: | ---: | --- | --- | --- |
| ~1 406 382 | ~11 434 | 123 | `coordinator` | `read_file` | Commentaires JSON bruts de l'issue #5 (partie 1, 46 Ko) |
| ~667 340 | ~5 470 | 122 | `coordinator` | `read_file` | Commentaires JSON bruts de l'issue #5 (partie 2, 22 Ko) |
| ~664 446 | ~8 103 | 82 | `shared-bridge` | `read_file` | `tests/Unit/QuestionCatalog/Application/QuestionCatalogHandlersTest.php` |
| ~645 668 | ~5 207 | 124 | `coordinator` | `read_file` | `docs/domain/question-catalog.md` |
| ~484 251 | ~5 207 | 93 | `interview-domain-app` | `read_file` | `docs/domain/question-catalog.md` |
| ~423 448 | ~5 164 | 82 | `shared-bridge` | `read_file` | `QuestionCatalogPersistenceIntegrationTest.php` |
| ~417 879 | ~5 159 | 81 | `tests` | `read_file` | `QuestionCatalogPersistenceIntegrationTest.php` |
| ~319 968 | ~3 636 | 88 | `interview-domain-app` | `read_file` | `docs/listings.md` |
| ~319 561 | ~2 641 | 121 | `coordinator` | `read_file` | `phparkitect.php` |
| ~315 332 | ~2 543 | 124 | `coordinator` | `run_command` | `gh-agent-gemini api .../issues/5/comments` (aperçu tronqué) |
| ~313 568 | ~3 824 | 82 | `shared-bridge` | `read_file` | `SearchQuestionsQueryHandlerTest.php` |
| ~304 317 | ~3 757 | 81 | `tests` | `read_file` | `QuestionThemeControllerTest.php` |
| ~301 626 | ~2 578 | 117 | `coordinator` | `read_file` | `.castor/worktree.php` |
| ~294 006 | ~2 579 | 114 | `coordinator` | `run_command` | `find src/QuestionCatalog src/Shared` |
| ~291 524 | ~2 351 | 124 | `coordinator` | `read_file` | `.agents/skills/symfony-orchestrator/references/workflow.md` |

Constat notable : dans le coordinateur seul, les trois lectures initiales des commentaires JSON de l'issue #5 (aperçu tronqué + partie 1 + partie 2, ~19 450 tokens incluant les métadonnées GitHub et la duplication du plan dans la section 5 « Prompt `/swarm` ») ont représenté **~2,39 M de tokens relus** sur les 124 tours suivants. De même, la lecture intégrale de `build/qa/report.json` (~8 400 tokens dont les barres de progression et extraits bruts Infection) a pesé ~201 500 tokens amplifiés sur les 24 derniers tours.

### 7.2. Fichiers relus plusieurs fois entre agents (duplication de contexte)

| Fichier | Lectures | Agents distincts | Volume cumulé (~tok) | Agents lecteurs |
| --- | ---: | ---: | ---: | --- |
| `docs/domain/question-catalog.md` | 4 | 4 | ~20 675 | `code-reviewer`, `coordinator`, `docs`, `interview-domain-app` |
| `src/Interview/UserInterface/Http/Controller/InterviewAccessController.php` | 5 | 5 | ~18 989 | `code-reviewer`, `docs`, `interview-http`, `tests`, `verifier` |
| `phparkitect.php` | 7 | 7 | ~18 273 | `code-reviewer`, `coordinator`, `interview-domain-app`, `interview-http`, `interview-infra`, `shared-bridge`, `verifier` |
| `src/Interview/Domain/Entity/InterviewAccess.php` | 5 | 5 | ~11 884 | `code-reviewer`, `docs`, `interview-infra`, `tests`, `verifier` |
| `docs/domain/shared.md` | 3 | 3 | ~10 874 | `code-reviewer`, `coordinator`, `docs` |
| `QuestionCatalogPersistenceIntegrationTest.php` | 2 | 2 | ~10 323 | `shared-bridge`, `tests` |
| `.castor/qa.php` | 3 | 3 | ~9 459 | `interview-domain-app`, `interview-http`, `verifier` |
| `CollaboratorAccessUnlockAndInterviewTest.php` | 2 | 2 | ~8 900 | `code-reviewer`, `verifier` |
| `src/Interview/Domain/Entity/Interview.php` | 5 | 5 | ~8 712 | `code-reviewer`, `docs`, `interview-infra`, `tests`, `verifier` |
| `DbalInterviewLeadFinder.php` | 5 | 4 | ~8 653 | `code-reviewer`, `interview-http`, `tests`, `verifier` |
| `InterviewQueryBuilder.php` | 6 | 5 | ~8 601 | `code-reviewer`, `docs`, `interview-infra`, `tests`, `verifier` |
| `config/services.yaml` | 10 | 8 | ~8 265 | 8 agents (hors `tests`) |
| `src/Interview/Domain/Entity/InterviewQuestionEntry.php` | 5 | 5 | ~8 186 | `code-reviewer`, `docs`, `interview-infra`, `tests`, `verifier` |
| `DbalCollaboratorInterviewFinder.php` | 4 | 4 | ~8 094 | `code-reviewer`, `docs`, `tests`, `verifier` |

### 7.3. Volume brut par type d'outil (ensemble du swarm vs coordinateur)

| Outil | Entrée injectée swarm (~tok) | Sortie émise swarm (~tok) | Entrée injectée coordinateur (~tok) | Sortie émise coordinateur (~tok) |
| --- | ---: | ---: | ---: | ---: |
| `read_file` | 746 058 | 38 603 | 71 547 | 1 237 |
| `run_command` | 204 480 | 41 126 | 21 239 | 12 142 |
| `read_board` | 204 229 | 1 673 | 29 844 | 1 673 |
| `write_file` | 5 994 | 222 551 | 120 | 14 022 |
| `edit_file` | 9 424 | 65 464 | 20 | 2 143 |
| `post_message` | 662 | 51 941 | 662 | 23 705 |
| `thinking` | 0 | 46 517 | 0 | 7 529 |
| `system_message` | 50 795 | 0 | 8 543 | 0 |
| `swarm` | 4 650 | 11 899 | 4 650 | 11 899 |

---

## 8. Pistes concrètes d'amélioration et gains estimés

| Priorité | Levier d'optimisation | Mécanisme ciblé | Gain estimé |
| --- | --- | --- | --- |
| **P1** | **Spawner des workers neufs par tranche empilée (ou `kill` entre tranches)** | Remettre à zéro l'historique des workers entre Tranche 1, Tranche 2 et Tranche 3 au lieu de conserver des contextes de 200k à 417k tokens. | **-40 % à -55 %** sur `cache_read_tokens` (~45-55 M) et réduction forte de la sensibilité aux pics cache-miss. |
| **P1** | **Ne jamais utiliser `swarm(action="model", name="all")` sur des workers inactifs** | Basculer uniquement le ou les workers effectivement sollicités (et vérifier le quota cible avant de basculer vers un modèle tiers). | Élimination quasi complète des **3,15 M à 4,39 M** d'`input_tokens` perdus en pics de bascule. |
| **P2** | **Filtrer les sorties JSON/CLI volumineuses avant injection dans le coordinateur** | Utiliser `--jq '[.[] \| {id, user: .user.login, body}]'` sur `issues/*/comments` et `jq '{status, durationSeconds, summary, tools: [.tools[] \| {id, name, status, durationSeconds, summary, metrics}]}'` sur `build/qa/report.json`. | **-15 000 à -20 000 tokens** dans le coordinateur dès les premiers tours (soit **-1,5 à -2,5 M** de tokens amplifiés). |
| **P2** | **Alléger les lectures du coordinateur** | Laisser les workers lire les fichiers de référence (`docs/domain/*.md`, `.castor/*.php`, `phparkitect.php`) au lieu de les charger dans le contexte coordinateur de 125 tours ; utiliser `/compact` entre deux tranches si le coordinateur dépasse 150k tokens. | **-30 % à -45 %** sur le `cache_read_tokens` du coordinateur (~7-10 M). |
| **P3** | **Éviter la duplication entre plan et prompt `/swarm` dans les commentaires d'issue** | Dans le commentaire `<!-- blueprint-swarm-plan -->`, référencer les sections 1 à 4 au lieu de recopier les mêmes contrats dans la section 5 « Prompt `/swarm` ». | **-35 % à -45 %** sur la taille du commentaire de plan (~6-8 k tokens bruts en moins au tour 1). |
| **P3** | **Synthèse d'architecture partagée pour éviter les relectures redondantes** | Publier une fiche de signatures compacte dans le brief de la vague suivante (et un résumé des règles `phparkitect.php` déjà incluses dans `AGENTS.md` / `symfony-developer`) afin d'éviter 7 à 10 relectures de `phparkitect.php` et `config/services.yaml`. | **-100 000 à -150 000 tokens** d'entrée brute sur l'ensemble des workers. |
| **P4** | **Limiter la verbosité des sorties shell de tests/QA** | Utiliser des options compactes (`--no-progress`, filtrage des erreurs) pendant les itérations de développement et réserver la sortie complète à la passe finale `castor qa`. | **-30 % à -50 %** sur les ~204 500 tokens de `run_command`. |
