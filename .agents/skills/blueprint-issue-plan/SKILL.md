---
name: blueprint-issue-plan
description: >-
  Analyse une issue GitHub ciblée du dépôt sferey-pro/blueprint pour publier
  son plan d'implémentation /swarm ou mettre à jour un plan existant après
  des commentaires humains, sous l'identité agent-gemini-sferey-pro[bot] et
  avec garde-fous stricts. À utiliser sur invocation manuelle
  (/blueprint-issue-plan <numero>) ou depuis l'automatisation
  blueprint-issues-swarm-planner.
---

# Blueprint Issue Plan

Ce skill est la source de vérité unique pour planifier une issue GitHub ciblée
(`agent:analyze`) ou mettre à jour un plan existant (`agent:planned`) sur le
dépôt `sferey-pro/blueprint`. Il s'exécute à l'identique en invocation manuelle
(`/blueprint-issue-plan <numero>`) et depuis l'automatisation planifiée
`blueprint-issues-swarm-planner`.

## Entrées attendues

- **Numéro d'issue** (obligatoire, ex. `42` ou `#42`) : transmis via
  `$ARGUMENTS` ou dans la consigne. Si aucun numéro n'est fourni en mode
  interactif, demander le numéro d'issue à l'utilisateur avant toute opération.
- **Mode d'exécution** :
  - `interactif` (par défaut lors d'un appel manuel) ;
  - `autonome` (passé par `dispatch.py` lors d'un lancement planifié ou
    non interactif).
- **Sous-mode** (optionnel) : `analyze` ou `update-plan`. S'il est omis, le
  détecter automatiquement à partir des labels de l'issue (`agent:analyze` ou
  `agent:planned`).

## Identité GitHub et constantes

- **Dépôt** : `sferey-pro/blueprint`
- **Wrapper GitHub obligatoire** : utiliser systématiquement
  `/home/sferey/.gemini/config/sidecars/gh-agent-gemini` (ou le chemin fourni
  par `GH_BIN` si précisé en consigne), jamais `gh` directement, afin d'agir
  sous l'identité `agent-gemini-sferey-pro[bot]` et de préserver le filtrage
  anti-boucle du planner.
- Si le wrapper `gh-agent-gemini` est absent, non exécutable ou retourne une
  erreur d'authentification, s'arrêter et signaler l'erreur sans basculer sur
  `gh` personnel.
- **Marqueurs HTML de commentaires** :
  - Plan principal : `<!-- blueprint-swarm-plan -->`
  - Décisions humaines : `<!-- blueprint-human-decisions -->`

## Garde-fous stricts (mode manuel et mode autonome)

