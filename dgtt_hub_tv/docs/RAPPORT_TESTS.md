# Rapport de tests — DGTT HUB TV 1.0.0

> **Date :** 18/11/2026
> **Environnement :** backend DGTT Hub V1.1 et Laravel Reverb sur une **copie de test** (PostgreSQL 16 jetable). Aucune donnée de production n'a été utilisée ni modifiée.

## Synthèse

| Niveau | Résultat |
|---|---|
| Tests automatisés (`flutter test`) | ✅ **33 réussis**, 1 test réel ignoré par défaut |
| Test d'intégration réel (backend + Reverb) | ✅ Réussi : latence appel → écran **417 ms** |
| Émulateur Android 16, x86_64 natif, profil TV 1080p | ✅ Scénarios d'affichage, de retrait, de pannes, de redémarrage et de démarrage automatique validés |
| Émulateur Android TV 16, x86 32 bits | ⚠ Non représentatif : Flutter y tourne en ARM traduit avec un GPU logiciel, ce qui a provoqué un ANR (voir § Anomalies) |
| **APK Release signé (R8)** | ✅ Installé sur l'émulateur, démarrage sans plantage, **68 Mo** de mémoire (contre 224 Mo en debug), écran de configuration (MENU, PIN, formulaire, journal) fonctionnel |
| Livrables | ✅ Variante HTTPS : `usesCleartextTraffic=false`. Variante réseau local : `true`. Les deux signées par le certificat « CN=DGTT HUB TV » (SHA-256 `d4670d12…ef26b7`). |
| **Téléviseurs réels** | ⏳ **À réaliser lors de la recette** : aucun téléviseur physique n'était disponible |

## Résultats par exigence (cahier des charges § 16)

| # | Test | Résultat | Comment |
|---|---|:-:|---|
| 1 | Démarrage normal | ✅ | Émulateur : écran de démarrage, puis écran principal, connexion « EN LIGNE » |
| 2 | Affichage sans appel | ✅ | Émulateur et test d'écran : « EN ATTENTE DU PROCHAIN APPEL » |
| 3 | Réception d'un nouvel appel | ✅ | Émulateur : appel par l'API, affichage immédiat avec mise en évidence |
| 4 | Nom et prénom | ✅ | Majuscules (« JEAN-PIERRE MABIALA ») |
| 5 | Bon guichet | ✅ | « GUICHET 04 », couleur identique à l'écran web |
| 6 | Caisse | ✅ | « SE RENDRE À : CAISSE », couleur et icône dédiées |
| 7 | Biométrie | ✅ | Test d'écran : « BIOMÉTRIE ». Annonce « au service de biométrie » (test unitaire) |
| 8 | Actualisation de l'historique | ✅ | Le dernier appel apparaît en tête, au plus 15 appels (tests) |
| 9 | Retrait d'un appel | ✅ | Émulateur : la remise provisoire retire immédiatement l'usager |
| 10 | Actualisation après redémarrage | ✅ | Émulateur : relance et redémarrage, appels restaurés depuis le serveur sans ré-annonce |
| 11 | Sonnerie | ✅ / ⏳ | WAV généré et validé (test). Écoute réelle à faire sur téléviseur |
| 12 | Annonce en français | ✅ / ⏳ | Voix française détectée (« TTS prêt, voix française : oui »). Écoute réelle à faire |
| 13 | Répétition deux fois | ✅ | Test de la file : sonnerie, annonce, annonce |
| 14 | Annonces successives | ✅ | Test : FIFO, aucun appel perdu pendant une lecture |
| 15 | Absence de chevauchement | ✅ | Test : au plus 1 lecture simultanée |
| 16 | Erreur TTS | ✅ | Test : une étape en erreur ou bloquée n'arrête pas la file (délai borné) |
| 17 | Démarrage sans Internet | ✅ | Émulateur : démarrage serveur arrêté, appels conservés, « HORS LIGNE » |
| 18 à 20 | Coupure Wi-Fi, Ethernet, routeur | ⏳ | À tester sur téléviseur. La logique de retour réseau est couverte par les tests. |
| 21 | Serveur indisponible | ✅ | Émulateur : « IMPOSSIBLE DE JOINDRE LE SERVEUR DGTT », heure de dernière actualisation, appels conservés |
| 22 | Interruption de Reverb | ✅ | Émulateur : « TEMPS RÉEL INDISPONIBLE », reconnexion 5 / 15 / 30 / 60 s |
| 23 | Rétablissement | ✅ | Émulateur : Reverb relancé, reconnexion automatique, retour à « EN LIGNE » |
| 24 | Récupération des appels via l'API | ✅ | Émulateur : rappel fait pendant la coupure WebSocket, affiché par l'API en moins de 10 s |
| 25 | Pas de répétition après reconnexion | ✅ | Tests et émulateur : appels de plus de 60 s non ré-annoncés |
| 26 | Redémarrage électrique | ✅ / ⏳ | Émulateur : redémarrage, lancement automatique par `BootReceiver` environ 70 s après le démarrage (superposition accordée). À valider par modèle de téléviseur. |
| 27 et 28 | Fonctionnement 24 h et 48 à 72 h | ⏳ | **À réaliser** sur un téléviseur de recette |
| 29 | Mémoire | ⚠ / ⏳ | 224 Mo en mode debug sur l'émulateur, stable pendant 15 min. Mémoire bornée par conception. À mesurer en Release sur 72 h. |
| 30 | Pas d'écran blanc | ✅ | Thème natif sombre. Erreurs interceptées (`ErrorWidget`, zones, écran de secours). Aucun blanc observé, y compris au démarrage. |
| 31 | Pas de blocage | ✅ (x86_64) / ⚠ (x86) | Aucun ANR en x86_64 natif. Un ANR sur l'émulateur x86 traduit (voir ci-dessous). |
| 32 | Reprise après interruption | ✅ | Retour au premier plan, retour réseau et retour serveur testés |

