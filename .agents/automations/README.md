# Automatisations Antigravity (Blueprint)

Ce dossier contient l'export des automatisations planifiées Antigravity (`sidecar.json` et `dispatch.py`) utilisées pour traiter les issues GitHub du dépôt `sferey-pro/blueprint`.

## Automatisations exportées

| Identifiant | Nom affiché | Planification (Europe/Paris) | Rôle |
| --- | --- | --- | --- |
| `blueprint-issues-swarm-planner` | Veille issues Blueprint & plan Swarm | Lundi à vendredi à 21h00 | Détecte les issues `agent:analyze` (débloquées, hors Draft) et `agent:planned` (nouveaux commentaires) et ouvre jusqu'à 3 conversations dédiées. |
| `blueprint-issues-swarm-dev` | Développement issues Blueprint (Swarm) | Lundi à vendredi à 21h30 | Détecte au maximum 1 issue `agent:ready` (débloquée, hors Draft) et ouvre une conversation dédiée exécutant `/swarm`, revue de code, rapport HTML et draft PR. |

## Prérequis

- Antigravity installé avec le support des sidecars planifiés (`~/.gemini/config/sidecars/`).
- `python3` disponible sur `/usr/bin/python3`.
- CLI GitHub `gh` disponible sur `/usr/bin/gh` et authentifiée sur `sferey-pro/blueprint` (`~/.config/gh`).
- `jq` et `castor` installés pour l'exécution des prompts déclenchés.

## Installation locale

1. Copiez les deux dossiers dans `~/.gemini/config/sidecars/` :

```bash
mkdir -p ~/.gemini/config/sidecars
cp -r .agents/automations/blueprint-issues-swarm-planner ~/.gemini/config/sidecars/
cp -r .agents/automations/blueprint-issues-swarm-dev ~/.gemini/config/sidecars/
```

2. Si votre répertoire utilisateur ou le chemin du dépôt diffère de `/home/sferey` ou `/home/sferey/blueprint`, adaptez les chemins absolus dans les fichiers `sidecar.json` et `dispatch.py` copiés :
   - chemin du script `dispatch.py` dans `args` ;
   - chemins `sandbox.read_only_paths` (`~/.config/gh`) et `sandbox.read_write_paths` (`~/.local/state/blueprint-automations`) ;
   - `agent_permissions.workspace_uris` (`file:///.../blueprint`) ;
   - `STATE_DIR` et le chemin du dépôt dans les prompts de `dispatch.py`.

3. Activez chaque automatisation depuis le tableau de bord **Automations** d'Antigravity. Une automatisation copiée dans `~/.gemini/config/sidecars/` démarre toujours désactivée tant qu'elle n'est pas activée manuellement.

## Vérification à blanc

Chaque script `dispatch.py` accepte l'option `--dry-run` pour tester la requête GraphQL et le filtrage des issues sans ouvrir de conversation ni modifier l'état local :

```bash
python3 ~/.gemini/config/sidecars/blueprint-issues-swarm-planner/dispatch.py --dry-run
python3 ~/.gemini/config/sidecars/blueprint-issues-swarm-dev/dispatch.py --dry-run
```

## État local

Les deux scripts enregistrent leur état d'exécution (issues déjà déclenchées et empreintes de commentaires déjà relus) en dehors du dépôt, dans `~/.local/state/blueprint-automations/` :

- `planner_state.json` ;
- `dev_state.json`.
