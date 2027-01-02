---
name: blueprint-issue-dev
description: >-
  Développe de bout en bout une issue GitHub prête (agent:ready) du dépôt
  sferey-pro/blueprint via l'outil swarm dans un worktree Castor isolé, avec
  code-review, draft PR et rapport HTML de livraison publié sous l'identité
  agent-gemini-sferey-pro[bot] et garde-fous stricts. À utiliser sur invocation
  manuelle (/blueprint-issue-dev <numero>) ou depuis l'automatisation
  blueprint-issues-swarm-dev.
---

# Blueprint Issue Dev

Ce skill est la source de vérité unique pour implémenter une issue GitHub
validée (`agent:ready`) sur le dépôt `sferey-pro/blueprint`. Il s'exécute à
l'identique en invocation manuelle (`/blueprint-issue-dev <numero>`) et depuis
l'automatisation planifiée `blueprint-issues-swarm-dev`.

Ce skill instruit explicitement l'agent d'utiliser l'outil `swarm` pour
coordonner les workers de développement dans un worktree Git et Docker dédié.

## Entrées attendues

- **Numéro d'issue** (obligatoire, ex. `42` ou `#42`) : transmis via
  `$ARGUMENTS` ou dans la consigne. Si aucun numéro n'est fourni en mode
  interactif, demander le numéro d'issue à l'utilisateur avant toute opération.
- **Mode d'exécution** :
  - `interactif` (par défaut lors d'un appel manuel) ;
  - `autonome` (passé par `dispatch.py` lors d'un lancement planifié ou
    non interactif).

## Identité GitHub et constantes

- **Dépôt** : `sferey-pro/blueprint`
- **Wrapper GitHub obligatoire** : utiliser systématiquement
  `/home/sferey/.gemini/config/sidecars/gh-agent-gemini` (ou le chemin fourni
  par `GH_BIN` si précisé en consigne), jamais `gh` directement, afin d'agir
  sous l'identité `agent-gemini-sferey-pro[bot]`.
- Si le wrapper `gh-agent-gemini` est absent, non exécutable ou retourne une
  erreur d'authentification, s'arrêter et signaler l'erreur sans basculer sur
  `gh` personnel.
- **Identifiants de statuts GraphQL** :
  - `In progress` : `IS_kgAE`
  - `In review` : `IS_kgAI`
- **Marqueur du plan** : `<!-- blueprint-swarm-plan -->`

## Garde-fous stricts (mode manuel et mode autonome)

Avant de créer un worktree, de modifier un fichier ou de changer un statut
GitHub, vérifier l'issue cible et le verrou global `In progress` via GraphQL
avec `gh-agent-gemini` :

```bash
GH_BIN="/home/sferey/.gemini/config/sidecars/gh-agent-gemini"
"$GH_BIN" api graphql -F number=<NUMERO> -f query='
query($number: Int!) {
  repository(owner: "sferey-pro", name: "blueprint") {
    issue(number: $number) {
      id
      number
      title
      state
      url
      status { id name }
      labels(first: 20) { nodes { name } }
      parent { number title state }
      subIssues(first: 20) { nodes { number title state } }
      blockedBy(first: 20) { nodes { number title state } }
    }
    openIssues: issues(first: 50, states: OPEN) {
      nodes {
        number
        status { name }
        labels(first: 10) { nodes { name } }
      }
    }
  }
}'
```

Lire aussi les commentaires de l'issue avec un filtre `jq` pour exclure les métadonnées GitHub inutiles :
`"$GH_BIN" api --paginate repos/sferey-pro/blueprint/issues/<NUMERO>/comments --jq '[.[] | {id, user: .user.login, created_at, updated_at, body}]'`.

Refuser l'exécution et s'arrêter immédiatement sans rien modifier si au moins
une des conditions suivantes n'est pas satisfaite :

1. **Issue ouverte** : l'issue existe et son champ `state` vaut `OPEN`.
2. **Statut autorisé** : le statut GitHub (`status.name`) n'est ni `Draft` ni
   `In review`.
3. **Labels requis** : l'issue porte le label `agent:ready` et ne porte pas le
   label `agent:blocked`.
4. **Dépendances fermées** : aucun élément dans `blockedBy` et aucun élément
   dans `subIssues` n'est à l'état `OPEN`.
5. **Verrou mono-issue** : aucune issue ouverte portant un label `agent:*` n'a
   déjà le statut `In progress`.
6. **Plan validé présent** : un commentaire de plan existe sur l'issue
   (`<!-- blueprint-swarm-plan -->`, ou à défaut `/swarm`).

En cas d'échec d'un garde-fou, restituer la raison factuelle exacte et terminer
sans contourner le contrôle.

## Procédure de développement

1. **Lecture du contexte** :
   - Lire l'issue `<NUMERO>`
     (`"$GH_BIN" issue view <NUMERO> --repo sferey-pro/blueprint --json number,title,body,labels,url`)
     et ses commentaires filtrés par `--jq`, en particulier le commentaire du
     plan (`<!-- blueprint-swarm-plan -->`).
   - Si l'issue possède une issue parente (`parent`), la lire aussi avec
     `"$GH_BIN" issue view` pour le contexte global.
   - Lire `AGENTS.md`, `docs/PROJECT.md`, `docs/CONTEXT.md` et
     `api/composer.json`. Garder le coordinateur léger : ne pas charger dans
     son contexte les fichiers de référence volumineux (`docs/domain/*.md`,
     `api/phparkitect.php`, `.castor/worktree.php`), qui seront lus directement
     par les workers propriétaires.
2. **Vérification de blocage humain** :
   - Si une décision humaine manque, si une ambiguïté bloque l'implémentation ou
     si l'un des changements critiques suivants est requis sans autorisation
     explicite dans l'issue ou ses commentaires, ne pas improviser :
     - ajout ou modification de dépendance Composer (`api/composer.json`,
       `api/composer.lock`) ;
     - ajout ou modification de contrat partagé dans `api/src/Shared/` ;
     - modification des règles de sécurité (`Security/`, Voters, firewalls) ;
     - modification des fichiers de gouvernance (`api/phpstan.dist.neon`,
       `api/phparkitect.php`, `.agents/hooks/`).
   - Publier clairement la question en commentaire sur l'issue :
     `"$GH_BIN" issue comment <NUMERO> --repo sferey-pro/blueprint --body-file -`.
   - Passer le label à `agent:blocked` :
     `"$GH_BIN" issue edit <NUMERO> --repo sferey-pro/blueprint --add-label agent:blocked --remove-label agent:ready`.
   - S'arrêter immédiatement (en mode interactif, afficher également la
     question et le lien du commentaire dans la conversation).
