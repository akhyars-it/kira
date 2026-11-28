package com.nativephp.plugins.notification_capture

import android.app.Notification
import android.content.Context
import android.os.Handler
import android.os.Looper
import android.service.notification.NotificationListenerService
import android.service.notification.StatusBarNotification
import android.util.Base64
import android.util.Log
import com.nativephp.mobile.bridge.PHPBridge
import java.util.concurrent.Executors

class KiraNotificationListenerService : NotificationListenerService() {

    private val worker = Executors.newSingleThreadExecutor()

    override fun onNotificationPosted(sbn: StatusBarNotification?) {
        if (sbn == null) {
            return
        }

        if (!WATCHED_PACKAGES.contains(sbn.packageName)) {
            return
        }

        val extras = sbn.notification.extras
        val title = extras?.getCharSequence(Notification.EXTRA_TITLE)?.toString()?.trim().orEmpty()
        val text = extras?.getCharSequence(Notification.EXTRA_TEXT)?.toString()?.trim().orEmpty()
        val combined = listOf(title, text)
            .filter { it.isNotEmpty() }
            .joinToString(" ")
            .trim()

        if (combined.isEmpty()) {
            return
        }

        val packageName = sbn.packageName
        val appContext = applicationContext

        worker.execute {
            ingestViaArtisan(appContext, combined, packageName)
        }
    }

    private fun ingestViaArtisan(context: Context, rawText: String, packageName: String) {
        try {
            val payload = Base64.encodeToString(
                rawText.toByteArray(Charsets.UTF_8),
                Base64.NO_WRAP
            )
            val command = "kira:ingest-notification $payload --package=$packageName"
            val result = PHPBridge.runArtisan(context, command)
            Log.i(TAG, "Ingest result: ${result ?: "null"}")
        } catch (t: Throwable) {
            Log.e(TAG, "Failed to ingest notification", t)
            // Fallback: try again on main thread after a short delay if PHP was not ready.
            Handler(Looper.getMainLooper()).postDelayed({
                worker.execute {
                    try {
                        val payload = Base64.encodeToString(
                            rawText.toByteArray(Charsets.UTF_8),
                            Base64.NO_WRAP
                        )
                        PHPBridge.runArtisan(
                            context,
                            "kira:ingest-notification $payload --package=$packageName"
                        )
                    } catch (retry: Throwable) {
                        Log.e(TAG, "Retry ingest failed", retry)
                    }
                }
            }, 1500)
        }
    }

    companion object {
        private const val TAG = "KiraNotificationListener"

        val WATCHED_PACKAGES = setOf(
            "my.com.tngdigital.ewallet",
            "com.maybank2u.life",
            "com.cimbmalaysia",
        )
    }
}
