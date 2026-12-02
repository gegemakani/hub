# DGTT Hub V1.2 — Rapport de recette : borne, disponibilité, affectation, appel

**Date** : 26/11/2026. **Branche** : `security-kiosk-v1.2`. **Environnement** : poste de développement, base de **copie** (jamais la production), pile locale (API, Reverb, frontend en build de production), Chrome sans interface, émulateur Android TV.

## 1. Synthèse

| Domaine | Résultat |
|---|---|
| Tests automatisés backend (PHPUnit) | ✅ **74/74** (458 assertions) — dont 30 pour ce module, 44 existants sans régression |
| Tests automatisés application TV | ✅ **47/47** — dont 6 pour les appels de la borne |
| Frontend | ✅ `tsc` sans erreur, `next build` réussi |
| Recette navigateur de bout en bout (borne + agent, vrais clics) | ✅ **21/21** |
| Application Android TV réelle (HTTPS/WSS, autorité interne) | ✅ appel d'une demande de la borne affiché en temps réel, sans numéro |

## 2. Tests automatisés backend — `tests/Feature/BorneAffectationTest.php`

| § du cahier | Scénarios couverts |
|---|---|
| 18 Borne | 10 parcours (permis / carte grise × nouveau, détérioration, perte, vol, autre) ; précision obligatoire pour « autre » ; motif interdit pour une nouvelle demande ; clé absente, inconnue ou révoquée refusée ; information → G07 sans demande ni rotation ; G07 exclu même disponible ; réponse sans référence ni ticket |
| 19 Connexion / disponibilité | connexion ⇒ CONNECTÉ — NON DISPONIBLE ; non disponible ⇒ aucune demande ; DISPONIBLE ⇒ éligible et file traitée ; pause et fin de disponibilité ⇒ exclus ; déconnexion ⇒ DÉCONNECTÉ ; reconnexion sans réactivation ; présence expirée ⇒ exclu immédiatement puis DÉCONNECTÉ ; heartbeat sans effet sur la disponibilité ; OCCUPÉ exclu ; fin de traitement sans retour en DISPONIBLE ; sans guichet actif ou compte suspendu ⇒ aucune affectation |
| 20 Affectation | Round-Robin G01 → G03 → G08 → G01… avec G02 occupé, G04 déconnecté, G05 en pause, G06 non disponible, G07 information ; aucun agent ⇒ attente puis affectation automatique ; jamais deux affectations ; déconnexion après affectation ⇒ conservée, signalée, réaffectation justifiée avec historique ; pause après affectation ⇒ maintien décidé et tracé |
| 21 Préenregistrement | accès refusé à un autre guichet (lecture, prise en charge, appel) ; liste limitée au guichet ; préremplissage et fiche existante proposée ; dossier lié, TRAITÉE, agent et date ; seconde création refusée (409, aucun dossier créé) ; type incohérent refusé |
| 22 Appel | appel répété (2), table `appels` sans dossier, écran : `numero` vide, `annonce` « Madame Grâce MOUANDA », `cle` technique ; appel pendant l'enrôlement ⇒ reste EN COURS ; demande annulée non appelable ; historique conservé |
| Traçabilité | historiques en ajout seul (suppression refusée par PostgreSQL) ; intervention du superviseur tracée (origine, auteur, journal d'audit) et jamais vers DISPONIBLE |
| 15 Pilotage | indicateurs calculés sur les données réelles (total, services, statuts, information, temps) ; filtre par service ; export Excel (fichier XLSX valide) et PDF ; refus aux guichetiers ; bornes : clé affichée une seule fois, empreinte seule stockée, révocation effective |

## 3. Recette navigateur de bout en bout (21/21)

Deux navigateurs réels : la borne (1920 × 1080, saisie au **clavier virtuel**) et un agent de guichet.

> Mise à jour du 02/12/2026 : le clavier virtuel intégré à la page a été retiré à la demande de la DGTT. La borne utilise désormais le clavier de l'appareil, avec des champs de saisie standard. Le filtrage des caractères et la validation sont inchangés.

| # | Contrôle | Résultat |
|---|---|---|
| 1 | Écran d'accueil : titre, sous-titre, trois grands boutons | ✅ |
| 2 | Parcours duplicata de permis (perte), civilité, saisie, vérification | ✅ |
| 3 | Aucun agent disponible : message d'attente, aucun guichet affiché | ✅ |
| 4 | Aucun numéro de ticket ou de passage | ✅ |
| 5 | Agent connecté : « Vous êtes connecté, mais vous ne recevez pas de nouveaux usagers. » | ✅ |
| 6 | Aucune demande tant qu'il n'est pas disponible | ✅ |
| 7 | « PASSER EN DISPONIBLE » → « VOUS ÊTES DISPONIBLE » | ✅ |
| 8 | La demande en attente lui est affectée dès l'activation | ✅ |
| 9 | **Temps réel** : la demande suivante apparaît chez l'agent sans rechargement (< 10 s) | ✅ |
| 10 | Borne : guichet effectivement attribué (G03) | ✅ |
| 11 | Demande d'information → G07 | ✅ |
| 12 | En-tête OCCUPÉ pendant l'enrôlement | ✅ |
| 13 | COMMENCER L'ENRÔLEMENT → formulaire officiel | ✅ |
| 14 | Préremplissage nom, prénom, téléphone, adresse | ✅ |
| 15 | Motif du duplicata repris (« Perte ») | ✅ |
| 16 | Bouton APPELER en haut à droite du formulaire d'identification | ✅ |
| 17 | Après appel et rappel : « Appelé 2 fois · dernier appel … · guichet » | ✅ |
| 18 | Écran d'appel : « Monsieur Jean DUPONT », sans numéro | ✅ |
| 19 | Dossier officiel créé depuis le formulaire | ✅ |
| 20 | Après traitement, l'agent n'est PAS redevenu disponible | ✅ |
| 21 | Demande TRAITÉE et liée au dossier | ✅ |

## 4. Application Android TV

APK V1.2 (HTTPS + WSS, autorité interne embarquée) sur émulateur Android TV, derrière la passerelle HTTPS : abonnement WSS `queue-display`, puis appel d'une demande de la borne (« Madame Pauline NGOMA », duplicata de carte grise pour vol) → affichage immédiat « PAULINE NGOMA — GUICHET 03 », **heure seule, aucun numéro**, à côté des appels de dossiers existants (compatibilité conservée).

## 5. Anomalies trouvées pendant la recette et corrigées

| Anomalie | Correction |
|---|---|
| Colonne ambiguë dans la réaffectation vers un guichet (500) | colonnes qualifiées (test automatisé) |
| La limite de groupe de l'API (60/min, V1) bloquait un poste actif en temps réel (429 sur la présence → barre de disponibilité masquée) | limiteur nommé : 600/min par agent authentifié, 60/min par IP sinon |
| Borne : une configuration chargée tardivement ramenait l'usager à l'accueil en plein parcours | la configuration ne quitte que l'écran de configuration ; clé disponible dès l'ouverture |
| En-tête de disponibilité non rafraîchi après une navigation interne | signal local après prise en charge, libération, clôture et création du dossier |
| Champ motif dupliqué sur `dossiers` | supprimé : reprise dans le champ existant du formulaire officiel |

## 6. Régression

Les 44 tests existants (sécurité V1.2, doublons de permis, file d'attente, administrateur, statistiques) passent. Les appels de dossiers continuent d'être affichés et annoncés sur l'écran web et la TV.

## 7. Limites

- Recette sur base de copie et pile locale ; pas de test de charge réel (simultanéité garantie par verrous PostgreSQL et testée unitairement).
- En développement local, `frontend/.env.local` doit contenir la même clé Reverb que le backend pour le temps réel (en production, une seule variable `REVERB_APP_KEY`).
- L'appel vocal réel (haut-parleurs) n'est pas vérifiable dans un émulateur sans son ; le texte annoncé est vérifié par les tests.
