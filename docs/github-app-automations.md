# Authentification GitHub App des automatisations (`agent-gemini-sferey-pro`)

Ce guide documente la mise en place complète permettant aux automatisations Antigravity du dépôt `sferey-pro/blueprint` d'agir sur GitHub sous l'identité dédiée de la GitHub App **`agent-gemini-sferey-pro`** (affichée comme **`agent-gemini-sferey-pro[bot]`**), sans utiliser le compte GitHub personnel ni exposer `~/.config/gh`.

Il complète la section « Automatisations planifiées » du guide [Processus de développement assisté par l'IA](ai-development-process.md).

## 1. Pourquoi utiliser une GitHub App dédiée

Sur GitHub, l'auteur d'un commentaire d'issue, d'un changement de label/statut, d'un artifact d'issue ou d'une Pull Request est toujours déterminé par le jeton d'authentification utilisé par `gh`. L'API GitHub ne permet pas de choisir un nom d'auteur libre dans la requête.

L'utilisation d'une GitHub App dédiée apporte quatre bénéfices directs :

- **Traçabilité claire** : tous les commentaires de plan, les questions de blocage, les changements de statut, les artifacts HTML de livraison et les draft Pull Requests sont attribués à `agent-gemini-sferey-pro[bot]`.
- **Moindre privilège** : l'App est installée uniquement sur `sferey-pro/blueprint` avec les permissions minimales (`Contents`, `Issues`, `Pull requests`, `Metadata`). Les automatisations n'ont plus aucun accès à `~/.config/gh` (qui porte les sessions humaines).
- **Prévention des boucles dans le planner** : `blueprint-issues-swarm-planner/dispatch.py` peut filtrer directement les commentaires postés par le bot (`user.login == "agent-gemini-sferey-pro[bot]"` et `user.type == "Bot"`) pour ne réagir qu'aux vrais commentaires humains.
- **Aucun compte utilisateur supplémentaire** : contrairement à un compte machine, une GitHub App ne consomme pas de siège utilisateur, ne demande pas d'adresse email dédiée et émet des jetons d'installation à durée de vie courte (1 heure).

## 2. Vue d'ensemble du flux d'authentification

```mermaid
flowchart LR
    Sidecar["Sidecar Antigravity (sidecar.json)"] --> Dispatch["dispatch.py ou session IA déclenchée"]
    Dispatch --> Wrapper["gh-agent-gemini (~/.gemini/config/sidecars/)"]
    Wrapper --> Config["~/.config/gh-app/agent-gemini.json + agent-gemini.pem (0600)"]
    Wrapper --> Cache{"Jeton en cache valide > 5 min ?"}
    Cache -- "Oui" --> Exec["exec /usr/bin/gh (GH_TOKEN + GH_CONFIG_DIR isolé)"]
    Cache -- "Non" --> Jwt["Signature JWT RS256 via /usr/bin/openssl"]
    Jwt --> ApiToken["POST api.github.com/app/installations/{id}/access_tokens"]
    ApiToken --> WriteCache["Cache atomique 0600 (~/.local/state/blueprint-automations/gh_app_token.json)"]
    WriteCache --> Exec
    Exec --> GitHub["API GitHub (auteur : agent-gemini-sferey-pro[bot])"]
```

## 3. Prérequis côté organisation GitHub (`sferey-pro`)

Pour créer et installer une GitHub App dans l'organisation `sferey-pro`, le compte GitHub utilisé doit avoir le rôle **Owner** de l'organisation (un compte *Outside collaborator* ne peut ni accéder aux paramètres de l'organisation ni installer de GitHub App).

Vérification et gestion des rôles :

1. Ouvrir `https://github.com/orgs/sferey-pro/people` depuis un compte **Owner**.
2. Vérifier que le compte professionnel `sferey` est membre avec le rôle **Owner**.
3. Si l'ancien compte personnel (`Siniliote`) était propriétaire d'origine, transférer le rôle **Owner** à `sferey` avant de retirer `Siniliote` de l'organisation.

## 4. Création et paramétrage de la GitHub App

La GitHub App est créée directement dans l'organisation `sferey-pro` via `https://github.com/organizations/sferey-pro/settings/apps/new`.

### Paramètres retenus

| Section | Champ | Valeur configurée | Raison |
| --- | --- | --- | --- |
| Informations générales | **GitHub App name** | `agent-gemini-sferey-pro` (slug `agent-gemini-sferey-pro`) | Produit l'identité `agent-gemini-sferey-pro[bot]`. |
| Informations générales | **Description** | `Agent automatisé Antigravity / Gemini pour la planification, le développement et le suivi des issues et Pull Requests de sferey-pro.` | Valable à l'échelle de l'organisation. |
| Informations générales | **Homepage URL** | `https://sferey.com/` | Indépendante d'un dépôt unique ; modifiable ultérieurement (ex. page dédiée aux agents). |
| Identifying and authorizing users | **Callback URL**, **Request user authorization (OAuth)**, **Device Flow** | Vides / décochés (`Expire user authorization tokens` laissé coché par défaut) | Aucun flux OAuth utilisateur n'est utilisé ; les jetons d'installation expirent toujours après 1 heure. |
| Post installation | **Setup URL**, **Redirect on update** | Vide / décoché | Aucune étape post-installation distante. |
| Webhook | **Active** | **Décoché** | Les automatisations fonctionnent par polling planifié via `dispatch.py` ; aucun serveur webhook n'est exposé. |
| Repository permissions | **Contents** | `Read and write` | Nécessaire si une opération API manipule du contenu de dépôt ou des branches. |
| Repository permissions | **Issues** | `Read and write` | Lecture des issues/commentaires, publication de plans, gestion des labels/statuts et artifacts d'issue. |
| Repository permissions | **Metadata** | `Read-only` | Activé automatiquement par GitHub dès qu'une permission de dépôt est accordée. |
| Repository permissions | **Pull requests** | `Read and write` | Création et consultation des draft Pull Requests. |
| Organization / Account / Enterprise permissions | Tous les champs | `No access` | Principe de moindre privilège. |
| Subscribe to events | Tous les champs | Non cochés | Webhook désactivé. |
| Installation scope | **Where can this GitHub App be installed?** | **Only on this account** (`sferey-pro`) | Empêche toute installation externe à l'organisation. |

### Clé privée, avatar et installation sur `sferey-pro/blueprint`

1. **Générer la clé privée (`.pem`)** :
   - Dans le menu latéral gauche de la GitHub App (`https://github.com/organizations/sferey-pro/settings/apps/agent-gemini-sferey-pro`), ouvrir **Credentials > Key pairs**.
   - Cliquer sur **New key** : GitHub télécharge immédiatement un fichier `.private-key.pem` (non retéléchargeable par la suite).
   - Ne pas générer de **Client secret** (réservé à OAuth utilisateur).
2. **Configurer l'avatar** (optionnel) :
   - Dans **General > Display information**, téléverser un logo PNG carré à fond transparent (ex. `512x512`) pour éviter tout cadre carré visible dans le badge circulaire GitHub, quelle que soit la **Badge background color** choisie.
3. **Installer l'App sur le dépôt** :
   - Ouvrir **Install App** dans le menu de gauche, cliquer sur **Install** en face de `sferey-pro`, choisir **Only select repositories** > `sferey-pro/blueprint`, puis valider.
4. **Relever les deux identifiants de configuration** (non secrets, à renseigner localement hors Git) :
   - **Client ID** : affiché dans l'onglet **General** (format `Iv23...`, recommandé par GitHub comme champ `iss` du JWT à la place de l'App ID numérique).
   - **Installation ID** : identifiant numérique situé à la fin de l'URL de la page d'installation (`https://github.com/organizations/sferey-pro/settings/installations/<INSTALLATION_ID>`).

## 5. Stockage local des identifiants (hors dépôt Git)

Les identifiants de la GitHub App sont stockés dans un dossier dédié **`~/.config/gh-app`**, séparé de **`~/.config/gh`**.

Cette séparation est intentionnelle :

- `~/.config/gh` contient `hosts.yml` avec la session personnelle/interactive de la CLI `gh`.
- En plaçant la clé de l'App dans `~/.config/gh-app`, la sandbox des sidecars Antigravity n'a plus aucune permission de lecture sur `~/.config/gh` et ne peut pas basculer accidentellement sur un compte humain.

Commandes d'installation des identifiants sur le poste local :

```bash
mkdir -p ~/.config/gh-app
chmod 700 ~/.config/gh-app
mv ~/Downloads/*.private-key.pem ~/.config/gh-app/agent-gemini.pem
chmod 600 ~/.config/gh-app/agent-gemini.pem

cat <<'EOF' > ~/.config/gh-app/agent-gemini.json
{
  "client_id": "<CLIENT_ID_DE_LA_GITHUB_APP>",
  "installation_id": "<INSTALLATION_ID>",
  "private_key_path": "/home/sferey/.config/gh-app/agent-gemini.pem"
}
EOF
chmod 600 ~/.config/gh-app/agent-gemini.json
```

Ne jamais commiter `agent-gemini.pem`, `agent-gemini.json` ni `gh_app_token.json` dans le dépôt Git.

## 6. Fonctionnement du wrapper `gh-agent-gemini`

Le script versionné dans `.agents/automations/gh-agent-gemini` (installé dans `~/.gemini/config/sidecars/gh-agent-gemini` en `chmod 700`) sert de point d'entrée unique pour toutes les commandes `gh` exécutées par les automatisations et par les conversations IA déclenchées.

### Caractéristiques techniques

- **Aucune dépendance Python tierce** : utilise uniquement la bibliothèque standard Python 3 (`urllib`, `fcntl`, `base64`, `json`, `subprocess`) et `/usr/bin/openssl`.
- **Signature JWT RS256** : construit un JWT (`alg: RS256`, `typ: JWT`, `iat: now - 60`, `exp: now + 540`, `iss: client_id`, avec repli sur `app_id` si `client_id` est absent) et le signe via `openssl dgst -sha256 -sign <private_key_path>`. Le décalage de 60 secondes dans le passé tolère une légère dérive d'horloge tout en restant sous la limite GitHub de 10 minutes.
- **Cache de jeton sécurisé et renouvellement automatique** :
  - Demande un jeton d'installation via `POST https://api.github.com/app/installations/{installation_id}/access_tokens` (valide 1 heure).
  - Protège la lecture/écriture du cache par un verrou exclusif `fcntl.flock` (`gh_app_token.lock`) pour éviter les conditions de concurrence entre workers parallèles.
  - Écrit `~/.local/state/blueprint-automations/gh_app_token.json` de manière atomique avec des permissions `0600`.
  - Réutilise le jeton tant qu'il reste plus de 5 minutes avant `expires_at` (`TOKEN_REFRESH_MARGIN_S = 300`), ce qui permet à une session `/swarm` de durer plus d'une heure sans coupure d'authentification.
- **Isolation complète de `gh`** :
  - Supprime toute variable `GITHUB_TOKEN` héritée de l'environnement appelant.
  - Injecte le jeton d'installation dans `GH_TOKEN`.
  - Force `GH_CONFIG_DIR` vers un dossier vide dédié (`~/.local/state/blueprint-automations/gh-config/`, `chmod 700`) afin d'interdire à `/usr/bin/gh` de lire `~/.config/gh/hosts.yml`.
  - Remplace le processus courant par `/usr/bin/gh` via `os.execvpe` afin de préserver intégralement `stdin` (`--body-file -`, `--input -`), `stdout`, `stderr` et les codes de retour.

### Variables d'environnement de surcharge

Le wrapper utilise des valeurs par défaut adaptées au poste `/home/sferey`, mais cinq variables optionnelles permettent de le tester ou de l'adapter sans modifier le script :

| Variable | Valeur par défaut | Rôle |
| --- | --- | --- |
| `GH_APP_CONFIG` | `/home/sferey/.config/gh-app/agent-gemini.json` | Chemin du fichier JSON de configuration de l'App. |
| `GH_APP_STATE_DIR` | `/home/sferey/.local/state/blueprint-automations` | Dossier de cache du jeton, du verrou et du `GH_CONFIG_DIR` isolé. |
| `GH_APP_GH_BIN` | `/usr/bin/gh` | Chemin du binaire `gh` réel à exécuter. |
| `GH_APP_OPENSSL_BIN` | `/usr/bin/openssl` | Chemin du binaire `openssl` utilisé pour signer le JWT. |
| `GH_APP_API_BASE` | `https://api.github.com` | URL de base de l'API GitHub (surchargeable pour les tests locaux). |

## 7. Adaptation des sidecars et scripts `dispatch.py`

Les deux automatisations exportées dans `.agents/automations/` (`blueprint-issues-swarm-planner` et `blueprint-issues-swarm-dev`) ont été alignées sur trois points :

### Sandbox et permissions (`sidecar.json`)

- `sandbox.read_only_paths` déclare uniquement `/home/sferey/.config/gh-app` et `/home/sferey/.gemini/config/sidecars/gh-agent-gemini` (`/home/sferey/.config/gh` a été retiré).
- `sandbox.read_write_paths` conserve `/home/sferey/.local/state/blueprint-automations` (utilisé à la fois pour `planner_state.json`, `dev_state.json`, `gh_app_token.json`, `gh_app_token.lock` et `gh-config/`).
- `sandbox.allowed_http_hosts` conserve `api.github.com` (suffisant pour l'échange JWT contre jeton d'installation et pour les appels REST/GraphQL).
- `agent_permissions.workspace_uris` pointe vers `file:///home/sferey/project/blueprint`.
- `agent_permissions.access_grants` autorise explicitement les sous-commandes de `/home/sferey/.gemini/config/sidecars/gh-agent-gemini` (`issue list/view/comment/edit`, `api`, ainsi que `issue artifact *` et `pr create/list/view` côté dev), sans autoriser `gh` directement.

### Scripts `dispatch.py`, skills et tâches Castor

- `REPO_OWNER = "sferey-pro"`, `REPO_NAME = "blueprint"`, `REPO_DIR = "/home/sferey/project/blueprint"` (surchargeable par `BLUEPRINT_REPO_DIR`).
- `GH_BIN = "/home/sferey/.gemini/config/sidecars/gh-agent-gemini"` (surchargeable par `GH_AGENT_GEMINI_BIN`).
- Les prompts générés par `build_analyze_prompt`, `build_planned_update_prompt` et `build_dev_prompt` délèguent aux skills source de vérité `.agents/skills/blueprint-issue-plan/SKILL.md` et `.agents/skills/blueprint-issue-dev/SKILL.md`, qui imposent tous deux d'appeler `gh-agent-gemini` (et jamais `gh` directement) aussi bien en exécution planifiée qu'en exécution manuelle ciblée (`/blueprint-issue-plan`, `/blueprint-issue-dev`, `castor agent:plan`, `castor agent:dev`).
- Dans `blueprint-issues-swarm-planner/dispatch.py`, la détection des nouveaux commentaires humains (`newer_human`) exclut explicitement `BOT_LOGIN = "agent-gemini-sferey-pro[bot]"` et tout auteur ayant `user.type == "Bot"`. Conserver `gh-agent-gemini` en mode manuel garantit que ce filtrage reste cohérent.

### Distinction entre appels API GitHub et `git push`

- Toutes les opérations passant par `gh-agent-gemini` (commentaires d'issues, labels, statuts GraphQL, artifacts HTML, création de draft PR) utilisent le jeton d'installation de `agent-gemini-sferey-pro[bot]`.
- Les opérations Git locales (`git fetch`, `git push`) utilisent le remote SSH configuré sur le clone `/home/sferey/project/blueprint`, décrit dans la section suivante.

## 8. Isolation Git et SSH sur le poste local

Lorsque le poste local héberge plusieurs comptes GitHub (par exemple un compte d'entreprise, un compte personnel et le compte `sferey` pour l'organisation `sferey-pro`), l'isolation repose sur deux mécanismes complémentaires :

### Clé SSH dédiée et alias `~/.ssh/config`

GitHub interdit d'associer la même clé SSH publique à deux comptes différents. Une clé dédiée au compte `sferey` (`~/.ssh/id_ed25519_sferey`, ajoutée dans les clés SSH du compte `sferey`) est associée à un alias dédié avec `IdentitiesOnly yes` :

```sshconfig
# Compte sferey (organisation sferey-pro)
Host github-sferey-pro
  HostName github.com
  User git
  IdentityFile ~/.ssh/id_ed25519_sferey
  IdentitiesOnly yes

# Compte entreprise (par défaut sur github.com)
Host github.com
  HostName github.com
  User git
  IdentityFile ~/.ssh/id_ed25519
  IdentitiesOnly yes
```

Le dépôt local est cloné via cet alias :

```bash
git clone git@github-sferey-pro:sferey-pro/blueprint.git /home/sferey/project/blueprint
```

### Identité Git conditionnelle (`includeIf`)

Pour garantir que les commits créés sous `/home/sferey/project/` n'utilisent jamais l'adresse email d'entreprise, `~/.gitconfig` déclare une surcharge conditionnelle en fin de fichier (après le bloc `[user]` par défaut) :

```ini
[includeIf "gitdir:~/project/"]
    path = ~/.gitconfig-sferey-pro
```

Avec `~/.gitconfig-sferey-pro` :

```ini
[user]
    name = sferey
    email = sferey.pro@gmail.com
```

Vérification depuis `/home/sferey/project/blueprint` :

```bash
ssh -T git@github-sferey-pro
git config --show-origin user.name
git config --show-origin user.email
```

## 9. Déploiement local et vérification à blanc

Après chaque mise à jour de `.agents/automations/` sur `main`, recopier les fichiers dans `~/.gemini/config/sidecars/` :

```bash
cd /home/sferey/project/blueprint
git pull origin main
mkdir -p ~/.gemini/config/sidecars
cp .agents/automations/gh-agent-gemini ~/.gemini/config/sidecars/gh-agent-gemini
chmod 700 ~/.gemini/config/sidecars/gh-agent-gemini
cp -r .agents/automations/blueprint-issues-swarm-planner ~/.gemini/config/sidecars/
cp -r .agents/automations/blueprint-issues-swarm-dev ~/.gemini/config/sidecars/
```

Puis exécuter la vérification à blanc complète :

```bash
~/.gemini/config/sidecars/gh-agent-gemini api repos/sferey-pro/blueprint --jq .full_name
python3 ~/.gemini/config/sidecars/blueprint-issues-swarm-planner/dispatch.py --dry-run
python3 ~/.gemini/config/sidecars/blueprint-issues-swarm-dev/dispatch.py --dry-run
```

Résultat attendu :

- la première commande retourne `sferey-pro/blueprint` ;
- les deux `--dry-run` listent les issues filtrées sans erreur GraphQL ni création de conversation ;
- le fichier `~/.local/state/blueprint-automations/gh_app_token.json` est créé en `0600`.

Vérifier enfin dans le tableau de bord **Automations** d'Antigravity que les deux sidecars sont activés (un sidecar nouvellement copié démarre désactivé par défaut).

## 10. Maintenance, rotation de clé et dépannage

### Rotation de la clé privée `.pem`

Les clés privées de GitHub App n'expirent pas automatiquement et doivent être renouvelées périodiquement ou immédiatement en cas de soupçon de fuite :

1. Dans `https://github.com/organizations/sferey-pro/settings/apps/agent-gemini-sferey-pro`, ouvrir **Credentials > Key pairs > New key**.
2. Remplacer `~/.config/gh-app/agent-gemini.pem` (`chmod 600`).
3. Purger le cache local pour forcer l'émission d'un nouveau jeton avec la nouvelle clé :
   ```bash
   rm -f ~/.local/state/blueprint-automations/gh_app_token.json
   ~/.gemini/config/sidecars/gh-agent-gemini api repos/sferey-pro/blueprint --jq .full_name
   ```
4. Une fois le test validé, supprimer l'ancienne clé dans **Credentials > Key pairs > Delete** sur GitHub.

### Dépannage courant

| Symptôme | Cause probable | Action corrective |
| --- | --- | --- |
| `Configuration GitHub App introuvable` | `~/.config/gh-app/agent-gemini.json` absent ou chemin différent. | Créer le fichier selon la section 5 ou définir `GH_APP_CONFIG`. |
| `HTTP 401` lors de la demande de jeton | `client_id` incorrect, clé `.pem` révoquée ou horloge système décalée. | Vérifier `client_id` dans `agent-gemini.json`, l'empreinte de la clé dans **Credentials > Key pairs** et l'heure système (`date -u`). |
| `HTTP 404` sur `/app/installations/{id}/access_tokens` | `installation_id` invalide ou App désinstallée de `sferey-pro`. | Vérifier l'Installation ID dans `https://github.com/organizations/sferey-pro/settings/installations`. |
| `HTTP 403 Resource not accessible by integration` | Permission manquante sur la GitHub App ou dépôt non sélectionné dans l'installation. | Vérifier les permissions dépôt (`Contents`, `Issues`, `Pull requests` en `Read and write`) et la liste des dépôts autorisés, puis purger `gh_app_token.json`. |
| Erreur d'accès fichier en exécution sidecar | Chemin absent de `sandbox.read_only_paths` ou `sandbox.read_write_paths`. | Vérifier que `sidecar.json` copié dans `~/.gemini/config/sidecars/` correspond à `.agents/automations/` et que les chemins utilisateurs sont exacts. |