Avant toute analyse du code ou écriture sur GitHub, interroger l'issue cible
via GraphQL avec `gh-agent-gemini` :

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
  }
}'
```

Refuser l'exécution et s'arrêter immédiatement sans rien modifier si au moins
une des conditions suivantes n'est pas satisfaite :

1. **Issue ouverte** : l'issue existe et son champ `state` vaut `OPEN`.
2. **Statut autorisé** : le statut GitHub (`status.name`) n'est ni `Draft`, ni
   `In progress`, ni `In review`.
3. **Label valide** :
   - l'issue porte au moins un label `agent:*` ;
   - l'issue ne porte pas `agent:ready` ;
   - l'issue ne porte pas `agent:blocked` sans `agent:planned` ;
   - l'issue porte `agent:analyze` (pour `analyze`) ou `agent:planned` (pour
     `update-plan`).
4. **Dépendances fermées (cas `agent:analyze`)** : aucun élément dans
   `blockedBy` et aucun élément dans `subIssues` n'est à l'état `OPEN`.
5. **Prérequis de mise à jour (cas `agent:planned`)** :
   - un commentaire de plan existe déjà (contenant `<!-- blueprint-swarm-plan -->`,
     ou à défaut `/swarm`) ;
   - au moins un commentaire humain (auteur différent de
     `agent-gemini-sferey-pro[bot]`, `user.type != "Bot"`, ne contenant ni
     `<!-- blueprint-swarm-plan -->` ni `<!-- blueprint-human-decisions -->`)
     est plus récent (`created_at` ou `updated_at`) que la date de dernière
     mise à jour du commentaire de plan et de l'éventuel commentaire de
     décisions humaines.

En cas d'échec d'un garde-fou, restituer la raison factuelle exacte (état,
statut, labels, numéros des bloqueurs ou sous-issues ouverts) et terminer sans
contourner le contrôle.

## Procédure : analyse initiale (`agent:analyze`)

1. Lire l'issue et ses commentaires avec :
   `"$GH_BIN" issue view <NUMERO> --repo sferey-pro/blueprint --json number,title,body,labels,comments,url`.
   Si l'issue possède une issue parente (`parent`) ou des sous-issues et
   dépendances déjà fermées, les lire aussi avec `"$GH_BIN" issue view` pour
   respecter les frontières de périmètre et la cohérence globale.
2. Lire `AGENTS.md`, `docs/PROJECT.md`, `docs/CONTEXT.md` et `api/composer.json`
   dans le dépôt, puis inspecter les fichiers pertinents du code actuel
   (`api/src/`, `api/config/`, `api/tests/`, `docs/`).
3. Rédiger en français une analyse factuelle comprenant :
   - le résumé du besoin ;
   - les dépendances Composer éventuelles (soumises à validation humaine selon
     `AGENTS.md`) ;
   - l'analyse d'impact (Bounded Contexts, couches Domain, Application,
     Infrastructure et UserInterface, Doctrine, sécurité, RFC 9457, tests,
     documentation Docs-as-Code) ;
   - le plan d'implémentation structuré ;
   - un prompt `/swarm` prêt à l'emploi pour développer la fonctionnalité (sans
     recopier les contrats d'entités, signatures ou endpoints déjà décrits dans
     les sections précédentes : référencer ces sections par leur titre afin de
     limiter la taille du commentaire) :
     - création préalable d'une branche et d'un worktree isolé via
       `castor wt:create <branch>` ;
     - découpage en workers par vagues sans collision de fichiers, en
       référençant les skills `.agents/skills/symfony-*` et en renouvelant les
       workers (`kill` + `add`) entre tranches empilées ;
     - un `verifier` en lecture seule avec une checklist d'invariants
       numérotée et un séquencement QA en deux temps
       (`castor qa:fast --no-fix --compact` avant `code-review`, puis un seul
       `castor qa` complet après verdict `APPROVED` de `code-review`) ;
     - respect de `.agents/rules/git-strategy.md` : commits atomiques
       Conventional Commits par worker sans squash à l'intégration, et
       découpage en PRs empilées si le volume estimé dépasse 800 à 1 000 lignes.
   - Le plan et le prompt `/swarm` doivent impérativement prévoir en fin de
     développement :
     1. au minimum une passe de `code-review` (skill `code-review`) suivie de
        la correction des points relevés ;
     2. la génération du rapport HTML autonome
        (`build/reports/issue-<NUMERO>-report.html`) en appliquant le skill
        `symfony-delivery-report`
        (`.agents/skills/symfony-delivery-report/SKILL.md` : HTML5 et CSS
        inline uniquement, sans `<script>`, sans ressource externe, sans diff
        complet ni liste exhaustive des fichiers, avec liens vers la PR et
        `/files`), puis sa publication idempotente en artifact `embedded_html`
        (`Rapport livraison issue <NUMERO>`) sur l'issue GitHub ;
     3. en cas de validation ou de décision humaine nécessaire en cours de
        route, la publication de la question en commentaire sur l'issue GitHub
        et le passage du label à `agent:blocked` via `gh-agent-gemini`.
4. Commencer le commentaire du plan par la ligne `<!-- blueprint-swarm-plan -->`
   et le publier sur l'issue `<NUMERO>` via :
   `"$GH_BIN" issue comment <NUMERO> --repo sferey-pro/blueprint --body-file -`.
5. Gérer les décisions humaines avant implémentation :
   - **Si aucune décision humaine n'est requise** : appliquer uniquement
     `agent:planned` :
     `"$GH_BIN" issue edit <NUMERO> --repo sferey-pro/blueprint --add-label agent:planned --remove-label agent:analyze`.
   - **Si une ou plusieurs décisions humaines sont requises** (dépendance
     Composer à valider, modification de contrat dans `api/src/Shared/`,
     changement de sécurité dans `Security/` ou les Voters/firewalls,
     modification de `api/phpstan.dist.neon` ou `api/phparkitect.php`, choix
     métier ou API, ambiguïté) : publier un
     second commentaire séparé, court et numéroté (`1.`, `2.`, ...), commençant
     par la ligne `<!-- blueprint-human-decisions -->`, listant uniquement les
     décisions attendues avec une option recommandée pour chacune et invitant à
     répondre en commentaire (ex. `1A, 2 OK`). Appliquer ensuite les labels :
     `"$GH_BIN" issue edit <NUMERO> --repo sferey-pro/blueprint --add-label agent:planned,agent:blocked --remove-label agent:analyze`.
6. Ne modifier aucun fichier du dépôt local, ne jamais fermer l'issue et ne pas
   lancer `/swarm`.

## Procédure : mise à jour de plan (`agent:planned`)

1. Lire l'issue avec
   `"$GH_BIN" issue view <NUMERO> --repo sferey-pro/blueprint --json number,title,body,labels,url`
   et ses commentaires filtrés par `jq` avec
   `"$GH_BIN" api --paginate repos/sferey-pro/blueprint/issues/<NUMERO>/comments --jq '[.[] | {id, user: .user.login, user_type: .user.type, created_at, updated_at, body}]'`.
2. Identifier le commentaire du plan (`plan_comment_id`, marqueur
   `<!-- blueprint-swarm-plan -->` ou fallback `/swarm`), l'éventuel
   commentaire `<!-- blueprint-human-decisions -->` (`decisions_comment_id`) et
   les commentaires humains publiés depuis leur dernière mise à jour. Inspecter
   les fichiers pertinents du dépôt (`docs/PROJECT.md`, `docs/CONTEXT.md`,
   `api/composer.json`, `api/src/`, `api/config/`, `api/tests/`, `docs/`) si nécessaire.
3. Mettre à jour le plan et les décisions :
   - Si les commentaires humains apportent des réponses ou ajustements au plan :
     mettre à jour directement le commentaire `plan_comment_id` en conservant
     `<!-- blueprint-swarm-plan -->` en première ligne :
     `jq -n --arg body ... '{body: $body}' | "$GH_BIN" api --method PATCH repos/sferey-pro/blueprint/issues/comments/<PLAN_COMMENT_ID> --input -`.
   - Si toutes les décisions humaines sont tranchées : mettre à jour
     l'éventuel commentaire `decisions_comment_id` via `PATCH` pour acter les
     choix retenus (en conservant `<!-- blueprint-human-decisions -->` en
     première ligne), puis retirer `agent:blocked` s'il est présent :
     `"$GH_BIN" issue edit <NUMERO> --repo sferey-pro/blueprint --remove-label agent:blocked`.
   - S'il reste des décisions humaines en suspens ou qu'une nouvelle ambiguïté
     bloquante apparaît : mettre à jour `decisions_comment_id` via `PATCH` (ou
     créer le commentaire avec `<!-- blueprint-human-decisions -->` en première
     ligne s'il n'existe pas) en ne listant que les points restants, et
     s'assurer que `agent:blocked` est appliqué :
     `"$GH_BIN" issue edit <NUMERO> --repo sferey-pro/blueprint --add-label agent:blocked`.
   - Si aucune modification du plan n'est nécessaire et qu'aucun blocage n'est
     en cours : ne pas modifier le commentaire du plan et résumer brièvement
     pourquoi dans la conversation.
4. Ne modifier aucun fichier du dépôt local, ne jamais fermer l'issue et ne pas
   lancer `/swarm`.

## Restitution finale

En fin d'exécution (mode interactif et autonome), fournir un court récapitulatif
factuel : numéro de l'issue, sous-mode exécuté (`analyze` ou `update-plan`),
liens des commentaires créés ou mis à jour et labels finaux.
