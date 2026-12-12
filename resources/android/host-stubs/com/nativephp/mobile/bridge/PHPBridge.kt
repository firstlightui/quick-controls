// Stand-in for NativePHP's PHPBridge, used only by the hostCheck compile. Signature copied from
// nativephp/mobile 4.9 resources/androidstudio/.../bridge/PHPBridge.kt.
package com.nativephp.mobile.bridge

import android.content.Context

class PHPBridge {
    companion object {
        @JvmStatic
        fun runArtisan(context: Context, command: String): String? = null
    }
}
