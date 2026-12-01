# DGTT HUB TV

Application **Android TV / Google TV native (Flutter)** d'affichage de la file d'attente des usagers de la DGTT. C'est l'équivalent natif de la page web `/display/queue` de DGTT Hub, **sans WebView**.

L'application affiche exclusivement :
- les appels des usagers (nom, prénom, guichet, caisse ou biométrie) ;
- les 15 derniers appels ;
- l'annonce vocale en français ;
- l'heure et la date ;
- l'état de la connexion.

Elle ne contient aucune fonction de gestion : ni enrôlement, ni validation, ni administration, ni authentification d'agent.

| Document | Contenu |
|---|---|
| [docs/PERMISSIONS.md](docs/PERMISSIONS.md) | Autorisations Android et leur justification |
| [docs/DEMARRAGE_AUTOMATIQUE.md](docs/DEMARRAGE_AUTOMATIQUE.md) | Lancement au démarrage du téléviseur |
| [docs/RAPPORT_TESTS.md](docs/RAPPORT_TESTS.md) | Tests réalisés et recette restant à faire sur téléviseurs |
| [docs/MAINTENANCE.md](docs/MAINTENANCE.md) | Architecture, fonctionnement, dépannage |

---

## 1. Fonctionnement avec le serveur DGTT Hub

L'application utilise **uniquement des ressources publiques existantes** du backend. Elle n'a aucun accès à PostgreSQL et ne contient aucun mot de passe ni jeton d'agent.

| Ressource | Usage |
|---|---|
| `GET /api/display/queue/recent?limit=15` | Liste des appels en attente (source faisant foi) |
| WebSocket Reverb, canal public `queue-display` | `TicketCalled` (nouvel appel), `TicketRemoved` (dossier remis) |
| `GET /api/tts?text=…` | Secours vocal si le téléviseur n'a pas de voix française |

**Aucune modification du backend n'est nécessaire.** Ces ressources sont celles de DGTT Hub V1.1, branche `v1.1`.

Règles reproduites à l'identique de l'écran web :
- un dossier reste affiché jusqu'à sa **remise (provisoire ou définitive)** ;
- dédoublonnage par dossier et par horodatage d'appel ;
- seuls les appels de moins de 60 s sont annoncés après une reconnexion ;
- l'API REST est interrogée toutes les 5 s quand le WebSocket est coupé, toutes les 30 s sinon.

---

## 2. Compilation

Prérequis : Flutter 3.47 ou plus récent, JDK 17, SDK Android 36.

```bash
cd dgtt_hub_tv
flutter pub get
flutter test                       # 32 tests unitaires et d'écran
```

### Paramètres serveur intégrés à l'APK (valeurs par défaut)

| `--dart-define` | Exemple | Rôle |
|---|---|---|
| `DGTT_API_URL` | `https://dgtt.gouv.cg` | Adresse du serveur DGTT Hub |
| `DGTT_WS_HOST` | *(vide = même hôte)* | Hôte Reverb |
| `DGTT_WS_PORT` | `443` | Port Reverb |
| `DGTT_WS_SCHEME` | `wss` | `wss` (production) ou `ws` (réseau local) |
| `DGTT_REVERB_KEY` | valeur de `REVERB_APP_KEY` | Clé **publique** Reverb |
| `DGTT_CONFIG_PIN` | `4 à 8 chiffres` | Code de l'écran de configuration (**à changer**, défaut `2468`) |

Ces valeurs restent **modifiables sur le téléviseur** sans recompiler, via l'écran de configuration du §4.

### APK de production (HTTPS / WSS : trafic non chiffré interdit)

```bash
flutter build apk --release \
  --dart-define=DGTT_API_URL=https://dgtt.gouv.cg \
  --dart-define=DGTT_WS_PORT=443 --dart-define=DGTT_WS_SCHEME=wss \
  --dart-define=DGTT_REVERB_KEY=<REVERB_APP_KEY> \
  --dart-define=DGTT_CONFIG_PIN=<code>
```

### APK pour un serveur du réseau local encore en HTTP (situation actuelle)

```bash
flutter build apk --release -Pdgtt.allowCleartext=true \
  --dart-define=DGTT_API_URL=http://<IP_SERVEUR>:8000 \
  --dart-define=DGTT_WS_PORT=8080 --dart-define=DGTT_WS_SCHEME=ws \
  --dart-define=DGTT_REVERB_KEY=<REVERB_APP_KEY> --dart-define=DGTT_CONFIG_PIN=<code>
```

> ⚠ Le HTTP n'est acceptable que sur un réseau local fermé. Le passage en HTTPS/WSS du serveur DGTT Hub est recommandé (voir le compte rendu V1.1). Il suffira alors de recompiler sans `-Pdgtt.allowCleartext`.

### APK Debug (tests)

```bash
flutter build apk --debug -Pdgtt.allowCleartext=true
```

Les APK sont produits dans `build/app/outputs/flutter-apk/`.

### Signature

L'APK Release est signé avec `android/keystore/dgtt-hub-tv.jks`, déclaré dans `android/key.properties`.

⚠ **Ces deux fichiers ne sont pas versionnés.** Sauvegardez-les dans un coffre sécurisé : sans eux, aucune mise à jour de l'application ne pourra être installée par-dessus la version existante. Si `key.properties` est absent, l'APK Release est signé avec la clé de debug, ce qui le réserve aux tests.

### Google Play (si nécessaire)

```bash
flutter build appbundle --release …    # mêmes --dart-define
```

Le manifeste déclare déjà `LEANBACK_LAUNCHER`, la bannière TV 320×180, `leanback` obligatoire et l'écran tactile facultatif, conformément aux exigences Google Play pour la TV. La permission `SYSTEM_ALERT_WINDOW` devra être justifiée auprès de Google, ou retirée de la version Play.

---

## 3. Installation manuelle sur un téléviseur

1. Sur le téléviseur, activer le **mode développeur** : *Paramètres → Système → À propos → Build*, 7 appuis.
2. Activer le **débogage USB/réseau**, ou autoriser les **sources inconnues** pour le gestionnaire de fichiers.
3. Installer l'APK, par l'une des deux méthodes :
   - **par le réseau** :
     ```bash
     adb connect <IP_DU_TV>:5555
     adb install -r app-release.apk
     ```
   - **par clé USB** : copier l'APK et l'ouvrir avec un gestionnaire de fichiers, par exemple « File Commander » ou « X-plore ».
4. Lancer **DGTT HUB TV** depuis l'écran d'accueil : la bannière DGTT apparaît dans la rangée des applications.
5. Configurer le démarrage automatique : voir [docs/DEMARRAGE_AUTOMATIQUE.md](docs/DEMARRAGE_AUTOMATIQUE.md).
6. Vérifier la **voix française** : *Paramètres → Préférences de l'appareil → Synthèse vocale → Langue : Français*. Sinon, l'application utilise l'audio du serveur.

---

## 4. Configuration sur le téléviseur (sans recompiler)

Pour ouvrir l'écran de configuration, utilisez l'un des deux gestes suivants :
- touche **MENU** de la télécommande ;
- **appui long de 3 s sur OK**.

L'écran demande le code PIN, puis propose :
- l'adresse du serveur ;
- l'hôte, le port et la clé Reverb ;
- la bascule wss / ws ;
- un bouton **Tester la connexion** ;
- le journal technique (diagnostic).

Les paramètres sont conservés sur le téléviseur.
