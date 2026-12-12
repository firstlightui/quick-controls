package dev.firstlightui.plugins.quick_controls

import android.content.ComponentName
import android.content.Context
import android.content.pm.PackageManager
import android.os.Build
import android.service.quicksettings.Tile
import android.service.quicksettings.TileService
import android.util.Log
import com.nativephp.mobile.bridge.PHPBridge
import org.json.JSONArray
import org.json.JSONObject
import java.util.UUID

/**
 * A Quick Settings tile for one control from config/quick-controls.php. Android needs a service
 * class per tile, so the build hook declares the slots in use (QuickControlTile0 to 4) with the
 * control's id in meta-data. A press runs the control's PHP action; NativePHP boots PHP in the
 * background when the app is closed, and when it can't, the press is queued for the next launch.
 */
open class QuickControlTile : TileService() {
    data class Definition(val id: String, val toggle: Boolean, val unlock: Boolean, val open: String? = null, val runs: Boolean = true)

    companion object {
        private const val TAG = "QuickControls"
        private const val RESULT_PREFIX = "quick-controls-result:"
        private const val PREFERENCES = "firstlight_quick_controls"
        private const val QUEUE_KEY = "queued"
        private const val MAIN_ACTIVITY = "com.nativephp.mobile.ui.MainActivity"
        private const val LINK_SCHEME = "firstlight-control"
        const val SLOTS = 5
        private val runLock = Any()

        private fun slotName(slot: Int) = "dev.firstlightui.plugins.quick_controls.QuickControlTile$slot"

        fun definition(context: Context, component: ComponentName): Definition? {
            val meta = try {
                context.packageManager.getServiceInfo(component, PackageManager.GET_META_DATA).metaData
            } catch (_: PackageManager.NameNotFoundException) {
                null
            } ?: return null
            val id = meta.getString("dev.firstlightui.quick_controls.id") ?: return null
            // Android parses android:value="true" in meta-data as a Boolean, not a String.
            @Suppress("DEPRECATION")
            fun flag(name: String) = meta.get(name)?.toString() == "true"
            return Definition(
                id, flag("dev.firstlightui.quick_controls.toggle"), flag("dev.firstlightui.quick_controls.unlock"),
                meta.getString("dev.firstlightui.quick_controls.open"),
                meta.get("dev.firstlightui.quick_controls.runs")?.toString() != "false",
            )
        }

        /** The declared tile showing this control, if any. */
        fun component(context: Context, id: String): ComponentName? = (0 until SLOTS)
            .map { ComponentName(context, slotName(it)) }
            .firstOrNull { definition(context, it)?.id == id }

        private fun preferences(context: Context) =
            context.applicationContext.getSharedPreferences(PREFERENCES, Context.MODE_PRIVATE)

        @Synchronized
        fun state(context: Context, id: String): JSONObject =
            preferences(context).getString("state.$id", null)?.let { runCatching { JSONObject(it) }.getOrNull() }
                ?: JSONObject().put("on", false)

        @Synchronized
        fun setState(context: Context, id: String, state: JSONObject) {
            preferences(context).edit().putString("state.$id", state.toString()).commit()
            component(context, id)?.let { requestListeningState(context.applicationContext, it) }
        }

        @Synchronized
        fun takeAll(context: Context): List<Map<String, Any>> {
            val entries = runCatching { JSONArray(preferences(context).getString(QUEUE_KEY, null) ?: "[]") }.getOrDefault(JSONArray())
            preferences(context).edit().remove(QUEUE_KEY).commit()
            return (0 until entries.length()).map { index ->
                val entry = entries.getJSONObject(index)
                entry.keys().asSequence().associateWith { entry.get(it) }
            }
        }

        @Synchronized
        private fun enqueue(context: Context, entry: JSONObject) {
            val entries = runCatching { JSONArray(preferences(context).getString(QUEUE_KEY, null) ?: "[]") }.getOrDefault(JSONArray())
            entries.put(entry)
            while (entries.length() > 100) entries.remove(0)
            preferences(context).edit().putString(QUEUE_KEY, entries.toString()).commit()
        }

        /** Runs the control's PHP action and stores the state it returns. Call off the main thread. */
        fun run(context: Context, id: String, on: Boolean?) {
            val pressId = UUID.randomUUID().toString()
            val at = System.currentTimeMillis()
            val onArg = when (on) { true -> "1"; false -> "0"; null -> "" }

            val output = synchronized(runLock) {
                PHPBridge.runArtisan(context, "quick-controls:run --control=$id --on=$onArg --id=$pressId --at=$at")
            }

            if (output == null) {
                enqueue(context, JSONObject().put("id", pressId).put("control", id).put("at", at).apply { if (on != null) put("on", on) })
                return
            }

            val result = output.lineSequence().lastOrNull { it.startsWith(RESULT_PREFIX) }
                ?.let { runCatching { JSONObject(it.removePrefix(RESULT_PREFIX)) }.getOrNull() }
            val state = result?.takeIf { it.optBoolean("ran") }?.optJSONObject("state")

            if (state == null) {
                Log.w(TAG, "Quick control $id failed: ${output.takeLast(300)}")
                return
            }

            setState(context, id, state)
        }
    }

