# Autorisations Android — DGTT HUB TV

Principe : aucune autorisation sans justification fonctionnelle. Aucune autorisation « dangereuse » au sens d'Android (pas de caméra, micro, localisation, contacts ni stockage).

| Autorisation | Déclarée | Justification |
|---|:-:|---|
| `INTERNET` | ✅ | API REST et WebSocket Reverb du serveur DGTT Hub |
| `ACCESS_NETWORK_STATE` | ✅ | Détecter la perte et le retour du réseau (Wi-Fi, Ethernet) |
| `ACCESS_WIFI_STATE` | ✅ | État du Wi-Fi pour le diagnostic de connexion |
| `WAKE_LOCK` | ✅ | Empêcher la mise en veille pendant l'affichage (en complément de `FLAG_KEEP_SCREEN_ON`) |
| `RECEIVE_BOOT_COMPLETED` | ✅ | Relancer l'application après un redémarrage du téléviseur |
| `SYSTEM_ALERT_WINDOW` | ✅ | **Uniquement pour le lancement automatique sur Android 10+** : le système bloque les lancements d'activité en arrière-plan, sauf pour les applications autorisées à « s'afficher par-dessus les autres applications ». Aucune fenêtre superposée n'est créée. À accorder manuellement (voir DEMARRAGE_AUTOMATIQUE.md). |
| `CHANGE_WIFI_STATE` | ❌ | Non nécessaire : l'application ne configure pas le Wi-Fi |
| `FOREGROUND_SERVICE` / `…_MEDIA_PLAYBACK` | ❌ | Non nécessaire : l'application reste au premier plan, l'audio est joué par l'activité |
| `POST_NOTIFICATIONS` | ❌ | Non nécessaire : aucune notification système |

## Trafic réseau

| Situation | Paramètre | Effet |
|---|---|---|
| Production (par défaut) | `usesCleartextTraffic=false` | Seuls HTTPS et WSS sont autorisés. Les certificats sont **vérifiés** et aucune exception n'est désactivée. |
| Serveur local en HTTP | Compilation avec `-Pdgtt.allowCleartext=true` | HTTP et WS autorisés. L'écran de configuration signale une liaison non chiffrée. |

## Fonctionnalités matérielles

| Fonctionnalité | Valeur | Raison |
|---|---|---|
| `android.software.leanback` | `required="true"` | Application TV |
| `android.hardware.touchscreen` | `required="false"` | Pilotage à la télécommande uniquement |
| `faketouch`, `telephony`, `camera`, `location.gps`, `microphone`, `sensor.accelerometer`, `wifi` | `required="false"` | Aucun composant de smartphone n'est obligatoire. Un téléviseur en Ethernet seul est compatible. |

## Autres réglages du manifeste

| Réglage | Raison |
|---|---|
| `allowBackup="false"` | La configuration locale n'est pas exportée par la sauvegarde Android |
| `screenOrientation="landscape"` | Orientation paysage verrouillée |
| `launchMode="singleTask"` | Une seule instance, y compris après un lancement automatique |
| `<queries>` `TTS_SERVICE` | Permet de détecter les moteurs de synthèse vocale installés (Android 11+) |
