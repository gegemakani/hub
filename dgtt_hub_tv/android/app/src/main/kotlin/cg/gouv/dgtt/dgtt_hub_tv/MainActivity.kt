package cg.gouv.dgtt.dgtt_hub_tv

import android.os.Bundle
import android.view.WindowManager
import io.flutter.embedding.android.FlutterActivity

/**
 * Activité unique de DGTT HUB TV.
 * L'écran reste allumé en permanence tant que l'application est affichée
 * (indépendamment du wakelock géré côté Flutter).
 */
class MainActivity : FlutterActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
    }
}
