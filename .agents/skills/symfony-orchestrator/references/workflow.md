# Référence du workflow d'orchestration

Cette référence définit les profils de routage et les formats de passage de
relais pour `symfony-orchestrator`.

## Profils de routage

### Nouvelle fonctionnalité ou Bounded Context

1. `symfony-architect` : produire la spécification couche par couche et un ADR
   si nécessaire.
2. `symfony-developer` : implémenter les fichiers Domain, Application,
   Infrastructure et UserInterface par lots cohérents vérifiés avant chaque
   commit atomique via `castor qa:changed` (sans lancer `castor qa:fast`
   complet).
3. `symfony-tests` : écrire les tests unitaires, fonctionnels et Pact/WireMock ;
   vérifier chaque lot avant commit avec `castor qa:changed` et
   `castor test -- --no-progress --colors=never <dossier>` (ou `--filter=...`),
   sans lancer `castor qa:fast` complet (réserver `castor infection` à la
   logique domaine critique en fin de fonctionnalité ou sur demande explicite).
4. `symfony-docs` : mettre à jour `docs/domain/`, `docs/features/`, `docs/ops/`
   et `docs/CONTEXT.md` (ou indiquer `no-doc-needed` avec motif) et exécuter
   `castor docs:check`.
5. `symfony-qa` : exécuter la porte rapide globale
   `castor qa:fast --no-fix --compact` (ou `castor qa:fast --compact` pour
   appliquer les corrections mécaniques de formatage) ; exécuter la boucle CI
   complète (`castor qa` / `castor qa-ci`) une fois avant la revue finale sur
   demande ou avant merge.
6. `symfony-reviewer` : auditer le `git diff` final et émettre le verdict.

### Correction de bug

1. `symfony-tests` : écrire un test minimal en échec reproduisant le bug.
2. `symfony-developer` : implémenter le correctif minimal sans changements hors
   périmètre et vérifier le lot avec `castor qa:changed` (sans lancer
   `castor qa:fast` complet).
3. `symfony-tests` : confirmer que le test de reproduction et le dossier de
   tests concerné (`castor test -- --no-progress --colors=never <dossier>`)
   passent, et exécuter `castor qa:changed` avant commit.
4. `symfony-docs` (uniquement si un contrat, code d'erreur RFC 9457 ou
   invariant métier change) : mettre à jour la documentation concernée.
5. `symfony-qa` : exécuter `castor qa:fast --no-fix --compact` (ou
   `castor qa:fast --compact` si un formatage est nécessaire ; ne pas exécuter
   Infection ni Pact pour des correctifs isolés).
6. `symfony-reviewer` : auditer le correctif et le test de reproduction.

### Refactorisation

1. `symfony-architect` (si les frontières changent) : confirmer la structure
   cible vis-à-vis de `phparkitect.php`.
2. `symfony-tests` : confirmer que les tests de référence ciblés
   (`castor test -- --no-progress --colors=never <dossier>`) passent avant
   modification.
3. `symfony-developer` : appliquer la refactorisation par lots cohérents
   vérifiés avant chaque commit atomique via `castor qa:changed` (sans lancer
   `castor qa:fast` complet).
4. `symfony-docs` (si des chemins, contrats ou guides changent) : mettre à jour
   la documentation ou consigner le motif `no-doc-needed`.
5. `symfony-qa` : exécuter `castor qa:fast --no-fix --compact` (ou
   `castor qa:fast --compact`) pour vérifier le formatage, l'analyse statique,
   les règles d'architecture, les linters et les tests.
6. `symfony-reviewer` : auditer la préservation du comportement et la propreté
   du diff.

## Modèle de prompt système de sous-agent

Lors de l'appel à `define_subagent`, utilisez un prompt système concis pointant
vers le skill du rôle :

```text
Tu es le <Nom du rôle> pour ce dépôt Symfony 8.2.
Avant toute action, lis `.agents/skills/<skill-name>/SKILL.md` et suis ses
instructions strictement. Respecte également les règles du dépôt dans `AGENTS.md`.
Fais un retour à l'orchestrateur avec un résumé concis et factuel de ton travail,
les fichiers modifiés, les commandes exécutées et les éventuels blocages.
```

## Liste de contrôle de passage de relais

Incluez ces quatre sections dans chaque prompt de tâche envoyé à un sous-agent :

1. **Objectif** : une phrase décrivant ce dont le sous-agent est responsable.
2. **Contexte** : chemins de fichiers pertinents, ADRs et sorties amont
   (spécification d'architecture, résumé du diff ou journaux d'erreurs).
