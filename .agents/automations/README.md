# Automatisations Antigravity (Blueprint)

Ce dossier contient l'export des automatisations planifiées Antigravity (`sidecar.json`, `dispatch.py` et le wrapper `gh-agent-gemini`) utilisées pour traiter les issues GitHub du dépôt `sferey-pro/blueprint` sous l'identité de la GitHub App `agent-gemini-sferey-pro[bot]`.

## Automatisations exportées

Les deux automatisations planifiées s'appuient sur deux skills versionnés dans `.agents/skills/` comme source de vérité unique (`blueprint-issue-plan` et `blueprint-issue-dev`). Les scripts `dispatch.py` assurent le pré-filtre GraphQL, les garde-fous stricts, la gestion de l'état local et la délégation vers ces skills.

| Identifiant | Nom affiché | Skill associé | Planification (Europe/Paris) | Rôle |
| --- | --- | --- | --- | --- |
| `blueprint-issues-swarm-planner` | Veille issues Blueprint & plan Swarm | `blueprint-issue-plan` | Lundi à vendredi à 21h00 | Détecte les issues `agent:analyze` (débloquées, hors Draft) et `agent:planned` (nouveaux commentaires humains) et ouvre jusqu'à 3 conversations dédiées. |
| `blueprint-issues-swarm-dev` | Développement issues Blueprint (Swarm) | `blueprint-issue-dev` | Lundi à vendredi à 21h30 | Détecte au maximum 1 issue `agent:ready` (débloquée, hors Draft, avec plan validé) et ouvre une conversation dédiée exécutant `/swarm`, revue de code, rapport HTML et draft PR. |

## Prérequis

- Antigravity installé avec le support des sidecars planifiés (`~/.gemini/config/sidecars/`).
- `python3` disponible sur `/usr/bin/python3` et `openssl` disponible sur `/usr/bin/openssl`.
- CLI GitHub `gh` disponible sur `/usr/bin/gh`.
- GitHub App `agent-gemini-sferey-pro` installée sur `sferey-pro/blueprint` (permissions dépôt : `Contents: Read and write`, `Issues: Read and write`, `Pull requests: Read and write`, `Metadata: Read-only`).
- `jq` et `castor` installés pour l'exécution des prompts déclenchés.

## Installation locale

1. Placez la clé privée `.pem` et la configuration de la GitHub App dans `~/.config/gh-app/` (en dehors du dépôt Git et séparément de `~/.config/gh`) :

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

2. Copiez le wrapper et les deux dossiers d'automatisations dans `~/.gemini/config/sidecars/` :

```bash
mkdir -p ~/.gemini/config/sidecars
cp .agents/automations/gh-agent-gemini ~/.gemini/config/sidecars/gh-agent-gemini
chmod 700 ~/.gemini/config/sidecars/gh-agent-gemini
cp -r .agents/automations/blueprint-issues-swarm-planner ~/.gemini/config/sidecars/
cp -r .agents/automations/blueprint-issues-swarm-dev ~/.gemini/config/sidecars/
```

3. Si votre répertoire utilisateur ou le chemin du dépôt diffère de `/home/sferey` ou `/home/sferey/project/blueprint`, adaptez les chemins absolus dans `sidecar.json`, `dispatch.py` et `gh-agent-gemini` copiés :
   - chemin du script `dispatch.py` dans `args` ;
   - chemins `sandbox.read_only_paths` (`~/.config/gh-app` et `~/.gemini/config/sidecars/gh-agent-gemini`) et `sandbox.read_write_paths` (`~/.local/state/blueprint-automations`) ;
   - `agent_permissions.workspace_uris` (`file:///.../blueprint`) et `access_grants` ;
   - `REPO_DIR`, `GH_BIN` et `STATE_DIR` dans `dispatch.py`.

4. Activez chaque automatisation depuis le tableau de bord **Automations** d'Antigravity. Une automatisation copiée dans `~/.gemini/config/sidecars/` démarre toujours désactivée tant qu'elle n'est pas activée manuellement.

## Vérification à blanc

Testez d'abord le wrapper GitHub App (vérifie la signature JWT RS256, l'obtention du jeton d'installation et l'accès au dépôt sans toucher à `~/.config/gh`) :

```bash
~/.gemini/config/sidecars/gh-agent-gemini api repos/sferey-pro/blueprint --jq .full_name
```

Chaque script `dispatch.py` accepte ensuite l'option `--dry-run` pour tester la requête GraphQL et le filtrage des issues sans ouvrir de conversation ni modifier l'état local :

```bash
python3 ~/.gemini/config/sidecars/blueprint-issues-swarm-planner/dispatch.py --dry-run
python3 ~/.gemini/config/sidecars/blueprint-issues-swarm-dev/dispatch.py --dry-run
```

## Exécution ciblée sur une issue précise

Les mêmes workflows peuvent cibler une issue GitHub précise à la demande, en conservant l'identité `agent-gemini-sferey-pro[bot]` (`gh-agent-gemini`) et tous les garde-fous stricts (issue `OPEN`, hors `Draft`, labels `agent:*` attendus, aucun bloqueur ou sous-issue ouvert, verrou mono-issue `In progress` et présence du plan pour le développement) :

1. **Depuis le chat Antigravity (Skills)** :
   - `/blueprint-issue-plan <numero>` pour analyser une issue `agent:analyze` ou mettre à jour un plan `agent:planned` ;
   - `/blueprint-issue-dev <numero>` pour développer une issue `agent:ready` via l'outil `swarm`.
2. **Depuis le terminal via Castor (session `agy` fraîche)** :

```bash
castor agent:plan 42 --dry-run
castor agent:plan 42
castor agent:dev 42 --dry-run
castor agent:dev 42
```

Options disponibles sur `castor agent:plan`, `castor agent:dev` et directement sur `dispatch.py --issue <N>` :

- `--dry-run` : vérifie les garde-fous sans lancer de session ni modifier l'état local ;
- `--ignore-local-state` : ignore uniquement la déduplication du fichier d'état local (`planner_state.json` / `dev_state.json`), sans jamais contourner les garde-fous GitHub ;
- `--print` : exécute `agy -p` en mode non interactif au lieu de `agy -i` ;
- `--launcher=agy|agentapi`, `--mode=interactif|autonome`, `--model=<id>`, `--effort=low|medium|high|xhigh|max`.

En cas de refus par un garde-fou sur une issue ciblée, le script retourne le code de sortie `2` et affiche la cause du blocage sur `stderr`.

## État local et cache de jeton

Les scripts enregistrent leur état et le cache temporaire du jeton d'installation (rafraîchi automatiquement avant expiration des 60 minutes, avec droits `0600`) en dehors du dépôt, dans `~/.local/state/blueprint-automations/` :

- `planner_state.json` ;
- `dev_state.json` ;
- `gh_app_token.json` et `gh_app_token.lock` ;
- `gh-config/` (dossier vide isolant `GH_CONFIG_DIR` pour empêcher toute lecture de `~/.config/gh`).
