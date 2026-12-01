# Démarrage automatique sur Android TV

## Mécanisme

`BootReceiver` reçoit `BOOT_COMPLETED`, ainsi que les variantes de fabricants `QUICKBOOT_POWERON` et `LOCKED_BOOT_COMPLETED`, puis lance l'activité.

Séquence attendue :
1. le téléviseur démarre ;
2. DGTT HUB TV s'ouvre en plein écran ;
3. elle affiche les appels conservés localement ;
4. elle vérifie le réseau, se connecte au serveur et reprend la réception temps réel.

## Limite Android 10+ (à connaître)

Depuis Android 10, le système **bloque les lancements d'activité depuis l'arrière-plan**. Le lancement au démarrage fonctionne :
- si l'autorisation **« Afficher par-dessus les autres applications »** est accordée à DGTT HUB TV ;
- ou si le fabricant exempte les applications TV, ce qui est le cas de certaines box Android TV.

On ne peut pas supposer que tous les téléviseurs l'autorisent. **Chaque modèle doit être vérifié lors de la recette.**

## Procédure de configuration (à faire une fois par téléviseur)

1. **Accorder la superposition.** Deux chemins possibles :
   - *Paramètres → Applications → Accès spécial des applications → Afficher par-dessus d'autres applications → DGTT HUB TV → Autoriser* ;
   - par ADB : `adb shell appops set cg.gouv.dgtt.dgtt_hub_tv SYSTEM_ALERT_WINDOW allow`
2. **Désactiver l'optimisation de la batterie**, si le menu existe : *Paramètres → Applications → DGTT HUB TV → Batterie → Non optimisée*.
3. **Autoriser le démarrage automatique**, sur les modèles qui ont ce réglage :
   - Xiaomi / TCL : *Sécurité → Démarrage automatique* ;
   - Sony / Philips : *Applications → Autorisations spéciales*.
4. **Désactiver l'économiseur d'écran et la mise en veille** : *Paramètres → Préférences de l'appareil → Économiseur d'écran → Jamais*, et *Mise en veille → Jamais*.
5. **Tester** : couper l'alimentation électrique, la rétablir, puis vérifier que l'application s'ouvre seule en moins de 2 minutes.

## Si le téléviseur refuse tout lancement automatique

Deux solutions de repli :
- définir DGTT HUB TV comme **application de démarrage**, avec un lanceur « kiosque » comme *Fully Kiosk Launcher* ou le mode « Application au démarrage » de certains écrans professionnels. Pour les écrans d'affichage, le mode signalétique professionnel (Pro:Idiom, Sony BRAVIA Pro, Philips Professional) le permet nativement ;
- sinon, prévoir une **procédure humaine** : un appui sur l'application au démarrage du matin.
