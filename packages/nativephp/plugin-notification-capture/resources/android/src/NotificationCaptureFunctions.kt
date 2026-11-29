package com.nativephp.plugins.notification_capture

import android.content.ComponentName
import android.content.Context
import android.content.Intent
import android.provider.Settings
import android.util.Base64
import androidx.fragment.app.FragmentActivity
import com.nativephp.mobile.bridge.BridgeFunction
import com.nativephp.mobile.bridge.BridgeResponse
import com.nativephp.mobile.bridge.PHPBridge

object NotificationCaptureFunctions {

    class OpenNotificationAccessSettings(private val activity: FragmentActivity) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val intent = Intent(Settings.ACTION_NOTIFICATION_LISTENER_SETTINGS).apply {
                addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
            }
            activity.startActivity(intent)

            return BridgeResponse.success(mapOf(
                "opened" to true,
                "settings" to "notification_listener"
            ))
        }
    }

    class GetStatus(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val enabled = isNotificationAccessEnabled(context)

            return BridgeResponse.success(mapOf(
                "status" to if (enabled) "enabled" else "disabled",
                "notification_access" to enabled,
                "native_diagnostics" to NativeDiagnostics.all(context),
                "version" to "1.0.0"
            ))
        }
    }

    class ClearDiagnostics(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            NativeDiagnostics.clear(context)

            return BridgeResponse.success(mapOf("cleared" to true))
        }
    }

    class Ingest(private val context: Context) : BridgeFunction {
        override fun execute(parameters: Map<String, Any>): Map<String, Any> {
            val rawText = parameters["raw_text"] as? String ?: ""
            val packageName = parameters["package"] as? String ?: ""

            if (rawText.isBlank()) {
                return BridgeResponse.error("invalid_params", "raw_text is required")
            }

            val payload = Base64.encodeToString(
                rawText.toByteArray(Charsets.UTF_8),
                Base64.NO_WRAP
            )
            val packageFlag = if (packageName.matches(Regex("[A-Za-z0-9_.]+"))) " --package=\"$packageName\"" else ""
            val result = PHPBridge.runArtisan(
                context.applicationContext,
                "kira:ingest-notification $payload$packageFlag"
            )

            return BridgeResponse.success(mapOf(
                "result" to (result ?: ""),
            ))
        }
    }

    private fun isNotificationAccessEnabled(context: Context): Boolean {
        val flat = Settings.Secure.getString(
            context.contentResolver,
            "enabled_notification_listeners"
        ) ?: return false

        val packageName = context.packageName
        val component = ComponentName(context, KiraNotificationListenerService::class.java)

        return flat.split(':').any { entry ->
            val enabled = ComponentName.unflattenFromString(entry)
            enabled != null && (
                enabled.packageName == packageName ||
                    enabled == component
                )
        }
    }
}
