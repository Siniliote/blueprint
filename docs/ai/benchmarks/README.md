# Protocole de benchmark tokens `/swarm`

Ce guide définit la méthode de mesure Avant / Après utilisée pour évaluer les
optimisations de consommation de tokens des sessions `/swarm` sur ce dépôt.

La référence Avant (baseline) provient de la session complète de l'issue #5
([`docs/ai/swarm-tokens-issue-5.md`](../swarm-tokens-issue-5.md)) et est figée au
format machine dans
[`docs/ai/benchmarks/swarm-issue-5-baseline.json`](swarm-issue-5-baseline.json).

---

## 1. Principes du protocole retenu (Protocole B à modèle constant)

1. **Modèle constant** : la session mesurée utilise le même modèle principal
   que la baseline (`gemini-4-neon-high`) afin d'isoler l'effet des
   optimisations d'architecture et de contexte (sans biais lié au routage de
   modèles).
2. **Coût marginal nul** : la comparaison s'effectue sur la prochaine issue
   multi-tranches réelle du backlog plutôt que par rejeu synthétique payant.
3. **KPIs normalisés** : comme deux issues n'ont pas la même taille, la
   comparaison s'appuie sur des indicateurs ramenés par appel LLM et pour 100
   lignes ajoutées (`git diff --shortstat`), ainsi que sur un coût pondéré
   équivalent (`input + 0.1 * cache_read + 5 * output`).
4. **Garde-fous qualité obligatoires** : toute économie de tokens n'est validée
   que si les portes qualité restent vertes (`castor qa` 9/9 outils, 0 erreur
   PHPStan / PHPArkitect, MSI Infection >= 90 %).

---

## 2. Exécution des mesures avec `castor agent:metrics`

### Projection contrefactuelle sur la baseline (0 token LLM)

```bash
castor agent:metrics --simulate-baseline=docs/ai/benchmarks/swarm-issue-5-baseline.json
```

### Mesure et comparaison d'une session `/swarm` réelle

À la fin d'une session `/swarm`, passez l'identifiant de conversation du
coordinateur (visible sous `~/.gemini/antigravity/brain/<conversation-id>`) et
la plage Git livrée :

```bash
castor agent:metrics \
  --coordinator=<CONVERSATION_ID> \
  --label=issue-6 \
  --git-range=main..HEAD \
  --infection-msi=96.8 \
  --output-json=docs/ai/benchmarks/swarm-issue-6.json \
  --compare=docs/ai/benchmarks/swarm-issue-5-baseline.json
```

Le script `.agents/tools/swarm_metrics.py` découvre automatiquement les
`transcript_full.jsonl` des workers liés dans le répertoire Antigravity et
affiche le tableau comparatif Avant / Après.

### Comparaison directe de deux fichiers JSON enregistrés

```bash
castor agent:metrics \
  --compare-files=docs/ai/benchmarks/swarm-issue-5-baseline.json \
  --compare-files=docs/ai/benchmarks/swarm-issue-6.json
```

---

## 3. KPIs de référence et cibles

| KPI | Baseline issue #5 (Avant) | Cible Après |
| --- | ---: | ---: |
| Contexte moyen par appel | 160 594 tok | < 90 000 tok |
| Contexte max d'un agent | 417 646 tok | < 180 000 tok |
| Part des pics cache-miss (`> 30k`) dans `input` | 62,1 % | < 10 % |
| `cache_read_tokens` / 100 LOC | 561 621 tok | < 280 000 tok |
| `input_tokens` frais / 100 LOC | 41 503 tok | < 15 000 tok |
| Coût pondéré équivalent / 100 LOC | 116 644 eq-tok | < 55 000 eq-tok |
| Qualité (`castor qa` / Infection MSI) | 9/9 outils, 97,41 % | 9/9 outils, >= 90 % |