3. **Contraintes** : frontières de couches, hors périmètre et commandes à
   utiliser (`castor`).
4. **Critères de fin** : artefacts exacts, commandes devant passer ou format de
   verdict attendu dans la réponse.

## Exécution en mode `/swarm`

Lorsqu'une session `/swarm` est active, appliquez ces règles complémentaires :

- **Initialisation du worktree** : privilégier un worktree Git et Docker via
  `castor wt:create <branch>` avant de lancer tout worker d'écriture, et
  indiquer le chemin absolu du worktree dans chaque brief (ou exécuter
  `castor wt:init` si un workspace isolé `share`/`branch` doit exécuter la pile
  Docker).
- **Commits atomiques et intégration** : chaque worker d'écriture crée ses
  propres commits atomiques au format Conventional Commits sur son périmètre ;
  lors de l'intégration finale, le coordinateur préserve cet historique sans
  squash (`git rebase`, `git cherry-pick` ou `git merge --no-ff`) avant de
  supprimer (`kill`) les workers (voir `.agents/rules/git-strategy.md`).
- **Escalade humaine obligatoire** : ne jamais modifier sans autorisation
  explicite dans la demande ou l'issue : `api/composer.json` /
  `api/composer.lock`, un contrat partagé dans `api/src/Shared/`, les règles de
  sécurité (`Security/`, Voters, firewalls) ni les fichiers de gouvernance
  (`api/phpstan.dist.neon`, `api/phparkitect.php`, `.agents/hooks/`).
- **Clôture propre de l'essaim** : une fois l'intégration finale vérifiée et la
  PR ouverte, supprimer tous les workers encore actifs via
  `swarm(action="kill")`.
- **Choix du mode `workspace`** :
  - `inherit` : pour les tâches Symfony partageant `vendor/` et la pile Docker
    du worktree, avec un découpage strict par fichiers ou dossiers sans
    chevauchement.
  - `share` ou `branch` : pour des chantiers indépendants touchant des fichiers
    communs, en initialisant Docker avec `castor wt:init` si nécessaire et en
    préservant les commits des workers lors de l'intégration avant `kill`.
- **Couplage aux skills** : demander à chaque Bee de lire son skill
  `.agents/skills/symfony-*` correspondant (`symfony-architect`,
  `symfony-developer`, `symfony-tests`, `symfony-docs`, `symfony-qa`,
  `symfony-reviewer`).
- **Réveil fiable sur le board** :
  - exiger dans les critères de fin de chaque brief de poster
    `@coordinator [done]` sur le board ;
  - n'adresser qu'une seule `@mention` d'action par `post_message` (envoyer
    plusieurs `post_message` en parallèle si plusieurs workers doivent être
    sollicités simultanément).
- **Contrôle des contrats inter-vagues** : avant de lancer la vague 2, le
  coordinateur vérifie rapidement les ports critiques publiés en fin de vague 1
  (en particulier les critères de sécurité SQL, les enums et les Value
  Objects) pour éviter des reprises en cascade dans les vagues suivantes.
- **Séquencement de `docs`** : lancer le worker `docs` après les workers de
  code lorsque les noms exacts de classes, routes ou DTOs ne sont pas déjà
  figés classe par classe dans un ADR.
- **Éviter les collisions sur `config/services.yaml`** : utiliser des globs par
  sous-namespace (par exemple
  `../src/*/Domain/Security/{*Scope,*Node,*ResourceContext}.php`) au lieu
  d'exclusions manuelles par fichier pour permettre le développement parallèle
  de plusieurs Bounded Contexts.
- **Pilotage et taille d'essaim** : garder l'essaim compact (un worker par
  tranche réellement parallélisable) et relayer les ajustements utilisateur
  uniquement au worker propriétaire.
- **Renouvellement des workers entre tranches empilées** : à la fin de chaque
  tranche validée par `verifier`, supprimer (`swarm(action="kill")`) les
  workers d'écriture et de QA avant d'ouvrir la tranche suivante dans le même
  worktree Docker, puis spawner des workers neufs avec un brief concis pointant
  vers les commits et signatures déjà posés sur la branche.
- **Bascule de modèle strictement ciblée** : ne jamais appeler
  `swarm(action="model", name="all")`. En cas de limite de quota, cibler
  uniquement les workers actifs par leur nom de roster (garde-fou vérifié par
  `.agents/hooks.json`).
