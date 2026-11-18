# DGTT HUB TV — règles R8
# Moteurs de synthèse vocale et lecture audio (appels par réflexion / JNI)
-keep class com.tundralabs.fluttertts.** { *; }
-keep class xyz.luan.audioplayers.** { *; }
-keep class cg.gouv.dgtt.dgtt_hub_tv.BootReceiver { *; }
-dontwarn com.google.android.play.core.**
