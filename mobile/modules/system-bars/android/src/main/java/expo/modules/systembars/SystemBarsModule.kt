package expo.modules.systembars

import android.os.Build
import androidx.core.view.WindowCompat
import expo.modules.kotlin.functions.Queues
import expo.modules.kotlin.modules.Module
import expo.modules.kotlin.modules.ModuleDefinition

/**
 * Keeps the edge-to-edge navigation bar in step with the app's theme. React Native sets it once, when
 * the window is created, so a theme chosen inside the app never reached it.
 */
class SystemBarsModule : Module() {
  override fun definition() = ModuleDefinition {
    Name("SystemBars")

    AsyncFunction("setNavigationBar") { dark: Boolean ->
      val window = appContext.currentActivity?.window ?: return@AsyncFunction
      // Without the system's scrim the app's own background shows behind the buttons.
      if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
        window.isNavigationBarContrastEnforced = false
      }
      WindowCompat.getInsetsController(window, window.decorView).isAppearanceLightNavigationBars = !dark
    }.runOnQueue(Queues.MAIN)
  }
}