- **Coordinateur fin et seuils de contexte** : éviter les lectures de gros
  fichiers (`docs/domain/*.md`, `phparkitect.php`, `.castor/worktree.php`,
  `build/qa/report.json`) dans le coordinateur. Utiliser `build/qa/summary.json`
  et filtrer les réponses GitHub avec `--jq`. Au-delà de 150 000 tokens de
  contexte dans le coordinateur (signalé par `.agents/hooks.json`), lancer
  `/compact` entre deux tranches.
- **Séparation QA entre workers d'écriture et `verifier`** :
  - réserver `castor qa:fast --no-fix --compact` complet et `castor qa` au
    `verifier` (et à `symfony-qa` pour les portes complètes) ;
  - interdire explicitement les boucles de `castor qa:fast` complet dans les
    workers d'écriture (`symfony-developer`, `symfony-tests`, workers de code
    `/swarm`) ;
  - prescrire aux workers d'écriture le regroupement des vérifications par lot
    cohérent avant chaque commit atomique via `castor qa:changed` (options
    `--base=<ref>`, `--no-fix`) et
    `castor test -- --no-progress --colors=never <dossier>` (ou
    `--filter=<TestName>`) ;
  - interdire les doublons `castor cs` dry-run suivi de `castor cs-fix` dans
    les workers d'écriture : lancer `castor qa:changed` ou `castor cs-fix`
    directement ;
  - limiter `castor sf lint:container` aux changements touchant `config/` ou
    les attributs DI, et `castor sf doctrine:schema:validate --skip-sync` aux
    changements touchant les entités ou migrations Doctrine.
- **Format compact des messages du board** : limiter `post_message` au strict
  signal technique (listes à puces : fichiers modifiés, signatures publiques
  exposées, commandes QA exécutées, écarts ou blocages, puis
  `@coordinator [done]`). Ne pas appliquer ce style télégraphique aux messages
  de commit, à la documentation, aux commentaires GitHub ni aux rapports HTML.

### Modèle de brief pour le `verifier` (mode `/swarm`)

Le `verifier` reste en lecture seule (ratio recommandé : 1 verifier pour 2 à 4
auteurs) et renvoie les écarts au worker propriétaire. Incluez dans son brief :

1. **Skills à charger** : `.agents/skills/symfony-reviewer/SKILL.md` et
   `.agents/skills/symfony-qa/SKILL.md`.
2. **Périmètre en lecture seule** : chemin du worktree, branches/fichiers à
   auditer, interdiction d'éditer des fichiers.
3. **Niveau de QA attendu (réservé au `verifier`, en deux temps)** :
   - **Passe 1 (avant `code-reviewer`)** : `castor qa:fast --no-fix --compact`
     (silencieux sur succès avec 1 ligne `PASS ...`, arrêt `fail-fast` sans
     ANSI sur échec) ;
   - **Passe 2 (après `APPROVED` de `code-reviewer`)** : une seule exécution de
     `castor qa` complet (PCOV, Pact, Infection) avant merge ou livrable
     critique, afin d'éviter toute double exécution d'Infection.
4. **Checklist d'invariants numérotée** : liste explicite des points à vérifier
   un par un (chaque point reçoit un statut conforme ou non conforme avec
   preuve), incluant :
   - l'inspection `castor sf debug:container --tag=<tag>` dès qu'un nouveau tag
     ou `_instanceof` est introduit ou modifié (absence de doublon de tag,
     enregistrement complet des services attendus) ;
   - un contrôle explicite des entrées présentes mais mal formées (en-têtes,
     paramètres ou champs vides ou invalides traités en fail-closed, jamais en
     repli permissif).

### Modèle de brief pour le `code-reviewer` (mode `/swarm`)

Pour les fonctionnalités multi-couches ou critiques, compléter le `verifier`
par un `code-reviewer` en lecture seule chargé d'auditer l'ensemble du diff
avant la QA finale :

1. **Skills à charger** : `code-review` et
   `.agents/skills/symfony-reviewer/SKILL.md`.
2. **Contrôles ciblés complémentaires aux outils statiques** :
   - cas limites Unicode et longueurs de colonnes SQL (notamment après
     `mb_strtolower()` ou normalisation) ;
   - services singleton portant un état mutable (DataLoaders, caches locaux)
     en mode worker FrankenPHP : présence de `ResetInterface` (`kernel.reset`) ;
   - branches mortes et angles morts exposés aux mutations Infection
     (`MBString`, fuseaux horaires UTC, conversions DBAL).
3. **Format de sortie** : verdict `APPROVED` ou `CHANGES_REQUESTED`, constats
   classés par sévérité avec fichier, ligne et worker propriétaire, et mention
   `@coordinator [done]`.
