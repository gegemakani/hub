package cg.gouv.dgtt.dgtt_hub_tv

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.os.Build
import android.provider.Settings
import android.util.Log

/**
 * Lance DGTT HUB TV au démarrage du téléviseur.
 *
 * Android 10+ restreint le lancement d'activités depuis l'arrière-plan :
 * le lancement fonctionne si l'autorisation « Afficher par-dessus les autres
 * applications » (SYSTEM_ALERT_WINDOW) est accordée, ou si le fabricant
 * exempte les applications TV. Voir docs/DEMARRAGE_AUTOMATIQUE.md.
 */
class BootReceiver : BroadcastReceiver() {
    override fun onReceive(context: Context, intent: Intent?) {
        val action = intent?.action ?: return
        val actionsDemarrage = setOf(
            Intent.ACTION_BOOT_COMPLETED,
            Intent.ACTION_LOCKED_BOOT_COMPLETED,
            "android.intent.action.QUICKBOOT_POWERON",
            "com.htc.intent.action.QUICKBOOT_POWERON",
        )
        if (action !in actionsDemarrage) return

        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q && !Settings.canDrawOverlays(context)) {
            Log.w(TAG, "Autorisation « superposition » absente : le lancement automatique peut être bloqué par Android")
        }

        try {
            val lancement = Intent(context, MainActivity::class.java).apply {
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK or Intent.FLAG_ACTIVITY_REORDER_TO_FRONT)
            }
            context.startActivity(lancement)
            Log.i(TAG, "DGTT HUB TV lancée après le démarrage ($action)")
        } catch (e: Exception) {
            Log.e(TAG, "Lancement automatique impossible", e)
        }
    }

    companion object {
        private const val TAG = "DgttHubTvBoot"
    }
}
