package dev.firstlightui.plugins.quick_controls

import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeFunction
import com.nativephp.mobile.bridge.BridgeResponse
import org.json.JSONObject

/** Bridge functions called from PHP through nativephp_call(), matching QuickControlsFunctions.swift. */
object QuickControlsFunctions {
    /** QuickControls.Set {"id", "state": {"on", "status"}} */
    class Set(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val id = parameters["id"] as? String
            val state = when (val raw = parameters["state"]) {
                is JSONObject -> raw
                is Map<*, *> -> JSONObject(raw)
                else -> null
            }
            if (id.isNullOrEmpty() || state == null) {
                return BridgeResponse.error("invalid_payload", "id and state are required")
            }
            QuickControlTile.setState(activity.applicationContext, id, state)
            return BridgeResponse.success(mapOf("set" to true))
        }
    }

    /** QuickControls.Get {"id"} -> {"state"} */
    class Get(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val state = QuickControlTile.state(activity.applicationContext, parameters["id"] as? String ?: "")
            val out = mutableMapOf<String, Any>("on" to state.optBoolean("on"))
            state.optString("status").takeIf { it.isNotEmpty() && it != "null" }?.let { out["status"] = it }
            return BridgeResponse.success(mapOf("state" to out))
        }
    }

    /** QuickControls.TakeQueued {} -> {"presses"}, oldest first, emptying the queue. */
    class TakeQueued(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> =
            BridgeResponse.success(mapOf("presses" to QuickControlTile.takeAll(activity.applicationContext)))
    }
}