## Tests automatisés

| Fichier | Couverture |
|---|---|
| `guichet_et_modeles_test.dart` | Libellés et destinations (guichet, caisse, biométrie), texte d'annonce, décodage des messages Pusher, configuration serveur, fichier de sonnerie |
| `file_et_annonces_test.dart` | Ordre, dédoublonnage, rappel, 15 appels max, retrait, restauration silencieuse, réconciliation serveur, file vocale (FIFO, sans chevauchement, résistante aux pannes), messages de connexion |
| `websocket_service_test.dart` | Protocole Pusher (abonnement, ping/pong, événements), reconnexion progressive, **une seule connexion** malgré des retours réseau répétés |
| `ecran_tv_test.dart` | Écran sans appel, avec appel, caisse et biométrie, serveur injoignable, **15 appels sans débordement en 720p, 1080p et 4K** |
| `integration/reverb_live_test.dart` | Bout en bout réel : dossier créé et validé, appel, `TicketCalled` reçu, resynchronisation REST sans ré-annonce, remise, `TicketRemoved` |

## Anomalies trouvées et corrigées pendant les tests

| Anomalie | Correction |
|---|---|
| Débordements de mise en page avec des textes longs (bandeau de l'appel, titre de l'historique) | Textes tronqués proprement, pastille du guichet adaptative (tests 720p, 1080p, 4K) |
| Thème de lancement Flutter **blanc** par défaut | Thème natif sombre avec logo, sans aucun flash blanc |
| Connexions WebSocket en double lors de retours réseau répétés (socket non fermé) | Garde immédiate et fermeture des sockets obsolètes, plus un test de non-régression |
| Nom long collé à la pastille « NOUVEAU » | Espacement ajouté |
| Animation continue de 30 s, coûteuse sur les GPU modestes | Animation limitée à 10 s |

## Anomalie d'environnement (non liée au code)

Sur l'émulateur **Android TV x86 32 bits**, l'application a été arrêtée par Android (**ANR**). La pile d'exécution montre `libndk_translation` : Flutter n'existe pas en x86 32 bits, donc le moteur ARM y est **traduit à la volée** avec un GPU logiciel. Le même APK sur l'émulateur **x86_64 natif** n'a produit **aucun ANR** sur tous les scénarios.

Les téléviseurs réels sont en ARM natif. **À confirmer impérativement lors de la recette** sur les modèles de la DGTT, en particulier les modèles d'entrée de gamme.

## Points à vérifier en recette (téléviseurs réels)

1. **Audio** : sonnerie et voix française audibles.
   - Sur Android 15 et plus, le journal système signale une « AudioHardening » qui pourrait couper la voix du moteur TTS. Si elle est muette, régler la langue TTS ou s'appuyer sur le secours audio serveur `/api/tts`.
2. **Coupures réseau** : Wi-Fi, câble Ethernet débranché, redémarrage du routeur.
3. **Démarrage automatique**, modèle par modèle (voir DEMARRAGE_AUTOMATIQUE.md).
4. **Endurance** : 24 h puis 72 h avec appels réguliers. Relever la mémoire :
   ```bash
   adb shell dumpsys meminfo cg.gouv.dgtt.dgtt_hub_tv
   ```
5. **Lisibilité à distance** sur les diagonales réelles, et marges de sécurité (overscan).