    private val definition: Definition?
        get() = definition(this, ComponentName(this, javaClass))

    override fun onStartListening() {
        super.onStartListening()
        val control = definition ?: return
        val tile = qsTile ?: return
        val state = state(this, control.id)
        val status = state.optString("status").takeIf { it.isNotEmpty() && it != "null" }

        tile.state = when {
            !control.toggle -> Tile.STATE_INACTIVE
            state.optBoolean("on") -> Tile.STATE_ACTIVE
            else -> Tile.STATE_INACTIVE
        }
        if (Build.VERSION.SDK_INT >= 29) tile.subtitle = status
        tile.updateTile()
    }

    override fun onClick() {
        super.onClick()
        val control = definition ?: return
        if (control.open != null) return open(control)
        if (control.unlock && isLocked) unlockAndRun { press(control) } else press(control)
    }

    /** Runs the action, if any, in the background and opens the app at the control's path. */
    private fun open(control: Definition) {
        if (control.runs) {
            val context = applicationContext
            Thread {
                try { run(context, control.id, null) } catch (e: Exception) { Log.w(TAG, "Quick control ${control.id} failed", e) }
            }.start()
        }
        val path = control.open ?: return
        val intent = android.content.Intent(android.content.Intent.ACTION_VIEW, android.net.Uri.parse("$LINK_SCHEME://$path"))
            .setClassName(this, MAIN_ACTIVITY)
            .addFlags(android.content.Intent.FLAG_ACTIVITY_NEW_TASK or android.content.Intent.FLAG_ACTIVITY_SINGLE_TOP)
        // Android asks for the passcode first on a locked phone.
        if (Build.VERSION.SDK_INT >= 34) {
            val pending = android.app.PendingIntent.getActivity(this, control.id.hashCode(), intent,
                android.app.PendingIntent.FLAG_UPDATE_CURRENT or android.app.PendingIntent.FLAG_IMMUTABLE)
            startActivityAndCollapse(pending)
        } else {
            @Suppress("DEPRECATION")
            startActivityAndCollapse(intent)
        }
    }

    private fun press(control: Definition) {
        val on = if (control.toggle) !state(this, control.id).optBoolean("on") else null

        // Show the switched value at once; the action's result replaces it.
        if (on != null) {
            // The old status describes the old value, so drop it until the action returns.
            val shown = JSONObject().put("on", on)
            setState(this, control.id, shown)
            onStartListening()
        }

        val context = applicationContext
        val main = android.os.Handler(android.os.Looper.getMainLooper())
        Thread {
            try {
                run(context, control.id, on)
            } catch (e: Exception) {
                Log.w(TAG, "Quick control ${control.id} failed", e)
            } finally {
                // requestListeningState() does nothing while the panel is open and this tile is
                // already listening, so redraw it here with the action's result.
                main.post { onStartListening() }
            }
        }.start()
    }
}

class QuickControlTile0 : QuickControlTile()
class QuickControlTile1 : QuickControlTile()
class QuickControlTile2 : QuickControlTile()
class QuickControlTile3 : QuickControlTile()
class QuickControlTile4 : QuickControlTile()
