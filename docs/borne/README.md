# DGTT Hub V1.2 — Borne d'accueil et automatisation de l'accueil

Branche `security-kiosk-v1.2` (après la sécurisation, `docs/securite/`). **Non fusionnée, non déployée.**

| # | Document | Contenu |
|---|---|---|
| 01 | [Conception technique](01_CONCEPTION_TECHNIQUE.md) | principes, réutilisation de l'existant, modèle de données, états des agents, Round-Robin, cycle de vie, temps réel, droits |
| 02 | [API](02_API.md) | routes de la borne, de la disponibilité, des demandes, de la supervision et de l'administration |
| 03 | [Rapport de recette](03_RAPPORT_RECETTE.md) | 74 tests backend, 47 tests TV, 21/21 en navigateur, TV réelle, anomalies corrigées |
| 04 | [Déploiement et retour arrière](04_DEPLOIEMENT_RETOUR_ARRIERE.md) | mise en service, paramètres, contrôles, rollback |

## Écrans

| Écran | Adresse | Utilisateurs |
|---|---|---|
| Borne tactile | `/borne` | public (borne enregistrée) |
| Disponibilité (en-tête) | toutes les pages | guichetiers |
| Demandes préenregistrées | `/preenregistrements` | guichetiers (leur guichet), superviseurs, administrateurs |
| Formulaire officiel prérempli + APPELER | `/dossiers/nouveau?preenregistrement=…` | guichetiers |
| Supervision de l'accueil + tableau de bord | `/supervision` | superviseurs, administrateurs |
| Bornes d'accueil | `/admin/bornes` | administrateurs |
| Écran d'appel / TV | `/display/queue`, DGTT HUB TV | public |
