# DGTT Hub V1.2 — Dossier sécurité

Branche : `security-kiosk-v1.2`, construite à partir de la V1.1. **Non fusionnée dans `main`, non déployée** : en attente de validation humaine.

| # | Document | Contenu |
|---|---|---|
| 01 | [Audit initial](01_AUDIT_INITIAL.md) | diagnostic avant correction : dépendances, constats C1 à C13, plan |
| 02 | [Vulnérabilités](02_VULNERABILITES.md) | avant et après, corrections, vulnérabilités résiduelles et justification |
| 03 | [HTTPS et WSS](03_HTTPS_WSS.md) | passerelle, TLS, en-têtes, certificats, renouvellement, application TV |
| 04 | [Authentification et sessions](04_AUTHENTIFICATION_SESSIONS.md) | cookie Sanctum, CSRF, session unique, révocation, force brute, rôles |
| 05 | [Données personnelles](05_DONNEES_PERSONNELLES.md) | pièces privées, synthèse vocale locale, chiffrement, journal inaltérable, conservation |
| 06 | [Sauvegarde, restauration, continuité](06_SAUVEGARDE_RESTAURATION_CONTINUITE.md) | sauvegardes chiffrées, vérification automatique, RPO/RTO, bascule et retour |
| 07 | [Rapport de tests et de recette](07_RAPPORT_TESTS_RECETTE.md) | résultats des tests automatisés et des essais de bout en bout |
| 08 | [Déploiement et retour arrière](08_GUIDE_DEPLOIEMENT_RETOUR_ARRIERE.md) | migrations, procédure, contrôles, rollback |

## Correspondance avec les constats de l'audit

| Constat | Correction V1.2 | Document |
|---|---|---|
| Dépendances vulnérables (Next 14, Laravel 11…) | Next 15.5 / React 19, Laravel 12, dompdf 3 : `npm audit` et `composer audit` à 0 | 02 |
| C1 Pièces publiques | disque privé, route authentifiée et journalisée, commande de migration | 05 |
| C2 Jeton dans le `localStorage` | cookie de session HttpOnly, Secure et SameSite, CSRF | 04 |
| C3 Force brute, échecs non tracés | blocage par compte et par poste, journal des connexions | 04 |
| C4 Appelant trop permissif | accès limité à la file d'appel | 04 |
| C5 Journal limité et modifiable | tous les rôles, consultations et refus, ajout seul (déclencheurs) | 05 |
| C6 Noms envoyés à Google | synthèse vocale locale par défaut | 05 |
| C7 Ports en clair, sans en-têtes | passerelle HTTPS unique, TLS 1.2 et plus, en-têtes, WSS | 03 |
| C8 Secrets faibles par défaut | secrets obligatoires (compose), refus des valeurs faibles (`deploy.sh`) | 08 |
| C9 `AUTO_MIGRATE=true` | `false` partout, migrations après sauvegarde | 08 |
| C10 Sauvegardes manuelles et en clair | chiffrées, planifiées, copiées hors du serveur, vérifiées, alertes | 06 |
| C11 `.env.local` versionné | retiré du suivi, gabarit `.env.example` | 02 |
| C12 Images en fin de vie | node:22, mises à jour système des images, npm retiré de l'image d'exécution | 02 |
| C13 TV en HTTP uniquement | HTTPS/WSS vérifiés, autorité interne embarquable | 03 |
