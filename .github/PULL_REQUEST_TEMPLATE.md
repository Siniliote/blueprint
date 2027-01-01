## Résumé

Décrire de manière factuelle ce qui change et pourquoi.

Closes #

## Documentation (Docs-as-Code)

Cochez l'option applicable (voir `docs/adr/0005-documentation-continue-docs-as-code.md` et `docs/PROJECT.md`) :

- [ ] La documentation concernée a été mise à jour dans cette PR (`docs/adr/`, `docs/domain/`, `docs/features/`, `docs/ops/`, `docs/CONTEXT.md`, `docs/PROJECT.md` ou `README.md`).
- [ ] `no-doc-needed` : aucun changement de comportement, de contrat, d'invariant ou de configuration d'exploitation. Motif : _à préciser_.

### Contrats et outils associés

- [ ] `castor docs:check` passe sans erreur et aucun marqueur `[À vérifier]` non résolu ne subsiste.
- [ ] Si un endpoint HTTP (`api/src/*/UserInterface/Http/`) a changé : la collection Bruno (`docs/PROJECT.md` Section 4) est mise à jour ou une PR Bruno associée est ouverte.

## Vérifications

- [ ] `castor qa:fast` passe.
- [ ] `castor qa` passe (pour les changements multi-couches ou avant merge).