3. **Passage `In progress` et développement via `swarm`** :
   - Passer le statut GitHub de l'issue `<NUMERO>` à `In progress` (`IS_kgAE`)
     via GraphQL avec l'`id` de l'issue récupéré à l'étape des garde-fous :
     `"$GH_BIN" api graphql -f query='mutation { setIssueStatus(input: {issueId: "<ISSUE_NODE_ID>", statusId: "IS_kgAE"}) { issue { number status { name } } } }'`.
   - Exécuter le développement en utilisant l'outil `swarm` :
     - créer d'abord une nouvelle branche et un worktree isolé via
       `castor wt:create <branch>` avant toute écriture (ne jamais modifier
       `main` dans l'arbre principal) ;
     - découper les workers par vagues sans collision de fichiers, en
       référençant les skills `.agents/skills/symfony-*` (`symfony-developer`,
       `symfony-tests`, `symfony-docs`, `symfony-qa`, `symfony-reviewer`), un
       `verifier` en lecture seule, et la règle `.agents/rules/git-strategy.md`
       (commits atomiques Conventional Commits par worker, aucun squash lors de
       l'intégration) ;
     - sur un découpage en tranches empilées, supprimer (`swarm(action="kill")`)
       les workers d'écriture et de QA après validation de chaque tranche et
       spawner des workers neufs pour la tranche suivante dans le même worktree
       Docker (avec un brief court référençant les commits et contrats posés) ;
     - ne jamais appeler `swarm(action="model", name="all")` : basculer
       uniquement les workers actifs nommément ; exiger des messages structurés
       compacts sur le board `/swarm` et lancer `/compact` dans le coordinateur
       entre deux tranches si le contexte dépasse 150 000 tokens ;
     - valider en itération rapide avec `castor qa:fast --no-fix --compact`
       avant la revue de code, puis réserver l'exécution unique de `castor qa`
       complet (PCOV, Pact, Infection) à la validation finale après `APPROVED`
       de la revue de code.
4. **Passe de revue de code obligatoire et QA finale** :
   - Après le développement et `castor qa:fast --no-fix --compact`, exécuter au
     minimum une passe du skill `code-review` (ou `symfony-reviewer`) sur
     l'ensemble du diff, corriger tous les points relevés puis lancer une seule
     fois `castor qa` complet avant livraison.
   - Si la revue révèle un point nécessitant une décision humaine, publier la
     question en commentaire sur l'issue, basculer le label vers
     `agent:blocked` (`--add-label agent:blocked --remove-label agent:ready`) et
     s'arrêter.
5. **Livraison PR** (selon `docs/PROJECT.md` et `.agents/rules/git-strategy.md`) :
   - Pousser la branche de travail (jamais sur `main`, jamais de force-push) en
     préservant l'historique des commits atomiques sans squash.
   - Ouvrir une draft Pull Request (`"$GH_BIN" pr create --draft`) avec
     `Closes #<NUMERO>` dans la description (ou plusieurs PRs incrémentales ou
     empilées si le volume dépasse 800 à 1 000 lignes, avec `Closes #<NUMERO>`
     sur la dernière).
   - Ne jamais fermer l'issue manuellement, ne jamais la passer à `Done` et ne
     jamais merger la PR.
6. **Rapport de livraison HTML et publication en artifact `embedded_html`** :
   - Lire et appliquer strictement le skill `symfony-delivery-report`
     (`.agents/skills/symfony-delivery-report/SKILL.md`).
   - Collecter les faits depuis l'issue
     (`"$GH_BIN" issue view <NUMERO> --repo sferey-pro/blueprint --json number,title,body,url`
     et les commentaires filtrés par `--jq`),
     la PR associée à la branche du worktree
     (`"$GH_BIN" pr list --repo sferey-pro/blueprint --head <BRANCH> --state all --json number,title,url`),
     le contexte Git du worktree et les rapports QA locaux synthétiques
     (`build/qa/summary.json`, ou à défaut `build/qa/report.json` filtré sans
     le champ `output` via `jq`, et `build/qa/infection-summary.json`).
   - Générer `<WORKTREE_PATH>/build/reports/issue-<NUMERO>-report.html` conforme
     au skill (HTML5 et CSS inline uniquement, sans `<script>`, sans ressource
     externe, sans diff complet ni liste exhaustive des fichiers, avec liens
     vers la PR et son onglet `/files`).
   - Vérifier si un artifact `embedded_html` nommé
     `Rapport livraison issue <NUMERO>` existe déjà sur l'issue :
     `"$GH_BIN" issue artifact list <NUMERO> --repo sferey-pro/blueprint --type embedded_html --json number,name,url`.
   - Publier le rapport de manière idempotente :
     - s'il n'existe pas :
       `"$GH_BIN" issue artifact create <NUMERO> --repo sferey-pro/blueprint --type embedded_html --name "Rapport livraison issue <NUMERO>" --body-file <WORKTREE_PATH>/build/reports/issue-<NUMERO>-report.html` ;
     - s'il existe déjà (`<ARTIFACT_NUMBER>`) :
       `"$GH_BIN" issue artifact edit <NUMERO> <ARTIFACT_NUMBER> --repo sferey-pro/blueprint --body-file <WORKTREE_PATH>/build/reports/issue-<NUMERO>-report.html`.
   - Ne modifier aucun fichier suivi par Git et récupérer l'URL de l'artifact
     publié via `issue artifact view` ou `issue artifact list`.
7. **Clôture de phase** :
   - Une fois les commits intégrés, la draft PR ouverte et l'artifact publié,
     supprimer proprement les workers `/swarm` encore actifs via
     `swarm(action="kill")` afin de ne laisser aucun worker orphelin.
   - Passer le statut GitHub de l'issue `<NUMERO>` à `In review` (`IS_kgAI`)
     via GraphQL :
     `"$GH_BIN" api graphql -f query='mutation { setIssueStatus(input: {issueId: "<ISSUE_NODE_ID>", statusId: "IS_kgAI"}) { issue { number status { name } } } }'`.
   - Poster un bref commentaire récapitulatif sur l'issue `<NUMERO>` avec le
     lien de la draft PR et l'URL de l'artifact publié.
