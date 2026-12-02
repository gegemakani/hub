# DGTT Hub V1.2 — Déploiement de la borne et retour arrière

> Aucune fusion vers `main` ni aucun déploiement sans **validation humaine explicite**. Procédure générale : `docs/securite/08_GUIDE_DEPLOIEMENT_RETOUR_ARRIERE.md`.

## 1. Déploiement

1. `./deploy.sh` : sauvegarde chiffrée vérifiée, puis migration additive `2026_11_27_100000_create_borne_preenregistrement_tables` (après confirmation).
2. Nouveau service **`scheduler`** (docker-compose) : expiration de la présence des agents et relance des affectations chaque minute. Vérifier : `docker compose logs scheduler`.
3. **Guichets** (Administration → Guichets, colonne « Type (borne) ») : G01–G06 et G08–G12 « Enrôlement », G07 « Information », CAISSE et BIO « Hors borne » (valeurs posées par la migration, à contrôler).
4. **Agents** : chaque guichetier doit être affecté à son guichet (Administration → Utilisateurs).
5. **Borne** : Administration → Bornes d'accueil → « Créer la borne » → noter la clé (affichée une seule fois). Sur l'appareil tactile : navigateur en mode kiosque **et navigation privée** sur `https://<serveur>/borne`, puis saisir la clé. La navigation privée empêche le navigateur de proposer les saisies des usagers précédents, mais elle efface aussi la clé à chaque fermeture du navigateur. Pour une borne qui redémarre seule, préférez un profil dédié avec la saisie automatique désactivée. Accès caché aux réglages : 5 touches rapides sur l'emblème.
   - **Clavier** : la borne utilise le **clavier de l'appareil** (pas de clavier intégré à la page). Il s'ouvre au toucher d'un champ.
     - **Windows** : Paramètres → Heure et langue → Saisie → Clavier tactile → « Afficher le clavier tactile quand aucun clavier n'est connecté » (ou « Toujours »).
     - **Ubuntu (GNOME)** : Paramètres → Accessibilité → Saisie → « Clavier visuel » activé.
   - Exemple Windows : `msedge --kiosk https://<serveur>/borne --edge-kiosk-type=fullscreen --inprivate`.
   - Exemple Ubuntu : `chromium --kiosk --incognito https://<serveur>/borne`.
   - La touche « Entrée » (ou « Suivant ») du clavier passe au champ suivant.
6. **TV** : réinstaller l'APK V1.2 (HTTPS, voir `docs/securite/03_HTTPS_WSS.md` § 6).
7. Former les agents : « PASSER EN DISPONIBLE » est obligatoire à chaque prise de poste et après chaque traitement.

Paramètres (`.env`, facultatifs) :

| Variable | Défaut | Rôle |
|---|---|---|
| `PRESENCE_HEARTBEAT_SECONDES` | 30 | fréquence du signal de présence |
| `PRESENCE_EXPIRATION_SECONDES` | 90 | délai avant exclusion puis DÉCONNECTÉ |
| `BORNE_DELAI_INACTIVITE_SECONDES` | 60 | retour automatique à l'accueil de la borne |
| `BORNE_DELAI_CONFIRMATION_SECONDES` | 20 | durée de l'écran de confirmation |
| `BORNE_LIMITE_PAR_MINUTE` | 20 | demandes acceptées par borne et par minute |
| `BORNE_GUICHET_INFORMATION` | G07 | repli si aucun guichet de type « information » |

## 2. Contrôles après déploiement

| Contrôle | Attendu |
|---|---|
| Un agent se connecte | « Vous êtes connecté, mais vous ne recevez pas de nouveaux usagers. » |
| Borne, aucun agent disponible | « Votre demande a bien été enregistrée. Tous nos guichets… » |
| Agent → PASSER EN DISPONIBLE | la demande en attente lui est affectée |
| Borne suivante | « Veuillez vous présenter au guichet G0x » |
| COMMENCER L'ENRÔLEMENT → APPELER | annonce par le nom sur l'écran et la TV |
| Création du dossier | demande TRAITÉE, agent CONNECTÉ — NON DISPONIBLE |
| Supervision accueil | connexion et disponibilité affichées séparément |

## 3. Retour arrière

- **Désactiver la borne sans retour de version** : révoquer la borne (Administration → Bornes d'accueil). Les agents peuvent continuer à travailler comme en V1.1 (le formulaire officiel fonctionne sans demande préenregistrée).
- **Retour au code V1.1** : la migration est additive ; la V1.1 ignore les nouvelles tables et la colonne `guichets.type`. **Point d'attention** : `appels.dossier_id` est devenu facultatif ; la V1.1 lit les appels par jointure sur les dossiers, les appels de demandes de la borne (sans dossier) sont simplement ignorés par son écran. Aucune annulation de migration n'est nécessaire.
- **Annulation de la migration** (exceptionnelle, sur décision écrite, après sauvegarde vérifiée) : le `down()` existe ; il ne rétablit `appels.dossier_id NOT NULL` que si aucun appel de demande n'existe, et supprime les tables du module (perte de leur historique — à éviter, préférer le retour de code seul).
