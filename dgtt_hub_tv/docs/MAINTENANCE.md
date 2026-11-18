# Documentation technique de maintenance — DGTT HUB TV

## Architecture

```
lib/
├── main.dart                    Démarrage : zones d'erreur, plein écran immersif, paysage
├── app.dart                     MaterialApp + Providers (Provider)
├── config/
│   ├── app_config.dart          Constantes (15 appels, délais, canal, événements)
│   └── server_config.dart       Adresse serveur / Reverb (dart-define + écran de configuration)
├── models/
│   ├── ticket_model.dart        Appel {numero, nom, guichet, priorite, called_at}
│   └── queue_event_model.dart   Décodage des messages Pusher TicketCalled / TicketRemoved
├── services/
│   ├── api_service.dart         GET /api/display/queue/recent
│   ├── websocket_service.dart   Client Reverb (protocole Pusher 7), reconnexion 5 / 15 / 30 / 60 s
│   ├── audio_service.dart       Sonnerie (WAV généré) + TTS local + secours /api/tts
│   ├── announcement_queue_service.dart  File FIFO des annonces (jamais de chevauchement)
│   ├── connectivity_service.dart        Présence du réseau local
│   ├── local_storage_service.dart       Configuration + derniers appels (SharedPreferences)
│   └── orchestrateur_service.dart       Liaisons, polling, reconnexions, cycle de vie
├── providers/
│   ├── queue_provider.dart      Règles métier de la file (portées de /display/queue)
│   └── connectivity_provider.dart  État réseau / serveur / temps réel → messages
├── screens/                     Démarrage, écran TV, configuration (PIN), écran de secours
├── widgets/                     En-tête, appel en cours, historique, pied de page, état
├── theme/app_theme.dart         Couleurs institutionnelles + mise à l'échelle 720p → 4K
└── utils/                       Guichets, dates (intl), journal borné, gestion des erreurs
android/app/src/main/
├── AndroidManifest.xml          TV (LEANBACK), permissions, BootReceiver
├── kotlin/…/MainActivity.kt     Écran maintenu allumé
├── kotlin/…/BootReceiver.kt     Lancement au démarrage
└── res/                         Thème de lancement SOMBRE, bannière TV, icônes
```

**Dépendances**, toutes maintenues et compatibles Android TV :
- `provider` : gestion d'état ;
- `http` et `web_socket_channel` : réseau. Le protocole Pusher est implémenté en interne, sans SDK natif tiers ;
- `flutter_tts` et `audioplayers` : synthèse vocale et lecture audio ;
- `connectivity_plus` : état du réseau ;
- `shared_preferences` : stockage local ;
- `wakelock_plus` : maintien de l'écran allumé ;
- `intl` : formatage des dates.

## Cycle d'un appel

1. L'agent clique sur « Appeler ». Le backend enregistre l'appel (table `appels`) et diffuse `TicketCalled` sur `queue-display`.
2. `WebSocketService` reçoit l'événement, puis `QueueProvider.surAppel` le dédoublonne, le place en tête et le confie à la file vocale.
3. `AnnouncementQueueService` enchaîne : sonnerie, annonce, pause de 1 s, annonce répétée, puis appel suivant.
4. À la remise (provisoire ou définitive), le backend diffuse `TicketRemoved`, et le dossier est retiré de l'écran et de la file vocale.
5. En parallèle, l'API REST est interrogée (5 s sans WebSocket, 30 s avec) et `appliquerServeur` réconcilie : le serveur fait foi.

## Résilience

| Situation | Comportement |
|---|---|
| Démarrage sans réseau | Écran normal avec les derniers appels conservés et le message « CONNEXION INTERNET INDISPONIBLE… » |
| Serveur injoignable | Appels conservés, mention « Données non actualisées », heure de dernière actualisation. Message prolongé après 3 min. |
| WebSocket coupé | Interrogation de l'API toutes les 5 s, reconnexion 5 / 15 / 30 / 60 s |
| Retour réseau ou premier plan | Reconnexion immédiate, puis resynchronisation. Les anciens appels ne sont pas ré-annoncés. |
| Panne TTS | Réinitialisation du moteur, secours `/api/tts`. L'affichage continue. Chaque étape audio est bornée à 30 s. |
| Exception Flutter | `FlutterError.onError`, `PlatformDispatcher.onError`, `runZonedGuarded` : erreur journalisée, application maintenue |
| Widget défaillant | `ErrorWidget.builder` affiche un bloc sombre discret, jamais blanc |
| Échec du démarrage | Écran de secours institutionnel avec relance automatique après 15 s |
| Fenêtre native avant Flutter | Thème de lancement sombre avec logo (aucun flash blanc) |

**Mémoire bornée pour un fonctionnement de plusieurs jours :**
- 15 appels ;
- 300 lignes de journal ;
- table anti-doublon purgée au-delà de 500 entrées ;
- minuteries annulées, connexions fermées avant réouverture.

## Diagnostic

- **Journal technique** : écran de configuration, touche MENU, puis code PIN. Il contient les 25 derniers événements.
- **Journal Android** :
  ```bash
  adb logcat -s flutter DgttHubTvBoot
  ```
- **Test réseau depuis le téléviseur** : bouton « Tester la connexion » de l'écran de configuration.

## Tests

```bash
flutter test                                        # 32 tests (unitaires + écrans 720p / 1080p / 4K)
DGTT_LIVE_API=http://<serveur-de-test>:8000 DGTT_LIVE_EMAIL=… DGTT_LIVE_PASSWORD=… \
  flutter test test/integration/reverb_live_test.dart   # bout en bout avec Reverb
```

⚠ Le test d'intégration **crée des données** : un usager, un dossier et une remise. Ne jamais le lancer contre la production.

## Mise à jour de l'application

1. Incrémenter `version:` dans `pubspec.yaml`, par exemple `1.0.1+2`. Le code de version doit augmenter.
2. Recompiler avec **la même clé** (`android/key.properties`).
3. Installer par-dessus : `adb install -r`. La configuration et les appels conservés sont préservés.
